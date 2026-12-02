<?php

namespace App\Http\Controllers\user;


use App\Models\DanhMuc;
use App\Models\DanhSachYeuThich;
use App\Models\SanPham;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class CategoryController extends Controller
{
    // =========================================
    // LẤY DANH MỤC CHO NAVBAR
    // =========================================
    private function getDanhMucs()
    {
        return DanhMuc::query()
            ->where('TrangThai', 'HoatDong')
            ->get();
    }


    // =========================================
    // KHÁM PHÁ TẤT CẢ
    // =========================================
    public function all()
{
    $danhMucs = $this->getDanhMucs();

    $query = SanPham::query()->from('SanPham')
        ->where('SanPham.TrangThai', 'HoatDong')
        ->select('SanPham.*')
        ->selectSub($this->subQueryHinhAnh(), 'HinhAnh')
        ->selectSub($this->subQueryDiemTrungBinh(), 'DiemTrungBinh');

    $products = $this->applySort($query)->get();
    $favoriteProductIds = $this->getFavoriteProductIds();

    return view(
        'user.products.product-all',
        compact('danhMucs', 'products', 'favoriteProductIds')
    );
}


    // =========================================
// SẢN PHẨM MỚI - TRONG VÒNG 30 NGÀY
// =========================================
public function newProducts()
{
    $danhMucs = $this->getDanhMucs();

    $query = SanPham::query()->from('SanPham')
        ->where('SanPham.TrangThai', 'HoatDong')

        // Chỉ lấy sản phẩm được tạo trong 30 ngày gần nhất
        ->where(
            'SanPham.NgayMoBan',
            '>=',
            now()->subDays(30)
        )
        ->where('SanPham.NgayMoBan', '<=', now())

        ->select('SanPham.*')

        // Lấy ảnh đại diện
        ->selectSub(
            $this->subQueryHinhAnh(),
            'HinhAnh'
        )

        ->selectSub(
            $this->subQueryDiemTrungBinh(),
            'DiemTrungBinh'
        )

        ;

    $products = $this->applySort($query, 'SanPham.NgayMoBan')->get();
    $favoriteProductIds = $this->getFavoriteProductIds();

    return view(
        'user.products.product-new',
        compact(
            'danhMucs',
            'products',
            'favoriteProductIds'
        )
    );
}


    // =========================================
    // DANH MỤC
    // =========================================
    public function show($id)
{
    $danhMucs = $this->getDanhMucs();

    // Lấy danh mục đang được chọn
    $danhMuc = DanhMuc::query()
        ->where('DanhMucID', $id)
        ->where('TrangThai', 'HoatDong')
        ->first();

    if (!$danhMuc) {
        abort(404);
    }

    if (mb_strtolower(trim($danhMuc->TenDanhMuc), 'UTF-8') === 'khuyến mãi') {
        return redirect()->route('user.promotion.index');
    }

    // Lấy sản phẩm thuộc danh mục
    $query = SanPham::query()->from('SanPham')
        ->where('SanPham.DanhMucID', $id)
        ->where('SanPham.TrangThai', 'HoatDong')
        ->select('SanPham.*')
        ->selectSub(
            $this->subQueryHinhAnh(),
            'HinhAnh'
        )
        ->selectSub(
            $this->subQueryDiemTrungBinh(),
            'DiemTrungBinh'
        );

    // ================================
    // SẮP XẾP
    // ================================
    $sort = request('sort', 'newest');

    switch ($sort) {

        // MỚI NHẤT
        case 'newest':
            $query->orderByDesc('SanPham.NgayTao')
                  ->orderByDesc('SanPham.SanPhamID');
            break;

        // A - Z
        case 'az':
            $query->orderBy('SanPham.TenSanPham', 'asc');
            break;

        // Z - A
        case 'za':
            $query->orderBy('SanPham.TenSanPham', 'desc');
            break;

        // GIÁ THẤP → CAO
        case 'price_asc':
            $query->orderBy('SanPham.Gia', 'asc');
            break;

        // GIÁ CAO → THẤP
        case 'price_desc':
            $query->orderBy('SanPham.Gia', 'desc');
            break;

        default:
            $query->orderByDesc('SanPham.NgayTao')
                  ->orderByDesc('SanPham.SanPhamID');
            break;
    }

    $products = $query->get();
    $favoriteProductIds = $this->getFavoriteProductIds();

    return view(
        'user.products.product-category',
        compact(
            'danhMucs',
            'danhMuc',
            'products',
            'favoriteProductIds'
        )
    );
}


private function getFavoriteProductIds()
{
    return session()->has('NguoiDungID')
        ? DanhSachYeuThich::query()->from('danhsachyeuthich')
            ->where('NguoiDungID', session('NguoiDungID'))
            ->pluck('SanPhamID')
        : collect();
}



    private function applySort($query, string $newestColumn = 'SanPham.NgayTao')
{
    $sort = request('sort', 'newest');

    switch ($sort) {

    case 'newest':
        $query->orderByDesc($newestColumn)
              ->orderByDesc('SanPham.SanPhamID');
        break;

    case 'az':
        $query->orderBy('SanPham.TenSanPham', 'asc')
              ->orderByDesc($newestColumn)
              ->orderByDesc('SanPham.SanPhamID');
        break;

    case 'za':
        $query->orderBy('SanPham.TenSanPham', 'desc')
              ->orderByDesc($newestColumn)
              ->orderByDesc('SanPham.SanPhamID');
        break;

    case 'price_asc':
        $query->orderBy('SanPham.Gia', 'asc')
              ->orderByDesc($newestColumn)
              ->orderByDesc('SanPham.SanPhamID');
        break;

    case 'price_desc':
        $query->orderBy('SanPham.Gia', 'desc')
              ->orderByDesc($newestColumn)
              ->orderByDesc('SanPham.SanPhamID');
        break;

    default:
        $query->orderByDesc($newestColumn)
              ->orderByDesc('SanPham.SanPhamID');
        break;
}

    return $query;
}


    // =========================================
    // LẤY ẢNH ĐẠI DIỆN SẢN PHẨM
    // =========================================
    private function subQueryHinhAnh()
    {
        return function ($query) {

            $query->from('HinhAnhSanPham')
                ->select('DuongDanAnh')

                ->whereColumn(
                    'HinhAnhSanPham.SanPhamID',
                    'SanPham.SanPhamID'
                )

                ->orderByDesc('AnhDaiDien')
                ->orderBy('HinhAnhSanPhamID')

                ->limit(1);
        };
    }

    private function subQueryDiemTrungBinh()
    {
        return function ($query) {

            $query->from('DanhGia')
                ->selectRaw('COALESCE(AVG(DiemDanhGia), 0)')
                ->whereColumn(
                    'DanhGia.SanPhamID',
                    'SanPham.SanPhamID'
                )
                ->where('DanhGia.TrangThai', 'HienThi');
        };
    }




    public function search()
{
    $danhMucs = $this->getDanhMucs();

    $keyword = trim(request('keyword', ''));

    $products = collect();

    if ($keyword !== '') {

        $products = SanPham::query()->from('SanPham')
            ->where('SanPham.TrangThai', 'HoatDong')

            ->where(function ($query) use ($keyword) {

                $query->where(
                    'SanPham.TenSanPham',
                    'like',
                    '%' . $keyword . '%'
                )

                ->orWhere(
                    'SanPham.MoTa',
                    'like',
                    '%' . $keyword . '%'
                )

                ->orWhere(
                    'SanPham.MaSKU',
                    'like',
                    '%' . $keyword . '%'
                );

            })

            ->orderByDesc('SanPham.NgayTao')
            ->orderByDesc('SanPham.SanPhamID')

            ->select('SanPham.*')

            ->selectSub(
                $this->subQueryHinhAnh(),
                'HinhAnh'
            )

            ->selectSub(
                $this->subQueryDiemTrungBinh(),
                'DiemTrungBinh'
            )

            ->get();
    }

    return view(
        'user.products.product-search',
        compact(
            'danhMucs',
            'products',
            'keyword'
        )
    );
}


    


}