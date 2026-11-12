<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AddBienTheIdToOrderDetailsMigrationTest extends TestCase
{
    public function test_it_adds_nullable_variant_reference_without_losing_existing_order_details(): void
    {
        Schema::create('bienthe', function (Blueprint $table): void {
            $table->increments('BienTheID');
        });

        Schema::create('chitietdonhang', function (Blueprint $table): void {
            $table->increments('ChiTietDonHangID');
            $table->unsignedInteger('DonHangID');
            $table->unsignedInteger('SanPhamID');
        });

        DB::table('chitietdonhang')->insert([
            'ChiTietDonHangID' => 1,
            'DonHangID' => 1,
            'SanPhamID' => 1,
        ]);

        $migration = require database_path('migrations/2026_11_12_064039_add_bienthe_id_to_chitietdonhang_table.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('chitietdonhang', 'BienTheID'));
        $this->assertNull(DB::table('chitietdonhang')->value('BienTheID'));
    }
}
