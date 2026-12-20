<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sanpham', function (Blueprint $table): void {
            $table->dropColumn('BoLoc');
        });
    }

    public function down(): void
    {
        Schema::table('sanpham', function (Blueprint $table): void {
            $table->string('BoLoc', 100)->nullable()->after('ChatLieu');
        });
    }
};
