<?php

namespace App\Http\Controllers\user\Account;


use App\Models\DanhMuc;
use App\Models\ChiTietDonHang;
use App\Models\DanhGia;
use App\Models\DonHang;
use App\Models\NguoiDung;
use App\Http\Controllers\Controller;
use App\Services\OrderStatusService;
use App\Services\OrderReturnStatusService;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    // Trạng thái trong lịch sử dùng để dựng 3 mốc thời gian của đơn hàng.
    private const TIMELINE_STATUSES = [
        'ThoiGianDangGiao' => ['DangGiao', 'DangGiaoHang', 'Đang giao hàng'],
        'ThoiGianDaGiao' => ['DaGiao', 'Đã giao'],
    ];

    // =========================================================
    // CÁC TAB TRÊN GIAO DIỆN
    // =========================================================

        private const TABS = [

        // Đơn mới
            'ChoXacNhan' => [
                'MoiTao',
                'ChoXacNhan',
                'Chờ xác nhận',
            ],

         // Đã xác nhận
            'DaXacNhan' => [
            'DaXacNhan',
            'Đã xác nhận',
         ],

            // Đang giao
            'DangGiao' => [
                'DangGiao',
                'DangGiaoHang',
                'Đang giao hàng',
            ],

            'DaGiao' => [
                'DaGiao',
                'Đã giao',
            ],

            // Đã nhận
            'HoanThanh' => [
                'HoanThanh',
                'Hoàn thành',
            ],

            // Đã hủy
            'DaHuy' => [
                'DaHuy',
                'Đã hủy',
            ],
        ];

    // =========================================================
    // DANH SÁCH ĐƠN HÀNG CỦA TÔI
    // =========================================================

    public function index(OrderReturnStatusService $returnStatuses)
    {
        // Chưa đăng nhập
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $nguoiDungID = (int) session('NguoiDungID');

        $status = request('status');
        $search = trim((string) request('search', ''));


        // =====================================================
        // THÔNG TIN NGƯỜI DÙNG
        // =====================================================

        $user = NguoiDung::query()->from('NguoiDung')
            ->where('NguoiDungID', $nguoiDungID)
            ->first();


        // =====================================================
        // DANH MỤC CHO NAVBAR
        // =====================================================

        $danhMucs = DanhMuc::query()
            ->get();


        // =====================================================
        // LẤY ĐƠN HÀNG
        // =====================================================

        $orderStatusCounts = DonHang::query()->from('DonHang')
            ->where('NguoiDungID', $nguoiDungID)
            ->select(
                'TrangThai',
                DB::raw('COUNT(*) as total') // đếm số đơn  hàng
            )
            ->groupBy('TrangThai')
            ->pluck('total', 'TrangThai');

        $orderCounts = [
            'TatCa' => $orderStatusCounts->sum(),
            'ChoXacNhan' => $this->countStatuses(
                $orderStatusCounts,
                self::TABS['ChoXacNhan']
            ),
            'DaXacNhan' => $this->countStatuses(
                $orderStatusCounts,
                self::TABS['DaXacNhan']
            ),
            'DangGiao' => $this->countStatuses(
                $orderStatusCounts,
                self::TABS['DangGiao']
            ),
            'DaGiao' => $this->countStatuses(
                $orderStatusCounts,
                self::TABS['DaGiao']
            ),
            'HoanThanh' => $this->countStatuses(
                $orderStatusCounts,
                self::TABS['HoanThanh']
            ),
            'DaHuy' => $this->countStatuses(
                $orderStatusCounts,
                self::TABS['DaHuy']
            ),
        ];

        $orders = DonHang::query()->from('DonHang')
            ->where('NguoiDungID', $nguoiDungID)

            ->when(
                isset(self::TABS[$status]),
                function ($query) use ($status) {
                    $query->whereIn(
                        'TrangThai',
                        self::TABS[$status]
                    );
                }
            )
            ->when($search !== '', function ($query) use ($search) {
                $query->whereExists(function ($itemQuery) use ($search) {
                    $like = "%{$search}%";

                    $itemQuery->selectRaw('1')
                        ->from('chitietdonhang as ct')
                        ->leftJoin('bienthe as bt', 'bt.BienTheID', '=', 'ct.BienTheID')
                        ->leftJoin('sanpham as sp', 'sp.SanPhamID', '=', 'ct.SanPhamID')
                        ->whereColumn('ct.DonHangID', 'DonHang.DonHangID')
                        ->where(function ($match) use ($like) {
                            $match->where('ct.TenSanPham', 'like', $like)
                                ->orWhere('bt.MaSKU', 'like', $like)
                                ->orWhere('sp.MaSKU', 'like', $like);
                        });
                });
            })

            ->orderByDesc('DonHangID')
            ->get();

        $this->attachOrderTimeline($orders);


        // =====================================================
        // LẤY SẢN PHẨM TRONG ĐƠN
        // =====================================================

        $items = ChiTietDonHang::query()->from('ChiTietDonHang')
            ->whereIn(
                'DonHangID',
                $orders->pluck('DonHangID') //Lấy ra danh sách mã đơn
            )

            ->select(
                'ChiTietDonHangID',
                'DonHangID',
                'SanPhamID',
                'TenSanPham',
                'MauSac',
                'KichThuoc',
                'HinhAnh',
                'SoLuong',
                'GiaTaiThoiDiemMua'
            )

            ->get();

        $returnStatuses->attach($orders, $items);
        $items = $items->groupBy('DonHangID');

        $reviewedItems = DanhGia::query()->from('DanhGia')
            ->where('NguoiDungID', $nguoiDungID)
            ->whereIn('DonHangID', $orders->pluck('DonHangID'))
            ->get(['DonHangID', 'SanPhamID'])
            ->mapWithKeys(function ($review) {
                return [
                    $review->DonHangID . ':' . $review->SanPhamID => true,
                ];
            });


        // =====================================================
        // GOM SẢN PHẨM VÀO TỪNG ĐƠN ĐÃ LỌC PHÍA TRÊN
        // =====================================================

        $orders->transform(function ($order) use ($items, $reviewedItems) {

            $order->items = $items->get(
                $order->DonHangID,
                collect()
            )->map(function ($item) use ($order, $reviewedItems) {
                $item->daDanhGia = $reviewedItems->has(
                    $order->DonHangID . ':' . $item->SanPhamID
                );

                return $item;
            });

            return $order;
        });


        // =====================================================
        // TRẢ VỀ VIEW
        // =====================================================

        return view(
            'user.account.orders',
            compact(
                'user',
                'danhMucs',
                'orders',
                'orderCounts',
                'search'
            )
        );
    }

    private function countStatuses($counts, array $statuses)
    {
        return collect($statuses)
            ->sum(function ($status) use ($counts) {
                return (int) ($counts[$status] ?? 0);
            });
    }

    /** Gắn thời gian trạng thái vào từng đơn để view chỉ việc hiển thị. */
    private function attachOrderTimeline($orders): void
    {
        if ($orders->isEmpty()) {
            return;
        }

        $histories = DB::table('lichsudonhang')
            ->whereIn('DonHangID', $orders->pluck('DonHangID'))
            ->whereIn('TrangThaiMoi', array_merge(...array_values(self::TIMELINE_STATUSES)))
            ->orderBy('LichSuDonHangID')
            ->get()
            ->groupBy('DonHangID');

        foreach ($orders as $order) {
            $rows = $histories->get($order->DonHangID, collect());
            $order->ThoiGianDatHang = $order->NgayTao;

            foreach (self::TIMELINE_STATUSES as $field => $statuses) {
                $order->{$field} = $rows
                    ->first(fn ($row) => in_array($row->TrangThaiMoi, $statuses, true))
                    ?->NgayCapNhat;
            }
        }
    }


    // =========================================================
    // KHÁCH HỦY ĐƠN
    // Đơn COD được hủy trước khi chuyển sang giao hàng.
    // =========================================================

    public function cancel(
        OrderStatusService $service,
        $id
    ) {
        if (! session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $nguoiDungID = (int) session('NguoiDungID');
        $ok = $service->change(
            (int) $id,
            'DaHuy',
            'khach_hang',
            'Khách hủy đơn',
            $nguoiDungID
        );

        return redirect()
            ->route('order.index')
            ->with(
                $ok ? 'success' : 'error',
                $ok
                    ? 'Đã hủy đơn hàng.'
                    : 'Không thể hủy đơn hàng này vì đơn đã chuyển giao, đã thanh toán hoặc không còn hợp lệ.'
            );
    }


    // =========================================================
    // KHÁCH XÁC NHẬN ĐÃ NHẬN HÀNG
    //
    // DaGiao -> HoanThanh
    // =========================================================

    public function receive(
        OrderStatusService $service,
        $id
    ) {
        // Chưa đăng nhập
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $nguoiDungID = (int) session('NguoiDungID');


        // =====================================================
        // CHUYỂN:
        // DaGiao -> HoanThanh
        // =====================================================

        try {
            $ok = $service->change((int) $id, 'HoanThanh', 'khach_hang', 'Khách xác nhận đã nhận hàng', $nguoiDungID);
        } catch (\Illuminate\Validation\ValidationException $e) {
            report($e);
            return redirect()->route('order.index')->with('error', 'Đơn đổi hàng cần được cửa hàng đối soát trước khi hoàn thành.');
        }

        $alreadyReceived = !$ok && DonHang::query()
            ->where('DonHangID', (int) $id)
            ->where('NguoiDungID', $nguoiDungID)
            ->whereIn('TrangThai', ['HoanThanh', 'Hoàn thành'])
            ->exists();


        // =====================================================
        // THÔNG BÁO
        // =====================================================

        return redirect()
            ->route('order.index')
            ->with(
                $ok || $alreadyReceived ? 'success' : 'error',
                $alreadyReceived
                    ? 'Đơn hàng đã được xác nhận nhận hàng trước đó.'
                    : ($ok
                        ? 'Cảm ơn bạn! Đơn hàng đã hoàn tất, bạn có thể đánh giá sản phẩm.'
                        : 'Không thể xác nhận đơn hàng này.')
            );
    }


    



}
