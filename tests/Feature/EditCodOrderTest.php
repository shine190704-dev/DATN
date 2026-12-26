<?php

namespace Tests\Feature;

use App\Models\NhatKyHeThong;
use App\Services\OrderStatusService;
use App\Support\SystemLogPresenter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EditCodOrderTest extends TestCase
{
    private const HA_NOI = 'Thành phố Hà Nội';

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->createSchema();

        foreach ([1 => 'Admin', 2 => 'NhanVien', 3 => 'KhachHang'] as $id => $role) {
            DB::table('nguoidung')->insert(['NguoiDungID' => $id, 'Ho' => 'Test', 'Ten' => "User$id", 'VaiTro' => $role, 'TrangThai' => 'HoatDong']);
        }
        foreach ([1 => 'Đầm hồng', 2 => 'Áo trắng'] as $id => $name) {
            DB::table('sanpham')->insert(['SanPhamID' => $id, 'TenSanPham' => $name, 'TrangThai' => 'HoatDong']);
            DB::table('hinhanhsanpham')->insert(['SanPhamID' => $id, 'DuongDanAnh' => 'x.jpg', 'AnhDaiDien' => 1]);
            DB::table('bienthe')->insert(['BienTheID' => $id, 'SanPhamID' => $id, 'MauSac' => 'Hồng', 'KichThuoc' => 'M',
                'GiaBienThe' => $id * 100000, 'SoLuong' => 10, 'SoLuongTamGiu' => $id === 1 ? 2 : 0]);
        }
        $this->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin']);
    }

    public function test_new_and_confirmed_orders_adjust_reservation_and_ship_the_edited_items(): void
    {
        $id = $this->createOrder();
        $this->edit($id, ['items' => [['BienTheID' => 1, 'SoLuong' => 5]]])->assertOk()->assertJsonPath('data.total', 535000);
        $this->assertStock(1, 10, 5);

        $status = app(OrderStatusService::class);
        $this->assertTrue($status->change($id, 'DaXacNhan', 'admin', null, 1));
        $this->edit($id, ['ThanhPho' => 'Thành phố Hồ Chí Minh', 'items' => [['BienTheID' => 2, 'SoLuong' => 3]]])
            ->assertOk()->assertJsonPath('data.shippingFee', 0)->assertJsonPath('data.total', 600000);
        $this->assertStock(1, 10, 0);
        $this->assertStock(2, 10, 3);

        $this->assertTrue($status->change($id, 'DangGiao', 'admin', null, 1));
        $this->assertStock(2, 7, 0);
        $this->edit($id)->assertJsonValidationErrors('order');
    }

    public function test_legacy_confirmed_order_adjusts_stock_that_was_already_deducted(): void
    {
        $id = $this->createOrder(['TrangThai' => 'DaXacNhan']);
        DB::table('lichsudonhang')->insert(['DonHangID' => $id, 'TrangThaiMoi' => 'DaXacNhan']);
        DB::table('bienthe')->where('BienTheID', 1)->update(['SoLuong' => 8, 'SoLuongTamGiu' => 0]);

        $this->edit($id, ['items' => [['BienTheID' => 1, 'SoLuong' => 3]]])->assertOk();
        $this->assertStock(1, 7, 0);
        $this->assertTrue(app(OrderStatusService::class)->change($id, 'DaHuy', 'admin', null, 1));
        $this->assertStock(1, 10, 0);
    }

    public function test_audit_log_shows_changed_values_without_contact_details(): void
    {
        $id = $this->createOrder();
        $this->edit($id, ['SoDienThoaiNguoiNhan' => '0911111111',
            'items' => [['BienTheID' => 1, 'SoLuong' => 1], ['BienTheID' => 2, 'SoLuong' => 2]]])->assertOk();

        $log = NhatKyHeThong::query()->sole();
        $this->assertSame($id, (int) $log->DoiTuongID);
        $this->assertStringNotContainsString('0911111111', json_encode([$log->DuLieuCu, $log->DuLieuMoi]));

        $changes = SystemLogPresenter::present($log, 'DH001')['changes'];
        $this->assertContains(['Tổng tiền', '235.000 ₫', '535.000 ₫'], $changes);
        $this->assertContains(['Số lượng Đầm hồng (Hồng / M) #1', '2', '1'], $changes);
        $this->assertContains(['Số lượng Áo trắng (Hồng / M) #2', '—', '2'], $changes);
        $this->assertContains(['Đã cập nhật thông tin khác', '—', 'Có'], $changes);
    }

    public function test_discontinued_product_can_be_kept_or_reduced_but_not_increased(): void
    {
        $id = $this->createOrder();
        DB::table('sanpham')->where('SanPhamID', 1)->update(['TrangThai' => 'NgungBan']);

        $this->edit($id, ['items' => [['BienTheID' => 1, 'SoLuong' => 3]]])
            ->assertJsonValidationErrors(['order' => 'Đầm hồng đã ngừng bán, không thể tăng số lượng.']);
        $this->assertStock(1, 10, 2);
        $this->edit($id, ['DiaChi' => '2 Phố B'])->assertOk();
        $this->edit($id, ['items' => [['BienTheID' => 1, 'SoLuong' => 1]]])->assertOk();
        $this->assertStock(1, 10, 1);
    }

    public function test_stock_shortage_blocks_only_increases_and_names_the_product(): void
    {
        $id = $this->createOrder();
        $this->edit($id, ['items' => [['BienTheID' => 1, 'SoLuong' => 11]]])
            ->assertJsonValidationErrors(['order' => 'Đầm hồng (Hồng / M) không đủ tồn kho, chỉ có thể lấy thêm 8 sản phẩm.']);

        DB::table('bienthe')->where('BienTheID', 1)->update(['SoLuong' => 1]);
        $this->edit($id, ['DiaChi' => '2 Phố B'])->assertOk();
        $this->assertDatabaseHas('donhang', ['DonHangID' => $id, 'DiaChiNhanHang' => '2 Phố B, ' . self::HA_NOI]);
        $this->edit($id, ['items' => [['BienTheID' => 1, 'SoLuong' => 3]]])->assertJsonValidationErrors('order');
        $this->edit($id, ['items' => [['BienTheID' => 1, 'SoLuong' => 1]]])->assertOk();
        $this->assertStock(1, 1, 1);
    }

    public function test_promotion_is_recalculated_enforced_and_returned(): void
    {
        DB::table('magiamgia')->insert(['MaGiamGiaID' => 1, 'GiaTriGiam' => 10, 'GiaTriDonHangToiThieu' => 200000]);
        DB::table('capmagiamgia')->insert(['MaGiamGiaID' => 1, 'NguoiDungID' => 3, 'DaSuDung' => 1]);
        $id = $this->createOrder(['MaGiamGiaID' => 1, 'SoTienGiam' => 20000, 'TongTien' => 215000]);

        $this->edit($id, ['items' => [['BienTheID' => 1, 'SoLuong' => 3]]])->assertOk()->assertJsonPath('data.discount', 30000);
        $one = ['items' => [['BienTheID' => 1, 'SoLuong' => 1]]];
        $this->edit($id, $one)->assertJsonValidationErrors('order');
        $this->edit($id, $one + ['removePromotion' => true])->assertOk()->assertJsonPath('data.total', 135000);
        $this->assertDatabaseHas('capmagiamgia', ['MaGiamGiaID' => 1, 'DaSuDung' => 0]);
    }

    public function test_invalid_input_has_vietnamese_messages(): void
    {
        $id = $this->createOrder();
        foreach (['abc', '+84900000000', '09000000001'] as $phone) {
            $this->edit($id, ['SoDienThoaiNguoiNhan' => $phone])
                ->assertJsonValidationErrors(['SoDienThoaiNguoiNhan' => 'Số điện thoại phải có 10 chữ số và bắt đầu bằng số 0.']);
        }
        $this->edit($id, ['TenNguoiNhan' => ' ', 'items' => []])->assertJsonValidationErrors([
            'TenNguoiNhan' => 'Vui lòng nhập tên người nhận.', 'items' => 'Đơn hàng phải có ít nhất một sản phẩm.',
        ]);
        $this->edit($id, ['items' => [['BienTheID' => 1, 'SoLuong' => 0]]])
            ->assertJsonValidationErrors(['items.0.SoLuong' => 'Số lượng mỗi sản phẩm phải từ 1 đến 10.000.']);
    }

    public function test_employee_online_order_and_unreviewed_total_are_rejected(): void
    {
        $id = $this->createOrder();
        $this->postJson(route('admin.order.edit', $id), $this->payload() + ['preview' => false, 'previewToken' => str_repeat('a', 64)])
            ->assertJsonValidationErrors('order');
        $this->edit($this->createOrder(['MaDonHang' => 'DH002', 'PhuongThucThanhToan' => 'payos']))->assertJsonValidationErrors('order');

        $this->withSession(['AdminNguoiDungID' => 2, 'AdminVaiTro' => 'NhanVien']);
        $this->edit($id)->assertForbidden();
        $this->assertDatabaseCount('nhatkyhethong', 0);
    }

    private function payload(array $changes = []): array
    {
        return $changes + ['TenNguoiNhan' => 'An', 'SoDienThoaiNguoiNhan' => '0900000000', 'DiaChi' => '1 Phố A',
            'ThanhPho' => self::HA_NOI, 'items' => [['BienTheID' => 1, 'SoLuong' => 2]], 'removePromotion' => false];
    }

    // Xem trước rồi lưu giống giao diện. Trả về lỗi xem trước nếu không hợp lệ.
    private function edit(int $id, array $changes = []): TestResponse
    {
        $payload = $this->payload($changes);
        $preview = $this->postJson(route('admin.order.edit', $id), $payload + ['preview' => true]);

        return $preview->status() !== 200 ? $preview : $this->postJson(route('admin.order.edit', $id),
            $payload + ['preview' => false, 'previewToken' => $preview->json('data.previewToken')]);
    }

    private function assertStock(int $variantId, int $stock, int $reserved): void
    {
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variantId, 'SoLuong' => $stock, 'SoLuongTamGiu' => $reserved]);
    }

    private function createOrder(array $changes = []): int
    {
        $id = (int) DB::table('donhang')->insertGetId($changes + ['MaDonHang' => 'DH001', 'TongTien' => 235000, 'SoTienGiam' => 0,
            'PhiVanChuyen' => 35000, 'NguoiDungID' => 3, 'NguoiTaoDonID' => 3, 'TenNguoiNhan' => 'An',
            'SoDienThoaiNguoiNhan' => '0900000000', 'DiaChiNhanHang' => '1 Phố A, ' . self::HA_NOI, 'TrangThai' => 'MoiTao',
            'PhuongThucThanhToan' => 'cod', 'TrangThaiThanhToan' => 'ChuaThanhToan', 'LoaiDonHang' => 'MuaHang']);
        DB::table('chitietdonhang')->insert(['DonHangID' => $id, 'BienTheID' => 1, 'SanPhamID' => 1, 'SoLuong' => 2,
            'GiaTaiThoiDiemMua' => 100000, 'TenSanPham' => 'Đầm hồng', 'MauSac' => 'Hồng', 'KichThuoc' => 'M', 'HinhAnh' => 'x.jpg']);

        return $id;
    }

    private function createSchema(): void
    {
        $tables = [
            'nguoidung' => ['NguoiDungID', [], ['Ho', 'Ten', 'Email', 'VaiTro', 'TrangThai']],
            'donhang' => ['DonHangID', ['TongTien', 'SoTienGiam', 'PhiVanChuyen', 'NguoiDungID', 'NguoiTaoDonID', 'MaGiamGiaID', 'YeuCauDoiTraID'],
                ['MaDonHang', 'TenNguoiNhan', 'SoDienThoaiNguoiNhan', 'DiaChiNhanHang', 'TrangThai', 'PhuongThucThanhToan',
                    'TrangThaiThanhToan', 'LoaiDonHang', 'NgayTao', 'NgayCapNhat']],
            'chitietdonhang' => ['ChiTietDonHangID', ['DonHangID', 'BienTheID', 'SanPhamID', 'SoLuong', 'GiaTaiThoiDiemMua'],
                ['TenSanPham', 'MauSac', 'KichThuoc', 'HinhAnh']],
            'sanpham' => ['SanPhamID', [], ['TenSanPham', 'TrangThai']],
            'bienthe' => ['BienTheID', ['SanPhamID', 'GiaBienThe', 'SoLuong', 'SoLuongTamGiu'], ['MauSac', 'KichThuoc']],
            'hinhanhsanpham' => ['HinhAnhSanPhamID', ['SanPhamID', 'AnhDaiDien'], ['DuongDanAnh']],
            'lichsudonhang' => ['LichSuDonHangID', ['DonHangID', 'NguoiThayDoiID'], ['TrangThaiCu', 'TrangThaiMoi', 'GhiChu', 'NgayCapNhat']],
            'nhatkyhethong' => ['NhatKyHeThongID', ['NguoiThaoTacID', 'DoiTuongID'],
                ['PhanHe', 'HanhDong', 'DoiTuong', 'MoTa', 'NgayTao', 'DuLieuCu', 'DuLieuMoi']],
            'chitietyeucaudoitra' => ['ChiTietYeuCauDoiTraID', ['ChiTietDonHangID'], []],
            'magiamgia' => ['MaGiamGiaID', ['GiaTriGiam', 'GiaTriDonHangToiThieu'], []],
            'capmagiamgia' => ['CapMaGiamGiaID', ['MaGiamGiaID', 'NguoiDungID', 'DaSuDung'], ['NgaySuDung']],
        ];
        foreach ($tables as $name => [$key, $integers, $strings]) {
            Schema::create($name, function (Blueprint $table) use ($key, $integers, $strings): void {
                $table->increments($key);
                foreach ($integers as $column) {
                    $table->integer($column)->nullable();
                }
                foreach ($strings as $column) {
                    $table->text($column)->nullable();
                }
            });
        }
    }
}
