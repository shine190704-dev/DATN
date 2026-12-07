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

        Schema::dropIfExists('nguoidung');
        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('VaiTro');
            $table->string('TrangThai');
        });

        DB::table('nguoidung')->insert([
            'NguoiDungID' => 1,
            'VaiTro' => 'NhanVien',
            'TrangThai' => 'HoatDong',
        ]);
    }

    public function test_employee_cannot_view_statistics_or_refund_requests(): void
    {
        $session = [
            'AdminNguoiDungID' => 1,
            'AdminVaiTro' => 'NhanVien',
        ];

        $this->withSession($session)
            ->get(route('admin.overview'))
            ->assertForbidden();

        $this->withSession($session)
            ->get(route('admin.refund.index'))
            ->assertForbidden();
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
    }
}
