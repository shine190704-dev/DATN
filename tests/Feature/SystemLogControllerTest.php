<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use App\Models\NhatKyHeThong;
use Tests\TestCase;

class SystemLogControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));

        Schema::dropIfExists('nhatkyhethong');
        Schema::dropIfExists('nguoidung');
        Schema::dropIfExists('donhang');

        Schema::create('donhang', function (Blueprint $table): void {
            $table->increments('DonHangID');
            $table->string('MaDonHang');
        });

        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('Ho');
            $table->string('Ten');
            $table->string('Email')->nullable();
            $table->string('VaiTro');
            $table->string('TrangThai');
        });

        Schema::create('nhatkyhethong', function (Blueprint $table): void {
            $table->increments('NhatKyHeThongID');
            $table->string('PhanHe');
            $table->string('HanhDong');
            $table->string('DoiTuong');
            $table->text('MoTa')->nullable();
            $table->dateTime('NgayTao');
            $table->unsignedInteger('NguoiThaoTacID');
        });

        DB::table('nguoidung')->insert([
            [
                'NguoiDungID' => 1,
                'Ho' => 'Admin',
                'Ten' => 'Test',
                'VaiTro' => 'Admin',
                'TrangThai' => 'HoatDong',
            ],
            [
                'NguoiDungID' => 2,
                'Ho' => 'Nhan',
                'Ten' => 'Vien',
                'VaiTro' => 'NhanVien',
                'TrangThai' => 'HoatDong',
            ],
            [
                'NguoiDungID' => 3,
                'Ho' => 'Khach',
                'Ten' => 'Hang',
                'VaiTro' => 'KhachHang',
                'TrangThai' => 'HoatDong',
            ],
        ]);

        DB::table('nhatkyhethong')->insert([
            [
                'PhanHe' => 'AdminModule',
                'HanhDong' => 'create',
                'DoiTuong' => 'Admin test',
                'MoTa' => 'admin-log-marker',
                'NgayTao' => now(),
                'NguoiThaoTacID' => 1,
            ],
            [
                'PhanHe' => 'StaffModule',
                'HanhDong' => 'update',
                'DoiTuong' => 'Staff test',
                'MoTa' => 'staff-log-marker',
                'NgayTao' => now(),
                'NguoiThaoTacID' => 2,
            ],
            [
                'PhanHe' => 'CustomerOnlyModule',
                'HanhDong' => 'customer-only-action',
                'DoiTuong' => 'Customer test',
                'MoTa' => 'customer-log-marker',
                'NgayTao' => now(),
                'NguoiThaoTacID' => 3,
            ],
        ]);
    }

    public function test_admin_changes_store_one_sanitized_log_per_mutation(): void
    {
        (require database_path('migrations/2026_12_16_110100_add_audit_details_to_nhatkyhethong_table.php'))->up();
        Schema::create('danhmuc', function (Blueprint $table): void {
            $table->increments('DanhMucID');
            $table->string('TenDanhMuc')->unique();
            $table->string('TrangThai');
            $table->dateTime('NgayTao');
            $table->dateTime('NgayCapNhat');
        });
        Schema::table('nguoidung', function (Blueprint $table): void {
            $table->string('MatKhau')->nullable();
            $table->string('MaDatLaiMatKhau')->nullable();
            $table->dateTime('ThoiGianHetHanMaDatLaiMatKhau')->nullable();
            $table->dateTime('NgayCapNhat')->nullable();
        });
        DB::table('nguoidung')->where('NguoiDungID', 1)->update([
            'MatKhau' => Hash::make('OldFixture!'), 'MaDatLaiMatKhau' => 'fixture-token',
        ]);

        $this->postJson(route('admin.category.store'), ['TenDanhMuc' => 'Chưa đăng nhập'])->assertForbidden();
        $this->assertDatabaseCount('danhmuc', 0);
        $this->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin']);
        $this->post(route('admin.category.store'), ['TenDanhMuc' => 'Lúc tạo'])->assertRedirect();
        $this->put(route('admin.category.update', 1), ['TenDanhMuc' => 'Sau cập nhật'])->assertRedirect();
        $this->put(route('admin.category.update', 1), ['TenDanhMuc' => 'Sau cập nhật'])->assertRedirect();
        $logs = NhatKyHeThong::where('PhanHe', 'DanhMuc')->orderBy('NhatKyHeThongID')->get();
        $this->assertSame(['Them', 'CapNhat'], $logs->pluck('HanhDong')->all());
        $this->assertSame(1, $logs[1]->DoiTuongID);
        $this->assertSame('Lúc tạo', $logs[1]->DuLieuCu['TenDanhMuc']);
        $this->assertSame('Sau cập nhật', $logs[1]->DuLieuMoi['TenDanhMuc']);

        $this->patch(route('admin.account.changePassword'), [
            'MatKhauHienTai' => 'OldFixture!', 'MatKhauMoi' => 'NewFixture!', 'MatKhauMoi_confirmation' => 'NewFixture!',
        ])->assertOk()->assertJsonPath('redirect', route('admin.login'));
        $passwordLog = NhatKyHeThong::where('HanhDong', 'DoiMatKhau')->sole();
        $this->assertTrue($passwordLog->DuLieuMoi['DaDoiMatKhau']);
        $this->assertArrayNotHasKey('MatKhau', $passwordLog->DuLieuCu);
        $this->assertArrayNotHasKey('MaDatLaiMatKhau', $passwordLog->DuLieuMoi);
        $this->assertStringNotContainsString('fixture-token', $passwordLog->toJson());
        $this->assertStringNotContainsString('NewFixture!', $passwordLog->toJson());
    }

    public function test_search_matches_displayed_order_labels_and_legacy_order_codes(): void
    {
        DB::table('donhang')->insert(['DonHangID' => 25, 'MaDonHang' => 'DH025']);
        DB::table('nhatkyhethong')->insert([
            'PhanHe' => 'DonHang',
            'HanhDong' => 'DaXacNhan',
            'DoiTuong' => 'DonHangID: 25',
            'MoTa' => 'Thay đổi trạng thái đơn hàng',
            'NgayTao' => now(),
            'NguoiThaoTacID' => 2,
        ]);

        $this->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin']);

        foreach (['DH025', 'don hang', 'Xác nhận', 'Nhân viên', 'Nhan Vien'] as $search) {
            $this->get(route('admin.system-log.index', ['search' => $search]))
                ->assertOk()
                ->assertSee('Xác nhận đơn hàng DH025.')
                ->assertDontSee('admin-log-marker');
        }
    }

    public function test_system_log_shows_only_admin_and_staff_activity(): void
    {
        $this->withSession([
            'AdminNguoiDungID' => 1,
            'AdminVaiTro' => 'Admin',
        ])
            ->get(route('admin.system-log.index'))
            ->assertOk()
            ->assertSee('admin-log-marker')
            ->assertSee('staff-log-marker')
            ->assertSee('AdminModule')
            ->assertSee('StaffModule')
            ->assertDontSee('customer-log-marker')
            ->assertDontSee('CustomerOnlyModule')
            ->assertDontSee('customer-only-action');
    }

    public function test_system_log_rejects_stale_admin_session_with_reauthentication_message(): void
    {
        $this->withSession([
            'AdminNguoiDungID' => 999,
            'AdminVaiTro' => 'Admin',
        ])
            ->get(route('admin.system-log.index'))
            ->assertForbidden()
            ->assertSeeText(
                'Phiên đăng nhập không còn khớp với tài khoản Admin đang hoạt động. Vui lòng đăng xuất rồi đăng nhập lại.'
            );
    }
}
