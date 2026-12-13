<?php

namespace App\Models;

class PhieuNhapHang extends LegacyModel
{
    protected $table = 'phieunhaphang';

    protected $primaryKey = 'PhieuNhapHangID';

    protected $fillable = [
        'MaPhieuNhapHang',
        'TrangThai',
        'TongTien',
        'NgayNhapHang',
        'GhiChu',
        'NgayTao',
        'NgayCapNhat',
        'NhaCungCapID',
        'NguoiTaoID',
    ];

    // Nhà cung cấp
    public function nhaCungCap()
    {
        return $this->belongsTo(
            NhaCungCap::class,
            'NhaCungCapID'
        );
    }

    // Người lập phiếu nhập
    public function nguoiTao()
    {
        return $this->belongsTo(
            NguoiDung::class,
            'NguoiTaoID'
        );
    }

    // Danh sách chi tiết phiếu nhập
    public function chiTiets()
    {
        return $this->hasMany(
            ChiTietPhieuNhapHang::class,
            'PhieuNhapHangID'
        );
    }
}