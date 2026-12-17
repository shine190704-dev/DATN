<?php

namespace App\Models;

class ChiTietDonHang extends LegacyModel
{
    protected $table = 'chitietdonhang';

    protected $primaryKey = 'ChiTietDonHangID';

    protected $fillable = [
        'TenSanPham',
        'MauSac',
        'HinhAnh',
        'KichThuoc',
        'SoLuong',
        'GiaTaiThoiDiemMua',
        'DonHangID',
        'BienTheID',
        'SanPhamID',
    ];

    // Một chi tiết đơn hàng có thể có nhiều chi tiết đổi trả
    public function chiTietYeuCauDoiTras()
    {
        return $this->hasMany(
            ChiTietYeuCauDoiTra::class,
            'ChiTietDonHangID',
            'ChiTietDonHangID'
        );
    }
}
