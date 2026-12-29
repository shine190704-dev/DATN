<?php

namespace App\Services;

use App\Models\BienThe;
use App\Models\ChiTietDonHang;
use App\Models\DonHang;
use App\Models\LichSuDonHang;
use App\Models\SanPham;
use Illuminate\Support\Collection;

// Xử lý kho của đơn hàng: trừ kho, trả lại hàng khi hủy và cộng số đã bán.
// SoLuong là tồn kho, SoLuongTamGiu là hàng đang giữ cho đơn chưa giao.
class StockService
{
    // Dấu trong lịch sử đơn: đơn đang giữ hàng, chưa trừ kho
    public const HELD_UNTIL_SHIPPING = 'GiuKhoCODDenKhiGiao';
    // Dấu trong lịch sử đơn: đơn PayOS đã trừ kho
    private const PAYOS_DEDUCTED = 'DaTruTonKhoPayOS';

    private const SHIPPED_STATUSES = [
        'DangGiao', 'DangGiaoHang', 'Đang giao hàng', 'DaGiao', 'Đã giao', 'Đã giao thành công', 'HoanThanh', 'Hoàn thành',
    ];

    // Cập nhật kho khi đơn đổi trạng thái. Trả về false nếu kho không đủ hoặc không hợp lệ.
    public function updateForStatus(
        int $orderID,
        string $currentStatus,
        string $targetStatus,
        string $paymentMethod,
        bool $replacement,
        array $variants,
        ?\Closure $verifyPayment = null
    ): bool {
        // Đơn COD và đơn đổi hàng đều trừ kho khi bắt đầu giao.
        $deductWhenShipping = $paymentMethod === 'cod' || $replacement;
        // $held = true: đơn đang giữ hàng, chưa trừ kho
        $held = $deductWhenShipping && LichSuDonHang::hasStatus($orderID, [self::HELD_UNTIL_SHIPPING]);

        // XÁC NHẬN đơn COD, đơn đổi hàng: chỉ kiểm tra đủ hàng, chưa trừ kho
        if ($targetStatus === 'DaXacNhan' && $deductWhenShipping) {
            return $this->hasReservedStock($variants);
        }

        // ĐANG GIAO: trừ kho và bỏ tạm giữ. Ví dụ mua 2: tồn 5 -> 3, tạm giữ 2 -> 0
        if ($targetStatus === 'DangGiao' && $held) {
            return $this->adjustStock($variants, -1, -1);
        }

        // Đã giao, hoàn thành: không đụng tới kho
        if ($targetStatus !== 'DaXacNhan' && $targetStatus !== 'DaHuy') {
            return true;
        }

        $deducted = !$held && $this->hasStockDeduction($orderID);

        // XÁC NHẬN đơn PayOS: thường đã trừ kho lúc trả tiền, chưa trừ thì trừ ở đây
        if ($targetStatus === 'DaXacNhan') {
            return $this->adjustStock($variants, $deducted ? 0 : -1, $deducted ? 0 : -1, $verifyPayment);
        }

        // Đơn đã giao hoặc đã hủy rồi thì không được hủy nữa
        if (
            ($currentStatus === 'DaXacNhan' && !$deducted && !$held) ||
            LichSuDonHang::hasStatus($orderID, [...self::SHIPPED_STATUSES, 'DaHuy', 'Đã hủy'])
        ) {
            return false;
        }

        // HỦY ĐƠN: đã trừ kho thì cộng lại, chưa trừ thì chỉ bỏ tạm giữ
        return $this->adjustStock($variants, $deducted ? 1 : 0, $deducted ? 0 : -1, $verifyPayment);
    }

    // TRỪ KHO đơn PayOS khi khách trả đủ tiền. Đã trừ rồi thì không trừ lần hai.
    public function deductPaidOrder(DonHang $order): bool
    {
        $orderID = (int) $order->DonHangID;

        if ($this->hasStockDeduction($orderID)) {
            return true;
        }

        $quantities = $this->orderQuantities($orderID);
        if (!$quantities || !$quantities['variants'] || !$this->adjustStock($quantities['variants'], -1, -1)) {
            return false;
        }

        return LichSuDonHang::query()->insert([
            'TrangThaiCu' => $order->TrangThai,
            'TrangThaiMoi' => self::PAYOS_DEDUCTED,
            'GhiChu' => 'Trừ kho sau khi payOS xác nhận thanh toán đủ.',
            'NgayCapNhat' => now(),
            'DonHangID' => $orderID,
        ]);
    }

    // Cộng số đã bán của sản phẩm khi đơn hoàn thành
    public function addSold(array $products): bool
    {
        $lockedProducts = $this->lockProducts($products);

        foreach (array_keys($products) as $productId) {
            if (!$lockedProducts->has($productId)) {
                return false;
            }
        }

        foreach ($products as $productId => $quantity) {
            $product = $lockedProducts->get($productId);
            $product->DaBan = (int) $product->DaBan + $quantity;
            if (!$product->save()) {
                throw new \RuntimeException('Không thể cập nhật số lượng đã bán.');
            }
        }

        return true;
    }

