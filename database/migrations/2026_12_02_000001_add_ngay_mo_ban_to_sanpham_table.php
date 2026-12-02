<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sanpham', function (Blueprint $table): void {
            $table->dateTime('NgayMoBan')->nullable()->after('NgayTao');
        });

        DB::table('sanpham')
            ->where('TrangThai', 'HoatDong')
            ->update([
                'NgayMoBan' => DB::raw('NgayTao'),
            ]);
    }

    public function down(): void
    {
        Schema::table('sanpham', function (Blueprint $table): void {
            $table->dropColumn('NgayMoBan');
        });
    }
};
