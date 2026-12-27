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

    public function test_quantity_can_be_lowered_step_by_step_after_stock_drops(): void
    {
        DB::table('BienThe')->where('BienTheID', 1)->update(['SoLuong' => 3]);
        $this->withSession(['shopping_cart' => [1 => 5]]);
        $update = fn (int $quantity) => $this->postJson(route('cart.update'), ['BienTheID' => 1, 'SoLuong' => $quantity]);

        $update(6)->assertStatus(422)->assertJsonPath('conLai', 3);
        $update(5)->assertStatus(422);
        $update(4)->assertOk()->assertJsonPath('conLai', 3);
        $update(3)->assertOk()->assertJsonPath('cartCount', 3);
        $update(4)->assertStatus(422);
        $this->assertSame([1 => 3], session('shopping_cart'));

        DB::table('BienThe')->where('BienTheID', 1)->update(['SoLuong' => 0]);
        $update(2)->assertStatus(422)->assertJsonPath('conLai', 0);
    }

    public function test_opening_the_cart_removes_discontinued_products(): void
    {
        Schema::create('danhmuc', function (Blueprint $table) {
            $table->increments('DanhMucID');
            $table->string('TenDanhMuc');
            $table->string('TrangThai');
        });
        Schema::create('HinhAnhSanPham', function (Blueprint $table) {
            $table->increments('HinhAnhSanPhamID');
            $table->unsignedInteger('SanPhamID');
            $table->string('DuongDanAnh');
            $table->boolean('AnhDaiDien');
        });
        DB::table('SanPham')->insert(['TenSanPham' => 'Gấu ngừng bán', 'TrangThai' => 'NgungHoatDong']);
        DB::table('BienThe')->insert(['SanPhamID' => 2, 'GiaBienThe' => 50000, 'SoLuong' => 5]);

        $this->withoutVite()->withSession(['shopping_cart' => [1 => 2, 2 => 1]])
            ->get(route('cart.index'))->assertOk()
            ->assertSee('Áo mẫu')->assertDontSee('Gấu ngừng bán')
            ->assertSee('Đã bỏ 1 sản phẩm ngừng bán khỏi giỏ hàng.')
            ->assertSee('<span class="cart-count-badge">2</span>', false)
            ->assertSessionHas('shopping_cart', [1 => 2]);

        $this->get(route('cart.index'))->assertOk()->assertDontSee('ngừng bán khỏi giỏ hàng');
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
