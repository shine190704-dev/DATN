<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $subtotal = '(SELECT SUM(ct.SoLuong * ct.GiaTaiThoiDiemMua) FROM chitietdonhang ct WHERE ct.DonHangID = donhang.DonHangID)';
        $fee = "(TongTien + SoTienGiam - {$subtotal})";
        $anomalies = DB::table('donhang')->where('LoaiDonHang', 'MuaHang')
            ->whereRaw("({$fee} IS NULL OR {$fee} NOT IN (0, 35000) OR TongTien < 0 OR SoTienGiam < 0)")
            ->orderBy('DonHangID')->pluck('MaDonHang');

        if ($anomalies->isNotEmpty()) {
            throw new RuntimeException('Cần đối soát phí vận chuyển của các đơn: ' . $anomalies->implode(', '));
        }

        Schema::table('donhang', function (Blueprint $table): void {
            $table->decimal('PhiVanChuyen', 12, 0)->default(0);
        });

        // Giữ nguyên mốc cập nhật và tổng tiền của đơn hàng lịch sử.
        DB::table('donhang')->where('LoaiDonHang', 'MuaHang')->update([
            'PhiVanChuyen' => DB::raw($fee),
            'NgayCapNhat' => DB::raw('NgayCapNhat'),
        ]);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE donhang ADD CONSTRAINT donhang_doihang_khong_thu_tien_check CHECK (
                LoaiDonHang <> 'DoiHang' OR (
                    TongTien = 0 AND PhiVanChuyen = 0 AND SoTienGiam = 0
                    AND TrangThaiThanhToan = 'KhongPhatSinh' AND PhuongThucThanhToan = 'DoiHang'
                    AND MaThanhToan IS NULL AND MaGiaoDich IS NULL
                )
            )");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Giữ phí vận chuyển đã đối soát trên các đơn hàng.');
    }
};
