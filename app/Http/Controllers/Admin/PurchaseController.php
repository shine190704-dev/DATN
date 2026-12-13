<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NguoiDung;
use App\Models\PhieuNhapHang;
use App\Models\ChiTietPhieuNhapHang;
use App\Models\NhaCungCap;
use App\Models\SanPham;
use App\Models\DanhMuc;
use App\Models\ThuongHieu;
use Illuminate\Http\Request;
use Carbon\Carbon;

class PurchaseController extends Controller
{
    // Kiểm tra quyền quản lý nhập hàng
    private function authorizePurchaseManager(): NguoiDung
    {
        $nguoiDung = NguoiDung::find(session('AdminNguoiDungID'));

        abort_unless(
            $nguoiDung &&
            $nguoiDung->TrangThai === 'HoatDong' &&
            in_array($nguoiDung->VaiTro, ['Admin', 'NhanVien'], true) &&
            $nguoiDung->VaiTro === session('AdminVaiTro'),
            403,
            'Bạn không có quyền quản lý nhập hàng.'
        );

        return $nguoiDung;
    }

    // Hiển thị danh sách và thống kê
    public function index(Request $request)
    {
        if (!session('AdminNguoiDungID')) {
            return redirect()->route('admin.login');
        }

        $this->authorizePurchaseManager();

        $request->validate([
            'month' => 'nullable|integer|min:1|max:12',
            'year' => 'nullable|integer|min:' . (now()->year - 5)
                . '|max:' . now()->year,
            'search' => 'nullable|string|max:200',
            'nha_cung_cap' => 'nullable|integer|min:1',
        ]);

        $month = (int) $request->input('month', now()->month);
        $year = (int) $request->input('year', now()->year);
        $search = trim($request->input('search') ?? '');
        $nhaCungCapID = $request->input('nha_cung_cap');

        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->addMonth();

        // Lấy phiếu nhập theo tháng và năm
        $query = PhieuNhapHang::query()
            ->where('TrangThai', 'DaNhap')
            ->where('NgayNhapHang', '>=', $start)
            ->where('NgayNhapHang', '<', $end);

        // Thống kê không phụ thuộc tìm kiếm và nhà cung cấp
        $tongPhieuNhap = (clone $query)->count();

        $tongGiaTri = (clone $query)->sum('TongTien');

        $tongSoLuong = ChiTietPhieuNhapHang::query()
            ->whereIn(
                'PhieuNhapHangID',
                (clone $query)->select('PhieuNhapHangID')
            )
            ->sum('SoLuongNhap');

        // Tìm kiếm theo mã phiếu và người nhập
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('MaPhieuNhapHang', 'like', "%{$search}%")
                    ->orWhereHas('nguoiTao', function ($user) use ($search) {
                        $user->whereRaw(
                            "CONCAT_WS(' ', Ho, Ten) LIKE ?",
                            ["%{$search}%"]
                        );
                    });
            });
        }

        // Lọc nhà cung cấp
        if ($nhaCungCapID) {
            $query->where('NhaCungCapID', $nhaCungCapID);
        }

        // Danh sách phiếu nhập
        $phieuNhaps = $query
            ->with(['nhaCungCap', 'nguoiTao'])
            ->orderByDesc('NgayNhapHang')
            ->orderByDesc('PhieuNhapHangID')
            ->paginate(10)
            ->withQueryString();

        // Nhà cung cấp dùng cho bộ lọc và popup
        $nhaCungCaps = NhaCungCap::query()
            ->orderBy('TenNhaCungCap')
            ->get();

        // Danh mục đang hoạt động
        $danhMucs = DanhMuc::query()
            ->where('TrangThai', 'HoatDong')
            ->orderBy('TenDanhMuc')
            ->get();

        // Thương hiệu đang hoạt động
        $thuongHieus = ThuongHieu::query()
            ->where('TrangThai', 'HoatDong')
            ->orderBy('TenThuongHieu')
            ->get();

        // Sản phẩm và biến thể dùng cho popup nhập hàng
        $sanPhams = SanPham::query()
            ->select(
                'SanPhamID',
                'TenSanPham',
                'NhaCungCapID'
            )
            ->whereIn('TrangThai', ['HoatDong', 'ChuaMoBan'])
            ->with(['bienThes' => function ($q) {
                $q->select(
                    'BienTheID',
                    'SanPhamID',
                    'MaSKU',
                    'MauSac',
                    'KichThuoc',
                    'SoLuong',
                    'GiaVon'
                )->orderBy('BienTheID');
            }])
            ->orderBy('TenSanPham')
            ->get();

        return view('admin.purchase', compact(
            'phieuNhaps',
            'tongPhieuNhap',
            'tongSoLuong',
            'tongGiaTri',
            'nhaCungCaps',
            'danhMucs',
            'thuongHieus',
            'sanPhams'
        ));
    }

    // Xem chi tiết phiếu nhập
    public function show(int $id)
    {
        $this->authorizePurchaseManager();

        $phieuNhap = PhieuNhapHang::with([
            'nhaCungCap',
            'nguoiTao',
            'chiTiets.bienThe.sanPham'
        ])
            ->where('TrangThai', 'DaNhap')
            ->findOrFail($id);

        $chiTiets = $phieuNhap->chiTiets->map(function ($item) {
            return [
                'TenSanPham' => $item->bienThe?->sanPham?->TenSanPham ?? '—',
                'MauSac' => $item->bienThe?->MauSac ?? '—',
                'KichThuoc' => $item->bienThe?->KichThuoc ?? '—',
                'SoLuongNhap' => $item->SoLuongNhap,
                'GiaNhap' => $item->GiaNhap,
                'ThanhTien' => $item->ThanhTien,
            ];
        });

        return response()->json([
            'success' => true,
            'phieuNhap' => [
                'PhieuNhapHangID' => $phieuNhap->PhieuNhapHangID,
                'MaPhieuNhapHang' => $phieuNhap->MaPhieuNhapHang,
                'TenNhaCungCap' =>
                    $phieuNhap->nhaCungCap?->TenNhaCungCap ?? '—',
                'NguoiNhap' => $phieuNhap->nguoiTao
                    ? $phieuNhap->nguoiTao->Ho . ' ' .
                      $phieuNhap->nguoiTao->Ten
                    : '—',
                'NgayNhapHang' => $phieuNhap->NgayNhapHang
                    ? Carbon::parse($phieuNhap->NgayNhapHang)
                        ->format('H:i d/m/Y')
                    : '—',
                'GhiChu' => $phieuNhap->GhiChu,
                'TongTien' => $phieuNhap->TongTien,
                'chiTiets' => $chiTiets,
            ]
        ]);
    }

    // Nhập hàng - sẽ kết nối PurchaseService
    public function store(Request $request)
    {
        $this->authorizePurchaseManager();

        return response()->json([
            'success' => false,
            'message' => 'Chức năng nhập hàng đang được hoàn thiện.'
        ], 501);
    }
}