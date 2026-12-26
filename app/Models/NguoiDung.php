<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class NguoiDung extends LegacyModel
{
    protected $table = 'nguoidung';

    protected $primaryKey = 'NguoiDungID';

    protected $fillable = [
        'Ho',
        'Ten',
        'Email',
        'SoDienThoai',
        'NgaySinh',
        'NgayXacThucEmail',
        'MatKhau',
        'VaiTro',
        'TrangThai',
        'MaDatLaiMatKhau',
        'ThoiGianHetHanMaDatLaiMatKhau',
        'NgayTao',
        'NgayCapNhat',
    ];

    protected $hidden = [
        'MatKhau',
        'MaDatLaiMatKhau',
    ];

    protected $casts = [
        'NgayXacThucEmail' => 'datetime',
    ];

    // Danh sách phiếu nhập do người dùng lập
    public function phieuNhapHangs()
    {
        return $this->hasMany(
            PhieuNhapHang::class, 'NguoiTaoID'
        );
    }

    /** Khách hàng mới là tài khoản khách đăng ký trong tháng hiện tại. */
    public function scopeNewCustomersThisMonth(Builder $query): void
    {
        $query->where('VaiTro', 'KhachHang')
            ->where('NgayTao', '>=', now()->startOfMonth())
            ->where('NgayTao', '<', now()->startOfMonth()->addMonth());
    }
}
