<?php

namespace App\Models;

class ChiTietPhieuNhapHang extends LegacyModel
{
    protected $table = 'chitietphieunhaphang';

    protected $primaryKey = 'ChiTietPhieuNhapHangID';

    protected $fillable = [
        'SoLuongNhap',
        'GiaNhap',
        'ThanhTien',
        'GhiChu',
        'PhieuNhapHangID',
        'BienTheID',
    ];

    // Quan hệ với phiếu nhập hàng
    public function phieuNhapHang()
    {
        return $this->belongsTo(
            PhieuNhapHang::class, 'PhieuNhapHangID'
        );
    }

    // Quan hệ với biến thể sản phẩm
    public function bienThe()
    {
        return $this->belongsTo(
            BienThe::class, 'BienTheID'
        );
    }
}