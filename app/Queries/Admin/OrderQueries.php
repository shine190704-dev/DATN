<?php

namespace App\Queries\Admin;

use App\Models\ChiTietDonHang;
use App\Models\DonHang;
use App\Models\NguoiDung;
use App\Models\YeuCauDoiTra;
use App\Services\ReturnWorkflow;
use App\Services\OrderReturnStatusService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Lấy dữ liệu đơn hàng để hiển thị, không thay đổi gì trong cơ sở dữ liệu.
class OrderQueries
{
    private const STATUS_NEW = 'MoiTao';
    private const STATUS_CONFIRMED = 'DaXacNhan';
    private const STATUS_SHIPPING = 'DangGiao';
    private const STATUS_DELIVERED = 'DaGiao';
    private const STATUS_CANCELLED = 'DaHuy';

    private const AWAITING_CONFIRMATION_STATUSES = ['ChoXacNhan', 'Chờ xác nhận'];

    // Mỗi tab gồm những trạng thái nào
    private const STATUS_GROUPS = [
        'new' => [self::STATUS_NEW, ...self::AWAITING_CONFIRMATION_STATUSES],

        'confirmed' => [
            'DaXacNhan',
            'Đã xác nhận',
        ],

        'shipping' => [
            'DangGiao',
            'DangGiaoHang',
            'Đang giao hàng',
        ],

        'delivered' => [
            'DaGiao',
            'Đã giao',
        ],

        'completed' => [
            'HoanThanh',
            'Hoàn thành',
        ],

        'cancelled' => [
            'DaHuy',
            'Đã hủy',
        ],
    ];

    private const NEW_ORDER_FILTERS = [
        'awaiting_confirmation' => self::AWAITING_CONFIRMATION_STATUSES,
    ];

    public function __construct(
        private readonly ReturnWorkflow $workflow,
        private readonly OrderReturnStatusService $returnStatuses
    )
    {
    }

