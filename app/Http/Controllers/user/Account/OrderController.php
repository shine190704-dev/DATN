<?php

namespace App\Http\Controllers\user\Account;


use App\Models\DanhMuc;
use App\Models\ChiTietDonHang;
use App\Models\DanhGia;
use App\Models\DonHang;
use App\Models\NguoiDung;
use App\Http\Controllers\Controller;
use App\Services\OrderStatusService;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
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

    public function index()
    {
        // Chưa đăng nhập
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $nguoiDungID = (int) session('NguoiDungID');

        $status = request('status');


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
                DB::raw('COUNT(*) as total')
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

            ->orderByDesc('DonHangID')
            ->get();


        // =====================================================
        // LẤY SẢN PHẨM TRONG ĐƠN
        // =====================================================

        $items = ChiTietDonHang::query()->from('ChiTietDonHang')
            ->whereIn(
                'DonHangID',
                $orders->pluck('DonHangID')
            )

            ->select(
                'DonHangID',
                'SanPhamID',
                'TenSanPham',
                'MauSac',
                'KichThuoc',
                'HinhAnh',
                'SoLuong',
                'GiaTaiThoiDiemMua'
            )

            ->get()

            ->groupBy('DonHangID');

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
        // GẮN SẢN PHẨM VÀO TỪNG ĐƠN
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
                'orderCounts'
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


    // =========================================================
    // KHÁCH HỦY ĐƠN
    // Chỉ được hủy khi đơn vẫn còn là MoiTao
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
                    : 'Không thể hủy đơn hàng này vì đơn đã được xác nhận, đã thanh toán Online hoặc không tồn tại.'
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
