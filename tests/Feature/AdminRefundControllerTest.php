<?php

namespace Tests\Feature;

use App\Models\YeuCauDoiTra;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminRefundControllerTest extends TestCase
{
    private const EMPLOYEE_ID = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
        DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', 'max');
        $this->withoutVite();
        $this->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin']);

        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('Ho');
            $table->string('Ten');
            $table->string('Email');
            $table->string('VaiTro');
            $table->string('TrangThai');
            $table->dateTime('NgayTao')->nullable();
            $table->dateTime('NgayCapNhat')->nullable();
            $table->string('SoDienThoai')->nullable();
            $table->string('MatKhau')->nullable();
        });
        DB::table('nguoidung')->insert([
            ['Ho' => 'Nguyễn', 'Ten' => 'Quản trị', 'Email' => 'admin@example.test', 'VaiTro' => 'Admin', 'TrangThai' => 'HoatDong'],
            ['Ho' => 'Phạm', 'Ten' => 'Khách', 'Email' => 'customer@example.test', 'VaiTro' => 'KhachHang', 'TrangThai' => 'HoatDong'],
            ['Ho' => 'Lê', 'Ten' => 'Nhân viên', 'Email' => 'employee@example.test', 'VaiTro' => 'NhanVien', 'TrangThai' => 'HoatDong'],
        ]);

        Schema::create('donhang', function (Blueprint $table): void {
            $table->increments('DonHangID');
            $table->string('MaDonHang');
            $table->string('TenNguoiNhan');
            $table->string('SoDienThoaiNguoiNhan');
            $table->string('DiaChiNhanHang');
            $table->decimal('TongTien', 12, 0);
            $table->decimal('PhiVanChuyen', 12, 0)->default(0);
            $table->string('PhuongThucThanhToan');
            $table->string('TrangThaiThanhToan');
            $table->string('TrangThai');
            $table->dateTime('NgayTao')->nullable();
            $table->dateTime('NgayCapNhat')->nullable();
            $table->unsignedInteger('NguoiDungID')->default(2);
            $table->unsignedInteger('NguoiTaoDonID')->nullable();
            $table->unsignedInteger('MaGiamGiaID')->nullable();
            $table->unsignedInteger('SoTienGiam')->default(0);
            $table->dateTime('ThoiGianThanhToan')->nullable();
        });
        DB::table('donhang')->insert([
            'MaDonHang' => 'DH001',
            'TenNguoiNhan' => 'Phạm Khách',
            'SoDienThoaiNguoiNhan' => '0900000000',
            'DiaChiNhanHang' => 'Địa chỉ giao hàng',
            'TongTien' => 120000,
            'PhuongThucThanhToan' => 'COD',
            'TrangThaiThanhToan' => 'DaThanhToan',
            'TrangThai' => 'HoanThanh',
            'NgayTao' => now(),
        ]);

        Schema::create('yeucaudoitra', function (Blueprint $table): void {
            $table->increments('YeuCauDoiTraID');
            $table->string('LoaiYeuCau', 30);
            $table->string('LyDo', 100);
            $table->text('MoTa');
            $table->string('AnhMinhChung', 225)->nullable();
            $table->string('VideoMinhChung', 225)->nullable();
            $table->decimal('SoTienHoan', 12, 0)->nullable();
            $table->string('TrangThai', 30);
            $table->string('GhiChuXuLy', 225)->nullable();
            $table->dateTime('NgayYeuCau');
            $table->dateTime('NgayXuLy')->nullable();
            $table->dateTime('NgayHoanTat')->nullable();
            $table->unsignedInteger('DonHangID');
            $table->unsignedInteger('NguoiDungID');
            $table->unsignedInteger('NguoiXuLyID')->nullable();
        });
        (require database_path('migrations/2026_12_16_100000_add_replacement_orders_to_donhang_table.php'))->up();

        Schema::create('lichsudonhang', function (Blueprint $table): void {
            $table->increments('LichSuDonHangID');
            $table->string('TrangThaiCu')->nullable();
            $table->string('TrangThaiMoi');
            $table->string('GhiChu')->nullable();
            $table->unsignedInteger('DonHangID');
            $table->unsignedInteger('NguoiThayDoiID')->nullable();
            $table->dateTime('NgayCapNhat');
        });
        Schema::create('hinhanhsanpham', function (Blueprint $table): void {
            $table->increments('HinhAnhSanPhamID');
            $table->unsignedInteger('SanPhamID');
            $table->string('DuongDanAnh');
            $table->boolean('AnhDaiDien');
        });

        Schema::create('danhmuc', function (Blueprint $table): void {
            $table->increments('DanhMucID');
            $table->string('TenDanhMuc');
        });
        Schema::create('chitietdonhang', function (Blueprint $table): void {
            $table->increments('ChiTietDonHangID');
            $table->unsignedInteger('DonHangID');
            $table->unsignedInteger('SanPhamID')->nullable();
            $table->unsignedInteger('BienTheID')->nullable();
            $table->string('TenSanPham');
            $table->string('MauSac');
            $table->string('KichThuoc');
            $table->string('HinhAnh');
            $table->unsignedInteger('SoLuong');
            $table->unsignedInteger('GiaTaiThoiDiemMua');
        });
        Schema::create('chitietyeucaudoitra', function (Blueprint $table): void {
            $table->increments('ChiTietYeuCauDoiTraID');
            $table->unsignedInteger('YeuCauDoiTraID');
            $table->unsignedInteger('ChiTietDonHangID');
            $table->unsignedInteger('SoLuongDoiTra');
            $table->unsignedInteger('SoLuongDaNhan')->default(0);
            $table->unsignedInteger('SoLuongNhapLai')->default(0);
            $table->text('GhiChu')->nullable();
            $table->unsignedInteger('SoTienHoan')->nullable();
        });
        Schema::create('bienthe', function (Blueprint $table): void {
            $table->increments('BienTheID');
            $table->unsignedInteger('SanPhamID');
            $table->string('MaSKU')->nullable();
            $table->integer('SoLuong');
            $table->integer('SoLuongTamGiu');
            $table->unsignedInteger('GiaVon')->default(0);
            $table->unsignedInteger('GiaBienThe')->default(60000);
            $table->integer('LuongTonKhoThap')->default(0);
            $table->string('MauSac');
            $table->string('KichThuoc');
        });
        Schema::create('sanpham', function (Blueprint $table): void {
            $table->increments('SanPhamID');
            $table->string('TenSanPham');
            $table->string('TrangThai');
            $table->integer('DaBan');
        });
        Schema::create('nhatkyhethong', function (Blueprint $table): void {
            $table->increments('NhatKyHeThongID');
            $table->string('PhanHe');
            $table->string('HanhDong');
            $table->string('DoiTuong');
            $table->text('MoTa');
            $table->dateTime('NgayTao');
            $table->unsignedInteger('NguoiThaoTacID');
        });
    }

    public function test_filters_and_pagination_keep_status_type_and_search(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->createRefund(['TrangThai' => 'DaDuyet']);
        }
        $this->createRefund(['LoaiYeuCau' => 'TraHang', 'TrangThai' => 'DaDuyet']);
        foreach (YeuCauDoiTra::PENDING_STATUSES as $pending) {
            $this->createRefund(['TrangThai' => $pending]);
        }
        foreach (YeuCauDoiTra::STATUS_VALUES[YeuCauDoiTra::STATUS_CANCELED] as $canceled) {
            $this->createRefund(['TrangThai' => $canceled]);
        }

        $filters = ['status' => 'approved', 'type' => 'DoiHang', 'search' => 'DH001'];
        $response = $this->get(route('admin.refund.index', $filters))
            ->assertOk()
            ->assertSee('QUẢN LÝ YÊU CẦU ĐỔI TRẢ')
            ->assertSee('Mã đơn hàng')
            ->assertSee('<td>DH001</td>', false)
            ->assertSee('Tất cả (14)')
            ->assertSee('Đã xác nhận (11)')
            ->assertDontSee('Đã hủy')
            ->assertSee('Chờ xử lý (3)')
            ->assertSee('Đổi hàng')
            ->assertSee(route('admin.refund.index', ['status' => 'pending', 'type' => 'DoiHang', 'search' => 'DH001']));

        $refunds = $response->viewData('refunds');
        $this->assertSame(11, $refunds->total());
        $this->assertCount(10, $refunds->items());
        $this->assertStringContainsString('status=approved&type=DoiHang&search=DH001&page=2', $refunds->nextPageUrl());

        $pageTwo = $this->get($refunds->nextPageUrl())->assertOk()->viewData('refunds');
        $this->assertCount(1, $pageTwo->items());
        $this->assertSame('DaDuyet', $pageTwo->items()[0]->TrangThai);

        $byCode = $this->get(route('admin.refund.index', ['search' => 'YC012']))
            ->assertOk()
            ->viewData('refunds');
        $this->assertSame(1, $byCode->total());
        $this->assertSame('TraHang', $byCode->items()[0]->LoaiYeuCau);
    }

    public function test_admin_can_preview_and_edit_cod_preserving_existing_price_and_reserved_stock(): void
    {
        $variant = $this->exchangeProduct(9, 10);
        $newVariant = $this->exchangeProduct(10, 8);
        DB::table('bienthe')->where('BienTheID', $variant)->update(['SoLuongTamGiu' => 2, 'GiaBienThe' => 99999]);
        DB::table('donhang')->where('DonHangID', 1)->update(['TrangThai' => 'Chờ xác nhận', 'TrangThaiThanhToan' => 'Chưa thanh toán', 'TongTien' => 120000]);
        DB::table('chitietdonhang')->insert(['DonHangID' => 1, 'SanPhamID' => 9, 'BienTheID' => $variant,
            'TenSanPham' => 'Áo Dollie', 'MauSac' => 'Xanh', 'KichThuoc' => 'M', 'HinhAnh' => 'ao.png', 'SoLuong' => 2, 'GiaTaiThoiDiemMua' => 60000]);
        $payload = ['TenNguoiNhan' => 'Khách mới', 'SoDienThoaiNguoiNhan' => '0912345678', 'DiaChi' => 'Đường A',
            'ThanhPho' => 'Tỉnh Đồng Nai', 'items' => [['BienTheID' => $variant, 'SoLuong' => 1], ['BienTheID' => $newVariant, 'SoLuong' => 1]],
            'removePromotion' => false, 'preview' => true];
        $url = route('admin.order.edit', 1);
        $token = $this->postJson($url, $payload)->assertOk()->assertJsonPath('data.total', 155000)->json('data.previewToken');
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuongTamGiu' => 2]);
        $this->postJson($url, array_replace($payload, ['preview' => false, 'previewToken' => $token]))->assertOk();
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 10, 'SoLuongTamGiu' => 1]);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $newVariant, 'SoLuong' => 8, 'SoLuongTamGiu' => 1]);
        $this->assertDatabaseHas('chitietdonhang', ['DonHangID' => 1, 'BienTheID' => $variant, 'SoLuong' => 1, 'GiaTaiThoiDiemMua' => 60000]);
        $this->assertDatabaseHas('donhang', ['DonHangID' => 1, 'TenNguoiNhan' => 'Khách mới', 'TongTien' => 155000]);
        $this->assertDatabaseHas('nhatkyhethong', ['PhanHe' => 'DonHang', 'HanhDong' => 'CapNhat']);
        $this->postJson($url, array_replace($payload, ['preview' => false, 'previewToken' => $token]))->assertUnprocessable();
    }

    public function test_cod_edit_only_returns_promotion_after_explicit_choice_and_successful_save(): void
    {
        Schema::create('magiamgia', function (Blueprint $table): void {
            $table->increments('MaGiamGiaID');
            $table->integer('GiaTriGiam');
            $table->integer('GiaTriDonHangToiThieu');
        });
        Schema::create('capmagiamgia', function (Blueprint $table): void {
            $table->increments('CapMaGiamGiaID');
            $table->unsignedInteger('MaGiamGiaID');
            $table->unsignedInteger('NguoiDungID');
            $table->boolean('DaSuDung');
            $table->dateTime('NgaySuDung')->nullable();
        });
        DB::table('magiamgia')->insert(['MaGiamGiaID' => 1, 'GiaTriGiam' => 10, 'GiaTriDonHangToiThieu' => 100000]);
        DB::table('capmagiamgia')->insert(['MaGiamGiaID' => 1, 'NguoiDungID' => 2, 'DaSuDung' => 1, 'NgaySuDung' => now()]);
        $variant = $this->exchangeProduct(9, 10);
        DB::table('bienthe')->where('BienTheID', $variant)->update(['SoLuongTamGiu' => 2]);
        DB::table('donhang')->where('DonHangID', 1)->update(['TrangThai' => 'Chờ xác nhận', 'TrangThaiThanhToan' => 'Chưa thanh toán',
            'MaGiamGiaID' => 1, 'SoTienGiam' => 12000, 'TongTien' => 108000]);
        DB::table('chitietdonhang')->insert(['DonHangID' => 1, 'SanPhamID' => 9, 'BienTheID' => $variant,
            'TenSanPham' => 'Áo Dollie', 'MauSac' => 'Xanh', 'KichThuoc' => 'M', 'HinhAnh' => 'ao.png', 'SoLuong' => 2, 'GiaTaiThoiDiemMua' => 60000]);
        $payload = ['TenNguoiNhan' => 'Khách', 'SoDienThoaiNguoiNhan' => '0912345678', 'DiaChi' => 'Đường A',
            'ThanhPho' => 'Tỉnh Đồng Nai', 'items' => [['BienTheID' => $variant, 'SoLuong' => 1]], 'preview' => true];
        $url = route('admin.order.edit', 1);
        $this->postJson($url, $payload)->assertUnprocessable();
        $this->assertDatabaseHas('capmagiamgia', ['MaGiamGiaID' => 1, 'NguoiDungID' => 2, 'DaSuDung' => 1]);
        $payload['removePromotion'] = true;
        $token = $this->postJson($url, $payload)->assertOk()->assertJsonPath('data.total', 95000)->json('data.previewToken');
        $this->assertDatabaseHas('capmagiamgia', ['MaGiamGiaID' => 1, 'NguoiDungID' => 2, 'DaSuDung' => 1]);
        $this->postJson($url, array_replace($payload, ['preview' => false, 'previewToken' => $token]))->assertOk();
        $this->assertDatabaseHas('capmagiamgia', ['MaGiamGiaID' => 1, 'NguoiDungID' => 2, 'DaSuDung' => 0, 'NgaySuDung' => null]);
        $this->assertDatabaseHas('donhang', ['DonHangID' => 1, 'MaGiamGiaID' => null, 'SoTienGiam' => 0, 'TongTien' => 95000]);
    }

    public function test_editing_old_confirmed_cod_adjusts_stock_once_and_shipping_does_not_deduct_again(): void
    {
        $variant = $this->exchangeProduct(9, 8);
        DB::table('donhang')->where('DonHangID', 1)->update(['TrangThai' => 'DaXacNhan', 'TrangThaiThanhToan' => 'Chưa thanh toán']);
        DB::table('lichsudonhang')->insert(['DonHangID' => 1, 'TrangThaiCu' => 'MoiTao', 'TrangThaiMoi' => 'DaXacNhan', 'NgayCapNhat' => now()]);
        DB::table('chitietdonhang')->insert(['DonHangID' => 1, 'SanPhamID' => 9, 'BienTheID' => $variant,
            'TenSanPham' => 'Áo Dollie', 'MauSac' => 'Xanh', 'KichThuoc' => 'M', 'HinhAnh' => 'ao.png', 'SoLuong' => 2, 'GiaTaiThoiDiemMua' => 60000]);
        $payload = ['TenNguoiNhan' => 'Khách', 'SoDienThoaiNguoiNhan' => '0912345678', 'DiaChi' => 'Đường A',
            'ThanhPho' => 'Tỉnh Đồng Nai', 'items' => [['BienTheID' => $variant, 'SoLuong' => 1]], 'preview' => true];
        $url = route('admin.order.edit', 1);
        $token = $this->postJson($url, $payload)->assertOk()->json('data.previewToken');
        $this->postJson($url, array_replace($payload, ['preview' => false, 'previewToken' => $token]))->assertOk();
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 9, 'SoLuongTamGiu' => 0]);
        $this->orderStatus(1, 'DangGiao');
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 9, 'SoLuongTamGiu' => 0]);
    }

    public function test_cod_edit_requires_admin_and_rechecks_shipping_and_preview(): void
    {
        $variant = $this->exchangeProduct(9, 10);
        DB::table('bienthe')->where('BienTheID', $variant)->update(['SoLuongTamGiu' => 1]);
        DB::table('donhang')->where('DonHangID', 1)->update(['TrangThai' => 'Chờ xác nhận', 'TrangThaiThanhToan' => 'Chưa thanh toán']);
        DB::table('chitietdonhang')->insert(['DonHangID' => 1, 'SanPhamID' => 9, 'BienTheID' => $variant,
            'TenSanPham' => 'Áo Dollie', 'MauSac' => 'Xanh', 'KichThuoc' => 'M', 'HinhAnh' => 'ao.png', 'SoLuong' => 1, 'GiaTaiThoiDiemMua' => 60000]);
        $payload = ['TenNguoiNhan' => 'Khách', 'SoDienThoaiNguoiNhan' => '0912345678', 'DiaChi' => 'Đường A',
            'ThanhPho' => 'Tỉnh Đồng Nai', 'items' => [['BienTheID' => $variant, 'SoLuong' => 1]], 'preview' => true];
        $url = route('admin.order.edit', 1);
        $this->withSession(['AdminNguoiDungID' => self::EMPLOYEE_ID, 'AdminVaiTro' => 'NhanVien'])->postJson($url, $payload)->assertForbidden();
        $this->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin']);
        $token = $this->postJson($url, $payload)->assertOk()->json('data.previewToken');
        DB::table('donhang')->where('DonHangID', 1)->update(['TrangThai' => 'DangGiao']);
        $this->postJson($url, array_replace($payload, ['preview' => false, 'previewToken' => $token]))->assertUnprocessable();
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 10, 'SoLuongTamGiu' => 1]);
    }

    public function test_order_statistics_count_all_orders_independently_of_filters(): void
    {
        $base = (array) DB::table('donhang')->where('DonHangID', 1)->first();
        unset($base['DonHangID'], $base['YeuCauDoiTraDangHieuLucID']);
        foreach ([
            ['MaDonHang' => 'DH002', 'LoaiDonHang' => 'MuaHang', 'PhuongThucThanhToan' => 'payos', 'TrangThaiThanhToan' => 'Chưa thanh toán'],
            ['MaDonHang' => 'DH003', 'LoaiDonHang' => 'DoiHang', 'PhuongThucThanhToan' => 'doihang'],
        ] as $order) {
            DB::table('donhang')->insert($order + $base);
        }

        $this->get(route('admin.order.index', ['payment_method' => 'cod', 'status' => 'cancelled']))
            ->assertOk()
            ->assertViewHas('statistics', ['total' => 3, 'cod' => 1, 'online' => 1, 'exchange' => 1, 'refunded' => 0])
            ->assertSee('Tổng đơn hàng')
            ->assertSee('Đơn thanh toán online');
        $exchange = $this->get(route('admin.order.index', ['status' => 'exchange']))->assertOk()->viewData('orders');
        $this->assertSame(['DH003'], $exchange->pluck('MaDonHang')->all());
    }

    public function test_return_statistics_count_all_active_requests_independently_of_filters(): void
    {
        $this->createRefund(['TrangThai' => 'DaDuyet']);
        $this->createRefund(['TrangThai' => 'DaHuy']);
        $this->createRefund(['LoaiYeuCau' => 'TraHang', 'TrangThai' => 'DaNhanHang', 'SoTienHoan' => 50000]);
        $this->createRefund(['LoaiYeuCau' => 'TraHang', 'TrangThai' => 'HoanThanh', 'SoTienHoan' => 120000, 'NgayHoanTat' => now()]);
        $this->createRefund(['LoaiYeuCau' => 'TraHang', 'TrangThai' => 'HoanThanh', 'SoTienHoan' => 30000]);

        $this->get(route('admin.refund.index', ['status' => 'completed', 'search' => 'không tìm thấy']))
            ->assertOk()
            ->assertViewHas('statistics', [
                'total' => 4,
                'exchange' => 1,
                'return' => 3,
                'refunded' => 120000,
            ])
            ->assertSee('Tổng yêu cầu')
            ->assertSee('Tổng tiền đã hoàn')
            ->assertSee('120.000đ');
    }

    public function test_detail_returns_order_customer_evidence_and_canceled_status(): void
    {
        $refund = $this->createRefund([
            'LoaiYeuCau' => 'TraHang',
            'SoTienHoan' => 120000,
            'TrangThai' => 'DaHuy',
            'AnhMinhChung' => '["refunds/anh.jpg"]',
            'VideoMinhChung' => 'refunds/video.mp4',
        ]);

        $this->getJson(route('admin.refund.show', $refund))
            ->assertOk()
            ->assertJsonPath('data.YeuCauDoiTraID', $refund->getKey())
            ->assertJsonPath('data.MaYeuCau', 'YC001')
            ->assertJsonPath('data.MaDonHang', 'DH001')
            ->assertJsonPath('data.TenKhachHang', 'Phạm Khách')
            ->assertJsonPath('data.LoaiYeuCauLabel', 'Trả hàng hoàn tiền')
            ->assertJsonPath('data.AnhMinhChung', '["refunds/anh.jpg"]')
            ->assertJsonPath('data.VideoMinhChung', 'refunds/video.mp4')
            ->assertJsonPath('data.TrangThai', 'DaHuy')
            ->assertJsonPath('data.CanProcess', false)
            ->assertJsonPath('data.CanReceive', false)
            ->assertJsonPath('data.ChiTiets', [])
            ->assertJsonPath('data.NguoiXuLyID', null)
            ->assertJsonPath('data.TenNguoiXuLy', '');
    }

    public function test_admin_can_process_pending_requests_and_must_explain_rejection(): void
    {
        $order = (array) DB::table('donhang')->first();
        foreach (YeuCauDoiTra::PENDING_STATUSES as $pending) {
            $refund = $this->createRefund(['TrangThai' => $pending, 'LoaiYeuCau' => 'TraHang']);
            $this->getJson(route('admin.refund.show', $refund))->assertJsonPath('data.CanProcess', true);

            $this->post(route('admin.refund.approve', $refund))
                ->assertRedirect(route('admin.refund.index'))
                ->assertSessionHas('success', 'Đã xác nhận yêu cầu đổi trả.');

            $refund->refresh();
            $this->assertSame('DaDuyet', $refund->TrangThai);
            $this->assertNull($refund->GhiChuXuLy);
            $this->assertSame(1, $refund->NguoiXuLyID);
            $this->assertNotNull($refund->NgayXuLy);
        }

        $refund = $this->createRefund(['TrangThai' => 'DangXuLy']);
        $url = route('admin.refund.reject', $refund);
        $this->postJson($url, ['GhiChuXuLy' => '   '])->assertUnprocessable()->assertJsonValidationErrors('GhiChuXuLy');
        $this->assertSame('DangXuLy', $refund->fresh()->TrangThai);

        $this->post($url, ['GhiChuXuLy' => 'Cần bổ sung minh chứng'])->assertRedirect(route('admin.refund.index'));
        $refund->refresh();
        $this->assertSame('TuChoi', $refund->TrangThai);
        $this->assertSame('Cần bổ sung minh chứng', $refund->GhiChuXuLy);
        $this->assertSame(1, $refund->NguoiXuLyID);
        $this->assertNotNull($refund->NgayXuLy);
        $this->assertSame($order, (array) DB::table('donhang')->first());
    }

    public function test_employee_can_manage_return_requests_and_record_a_refund(): void
    {
        $this->withSession(['AdminNguoiDungID' => self::EMPLOYEE_ID, 'AdminVaiTro' => 'NhanVien']);
        DB::table('donhang')->where('DonHangID', 1)->update(['TongTien' => 180000]);
        $variant = $this->exchangeProduct(9, 0);
        $refund = $this->createRefund();
        $line = $this->createLine($refund, ['BienTheID' => $variant, 'SanPhamID' => 9]);

        $this->get(route('admin.refund.index'))->assertOk()
            ->assertSee('href="' . route('admin.refund.index') . '"', false);
        $this->getJson(route('admin.refund.show', $refund))->assertOk()->assertJsonPath('data.CanConvert', true);
        $this->post(route('admin.refund.convert', $refund))->assertRedirect(route('admin.refund.index'));
        $this->post(route('admin.refund.receive', $refund), ['ChiTiets' => [$this->receipt($line, 1, 1, true)]])
            ->assertRedirect(route('admin.refund.index'));
        $this->getJson(route('admin.refund.show', $refund))->assertOk()->assertJsonPath('data.RefundQuote', 60000);
        $this->post(route('admin.refund.completeReturn', $refund), ['DaHoanTien' => 1, 'SoTienHoan' => 60000])
            ->assertRedirect(route('admin.refund.index'));
        $this->assertDatabaseHas('yeucaudoitra', [
            'YeuCauDoiTraID' => $refund->getKey(), 'LoaiYeuCau' => 'TraHang', 'TrangThai' => 'HoanThanh',
            'NguoiXuLyID' => self::EMPLOYEE_ID, 'SoTienHoan' => 60000,
        ]);
        $this->assertDatabaseHas('nhatkyhethong', ['HanhDong' => 'HoanTien', 'NguoiThaoTacID' => self::EMPLOYEE_ID]);

        $rejected = $this->createRefund();
        $this->post(route('admin.refund.reject', $rejected), ['GhiChuXuLy' => 'Minh chứng chưa đủ'])
            ->assertRedirect(route('admin.refund.index'));
        $this->assertDatabaseHas('yeucaudoitra', [
            'YeuCauDoiTraID' => $rejected->getKey(), 'TrangThai' => 'TuChoi', 'NguoiXuLyID' => self::EMPLOYEE_ID,
        ]);
    }

    public function test_employee_can_approve_an_exchange_and_create_its_replacement(): void
    {
        $this->withSession(['AdminNguoiDungID' => self::EMPLOYEE_ID, 'AdminVaiTro' => 'NhanVien']);
        $variant = $this->exchangeProduct(9, 3);
        $refund = $this->createRefund();
        $line = $this->createLine($refund, ['BienTheID' => $variant, 'SanPhamID' => 9]);

        $this->post(route('admin.refund.approve', $refund))->assertRedirect(route('admin.refund.index'));
        $this->assertSame(self::EMPLOYEE_ID, $refund->fresh()->NguoiXuLyID);
        $this->post(route('admin.refund.receive', $refund), ['ChiTiets' => [$this->receipt($line, 1)]])
            ->assertRedirect(route('admin.refund.index'));
        $orderUrl = route('admin.order.index', ['doi_hang' => $refund->getKey()]);
        $this->getJson(route('admin.refund.show', $refund))->assertOk()->assertJsonPath('data.ReplacementCreateUrl', $orderUrl);
        $this->get($orderUrl)->assertOk()->assertSee('id="createReplacementRequest"', false);
        $this->getJson(route('admin.order.replacementOptions'))->assertOk()->assertJsonPath('data.0.id', $refund->getKey());
        $replacement = $this->storeReplacement($refund, $variant)->assertCreated()->json('data.DonHangID');
        $this->assertDatabaseHas('donhang', [
            'DonHangID' => $replacement, 'YeuCauDoiTraID' => $refund->getKey(),
            'NguoiTaoDonID' => self::EMPLOYEE_ID, 'TongTien' => 0,
        ]);
        $this->assertDatabaseHas('nhatkyhethong', ['HanhDong' => 'TaoDonThayThe', 'NguoiThaoTacID' => self::EMPLOYEE_ID]);
    }

    public function test_refund_management_denies_customers_mismatched_roles_and_locked_employees(): void
    {
        $refund = $this->createRefund();
        DB::table('nguoidung')->where('NguoiDungID', self::EMPLOYEE_ID)->update(['TrangThai' => 'DaKhoa']);

        foreach ([[2, 'KhachHang'], [2, 'NhanVien'], [self::EMPLOYEE_ID, 'NhanVien']] as [$id, $role]) {
            $this->withSession(['AdminNguoiDungID' => $id, 'AdminVaiTro' => $role]);
            $this->get(route('admin.refund.index'))->assertForbidden();
            $this->getJson(route('admin.refund.show', $refund))->assertForbidden();
            $this->postJson(route('admin.refund.approve', $refund))->assertForbidden();
            $this->postJson(route('admin.refund.completeReturn', $refund))->assertForbidden();
            $this->getJson(route('admin.order.replacementOptions'))->assertForbidden();
            $this->storeReplacement($refund, 1)->assertForbidden();
        }

        $this->assertSame(YeuCauDoiTra::STATUS_PENDING, $refund->fresh()->TrangThai);
    }

    public function test_admin_cannot_process_canceled_or_previously_processed_requests(): void
    {
        foreach (['DaHuy', 'DaDuyet', 'TuChoi'] as $status) {
            $refund = $this->createRefund(['TrangThai' => $status, 'GhiChuXuLy' => 'Ghi chú cũ']);
            $this->postJson(route('admin.refund.approve', $refund))->assertUnprocessable();
            $this->postJson(route('admin.refund.reject', $refund), ['GhiChuXuLy' => 'Ghi chú mới'])->assertUnprocessable();
            $this->assertSame($status, $refund->fresh()->TrangThai);
            $this->assertSame('Ghi chú cũ', $refund->fresh()->GhiChuXuLy);
        }

        $this->getJson(route('admin.refund.show', 99))->assertNotFound();
        $this->postJson(route('admin.refund.approve', 99))->assertNotFound();
    }

    public function test_legacy_pending_requests_can_be_canceled_by_the_customer(): void
    {
        $this->withSession(['NguoiDungID' => 2]);

        foreach (['DangXuLy', 'Chờ xử lý'] as $status) {
            $refund = $this->createRefund(['TrangThai' => $status, 'LoaiYeuCau' => 'TraHang']);
            $this->delete(route('refund.cancel', $refund))->assertRedirect(route('refund.index'));
            $this->assertSame('DaHuy', $refund->fresh()->TrangThai);
            $this->postJson(route('admin.refund.approve', $refund))->assertUnprocessable();

            $code = sprintf('YC%03d', $refund->getKey());
            $results = $this->get(route('admin.refund.index', ['status' => 'canceled', 'search' => $code]))
                ->assertOk()->assertViewHas('status', 'all')->viewData('refunds');
            $this->assertSame(0, $results->total());
        }

        $this->get(route('refund.index'))->assertOk()
            ->assertViewHas('requests', fn ($requests) => $requests->pluck('TrangThai')->all() === ['DaHuy', 'DaHuy']);
    }

    public function test_refund_receipt_restocks_once_and_preserves_approval_order_and_held_stock(): void
    {
        $order = (array) DB::table('donhang')->first();
        $variantId = $this->createVariant();
        DB::table('sanpham')->insert(['SanPhamID' => 9, 'TenSanPham' => 'Áo Dollie', 'TrangThai' => 'HoatDong', 'DaBan' => 7]);
        $refund = $this->createRefund(['LoaiYeuCau' => 'TraHang']);
        $first = $this->createLine($refund, ['SanPhamID' => 9, 'BienTheID' => $variantId]);
        $second = $this->createLine($refund);
        $url = route('admin.refund.receive', $refund);
        $payload = ['ChiTiets' => [$this->receipt($first, 1, 1, true), $this->receipt($second, 0)]];

        $this->postJson($url, $payload)->assertUnprocessable();
        $this->post(route('admin.refund.approve', $refund))->assertRedirect();
        $approved = $refund->fresh();
        $this->getJson(route('admin.refund.show', $refund))->assertOk()
            ->assertJsonPath('data.CanReceive', true)
            ->assertJsonPath('data.ChiTiets.0.TenSanPham', 'Áo Dollie')
            ->assertJsonPath('data.ChiTiets.0.SoLuongDaMua', 3)
            ->assertJsonPath('data.ChiTiets.0.SoLuongDoiTra', 2)
            ->assertJsonPath('data.ChiTiets.0.GiaTaiThoiDiemMua', 60000);

        $this->withSession(['NguoiDungID' => 2])->get(route('refund.show', $refund))
            ->assertOk()->assertSee('Đã xác nhận')->assertDontSee('hướng dẫn gửi sản phẩm đổi trả về cửa hàng');

        $this->post($url, $payload)->assertRedirect(route('admin.refund.index'));
        $refund->refresh();
        $this->assertSame('DaNhanHang', $refund->TrangThai);
        $this->assertSame($approved->NgayXuLy, $refund->NgayXuLy);
        $this->assertSame($approved->NguoiXuLyID, $refund->NguoiXuLyID);
        $this->assertSame($approved->GhiChuXuLy, $refund->GhiChuXuLy);
        $this->assertNull($refund->NgayHoanTat);
        $this->assertNull($refund->SoTienHoan);
        $this->assertDatabaseHas('chitietyeucaudoitra', [
            'ChiTietYeuCauDoiTraID' => $first, 'SoLuongDaNhan' => 1, 'SoLuongNhapLai' => 1,
            'SoTienHoan' => null, 'GhiChu' => 'Đã kiểm tra hàng',
        ]);
        $this->assertDatabaseHas('chitietyeucaudoitra', ['ChiTietYeuCauDoiTraID' => $second, 'SoLuongDaNhan' => 0]);
        $this->assertSame($order, (array) DB::table('donhang')->first());
        $this->assertDatabaseCount('donhang', 1);

        $this->postJson($url, $payload)->assertUnprocessable();
        $this->postJson(route('admin.refund.approve', $refund))->assertUnprocessable();
        $this->getJson(route('admin.refund.show', $refund))->assertOk()
            ->assertJsonPath('data.ChiTiets.0.SoLuongDaNhan', 1)
            ->assertJsonPath('data.ChiTiets.0.SoTienHoan', null);
        $this->get(route('refund.show', $refund))->assertOk()->assertSee('Đã nhận hàng trả về');
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variantId, 'SoLuong' => 19, 'SoLuongTamGiu' => 2, 'GiaVon' => 45000]);
        $this->assertDatabaseHas('sanpham', ['SanPhamID' => 9, 'DaBan' => 7]);
        $this->assertDatabaseCount('nhatkyhethong', 1);
        $this->assertDatabaseHas('nhatkyhethong', [
            'PhanHe' => 'DoiTra', 'HanhDong' => 'DaNhanHang', 'DoiTuong' => 'YC001', 'NguoiThaoTacID' => 1,
            'MoTa' => "Đã nhận 1 sản phẩm, nhập lại kho 1 sản phẩm. Biến thể #$variantId: 18 → 19.",
        ]);
    }

    public function test_receipt_rejects_invalid_quantities_foreign_lines_and_missing_lines_atomically(): void
    {
        $refund = $this->createRefund(['TrangThai' => 'Đã duyệt']);
        $first = $this->createLine($refund);
        $second = $this->createLine($refund);
        $foreign = $this->createLine($this->createRefund(['TrangThai' => 'DaDuyet']));
        $valid = $this->receipt($first, 1);
        $url = route('admin.refund.receive', $refund);

        foreach ([
            [[$this->receipt($first, 0), $this->receipt($second, 0)], 'ChiTiets'],
            [[$valid, $this->receipt($second, -1)], 'ChiTiets.1.SoLuongDaNhan'],
            [[$valid, $this->receipt($second, 3)], 'ChiTiets.1.SoLuongDaNhan'],
            [[$valid, $this->receipt($second, 1, -1)], 'ChiTiets.1.SoLuongNhapLai'],
            [[$valid, $this->receipt($second, 1, 2, true)], 'ChiTiets.1.SoLuongNhapLai'],
            [[$valid, $this->receipt($second, 1, 1, false)], 'ChiTiets.1.SoLuongNhapLai'],
            [[$valid, $this->receipt($foreign, 1)], 'ChiTiets'],
            [[$valid, $valid], 'ChiTiets.1.ChiTietYeuCauDoiTraID'],
            [[$valid], 'ChiTiets'],
        ] as [$lines, $error]) {
            $this->postJson($url, ['ChiTiets' => $lines])->assertUnprocessable()->assertJsonValidationErrors($error);
            $this->assertSame('Đã duyệt', $refund->fresh()->TrangThai);
            $this->assertSame(0, (int) DB::table('chitietyeucaudoitra')->sum('SoLuongDaNhan'));
        }

        $this->withSession(['AdminNguoiDungID' => 2, 'AdminVaiTro' => 'KhachHang'])
            ->postJson($url, ['ChiTiets' => [$valid, $this->receipt($second, 0)]])->assertForbidden();
        $this->assertSame(0, (int) DB::table('chitietyeucaudoitra')->sum('SoLuongDaNhan'));
    }

    public function test_exchange_preparation_reads_exact_variants_and_combines_quantities(): void
    {
        DB::table('bienthe')->insert([
            ['BienTheID' => 1, 'SanPhamID' => 9, 'MaSKU' => 'XANH-M', 'MauSac' => 'Xanh', 'KichThuoc' => 'M', 'SoLuong' => 5, 'SoLuongTamGiu' => 3],
            ['BienTheID' => 2, 'SanPhamID' => 9, 'MaSKU' => 'DO-M', 'MauSac' => 'Đỏ', 'KichThuoc' => 'M', 'SoLuong' => 99, 'SoLuongTamGiu' => 0],
        ]);
        $refund = $this->createRefund(['TrangThai' => 'Đã duyệt']);
        $first = $this->createLine($refund, ['SanPhamID' => 9, 'BienTheID' => 1]);
        $second = $this->createLine($refund, ['SanPhamID' => 9, 'BienTheID' => 1]);
        $legacy = $this->createLine($refund, ['SanPhamID' => 9]);
        $mismatched = $this->createLine($refund, ['SanPhamID' => 10, 'BienTheID' => 2]);
        $this->post(route('admin.refund.receive', $refund), ['ChiTiets' => [
            $this->receipt($first, 2, 1, true), $this->receipt($second, 2),
            $this->receipt($legacy, 2), $this->receipt($mismatched, 1),
        ]])->assertRedirect(route('admin.refund.index'));
        $this->getJson(route('admin.refund.show', $refund))->assertOk()
            ->assertJsonPath('data.TrangThaiChuan', 'DaNhanHang')
            ->assertJsonPath('data.CanReceive', false)
            ->assertJsonPath('data.ChiTiets.0.TonKhoDoiHang.MaSKU', 'XANH-M')
            ->assertJsonPath('data.ChiTiets.0.TonKhoDoiHang.TonKhaDung', 3)
            ->assertJsonPath('data.ChiTiets.0.TonKhoDoiHang.SoLuongCanDoi', 4)
            ->assertJsonPath('data.ChiTiets.0.TonKhoDoiHang.DuTon', false)
            ->assertJsonPath('data.CanConvert', true)
            ->assertJsonPath('data.ChiTiets.1.TonKhoDoiHang.MaSKU', 'XANH-M')
            ->assertJsonPath('data.ChiTiets.2.TonKhoDoiHang', null)
            ->assertJsonPath('data.ChiTiets.3.TonKhoDoiHang', null);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => 1, 'SoLuong' => 6, 'SoLuongTamGiu' => 3]);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => 2, 'SoLuong' => 99, 'SoLuongTamGiu' => 0]);
        DB::table('bienthe')->where('BienTheID', 1)->update(['SoLuongTamGiu' => 2]);
        $this->getJson(route('admin.refund.show', $refund))->assertOk()
            ->assertJsonPath('data.ChiTiets.0.TonKhoDoiHang.TonKhaDung', 4)
            ->assertJsonPath('data.ChiTiets.0.TonKhoDoiHang.DuTon', true)
            ->assertJsonPath('data.CanConvert', false);
    }

    public function test_receipt_with_zero_restock_keeps_stock_and_existing_refund_amount(): void
    {
        $variantId = $this->createVariant();
        $refund = $this->createRefund(['TrangThai' => 'DaDuyet', 'LoaiYeuCau' => 'TraHang', 'SoTienHoan' => 12000]);
        $line = $this->createLine($refund, ['SanPhamID' => 9, 'BienTheID' => $variantId]);
        DB::table('chitietyeucaudoitra')->where('ChiTietYeuCauDoiTraID', $line)->update(['SoTienHoan' => 12000]);

        $this->post(route('admin.refund.receive', $refund), ['ChiTiets' => [$this->receipt($line, 1)]])
            ->assertRedirect(route('admin.refund.index'));

        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variantId, 'SoLuong' => 18, 'SoLuongTamGiu' => 2]);
        $this->assertDatabaseHas('yeucaudoitra', ['YeuCauDoiTraID' => $refund->getKey(), 'TrangThai' => 'DaNhanHang', 'SoTienHoan' => 12000]);
        $this->assertDatabaseHas('chitietyeucaudoitra', [
            'ChiTietYeuCauDoiTraID' => $line, 'SoLuongDaNhan' => 1, 'SoLuongNhapLai' => 0, 'SoTienHoan' => 12000,
        ]);
        $this->assertDatabaseHas('nhatkyhethong', ['MoTa' => 'Đã nhận 1 sản phẩm, nhập lại kho 0 sản phẩm.']);
    }

    public function test_exchange_receipt_aggregates_restock_by_exact_variant_across_multiple_products(): void
    {
        $firstVariant = $this->createVariant();
        $secondVariant = $this->createVariant(['SanPhamID' => 10, 'SoLuong' => 8, 'SoLuongTamGiu' => 1]);
        $untouchedVariant = $this->createVariant(['SanPhamID' => 10, 'SoLuong' => 30, 'MaSKU' => 'DO-M', 'MauSac' => 'Đỏ']);
        $refund = $this->createRefund(['TrangThai' => 'DaDuyet']);
        $first = $this->createLine($refund, ['SanPhamID' => 9, 'BienTheID' => $firstVariant]);
        $second = $this->createLine($refund, ['SanPhamID' => 10, 'BienTheID' => $secondVariant]);
        $third = $this->createLine($refund, ['SanPhamID' => 9, 'BienTheID' => $firstVariant]);

        $this->post(route('admin.refund.receive', $refund), ['ChiTiets' => [
            $this->receipt($second, 2, 2, true), $this->receipt($first, 1, 1, true), $this->receipt($third, 2, 1, true),
        ]])->assertRedirect(route('admin.refund.index'));

        $this->assertDatabaseHas('bienthe', ['BienTheID' => $firstVariant, 'SoLuong' => 20, 'SoLuongTamGiu' => 2]);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $secondVariant, 'SoLuong' => 10, 'SoLuongTamGiu' => 1]);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $untouchedVariant, 'SoLuong' => 30, 'SoLuongTamGiu' => 2]);
        $this->assertDatabaseHas('nhatkyhethong', [
            'MoTa' => "Đã nhận 5 sản phẩm, nhập lại kho 4 sản phẩm. Biến thể #$firstVariant: 18 → 20; Biến thể #$secondVariant: 8 → 10.",
        ]);
    }

    public function test_restock_rejects_missing_or_inconsistent_variant_without_fallback(): void
    {
        $variantId = $this->createVariant();
        $otherVariant = $this->createVariant(['SanPhamID' => 10]);
        foreach ([null, 999, $otherVariant] as $missingVariant) {
            $refund = $this->createRefund(['TrangThai' => 'DaDuyet']);
            $validLine = $this->createLine($refund, ['SanPhamID' => 9, 'BienTheID' => $variantId]);
            $invalidLine = $this->createLine($refund, ['SanPhamID' => 9, 'BienTheID' => $missingVariant]);

            $this->postJson(route('admin.refund.receive', $refund), ['ChiTiets' => [
                $this->receipt($validLine, 1, 1, true), $this->receipt($invalidLine, 1, 1, true),
            ]])->assertUnprocessable()->assertJsonValidationErrors('ChiTiets.1.SoLuongNhapLai');

            $this->assertSame('DaDuyet', $refund->fresh()->TrangThai);
            $this->assertSame(0, (int) $refund->chiTiets()->sum('SoLuongDaNhan'));
            $this->assertDatabaseHas('bienthe', ['BienTheID' => $variantId, 'SoLuong' => 18]);
            $this->assertDatabaseHas('bienthe', ['BienTheID' => $otherVariant, 'SoLuong' => 18]);
            $this->assertDatabaseCount('nhatkyhethong', 0);
        }
    }

    public function test_failed_receipt_log_rolls_back_stock_status_and_details(): void
    {
        $variantId = $this->createVariant();
        $refund = $this->createRefund(['TrangThai' => 'DaDuyet']);
        $line = $this->createLine($refund, ['SanPhamID' => 9, 'BienTheID' => $variantId]);
        DB::unprepared("CREATE TRIGGER reject_receipt_log BEFORE INSERT ON nhatkyhethong
            BEGIN SELECT RAISE(ABORT, 'forced receipt log failure'); END");

        $this->withoutExceptionHandling();
        try {
            $this->post(route('admin.refund.receive', $refund), ['ChiTiets' => [$this->receipt($line, 1, 1, true)]]);
            $this->fail('Expected the receipt log insert to fail.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('forced receipt log failure', $e->getMessage());
        }

        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variantId, 'SoLuong' => 18, 'SoLuongTamGiu' => 2]);
        $this->assertSame('DaDuyet', $refund->fresh()->TrangThai);
        $this->assertDatabaseHas('chitietyeucaudoitra', ['ChiTietYeuCauDoiTraID' => $line, 'SoLuongDaNhan' => 0, 'SoLuongNhapLai' => 0]);
        $this->assertDatabaseCount('nhatkyhethong', 0);
    }

    public function test_receipt_cannot_change_canceled_rejected_or_completed_requests(): void
    {
        $variantId = $this->createVariant();
        foreach (['DaHuy', 'TuChoi', 'DaNhanHang', 'HoanThanh'] as $status) {
            $refund = $this->createRefund(['TrangThai' => $status]);
            $line = $this->createLine($refund, ['SanPhamID' => 9, 'BienTheID' => $variantId]);
            $this->postJson(route('admin.refund.receive', $refund), ['ChiTiets' => [$this->receipt($line, 1, 1, true)]])
                ->assertUnprocessable();
            $this->assertSame($status, $refund->fresh()->TrangThai);
        }
        $this->assertSame(0, (int) DB::table('chitietyeucaudoitra')->sum('SoLuongDaNhan'));
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variantId, 'SoLuong' => 18]);
        $this->assertDatabaseCount('nhatkyhethong', 0);
    }

    public function test_legacy_requests_and_mixed_status_values_remain_visible(): void
    {
        $legacy = $this->createRefund(['TrangThai' => 'Đã duyệt']);
        $other = $this->createRefund(['TrangThai' => 'DaDuyet']);
        $otherLine = $this->createLine($other);
        $this->createRefund(['TrangThai' => 'Đã nhận hàng']);
        $this->createRefund(['TrangThai' => 'Hoàn thành', 'NgayHoanTat' => now()]);
        $this->get(route('admin.refund.index', ['status' => 'approved']))->assertOk()
            ->assertSee('Đã xác nhận (2)')->assertSee('Đã nhận hàng trả về (1)')->assertSee('Hoàn thành (1)')
            ->assertSee('Chưa có chi tiết')->assertSee('Áo Dollie');
        $this->getJson(route('admin.refund.show', $legacy))->assertOk()
            ->assertJsonPath('data.TrangThaiChuan', 'DaDuyet')->assertJsonPath('data.CanReceive', false)
            ->assertJsonPath('data.ChiTiets', []);
        $this->postJson(route('admin.refund.receive', $legacy), ['ChiTiets' => [$this->receipt($otherLine, 1)]])
            ->assertUnprocessable()->assertJsonValidationErrors('ChiTiets');
        $this->assertDatabaseCount('chitietyeucaudoitra', 1);
    }

    public function test_overview_counts_all_pending_statuses(): void
    {
        DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', 'max');
        foreach (YeuCauDoiTra::PENDING_STATUSES as $pending) {
            $this->createRefund(['TrangThai' => $pending]);
        }
        $this->createRefund(['TrangThai' => 'DaHuy']);

        $this->get(route('admin.overview'))
            ->assertOk()
            ->assertSee('Đổi trả chờ xử lý')
            ->assertViewHas('thongKe', fn (array $thongKe) => $thongKe['hoanTienChoXuLy'] === 3);
    }

    public function test_overview_revenue_excludes_shipping_and_completed_refunds(): void
    {
        DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', 'max');
        $base = (array) DB::table('donhang')->where('DonHangID', 1)->first();
        unset($base['DonHangID'], $base['YeuCauDoiTraDangHieuLucID']);
        DB::table('donhang')->delete();
        $paid = ['TrangThai' => 'HoanThanh', 'TrangThaiThanhToan' => 'DaThanhToan', 'LoaiDonHang' => 'MuaHang', 'NgayTao' => now()];
        // Tiền hàng 200.000, giảm 20.000, ship 35.000.
        DB::table('donhang')->insert(['MaDonHang' => 'DH101', 'TongTien' => 215000, 'SoTienGiam' => 20000, 'PhiVanChuyen' => 35000] + $paid + $base);
        DB::table('donhang')->insert(['MaDonHang' => 'DH102', 'TongTien' => 100000, 'SoTienGiam' => 0, 'PhiVanChuyen' => 0] + $paid + $base);
        // Đơn chưa hoàn thành không ảnh hưởng doanh thu lẫn phần phí ship được trừ.
        DB::table('donhang')->insert(['MaDonHang' => 'DH103', 'TongTien' => 335000, 'PhiVanChuyen' => 35000, 'TrangThai' => 'DangGiao'] + $paid + $base);
        $this->createRefund(['LoaiYeuCau' => 'TraHang', 'TrangThai' => 'HoanThanh', 'SoTienHoan' => 50000, 'NgayHoanTat' => now()]);

        $this->get(route('admin.overview'))->assertOk()
            ->assertViewHas('thongKe', fn (array $stats) => $stats['doanhThu'] === 230000);
    }

    public function test_stock_shortage_converts_and_approves_the_same_request_after_rechecking_stock(): void
    {
        $variant = $this->exchangeProduct(9, 2);
        DB::table('bienthe')->where('BienTheID', $variant)->update(['SoLuongTamGiu' => 1]);
        $refund = $this->createRefund(['AnhMinhChung' => '["proof.jpg"]']);
        $line = $this->createLine($refund, ['BienTheID' => $variant, 'SanPhamID' => 9]);
        $url = route('admin.refund.convert', $refund);
        $note = 'Chuyển sang hoàn tiền do không đủ tồn kho để đổi hàng.';

        $this->getJson(route('admin.refund.show', $refund))->assertOk()
            ->assertJsonPath('data.ChiTiets.0.TonKhoChapThuan.TonKhaDung', 1)
            ->assertJsonPath('data.ChiTiets.0.TonKhoChapThuan.DuTon', false)
            ->assertJsonPath('data.CanConvert', true)->assertJsonPath('data.CanApprove', false);
        $this->postJson(route('admin.refund.approve', $refund), ['DongYPhuongAnKhac' => 1, 'GhiChuXuLy' => 'Đổi khác'])
            ->assertUnprocessable();

        DB::table('bienthe')->where('BienTheID', $variant)->update(['SoLuongTamGiu' => 0]);
        $this->postJson($url)->assertUnprocessable();
        $this->getJson(route('admin.refund.show', $refund))->assertOk()
            ->assertJsonPath('data.CanConvert', false)->assertJsonPath('data.CanApprove', true);
        $this->assertSame('DoiHang', $refund->fresh()->LoaiYeuCau);

        DB::table('bienthe')->where('BienTheID', $variant)->update(['SoLuongTamGiu' => 1]);
        $this->post($url)->assertRedirect(route('admin.refund.index'));
        $this->postJson($url)->assertUnprocessable();
        $this->assertDatabaseHas('yeucaudoitra', [
            'YeuCauDoiTraID' => $refund->getKey(), 'DonHangID' => 1, 'TrangThai' => 'DaDuyet', 'LoaiYeuCau' => 'TraHang',
            'AnhMinhChung' => '["proof.jpg"]', 'GhiChuXuLy' => $note, 'NguoiXuLyID' => 1, 'SoTienHoan' => null,
        ]);
        $this->assertNotNull($refund->fresh()->NgayXuLy);
        $this->assertDatabaseHas('chitietyeucaudoitra', ['ChiTietYeuCauDoiTraID' => $line, 'SoLuongDoiTra' => 2]);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 2, 'SoLuongTamGiu' => 1]);
        $this->assertDatabaseCount('yeucaudoitra', 1);
        $this->assertDatabaseCount('nhatkyhethong', 1);
        $this->assertDatabaseHas('nhatkyhethong', ['HanhDong' => 'ChuyenTraHang', 'MoTa' => $note, 'NguoiThaoTacID' => 1]);
        $this->withSession(['NguoiDungID' => 2])->get(route('refund.show', $refund))->assertOk()
            ->assertSee('Trả hàng hoàn tiền')->assertSee($note);
    }

    public function test_converted_exchange_can_be_received_and_refunded_on_the_legacy_order_schema(): void
    {
        Schema::table('donhang', function (Blueprint $table): void {
            $table->dropUnique('donhang_doihang_hieuluc_unique');
            $table->dropIndex('donhang_yeucaudoitra_idx');
            $table->dropForeign(['YeuCauDoiTraID']);
        });
        Schema::table('donhang', fn (Blueprint $table) => $table->dropColumn('YeuCauDoiTraDangHieuLucID'));
        Schema::table('donhang', fn (Blueprint $table) => $table->dropColumn(['LoaiDonHang', 'YeuCauDoiTraID']));

        DB::table('donhang')->where('DonHangID', 1)->update(['TongTien' => 180000]);
        $variant = $this->exchangeProduct(9, 0);
        $refund = $this->createRefund();
        $line = $this->createLine($refund, ['BienTheID' => $variant, 'SanPhamID' => 9]);
        $this->getJson(route('admin.refund.show', $refund))->assertOk()->assertJsonPath('data.CanConvert', true);
        $this->post(route('admin.refund.convert', $refund))
            ->assertRedirect(route('admin.refund.index'));

        $this->assertDatabaseHas('yeucaudoitra', [
            'YeuCauDoiTraID' => $refund->getKey(), 'LoaiYeuCau' => 'TraHang',
            'TrangThai' => 'DaDuyet', 'SoTienHoan' => null,
        ]);
        $this->post(route('admin.refund.receive', $refund), ['ChiTiets' => [$this->receipt($line, 1, 1, true)]])
            ->assertRedirect(route('admin.refund.index'));
        $this->getJson(route('admin.refund.show', $refund))->assertOk()
            ->assertJsonPath('data.CanCompleteReturn', true)->assertJsonPath('data.RefundQuote', 60000);
        $this->post(route('admin.refund.completeReturn', $refund), ['DaHoanTien' => 1, 'SoTienHoan' => 60000])
            ->assertRedirect(route('admin.refund.index'));
        $this->assertDatabaseHas('yeucaudoitra', ['YeuCauDoiTraID' => $refund->getKey(), 'TrangThai' => 'HoanThanh', 'SoTienHoan' => 60000]);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 1]);
        $this->assertDatabaseCount('donhang', 1);
    }

    public function test_same_variant_replacement_reserves_once_cancels_and_keeps_sales_count_on_receipt(): void
    {
        DB::table('donhang')->where('DonHangID', 1)->update(['TongTien' => 180000]);
        $variant = $this->exchangeProduct(9, 2);
        $refund = $this->createRefund();
        $line = $this->createLine($refund, ['BienTheID' => $variant, 'SanPhamID' => 9]);
        $this->post(route('admin.refund.approve', $refund))->assertRedirect(route('admin.refund.index'));
        $this->post(route('admin.refund.receive', $refund), ['ChiTiets' => [$this->receipt($line, 1, 1, true)]])
            ->assertRedirect(route('admin.refund.index'));

        DB::table('bienthe')->where('BienTheID', $variant)->update(['SoLuongTamGiu' => 3]);
        $this->storeReplacement($refund, $variant)->assertUnprocessable();
        DB::table('bienthe')->where('BienTheID', $variant)->update(['SoLuongTamGiu' => 0]);
        $created = $this->storeReplacement($refund, $variant)->assertCreated()->json('data.DonHangID');
        $this->storeReplacement($refund, $variant)->assertUnprocessable();
        $this->postJson(route('admin.refund.convert', $refund))->assertUnprocessable();
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 3, 'SoLuongTamGiu' => 1]);
        // Xác nhận đơn đổi chỉ giữ hàng, chưa trừ kho.
        $this->orderStatus($created, 'DaXacNhan');
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 3, 'SoLuongTamGiu' => 1]);
        $this->orderStatus($created, 'DaHuy');
        $this->assertSame('DaNhanHang', $refund->fresh()->TrangThai);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 3, 'SoLuongTamGiu' => 0]);

        $pendingReplacement = $this->storeReplacement($refund, $variant)->assertCreated()->json('data.DonHangID');
        $this->orderStatus($pendingReplacement, 'DaHuy');
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 3, 'SoLuongTamGiu' => 0]);
        $replacement = $this->storeReplacement($refund, $variant)->assertCreated()->json('data.DonHangID');
        $this->assertDatabaseHas('donhang', ['DonHangID' => $replacement, 'TongTien' => 0, 'PhiVanChuyen' => 0, 'LoaiDonHang' => 'DoiHang',
            'TrangThaiThanhToan' => 'KhongPhatSinh', 'DiaChiNhanHang' => 'Địa chỉ giao hàng']);
        // Đơn đổi trừ kho một lần khi bắt đầu giao, giống đơn COD.
        foreach (['DaXacNhan' => [3, 1], 'DangGiao' => [2, 0], 'DaGiao' => [2, 0]] as $status => [$stock, $held]) {
            $this->orderStatus($replacement, $status);
            $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => $stock, 'SoLuongTamGiu' => $held]);
        }
        $this->withSession(['NguoiDungID' => 2])->post(route('order.receive', $replacement))->assertRedirect(route('order.index'));
        $this->post(route('order.receive', $replacement))->assertRedirect(route('order.index'));
        $this->assertSame('HoanThanh', $refund->fresh()->TrangThai);
        $this->postJson(route('admin.refund.convert', $refund))->assertUnprocessable();
        $this->assertNotNull($refund->fresh()->NgayHoanTat);
        $this->assertDatabaseHas('sanpham', ['SanPhamID' => 9, 'DaBan' => 3]);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 2, 'SoLuongTamGiu' => 0]);
        $this->assertSame(3, (int) \App\Services\NetSales::byVariant()->where('BienTheID', $variant)->first()->SoLuongDaBan);
        $this->get(route('admin.overview'))->assertOk()->assertViewHas('thongKe', fn ($stats) => $stats['doanhThu'] === 180000);
    }

    public function test_admin_cod_purchase_keeps_original_pricing_and_reservation_rules(): void
    {
        $variant = $this->exchangeProduct(9, 4, 0);
        $id = $this->postJson(route('admin.order.store'), [
            'NguoiDungID' => 2, 'TenNguoiNhan' => 'Phạm Khách', 'SoDienThoaiNguoiNhan' => '0900000000',
            'DiaChi' => 'Địa chỉ giao hàng', 'ThanhPho' => 'Tỉnh Đồng Nai',
            'items' => [['BienTheID' => $variant, 'SoLuong' => 1]],
        ])->assertCreated()->assertJsonPath('data.total', 95000)->json('data.DonHangID');
        $this->getJson(route('admin.order.show', $id))->assertOk()
            ->assertJsonPath('data.items.0.ThanhTien', 60000)
            ->assertJsonPath('data.subtotal', 60000)
            ->assertJsonPath('data.shippingFee', 35000)
            ->assertJsonPath('data.actions', ['DaXacNhan', 'DaHuy']);
        $this->assertDatabaseHas('donhang', ['DonHangID' => $id, 'LoaiDonHang' => 'MuaHang',
            'YeuCauDoiTraID' => null, 'PhuongThucThanhToan' => 'cod', 'TongTien' => 95000, 'PhiVanChuyen' => 35000]);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 4, 'SoLuongTamGiu' => 1]);
        $this->orderStatus($id, 'DaXacNhan');
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 4, 'SoLuongTamGiu' => 1]);
        $this->orderStatus($id, 'DangGiao');
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 3, 'SoLuongTamGiu' => 0]);
    }

    public function test_replacement_rejects_different_products_and_quantities_and_completes_for_exact_variants(): void
    {
        DB::table('donhang')->where('DonHangID', 1)->update(['TongTien' => 360000]);
        $original = $this->exchangeProduct(9, 2);
        $second = $this->exchangeProduct(10, 2);
        $alternate = $this->exchangeProduct(11, 5, 0);
        $differentColor = $this->createVariant(['SanPhamID' => 9, 'MauSac' => 'Đỏ']);
        $refund = $this->createRefund();
        $first = $this->createLine($refund, ['BienTheID' => $original, 'SanPhamID' => 9]);
        $other = $this->createLine($refund, ['BienTheID' => $second, 'SanPhamID' => 10]);
        $this->post(route('admin.refund.approve', $refund))
            ->assertRedirect(route('admin.refund.index'));
        $this->post(route('admin.refund.receive', $refund), ['ChiTiets' => [$this->receipt($first, 1), $this->receipt($other, 1)]])
            ->assertRedirect(route('admin.refund.index'));
        $this->getJson(route('admin.order.replacementOptions'))->assertOk()
            ->assertJsonPath('data.0.items.0.id', $original)->assertJsonPath('data.0.items.1.id', $second);
        $this->storeReplacement($refund, $alternate, 2)->assertUnprocessable();
        $this->storeReplacement($refund, $original, 2)->assertUnprocessable();
        $payload = ['LoaiDonHang' => 'DoiHang', 'YeuCauDoiTraID' => $refund->getKey(), 'items' => [
            ['BienTheID' => $differentColor, 'SoLuong' => 1], ['BienTheID' => $second, 'SoLuong' => 1],
        ]];
        $this->postJson(route('admin.order.store'), $payload + ['DongYThayThe' => 1])->assertUnprocessable();
        $this->assertDatabaseCount('donhang', 1);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $differentColor, 'SoLuong' => 18, 'SoLuongTamGiu' => 2]);
        $payload['items'][0]['BienTheID'] = $original;
        $replacement = $this->postJson(route('admin.order.store'), $payload)->assertCreated()->json('data.DonHangID');
        $this->orderStatus($replacement, 'DaXacNhan');
        // Đơn đổi cũ đã trừ kho lúc xác nhận (không có dấu mốc giữ hàng) thì khi giao không trừ thêm lần nữa.
        DB::table('lichsudonhang')->where('DonHangID', $replacement)
            ->where('TrangThaiMoi', \App\Services\StockService::HELD_UNTIL_SHIPPING)->delete();
        DB::table('bienthe')->whereIn('BienTheID', [$original, $second])->update(['SoLuong' => 1, 'SoLuongTamGiu' => 0]);
        foreach (['DangGiao', 'DaGiao'] as $status) {
            $this->orderStatus($replacement, $status);
        }
        DB::table('lichsudonhang')->where('DonHangID', $replacement)->where('TrangThaiMoi', 'DaGiao')->update(['NgayCapNhat' => now()->subDays(8)]);
        $service = app(\App\Services\OrderStatusService::class);
        $this->assertSame(1, $service->autoCompleteDeliveredOrders());
        $this->assertSame(0, $service->autoCompleteDeliveredOrders());
        $this->assertSame('HoanThanh', $refund->fresh()->TrangThai);
        $this->assertSame([3, 3, 0], DB::table('sanpham')->orderBy('SanPhamID')->pluck('DaBan')->map(fn ($v) => (int) $v)->all());
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $alternate, 'SoLuong' => 5, 'SoLuongTamGiu' => 0]);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $original, 'SoLuong' => 1, 'SoLuongTamGiu' => 0]);
    }

    public function test_received_exchange_can_be_converted_and_partial_refund_keeps_sales_and_revenue_once(): void
    {
        DB::table('donhang')->where('DonHangID', 1)->update(['TongTien' => 183000, 'SoTienGiam' => 17000]);
        $variant = $this->exchangeProduct(9, 0);
        $second = $this->exchangeProduct(10, 0);
        $refund = $this->createRefund(['TrangThai' => 'DaDuyet']);
        $first = $this->createLine($refund, ['BienTheID' => $variant, 'SanPhamID' => 9, 'SoLuong' => 2, 'GiaTaiThoiDiemMua' => 60000]);
        $other = $this->createLine($refund, ['BienTheID' => $second, 'SanPhamID' => 10, 'SoLuong' => 1, 'GiaTaiThoiDiemMua' => 80000]);
        $this->post(route('admin.refund.receive', $refund), ['ChiTiets' => [$this->receipt($first, 1, 1, true), $this->receipt($other, 0)]])
            ->assertRedirect(route('admin.refund.index'));
        $replacement = $this->storeReplacement($refund, $variant)->assertCreated()->json('data.DonHangID');
        $this->getJson(route('admin.refund.show', $refund))->assertOk()->assertJsonPath('data.CanConvert', false);
        $this->postJson(route('admin.refund.convert', $refund))->assertUnprocessable();
        $this->orderStatus($replacement, 'DaHuy');
        DB::table('bienthe')->where('BienTheID', $variant)->update(['SoLuongTamGiu' => 1]);
        $this->getJson(route('admin.refund.show', $refund))->assertOk()
            ->assertJsonPath('data.CanConvert', true)->assertJsonPath('data.CanCreateReplacement', false);
        $this->getJson(route('admin.order.replacementOptions'))->assertOk()->assertJsonPath('data', []);
        $this->post(route('admin.refund.convert', $refund))->assertRedirect(route('admin.refund.index'));
        $this->assertSame('DaNhanHang', $refund->fresh()->TrangThai);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 1, 'SoLuongTamGiu' => 1]);
        $this->getJson(route('admin.refund.show', $refund))->assertOk()->assertJsonPath('data.RefundQuote', 54900);
        $url = route('admin.refund.completeReturn', $refund);
        $this->postJson($url, [])->assertUnprocessable();
        $this->postJson($url, ['DaHoanTien' => 1, 'SoTienHoan' => 55000])->assertUnprocessable();
        $this->post($url, ['SoTienHoan' => 54900])->assertRedirect(route('admin.refund.index'));
        $this->postJson($url, ['DaHoanTien' => 1, 'SoTienHoan' => 54900])->assertUnprocessable();
        $this->assertDatabaseHas('yeucaudoitra', ['YeuCauDoiTraID' => $refund->getKey(), 'TrangThai' => 'HoanThanh', 'SoTienHoan' => 54900]);
        $this->assertDatabaseHas('chitietyeucaudoitra', ['ChiTietYeuCauDoiTraID' => $first, 'SoTienHoan' => 54900]);
        $this->assertDatabaseHas('sanpham', ['SanPhamID' => 9, 'DaBan' => 2]);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 1, 'SoLuongTamGiu' => 1]);
        $this->assertDatabaseCount('donhang', 2);
        $this->assertSame(1, (int) \App\Services\NetSales::byVariant()->where('BienTheID', $variant)->first()->SoLuongDaBan);
        $this->get(route('admin.overview'))->assertOk()->assertViewHas('thongKe', fn ($stats) => $stats['doanhThu'] === 128100);
    }

    public function test_legacy_restock_without_audit_is_blocked_and_refund_reduces_sales_count(): void
    {
        $variant = $this->exchangeProduct(9, 2);
        $refund = $this->createRefund(['TrangThai' => 'DaNhanHang']);
        $line = $this->createLine($refund, ['BienTheID' => $variant, 'SanPhamID' => 9]);
        DB::table('chitietyeucaudoitra')->where('ChiTietYeuCauDoiTraID', $line)
            ->update(['SoLuongDaNhan' => 1, 'SoLuongNhapLai' => 1]);
        $this->getJson(route('admin.refund.show', $refund))->assertOk()
            ->assertJsonPath('data.CanCreateReplacement', false);
        $this->storeReplacement($refund, $variant)->assertUnprocessable();

        DB::table('bienthe')->where('BienTheID', $variant)->update(['SoLuongTamGiu' => 2]);
        $this->post(route('admin.refund.convert', $refund))
            ->assertRedirect(route('admin.refund.index'));
        $url = route('admin.refund.completeReturn', $refund);
        DB::table('donhang')->where('DonHangID', 1)->update(['TongTien' => 180000]);
        $this->postJson($url, ['DaHoanTien' => 1, 'SoTienHoan' => 60000])->assertUnprocessable();
        DB::table('nhatkyhethong')->insert(['PhanHe' => 'DoiTra', 'HanhDong' => 'DaNhanHang', 'DoiTuong' => 'YC001',
            'MoTa' => 'Nhật ký kiểm thử', 'NgayTao' => now(), 'NguoiThaoTacID' => 1]);
        $this->post($url, ['DaHoanTien' => 1, 'SoTienHoan' => 60000])->assertRedirect(route('admin.refund.index'));
        $this->assertSame('HoanThanh', $refund->fresh()->TrangThai);
        $this->assertDatabaseHas('sanpham', ['SanPhamID' => 9, 'DaBan' => 2]);
        $this->assertSame(60000, (int) $refund->fresh()->SoTienHoan);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => $variant, 'SoLuong' => 2]);
    }

    public function test_order_return_badges_follow_exchange_progress_without_changing_the_original_order(): void
    {
        $variant = $this->exchangeProduct(9, 3);
        $refund = $this->createRefund();
        $line = $this->createLine($refund, ['BienTheID' => $variant, 'SanPhamID' => 9, 'SoLuong' => 1]);
        DB::table('chitietyeucaudoitra')->where('ChiTietYeuCauDoiTraID', $line)->update(['SoLuongDoiTra' => 1]);
        $unaffected = (array) DB::table('chitietdonhang')->first();
        unset($unaffected['ChiTietDonHangID']);
        DB::table('chitietdonhang')->insert($unaffected);
        $original = (array) DB::table('donhang')->where('DonHangID', 1)->first();

        $details = route('admin.order.show', 1);
        $this->getJson($details)->assertOk()->assertJsonPath('data.order.returnStatuses', []);
        $this->post(route('admin.refund.approve', $refund))->assertRedirect();
        $this->getJson($details)->assertOk()
            ->assertJsonPath('data.order.returnStatuses.0.label', 'Đang đổi hàng một phần')
            ->assertJsonPath('data.items.0.returnStatuses.0.label', 'Đang đổi hàng')
            ->assertJsonPath('data.items.0.returnStatuses.0.quantity', 1)
            ->assertJsonPath('data.items.1.returnStatuses', []);
        $this->get(route('admin.order.index'))->assertOk()->assertDontSee('Đang đổi hàng một phần');

        $this->post(route('admin.refund.receive', $refund), ['ChiTiets' => [$this->receipt($line, 1)]])->assertRedirect();
        $replacement = $this->storeReplacement($refund, $variant)->assertCreated()->json('data.DonHangID');
        foreach (['DaXacNhan', 'DangGiao', 'DaGiao'] as $status) {
            $this->orderStatus($replacement, $status);
        }
        $this->getJson($details)->assertJsonPath('data.order.returnStatuses.0.completed', false);
        $this->withSession(['NguoiDungID' => 2])->post(route('order.receive', $replacement))->assertRedirect();
        $this->getJson($details)->assertOk()
            ->assertJsonPath('data.order.returnStatuses.0.label', 'Đã đổi hàng một phần')
            ->assertJsonPath('data.items.0.returnStatuses.0.label', 'Đã đổi hàng')
            ->assertJsonPath('data.items.0.returnStatuses.0.completed', true)
            ->assertJsonPath('data.items.1.returnStatuses', []);
        $this->getJson(route('admin.order.show', $replacement))->assertJsonPath('data.order.returnStatuses', []);
        $this->assertSame($original, (array) DB::table('donhang')->where('DonHangID', 1)->first());

        Schema::create('danhgia', function (Blueprint $table): void {
            $table->increments('DanhGiaID');
            $table->unsignedInteger('NguoiDungID');
            $table->unsignedInteger('SanPhamID');
            $table->unsignedInteger('DonHangID');
        });
        $this->get(route('order.index'))->assertOk()->assertSee('Đã đổi hàng một phần')
            ->assertViewHas('orders', function ($orders) {
                $order = $orders->firstWhere('DonHangID', 1);
                return $order->TrangThai === 'HoanThanh'
                    && $order->items[0]->returnStatuses[0]['quantity'] === 1
                    && $order->items[1]->returnStatuses === [];
            });
    }

    public function test_order_refund_badges_only_finish_after_actual_refund_and_use_received_quantity(): void
    {
        DB::table('donhang')->where('DonHangID', 1)->update(['TongTien' => 180000]);
        $variant = $this->exchangeProduct(9, 0);
        $refund = $this->createRefund(['LoaiYeuCau' => 'TraHang']);
        $line = $this->createLine($refund, ['BienTheID' => $variant, 'SanPhamID' => 9]);
        $this->post(route('admin.refund.approve', $refund))->assertRedirect();
        $details = route('admin.order.show', 1);
        $this->getJson($details)->assertOk()
            ->assertJsonPath('data.order.returnStatuses.0.label', 'Đang hoàn tiền một phần')
            ->assertJsonPath('data.items.0.returnStatuses.0.quantity', 2);
        $this->post(route('admin.refund.receive', $refund), ['ChiTiets' => [$this->receipt($line, 1)]])->assertRedirect();
        $this->getJson($details)->assertOk()
            ->assertJsonPath('data.items.0.returnStatuses.0.quantity', 1)
            ->assertJsonPath('data.items.0.returnStatuses.0.completed', false);
        // Chưa hoàn tiền xong thì danh sách vẫn hiện trạng thái đơn và chưa tính vào thống kê.
        $list = route('admin.order.index', ['status' => 'refunded']);
        $this->assertSame(0, $this->get($list)->assertOk()->viewData('orders')->total());
        $this->post(route('admin.refund.completeReturn', $refund), ['DaHoanTien' => 1, 'SoTienHoan' => 60000])->assertRedirect();
        $page = $this->get($list)->assertOk()->assertSee('<option value="refunded" selected>Đã hoàn tiền</option>', false);
        $this->assertSame(1, $page->viewData('statistics')['refunded']);
        $this->assertSame([1], $page->viewData('orders')->pluck('DonHangID')->all());
        $this->assertSame('Đã hoàn tiền một phần', $page->viewData('orders')->first()->refundLabel);
        $this->getJson($details)->assertOk()
            ->assertJsonPath('data.order.TrangThai', 'HoanThanh')
            ->assertJsonPath('data.order.returnStatuses.0.label', 'Đã hoàn tiền một phần')
            ->assertJsonPath('data.items.0.returnStatuses.0.quantity', 1)
            ->assertJsonPath('data.items.0.returnStatuses.0.completed', true);
    }

    public function test_completed_return_badge_covers_the_whole_order_and_recognizes_legacy_statuses(): void
    {
        $refund = $this->createRefund(['TrangThai' => 'Đã hoàn thành']);
        $line = $this->createLine($refund);
        DB::table('chitietyeucaudoitra')->where('ChiTietYeuCauDoiTraID', $line)
            ->update(['SoLuongDoiTra' => 3, 'SoLuongDaNhan' => 3]);

        $this->getJson(route('admin.order.show', 1))->assertOk()
            ->assertJsonPath('data.order.returnStatuses.0.label', 'Đã đổi hàng')
            ->assertJsonPath('data.order.returnStatuses.0.quantity', 3)
            ->assertJsonPath('data.items.0.returnStatuses.0.completed', true);
        $this->get(route('admin.order.index'))->assertOk()->assertDontSee('Đã đổi hàng');
    }

    public function test_return_badges_ignore_rejected_canceled_and_cross_order_lines(): void
    {
        foreach (['ChoXuLy', 'TuChoi', 'DaHuy'] as $status) {
            $this->createLine($this->createRefund(['TrangThai' => $status]));
        }
        $foreign = $this->createRefund(['DonHangID' => 999, 'TrangThai' => 'HoanThanh']);
        $line = $this->createLine($foreign);
        DB::table('chitietyeucaudoitra')->where('ChiTietYeuCauDoiTraID', $line)->update(['SoLuongDaNhan' => 2]);

        $this->getJson(route('admin.order.show', 1))->assertOk()->assertJsonPath('data.order.returnStatuses', [])
            ->assertJsonPath('data.items.0.returnStatuses', [])
            ->assertJsonPath('data.items.3.returnStatuses', []);
    }

    private function exchangeProduct(int $productId, int $stock, int $sold = 3): int
    {
        DB::table('sanpham')->insert(['SanPhamID' => $productId, 'TenSanPham' => 'Áo Dollie', 'TrangThai' => 'HoatDong', 'DaBan' => $sold]);
        DB::table('hinhanhsanpham')->insert(['SanPhamID' => $productId, 'AnhDaiDien' => 1, 'DuongDanAnh' => 'ao.png']);
        return $this->createVariant(['SanPhamID' => $productId, 'SoLuong' => $stock, 'SoLuongTamGiu' => 0]);
    }

    private function storeReplacement(YeuCauDoiTra $refund, int $variant, int $quantity = 1)
    {
        return $this->postJson(route('admin.order.store'), [
            'LoaiDonHang' => 'DoiHang', 'YeuCauDoiTraID' => $refund->getKey(),
            'items' => [['BienTheID' => $variant, 'SoLuong' => $quantity]],
        ]);
    }

    private function orderStatus(int $id, string $status): void
    {
        $this->patchJson(route('admin.order.updateStatus', $id), ['TrangThai' => $status])->assertOk();
    }

    private function createRefund(array $attributes = []): YeuCauDoiTra
    {
        return YeuCauDoiTra::create($attributes + [
            'LoaiYeuCau' => 'DoiHang',
            'LyDo' => 'Sản phẩm bị lỗi',
            'MoTa' => 'Chi tiết đổi trả',
            'TrangThai' => YeuCauDoiTra::STATUS_PENDING,
            'NgayYeuCau' => now(),
            'DonHangID' => 1,
            'NguoiDungID' => 2,
        ]);
    }

    private function createLine(YeuCauDoiTra $refund, array $item = []): int
    {
        $itemId = DB::table('chitietdonhang')->insertGetId($item + [
            'DonHangID' => 1, 'TenSanPham' => 'Áo Dollie', 'MauSac' => 'Xanh', 'KichThuoc' => 'M',
            'HinhAnh' => 'ao.png', 'SoLuong' => 3, 'GiaTaiThoiDiemMua' => 60000,
        ]);

        return (int) DB::table('chitietyeucaudoitra')->insertGetId([
            'YeuCauDoiTraID' => $refund->getKey(), 'ChiTietDonHangID' => $itemId, 'SoLuongDoiTra' => 2,
        ]);
    }

    private function createVariant(array $attributes = []): int
    {
        return (int) DB::table('bienthe')->insertGetId($attributes + [
            'SanPhamID' => 9, 'MaSKU' => 'XANH-M', 'MauSac' => 'Xanh', 'KichThuoc' => 'M',
            'SoLuong' => 18, 'SoLuongTamGiu' => 2, 'GiaVon' => 45000,
        ]);
    }

    private function receipt(int $id, int $received, int $restock = 0, bool $resellable = false): array
    {
        return [
            'ChiTietYeuCauDoiTraID' => $id,
            'SoLuongDaNhan' => $received,
            'SoLuongNhapLai' => $restock,
            'DuDieuKienNhapLai' => $resellable,
            'GhiChu' => 'Đã kiểm tra hàng',
        ];
    }
}
