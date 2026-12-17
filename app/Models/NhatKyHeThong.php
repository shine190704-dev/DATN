<?php

namespace App\Models;

class NhatKyHeThong extends LegacyModel
{
    protected $table = 'nhatkyhethong';

    protected $primaryKey = 'NhatKyHeThongID';

    protected $fillable = [
        'PhanHe',
        'HanhDong',
        'DoiTuong',
        'DoiTuongID',
        'DuLieuCu',
        'DuLieuMoi',
        'MoTa',
        'NgayTao',
        'NguoiThaoTacID',
    ];

    protected $casts = [
        'NgayTao' => 'datetime',
        'DoiTuongID' => 'integer',
        'DuLieuCu' => 'array',
        'DuLieuMoi' => 'array',
    ];

    // Liên kết với người thực hiện thao tác
    public function nguoiThaoTac()
    {
        return $this->belongsTo(
            NguoiDung::class,
            'NguoiThaoTacID',
            'NguoiDungID'
        );
    }
}
