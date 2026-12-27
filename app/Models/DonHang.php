<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class DonHang extends LegacyModel
{
    public const TYPE_PURCHASE = 'MuaHang';
    public const TYPE_EXCHANGE = 'DoiHang';
    public const NO_PAYMENT_REQUIRED = 'KhongPhatSinh';
    public const CANCELLED_STATUSES = ['DaHuy', 'Đã hủy'];
    public const PAYOS_LABEL = 'Thanh toán online qua VietQR';
    public const PARTIALLY_PAID = 'ThanhToanMotPhan';
    public const EXPIRED_PAYMENT = 'HetHanThanhToan';
    public const CANCELLED_PAYMENT = 'HuyThanhToan';
    public const UNPAID_STATUSES = ['ChuaThanhToan', 'Chưa thanh toán', 'unpaid'];
    public const PAID_STATUSES = ['DaThanhToan', 'Đã thanh toán', 'paid'];

    protected $table = 'donhang';

    protected $primaryKey = 'DonHangID';

    protected $hidden = ['YeuCauDoiTraDangHieuLucID'];

    protected $fillable = [
        'MaDonHang',
        'TongTien',
        'PhiVanChuyen',
        'SoTienGiam',
        'TenNguoiNhan',
        'SoDienThoaiNguoiNhan',
        'DiaChiNhanHang',
        'TrangThai',
        'PhuongThucThanhToan',
        'TrangThaiThanhToan',
        'MaThanhToan',
        'MaGiaoDich',
        'ThoiGianThanhToan',
        'ThoiHanThanhToan',
        'MaVanDon',
        'NgayTao',
        'NgayCapNhat',
        'NguoiDungID',
        'NguoiTaoDonID',
        'MaGiamGiaID',
        'LoaiDonHang',
        'YeuCauDoiTraID',
    ];

    protected $casts = ['PhiVanChuyen' => 'integer'];

    public function isExchange(): bool
    {
        return $this->LoaiDonHang === self::TYPE_EXCHANGE;
    }

    public static function shippingAttributes(int $fee): array
    {
        return Schema::hasColumn('donhang', 'PhiVanChuyen') ? ['PhiVanChuyen' => $fee] : [];
    }

    public function shippingFee(int $subtotal): int
    {
        return $this->PhiVanChuyen ?? ($this->isExchange()
            ? 0 : max(0, (int) $this->TongTien + (int) $this->SoTienGiam - $subtotal));
    }

    public static function supportsReplacement(): bool
    {
        return Schema::hasColumns('donhang', ['LoaiDonHang', 'YeuCauDoiTraID', 'YeuCauDoiTraDangHieuLucID']);
    }

    public static function hasReplacementLink(): bool
    {
        return Schema::hasColumns('donhang', ['LoaiDonHang', 'YeuCauDoiTraID']);
    }

    // Các sản phẩm trong đơn
    public function chiTiets()
    {
        return $this->hasMany(ChiTietDonHang::class, 'DonHangID', 'DonHangID')
            ->orderBy('ChiTietDonHangID');
    }

    public function yeuCauDoiTra()
    {
        return $this->belongsTo(YeuCauDoiTra::class, 'YeuCauDoiTraID');
    }

    public function scopeVisibleToAdmin(Builder $query, string $table = 'donhang', bool $includePartial = true): void
    {
        $paidStatuses = $includePartial ? [...self::PAID_STATUSES, self::PARTIALLY_PAID] : self::PAID_STATUSES;

        $query->where(function (Builder $payment) use ($table, $paidStatuses) {
            $payment->whereRaw("LOWER(TRIM(COALESCE({$table}.PhuongThucThanhToan, ''))) <> ?", ['payos'])
                ->orWhereIn($table . '.TrangThaiThanhToan', $paidStatuses);
        });
    }

    public static function payOSPaymentLabel(?string $status): string
    {
        return match (true) {
            $status === self::PARTIALLY_PAID => 'Đã thanh toán một phần',
            $status === self::EXPIRED_PAYMENT => 'Hết hạn thanh toán',
            $status === self::CANCELLED_PAYMENT => 'Đã hủy thanh toán',
            in_array($status, self::PAID_STATUSES, true) => 'Đã thanh toán',
            in_array($status, self::UNPAID_STATUSES, true) => 'Chưa thanh toán',
            default => $status ?: '—',
        };
    }

    public function payOSPaymentDeadline(): ?Carbon
    {
        if ($this->ThoiHanThanhToan) {
            return Carbon::parse($this->ThoiHanThanhToan);
        }

        return $this->NgayTao
            ? Carbon::parse($this->NgayTao)->addMinutes(15)
            : null;
    }

    public static function formatPaymentDeadline(?string $deadline): ?string
    {
        return $deadline ? Carbon::parse($deadline)->tz('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') : null;
    }

    public function nguoiDung()
    {
        return $this->belongsTo(
            NguoiDung::class,
            'NguoiDungID',
            'NguoiDungID'
        );
    }

    public function nguoiTaoDon()
    {
        return $this->belongsTo(
            NguoiDung::class,
            'NguoiTaoDonID',
            'NguoiDungID'
        );
    }
}
