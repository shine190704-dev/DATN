<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('danhgia', function (Blueprint $table) {
            $table->index('DonHangID', 'danhgia_donhangid_index');
        });

        Schema::table('danhgia', function (Blueprint $table) {
            $table->dropUnique('uq_danhgia');
            $table->unique(
                ['NguoiDungID', 'SanPhamID', 'DonHangID'],
                'uq_danhgia'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('danhgia', function (Blueprint $table) {
            $table->dropUnique('uq_danhgia');
            $table->unique(['DonHangID', 'SanPhamID'], 'uq_danhgia');
        });

        Schema::table('danhgia', function (Blueprint $table) {
            $table->dropIndex('danhgia_donhangid_index');
        });
    }
};
