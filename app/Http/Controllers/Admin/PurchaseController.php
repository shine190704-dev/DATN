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
use App\Services\PurchaseService;
use Illuminate\Http\Request;
use Carbon\Carbon;

class PurchaseController extends Controller
{
    // Admin và Nhân viên được quản lý nhập hàng nếu tài khoản đang hoạt động và vai trò khớp session.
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

        $manager = $this->authorizePurchaseManager();
        $managerName = trim($manager->Ho . ' ' . $manager->Ten);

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

                // Mã PN01 được tạo từ ID nên tìm theo đúng mã hiển thị này.
                if (preg_match('/^PN(\d+)$/i', $search, $matches)) {
                    $q->orWhere('PhieuNhapHangID', (int) $matches[1]);
                }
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
                    'SoLuong'
                )->with('lastImportDetail')
                    ->orderBy('BienTheID');
            }])
            ->orderBy('TenSanPham')
            ->get();

        return view('admin.purchase', compact(
            'managerName',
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

    // Lập phiếu nhập và cập nhật kho
    public function store(Request $request, PurchaseService $purchases)
    {
        $manager = $this->authorizePurchaseManager();

        $data = $request->validate([
            'requestId' => 'required|uuid:4',
            'NhaCungCapID' => 'required|integer|min:1',
            'GhiChu' => 'nullable|string|max:1000',
            'items' => 'required|array|list|min:1',
            'items.*' => 'required|array',
            'items.*.type' => 'required|in:existing,new',
            'items.*.SoLuongNhap' => 'required|integer|min:1|max:1000000',
            'items.*.GiaNhap' => 'required|integer|min:1|max:999999999999',
            'items.*.BienTheID' => 'exclude_unless:items.*.type,existing|required|integer|min:1|distinct',
            'items.*.TenSanPham' => 'exclude_unless:items.*.type,new|required|string|max:200',
            'items.*.DanhMucID' => 'exclude_unless:items.*.type,new|required|integer|min:1',
            'items.*.ThuongHieuID' => 'exclude_unless:items.*.type,new|required|integer|min:1',
            'items.*.MauSac' => 'exclude_unless:items.*.type,new|required|string|max:50',
            'items.*.KichThuoc' => 'exclude_unless:items.*.type,new|required|string|max:50',
        ], [
            'requestId.required' => 'Vui lòng tải lại trang trước khi nhập hàng.',
            'items.required' => 'Vui lòng thêm hàng nhập.',
            'items.*.BienTheID.distinct' => 'Biến thể đã có trong danh sách nhập hàng.',
            'items.*.SoLuongNhap.*' => 'Số lượng nhập không hợp lệ.',
            'items.*.GiaNhap.*' => 'Giá nhập không hợp lệ.',
        ]);

        $receipt = $purchases->receive($data, (int) $manager->getKey());
        $message = $receipt->wasRecentlyCreated
            ? 'Nhập hàng thành công!'
            : 'Phiếu nhập ' . $receipt->MaPhieuNhapHang . ' đã được lưu trước đó.';

        // Giữ thông báo cho lần tải lại danh sách ngay sau khi lưu phiếu.
        $request->session()->flash('purchase_success', $message);

        return response()->json([
            'success' => true,
            'message' => $message,
            'PhieuNhapHangID' => $receipt->getKey(),
            'MaPhieuNhapHang' => $receipt->MaPhieuNhapHang,
        ], $receipt->wasRecentlyCreated ? 201 : 200);
    }
}
