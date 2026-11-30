<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('chitietgiohang');
        Schema::dropIfExists('giohang');
    }

    public function down(): void
    {
        // The rollback restores the schema only; dropped cart rows cannot be recovered.
        Schema::create('giohang', function (Blueprint $table) {
            $table->increments('GioHangID');
            $table->dateTime('NgayTao')->useCurrent();
            $table->dateTime('NgayCapNhat')->useCurrentOnUpdate()->nullable()->useCurrent();
            $table->unsignedInteger('NguoiDungID')->unique('giohang_nguoidungid_unique');
        });

        Schema::create('chitietgiohang', function (Blueprint $table) {
            $table->increments('ChiTietGioHangID');
            $table->unsignedInteger('SoLuong')->default(1);
            $table->unsignedInteger('GioHangID');
            $table->unsignedInteger('BienTheID')->index('bientheid');
            $table->unique(['GioHangID', 'BienTheID'], 'uq_gio_bienthe');
        });

        Schema::table('giohang', function (Blueprint $table) {
            $table->foreign('NguoiDungID', 'giohang_ibfk_1')
                ->references('NguoiDungID')
                ->on('nguoidung')
                ->onUpdate('no action')
                ->onDelete('cascade');
        });

        Schema::table('chitietgiohang', function (Blueprint $table) {
            $table->foreign('GioHangID', 'chitietgiohang_ibfk_1')
                ->references('GioHangID')
                ->on('giohang')
                ->onUpdate('no action')
                ->onDelete('cascade');
            $table->foreign('BienTheID', 'chitietgiohang_ibfk_2')
                ->references('BienTheID')
                ->on('bienthe')
                ->onUpdate('no action')
                ->onDelete('no action');
        });
    }
};
