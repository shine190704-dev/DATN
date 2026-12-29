<?php

namespace App\Services;

use App\Models\BienThe;
use App\Models\ChiTietDonHang;
use App\Models\DonHang;
use App\Models\NhatKyHeThong;
use App\Models\SanPham;
use App\Models\YeuCauDoiTra;
use Brick\Math\BigInteger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

// Các hàm dùng chung cho đổi trả: kiểm tra kho, tính tiền hoàn, cập nhật số đã bán.
// Được gọi từ RefundService, CreateAdminOrder, OrderStatusService và OrderQueries.
class ReturnWorkflow
{
    // Lấy ID đơn gốc của yêu cầu đổi trả
    public function originalId(int $id): int
    {
        return (int) YeuCauDoiTra::query()->whereKey($id)->value('DonHangID');
    }

    // Khóa đơn gốc và yêu cầu đổi trả để hai người không xử lý cùng lúc
    public function lockContext(int $id, ?int $originalId = null): array
    {
        $originalId ??= $this->originalId($id);
        $original = DonHang::query()->lockForUpdate()->find($originalId);
        $refund = YeuCauDoiTra::query()->lockForUpdate()->find($id);
        abort_if(!$refund || !$original || (int) $refund->DonHangID !== (int) $original->DonHangID, 404);

        return [$original, $refund];
    }

    // Nếu có hàng nhập lại kho thì phải có nhật ký lúc nhận hàng
    private function receiptHasAudit(YeuCauDoiTra $refund, Collection $lines): bool
    {
        return !$lines->contains(fn ($line) => (int) $line->SoLuongNhapLai > 0)
            || NhatKyHeThong::query()->where('PhanHe', 'DoiTra')
                ->where('HanhDong', YeuCauDoiTra::STATUS_RECEIVED)
                ->where('DoiTuong', $this->code($refund))->exists();
    }

    // Tạo mã yêu cầu, ví dụ: 1 -> YC001
    public function code(YeuCauDoiTra $refund): string
    {
        return 'YC' . str_pad((string) $refund->getKey(), 3, '0', STR_PAD_LEFT);
    }

    // Cộng số lượng theo từng biến thể, ví dụ: biến thể 5 cần đổi 2 con
    public function exchangeQuantities(Collection $lines, string $quantityField = 'SoLuongDaNhan'): array
    {
        return $lines->groupBy('chiTietDonHang.BienTheID')->map(fn ($group) => (int) $group->sum($quantityField))
            ->sortKeys()->all();
    }

    // KIỂM TRA KHO: từng sản phẩm còn đủ hàng để đổi cho khách không
    public function stockForExchange(YeuCauDoiTra $refund, Collection $lines, string $quantityField, bool $lock = false): array
    {
        $variants = BienThe::query()->whereKey($lines->pluck('chiTietDonHang.BienTheID')->filter()->unique()->all())->orderBy('BienTheID')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('BienTheID');
        $matched = $lines->filter(function ($line) use ($variants, $refund, $quantityField) {
            $item = $line->chiTietDonHang;
            $variant = $item?->BienTheID ? $variants->get($item->BienTheID) : null;

            return $variant && (int) $item->DonHangID === (int) $refund->DonHangID
                && (int) $item->SanPhamID === (int) $variant->SanPhamID && (int) $line->$quantityField > 0;
        })->keyBy('ChiTietYeuCauDoiTraID');
        $demand = $this->exchangeQuantities($matched, $quantityField);

        return $lines->mapWithKeys(function ($line) use ($matched, $variants, $demand) {
            if (!$matched->has($line->getKey())) {
                return [$line->getKey() => null];
            }

            $variant = $variants->get($line->chiTietDonHang->BienTheID);
            // Số còn dùng được = tồn kho - tạm giữ
            $available = (int) $variant->SoLuong - (int) $variant->SoLuongTamGiu;
            $quantity = $demand[$variant->getKey()];

            return [$line->getKey() => [
                'BienTheID' => $variant->getKey(),
                'MaSKU' => $variant->MaSKU,
                'TonKhaDung' => $available,
                'SoLuongCanDoi' => $quantity,
                'DuTon' => $available >= $quantity,
            ]];
        })->all();
    }

    // Tất cả sản phẩm đều đủ hàng để đổi
    public function hasEnoughStock(array $stock): bool
    {
        return $stock !== [] && !collect($stock)->contains(fn ($line) => !($line['DuTon'] ?? false));
    }

