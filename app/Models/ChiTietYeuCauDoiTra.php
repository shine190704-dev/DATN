<?php

namespace App\Models;

class ChiTietYeuCauDoiTra extends LegacyModel
{
    protected $table = 'chitietyeucaudoitra';

    protected $primaryKey = 'ChiTietYeuCauDoiTraID';

    protected $fillable = [
        'SoLuongDoiTra',
        'SoLuongDaNhan',
        'SoLuongNhapLai',
        'SoTienHoan',
        'GhiChu',
        'YeuCauDoiTraID',
        'ChiTietDonHangID',
    ];

    // Chi tiết thuộc một yêu cầu đổi trả
    public function yeuCauDoiTra()
    {
        return $this->belongsTo(
            YeuCauDoiTra::class,
            'YeuCauDoiTraID',
            'YeuCauDoiTraID'
        );
    }

    // Chi tiết đổi trả tham chiếu chi tiết đơn hàng
    public function chiTietDonHang()
    {
        return $this->belongsTo(
            ChiTietDonHang::class,
            'ChiTietDonHangID',
            'ChiTietDonHangID'
        );
    }
}