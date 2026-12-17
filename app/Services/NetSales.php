<?php

namespace App\Services;

use App\Models\YeuCauDoiTra;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class NetSales
{
    public static function byProduct(): Builder
    {
        return self::totals('SanPhamID', 'daBan');
    }

    public static function byVariant(): Builder
    {
        return self::totals('BienTheID', 'SoLuongDaBan');
    }

    private static function totals(string $key, string $column): Builder
    {
        $delivered = DB::table('chitietdonhang as ct')
            ->join('donhang as dh', 'dh.DonHangID', '=', 'ct.DonHangID')
            ->whereIn('dh.TrangThai', ['HoanThanh', 'Hoàn thành'])
            ->whereNotNull("ct.$key")
            ->select("ct.$key")
            ->selectRaw('CAST(ct.SoLuong AS SIGNED) AS SoLuongRong');

        $returned = DB::table('chitietyeucaudoitra as dt')
            ->join('yeucaudoitra as yc', 'yc.YeuCauDoiTraID', '=', 'dt.YeuCauDoiTraID')
            ->join('chitietdonhang as ct', 'ct.ChiTietDonHangID', '=', 'dt.ChiTietDonHangID')
            ->whereColumn('ct.DonHangID', 'yc.DonHangID')
            ->where('yc.TrangThai', YeuCauDoiTra::STATUS_COMPLETED)
            ->whereNotNull('yc.NgayHoanTat')
            ->whereNotNull("ct.$key")
            ->select("ct.$key")
            ->selectRaw('-CAST(dt.SoLuongDaNhan AS SIGNED) AS SoLuongRong');

        return DB::query()->fromSub($delivered->unionAll($returned), 'ban_rong')
            ->select($key)->selectRaw("SUM(SoLuongRong) AS $column")->groupBy($key);
    }
}
