<?php

namespace App\Http\Controllers\user;


use App\Models\DanhMuc;
use App\Models\DanhSachYeuThich;
use App\Models\SanPham;
use App\Http\Controllers\Controller;
use App\Services\NetSales;
use Illuminate\Support\Facades\DB;

class HomeController extends Controller
{
    public function index()
    {
        // =========================================
        // DANH MỤC CHO NAVBAR
        // =========================================
        $danhMucs = DanhMuc::query()
            ->where('TrangThai', 'HoatDong')
            ->get();


        // =========================================
        // SẢN PHẨM NỔI BẬT
        // 8 sản phẩm bán nhiều nhất
        // =========================================
        $sanPhamNoiBat = SanPham::query()->from('SanPham')
            ->leftJoinSub(NetSales::byProduct(), 'ban', 'ban.SanPhamID', '=', 'SanPham.SanPhamID')
            ->where('SanPham.TrangThai', 'HoatDong')

            

            // Ưu tiên sản phẩm bán nhiều nhất
            ->orderByRaw('COALESCE(ban.daBan, 0) DESC')

            // Nếu cùng số lượng đã bán → ưu tiên điểm đánh giá cao hơn
            ->orderByDesc('DiemTrungBinh')

            // Nếu vẫn bằng nhau → giữ thứ tự ổn định
            ->orderBy('SanPham.SanPhamID', 'asc')

            ->limit(8)

            ->select('SanPham.*')

            // Lấy ảnh đại diện
            ->selectSub(
                $this->subQueryHinhAnh(),
                'HinhAnh'
            )

            // =========================================
            // LẤY ĐIỂM ĐÁNH GIÁ TRUNG BÌNH
            // =========================================
            ->selectSub(
                function ($query) {
                    $query->from('DanhGia')
                        ->selectRaw(
                            'COALESCE(AVG(DiemDanhGia), 0)'
                        )
                        ->whereColumn(
                            'DanhGia.SanPhamID',
                            'SanPham.SanPhamID'
                        )
                        ->where(
                            'DanhGia.TrangThai',
                            'HienThi'
                        );
                },
                'DiemTrungBinh'
            )

            ->get();


        // =========================================
        // LẤY ID SẢN PHẨM NỔI BẬT
        // Để DÀNH CHO BẠN không bị trùng
        // =========================================
        $idDaLayNoiBat = $sanPhamNoiBat
            ->pluck('SanPhamID')
            ->toArray();


        // =========================================
        // DÀNH CHO BẠN
        // 8 sản phẩm đã mở bán ít nhất 30 ngày, bán ít nhất
        // Không trùng với SẢN PHẨM NỔI BẬT
        // =========================================
        $sanPhamDanhChoBan = SanPham::query()->from('SanPham')
            ->leftJoinSub(NetSales::byProduct(), 'ban', 'ban.SanPhamID', '=', 'SanPham.SanPhamID')
            ->where('SanPham.TrangThai', 'HoatDong')
            ->where(
                'SanPham.NgayMoBan',
                '<=',
                now()->subDays(30)
            )

            // Loại những sản phẩm đã nằm trong Nổi bật
            ->whereNotIn(
                'SanPham.SanPhamID',
                $idDaLayNoiBat
            )

            // DaBan thấp nhất → bán ít nhất
            ->orderByRaw('COALESCE(ban.daBan, 0) ASC')

            // Nếu cùng DaBan → ưu tiên sản phẩm mở bán sớm hơn
            ->orderBy('SanPham.NgayMoBan', 'asc')

            // Nếu cùng ngày mở bán → giữ thứ tự ổn định
            ->orderBy('SanPham.SanPhamID', 'asc')

            ->limit(8)

            ->select('SanPham.*')

            // Lấy ảnh đại diện
            ->selectSub(
                $this->subQueryHinhAnh(),
                'HinhAnh'
            )

            // =========================================
            // LẤY ĐIỂM ĐÁNH GIÁ TRUNG BÌNH
            // =========================================
            ->selectSub(
                function ($query) {
                    $query->from('DanhGia')
                        ->selectRaw(
                            'COALESCE(AVG(DiemDanhGia), 0)'
                        )
                        ->whereColumn(
                            'DanhGia.SanPhamID',
                            'SanPham.SanPhamID'
                        )
                        ->where(
                            'DanhGia.TrangThai',
                            'HienThi'
                        );
                },
                'DiemTrungBinh'
            )

            ->get();


        // =========================================
        // SẢN PHẨM YÊU THÍCH
        // =========================================
        $favoriteProductIds = session()->has('NguoiDungID')
            ? DanhSachYeuThich::query()->from('danhsachyeuthich')
                ->where(
                    'NguoiDungID',
                    session('NguoiDungID')
                )
                ->pluck('SanPhamID')
            : collect();


        // =========================================
        // TRẢ DỮ LIỆU VỀ HOMEPAGE
        // =========================================
        return view(
            'user.homepage.home',
            compact(
                'danhMucs',
                'sanPhamNoiBat',
                'sanPhamDanhChoBan',
                'favoriteProductIds'
            )
        );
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

                // Ưu tiên ảnh đại diện
                ->orderByDesc('AnhDaiDien')

                // Nếu có nhiều ảnh cùng trạng thái
                // → lấy ảnh được thêm trước
                ->orderBy('HinhAnhSanPhamID')

                ->limit(1);
        };
    }
}
