<?php

namespace App\Models;

class BienThe extends LegacyModel
{
    protected $table = 'bienthe';

    protected $primaryKey = 'BienTheID';

    protected $fillable = [
        'MaSKU',
        'MauSac',
        'KichThuoc',
        'GiaBienThe',
        'GiaVon',
        'SoLuong',
        'SoLuongTamGiu',
        'LuongTonKhoThap',
        'SanPhamID',
    ];

    // Quan hệ với sản phẩm
    public function sanPham()
    {
        return $this->belongsTo(SanPham::class, 'SanPhamID');
    }

    // Lịch sử nhập hàng của biến thể
    public function chiTietPhieuNhapHangs()
    {
        return $this->hasMany(
            ChiTietPhieuNhapHang::class, 'BienTheID'
        );
    }
}