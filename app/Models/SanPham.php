<?php

namespace App\Models;

class SanPham extends LegacyModel
{
    protected $table = 'sanpham';

    protected $primaryKey = 'SanPhamID';

    protected $fillable = [
        'TenSanPham',
        'MoTa',
        'Gia',
        'ChatLieu',
        'BoLoc',
        'MaSKU',
        'NoiBat',
        'DaBan',
        'TrangThai',
        'NgayTao',
        'NgayMoBan',
        'NgayCapNhat',
        'NhaCungCapID',
        'DanhMucID',
        'ThuongHieuID',
    ];

    // Nhà cung cấp
    public function nhaCungCap()
    {
        return $this->belongsTo(
            NhaCungCap::class, 'NhaCungCapID'
        );
    }

    // Danh sách biến thể sản phẩm
    public function bienThes()
    {
        return $this->hasMany(
            BienThe::class, 'SanPhamID'
        );
    }
}