<?php

namespace App\Services;

use App\Models\BienThe;
use App\Models\ChiTietDonHang;
use App\Models\DonHang;
use App\Models\LichSuDonHang;
use App\Models\SanPham;
use Illuminate\Support\Collection;

// Xử lý kho của đơn hàng: trừ kho, trả hàng tạm giữ và cộng số lượng đã bán.
class StockService
{
    // Dùng cho đơn COD và đơn đổi hàng. Giữ nguyên giá trị cũ vì đã lưu trong lịch sử đơn.
    public const HELD_UNTIL_SHIPPING = 'GiuKhoCODDenKhiGiao';
    private const PAYOS_DEDUCTED = 'DaTruTonKhoPayOS';

    private const SHIPPED_STATUSES = [
        'DangGiao', 'DangGiaoHang', 'Đang giao hàng', 'DaGiao', 'Đã giao', 'Đã giao thành công', 'HoanThanh', 'Hoàn thành',
    ];

    // Cập nhật kho khi đơn đổi trạng thái. Trả về false nếu kho không hợp lệ.
    // $verifyPayment kiểm tra lại tiền với PayOS trước khi lưu kho.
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
        // Dấu mốc này giúp phân biệt đơn mới với đơn cũ đã trừ kho khi xác nhận.
        $held = $deductWhenShipping && LichSuDonHang::hasStatus($orderID, [self::HELD_UNTIL_SHIPPING]);

        // COD hoặc đơn đổi được xác nhận: chỉ kiểm tra đủ hàng, chưa trừ kho.
        if ($targetStatus === 'DaXacNhan' && $deductWhenShipping) {
            return $this->hasReservedStock($variants);
        }

        // COD hoặc đơn đổi bắt đầu giao: trừ kho và bỏ phần tạm giữ.
        if ($targetStatus === 'DangGiao' && $held) {
            return $this->adjustStock($variants, -1, -1);
        }

        if ($targetStatus !== 'DaXacNhan' && $targetStatus !== 'DaHuy') {
            return true;
        }

        $deducted = !$held && $this->hasStockDeduction($orderID);

        // Đơn PayOS được xác nhận: trừ kho nếu chưa trừ.
        if ($targetStatus === 'DaXacNhan') {
            return $this->adjustStock($variants, $deducted ? 0 : -1, $deducted ? 0 : -1, $verifyPayment);
        }

        // Hủy đơn: đã trừ kho thì cộng lại kho, chưa trừ thì chỉ bỏ phần tạm giữ.
        if (
            ($currentStatus === 'DaXacNhan' && !$deducted && !$held) ||
            LichSuDonHang::hasStatus($orderID, [...self::SHIPPED_STATUSES, 'DaHuy', 'Đã hủy'])
        ) {
            return false;
        }

        return $this->adjustStock($variants, $deducted ? 1 : 0, $deducted ? 0 : -1, $verifyPayment);
    }

    // Trừ kho ngay khi PayOS xác nhận đã trả đủ tiền. Gọi lại lần nữa cũng không trừ thêm.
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

    // Cộng số lượng đã bán khi đơn hoàn thành.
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
     * Số lượng cần xử lý trong đơn, gộp theo biến thể và theo sản phẩm. Trả về null nếu dữ liệu không khớp.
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

    private function hasStockDeduction(int $orderID): bool
    {
        return LichSuDonHang::hasStatus($orderID, [
            self::PAYOS_DEDUCTED, 'DaXacNhan', 'Đã xác nhận', ...self::SHIPPED_STATUSES,
        ]);
    }

    // Cộng hoặc trừ kho. Ví dụ (-1, -1) là trừ kho và bỏ tạm giữ, (0, -1) là chỉ bỏ tạm giữ.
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
                $variant->SoLuong = (int) $variant->SoLuong + $stockDelta * $quantity;
            }
            // 5 +(-1x2) = 3
            if ($heldDelta !== 0) {
                $variant->SoLuongTamGiu = (int) $variant->SoLuongTamGiu + $heldDelta * $quantity; 
            }

            if ((int) $variant->SoLuong < 0 || (int) $variant->SoLuongTamGiu < 0) {
                return false;
            }
        }

        // Đối soát payOS sau khi khóa và kiểm tra tồn kho.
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
