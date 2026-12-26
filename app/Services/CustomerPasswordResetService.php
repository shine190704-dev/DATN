<?php

namespace App\Services;

use App\Models\NguoiDung;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class CustomerPasswordResetService
{
    public function sendLink(string $email): void
    {
        $user = NguoiDung::query()->where('Email', $email)->first();
        if (!$user || $user->TrangThai !== 'HoatDong') {  //Email không tồn tại hoặc tài khoản bị khóa thì dừng
            return;
        }

        $token = Str::random(64);
        NguoiDung::query()->whereKey($user->getKey())->update([
            'MaDatLaiMatKhau' => Hash::make($token),
            'ThoiGianHetHanMaDatLaiMatKhau' => now()->addMinutes(15),
        ]);
      // gửi token xac thuc dên email
        $link = route('password.reset', ['token' => $token, 'email' => $user->Email]);

        // Gửi lỗi thì chỉ ghi log. Không báo riêng cho khách để tránh lộ email nào đã đăng ký.
        try {
            Mail::send('emails.customer.reset-password', [
                'name' => $user->Ho . ' ' . $user->Ten,
                'link' => $link,
            ], function ($message) use ($user) {
                $message->to($user->Email)->subject('Dollie - Yêu cầu đặt lại mật khẩu');
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function hasValidToken(string $email, string $token): bool
    {
        return $this->findUserForToken($email, $token) !== null;
    }

    public function reset(string $email, string $token, string $password): bool
    {
        $user = $this->findUserForToken($email, $token);
        if (!$user) {
            return false;
        }

        $passwordHash = Hash::make($password);

        // Chỉ cập nhật nếu token đã kiểm tra vẫn còn hiệu lực lúc ghi.
        return NguoiDung::query()->whereKey($user->getKey())
            ->where('MaDatLaiMatKhau', $user->MaDatLaiMatKhau)
            ->where('ThoiGianHetHanMaDatLaiMatKhau', '>=', now())
            ->update([
                'MatKhau' => $passwordHash,
                'MaDatLaiMatKhau' => null,
                'ThoiGianHetHanMaDatLaiMatKhau' => null,
                'NgayCapNhat' => now(),
            ]) === 1;
    }

    //Tìm người dùng có đúng email

    private function findUserForToken(string $email, string $token): ?NguoiDung
    {
        $user = NguoiDung::query()->where('Email', $email)
            ->whereNotNull('MaDatLaiMatKhau')
            ->where('ThoiGianHetHanMaDatLaiMatKhau', '>=', now())
            ->first();

        return $user && Hash::check($token, $user->MaDatLaiMatKhau) ? $user : null;
    }
}
