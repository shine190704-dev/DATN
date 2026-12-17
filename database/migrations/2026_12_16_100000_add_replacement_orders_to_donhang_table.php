<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donhang', function (Blueprint $table) {
            $table->string('LoaiDonHang', 30)->default('MuaHang');
            $table->unsignedInteger('YeuCauDoiTraID')->nullable();
            $table->unsignedInteger('YeuCauDoiTraDangHieuLucID')->virtualAs(
                "CASE WHEN LoaiDonHang = 'DoiHang' AND TrangThai NOT IN ('DaHuy', 'Đã hủy') THEN YeuCauDoiTraID END"
            );
            $table->index('YeuCauDoiTraID', 'donhang_yeucaudoitra_idx');
            $table->unique('YeuCauDoiTraDangHieuLucID', 'donhang_doihang_hieuluc_unique');
            $table->foreign('YeuCauDoiTraID', 'donhang_yeucaudoitra_fk')
                ->references('YeuCauDoiTraID')->on('yeucaudoitra')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE donhang ADD CONSTRAINT donhang_loai_yeucau_check CHECK (
                (LoaiDonHang = 'MuaHang' AND YeuCauDoiTraID IS NULL)
                OR (LoaiDonHang = 'DoiHang' AND YeuCauDoiTraID IS NOT NULL)
            )");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE donhang DROP CHECK donhang_loai_yeucau_check');
        }

        Schema::table('donhang', function (Blueprint $table) {
            $table->dropForeign('donhang_yeucaudoitra_fk');
            $table->dropUnique('donhang_doihang_hieuluc_unique');
            $table->dropIndex('donhang_yeucaudoitra_idx');
        });

        Schema::table('donhang', function (Blueprint $table) {
            $table->dropColumn('YeuCauDoiTraDangHieuLucID');
        });
        Schema::table('donhang', function (Blueprint $table) {
            $table->dropColumn(['LoaiDonHang', 'YeuCauDoiTraID']);
        });
    }
};
