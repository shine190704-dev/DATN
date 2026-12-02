<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SessionCartTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('BienThe');
        Schema::dropIfExists('SanPham');

        Schema::create('SanPham', function (Blueprint $table) {
            $table->increments('SanPhamID');
            $table->string('TenSanPham');
            $table->string('TrangThai');
        });

        Schema::create('BienThe', function (Blueprint $table) {
            $table->increments('BienTheID');
            $table->unsignedInteger('SanPhamID');
            $table->string('MauSac')->nullable();
            $table->string('KichThuoc')->nullable();
            $table->decimal('GiaBienThe', 12, 2);
            $table->unsignedInteger('SoLuong');
            $table->unsignedInteger('SoLuongTamGiu')->default(0);
        });

        DB::table('SanPham')->insert([
            'TenSanPham' => 'Áo mẫu',
            'TrangThai' => 'HoatDong',
        ]);

        DB::table('BienThe')->insert([
            'SanPhamID' => 1,
            'MauSac' => 'Đen',
            'KichThuoc' => 'M',
            'GiaBienThe' => 100000,
            'SoLuong' => 5,
            'SoLuongTamGiu' => 0,
        ]);
    }

    public function test_guest_can_add_update_and_remove_items_in_session_cart(): void
    {
        $this->postJson(route('cart.add'), [
            'BienTheID' => 1,
            'SoLuong' => 2,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('cartCount', 2);

        $this->assertSame([1 => 2], session('shopping_cart'));

        $this->postJson(route('cart.add'), [
            'BienTheID' => 1,
            'SoLuong' => 4,
        ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame([1 => 2], session('shopping_cart'));

        $this->postJson(route('cart.update'), [
            'BienTheID' => 1,
            'SoLuong' => 3,
        ])
            ->assertOk()
            ->assertJsonPath('cartCount', 3);

        $this->postJson(route('cart.remove'), [
            'BienTheID' => 1,
        ])
            ->assertOk()
            ->assertJsonPath('cartCount', 0);

        $this->assertSame([], session('shopping_cart'));
    }

    public function test_checkout_requires_login_and_preserves_return_destination(): void
    {
        $this->get(route('checkout.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('url.intended', route('checkout.index'));
    }

    public function test_guest_cannot_add_variant_when_all_stock_is_reserved(): void
    {
        DB::table('BienThe')
            ->where('BienTheID', 1)
            ->update(['SoLuongTamGiu' => 5]);

        $this->postJson(route('cart.add'), [
            'BienTheID' => 1,
            'SoLuong' => 1,
        ])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Sản phẩm hiện đang hết hàng.');

        $this->assertSame([], session('shopping_cart', []));
    }
}
