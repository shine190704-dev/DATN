<?php

namespace App\Models;

class DanhGia extends LegacyModel
{
    protected $table = 'danhgia';

    protected $primaryKey = 'DanhGiaID';

    protected $fillable = [
        'DiemDanhGia',
        'BinhLuan',
        'TrangThai',
        'NgayTao',
        'NgayCapNhat',
        'NguoiDungID',
        'SanPhamID',
        'DonHangID',
    ];

    protected $casts = [
        'DiemDanhGia' => 'integer',
        'NgayTao' => 'datetime',
        'NgayCapNhat' => 'datetime',
    ];

    // Người dùng thực hiện đánh giá
    public function nguoiDung()
    {
        return $this->belongsTo(
            NguoiDung::class,
            'NguoiDungID',
            'NguoiDungID'
        );
    }

    // Sản phẩm được đánh giá
    public function sanPham()
    {
        return $this->belongsTo(
            SanPham::class,
            'SanPhamID',
            'SanPhamID'
        );
    }

    // Đơn hàng chứa sản phẩm được đánh giá
    public function donHang()
    {
        return $this->belongsTo(
            DonHang::class,
            'DonHangID',
            'DonHangID'
        );
    }
}