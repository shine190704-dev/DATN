<?php

namespace App\Models;

class ChiTietDonDatHang extends LegacyModel
{
    protected $table = 'chitietdondathang';

    protected $primaryKey = 'ChiTietDonDatHangID';

    protected $fillable = [
        'MauSac',
        'KichThuoc',
        'SoLuongDat',
        'SoLuongDaNhan',
        'GiaNhap',
        'ThanhTien',
        'GhiChu',
        'DonDatHangID',
        'SanPhamID',
        'BienTheID',
    ];

    // Quan hệ với đơn đặt hàng
    public function donDatHang()
    {
        return $this->belongsTo(
            DonDatHang::class, 'DonDatHangID', 'DonDatHangID'
        );
    }

    // Quan hệ với sản phẩm
    public function sanPham()
    {
        return $this->belongsTo(
            SanPham::class, 'SanPhamID', 'SanPhamID'
        );
    }

    // Quan hệ với biến thể
    public function bienThe()
    {
        return $this->belongsTo(
            BienThe::class, 'BienTheID', 'BienTheID'
        );
    }
}