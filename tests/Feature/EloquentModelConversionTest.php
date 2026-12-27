<?php

namespace Tests\Feature;

use App\Models\BienThe;
use App\Models\CapMaGiamGia;
use App\Models\ChiTietPhieuNhapHang;
use App\Models\ChiTietDonHang;
use App\Models\DanhGia;
use App\Models\DanhMuc;
use App\Models\DanhSachYeuThich;
use App\Models\DiaChiNguoiDung;
use App\Models\DonHang;
use App\Models\HinhAnhSanPham;
use App\Models\LichSuDonHang;
use App\Models\MaGiamGia;
use App\Models\NguoiDung;
use App\Models\NhaCungCap;
use App\Models\NhatKyHeThong;
use App\Models\PhieuNhapHang;
use App\Models\SanPham;
use App\Models\ThuongHieu;
use App\Models\User;
use App\Models\YeuCauDoiTra;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EloquentModelConversionTest extends TestCase
{
    public function test_eloquent_model_reads_the_existing_legacy_table_and_key(): void
    {
        $modelMetadata = [
            BienThe::class => ['bienthe', 'BienTheID'],
            CapMaGiamGia::class => ['capmagiamgia', 'CapMaGiamGiaID'],
            DanhMuc::class => ['danhmuc', 'DanhMucID'],
            ChiTietPhieuNhapHang::class => ['chitietphieunhaphang', 'ChiTietPhieuNhapHangID'],
            ChiTietDonHang::class => ['chitietdonhang', 'ChiTietDonHangID'],
            DanhGia::class => ['danhgia', 'DanhGiaID'],
            DanhSachYeuThich::class => ['danhsachyeuthich', 'DanhSachYeuThichID'],
            DiaChiNguoiDung::class => ['diachinguoidung', 'DiaChiNguoiDungID'],
            PhieuNhapHang::class => ['phieunhaphang', 'PhieuNhapHangID'],
            DonHang::class => ['donhang', 'DonHangID'],
            HinhAnhSanPham::class => ['hinhanhsanpham', 'HinhAnhSanPhamID'],
            LichSuDonHang::class => ['lichsudonhang', 'LichSuDonHangID'],
            MaGiamGia::class => ['magiamgia', 'MaGiamGiaID'],
            NguoiDung::class => ['nguoidung', 'NguoiDungID'],
            NhaCungCap::class => ['nhacungcap', 'NhaCungCapID'],
            NhatKyHeThong::class => ['nhatkyhethong', 'NhatKyHeThongID'],
            SanPham::class => ['sanpham', 'SanPhamID'],
            ThuongHieu::class => ['thuonghieu', 'ThuongHieuID'],
            User::class => ['users', 'id'],
            YeuCauDoiTra::class => ['yeucaudoitra', 'YeuCauDoiTraID'],
        ];

        foreach ($modelMetadata as $modelClass => [$table, $primaryKey]) {
            $model = new $modelClass;

            $this->assertSame($table, $model->getTable());
            $this->assertSame($primaryKey, $model->getKeyName());
        }

        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('Ho');
            $table->string('Ten');
            $table->string('Email');
            $table->string('SoDienThoai');
            $table->string('MatKhau');
            $table->string('VaiTro');
            $table->string('TrangThai');
        });

        NguoiDung::query()->insert([
            'Ho' => 'Nguyen',
            'Ten' => 'An',
            'Email' => 'an@example.com',
            'SoDienThoai' => '0900000000',
            'MatKhau' => 'hashed-password',
            'VaiTro' => 'KhachHang',
            'TrangThai' => 'HoatDong',
        ]);

        $user = NguoiDung::query()
            ->where('Email', 'an@example.com')
            ->first();

        $this->assertInstanceOf(NguoiDung::class, $user);
        $this->assertSame(1, $user->getKey());
    }

    public function test_nguoi_dung_casts_email_verification_date_as_datetime(): void
    {
        $user = new NguoiDung;
        $user->NgayXacThucEmail = '2026-12-10 12:00:00';

        $this->assertContains('NgayXacThucEmail', $user->getFillable());
        $this->assertInstanceOf(Carbon::class, $user->NgayXacThucEmail);
    }

    public function test_bien_the_does_not_manage_gia_von(): void
    {
        $variant = new BienThe;

        $this->assertNotContains('GiaVon', $variant->getFillable());
    }

    public function test_category_admin_page_renders_through_the_admin_layout(): void
    {
        Schema::create('danhmuc', function (Blueprint $table): void {
            $table->increments('DanhMucID');
            $table->string('TenDanhMuc');
            $table->string('TrangThai')->nullable();
            $table->dateTime('NgayTao')->nullable();
            $table->dateTime('NgayCapNhat')->nullable();
        });

        Schema::create('sanpham', function (Blueprint $table): void {
            $table->increments('SanPhamID');
            $table->unsignedInteger('DanhMucID')->nullable();
        });

        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('VaiTro');
            $table->string('TrangThai');
        });
        DB::table('nguoidung')->insert(['NguoiDungID' => 1, 'VaiTro' => 'NhanVien', 'TrangThai' => 'HoatDong']);

        $this->withoutVite()
            ->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'NhanVien'])
            ->get('/category')
            ->assertOk()
            ->assertSee('QUẢN LÝ DANH MỤC')
            ->assertSee('admin-sidebar', false);
    }
}
