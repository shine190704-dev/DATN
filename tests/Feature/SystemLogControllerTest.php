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

    public function test_supplier_contact_change_is_logged_once_without_its_content(): void
    {
        (require database_path('migrations/2026_12_16_110100_add_audit_details_to_nhatkyhethong_table.php'))->up();
        Schema::create('nhacungcap', function (Blueprint $table): void {
            $table->increments('NhaCungCapID');
            foreach (['TenNhaCungCap', 'SoDienThoai', 'Email', 'DiaChi', 'TrangThai'] as $column) {
                $table->string($column);
            }
            $table->dateTime('NgayCapNhat')->nullable();
        });
        $supplier = ['TenNhaCungCap' => 'Cơ sở A', 'SoDienThoai' => '0900000001', 'Email' => 'supplier@gmail.com', 'DiaChi' => 'Đường A'];
        DB::table('nhacungcap')->insert($supplier + ['TrangThai' => 'HoatDong']);

        $this->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin'])
            ->putJson(route('admin.supplier.update', 1), array_replace($supplier, ['SoDienThoai' => '0900000002']))->assertOk();

        $log = NhatKyHeThong::where('PhanHe', 'NhaCungCap')->sole();
        $this->assertTrue($log->DuLieuMoi['ThongTinRiengDaDoi']);
        $this->assertStringNotContainsString('0900000002', $log->toJson());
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
            ->assertSeeText('Nhật ký này không có dữ liệu để so sánh.')
            ->assertSee('admin-log-marker')
            ->assertSee('staff-log-marker')
            ->assertSee('AdminModule')
            ->assertSee('StaffModule')
            ->assertDontSee('customer-log-marker')
            ->assertDontSee('CustomerOnlyModule')
            ->assertDontSee('customer-only-action');
    }

    public function test_admin_can_search_translated_labels_and_view_only_changed_fields(): void
    {
        (require database_path('migrations/2026_12_16_110100_add_audit_details_to_nhatkyhethong_table.php'))->up();
        $log = NhatKyHeThong::create([
            'PhanHe' => 'NhapHang',
            'HanhDong' => 'CapNhat',
            'DoiTuong' => 'BienThe #70',
            'MoTa' => 'Cập nhật BienThe #70.',
            'NgayTao' => now(),
            'NguoiThaoTacID' => 2,
            'DuLieuCu' => ['SoLuong' => 0, 'GiaVon' => 120000, 'MaSKU' => 'unchanged-sku'],
            'DuLieuMoi' => ['SoLuong' => 2, 'GiaVon' => 150000, 'MaSKU' => 'unchanged-sku',
                'MatKhau' => 'hidden-password', 'Email' => 'hidden-email'],
        ]);

        $this->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin']);
        foreach (['Nhập hàng', 'nhap hang', 'cap nhat'] as $search) {
            $this->get(route('admin.system-log.index', ['search' => $search]))
                ->assertOk()
                ->assertSeeText('Nhập hàng')
                ->assertSeeText('Cập nhật')
                ->assertSeeText('Nhan Vien')
                ->assertSeeText('Nhân viên')
                ->assertSeeText('Cập nhật biến thể #70.')
                ->assertSee('aria-controls="log-'.$log->getKey().'"', false)
                ->assertSee('id="log-'.$log->getKey().'"', false)
                ->assertSeeTextInOrder(['Giá vốn', '120.000 ₫', '150.000 ₫', 'Số lượng', '0', '2'])
                ->assertDontSee('unchanged-sku')
                ->assertDontSee('hidden-password')
                ->assertDontSee('hidden-email')
                ->assertDontSee('admin-log-marker');
        }
    }

    public function test_refund_details_are_matched_by_line_id_and_description_is_escaped(): void
    {
        (require database_path('migrations/2026_12_16_110100_add_audit_details_to_nhatkyhethong_table.php'))->up();
        $line = ['ChiTietYeuCauDoiTraID' => 2, 'SoLuongNhapLai' => 1];
        NhatKyHeThong::create([
            'PhanHe' => 'DoiTra',
            'HanhDong' => 'DaNhanHang',
            'DoiTuong' => 'YC012',
            'MoTa' => 'Đã nhận 1 sản phẩm. Biến thể #70: 0 → 1. <b>ghi chú</b>',
            'NgayTao' => now(),
            'NguoiThaoTacID' => 1,
            'DuLieuCu' => ['ChiTiets' => [$line, ['ChiTietYeuCauDoiTraID' => 3, 'SoLuongNhapLai' => 0]]],
            'DuLieuMoi' => ['ChiTiets' => [
                ['ChiTietYeuCauDoiTraID' => 3, 'SoLuongNhapLai' => 1, 'GhiChu' => 'hidden-note'], $line,
            ]],
        ]);

        $this->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin'])
            ->get(route('admin.system-log.index', ['phan_he' => 'DoiTra', 'hanh_dong' => 'DaNhanHang']))
            ->assertOk()
            ->assertSeeText('Đổi trả')
            ->assertSeeText('Đã nhận hàng')
            ->assertSee('<span>Đã nhận 1 sản phẩm.</span>', false)
            ->assertSee('Biến thể #70: 0 → 1. <b>ghi chú</b>')
            ->assertDontSee('<b>ghi chú</b>', false)
            ->assertSeeText('Dòng #3 · Nhập lại')
            ->assertDontSee('Dòng #2')
            ->assertDontSee('hidden-note')
            ->assertDontSee('staff-log-marker');
    }

    public function test_search_respects_date_boundaries_and_keeps_filter_options(): void
    {
        $this->freezeTime();
        $this->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin']);
        foreach ([0, 1, 6, 7, 29, 30, 89, 91] as $days) {
            DB::table('nhatkyhethong')->insert([
                'PhanHe' => 'DoiTra', 'HanhDong' => 'DaNhanHang', 'DoiTuong' => "YC-$days",
                'NgayTao' => $days === 1 ? today()->subDay()->endOfDay() : today()->subDays($days),
                'NguoiThaoTacID' => 2,
            ]);
        }

        $filters = ['search' => 'nhan vien', 'phan_he' => 'DoiTra', 'hanh_dong' => 'DaNhanHang'];
        $day = fn (int $days) => today()->subDays($days)->toDateString();
        foreach ([
            [[], 7],
            [['tu_ngay' => $day(0)], 1],
            [['tu_ngay' => $day(1), 'den_ngay' => $day(1)], 1],
            [['tu_ngay' => $day(6)], 3],
            [['den_ngay' => $day(29)], 3],
        ] as [$dates, $count]) {
            $this->get(route('admin.system-log.index', $filters + $dates))
                ->assertOk()
                ->assertViewHas('nhatKys', fn ($logs) => $logs->total() === $count)
                ->assertSee('AdminModule')
                ->assertDontSee('staff-log-marker')
                ->assertDontSee('YC-91');
        }

        $this->get(route('admin.system-log.index', $filters + ['tu_ngay' => $day(6), 'den_ngay' => $day(1)]))
            ->assertOk()->assertSeeText('YC-6')->assertSeeText('YC-1')
            ->assertDontSee('YC-0')->assertDontSee('YC-7');

        $this->get(route('admin.system-log.index', ['tu_ngay' => $day(1), 'den_ngay' => $day(6)]))
            ->assertSessionHasErrors(['den_ngay' => 'Ngày kết thúc phải lớn hơn hoặc bằng ngày bắt đầu.']);
    }

    public function test_staff_cannot_open_log_details(): void
    {
        $this->withSession(['AdminNguoiDungID' => 2, 'AdminVaiTro' => 'NhanVien'])
            ->get(route('admin.system-log.index'))
            ->assertForbidden()
            ->assertDontSee('admin-log-marker');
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
