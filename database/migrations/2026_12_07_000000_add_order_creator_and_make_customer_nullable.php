<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $invalidOrderIds = DB::table('donhang as dh')
            ->where(function ($query): void {
                $query->whereNull('dh.NguoiDungID')
                    ->orWhereNotExists(function ($subquery): void {
                        $subquery->selectRaw('1')
                            ->from('nguoidung as nd')
                            ->whereColumn('nd.NguoiDungID', 'dh.NguoiDungID');
                    });
            })
            ->limit(10)
            ->pluck('dh.DonHangID');

        if ($invalidOrderIds->isNotEmpty()) {
            throw new RuntimeException(
                'Cannot infer the creator for existing orders. '
                .'Resolve invalid or unidentified customer references before retrying. '
                .'Affected DonHangID values: '.$invalidOrderIds->implode(', ')
            );
        }

        Schema::table('donhang', function (Blueprint $table): void {
            $table->unsignedInteger('NguoiTaoDonID')
                ->nullable()
                ->after('NguoiDungID');
        });

        DB::table('donhang')
            ->whereNull('NguoiTaoDonID')
            ->update([
                'NguoiTaoDonID' => DB::raw('NguoiDungID'),
                'NgayCapNhat' => DB::raw('NgayCapNhat'),
            ]);

        if (DB::table('donhang')->whereNull('NguoiTaoDonID')->exists()) {
            throw new RuntimeException(
                'Cannot make NguoiTaoDonID required while existing orders have no identified creator.'
            );
        }

        Schema::table('donhang', function (Blueprint $table): void {
            $table->unsignedInteger('NguoiTaoDonID')->nullable(false)->change();
            $table->index('NguoiTaoDonID', 'donhang_nguoitaodonid_index');
            $table->dropForeign('donhang_ibfk_1');
            $table->unsignedInteger('NguoiDungID')->nullable()->change();
            $table->foreign('NguoiDungID', 'donhang_ibfk_1')
                ->references('NguoiDungID')
                ->on('nguoidung')
                ->onUpdate('no action')
                ->onDelete('no action');
            $table->foreign('NguoiTaoDonID', 'donhang_nguoitaodonid_foreign')
                ->references('NguoiDungID')
                ->on('nguoidung')
                ->onUpdate('no action')
                ->onDelete('no action');
        });
    }

    public function down(): void
    {
        if (DB::table('donhang')->whereNull('NguoiDungID')->exists()) {
            throw new RuntimeException(
                'Cannot roll back while orders have no customer. '
                .'No orders were deleted; assign customers or retain this migration.'
            );
        }

        Schema::table('donhang', function (Blueprint $table): void {
            $table->dropForeign('donhang_nguoitaodonid_foreign');
            $table->dropIndex('donhang_nguoitaodonid_index');
            $table->dropForeign('donhang_ibfk_1');
            $table->unsignedInteger('NguoiDungID')->nullable(false)->change();
            $table->foreign('NguoiDungID', 'donhang_ibfk_1')
                ->references('NguoiDungID')
                ->on('nguoidung')
                ->onUpdate('no action')
                ->onDelete('no action');
            $table->dropColumn('NguoiTaoDonID');
        });
    }
};
