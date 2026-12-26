<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NguoiDung;
use App\Services\OverviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

class AdminOverviewController extends Controller
{
    private const SO_NGAY_MAC_DINH = 30;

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

        $khoangNgay = $this->docKhoangNgay($request);

        // Ngày nhập sai thì báo lỗi và hiển thị số liệu 30 ngày gần nhất.
        [$tuNgay, $denNgay] = $khoangNgay ?? $this->khoangMacDinh(now());
        $overview = new OverviewService($tuNgay->toDateString(), $denNgay->toDateString());

        return view('admin.overview', [
            'tuNgay' => $tuNgay,
            'denNgay' => $denNgay,
            'tuNgayForm' => $this->giaTriONhap($request, 'tu_ngay', $tuNgay),
            'denNgayForm' => $this->giaTriONhap($request, 'den_ngay', $denNgay),
            'dateRangeError' => $khoangNgay ? null : 'Khoảng thời gian không hợp lệ',
            'chonNhanh' => $this->chonNhanh($tuNgay, $denNgay),
            'thongKe' => $overview->tongQuan(),
            'bieuDo' => $overview->bieuDoDoanhThu(),
            'sanPhamSapHet' => $overview->tonKhoThap(),
            'sanPhamBanChay' => $overview->sanPhamBanChay(),
            'sanPhamBanCham' => $overview->sanPhamBanCham(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | KHOẢNG THỜI GIAN THỐNG KÊ
    |--------------------------------------------------------------------------
    */

    /** @return array{Carbon, Carbon}|null null khi ngày nhập không hợp lệ */
    private function docKhoangNgay(Request $request): ?array
    {
        $validator = Validator::make($request->only('tu_ngay', 'den_ngay'), [
            'tu_ngay' => ['nullable', 'date_format:d/m/Y'],
            'den_ngay' => ['nullable', 'date_format:d/m/Y'],
        ]);

        if ($validator->fails()) {
            return null;
        }

        $docNgay = fn (string $o) => $request->input($o)
            ? Carbon::createFromFormat('!d/m/Y', $request->input($o))
            : null;

        [$tuMacDinh, $denNgay] = $this->khoangMacDinh($docNgay('den_ngay') ?? now());
        $tuNgay = $docNgay('tu_ngay') ?? $tuMacDinh;

        return $tuNgay <= $denNgay && $denNgay <= now()->endOfYear() ? [$tuNgay, $denNgay] : null;
    }

    private function khoangMacDinh(Carbon $denNgay): array
    {
        $denNgay = $denNgay->copy()->startOfDay();

        return [$denNgay->copy()->subDays(self::SO_NGAY_MAC_DINH - 1), $denNgay];
    }

    private function giaTriONhap(Request $request, string $o, Carbon $macDinh): string
    {
        $giaTri = $request->input($o);

        return is_string($giaTri) ? $giaTri : $macDinh->format('d/m/Y');
    }

    private function chonNhanh(Carbon $tuNgay, Carbon $denNgay): array
    {
        $homNay = now()->startOfDay();

        return collect([
            'Hôm nay' => $homNay->copy(),
            '7 ngày' => $homNay->copy()->subDays(6),
            '30 ngày' => $homNay->copy()->subDays(29),
            'Tháng này' => $homNay->copy()->startOfMonth(),
            'Năm nay' => $homNay->copy()->startOfYear(),
        ])->map(fn (Carbon $tu, string $nhan) => [
            'nhan' => $nhan,
            'url' => route('admin.overview', [
                'tu_ngay' => $tu->format('d/m/Y'),
                'den_ngay' => $homNay->format('d/m/Y'),
            ]),
            'dangChon' => $tu->isSameDay($tuNgay) && $homNay->isSameDay($denNgay),
        ])->values()->all();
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
