<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nhatkyhethong', function (Blueprint $table): void {
            $table->unsignedInteger('DoiTuongID')->nullable();
            $table->json('DuLieuCu')->nullable();
            $table->json('DuLieuMoi')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Giữ dữ liệu đối soát trong nhật ký hệ thống.');
    }
};
