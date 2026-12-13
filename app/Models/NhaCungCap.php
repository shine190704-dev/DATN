<?php

namespace App\Models;

class NhaCungCap extends LegacyModel
{
    protected $table = 'nhacungcap';

    protected $primaryKey = 'NhaCungCapID';

    protected $fillable = [
        'TenNhaCungCap',
        'SoDienThoai',
        'Email',
        'DiaChi',
        'TrangThai',
        'NgayCapNhat',
    ];

    // Danh sách phiếu nhập hàng
    public function phieuNhapHangs()
    {
        return $this->hasMany(
            PhieuNhapHang::class, 'NhaCungCapID'
        );
    }

    // Danh sách sản phẩm của nhà cung cấp
    public function sanPhams()
    {
        return $this->hasMany(
            SanPham::class, 'NhaCungCapID'
        );
    }
}