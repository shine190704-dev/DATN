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

    // Dùng ID tăng dần làm mã ngắn để dễ đọc, ví dụ PN01, PN02.
    public function getMaPhieuNhapHangAttribute(): string
    {
        $id = $this->attributes['PhieuNhapHangID'] ?? null;

        return $id
            ? 'PN' . str_pad((string) $id, 2, '0', STR_PAD_LEFT)
            : (string) ($this->attributes['MaPhieuNhapHang'] ?? '');
    }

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
