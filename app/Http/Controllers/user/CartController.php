<?php

namespace App\Http\Controllers\user;

use App\Http\Controllers\Controller;
use App\Models\BienThe;
use App\Models\DanhMuc;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function index()
    {
        $danhMucs = DanhMuc::query()
            ->where('TrangThai', 'HoatDong')
            ->get();

        $cart = session('shopping_cart', []);
        $items = collect();

        if ($cart) {
            $variants = BienThe::query()->from('BienThe')
                ->join('SanPham', 'BienThe.SanPhamID', '=', 'SanPham.SanPhamID')
                ->leftJoin('HinhAnhSanPham', function ($join) {
                    $join->on('SanPham.SanPhamID', '=', 'HinhAnhSanPham.SanPhamID')
                        ->where('HinhAnhSanPham.AnhDaiDien', 1);
                })
                ->whereIn('BienThe.BienTheID', array_keys($cart))
                ->where('SanPham.TrangThai', 'HoatDong')
                ->select(
                    'BienThe.BienTheID',
                    'BienThe.MauSac',
                    'BienThe.KichThuoc',
                    'BienThe.GiaBienThe',
                    'SanPham.SanPhamID',
                    'SanPham.TenSanPham',
                    'HinhAnhSanPham.DuongDanAnh as HinhAnh'
                )
                ->get()
                ->keyBy('BienTheID');

            foreach ($cart as $bienTheID => $soLuong) {
                $variant = $variants->get($bienTheID);

                if (!$variant) {
                    continue;
                }

                $variant->BienTheID = $bienTheID;
                $variant->SoLuong = (int) $soLuong;
                $variant->ThanhTien = $variant->SoLuong * $variant->GiaBienThe;
                $items->push($variant);
            }
        }

        return view('user.products.cart', [
            'items' => $items,
            'total' => $items->sum('ThanhTien'),
            'danhMucs' => $danhMucs,
        ]);
    }

    public function add(Request $request)
    {
        $validated = $request->validate([
            'BienTheID' => 'required|integer',
            'SoLuong' => 'required|integer|min:1',
        ]);

        $variant = BienThe::query()->from('BienThe')
            ->join('SanPham', 'BienThe.SanPhamID', '=', 'SanPham.SanPhamID')
            ->where('BienThe.BienTheID', $validated['BienTheID'])
            ->where('SanPham.TrangThai', 'HoatDong')
            ->select('BienThe.BienTheID', 'BienThe.SoLuong', 'BienThe.SoLuongTamGiu')
            ->first();

        if (!$variant) {
            return response()->json([
                'success' => false,
                'message' => 'Sản phẩm không tồn tại.',
            ], 404);
        }

        $cart = session('shopping_cart', []);
        $bienTheID = (int) $variant->BienTheID;
        $soLuongMoi = (int) ($cart[$bienTheID] ?? 0) + (int) $validated['SoLuong'];
        $soLuongCoTheBan = (int) $variant->SoLuong - (int) $variant->SoLuongTamGiu;

        if ($soLuongCoTheBan <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Sản phẩm hiện đang hết hàng.',
            ], 422);
        }

        if ($soLuongMoi > $soLuongCoTheBan) {
            return response()->json([
                'success' => false,
                'message' => 'Số lượng sản phẩm trong kho không đủ.',
            ], 422);
        }

        $cart[$bienTheID] = $soLuongMoi;
        session()->put('shopping_cart', $cart);

        return response()->json([
            'success' => true,
            'message' => 'Đã thêm sản phẩm vào giỏ hàng.',
            'cartCount' => $this->getCartCount(),
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'BienTheID' => 'required|integer',
            'SoLuong' => 'required|integer|min:1',
        ]);

        $cart = session('shopping_cart', []);
        $bienTheID = (int) $validated['BienTheID'];

        if (!array_key_exists($bienTheID, $cart)) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy sản phẩm trong giỏ.',
            ], 404);
        }

        $variant = BienThe::query()->from('BienThe')
            ->where('BienTheID', $bienTheID)
            ->select('SoLuong', 'SoLuongTamGiu')
            ->first();

        if (!$variant) {
            return response()->json([
                'success' => false,
                'message' => 'Sản phẩm không tồn tại.',
            ], 404);
        }

        $soLuongCoTheBan = (int) $variant->SoLuong - (int) $variant->SoLuongTamGiu;

        if ($soLuongCoTheBan <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Sản phẩm hiện đang hết hàng.',
            ], 422);
        }

        if ((int) $validated['SoLuong'] > $soLuongCoTheBan) {
            return response()->json([
                'success' => false,
                'message' => 'Số lượng vượt quá số lượng trong kho.',
            ], 422);
        }

        $cart[$bienTheID] = (int) $validated['SoLuong'];
        session()->put('shopping_cart', $cart);

        return response()->json([
            'success' => true,
            'message' => 'Đã cập nhật số lượng.',
            'cartCount' => $this->getCartCount(),
        ]);
    }

    public function remove(Request $request)
    {
        $validated = $request->validate([
            'BienTheID' => 'required|integer',
        ]);

        $cart = session('shopping_cart', []);
        $bienTheID = (int) $validated['BienTheID'];

        if (!array_key_exists($bienTheID, $cart)) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy sản phẩm trong giỏ.',
            ], 404);
        }

        unset($cart[$bienTheID]);
        session()->put('shopping_cart', $cart);

        return response()->json([
            'success' => true,
            'message' => 'Đã xóa sản phẩm khỏi giỏ hàng.',
            'cartCount' => $this->getCartCount(),
        ]);
    }

    private function getCartCount(): int
    {
        return array_sum(session('shopping_cart', []));
    }
}
