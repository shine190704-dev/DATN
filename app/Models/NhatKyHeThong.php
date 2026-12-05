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
        'MoTa',
        'NgayTao',
        'NguoiThaoTacID',
    ];

    protected $casts = [
        'NgayTao' => 'datetime',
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