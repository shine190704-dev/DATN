<?php

namespace App\Services;

use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

class CustomerEmailVerificationService
{
    private const COOLDOWN = 60;
    private const ACCOUNT_KEY = 'dollie-email-verification:';
    private const RESEND_KEY = 'dollie-resend-ip:';

    // Chỉ tra thời gian chờ của tài khoản trong phiên, tránh tiết lộ email nào đã đăng ký.
    public function retryAfter(string $ip, int|string|null $pendingId): int
    {
        return max(
            RateLimiter::availableIn(self::RESEND_KEY . $ip),
            $pendingId ? RateLimiter::availableIn(self::ACCOUNT_KEY . $pendingId) : 0
        );
    }

    public function pendingEmail(int|string|null $id): ?string
    {
        return NguoiDung::query()
            ->where('VaiTro', 'KhachHang')
            ->whereNull('NgayXacThucEmail')
            ->find($id)?->Email;
    }

    public function send(NguoiDung $user): bool
    {
        // Giới hạn gửi theo tài khoản, kể cả khi đổi địa chỉ IP.
        $key = self::ACCOUNT_KEY . $user->NguoiDungID;
        if (RateLimiter::hit($key, self::COOLDOWN) > 1) {
            return false;
        }

        $link = URL::temporarySignedRoute('verification.verify', now()->addMinutes(15), [
            'id' => $user->NguoiDungID,
            'hash' => hash('sha256', $user->Email),
        ]);

        try {
            Mail::send('emails.customer.verify-email', [
                'name' => $user->Ho . ' ' . $user->Ten,
                'link' => $link,
            ], function ($message) use ($user) {
                $message->to($user->Email)->subject('Dollie - Xác thực tài khoản');
            });

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    public function verify(int|string $id, string $hash): bool
    {
        return DB::transaction(function () use ($id, $hash): bool {
            $user = NguoiDung::query()->where('VaiTro', 'KhachHang')->lockForUpdate()->find($id);
            if (!$user || $user->TrangThai !== 'HoatDong'
                || !hash_equals(hash('sha256', $user->Email), $hash)) {
                return false;
            }

            if (!$user->NgayXacThucEmail) {
                $user->NgayXacThucEmail = now();
                $user->NgayCapNhat = now();
                $user->save();
            }

            return true;
        });
    }

    public function resend(string $email, string $ip): void
    {
        // Dùng bộ đếm riêng cho gửi lại, kể cả khi email không tồn tại.
        if (RateLimiter::hit(self::RESEND_KEY . $ip, self::COOLDOWN) > 1) {
            return;
        }

        $user = NguoiDung::query()->where('Email', $email)
            ->where('VaiTro', 'KhachHang')
            ->where('TrangThai', 'HoatDong')
            ->whereNull('NgayXacThucEmail')
            ->first();

        if ($user) {
            $this->send($user);
        }
    }
}
