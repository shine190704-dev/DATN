<?php

namespace App\Models;

class YeuCauDoiTra extends LegacyModel
{
    public const STATUS_PENDING = 'ChoXuLy';
    public const STATUS_APPROVED = 'DaDuyet';
    public const STATUS_RECEIVED = 'DaNhanHang';
    public const STATUS_COMPLETED = 'HoanThanh';
    public const STATUS_REJECTED = 'TuChoi';
    public const STATUS_CANCELED = 'DaHuy';

    public const PENDING_STATUSES = [
        self::STATUS_PENDING,
        'DangXuLy',
        'Chờ xử lý'
    ];

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Chờ xử lý',
        self::STATUS_APPROVED => 'Đã chấp thuận',
        self::STATUS_RECEIVED => 'Đã nhận hàng trả về',
        self::STATUS_COMPLETED => 'Hoàn thành',
        self::STATUS_REJECTED => 'Từ chối',
        self::STATUS_CANCELED => 'Đã hủy',
    ];

    public const STATUS_VALUES = [
        self::STATUS_PENDING => self::PENDING_STATUSES,
        self::STATUS_APPROVED => [self::STATUS_APPROVED, 'Đã duyệt', 'Đã chấp thuận'],
        self::STATUS_RECEIVED => [self::STATUS_RECEIVED, 'Đã nhận hàng', 'Đã nhận hàng trả về'],
        self::STATUS_COMPLETED => [self::STATUS_COMPLETED, 'Hoàn thành', 'Đã hoàn thành'],
        self::STATUS_REJECTED => [self::STATUS_REJECTED, 'Đã từ chối', 'Từ chối'],
        self::STATUS_CANCELED => [self::STATUS_CANCELED, 'Đã hủy'],
    ];

    public static function canonicalStatus(string $status): string
    {
        foreach (self::STATUS_VALUES as $code => $values) {
            if (in_array($status, $values, true)) {
                return $code;
            }
        }

        return $status;
    }

    protected $table = 'yeucaudoitra';

    protected $primaryKey = 'YeuCauDoiTraID';

    protected $casts = ['DonHangID' => 'integer', 'SoTienHoan' => 'integer'];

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
        'NgayHoanTat',
        'DonHangID',
        'NguoiDungID',
        'NguoiXuLyID',
    ];

    // Một yêu cầu đổi trả có nhiều chi tiết đổi trả
    public function chiTiets()
    {
        return $this->hasMany(
            ChiTietYeuCauDoiTra::class,
            'YeuCauDoiTraID',
            'YeuCauDoiTraID'
        );
    }

    public function donThayThes()
    {
        return $this->hasMany(DonHang::class, 'YeuCauDoiTraID');
    }

    // Đơn thay thế chưa hủy, kể cả đơn đã giao xong, giữ liên kết để tránh tạo trùng.
    // Đơn đã hủy vẫn có trong lịch sử và được loại khỏi kiểm tra này khi tạo lại.
    public function donThayTheHieuLuc()
    {
        return $this->hasOne(DonHang::class, 'YeuCauDoiTraID')
            ->where('LoaiDonHang', DonHang::TYPE_EXCHANGE)
            ->whereNotIn('TrangThai', DonHang::CANCELLED_STATUSES);
    }
}
