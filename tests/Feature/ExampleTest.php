<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        foreach ([
            'danhmuc' => ['DanhMucID', 'TenDanhMuc', 'TrangThai'],
            'sanpham' => ['SanPhamID', 'TenSanPham', 'Gia', 'TrangThai', 'NgayMoBan', 'DanhMucID'],
            'hinhanhsanpham' => ['HinhAnhSanPhamID', 'SanPhamID', 'DuongDanAnh', 'AnhDaiDien'],
            'danhgia' => ['DanhGiaID', 'SanPhamID', 'DiemDanhGia', 'TrangThai'],
            'donhang' => ['DonHangID', 'TrangThai'],
            'chitietdonhang' => ['ChiTietDonHangID', 'DonHangID', 'SanPhamID', 'SoLuong'],
            'yeucaudoitra' => ['YeuCauDoiTraID', 'DonHangID', 'TrangThai', 'NgayHoanTat'],
            'chitietyeucaudoitra' => ['ChiTietYeuCauDoiTraID', 'YeuCauDoiTraID', 'ChiTietDonHangID', 'SoLuongDaNhan'],
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns): void {
                $table->increments(array_shift($columns));
                foreach ($columns as $column) {
                    $table->string($column)->nullable();
                }
            });
        }
    }

    public function test_home_page_shows_only_active_products(): void
    {
        DB::table('sanpham')->insert([
            ['TenSanPham' => 'Thỏ bông đang bán', 'Gia' => 200000, 'TrangThai' => 'HoatDong'],
            ['TenSanPham' => 'Gấu bông ngừng bán', 'Gia' => 100000, 'TrangThai' => 'NgungHoatDong'],
        ]);

        $this->withoutVite()->get('/')->assertOk()
            ->assertSee('Thỏ bông đang bán')->assertDontSee('Gấu bông ngừng bán');
    }
}
