<?php

namespace App\Services;

use App\Models\NguoiDung;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CustomerAuthService
{
    public function register(array $data): NguoiDung
    {
        if (NguoiDung::query()->where('Email', $data['email'])->exists()) {
            throw ValidationException::withMessages(['email' => 'Email này đã được đăng ký.']);
        }

        if (NguoiDung::query()->where('SoDienThoai', $data['phone'])->exists()) {
            throw ValidationException::withMessages(['phone' => 'Số điện thoại này đã được đăng ký.']);
        }

        // cắt chuỗi lấy tên là từ cuối
        $parts = preg_split('/\s+/', trim($data['name']));
        $name = array_pop($parts);

        try {
            $id = NguoiDung::query()->insertGetId([
                'Ho' => implode(' ', $parts),
                'Ten' => $name,
                'Email' => $data['email'],
                'SoDienThoai' => $data['phone'],
                'NgaySinh' => $data['birthday'],
                'MatKhau' => Hash::make($data['password']),
                'VaiTro' => 'KhachHang',
                'TrangThai' => 'HoatDong',
                'NgayXacThucEmail' => null,
                'NgayTao' => now(),
                'NgayCapNhat' => now(),
            ], 'NguoiDungID');
        } catch (QueryException) {
            throw ValidationException::withMessages([
                'email' => 'Email hoặc số điện thoại này đã được đăng ký.',
            ]);
        }

        return NguoiDung::query()->findOrFail($id);
    }

    // check so mật khẩu với bản băm đã lưu. 
    public function matchCredentials(string $email, string $password): ?NguoiDung
    {
        $user = NguoiDung::query()->where('Email', $email)->first();

        return $user && Hash::check($password, $user->MatKhau) ? $user : null;
    }
}
