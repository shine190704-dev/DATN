<?php

namespace App\Models;

class YeuCauDoiTra extends LegacyModel
{
    public const STATUS_PENDING = 'ChoXuLy';
    public const PENDING_STATUSES = [self::STATUS_PENDING, 'DangXuLy', 'Chờ xử lý'];

    protected $table = 'yeucaudoitra';

    protected $primaryKey = 'YeuCauDoiTraID';

    protected $fillable = [
        'LoaiYeuCau',
        'LyDo',
        'MoTa',
        'AnhMinhChung',
        'VideoMinhChung',
        'SoTienHoan',
        'TrangThai',
        'GhiChuXuLy',
        'NgayYeuCau',
        'NgayXuLy',
        'DonHangID',
        'NguoiDungID',
        'NguoiXuLyID',
    ];
}
