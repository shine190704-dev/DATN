<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InventoryControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));

        foreach ([
            'chitietdonhang',
            'donhang',
            'bienthe',
            'sanpham',
            'danhmuc',
            'nguoidung',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('TrangThai');
            $table->string('VaiTro');
        });

        Schema::create('danhmuc', function (Blueprint $table): void {
            $table->increments('DanhMucID');
            $table->string('TenDanhMuc');
        });

        Schema::create('sanpham', function (Blueprint $table): void {
            $table->increments('SanPhamID');
            $table->unsignedInteger('DanhMucID');
            $table->string('TenSanPham');
        });

        Schema::create('bienthe', function (Blueprint $table): void {
            $table->increments('BienTheID');
            $table->unsignedInteger('SanPhamID');
            $table->string('MaSKU')->nullable();
            $table->string('MauSac')->nullable();
            $table->string('KichThuoc')->nullable();
            $table->integer('GiaBienThe');
            $table->decimal('GiaVon', 12, 0);
            $table->integer('SoLuong');
            $table->integer('SoLuongTamGiu')->nullable();
            $table->integer('LuongTonKhoThap')->nullable();
        });

        Schema::create('donhang', function (Blueprint $table): void {
            $table->increments('DonHangID');
            $table->string('TrangThai');
        });

        Schema::create('chitietdonhang', function (Blueprint $table): void {
            $table->increments('ChiTietDonHangID');
            $table->unsignedInteger('DonHangID');
            $table->unsignedInteger('BienTheID')->nullable();
            $table->integer('SoLuong');
        });
        Schema::create('yeucaudoitra', function (Blueprint $table): void {
            $table->increments('YeuCauDoiTraID');
            $table->unsignedInteger('DonHangID');
            $table->string('TrangThai');
            $table->dateTime('NgayHoanTat')->nullable();
        });
        Schema::create('chitietyeucaudoitra', function (Blueprint $table): void {
            $table->unsignedInteger('YeuCauDoiTraID');
            $table->unsignedInteger('ChiTietDonHangID');
            $table->integer('SoLuongDaNhan');
        });

        DB::table('nguoidung')->insert([
            'NguoiDungID' => 99,
            'TrangThai' => 'HoatDong',
            'VaiTro' => 'Admin',
        ]);

        DB::table('danhmuc')->insert([
            'DanhMucID' => 1,
            'TenDanhMuc' => 'Thú bông',
        ]);

        DB::table('sanpham')->insert([
            'SanPhamID' => 1,
            'DanhMucID' => 1,
            'TenSanPham' => 'Hươu bông',
        ]);

        DB::table('bienthe')->insert([
            [
                'BienTheID' => 1,
                'SanPhamID' => 1,
                'MaSKU' => 'SKU-1',
                'MauSac' => 'Nâu',
                'KichThuoc' => '30cm',
                'GiaBienThe' => 300000,
                'GiaVon' => 210000,
                'SoLuong' => 20,
                'SoLuongTamGiu' => 0,
                'LuongTonKhoThap' => 5,
            ],
            [
                'BienTheID' => 2,
                'SanPhamID' => 1,
                'MaSKU' => 'SKU-2',
                'MauSac' => 'Nâu',
                'KichThuoc' => '50cm',
                'GiaBienThe' => 150000,
                'GiaVon' => 0,
                'SoLuong' => 10,
                'SoLuongTamGiu' => 0,
                'LuongTonKhoThap' => 5,
            ],
        ]);

        $orders = [
            1 => ['DaXacNhan', 2],
            2 => ['Đang giao hàng', 3],
            3 => ['DaGiao', 4],
            4 => ['HoanThanh', 5],
            5 => ['MoiTao', 50],
            6 => ['DaHuy', 100],
        ];

        foreach ($orders as $orderId => [$status, $quantity]) {
            DB::table('donhang')->insert([
                'DonHangID' => $orderId,
                'TrangThai' => $status,
            ]);

            DB::table('chitietdonhang')->insert([
                'DonHangID' => $orderId,
                'BienTheID' => 1,
                'SoLuong' => $quantity,
            ]);
        }
    }

    public function test_inventory_sums_only_sold_quantities_for_eligible_orders_by_variant(): void
    {
        DB::table('yeucaudoitra')->insert(['YeuCauDoiTraID' => 1, 'DonHangID' => 4, 'TrangThai' => 'HoanThanh', 'NgayHoanTat' => now()]);
        DB::table('chitietyeucaudoitra')->insert(['YeuCauDoiTraID' => 1, 'ChiTietDonHangID' => 4, 'SoLuongDaNhan' => 2]);
        $this->withSession(['AdminNguoiDungID' => 99])
            ->get(route('admin.inventory.index'))
            ->assertOk()
            ->assertViewHas('khoHang', function ($khoHang): bool {
                $variants = $khoHang->getCollection()->keyBy('BienTheID');

                return (int) $variants->get(1)->SoLuongDaBan === 3
                    && (int) $variants->get(2)->SoLuongDaBan === 0;
            });
    }

    public function test_inventory_displays_actual_costs_including_zero(): void
    {
        $response = $this->withSession(['AdminNguoiDungID' => 99])
            ->get(route('admin.inventory.index'))
            ->assertOk()
            ->assertSeeInOrder(['SKU-1', '210.000đ', 'SKU-2']);

        $this->assertMatchesRegularExpression(
            '/<td class="inventory-price">\s*0đ\s*<\/td>/u',
            $response->getContent()
        );
    }
}
