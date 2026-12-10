<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $convertedAt = now();
        $lastExistingId = DB::table('nguoidung')->max('NguoiDungID');

        if (!Schema::hasColumn('nguoidung', 'NgayXacThucEmail')) {
            Schema::table('nguoidung', function (Blueprint $table): void {
                $table->dateTime('NgayXacThucEmail')->nullable()->default(null)->after('TrangThai');
            });
        }

        if ($lastExistingId !== null) {
            DB::table('nguoidung')
                ->where('NguoiDungID', '<=', $lastExistingId)
                ->where('VaiTro', 'KhachHang')
                ->whereNull('NgayXacThucEmail')
                ->update([
                    'NgayXacThucEmail' => $convertedAt,
                    'NgayCapNhat' => DB::raw('NgayCapNhat'),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('nguoidung', function (Blueprint $table): void {
            $table->dropColumn('NgayXacThucEmail');
        });
    }
};