    // Có ít nhất một sản phẩm bị thiếu hàng
    public function hasStockShortage(array $stock): bool
    {
        return collect($stock)->contains(fn ($line) => $line !== null && !$line['DuTon']);
    }

    // Lấy các sản phẩm khách muốn đổi trả
    public function refundLines(YeuCauDoiTra $refund, bool $lock = false): Collection
    {
        return $refund->chiTiets()->with([
            'chiTietDonHang' => fn ($query) => $query->orderBy('ChiTietDonHangID')->when($lock, fn ($q) => $q->lockForUpdate()),
        ])->orderBy('ChiTietYeuCauDoiTraID')->when($lock, fn ($q) => $q->lockForUpdate())->get();
    }

    // Chỉ lấy các sản phẩm cửa hàng đã thực nhận
    public function receivedLines(YeuCauDoiTra $refund, bool $lock = false): Collection
    {
        return $this->refundLines($refund, $lock)->filter(fn ($line) => (int) $line->SoLuongDaNhan > 0)->values();
    }

    // Kiểm tra trước khi hoàn tiền hoặc đổi hàng: đúng khách, đơn đã hoàn thành, đúng sản phẩm và số lượng
    public function verifyReceived(DonHang $original, YeuCauDoiTra $refund, Collection $lines, bool $lock = false): void
    {
        if ($original->isExchange() || (int) $original->NguoiDungID !== (int) $refund->NguoiDungID) {
            $this->invalid('Đơn gốc hoặc tài khoản khách hàng không khớp yêu cầu đổi trả.');
        }
        if (!in_array($original->TrangThai, ['HoanThanh', 'Hoàn thành'], true)) {
            $this->invalid('Đơn hàng gốc phải hoàn thành trước khi xử lý đổi trả.');
        }
        if ($lines->isEmpty() || $lines->contains(fn ($line) => !$line->chiTietDonHang
            || (int) $line->chiTietDonHang->DonHangID !== (int) $original->getKey()
            || !$line->chiTietDonHang->BienTheID
            || (int) $line->SoLuongDaNhan > min((int) $line->SoLuongDoiTra, (int) $line->chiTietDonHang->SoLuong))) {
            $this->invalid('Chi tiết hàng thực nhận hoặc biến thể gốc chưa đủ dữ liệu để xử lý.');
        }
        if (!$this->receiptHasAudit($refund, $lines)) {
            $this->invalid('Yêu cầu cũ chưa có nhật ký nhập kho. Cần đối soát trước khi xử lý tiếp.');
        }

        // Cộng các lần đổi trả trước, tổng không được vượt số đã mua. Ví dụ mua 3, đã trả 2 thì chỉ còn trả được 1.
        $processed = DB::table('chitietyeucaudoitra as ct')
            ->join('yeucaudoitra as yc', 'yc.YeuCauDoiTraID', '=', 'ct.YeuCauDoiTraID')
            ->where('yc.YeuCauDoiTraID', '<>', $refund->getKey())
            ->where('yc.DonHangID', $original->getKey())
            ->whereIn('yc.TrangThai', YeuCauDoiTra::STATUS_VALUES[YeuCauDoiTra::STATUS_COMPLETED])
            ->whereIn('ct.ChiTietDonHangID', $lines->pluck('ChiTietDonHangID'))
            ->orderBy('ct.ChiTietYeuCauDoiTraID')->when($lock, fn ($query) => $query->lockForUpdate())
            ->get(['ct.ChiTietDonHangID', 'ct.SoLuongDaNhan'])->groupBy('ChiTietDonHangID');
        foreach ($lines as $line) {
            $previous = $processed->get($line->ChiTietDonHangID, collect())->sum('SoLuongDaNhan');
            if ($previous + (int) $line->SoLuongDaNhan > (int) $line->chiTietDonHang->SoLuong) {
                $this->invalid('Dòng đơn gốc đã được xử lý đổi trả trước đó. Cần đối soát số lượng.');
            }
        }
    }

