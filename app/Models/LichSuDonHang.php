<?php

namespace App\Models;

class LichSuDonHang extends LegacyModel
{
    protected $table = 'lichsudonhang';

    protected $primaryKey = 'LichSuDonHangID';

    protected $fillable = [
        'TrangThaiCu',
        'TrangThaiMoi',
        'GhiChu',
        'NgayCapNhat',
        'DonHangID',
        'NguoiThayDoiID',
    ];

    // Đơn đã từng ở một trong các trạng thái này chưa. Khóa dòng để tránh xử lý trùng.
    public static function hasStatus(int $orderID, array $statuses): bool
    {
        return self::query()->where('DonHangID', $orderID)
            ->whereIn('TrangThaiMoi', $statuses)
            ->lockForUpdate()
            ->first(['LichSuDonHangID']) !== null;
    }
}
