<?php

namespace App\Http\Controllers\user;


use App\Models\BienThe;
use App\Models\DanhMuc;
use App\Models\DanhGia;
use App\Models\DanhSachYeuThich;
use App\Models\HinhAnhSanPham;
use App\Models\SanPham;
use App\Http\Controllers\Controller;
use App\Services\NetSales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    // =========================
    // TÌM KIẾM SẢN PHẨM
    // =========================
    // =========================
// TÌM KIẾM SẢN PHẨM
// =========================
public function search(Request $request)
{
    $keyword = trim((string) $request->query('keyword', ''));

    $products = SanPham::query()->from('SanPham')
        ->leftJoinSub(NetSales::byProduct(), 'ban', 'ban.SanPhamID', '=', 'SanPham.SanPhamID')
        ->leftJoin('HinhAnhSanPham', function ($join) {
            $join->on(
                'SanPham.SanPhamID',
                '=',
                'HinhAnhSanPham.SanPhamID'
            )->where('HinhAnhSanPham.AnhDaiDien', 1);
        })

        // LẤY ĐIỂM ĐÁNH GIÁ
        ->leftJoin('DanhGia as dg', function ($join) {
            $join->on(
                'SanPham.SanPhamID',
                '=',
                'dg.SanPhamID'
            )->where(
                'dg.TrangThai',
                'HienThi'
            );
        })

        ->where('SanPham.TrangThai', 'HoatDong')

        ->when($keyword !== '', function ($query) use ($keyword) {
            $query->where(function ($productQuery) use ($keyword) {
                $productQuery
                    ->where(
                        'SanPham.TenSanPham',
                        'like',
                        '%' . $keyword . '%'
                    )
                    ->orWhere(
                        'SanPham.SanPhamID',
                        $keyword
                    );
            });
        })

        ->select(
            'SanPham.*',
            'HinhAnhSanPham.DuongDanAnh as HinhAnh',

            // Điểm trung bình
            DB::raw(
                'COALESCE(AVG(dg.DiemDanhGia), 0) as DiemTrungBinh'
            ),

            // Số lượt đánh giá
            DB::raw(
                'COUNT(dg.DanhGiaID) as SoLuotDanhGia'
            )
        )

        ->groupBy(
            'SanPham.SanPhamID',
            'HinhAnhSanPham.DuongDanAnh'
        )

        ->orderByRaw('COALESCE(MAX(ban.daBan), 0) DESC')
        ->get();


    $favoriteProductIds = session()->has('NguoiDungID')
        ? DanhSachYeuThich::query()->from('danhsachyeuthich')
            ->where(
                'NguoiDungID',
                session('NguoiDungID')
            )
            ->pluck('SanPhamID')
        : collect();


    return view(
        'user.products.product-search',
        compact(
            'keyword',
            'products',
            'favoriteProductIds'
        )
    );
}


    // =========================
    // CHI TIẾT SẢN PHẨM
    // =========================
    public function detail($id)
    {
        // =========================
        // LẤY THÔNG TIN SẢN PHẨM
        // =========================

        $product = SanPham::query()->from('SanPham')
            ->where('SanPhamID', $id)
            ->where('TrangThai', 'HoatDong')
            ->first();


        // Không tìm thấy sản phẩm
        if (!$product) {
            abort(404);
        }


        // =========================
        // LẤY TẤT CẢ HÌNH ẢNH
        // =========================

        $images = HinhAnhSanPham::query()->from('HinhAnhSanPham')
            ->where('SanPhamID', $id)
            ->orderByDesc('AnhDaiDien')
            ->orderBy('HinhAnhSanPhamID')
            ->get();

        $variants = BienThe::query()->from('bienthe')
            ->where('SanPhamID', $id)
            ->orderBy('BienTheID')
            ->get();



            // =========================================
        // LẤY ĐIỂM ĐÁNH GIÁ SẢN PHẨM
        // =========================================
        $rating = DanhGia::query()->from('DanhGia')
            ->where('SanPhamID', $id)
            ->where('TrangThai', 'HienThi')
            ->select(
                DB::raw('COALESCE(AVG(DiemDanhGia), 0) as DiemTrungBinh'),
                DB::raw('COUNT(DanhGiaID) as SoLuotDanhGia')
        )
            ->first();

        $reviews = DanhGia::query()->from('DanhGia as dg')
            ->join('NguoiDung as nd', 'nd.NguoiDungID', '=', 'dg.NguoiDungID')
            ->where('dg.SanPhamID', $id)
            ->where('dg.TrangThai', 'HienThi')
            ->select(
                'dg.DanhGiaID',
                'dg.DiemDanhGia',
                'dg.BinhLuan',
                'dg.NgayTao',
                'nd.Ho',
                'nd.Ten'
            )
            ->orderByDesc('dg.DanhGiaID')
            ->get();

            

        // =========================
        // LẤY DANH MỤC CHO NAVBAR
        // =========================

        $danhMucs = DanhMuc::query()
            ->where('TrangThai', 'HoatDong')
            ->get();


        // =========================
        // KIỂM TRA YÊU THÍCH
        // =========================

        $isFavorite = false;

        if (session()->has('NguoiDungID')) {

            $isFavorite = DanhSachYeuThich::query()->from('danhsachyeuthich')
                ->where(
                    'NguoiDungID',
                    session('NguoiDungID')
                )
                ->where(
                    'SanPhamID',
                    $id
                )
                ->exists();
        }


        // =========================
        // TRẢ VỀ TRANG CHI TIẾT
        // =========================

        return view(
            'user.products.product-detail',
            compact(
                'product',
                'images',
                'variants',
                'danhMucs',
                'isFavorite',
                'rating',
                'reviews'
            )
        );
    }
}