    // TÍNH TIỀN HOÀN = (giá lúc mua x số lượng thực nhận) - phần giảm giá theo tỷ lệ. Không hoàn phí ship.
    // Ví dụ: mua 2 con giá 200.000đ, giảm 10%, trả 1 con thì hoàn 200.000 - 20.000 = 180.000đ.
    public function quote(DonHang $original, Collection $lines, bool $lock = false): array
    {
        $items = ChiTietDonHang::query()->where('DonHangID', $original->getKey())->orderBy('ChiTietDonHangID')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $gross = (int) $items->sum(fn ($item) => (int) $item->GiaTaiThoiDiemMua * (int) $item->SoLuong);
        $discount = (int) $original->SoTienGiam;
        if ($discount < 0 || $discount > $gross || $gross - $discount > (int) $original->TongTien) {
            $this->invalid('Tổng tiền và giảm giá của đơn gốc chưa khớp. Cần đối soát trước khi hoàn tiền.');
        }

        // Chia tiền giảm giá cho từng sản phẩm theo giá trị, làm tròn sao cho tổng không lệch đồng nào
        $discountThrough = fn (int $amount) => $gross === 0 ? 0
            : BigInteger::of($discount)->multipliedBy($amount)->quotient($gross)->toInt();
        $received = $lines->keyBy('ChiTietDonHangID');
        $offset = 0;
        $amounts = [];
        foreach ($items as $item) {
            $line = $received->get($item->getKey());
            $price = (int) $item->GiaTaiThoiDiemMua;
            if ($line) {
                $amount = $price * (int) $line->SoLuongDaNhan;
                $amounts[$line->getKey()] = $amount - ($discountThrough($offset + $amount) - $discountThrough($offset));
            }
            $offset += $price * (int) $item->SoLuong;
        }

        return $amounts;
    }

    // CẬP NHẬT SỐ ĐÃ BÁN: trừ số của hàng khách trả, đổi hàng thì cộng số của hàng giao mới
    public function applySales(Collection $returned, array $replacementProducts = [], array $replacementVariants = []): void
    {
        // Đếm số lượng cần trừ theo sản phẩm và biến thể
        $deductProducts = [];
        $deductVariants = [];
        foreach ($returned as $line) {
            $item = $line->chiTietDonHang;
            $quantity = (int) $line->SoLuongDaNhan;
            $deductProducts[$item->SanPhamID] = ($deductProducts[$item->SanPhamID] ?? 0) + $quantity;
            $deductVariants[$item->BienTheID] = ($deductVariants[$item->BienTheID] ?? 0) + $quantity;
        }

        $variants = BienThe::query()->whereKey(array_keys($deductVariants + $replacementVariants))->orderBy('BienTheID')
            ->lockForUpdate()->get()->keyBy('BienTheID');
        $products = SanPham::query()->whereKey(array_keys($deductProducts + $replacementProducts))->orderBy('SanPhamID')
            ->lockForUpdate()->get()->keyBy('SanPhamID');
        // Số đã bán phải đủ để trừ, không đủ thì báo lỗi
        $netVariants = NetSales::byVariant()->whereIn('BienTheID', array_keys($deductVariants))->pluck('SoLuongDaBan', 'BienTheID');
        foreach ($returned as $line) {
            $item = $line->chiTietDonHang;
            if ((int) $variants->get($item->BienTheID)?->SanPhamID !== (int) $item->SanPhamID
                || (int) $netVariants->get($item->BienTheID, 0) < $deductVariants[$item->BienTheID]) {
                $this->invalid('Số đã bán theo biến thể không đủ hoặc không khớp. Cần đối soát dữ liệu.');
            }
        }

        foreach (array_keys($deductProducts + $replacementProducts) as $id) {
            $product = $products->get($id);
            $decrease = $deductProducts[$id] ?? 0;
            if (!$product || (int) $product->DaBan < $decrease) {
                $this->invalid('Số đã bán của sản phẩm không đủ. Cần đối soát dữ liệu.');
            }
            // Ví dụ trả hàng: 10 - 1 = 9. Đổi hàng: 10 - 1 + 1 = 10.
            $product->DaBan = (int) $product->DaBan - $decrease + ($replacementProducts[$id] ?? 0);
            if (!$product->save()) {
                throw new RuntimeException('Không thể cập nhật số lượng đã bán.');
            }
        }
    }

    // Chuyển yêu cầu sang Hoàn thành
    public function finish(YeuCauDoiTra $refund): void
    {
        $refund->TrangThai = YeuCauDoiTra::STATUS_COMPLETED;
        $refund->NgayHoanTat = now();
        if (!$refund->save()) {
            throw new RuntimeException('Không thể hoàn thành yêu cầu đổi trả.');
        }
    }

    // Báo lỗi đổi trả cho người dùng
    public function invalid(string $message): never
    {
        throw ValidationException::withMessages(['DoiTra' => $message]);
    }
}
