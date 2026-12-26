<?php

namespace App\Http\Controllers\Admin;

use App\Models\BienThe;
use App\Models\DonHang;
use App\Models\NguoiDung;
use App\Models\SanPham;
use App\Models\YeuCauDoiTra;
use App\Http\Controllers\Controller;
use App\Services\NetSales;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

class AdminOverviewController extends Controller
{
    private const NGUONG_SAP_HET_MAC_DINH = 5;
    private const SAN_PHAM_DANG_BAN = 'HoatDong';

    private const TRANG_THAI_HOAN_THANH = [
        'HoanThanh', 'Hoàn thành'
    ];

    public function index(Request $request)
    {
        // Kiểm tra đăng nhập và quyền
        if ($redirect = $this->kiemTraTruyCap($request)) {
            return $redirect;
        }

        // Phiên quản trị hợp lệ chưa đủ để xem thống kê. Chỉ Admin được vào trang này.
        abort_unless(
            $request->session()->get('AdminVaiTro') === 'Admin',
            403,
            'Chỉ Admin được xem thống kê.'
        );

        $laAdmin = true;

        // Khoảng thời gian thống kê
        $macDinhTu = now()->subDays(29)->toDateString();
        $macDinhDen = now()->toDateString();
        $ngayCuoiNam = now()->endOfYear()->toDateString();

        $tuNgayNhap = $request->input('tu_ngay');
        $denNgayNhap = $request->input('den_ngay');

        $validator = Validator::make([
            'tu_ngay' => $tuNgayNhap,
            'den_ngay' => $denNgayNhap,
        ], [
            'tu_ngay' => ['nullable', 'date_format:d/m/Y'],
            'den_ngay' => ['nullable', 'date_format:d/m/Y'],
        ]);

        $dateRangeError = null;
        $tuNgay = $macDinhTu;
        $denNgay = $macDinhDen;

        if ($validator->fails()) {
            $dateRangeError = 'Khoảng thời gian không hợp lệ';
        } else {
            $denNgay = $denNgayNhap
                ? Carbon::createFromFormat('d/m/Y', $denNgayNhap)
                    ->format('Y-m-d')
                : $macDinhDen;

            $tuNgay = $tuNgayNhap
                ? Carbon::createFromFormat('d/m/Y', $tuNgayNhap)
                    ->format('Y-m-d')
                : Carbon::parse($denNgay)
                    ->subDays(29)
                    ->toDateString();

            // Cho phép thống kê trong cùng một ngày
            if (
                $tuNgay > $denNgay ||
                $tuNgay > $ngayCuoiNam ||
                $denNgay > $ngayCuoiNam
            ) {
                $dateRangeError = 'Khoảng thời gian không hợp lệ';
            }
        }

        if ($dateRangeError) {
            $tuThoiDiem = '1970-01-01 00:00:00';
            $denThoiDiemLoaiTru = '1970-01-01 00:00:00';
        } else {
            $tuThoiDiem = $tuNgay . ' 00:00:00';

            $denThoiDiemLoaiTru = Carbon::parse($denNgay)
                ->addDay()
                ->startOfDay()
                ->toDateTimeString();
        }

        // Đơn hàng trong kỳ thống kê
        $ordersInPeriod = function () use (
            $tuThoiDiem,
            $denThoiDiemLoaiTru
        ) {
            return DonHang::query()
                ->where('NgayTao', '>=', $tuThoiDiem)
                ->where('NgayTao', '<', $denThoiDiemLoaiTru)
                ->visibleToAdmin();
        };

        // Đơn hoàn thành và đã thanh toán
        $replacementReady = DonHang::supportsReplacement();
        $completedOrders = function () use ($ordersInPeriod, $replacementReady) {
            return $ordersInPeriod()
                ->when($replacementReady, fn ($query) => $query->where('LoaiDonHang', DonHang::TYPE_PURCHASE))
                ->whereIn(
                    'TrangThai',
                    self::TRANG_THAI_HOAN_THANH
                )
                ->whereIn(
                    'TrangThaiThanhToan',
                    DonHang::PAID_STATUSES
                );
        };

        // Thong ke don hang theo cac nhom trang thai dang dung trong trang quan ly.
        $donHangTheoTrangThai = [
            ['label' => 'Đơn mới', 'statuses' => ['MoiTao', 'ChoXacNhan', 'Chờ xác nhận'], 'tone' => 'default'],
            ['label' => 'Đã xác nhận', 'statuses' => ['DaXacNhan', 'Đã xác nhận'], 'tone' => 'default'],
            ['label' => 'Đang giao', 'statuses' => ['DangGiao', 'DangGiaoHang', 'Đang giao hàng'], 'tone' => 'default'],
            ['label' => 'Hoàn thành', 'statuses' => ['HoanThanh', 'Hoàn thành'], 'tone' => 'complete'],
            ['label' => 'Đã hủy', 'statuses' => ['DaHuy', 'Đã hủy'], 'tone' => 'cancelled'],
            ['label' => 'Đã giao', 'statuses' => ['DaGiao', 'Đã giao', 'Đã giao thành công'], 'tone' => 'default'],
        ];

        foreach ($donHangTheoTrangThai as &$nhom) {
            $nhom['count'] = (clone $ordersInPeriod())
                ->whereIn('TrangThai', $nhom['statuses'])
                ->count();
        }
        unset($nhom);

        // Yeu cau doi tra duoc thong ke theo ngay khach gui yeu cau.
        $yeuCauTrongKy = YeuCauDoiTra::query()
            ->where('NgayYeuCau', '>=', $tuThoiDiem)
            ->where('NgayYeuCau', '<', $denThoiDiemLoaiTru);

        $yeuCauTheoLoai = [
            'doiHang' => (clone $yeuCauTrongKy)->where('LoaiYeuCau', 'DoiHang')->count(),
            'traHang' => (clone $yeuCauTrongKy)->where('LoaiYeuCau', 'TraHang')->count(),
        ];

        $yeuCauTheoTrangThai = [];
        foreach ([
            YeuCauDoiTra::STATUS_PENDING => 'Chờ xử lý',
            YeuCauDoiTra::STATUS_APPROVED => 'Đã xác nhận',
            YeuCauDoiTra::STATUS_RECEIVED => 'Đã nhận hàng trả về',
            YeuCauDoiTra::STATUS_COMPLETED => 'Hoàn thành',
            YeuCauDoiTra::STATUS_REJECTED => 'Từ chối',
            YeuCauDoiTra::STATUS_CANCELED => 'Đã hủy',
        ] as $trangThai => $nhan) {
            $yeuCauTheoTrangThai[] = [
                'label' => $nhan,
                'count' => (clone $yeuCauTrongKy)
                    ->whereIn('TrangThai', YeuCauDoiTra::STATUS_VALUES[$trangThai])
                    ->count(),
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | THỐNG KÊ TỔNG QUAN
        |--------------------------------------------------------------------------
        */

        $refundsInPeriod = YeuCauDoiTra::query()->where('LoaiYeuCau', 'TraHang')
            ->where('TrangThai', YeuCauDoiTra::STATUS_COMPLETED)
            ->where('NgayHoanTat', '>=', $tuThoiDiem)->where('NgayHoanTat', '<', $denThoiDiemLoaiTru)
            ->sum('SoTienHoan');
        $thongKe = [
            // Doanh thu là tiền hàng sau giảm giá, không gồm phí vận chuyển.
            // Hoàn tiền được trừ ở kỳ xác nhận hoàn tiền thực tế.
            'doanhThu' => (int) $completedOrders()->sum('TongTien')
                - (int) $completedOrders()->sum('PhiVanChuyen')
                - (int) $refundsInPeriod,

            // Đồng bộ với tab Tất cả của quản lý đơn hàng
            'tongDonHang' => $ordersInPeriod()->count(),
            'donHangTheoTrangThai' => $donHangTheoTrangThai,
            'tongYeuCauDoiTra' => (clone $yeuCauTrongKy)->count(),
            'yeuCauTheoLoai' => $yeuCauTheoLoai,
            'yeuCauTheoTrangThai' => $yeuCauTheoTrangThai,

            'khachHangMoi' => NguoiDung::query()
                ->where('VaiTro', 'KhachHang')
                ->where('NgayTao', '>=', $tuThoiDiem)
                ->where('NgayTao', '<', $denThoiDiemLoaiTru)
                ->count(),

            // Yêu cầu đổi trả chưa xử lý
            'hoanTienChoXuLy' => YeuCauDoiTra::query()
                ->whereIn('TrangThai', YeuCauDoiTra::PENDING_STATUSES)
                ->count(),
        ];

        /*
        |--------------------------------------------------------------------------
        | SẢN PHẨM SẮP HẾT HÀNG / HẾT HÀNG
        |--------------------------------------------------------------------------
        */

        $tonKhaDung = 'CAST(bt.SoLuong AS SIGNED)
            - COALESCE(bt.SoLuongTamGiu, 0)';

        $sanPhamSapHet = BienThe::query()
            ->from('bienthe as bt')
            ->join(
                'sanpham as sp',
                'sp.SanPhamID',
                '=',
                'bt.SanPhamID'
            )
            ->where(
                'sp.TrangThai',
                self::SAN_PHAM_DANG_BAN
            )
            ->whereRaw(
                "($tonKhaDung) <= COALESCE(bt.LuongTonKhoThap, ?)",
                [self::NGUONG_SAP_HET_MAC_DINH]
            )
            ->select(
                'sp.TenSanPham as ten',
                'bt.MauSac',
                'bt.KichThuoc'
            )
            ->selectRaw(
                "GREATEST($tonKhaDung, 0) as soLuong"
            )
            ->orderBy('soLuong')
            ->orderBy('bt.BienTheID')
            ->limit(5)
            ->get()
            ->map(fn ($item) => [
                'ten' => $item->ten,
                'bienThe' => trim(
                    $item->MauSac . ' / ' . $item->KichThuoc,
                    ' /'
                ),
                'soLuong' => (int) $item->soLuong,
                'hetHang' => (int) $item->soLuong === 0,
            ]);

        $sanPhamDangBan = SanPham::query()
            ->leftJoinSub(NetSales::byProduct(), 'ban', 'ban.SanPhamID', '=', 'sanpham.SanPhamID')
            ->where('sanpham.TrangThai', self::SAN_PHAM_DANG_BAN)
            ->selectRaw('TenSanPham as ten, COALESCE(ban.daBan, 0) as daBan')
            ->limit(5);

        $dinhDangXepHang = fn ($sanPham) => [
            'ten' => $sanPham->ten,
            'daBan' => (int) $sanPham->daBan,
        ];

        $sanPhamBanChay = (clone $sanPhamDangBan)
            ->where('ban.daBan', '>', 0)
            ->orderByDesc('daBan')
            ->orderBy('sanpham.SanPhamID')
            ->get()
            ->map($dinhDangXepHang);

        $sanPhamBanCham = $sanPhamDangBan
            ->orderBy('daBan')
            ->orderBy('sanpham.SanPhamID')
            ->get()
            ->map($dinhDangXepHang);

        /*
        |--------------------------------------------------------------------------
        | TRẢ DỮ LIỆU VỀ GIAO DIỆN
        |--------------------------------------------------------------------------
        */

        return view('admin.overview', [
            'tuNgay' => $tuNgay,
            'denNgay' => $denNgay,

            'tuNgayForm' => is_string($tuNgayNhap)
                ? $tuNgayNhap
                : Carbon::parse($tuNgay)->format('d/m/Y'),

            'denNgayForm' => is_string($denNgayNhap)
                ? $denNgayNhap
                : Carbon::parse($denNgay)->format('d/m/Y'),

            'dateRangeError' => $dateRangeError,
            'laAdmin' => $laAdmin,
            'thongKe' => $thongKe,
            'sanPhamSapHet' => $sanPhamSapHet,
            'sanPhamBanChay' => $sanPhamBanChay,
            'sanPhamBanCham' => $sanPhamBanCham,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | KIỂM TRA ĐĂNG NHẬP VÀ PHÂN QUYỀN
    |--------------------------------------------------------------------------
    */

    private function kiemTraTruyCap(Request $request)
    {
        $session = $request->session();

        if (!$session->has('AdminNguoiDungID')) {
            return redirect()
                ->route('admin.login')
                ->withErrors([
                    'email' => 'Vui lòng đăng nhập để truy cập khu vực quản trị.',
                ]);
        }

        $vaiTro = $session->get('AdminVaiTro');

        // Tài khoản đang hoạt động và vai trò trong CSDL phải khớp với phiên đăng nhập.
        $taiKhoan = NguoiDung::query()
            ->where(
                'NguoiDungID',
                $session->get('AdminNguoiDungID')
            )
            ->where('TrangThai', 'HoatDong')
            ->where('VaiTro', $vaiTro)
            ->exists();

        if (
            !in_array($vaiTro, ['Admin', 'NhanVien'], true)
            || !$taiKhoan
        ) {
            // Xóa thông tin phiên cũ khi quyền hoặc trạng thái tài khoản đã thay đổi.
            $session->forget([
                'AdminNguoiDungID',
                'AdminHo',
                'AdminTen',
                'AdminEmail',
                'AdminVaiTro',
            ]);

            return redirect()
                ->route('admin.login')
                ->withErrors([
                    'email' => 'Tài khoản không có quyền truy cập khu vực quản trị.',
                ]);
        }

        return null;
    }
}
