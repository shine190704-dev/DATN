<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\NguoiDung;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        // =========================================
        // 1. KIỂM TRA QUYỀN TRUY CẬP
        // =========================================

        $adminID = session('AdminNguoiDungID');

        if (!$adminID) {
            return redirect()->route('admin.login');
        }

        $nguoiDung = NguoiDung::where('NguoiDungID', $adminID)
            ->where('TrangThai', 'HoatDong')
            ->whereIn('VaiTro', ['Admin', 'NhanVien'])
            ->first();

        if (!$nguoiDung) {
            abort(403, 'Bạn không có quyền truy cập.');
        }

        // =========================================
        // 2. LẤY THÔNG TIN BỘ LỌC
        // =========================================

        $search = trim($request->input('search', ''));
        $danhMucID = $request->input('danh_muc');
        $tinhTrang = $request->input('tinh_trang');

        // Công thức tính số lượng tồn khả dụng
        $tonThucTe = 'bt.SoLuong - COALESCE(bt.SoLuongTamGiu, 0)';
        $tonKhaDung = "CASE
            WHEN $tonThucTe > 0 THEN $tonThucTe
            ELSE 0
        END";

        $daBanTheoBienThe = DB::table('chitietdonhang as ctdh')
            ->join(
                'donhang as dh',
                'ctdh.DonHangID',
                '=',
                'dh.DonHangID'
            )
            ->whereIn('dh.TrangThai', [
                'DaXacNhan',
                'Đã xác nhận',
                'DangGiao',
                'DangGiaoHang',
                'Đang giao hàng',
                'DaGiao',
                'Đã giao',
                'HoanThanh',
                'Hoàn thành',
            ])
            ->whereNotNull('ctdh.BienTheID')
            ->select('ctdh.BienTheID')
            ->selectRaw('SUM(ctdh.SoLuong) AS SoLuongDaBan')
            ->groupBy('ctdh.BienTheID');

        // =========================================
        // 3. TRUY VẤN DỮ LIỆU KHO HÀNG
        // =========================================

        $query = DB::table('bienthe as bt')
            ->join(
                'sanpham as sp',
                'bt.SanPhamID',
                '=',
                'sp.SanPhamID'
            )
            ->join(
                'danhmuc as dm',
                'sp.DanhMucID',
                '=',
                'dm.DanhMucID'
            )
            ->select(
                'bt.BienTheID',
                'bt.MaSKU',
                'sp.SanPhamID',
                'sp.TenSanPham',
                'dm.TenDanhMuc',
                'bt.MauSac',
                'bt.KichThuoc',
                'bt.GiaBienThe',
                'bt.SoLuong',
                'bt.LuongTonKhoThap'
            )
            ->leftJoinSub(
                $daBanTheoBienThe,
                'da_ban',
                function ($join) {
                    $join->on(
                        'bt.BienTheID',
                        '=',
                        'da_ban.BienTheID'
                    );
                }
            )
            ->selectRaw(
                'COALESCE(bt.SoLuongTamGiu, 0) AS SoLuongTamGiu'
            )
            ->selectRaw(
                'COALESCE(da_ban.SoLuongDaBan, 0) AS SoLuongDaBan'
            )
            ->selectRaw('NULL AS GiaVon')
            ->selectRaw("$tonKhaDung AS TonKhaDung")
            ->selectRaw("
                CASE
                    WHEN $tonKhaDung <= 0
                        THEN 'HetHang'

                    WHEN $tonKhaDung <= COALESCE(bt.LuongTonKhoThap, 5)
                        THEN 'SapHet'

                    ELSE 'ConHang'
                END AS TinhTrang
            ");

        // =========================================
        // 4. TÌM KIẾM
        // =========================================

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where(
                    'sp.TenSanPham',
                    'like',
                    '%' . $search . '%'
                )
                ->orWhere(
                    'bt.MaSKU',
                    'like',
                    '%' . $search . '%'
                );
            });
        }

        // =========================================
        // 5. LỌC THEO DANH MỤC
        // =========================================

        if ($danhMucID) {
            $query->where('sp.DanhMucID', $danhMucID);
        }

        // =========================================
        // 6. LỌC THEO TÌNH TRẠNG TỒN KHO
        // =========================================

        switch ($tinhTrang) {

            case 'HetHang':
                $query->whereRaw("$tonKhaDung <= 0");
                break;

            case 'SapHet':
                $query->whereRaw("$tonKhaDung > 0")
                    ->whereRaw(
                        "$tonKhaDung <= COALESCE(bt.LuongTonKhoThap, 5)"
                    );
                break;

            case 'ConHang':
                $query->whereRaw(
                    "$tonKhaDung > COALESCE(bt.LuongTonKhoThap, 5)"
                );
                break;
        }

        // =========================================
        // 7. SẮP XẾP VÀ PHÂN TRANG
        // =========================================

        $khoHang = $query
            ->orderBy('sp.SanPhamID', 'desc')
            ->orderBy('bt.BienTheID', 'asc')
            ->paginate(10)
            ->withQueryString();

        // =========================================
        // 8. LẤY DANH SÁCH DANH MỤC
        // =========================================

        $danhMucs = DB::table('danhmuc')
            ->whereRaw(
                'LOWER(TRIM(TenDanhMuc)) <> ?',
                ['khuyến mãi']
            )
            ->orderBy('TenDanhMuc', 'asc')
            ->get();

        // =========================================
        // 9. TRẢ DỮ LIỆU VỀ GIAO DIỆN
        // =========================================

        return view('admin.inventory', compact(
            'khoHang',
            'danhMucs',
            'search',
            'danhMucID',
            'tinhTrang'
        ));
    }
}