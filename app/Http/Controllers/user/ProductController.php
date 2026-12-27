<?php

namespace App\Http\Controllers\user;


use App\Models\BienThe;
use App\Models\DanhMuc;
use App\Models\DanhGia;
use App\Models\DanhSachYeuThich;
use App\Models\HinhAnhSanPham;
use App\Models\SanPham;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    // =========================
    // CHI TIẾT SẢN PHẨM
    // =========================
    public function detail(int $id)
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
