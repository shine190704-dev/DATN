<?php

namespace App\Services;

use App\Models\DonHang;
use App\Models\YeuCauDoiTra;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class NetSales
{
    public const COMPLETED_STATUSES = ['HoanThanh', 'Hoàn thành'];

    public static function byProduct(): Builder
    {
        return self::totals('SanPhamID', 'daBan');
    }

    public static function byVariant(): Builder
    {
        return self::totals('BienTheID', 'SoLuongDaBan');
    }

    /**
     * Số lượng và tiền bán ròng của từng sản phẩm trong [$from, $before).
     * Tiền tính theo giá bán trước mã giảm giá, chỉ gồm đơn đã thanh toán và trừ hàng trả hoàn tiền.
     */
    public static function byProductBetween(string $from, string $before): Builder
    {
        $completedAt = self::completionDateSql('dh');
        $paid = implode(', ', array_fill(0, count(DonHang::PAID_STATUSES), '?'));

        $delivered = self::delivered('SanPhamID')
            ->leftJoinSub(self::completionDates(), 'ht', 'ht.DonHangID', '=', 'dh.DonHangID')
            ->whereRaw("$completedAt >= ?", [$from])
            ->whereRaw("$completedAt < ?", [$before])
            ->selectRaw(
                "CASE WHEN dh.TrangThaiThanhToan IN ($paid) THEN ct.SoLuong * ct.GiaTaiThoiDiemMua ELSE 0 END AS TienRong",
                DonHang::PAID_STATUSES
            );

        $returned = self::returned('SanPhamID')
            ->where('yc.NgayHoanTat', '>=', $from)
            ->where('yc.NgayHoanTat', '<', $before)
            ->selectRaw("CASE WHEN yc.LoaiYeuCau = 'TraHang' THEN -(dt.SoLuongDaNhan * ct.GiaTaiThoiDiemMua) ELSE 0 END AS TienRong");

        return self::sum($delivered, $returned, 'SanPhamID', 'daBan')->selectRaw('SUM(TienRong) AS tienBan');
    }

    /** Ngày hoàn thành đầu tiên của từng đơn theo lịch sử đơn hàng. */
    public static function completionDates(): Builder
    {
        return DB::table('lichsudonhang')
            ->whereIn('TrangThaiMoi', self::COMPLETED_STATUSES)
            ->select('DonHangID')
            ->selectRaw('MIN(NgayCapNhat) AS NgayHoanThanh')
            ->groupBy('DonHangID');
    }

    /** Dùng cùng completionDates() với bí danh ht; đơn cũ thiếu lịch sử lấy ngày đặt. */
    public static function completionDateSql(string $orderTable): string
    {
        return "COALESCE(ht.NgayHoanThanh, $orderTable.NgayTao)";
    }

    private static function totals(string $key, string $column): Builder
    {
        return self::sum(self::delivered($key), self::returned($key), $key, $column);
    }

    private static function sum(Builder $delivered, Builder $returned, string $key, string $column): Builder
    {
        return DB::query()->fromSub($delivered->unionAll($returned), 'ban_rong')
            ->select($key)->selectRaw("SUM(SoLuongRong) AS $column")->groupBy($key);
    }

    private static function delivered(string $key): Builder
    {
        return DB::table('chitietdonhang as ct')
            ->join('donhang as dh', 'dh.DonHangID', '=', 'ct.DonHangID')
            ->whereIn('dh.TrangThai', self::COMPLETED_STATUSES)
            ->whereNotNull("ct.$key")
            ->select("ct.$key")
            ->selectRaw('CAST(ct.SoLuong AS SIGNED) AS SoLuongRong');
    }

    private static function returned(string $key): Builder
    {
        return DB::table('chitietyeucaudoitra as dt')
            ->join('yeucaudoitra as yc', 'yc.YeuCauDoiTraID', '=', 'dt.YeuCauDoiTraID')
            ->join('chitietdonhang as ct', 'ct.ChiTietDonHangID', '=', 'dt.ChiTietDonHangID')
            ->whereColumn('ct.DonHangID', 'yc.DonHangID')
            ->where('yc.TrangThai', YeuCauDoiTra::STATUS_COMPLETED)
            ->whereNotNull('yc.NgayHoanTat')
            ->whereNotNull("ct.$key")
            ->select("ct.$key")
            ->selectRaw('-CAST(dt.SoLuongDaNhan AS SIGNED) AS SoLuongRong');
    }
}
