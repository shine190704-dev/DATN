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

class OrderQueries
{
    private const STATUS_NEW = 'MoiTao';
    private const STATUS_CONFIRMED = 'DaXacNhan';
    private const STATUS_SHIPPING = 'DangGiao';
    private const STATUS_DELIVERED = 'DaGiao';
    private const STATUS_CANCELLED = 'DaHuy';

    private const AWAITING_CONFIRMATION_STATUSES = ['ChoXacNhan', 'Chờ xác nhận'];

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
    //Hiển thị danh sách, lọc, tìm kiếm
    public function list(mixed $paymentMethod, mixed $status, mixed $search): array
    {
        // Tổng quan tính trên tất cả đơn hàng, kể cả đơn online chưa thanh toán.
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
        if ($paymentMethod === 'cod') {  //lọc theo phương thức thanh toán
            $query->whereRaw("$methodColumn = ?", [$paymentMethod]);
        } elseif ($paymentMethod === 'online') {
            $query->whereRaw("$methodColumn NOT IN (?, ?, ?)", ['', 'cod', 'doihang']);
        }

        $countQuery = clone $query;

        // Lấy thông tin đơn hàng và khách hàng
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

        // Lọc trạng thái
        $statusGroups = self::STATUS_GROUPS + self::NEW_ORDER_FILTERS;
        if ($status === 'created') {
            $status = 'new';
        }

        if (!is_string($status) || (!isset($statusGroups[$status]) && !in_array($status, ['exchange', 'refunded'], true))) {
            $status = 'all';
        }

        $activeTab = isset(self::NEW_ORDER_FILTERS[$status]) ? 'new' : $status;
        if ($status === 'exchange') { //lọc đơn đổi hàng
            $query->where('dh.LoaiDonHang', DonHang::TYPE_EXCHANGE);
        } elseif ($status === 'refunded') { //lọc đơn đã hoàn tiền
            $query->whereIn('dh.DonHangID', $this->returnStatuses->refundedOrderIds());
        } elseif ($status !== 'all') {
            $query->whereIn('dh.TrangThai', $statusGroups[$status]);
        }

        $query->visibleToAdmin('dh', $activeTab !== 'new');

        // Tìm kiếm đơn hàng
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

        // Sắp xếp và phân trang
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

        // Thống kê số lượng đơn hàng
        $counts = ['all' => (clone $countQuery)->visibleToAdmin('dh')->count()];

        foreach (self::STATUS_GROUPS as $key => $statuses) {
            $counts[$key] = (clone $countQuery)->whereIn('dh.TrangThai', $statuses)
                ->visibleToAdmin('dh', $key !== 'new')
                ->count();
        }

        return compact('orders', 'counts', 'statistics', 'status', 'activeTab', 'keyword', 'filters', 'paymentMethod');
    }
    //HIỂN THỊ CHI TIẾT ĐƠN HÀNG
    public function details(int|string $id): ?array
    {
        // Lấy thông tin đơn hàng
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

        // Tên khách hàng
        $order->TenKhachHang = trim(
            ($order->Ho ?? '') . ' ' . ($order->Ten ?? '')
        ) ?: $order->TenNguoiNhan;

        // Lấy thông tin người tạo đơn hàng
        $creator = NguoiDung::where(
            'NguoiDungID',
            $order->NguoiTaoDonID
        )->first(['Ho', 'Ten', 'VaiTro']);

        $order->TenNguoiTao = $creator
            ? trim($creator->Ho . ' ' . $creator->Ten)
            : null;

        $order->VaiTroNguoiTao = $creator?->VaiTro;

        // Xác định đơn hàng có được đặt hộ hay không
        $order->DatHo =
            $order->NguoiDungID === null ||
            (int) $order->NguoiDungID !==
            (int) $order->NguoiTaoDonID;

        // Lấy danh sách sản phẩm
        $items = ChiTietDonHang::where('DonHangID', $id)
            ->orderBy('ChiTietDonHangID')
            ->get()
            ->map(function ($item) {

                $item->ThanhTien =
                    $item->SoLuong *
                    $item->GiaTaiThoiDiemMua;

                return $item;
            });

        $this->returnStatuses->attach(collect([$order]), $items); //gắn trạng thái đổi trả cho đơn hàng và chi tiết đơn hàng

        // Tổng tiền sản phẩm
        $subtotal = $items->sum('ThanhTien');

        // Số tiền giảm giá
        $discount = isset($order->SoTienGiam)
            ? (float) $order->SoTienGiam
            : null;

        // Phí vận chuyển
        $shippingFee = $order->shippingFee((int) $subtotal);

        // Kiểm tra phương thức thanh toán
        $paymentMethod = strtolower(trim((string) $order->PhuongThucThanhToan));
        $isCOD = $paymentMethod === 'cod';
        $isPayOS = $paymentMethod === 'payos';

        $isPaid = in_array(
            $order->TrangThaiThanhToan,
            DonHang::PAID_STATUSES,
            true
        );

        // Xác định thao tác được phép
        $actions = [];

        if (in_array(
            $order->TrangThai,
            self::STATUS_GROUPS['new'],
            true
        )) {

            // COD hoặc Online đã thanh toán
            if ($order->isExchange() || $isCOD || $isPaid) {
                $actions[] = self::STATUS_CONFIRMED;
            }

            // COD hoặc Online chưa thanh toán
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
    //Lấy danh sách các yêu cầu đổi hàng có thể tạo đơn thay thế
    public function searchCustomers(string $keyword): Collection
    {
        $fullName = DB::connection()->getDriverName() === 'sqlite'
            ? "Ho || ' ' || Ten"
            : "CONCAT(Ho, ' ', Ten)";

        // Chỉ tìm khách hàng đang hoạt động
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

    public function searchProducts(string $keyword): Collection
    {
        // Tồn kho khả dụng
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

            // Chỉ lấy sản phẩm đang mở bán
            ->where('sp.TrangThai', 'HoatDong')

            // Chỉ hiển thị sản phẩm có ảnh đại diện để có thể lưu đơn hàng
            ->whereExists(function ($q) {
                $q->selectRaw('1')
                    ->from('hinhanhsanpham as ha')
                    ->whereColumn('ha.SanPhamID', 'sp.SanPhamID')
                    ->where('ha.AnhDaiDien', 1)
                    ->whereNotNull('ha.DuongDanAnh')
                    ->where('ha.DuongDanAnh', '!=', '');
            })

            // Giá bán phải hợp lệ
            ->where('bt.GiaBienThe', '>', 0)

            // Chỉ lấy sản phẩm còn hàng
            ->whereRaw("($available) > 0")

            // Tìm kiếm theo tên sản phẩm hoặc SKU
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

            // Lấy ảnh đại diện sản phẩm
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

    public function replacementOptions(): Collection
    {
        // Popup chỉ liệt kê yêu cầu đổi hàng đã nhận hàng và chưa có đơn thay thế còn hiệu lực.
        // Khi tạo đơn, service kiểm tra lại các điều kiện trong giao dịch.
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

            // Thông tin nhận hàng lấy từ đơn gốc. Giá lúc mua và số lượng thực nhận dùng để đối chiếu trên popup.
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
