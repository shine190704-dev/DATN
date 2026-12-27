<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminRoleAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));

        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('VaiTro');
            $table->string('TrangThai');
        });

        DB::table('nguoidung')->insert([
            ['NguoiDungID' => 1, 'VaiTro' => 'NhanVien', 'TrangThai' => 'HoatDong'],
            ['NguoiDungID' => 2, 'VaiTro' => 'Admin', 'TrangThai' => 'DaKhoa'],
        ]);
    }

    public function test_employee_cannot_view_statistics(): void
    {
        $this->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'NhanVien'])
            ->get(route('admin.overview'))
            ->assertForbidden();
    }

    public function test_employee_cannot_send_requests_to_admin_only_actions(): void
    {
        $this->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'NhanVien']);

        foreach (['product', 'brand', 'category', 'supplier'] as $section) {
            $this->deleteJson(route("admin.$section.destroy", 1))->assertForbidden();
        }
        $this->post(route('admin.category.destroy', 1), ['_method' => 'DELETE'])->assertForbidden();

        foreach (['DaKhoa', 'HoatDong'] as $status) {
            $this->patchJson(route('admin.customer.updateStatus', 1), ['TrangThai' => $status])->assertForbidden();
        }
        $this->get(route('admin.review.index'))->assertForbidden();
        $this->getJson(route('admin.review.show', 1))->assertForbidden();
        $this->patchJson(route('admin.review.updateStatus', 1), ['TrangThai' => 'DaAn'])->assertForbidden();
    }

    public function test_admin_session_role_must_match_an_active_admin_account(): void
    {
        $this->get(route('admin.review.index'))->assertForbidden();

        foreach ([1, 2] as $id) {
            $this->withSession(['AdminNguoiDungID' => $id, 'AdminVaiTro' => 'Admin']);
            $this->get(route('admin.review.index'))->assertForbidden();
            $this->deleteJson(route('admin.product.destroy', 1))->assertForbidden();
        }
    }

    public function test_promotion_management_is_admin_only(): void
    {
        $sessions = [[], ['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'NhanVien'], ['AdminNguoiDungID' => 2, 'AdminVaiTro' => 'Admin']];

        foreach ($sessions as $session) {
            $this->flushSession();
            $this->withSession($session);
            $this->get(route('admin.promotion.index'))->assertForbidden();
            $this->post(route('admin.promotion.store'))->assertForbidden();
            $this->put(route('admin.promotion.update', 1))->assertForbidden();
            $this->delete(route('admin.promotion.destroy', 1))->assertForbidden();
        }
    }

    public function test_active_admin_can_open_promotion_management(): void
    {
        DB::table('nguoidung')->insert(['NguoiDungID' => 3, 'VaiTro' => 'Admin', 'TrangThai' => 'HoatDong']);
        Schema::create('magiamgia', fn (Blueprint $table) => $table->increments('MaGiamGiaID'));
        Schema::create('capmagiamgia', function (Blueprint $table): void {
            $table->increments('CapMaGiamGiaID');
            $table->unsignedInteger('MaGiamGiaID');
            $table->boolean('DaSuDung');
        });

        $this->withoutVite()
            ->withSession(['AdminNguoiDungID' => 3, 'AdminVaiTro' => 'Admin'])
            ->get(route('admin.promotion.index'))
            ->assertOk();
    }

    public function test_category_and_brand_pages_require_an_active_admin_login(): void
    {
        foreach (['admin.category.index', 'admin.brand.index'] as $page) {
            $this->flushSession();
            $this->get(route($page))->assertRedirect(route('admin.login'));
            $this->withSession(['AdminNguoiDungID' => 2, 'AdminVaiTro' => 'Admin'])
                ->get(route($page))->assertForbidden();
        }
    }

    public function test_my_promotions_page_sends_guests_to_login(): void
    {
        $this->get(route('user.account.promotions'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
    }

    public function test_employee_dashboard_redirects_to_orders(): void
    {
        $this->withSession([
            'AdminNguoiDungID' => 1,
            'AdminVaiTro' => 'NhanVien',
        ])
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.order.index'));
    }

    public function test_employee_sidebar_shows_admin_only_system_items_as_disabled(): void
    {
        $this->withSession([
            'AdminNguoiDungID' => 1,
            'AdminVaiTro' => 'NhanVien',
        ]);

        $html = view('admin.partials.sidebar')->render();

        $this->assertStringContainsString(
            'title="Chỉ Admin được quản lý tài khoản nhân viên"',
            $html
        );
        $this->assertStringContainsString(
            'title="Chỉ Admin được xem lịch sử hệ thống"',
            $html
        );
        $this->assertStringContainsString('href="' . route('admin.refund.index') . '"', $html);
        $this->assertStringContainsString('title="Chỉ Admin được quản lý đánh giá"', $html);
        $this->assertStringNotContainsString('href="' . route('admin.review.index') . '"', $html);
    }
}
