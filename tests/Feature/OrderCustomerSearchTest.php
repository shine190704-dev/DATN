<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderCustomerSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('nguoidung');
        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('Ho');
            $table->string('Ten');
            $table->string('Email');
            $table->string('SoDienThoai');
            $table->string('VaiTro');
            $table->string('TrangThai');
        });

        DB::table('nguoidung')->insert([
            [
                'NguoiDungID' => 1,
                'Ho' => 'Admin',
                'Ten' => 'Test',
                'Email' => 'admin@example.test',
                'SoDienThoai' => '0900000000',
                'VaiTro' => 'Admin',
                'TrangThai' => 'HoatDong',
            ],
            [
                'NguoiDungID' => 2,
                'Ho' => 'Nguyen Van',
                'Ten' => 'An',
                'Email' => 'an@example.test',
                'SoDienThoai' => '0911111111',
                'VaiTro' => 'KhachHang',
                'TrangThai' => 'HoatDong',
            ],
            [
                'NguoiDungID' => 3,
                'Ho' => 'Tran',
                'Ten' => 'Binh',
                'Email' => 'binh@example.test',
                'SoDienThoai' => '0922222222',
                'VaiTro' => 'KhachHang',
                'TrangThai' => 'DaKhoa',
            ],
        ]);
    }

    public function test_order_customer_search_finds_active_customers_by_name(): void
    {
        $this->withSession([
            'AdminNguoiDungID' => 1,
            'AdminVaiTro' => 'Admin',
        ]);

        $this->getJson(route('admin.order.searchCustomers', [
            'search' => 'Van An',
        ]))
            ->assertOk()
            ->assertJsonPath('data.0.NguoiDungID', 2)
            ->assertJsonPath('data.0.Ho', 'Nguyen Van')
            ->assertJsonCount(1, 'data');
    }
}
