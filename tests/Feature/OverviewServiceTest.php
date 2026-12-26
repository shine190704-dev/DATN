<?php

namespace Tests\Feature;

use App\Services\OverviewService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OverviewServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->withoutVite()->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin']);

        $this->table('nguoidung', 'NguoiDungID', ['Ho', 'Ten', 'VaiTro', 'TrangThai', 'NgayTao']);
        $this->table('donhang', 'DonHangID', ['TrangThai', 'TrangThaiThanhToan', 'PhuongThucThanhToan', 'LoaiDonHang', 'NgayTao'],
            ['TongTien', 'PhiVanChuyen', 'SoTienGiam', 'YeuCauDoiTraID', 'YeuCauDoiTraDangHieuLucID']);
        $this->table('chitietdonhang', 'ChiTietDonHangID', [], ['DonHangID', 'SanPhamID', 'SoLuong', 'GiaTaiThoiDiemMua']);
        $this->table('lichsudonhang', 'LichSuDonHangID', ['TrangThaiMoi', 'NgayCapNhat'], ['DonHangID']);
        $this->table('yeucaudoitra', 'YeuCauDoiTraID', ['LoaiYeuCau', 'TrangThai', 'NgayYeuCau', 'NgayHoanTat'], ['DonHangID', 'SoTienHoan']);
        $this->table('chitietyeucaudoitra', 'ChiTietYeuCauDoiTraID', [], ['YeuCauDoiTraID', 'ChiTietDonHangID', 'SoLuongDaNhan']);
        $this->table('sanpham', 'SanPhamID', ['TenSanPham', 'TrangThai']);
        $this->table('bienthe', 'BienTheID', ['MauSac', 'KichThuoc'], ['SanPhamID', 'SoLuong', 'SoLuongTamGiu', 'LuongTonKhoThap']);

        DB::table('nguoidung')->insert(['Ho' => 'Nguyễn', 'Ten' => 'Quản trị', 'VaiTro' => 'Admin', 'TrangThai' => 'HoatDong']);
        foreach (['Thỏ bông', 'Gấu bông', 'Mèo bông'] as $ten) {
            DB::table('sanpham')->insert(['TenSanPham' => $ten, 'TrangThai' => 'HoatDong']);
        }
    }

    public function test_revenue_uses_completion_date_and_excludes_shipping(): void
    {
        // Đặt tháng 11, hoàn thành tháng 12: 2 x 100.000 - giảm 20.000 + ship 35.000.
        $this->order('2026-11-30', '2026-12-11', 1, 2, ['SoTienGiam' => 20000, 'PhiVanChuyen' => 35000]);
        $this->order('2026-12-05', null, 1, 1, ['TrangThai' => 'DangGiao']);
        $this->order('2026-12-06', '2026-12-07', 1, 1, ['TrangThaiThanhToan' => 'Chưa thanh toán']);

        $this->assertSame(0, (new OverviewService('2026-11-01', '2026-11-30'))->doanhThu());
        $this->assertSame(180000, (new OverviewService('2026-12-01', '2026-12-31'))->doanhThu());
    }

    public function test_order_without_history_falls_back_to_the_order_date(): void
    {
        $this->order('2026-12-03', null, 1, 1);

        $this->assertSame(100000, (new OverviewService('2026-12-03', '2026-12-03'))->doanhThu());
    }

    public function test_refund_is_deducted_on_the_day_it_completes(): void
    {
        $order = $this->order('2026-12-01', '2026-12-01', 1, 3);
        $this->returnItem($order, 1, 'TraHang', '2026-12-03 23:59:59', 100000);

        $this->assertSame(300000, (new OverviewService('2026-12-01', '2026-12-02'))->doanhThu());
        $this->assertSame(-100000, (new OverviewService('2026-12-03', '2026-12-03'))->doanhThu());
        $this->assertSame(200000, (new OverviewService('2026-12-01', '2026-12-03'))->doanhThu());
    }

    public function test_new_customers_are_counted_by_the_current_month(): void
    {
        foreach (['2026-11-30 23:59:59', '2026-12-01 00:00:00', '2026-12-20 09:00:00'] as $ngay) {
            DB::table('nguoidung')->insert(['Ho' => 'Phạm', 'Ten' => 'Khách', 'VaiTro' => 'KhachHang', 'NgayTao' => $ngay]);
        }
        DB::table('nguoidung')->insert(['Ho' => 'Lê', 'Ten' => 'Nhân viên', 'VaiTro' => 'NhanVien', 'NgayTao' => '2026-12-05 09:00:00']);

        // Đổi ngày lọc không làm thay đổi số khách mới.
        $this->assertSame(2, (new OverviewService('2026-10-01', '2026-10-31'))->khachHangMoi());
        $this->get(route('admin.overview'))->assertOk()->assertSee('Khách hàng mới');

        Carbon::setTestNow('2027-01-01 00:00:00');
        $this->assertSame(0, (new OverviewService('2026-12-01', '2026-12-31'))->khachHangMoi());
    }

    public function test_orders_exclude_exchanges(): void
    {
        foreach (['HoanThanh', 'ChoXacNhan', 'DaHuy'] as $trangThai) {
            $this->order('2026-12-05', null, 1, 1, ['TrangThai' => $trangThai]);
        }
        $this->order('2026-12-05', null, 1, 1, ['LoaiDonHang' => 'DoiHang']);
        $donHang = (new OverviewService('2026-12-01', '2026-12-31'))->donHang();

        $this->assertSame(3, $donHang['tong']);
        $this->assertSame(3, array_sum(array_column($donHang['theoTrangThai'], 'count')));
    }

    public function test_product_ranking_follows_the_period_returns_and_exchanges(): void
    {
        $this->order('2026-11-01', '2026-11-02', 3, 9);
        $refunded = $this->order('2026-12-01', '2026-12-02', 1, 5);
        $this->returnItem($refunded, 1, 'TraHang', '2026-12-04', 100000);
        $exchanged = $this->order('2026-12-01', '2026-12-02', 2, 2);
        $this->returnItem($exchanged, 1, 'DoiHang', '2026-12-05');
        $this->order('2026-12-04', '2026-12-05', 2, 1, ['LoaiDonHang' => 'DoiHang', 'TrangThaiThanhToan' => 'KhongPhatSinh'], 0);
        $overview = new OverviewService('2026-12-01', '2026-12-31');

        $this->assertSame([
            ['ten' => 'Thỏ bông', 'daBan' => 4],
            ['ten' => 'Gấu bông', 'daBan' => 2],
        ], $overview->sanPhamBanChay()->all());
        $this->assertSame(['ten' => 'Mèo bông', 'daBan' => 0], $overview->sanPhamBanCham()->first());
    }

    public function test_page_shows_revenue_and_working_stock_links(): void
    {
        DB::table('bienthe')->insert(['SanPhamID' => 1, 'MauSac' => 'Nâu', 'KichThuoc' => '30cm', 'SoLuong' => 2, 'SoLuongTamGiu' => 3, 'LuongTonKhoThap' => 5]);
        $order = $this->order('2026-12-18', '2026-12-18', 1, 3);
        $this->returnItem($order, 1, 'TraHang', '2026-12-19', 100000);

        $this->get(route('admin.overview', ['tu_ngay' => '14/12/2026', 'den_ngay' => '20/12/2026']))->assertOk()
            ->assertSee('Đang xem')->assertSee('200.000₫')->assertSee('Hết hàng')
            ->assertSee(route('admin.inventory.index', ['tinh_trang' => 'HetHang']))
            ->assertDontSee('href="#"', false);
    }

    public function test_page_handles_empty_and_invalid_ranges(): void
    {
        $this->get(route('admin.overview'))->assertOk()->assertSee('21/11/2026')
            ->assertDontSee('Khoảng thời gian không hợp lệ');

        foreach ([['tu_ngay' => '31/02/2026'], ['tu_ngay' => '20/12/2026', 'den_ngay' => '01/12/2026'],
            ['den_ngay' => '01/01/2027'], ['tu_ngay' => ['x']]] as $ngay) {
            $this->get(route('admin.overview', $ngay))->assertOk()->assertSee('Khoảng thời gian không hợp lệ')
                ->assertViewHas('tuNgay', fn (Carbon $tu) => $tu->toDateString() === '2026-11-21');
        }
    }

    private function order(string $placed, ?string $completed, int $product, int $quantity, array $values = [], int $price = 100000): int
    {
        $values += ['TrangThai' => 'HoanThanh', 'TrangThaiThanhToan' => 'DaThanhToan', 'PhuongThucThanhToan' => 'cod',
            'LoaiDonHang' => 'MuaHang', 'NgayTao' => "$placed 09:00:00", 'PhiVanChuyen' => 0, 'SoTienGiam' => 0];
        $values['TongTien'] = $price * $quantity - $values['SoTienGiam'] + $values['PhiVanChuyen'];
        $id = DB::table('donhang')->insertGetId($values);
        DB::table('chitietdonhang')->insert(['DonHangID' => $id, 'SanPhamID' => $product, 'SoLuong' => $quantity, 'GiaTaiThoiDiemMua' => $price]);
        if ($completed) {
            DB::table('lichsudonhang')->insert(['DonHangID' => $id, 'TrangThaiMoi' => 'HoanThanh', 'NgayCapNhat' => "$completed 09:00:00"]);
        }

        return $id;
    }

    private function returnItem(int $order, int $quantity, string $type, string $completed, ?int $refund = null): void
    {
        $id = DB::table('yeucaudoitra')->insertGetId(['DonHangID' => $order, 'LoaiYeuCau' => $type, 'TrangThai' => 'HoanThanh',
            'NgayYeuCau' => $completed, 'NgayHoanTat' => $completed, 'SoTienHoan' => $refund]);
        DB::table('chitietyeucaudoitra')->insert(['YeuCauDoiTraID' => $id, 'SoLuongDaNhan' => $quantity,
            'ChiTietDonHangID' => DB::table('chitietdonhang')->where('DonHangID', $order)->value('ChiTietDonHangID')]);
    }

    private function table(string $name, string $key, array $strings, array $integers = []): void
    {
        Schema::create($name, function (Blueprint $table) use ($key, $strings, $integers): void {
            $table->increments($key);
            foreach ($strings as $column) {
                $table->string($column)->nullable();
            }
            foreach ($integers as $column) {
                $table->integer($column)->nullable();
            }
        });
    }
}
