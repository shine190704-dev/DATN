<?php

namespace App\Services;

use App\Models\ChiTietDonHang;
use App\Models\DonHang;
use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Sửa đơn COD chưa giao và chưa thanh toán. Chỉ Admin được dùng.
class EditCodOrder
{
    // Báo lỗi cho người dùng
    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['order' => $message]);
    }

    // Sửa đơn: kiểm tra điều kiện, tính lại tiền, chỉnh kho, lưu đơn, ghi nhật ký.
    // $preview = true là chỉ xem trước tổng tiền, chưa lưu.
    public function save(int $id, array $data, int $actorId, bool $preview = false): array
    {
        return DB::transaction(function () use ($id, $data, $actorId, $preview) {
            $order = DonHang::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $admin = NguoiDung::query()->whereKey($actorId)->lockForUpdate()->first();
            if (!$admin || $admin->VaiTro !== 'Admin' || $admin->TrangThai !== 'HoatDong') {
                abort(403, 'Tài khoản không còn quyền chỉnh sửa đơn hàng.');
            }
            // Phải là đơn COD, chưa giao và chưa thanh toán
            $confirmed = in_array($order->TrangThai, ['DaXacNhan', 'Đã xác nhận'], true);
            if ($order->isExchange() || strtolower(trim((string) $order->PhuongThucThanhToan)) !== 'cod'
                || !in_array($order->TrangThai, ['MoiTao', 'ChoXacNhan', 'Chờ xác nhận', 'DaXacNhan', 'Đã xác nhận'], true)
                || !in_array($order->TrangThaiThanhToan, DonHang::UNPAID_STATUSES, true)) {
                $this->invalid('Đơn không còn đủ điều kiện chỉnh sửa. Vui lòng tải lại đơn hàng.');
            }

            $items = ChiTietDonHang::query()->where('DonHangID', $id)->orderBy('ChiTietDonHangID')->lockForUpdate()->get();
            if ($items->isEmpty() || $items->contains(fn ($item) => !$item->BienTheID)
                || $items->pluck('BienTheID')->unique()->count() !== $items->count()) {
                $this->invalid('Chi tiết đơn hàng cũ chưa đủ dữ liệu biến thể để chỉnh sửa.');
            }
            // $held = true: đơn đang tạm giữ hàng. false: đơn cũ đã trừ kho từ lúc xác nhận.
            $held = !$confirmed || DB::table('lichsudonhang')->where('DonHangID', $id)
                ->where('TrangThaiMoi', 'GiuKhoCODDenKhiGiao')->exists();
            if ($confirmed && !$held && !DB::table('lichsudonhang')->where('DonHangID', $id)
                ->whereIn('TrangThaiMoi', ['DaXacNhan', 'Đã xác nhận'])->exists()) {
                $this->invalid('Đơn cũ thiếu lịch sử kho, cần đối soát trước khi chỉnh sửa.');
            }

            $old = $items->keyBy('BienTheID');
            $selected = collect($data['items'])->keyBy('BienTheID');
            $removed = $items->reject(fn ($item) => $selected->has($item->BienTheID))->pluck('ChiTietDonHangID');
            if ($removed->isNotEmpty() && DB::table('chitietyeucaudoitra')->whereIn('ChiTietDonHangID', $removed)->exists()) {
                $this->invalid('Sản phẩm đã có lịch sử đổi trả, không thể xóa khỏi đơn.');
            }
            $ids = $old->keys()->merge($selected->keys())->unique()->sort()->values();
            $variants = DB::table('bienthe')->whereIn('BienTheID', $ids)->orderBy('BienTheID')->lockForUpdate()->get()->keyBy('BienTheID');
            if ($variants->count() !== $ids->count()) {
                $this->invalid('Có biến thể không còn tồn tại.');
            }

            // Tính lại tiền: sản phẩm có sẵn giữ giá lúc mua, sản phẩm mới thêm lấy giá hiện tại
            $subtotal = 0;
            $newLines = [];
            foreach ($selected as $variantId => $selection) {
                $variant = $variants->get($variantId);
                $previous = $old->get($variantId);
                $quantity = (int) $selection['SoLuong'];
                $product = DB::table('sanpham')->where('SanPhamID', $variant->SanPhamID)->first();
                if ($previous) {
                    // Sản phẩm ngừng bán: được giảm hoặc xóa, không được tăng
                    if ($quantity > (int) $previous->SoLuong && $product?->TrangThai !== 'HoatDong') {
                        $this->invalid($previous->TenSanPham . ' đã ngừng bán, không thể tăng số lượng.');
                    }
                    $price = (int) $previous->GiaTaiThoiDiemMua;
                } else {
                    $image = DB::table('hinhanhsanpham')->where('SanPhamID', $variant->SanPhamID)
                        ->where('AnhDaiDien', 1)->orderBy('HinhAnhSanPhamID')->value('DuongDanAnh');
                    if (!$product || $product->TrangThai !== 'HoatDong' || (int) $variant->GiaBienThe <= 0 || !$image) {
                        $this->invalid(($product->TenSanPham ?? 'Sản phẩm mới') . ' không còn mở bán hoặc thiếu ảnh, giá bán.');
                    }
                    $price = (int) $variant->GiaBienThe;
                    $newLines[$variantId] = ['DonHangID' => $id, 'BienTheID' => $variantId, 'SanPhamID' => $variant->SanPhamID,
                        'TenSanPham' => $product->TenSanPham, 'MauSac' => $variant->MauSac, 'KichThuoc' => $variant->KichThuoc,
                        'HinhAnh' => $image, 'SoLuong' => $quantity, 'GiaTaiThoiDiemMua' => $price];
                }
                $subtotal += $price * $quantity;
            }

            // Kiểm tra kho cho phần tăng thêm. Ví dụ sửa từ 2 lên 5 thì kho phải còn 3.
            foreach ($ids as $variantId) {
                $variant = $variants->get($variantId);
                $difference = (int) ($selected->get($variantId)['SoLuong'] ?? 0) - (int) ($old->get($variantId)?->SoLuong ?? 0);
                $reserved = (int) $variant->SoLuongTamGiu;
                $available = max(0, (int) $variant->SoLuong - $reserved);
                $name = $old->get($variantId)?->TenSanPham ?? $newLines[$variantId]['TenSanPham'];
                $name .= " ({$variant->MauSac} / {$variant->KichThuoc})";
                if ($difference > 0 && $difference > $available) {
                    $this->invalid("$name không đủ tồn kho, chỉ có thể lấy thêm $available sản phẩm.");
                }
                if ($held && $difference < 0 && $reserved + $difference < 0) {
                    $this->invalid("Số lượng tạm giữ của $name không khớp, cần đối soát kho trước khi chỉnh sửa.");
                }
            }

            // Mã giảm giá: admin bỏ mã thì tiền giảm = 0, giữ mã thì tính lại tiền giảm theo tổng tiền mới
            $discount = (int) $order->SoTienGiam;
            $removeCode = (bool) ($data['removePromotion'] ?? false);
            $claim = null;
            if ($order->MaGiamGiaID) {
                $promotion = DB::table('magiamgia')->where('MaGiamGiaID', $order->MaGiamGiaID)->lockForUpdate()->first();
                $claim = DB::table('capmagiamgia')->where('MaGiamGiaID', $order->MaGiamGiaID)
                    ->where('NguoiDungID', $order->NguoiDungID)->lockForUpdate()->first();
                if (!$promotion || !$claim || !$claim->DaSuDung) {
                    $this->invalid('Không thể đối soát mã giảm giá của đơn hàng.');
                }
                if ($removeCode) {
                    $otherUse = DonHang::query()->where('NguoiDungID', $order->NguoiDungID)
                        ->where('MaGiamGiaID', $order->MaGiamGiaID)->where('DonHangID', '<>', $id)
                        ->whereNotIn('TrangThai', DonHang::CANCELLED_STATUSES)->exists();
                    if ($otherUse) {
                        $this->invalid('Mã giảm giá đang gắn với đơn khác, cần đối soát trước khi trả mã.');
                    }
                    $discount = 0;
                } else {
                    $oldSubtotal = (int) $items->sum(fn ($item) => $item->SoLuong * $item->GiaTaiThoiDiemMua);
                    if ($subtotal < (int) $promotion->GiaTriDonHangToiThieu) {
                        $this->invalid('Đơn chưa đạt giá trị tối thiểu dùng mã.');
                    }
                    if ($subtotal !== $oldSubtotal && (int) round($oldSubtotal * $promotion->GiaTriGiam / 100) !== $discount) {
                        $this->invalid('Thông tin mã giảm giá đã thay đổi. Hãy đối soát trước khi chỉnh sửa sản phẩm.');
                    }
                    if ($subtotal !== $oldSubtotal) {
                        $discount = (int) round($subtotal * $promotion->GiaTriGiam / 100);
                    }
                }
            }
            // Phí ship: TP.HCM miễn phí, nơi khác 35.000đ
            $fee = Str::lower(Str::ascii(trim($data['ThanhPho']))) === 'thanh pho ho chi minh' ? 0 : 35000;
            $address = trim($data['DiaChi']) . ', ' . $data['ThanhPho'];
            if (Str::length($address) > 225 || $discount > $subtotal || $subtotal + $fee - $discount > 999999999999) {
                $this->invalid('Địa chỉ hoặc tổng tiền không hợp lệ.');
            }
            $result = ['subtotal' => $subtotal, 'shippingFee' => $fee, 'discount' => $discount,
                'total' => $subtotal + $fee - $discount];
            // Mã kiểm tra: nếu đơn thay đổi sau khi xem trước thì phải xem lại tổng tiền mới được lưu
            $token = hash('sha256', json_encode([
                $order->getAttributes(), $items->map->getAttributes()->all(), $newLines, $data['items'],
                $data['TenNguoiNhan'], $data['SoDienThoaiNguoiNhan'], $address, $removeCode, $result,
            ], JSON_THROW_ON_ERROR));
            if ($preview) {
                return $result + ['previewToken' => $token];
            }
            if (!hash_equals($token, $data['previewToken'] ?? '')) {
                $this->invalid('Đơn hàng hoặc thông tin đã thay đổi. Vui lòng xem lại tổng tiền trước khi lưu.');
            }

            $before = $order->getAttributes() + ['SanPhams' => $items->map->getAttributes()->all()];
            // CHỈNH KHO theo số lượng tăng hoặc giảm: đơn đang giữ hàng thì sửa số tạm giữ,
            // đơn cũ đã trừ kho thì sửa thẳng tồn kho.
            foreach ($ids as $variantId) {
                $variant = $variants->get($variantId);
                $difference = (int) ($selected->get($variantId)['SoLuong'] ?? 0) - (int) ($old->get($variantId)?->SoLuong ?? 0);
                DB::table('bienthe')->where('BienTheID', $variantId)->update($held
                    ? ['SoLuongTamGiu' => (int) $variant->SoLuongTamGiu + $difference]
                    : ['SoLuong' => (int) $variant->SoLuong - $difference]);
            }
            // Lưu số lượng mới, xóa sản phẩm bị bỏ, thêm sản phẩm mới
            foreach ($items as $item) {
                if ($selected->has($item->BienTheID)) {
                    $item->SoLuong = (int) $selected->get($item->BienTheID)['SoLuong'];
                    $item->save();
                } else {
                    $item->delete();
                }
            }
            if ($newLines) {
                DB::table('chitietdonhang')->insert(array_values($newLines));
            }
            // HOÀN MÃ GIẢM GIÁ cho khách khi admin chọn bỏ mã khỏi đơn
            if ($removeCode && $order->MaGiamGiaID) {
                DB::table('capmagiamgia')->where('CapMaGiamGiaID', $claim->CapMaGiamGiaID)->update(['DaSuDung' => 0, 'NgaySuDung' => null]);
                $order->MaGiamGiaID = null;
            }
            $order->fill(['TenNguoiNhan' => trim($data['TenNguoiNhan']), 'SoDienThoaiNguoiNhan' => trim($data['SoDienThoaiNguoiNhan']),
                'DiaChiNhanHang' => $address, 'SoTienGiam' => $discount, 'TongTien' => $result['total'],
                'NgayCapNhat' => now()] + DonHang::shippingAttributes($fee))->save();
            $after = $order->getAttributes() + ['SanPhams' => ChiTietDonHang::query()->where('DonHangID', $id)
                ->orderBy('ChiTietDonHangID')->get()->map->getAttributes()->all()];
            // Ghi nhật ký. Thông tin người nhận chỉ ghi "có thay đổi", không lưu nội dung.
            foreach (['TenNguoiNhan', 'SoDienThoaiNguoiNhan', 'DiaChiNhanHang'] as $field) {
                if ((string) $before[$field] !== (string) $after[$field]) {
                    $after['ThongTinRiengDaDoi'] = true;
                }
            }
            if (!SystemLogService::ghiNhatKy('DonHang', 'CapNhat', $order->MaDonHang, 'Chỉnh sửa đơn hàng ' . $order->MaDonHang . '.',
                $actorId, $id, 'donhang', $before, $after)) {
                throw new \RuntimeException('Không thể ghi nhật ký chỉnh sửa đơn hàng.');
            }
            return $result;
        }, 3);
    }
}
