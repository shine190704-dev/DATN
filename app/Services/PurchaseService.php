<?php

namespace App\Services;

use App\Models\BienThe;
use App\Models\DanhMuc;
use App\Models\NhaCungCap;
use App\Models\PhieuNhapHang;
use App\Models\SanPham;
use App\Models\ThuongHieu;
use Brick\Math\BigInteger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    private const MAX_AMOUNT = 99_999_999_999_999;
    private const MAX_STOCK = 4_294_967_295;

    public function __construct(private ProductSku $sku) {}

    public function receive(array $data, int $managerId): PhieuNhapHang
    {
        // Dùng mã phiếu duy nhất hiện có để nhận biết lần gửi lại.
        $code = 'PN-' . strtoupper($data['requestId']);
        $supplierId = (int) $data['NhaCungCapID'];

        try {
            return DB::transaction(function () use ($data, $managerId, $code, $supplierId) {
                $supplier = NhaCungCap::query()->lockForUpdate()->find($supplierId);
                $saved = PhieuNhapHang::where('MaPhieuNhapHang', $code)->first();
                if ($saved) {
                    return $this->checkReplay($saved, $supplierId, $managerId);
                }

                if ($supplier?->TrangThai !== 'HoatDong') {
                    throw ValidationException::withMessages([
                        'NhaCungCapID' => 'Vui lòng chọn nhà cung cấp đang hoạt động.',
                    ]);
                }

                $items = $data['items'];
                $total = 0;
                foreach ($items as $item) {
                    $total += (int) $item['SoLuongNhap'] * (int) $item['GiaNhap'];
                    if ($total > self::MAX_AMOUNT) {
                        throw ValidationException::withMessages([
                            'items' => 'Tổng tiền phiếu nhập vượt giới hạn.',
                        ]);
                    }
                }

                $variants = $this->lockExistingVariants($items, $supplierId);
                $receipt = PhieuNhapHang::create([
                    'MaPhieuNhapHang' => $code,
                    'TrangThai' => 'DaNhap',
                    'TongTien' => $total,
                    'NgayNhapHang' => now(),
                    'GhiChu' => $data['GhiChu'] ?? null,
                    'NhaCungCapID' => $supplierId,
                    'NguoiTaoID' => $managerId,
                ]);

                $newProducts = [];
                $newVariants = [];
                foreach ($items as $index => $item) {
                    $quantity = (int) $item['SoLuongNhap'];
                    $cost = (int) $item['GiaNhap'];
                    $amount = $quantity * $cost;

                    if ($item['type'] === 'existing') {
                        $variant = $variants->get((int) $item['BienTheID']);
                        $this->increaseStock($variant, $quantity, $amount);
                    } else {
                        $productKey = json_encode([
                            mb_strtolower($item['TenSanPham']),
                            (int) $item['DanhMucID'],
                            (int) $item['ThuongHieuID'],
                        ], JSON_THROW_ON_ERROR);
                        $variantKey = json_encode([
                            $productKey,
                            mb_strtolower($item['MauSac']),
                            mb_strtolower($item['KichThuoc']),
                        ], JSON_THROW_ON_ERROR);

                        if (isset($newVariants[$variantKey])) {
                            throw ValidationException::withMessages([
                                "items.$index.MauSac" => 'Biến thể đã có trong danh sách nhập hàng.',
                            ]);
                        }

                        $product = $newProducts[$productKey] ??= $this->createProduct($item, $supplierId);
                        $variant = $product->bienThes()->create([
                            'MaSKU' => $this->sku->forVariant($product->MaSKU, $item['MauSac'], $item['KichThuoc']),
                            'MauSac' => $item['MauSac'],
                            'KichThuoc' => $item['KichThuoc'],
                            'GiaBienThe' => 0,
                            'GiaVon' => $cost,
                            'SoLuong' => $quantity,
                            'SoLuongTamGiu' => 0,
                        ]);
                        $newVariants[$variantKey] = true;
                    }

                    $receipt->chiTiets()->create([
                        'BienTheID' => $variant->getKey(),
                        'SoLuongNhap' => $quantity,
                        'GiaNhap' => $cost,
                        'ThanhTien' => $amount,
                    ]);
                }

                $receiptData = $receipt->getAttributes();
                $receiptData['MaPhieuNhapHang'] = $receipt->MaPhieuNhapHang;
                $totalQuantity = array_sum(array_column($items, 'SoLuongNhap'));
                SystemLogService::ghiNhatKy(
                    'NhapHang', 'Them', "PhieuNhapHang #{$receipt->getKey()}",
                    "Tạo phiếu nhập {$receipt->MaPhieuNhapHang} gồm " . count($items)
                        . " dòng, tổng số lượng {$totalQuantity}.",
                    $managerId, (int) $receipt->getKey(), 'phieunhaphang', null, $receiptData
                );

                return $receipt;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            // Nếu có yêu cầu khác vừa lưu cùng mã, chỉ trả lại phiếu đã lưu.
            $saved = PhieuNhapHang::where('MaPhieuNhapHang', $code)->first();
            if ($saved) {
                return $this->checkReplay($saved, $supplierId, $managerId);
            }

            report($exception);
            abort(409, 'Mã sản phẩm vừa được sử dụng ở yêu cầu khác. Vui lòng thử nhập hàng lại.');
        }
    }

    private function checkReplay(PhieuNhapHang $receipt, int $supplierId, int $managerId): PhieuNhapHang
    {
        abort_unless(
            (int) $receipt->NhaCungCapID === $supplierId
                && (int) $receipt->NguoiTaoID === $managerId
                && $receipt->TrangThai === 'DaNhap',
            409,
            'Mã phiếu nhập đã được sử dụng. Vui lòng tải lại trang.'
        );

        return $receipt;
    }

    private function lockExistingVariants(array $items, int $supplierId): Collection
    {
        $existing = collect($items)->where('type', 'existing');
        $variants = BienThe::query()->whereKey($existing->pluck('BienTheID')->all())
            ->orderBy('BienTheID')->lockForUpdate()->get()->keyBy('BienTheID');
        $products = SanPham::query()->whereKey($variants->pluck('SanPhamID')->unique()->values()->all())
            ->where('NhaCungCapID', $supplierId)
            ->whereIn('TrangThai', ['HoatDong', 'ChuaMoBan'])
            ->orderBy('SanPhamID')->lockForUpdate()->get()->keyBy('SanPhamID');

        foreach ($existing as $index => $item) {
            $variant = $variants->get((int) $item['BienTheID']);
            if (!$variant || !$products->has($variant->SanPhamID)) {
                throw ValidationException::withMessages([
                    "items.$index.BienTheID" => 'Biến thể không còn khả dụng hoặc không thuộc nhà cung cấp đã chọn.',
                ]);
            }
        }

        return $variants;
    }

    private function increaseStock(BienThe $variant, int $quantity, int $amount): void
    {
        $oldStock = (int) $variant->SoLuong;
        $stock = $oldStock + $quantity;
        if ($stock > self::MAX_STOCK) {
            throw ValidationException::withMessages(['items' => 'Số lượng tồn kho vượt giới hạn.']);
        }

        // Tính theo tồn thực tế, làm tròn đến đồng và giữ nguyên số lượng tạm giữ.
        $averageCost = BigInteger::of($variant->GiaVon)->multipliedBy($oldStock)
            ->plus($amount)->plus(intdiv($stock, 2))->quotient($stock)->toInt();

        $variant->update(['SoLuong' => $stock, 'GiaVon' => $averageCost]);
    }

    private function createProduct(array $item, int $supplierId): SanPham
    {
        $category = DanhMuc::query()->where('TrangThai', 'HoatDong')->lockForUpdate()->find($item['DanhMucID']);
        $brand = ThuongHieu::query()->where('TrangThai', 'HoatDong')->lockForUpdate()->find($item['ThuongHieuID']);
        if (!$category || !$brand) {
            throw ValidationException::withMessages([
                'items' => 'Danh mục và thương hiệu của sản phẩm mới phải đang hoạt động.',
            ]);
        }

        // Sản phẩm mới vào kho, chờ quản trị viên thiết lập giá bán và mở bán.
        return SanPham::create([
            'TenSanPham' => $item['TenSanPham'],
            'MaSKU' => $this->sku->forProduct($brand->getKey()),
            'Gia' => 0,
            'TrangThai' => 'ChuaMoBan',
            'NhaCungCapID' => $supplierId,
            'DanhMucID' => $category->getKey(),
            'ThuongHieuID' => $brand->getKey(),
        ]);
    }
}
