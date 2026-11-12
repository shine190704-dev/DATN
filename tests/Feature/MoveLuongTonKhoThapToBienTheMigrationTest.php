<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MoveLuongTonKhoThapToBienTheMigrationTest extends TestCase
{
    public function test_it_moves_existing_product_thresholds_to_all_variants(): void
    {
        Schema::create('sanpham', function (Blueprint $table): void {
            $table->increments('SanPhamID');
            $table->unsignedInteger('LuongTonKhoThap')->default(5);
        });

        Schema::create('bienthe', function (Blueprint $table): void {
            $table->increments('BienTheID');
            $table->unsignedInteger('SanPhamID');
        });

        DB::table('sanpham')->insert([
            'SanPhamID' => 1,
            'LuongTonKhoThap' => 12,
        ]);
        DB::table('bienthe')->insert([
            ['BienTheID' => 1, 'SanPhamID' => 1],
            ['BienTheID' => 2, 'SanPhamID' => 1],
        ]);

        $migration = require database_path('migrations/2026_11_12_062946_move_luong_ton_kho_thap_to_bienthe.php');
        $migration->up();

        $this->assertFalse(Schema::hasColumn('sanpham', 'LuongTonKhoThap'));
        $this->assertTrue(Schema::hasColumn('bienthe', 'LuongTonKhoThap'));
        $this->assertSame(
            [12, 12],
            DB::table('bienthe')->orderBy('BienTheID')->pluck('LuongTonKhoThap')->all()
        );
    }

    public function test_it_does_not_duplicate_columns_when_schema_is_already_moved(): void
    {
        Schema::create('sanpham', function (Blueprint $table): void {
            $table->increments('SanPhamID');
        });

        Schema::create('bienthe', function (Blueprint $table): void {
            $table->increments('BienTheID');
            $table->unsignedInteger('LuongTonKhoThap')->default(5);
        });

        $migration = require database_path('migrations/2026_11_12_062946_move_luong_ton_kho_thap_to_bienthe.php');
        $migration->up();

        $this->assertFalse(Schema::hasColumn('sanpham', 'LuongTonKhoThap'));
        $this->assertTrue(Schema::hasColumn('bienthe', 'LuongTonKhoThap'));
    }
}
