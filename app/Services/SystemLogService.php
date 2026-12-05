<?php

namespace App\Services;

use App\Models\NhatKyHeThong;
use App\Models\NguoiDung;

class SystemLogService
{
    /**
     * Ghi nhật ký thao tác của Admin và Nhân viên.
     */
    public static function ghiNhatKy(
        string $phanHe,
        string $hanhDong,
        string $doiTuong,
        string $moTa,
        ?int $nguoiThaoTacID = null
    ): void {

        // 1. Lấy ID người đang đăng nhập quản trị
        $nguoiThaoTacID = $nguoiThaoTacID
            ?? session('AdminNguoiDungID');

        // Không xác định được người thao tác
        if (!$nguoiThaoTacID) {
            return;
        }

        // 2. Kiểm tra thông tin và vai trò người thao tác
        $nguoiThaoTac = NguoiDung::query()
            ->where('NguoiDungID', $nguoiThaoTacID)
            ->whereIn('VaiTro', ['Admin', 'NhanVien'])
            ->where('TrangThai', 'HoatDong')
            ->first();

        // Không ghi nhật ký của khách hàng
        if (!$nguoiThaoTac) {
            return;
        }

        // 3. Lưu nhật ký hệ thống
        NhatKyHeThong::create([
            'PhanHe' => $phanHe,
            'HanhDong' => $hanhDong,
            'DoiTuong' => $doiTuong,
            'MoTa' => $moTa,
            'NgayTao' => now(),
            'NguoiThaoTacID' => $nguoiThaoTacID,
        ]);
    }
}