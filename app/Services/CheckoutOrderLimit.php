<?php

namespace App\Services;

use App\Models\DonHang;
use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutOrderLimit
{
    private const PENDING_STATUSES = ['MoiTao', 'ChoXacNhan', 'Chờ xác nhận'];
    private const MAX_PENDING_COD_ORDERS = 3; //giới hạn chỉ đặt 3 đơn hàng

    public function assertCanCreate(int $userId, string $paymentMethod): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Order limits must be checked inside the order transaction.');
        }

        // Serialize checkout attempts by locking the customer row first.
        if (!NguoiDung::query()->whereKey($userId)->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['order' => 'Tài khoản khách hàng không hợp lệ.']);
        }

        if ($paymentMethod === 'payos' && $this->hasPendingPayOSOrder($userId)) {
            throw ValidationException::withMessages([
                'order' => 'Bạn đang có đơn hàng chờ thanh toán. Vui lòng hoàn tất thanh toán hoặc hủy đơn hàng trước khi tiếp tục đặt hàng.',
            ]);
        }
        //Có 3 đơn thì chặn lại
        if ($paymentMethod === 'cod' && $this->pendingCodOrders($userId) >= self::MAX_PENDING_COD_ORDERS) {
            throw ValidationException::withMessages([
                'order' => 'Bạn đã có 3 đơn hàng đang chờ xác nhận. Vui lòng chờ cửa hàng xử lý hoặc hủy đơn hàng trước khi tiếp tục đặt hàng.',
            ]);
        }
    }

    private function hasPendingPayOSOrder(int $userId): bool
    {
        $now = now();
        $legacyCutoff = $now->copy()->subMinutes(15);
        //Đếm số đơn COD đang chờ xác nhận của khách
        return DonHang::query()->where('NguoiDungID', $userId)
            ->whereRaw("LOWER(TRIM(COALESCE(PhuongThucThanhToan, ''))) = ?", ['payos'])
            ->whereIn('TrangThai', self::PENDING_STATUSES)
            ->whereIn('TrangThaiThanhToan', [...DonHang::UNPAID_STATUSES, DonHang::PARTIALLY_PAID])
            ->where(function ($query) use ($now, $legacyCutoff): void {
                $query->where('ThoiHanThanhToan', '>', $now)
                    ->orWhere(function ($query) use ($legacyCutoff): void {
                        $query->whereNull('ThoiHanThanhToan')
                            ->where(function ($query) use ($legacyCutoff): void {
                                // Without a creation time, we cannot prove that the legacy order expired.
                                $query->whereNull('NgayTao')
                                    ->orWhere('NgayTao', '>', $legacyCutoff);
                            });
                    });
            })
            ->exists();
    }

    private function pendingCodOrders(int $userId): int
    {
        return DonHang::query()->where('NguoiDungID', $userId)
            ->whereRaw("LOWER(TRIM(COALESCE(PhuongThucThanhToan, ''))) = ?", ['cod'])
            ->whereIn('TrangThai', self::PENDING_STATUSES)
            ->count();
    }
}
