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

class ReturnWorkflow
{
    public function originalId(int $id): int
    {
        return (int) YeuCauDoiTra::query()->whereKey($id)->value('DonHangID');
    }

    // Các luồng ghi luôn khóa đơn gốc trước, rồi đến yêu cầu đổi trả để dùng cùng thứ tự khóa.
    public function lockContext(int $id, ?int $originalId = null): array
    {
        $originalId ??= $this->originalId($id);
        $original = DonHang::query()->lockForUpdate()->find($originalId);
        $refund = YeuCauDoiTra::query()->lockForUpdate()->find($id);
        abort_if(!$refund || !$original || (int) $refund->DonHangID !== (int) $original->DonHangID, 404);

        return [$original, $refund];
    }

    private function receiptHasAudit(YeuCauDoiTra $refund, Collection $lines): bool
    {
        return !$lines->contains(fn ($line) => (int) $line->SoLuongNhapLai > 0)
            || NhatKyHeThong::query()->where('PhanHe', 'DoiTra')
                ->where('HanhDong', YeuCauDoiTra::STATUS_RECEIVED)
                ->where('DoiTuong', $this->code($refund))->exists();
    }

    public function code(YeuCauDoiTra $refund): string
    {
        return 'YC' . str_pad((string) $refund->getKey(), 3, '0', STR_PAD_LEFT);
    }

    public function exchangeQuantities(Collection $lines, string $quantityField = 'SoLuongDaNhan'): array
    {
        return $lines->groupBy('chiTietDonHang.BienTheID')->map(fn ($group) => (int) $group->sum($quantityField))
            ->sortKeys()->all();
    }
    //Kiểm tra số lượng tồn kho khả dụng của các biến thể được yêu cầu đổi trả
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

    public function hasEnoughStock(array $stock): bool
    {
        return $stock !== [] && !collect($stock)->contains(fn ($line) => !($line['DuTon'] ?? false));
    }

    public function hasStockShortage(array $stock): bool
    {
        return collect($stock)->contains(fn ($line) => $line !== null && !$line['DuTon']);
    }

    public function refundLines(YeuCauDoiTra $refund, bool $lock = false): Collection
    {
        return $refund->chiTiets()->with([
            'chiTietDonHang' => fn ($query) => $query->orderBy('ChiTietDonHangID')->when($lock, fn ($q) => $q->lockForUpdate()),
        ])->orderBy('ChiTietYeuCauDoiTraID')->when($lock, fn ($q) => $q->lockForUpdate())->get();
    }

    // Bước tạo đơn thay thế hoặc hoàn tiền chỉ xét các dòng đã ghi nhận số lượng thực nhận.
    public function receivedLines(YeuCauDoiTra $refund, bool $lock = false): Collection
    {
        return $this->refundLines($refund, $lock)->filter(fn ($line) => (int) $line->SoLuongDaNhan > 0)->values();
    }

    // Xác minh đơn gốc, khách hàng và dòng thực nhận thuộc cùng một yêu cầu, rồi đối chiếu lịch sử đã xử lý.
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
    //tính lại tiền hoàn hàng cho khách   ( giá lúc mua x số lượng) - giảm giá theo tỷ lệ
    public function quote(DonHang $original, Collection $lines, bool $lock = false): array
    {
        $items = ChiTietDonHang::query()->where('DonHangID', $original->getKey())->orderBy('ChiTietDonHangID')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $gross = (int) $items->sum(fn ($item) => (int) $item->GiaTaiThoiDiemMua * (int) $item->SoLuong);
        $discount = (int) $original->SoTienGiam;
        if ($discount < 0 || $discount > $gross || $gross - $discount > (int) $original->TongTien) {
            $this->invalid('Tổng tiền và giảm giá của đơn gốc chưa khớp. Cần đối soát trước khi hoàn tiền.');
        }

        // Phân bổ theo giá trị trước giảm, làm tròn theo tổng lũy kế để không thất thoát một đồng.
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
    // Xác minh số lượng đã bán của các biến thể theo đơn gốc trước khi trừ đi khi hoàn tiền hoặc đổi hàng.
    public function applySales(Collection $returned, array $replacementProducts = [], array $replacementVariants = []): void
    {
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
            }  //trừ số lượng đã bán của sản phẩm theo đơn gốc, cộng lại số lượng đã bán của sản phẩm thay thế nếu có
            $product->DaBan = (int) $product->DaBan - $decrease + ($replacementProducts[$id] ?? 0);
            if (!$product->save()) {
                throw new RuntimeException('Không thể cập nhật số lượng đã bán.');
            }
        }
    }

    public function finish(YeuCauDoiTra $refund): void
    {
        $refund->TrangThai = YeuCauDoiTra::STATUS_COMPLETED;
        $refund->NgayHoanTat = now();
        if (!$refund->save()) {
            throw new RuntimeException('Không thể hoàn thành yêu cầu đổi trả.');
        }
    }

    public function invalid(string $message): never
    {
        throw ValidationException::withMessages(['DoiTra' => $message]);
    }
}