    /**
     * Đếm số lượng từng biến thể và từng sản phẩm trong đơn. Trả về null nếu dữ liệu không khớp.
     *
     * @return array{variants: array<int, int>, products: array<int, int>}|null
     */
    public function orderQuantities(int $orderID): ?array
    {
        $items = ChiTietDonHang::query()->where('DonHangID', $orderID)
            ->orderBy('ChiTietDonHangID')->lockForUpdate()->get();
        $variantQuantities = [];
        $productQuantities = [];

        foreach ($items as $item) {
            $quantity = (int) $item->SoLuong;
            $productId = (int) $item->SanPhamID;

            if ($quantity <= 0 || $productId <= 0) {
                return null;
            }

            if ($item->BienTheID !== null) {
                $variant = BienThe::query()
                    ->where('BienTheID', $item->BienTheID)
                    ->first();

                if (! $variant || (int) $variant->SanPhamID !== $productId) {
                    return null;
                }

                $variantId = (int) $variant->BienTheID;
            } else {
                $matches = BienThe::query()
                    ->where('SanPhamID', $productId)
                    ->where('MauSac', $item->MauSac)
                    ->where('KichThuoc', $item->KichThuoc)
                    ->orderBy('BienTheID')
                    ->get(['BienTheID']);

                if ($matches->count() !== 1) {
                    return null;
                }

                $variantId = (int) $matches->first()->BienTheID;
            }

            $variantQuantities[$variantId] = ($variantQuantities[$variantId] ?? 0) + $quantity;
            $productQuantities[$productId] = ($productQuantities[$productId] ?? 0) + $quantity;
        }

        ksort($variantQuantities);
        ksort($productQuantities);

        return [
            'variants' => $variantQuantities,
            'products' => $productQuantities,
        ];
    }

    // Kiểm tra kho và số tạm giữ có đủ cho đơn không
    private function hasReservedStock(array $quantities): bool
    {
        $variants = $this->lockVariants($quantities);

        foreach ($quantities as $variantId => $quantity) {
            $variant = $variants->get($variantId);
            if (!$variant || (int) $variant->SoLuong < $quantity || (int) $variant->SoLuongTamGiu < $quantity) {
                return false;
            }
        }

        return true;
    }

    // Đơn này đã trừ kho chưa
    private function hasStockDeduction(int $orderID): bool
    {
        return LichSuDonHang::hasStatus($orderID, [
            self::PAYOS_DEDUCTED, 'DaXacNhan', 'Đã xác nhận', ...self::SHIPPED_STATUSES,
        ]);
    }

    // HÀM CỘNG TRỪ KHO. (-1, -1): trừ kho và bỏ tạm giữ. (0, -1): chỉ bỏ tạm giữ. (1, 0): cộng lại kho.
    private function adjustStock(array $quantities, int $stockDelta, int $heldDelta, ?\Closure $verify = null): bool
    {
        if ($stockDelta === 0 && $heldDelta === 0) {
            return !$verify || $verify();
        }

        $variants = $this->lockVariants($quantities);
        foreach ($quantities as $variantID => $quantity) {
            $variant = $variants->get($variantID);
            if (!$variant) {
                return false;
            }

            if ($stockDelta !== 0) {
                // Ví dụ: 5 + (-1 x 2) = 3
                $variant->SoLuong = (int) $variant->SoLuong + $stockDelta * $quantity;
            }
            if ($heldDelta !== 0) {
                $variant->SoLuongTamGiu = (int) $variant->SoLuongTamGiu + $heldDelta * $quantity; 
            }

            // Không cho kho bị âm
            if ((int) $variant->SoLuong < 0 || (int) $variant->SoLuongTamGiu < 0) {
                return false;
            }
        }

        // Đơn PayOS: hỏi lại PayOS trước khi lưu kho
        if ($verify && !$verify()) {
            return false;
        }

        foreach ($variants as $variant) {
            if (!$variant->save()) {
                throw new \RuntimeException('Không thể cập nhật tồn kho của đơn hàng.');
            }
        }

        return true;
    }

    /**
     * Lấy và khóa các biến thể trong đơn, tránh hai đơn cùng sửa kho.
     *
     * @param  array<int, int>  $quantities
     * @return Collection<int, BienThe>
     */
    private function lockVariants(array $quantities): Collection
    {
        return BienThe::query()
            ->whereIn('BienTheID', array_keys($quantities))
            ->orderBy('BienTheID')
            ->lockForUpdate()
            ->get()
            ->keyBy('BienTheID');
    }

    /**
     * Lấy và khóa các sản phẩm để cộng số đã bán.
     *
     * @param  array<int, int>  $quantities
     * @return Collection<int, SanPham>
     */
    private function lockProducts(array $quantities): Collection
    {
        return SanPham::query()
            ->whereIn('SanPhamID', array_keys($quantities))
            ->orderBy('SanPhamID')
            ->lockForUpdate()
            ->get()
            ->keyBy('SanPhamID');
    }
}