    // Danh sách đơn: thống kê, lọc theo thanh toán và trạng thái, tìm kiếm, phân trang
    public function list(mixed $paymentMethod, mixed $status, mixed $search): array
    {
        // Các ô thống kê tính trên tất cả đơn, không phụ thuộc bộ lọc
        $statisticsQuery = DonHang::query();
        $statistics = [
            'total' => (clone $statisticsQuery)->count(),
            'cod' => (clone $statisticsQuery)->whereRaw("LOWER(TRIM(COALESCE(PhuongThucThanhToan, ''))) = ?", ['cod'])
                ->where(fn ($query) => $query->whereNull('LoaiDonHang')->orWhere('LoaiDonHang', DonHang::TYPE_PURCHASE))->count(),
            'online' => (clone $statisticsQuery)->whereRaw("LOWER(TRIM(COALESCE(PhuongThucThanhToan, ''))) = ?", ['payos'])
                ->where(fn ($query) => $query->whereNull('LoaiDonHang')->orWhere('LoaiDonHang', DonHang::TYPE_PURCHASE))->count(),
            'exchange' => (clone $statisticsQuery)->where('LoaiDonHang', DonHang::TYPE_EXCHANGE)->count(),
            'refunded' => (clone $statisticsQuery)->whereIn('DonHangID', $this->returnStatuses->refundedOrderIds())->count(),
        ];

        $paymentMethod = in_array($paymentMethod, ['cod', 'online'], true) ? $paymentMethod : '';

        $query = DonHang::query()->from('donhang as dh');
        $methodColumn = "LOWER(TRIM(COALESCE(dh.PhuongThucThanhToan, '')))";
        // Lọc theo cách thanh toán
        if ($paymentMethod === 'cod') {
            $query->whereRaw("$methodColumn = ?", [$paymentMethod]);
        } elseif ($paymentMethod === 'online') {
            $query->whereRaw("$methodColumn NOT IN (?, ?, ?)", ['', 'cod', 'doihang']);
        }

        $countQuery = clone $query;

        $query
            ->leftJoin(
                'nguoidung as nd',
                'dh.NguoiDungID',
                '=',
                'nd.NguoiDungID'
            )
            ->select(
                'dh.*',
                'nd.Ho',
                'nd.Ten',
                'nd.Email'
            );

        // Lọc theo tab đang chọn, gồm cả đơn đổi hàng và đơn đã hoàn tiền
        $statusGroups = self::STATUS_GROUPS + self::NEW_ORDER_FILTERS;
        if ($status === 'created') {
            $status = 'new';
        }

        if (!is_string($status) || (!isset($statusGroups[$status]) && !in_array($status, ['exchange', 'refunded'], true))) {
            $status = 'all';
        }

        $activeTab = isset(self::NEW_ORDER_FILTERS[$status]) ? 'new' : $status;
        if ($status === 'exchange') {
            $query->where('dh.LoaiDonHang', DonHang::TYPE_EXCHANGE);
        } elseif ($status === 'refunded') {
            $query->whereIn('dh.DonHangID', $this->returnStatuses->refundedOrderIds());
        } elseif ($status !== 'all') {
            $query->whereIn('dh.TrangThai', $statusGroups[$status]);
        }

        // Ẩn đơn online chưa thanh toán
        $query->visibleToAdmin('dh', $activeTab !== 'new');

        // Tìm theo mã đơn, người nhận, số điện thoại, tên hoặc email khách
        $keyword = is_string($search) ? trim($search) : '';

        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('dh.MaDonHang', 'like', "%{$keyword}%")
                    ->orWhere('dh.TenNguoiNhan', 'like', "%{$keyword}%")
                    ->orWhere('dh.SoDienThoaiNguoiNhan', 'like', "%{$keyword}%")
                    ->orWhere('nd.Ho', 'like', "%{$keyword}%")
                    ->orWhere('nd.Ten', 'like', "%{$keyword}%")
                    ->orWhere('nd.Email', 'like', "%{$keyword}%")
                    ->orWhereRaw(
                        "CONCAT_WS(' ', nd.Ho, nd.Ten) LIKE ?",
                        ["%{$keyword}%"]
                    );
            });
        }

        $filters = array_filter([
            'search' => $keyword,
            'payment_method' => $paymentMethod,
        ], fn (string $value) => $value !== '');

        $orders = $query
            ->orderByDesc('dh.NgayTao')
            ->orderByDesc('dh.DonHangID')
            ->paginate(10)
            ->appends(['status' => $status, ...$filters]);

        // Đơn đã hoàn tiền thì danh sách hiện nhãn hoàn tiền thay cho trạng thái đơn
        $items = ChiTietDonHang::whereIn('DonHangID', $orders->pluck('DonHangID'))->get();
        $this->returnStatuses->attach($orders->getCollection(), $items);
        foreach ($orders as $order) {
            $order->refundLabel = $this->returnStatuses->refundLabel($order);
        }

        // Đếm số đơn trên từng tab
        $counts = ['all' => (clone $countQuery)->visibleToAdmin('dh')->count()];

        foreach (self::STATUS_GROUPS as $key => $statuses) {
            $counts[$key] = (clone $countQuery)->whereIn('dh.TrangThai', $statuses)
                ->visibleToAdmin('dh', $key !== 'new')
                ->count();
        }

        return compact('orders', 'counts', 'statistics', 'status', 'activeTab', 'keyword', 'filters', 'paymentMethod');
    }

    // Chi tiết một đơn: khách hàng, sản phẩm, tiền và các nút được bấm
    public function details(int|string $id): ?array
    {
        $order = DonHang::query()->from('donhang as dh')
            ->leftJoin(
                'nguoidung as nd',
                'dh.NguoiDungID',
                '=',
                'nd.NguoiDungID'
            )
            ->select(
                'dh.*',
                'nd.Ho',
                'nd.Ten',
                'nd.Email'
            )
            ->where('dh.DonHangID', $id)
            ->visibleToAdmin('dh')
            ->first();

        if (!$order) {
            return null;
        }

        $order->TenKhachHang = trim(
            ($order->Ho ?? '') . ' ' . ($order->Ten ?? '')
        ) ?: $order->TenNguoiNhan;

        $creator = NguoiDung::where(
            'NguoiDungID',
            $order->NguoiTaoDonID
        )->first(['Ho', 'Ten', 'VaiTro']);

        $order->TenNguoiTao = $creator
            ? trim($creator->Ho . ' ' . $creator->Ten)
            : null;

        $order->VaiTroNguoiTao = $creator?->VaiTro;

        // Đơn đặt hộ: người tạo đơn không phải là khách
        $order->DatHo =
            $order->NguoiDungID === null ||
            (int) $order->NguoiDungID !==
            (int) $order->NguoiTaoDonID;

        $items = ChiTietDonHang::where('DonHangID', $id)
            ->orderBy('ChiTietDonHangID')
            ->get()
            ->map(function ($item) {

                $item->ThanhTien =
                    $item->SoLuong *
                    $item->GiaTaiThoiDiemMua;

                return $item;
            });

        // Gắn tình trạng đổi trả vào đơn
        $this->returnStatuses->attach(collect([$order]), $items);

        $subtotal = $items->sum('ThanhTien');

        $discount = isset($order->SoTienGiam)
            ? (float) $order->SoTienGiam
            : null;

        $shippingFee = $order->shippingFee((int) $subtotal);

        $paymentMethod = strtolower(trim((string) $order->PhuongThucThanhToan));
        $isCOD = $paymentMethod === 'cod';
        $isPayOS = $paymentMethod === 'payos';

        $isPaid = in_array(
            $order->TrangThaiThanhToan,
            DonHang::PAID_STATUSES,
            true
        );

        // Đơn đang ở trạng thái nào thì hiện nút tương ứng
        $actions = [];

        if (in_array(
            $order->TrangThai,
            self::STATUS_GROUPS['new'],
            true
        )) {

            // Được xác nhận: đơn đổi hàng, COD, hoặc online đã thanh toán
            if ($order->isExchange() || $isCOD || $isPaid) {
                $actions[] = self::STATUS_CONFIRMED;
            }

            // Được hủy: đơn đổi hàng, COD, hoặc online chưa thanh toán
            $canCancel = $isPayOS
                ? in_array($order->TrangThaiThanhToan, DonHang::UNPAID_STATUSES, true)
                : !$isPaid;
            if ($order->isExchange() || $isCOD || $canCancel) {
                $actions[] = self::STATUS_CANCELLED;
            }

        } elseif (in_array(
            $order->TrangThai,
            self::STATUS_GROUPS['confirmed'],
            true
        )) {

            $actions[] = self::STATUS_SHIPPING;
            if ($order->isExchange() || ($isCOD && !$isPaid)) {
                $actions[] = self::STATUS_CANCELLED;
            }

        } elseif (in_array(
            $order->TrangThai,
            self::STATUS_GROUPS['shipping'],
            true
        )) {

            $actions[] = self::STATUS_DELIVERED;
        }

        return [
            'order' => $order,
            'items' => $items,
            'subtotal' => $order->isExchange() ? 0 : $subtotal,
            'discount' => $discount,
            'shippingFee' => $shippingFee,
            'total' => $order->TongTien,
            'paymentMethodLabel' => $order->isExchange() ? 'Đơn đổi hàng' : ($isPayOS ? 'Online' : null),
            'paymentStatusLabel' => $order->isExchange() ? 'Không phát sinh' : ($isPayOS ? DonHang::payOSPaymentLabel($order->TrangThaiThanhToan) : null),
            'paymentDeadline' => $isPayOS ? DonHang::formatPaymentDeadline($order->ThoiHanThanhToan ?? null) : null,
            'actions' => $actions,
        ];
    }

    // Tìm khách hàng đang hoạt động theo email, số điện thoại hoặc tên
    public function searchCustomers(string $keyword): Collection
    {
        $fullName = DB::connection()->getDriverName() === 'sqlite'
            ? "Ho || ' ' || Ten"
            : "CONCAT(Ho, ' ', Ten)";

        return NguoiDung::where('VaiTro', 'KhachHang')
            ->where('TrangThai', 'HoatDong')
            ->where(function ($q) use ($keyword, $fullName) {

                $q->where('Email', $keyword)
                    ->orWhere('SoDienThoai', $keyword)
                    ->orWhereRaw("$fullName LIKE ?", ["%{$keyword}%"]);

            })
            ->limit(10)
            ->get([
                'NguoiDungID',
                'Ho',
                'Ten',
                'Email',
                'SoDienThoai',
            ]);
    }

    // Tìm sản phẩm đang bán, còn hàng, có giá và có ảnh
    public function searchProducts(string $keyword): Collection
    {
        // Số còn bán được = tồn kho - tạm giữ
        $available =
            'CAST(bt.SoLuong AS SIGNED) -
             COALESCE(bt.SoLuongTamGiu, 0)';

        return DB::table('bienthe as bt')

            ->join(
                'sanpham as sp',
                'sp.SanPhamID',
                '=',
                'bt.SanPhamID'
            )

            ->where('sp.TrangThai', 'HoatDong')

            ->whereExists(function ($q) {
                $q->selectRaw('1')
                    ->from('hinhanhsanpham as ha')
                    ->whereColumn('ha.SanPhamID', 'sp.SanPhamID')
                    ->where('ha.AnhDaiDien', 1)
                    ->whereNotNull('ha.DuongDanAnh')
                    ->where('ha.DuongDanAnh', '!=', '');
            })

            ->where('bt.GiaBienThe', '>', 0)

            ->whereRaw("($available) > 0")

            ->when($keyword !== '', function ($q) use ($keyword) {

                $q->where(function ($q) use ($keyword) {

                    $q->where(
                        'sp.TenSanPham',
                        'like',
                        "%{$keyword}%"
                    )
                    ->orWhere(
                        'bt.MaSKU',
                        'like',
                        "%{$keyword}%"
                    )
                    ->orWhere(
                        'sp.MaSKU',
                        'like',
                        "%{$keyword}%"
                    );

                });

            })

            ->select(
                'bt.BienTheID',
                'bt.SanPhamID',
                'bt.MaSKU',
                'bt.MauSac',
                'bt.KichThuoc',
                'bt.GiaBienThe',
                'sp.TenSanPham'
            )

            ->selectRaw(
                "GREATEST($available, 0) as SoLuongCoTheBan"
            )

            ->selectSub(function ($q) {

                $q->from('hinhanhsanpham as ha')
                    ->select('ha.DuongDanAnh')
                    ->whereColumn(
                        'ha.SanPhamID',
                        'sp.SanPhamID'
                    )
                    ->where('ha.AnhDaiDien', 1)
                    ->orderBy('ha.HinhAnhSanPhamID')
                    ->limit(1);

            }, 'HinhAnh')

            ->orderBy('sp.TenSanPham')
            ->orderBy('bt.BienTheID')
            ->limit(50)
            ->get();
    }

    // Các yêu cầu đổi hàng được tạo đơn đổi: đã nhận hàng, chưa có đơn đổi và kho còn đủ
    public function replacementOptions(): Collection
    {
        $options = YeuCauDoiTra::query()->where('LoaiYeuCau', 'DoiHang')
            ->whereIn('TrangThai', YeuCauDoiTra::STATUS_VALUES[YeuCauDoiTra::STATUS_RECEIVED])
            ->whereDoesntHave('donThayTheHieuLuc')->with('chiTiets.chiTietDonHang')->orderByDesc('YeuCauDoiTraID')->get();
        $originals = DonHang::query()->whereKey($options->pluck('DonHangID')->unique()->all())->get()->keyBy('DonHangID');

        return $options->map(function ($refund) use ($originals) {
            $original = $originals->get($refund->DonHangID);
            if (!$original || !$original->NguoiDungID || (int) $original->NguoiDungID !== (int) $refund->NguoiDungID || $original->isExchange()) {
                return null;
            }
            $lines = $refund->chiTiets->filter(fn ($line) => $line->SoLuongDaNhan > 0);
            try {
                $this->workflow->verifyReceived($original, $refund, $lines);
            } catch (ValidationException) {
                return null;
            }
            if (!$this->workflow->hasEnoughStock($this->workflow->stockForExchange($refund, $lines, 'SoLuongDaNhan'))) {
                return null;
            }

            // Tên, số điện thoại, địa chỉ lấy từ đơn gốc
            return [
                'id' => $refund->getKey(), 'code' => $this->workflow->code($refund), 'orderCode' => $original->MaDonHang,
                'name' => $original->TenNguoiNhan, 'phone' => $original->SoDienThoaiNguoiNhan,
                'address' => $original->DiaChiNhanHang,
                'items' => $lines->map(fn ($line) => [
                    'id' => (int) $line->chiTietDonHang->BienTheID,
                    'name' => $line->chiTietDonHang->TenSanPham,
                    'variant' => trim($line->chiTietDonHang->MauSac . ' / ' . $line->chiTietDonHang->KichThuoc, ' /'),
                    'quantity' => (int) $line->SoLuongDaNhan,
                    'price' => (int) $line->chiTietDonHang->GiaTaiThoiDiemMua,
                ])->values(),
            ];
        })->filter()->values();
    }
}
