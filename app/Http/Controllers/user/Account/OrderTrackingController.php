<?php

namespace App\Http\Controllers\user\Account;


use App\Models\DanhMuc;
use App\Models\ChiTietDonHang;
use App\Models\DonHang;
use App\Models\NguoiDung;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class OrderTrackingController extends Controller
{
    public function index()
    {
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $nguoiDungID = session('NguoiDungID');
        $search = trim((string) request('search', ''));

        // =========================
        // THÔNG TIN NGƯỜI DÙNG
        // =========================
        $user = NguoiDung::query()->from('NguoiDung')
            ->where('NguoiDungID', $nguoiDungID)
            ->first();

        // =========================
        // DANH MỤC CHO NAVBAR
        // =========================
        $danhMucs = DanhMuc::query()
            ->get();

        // =========================
        // LẤY ĐƠN HÀNG
        // =========================
        $orders = DonHang::query()->from('DonHang')
            ->where('NguoiDungID', $nguoiDungID)
            ->whereNotIn('TrangThai', [
                'DaHuy',
                'Đã hủy'
            ])

            // Tìm theo mã đơn, tên sản phẩm hoặc mã SKU
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . ltrim($search, '#') . '%';

                $query->where(function ($match) use ($like) {
                    $match->where('MaDonHang', 'like', $like)
                        ->orWhereExists(function ($itemQuery) use ($like) {
                            $itemQuery->selectRaw('1')
                                ->from('chitietdonhang as ct')
                                ->leftJoin('bienthe as bt', 'bt.BienTheID', '=', 'ct.BienTheID')
                                ->leftJoin('sanpham as sp', 'sp.SanPhamID', '=', 'ct.SanPhamID')
                                ->whereColumn('ct.DonHangID', 'DonHang.DonHangID')
                                ->where(function ($item) use ($like) {
                                    $item->where('ct.TenSanPham', 'like', $like)
                                        ->orWhere('bt.MaSKU', 'like', $like)
                                        ->orWhere('sp.MaSKU', 'like', $like);
                                });
                        });
                });
            })
            ->orderByDesc('DonHangID')
            ->get();

        // =========================
        // LẤY SẢN PHẨM TRONG ĐƠN
        // =========================
        $items = ChiTietDonHang::query()->from('ChiTietDonHang')
            ->whereIn('DonHangID', $orders->pluck('DonHangID'))
            ->select(
                'DonHangID',
                'TenSanPham',
                'MauSac',
                'KichThuoc',
                'HinhAnh',
                'SoLuong',
                'GiaTaiThoiDiemMua'
            )
            ->get()
            ->groupBy('DonHangID');

        // Gắn sản phẩm vào từng đơn hàng
        $orders->transform(function ($order) use ($items) {

            $order->items = $items->get(
                $order->DonHangID,
                collect()
            );

            return $order;
        });

        return view(
            'user.account.order-tracking',
            compact(
                'user',
                'danhMucs',
                'orders',
                'search'
            )
        );
    }
}