<?php

namespace Tests\Feature;

use App\Models\YeuCauDoiTra;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminRefundControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
        });
        DB::table('nguoidung')->insert([
            ['Ho' => 'Nguyễn', 'Ten' => 'Quản trị', 'Email' => 'admin@example.test', 'VaiTro' => 'Admin', 'TrangThai' => 'HoatDong'],
            ['Ho' => 'Phạm', 'Ten' => 'Khách', 'Email' => 'customer@example.test', 'VaiTro' => 'KhachHang', 'TrangThai' => 'HoatDong'],
        ]);

        Schema::create('donhang', function (Blueprint $table): void {
            $table->increments('DonHangID');
            $table->string('MaDonHang');
            $table->string('TenNguoiNhan');
            $table->string('SoDienThoaiNguoiNhan');
            $table->string('DiaChiNhanHang');
            $table->decimal('TongTien', 12, 0);
            $table->string('PhuongThucThanhToan');
            $table->string('TrangThaiThanhToan');
            $table->string('TrangThai');
            $table->dateTime('NgayTao')->nullable();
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
            $table->unsignedInteger('DonHangID');
            $table->unsignedInteger('NguoiDungID');
            $table->unsignedInteger('NguoiXuLyID')->nullable();
        });
    }

    public function test_filters_and_pagination_keep_status_type_and_search(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->createRefund(['TrangThai' => 'DaHuy']);
        }
        $this->createRefund(['LoaiYeuCau' => 'TraHang', 'TrangThai' => 'DaHuy']);
        foreach (YeuCauDoiTra::PENDING_STATUSES as $pending) {
            $this->createRefund(['TrangThai' => $pending]);
        }

        $filters = ['status' => 'canceled', 'type' => 'DoiHang', 'search' => 'DH001'];
        $response = $this->get(route('admin.refund.index', $filters))
            ->assertOk()
            ->assertSee('QUẢN LÝ YÊU CẦU ĐỔI TRẢ')
            ->assertSee('Mã đơn hàng')
            ->assertSee('<td>DH001</td>', false)
            ->assertSee('Đã hủy (11)')
            ->assertSee('Chờ xử lý (3)')
            ->assertSee('Đổi hàng')
            ->assertSee(route('admin.refund.index', ['status' => 'pending', 'type' => 'DoiHang', 'search' => 'DH001']));

        $refunds = $response->viewData('refunds');
        $this->assertSame(11, $refunds->total());
        $this->assertCount(10, $refunds->items());
        $this->assertStringContainsString('status=canceled&type=DoiHang&search=DH001&page=2', $refunds->nextPageUrl());

        $pageTwo = $this->get($refunds->nextPageUrl())->assertOk()->viewData('refunds');
        $this->assertCount(1, $pageTwo->items());
        $this->assertSame('DaHuy', $pageTwo->items()[0]->TrangThai);

        $byCode = $this->get(route('admin.refund.index', ['search' => 'YC012']))
            ->assertOk()
            ->viewData('refunds');
        $this->assertSame(1, $byCode->total());
        $this->assertSame('TraHang', $byCode->items()[0]->LoaiYeuCau);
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
            ->assertJsonPath('data.LoaiYeuCauLabel', 'Trả hàng')
            ->assertJsonPath('data.AnhMinhChung', '["refunds/anh.jpg"]')
            ->assertJsonPath('data.VideoMinhChung', 'refunds/video.mp4')
            ->assertJsonPath('data.TrangThai', 'DaHuy')
            ->assertJsonPath('data.CanProcess', false)
            ->assertJsonPath('data.NguoiXuLyID', null)
            ->assertJsonPath('data.TenNguoiXuLy', '');
    }

    public function test_admin_can_process_pending_requests_and_must_explain_rejection(): void
    {
        $order = (array) DB::table('donhang')->first();
        foreach (YeuCauDoiTra::PENDING_STATUSES as $pending) {
            $refund = $this->createRefund(['TrangThai' => $pending]);
            $this->getJson(route('admin.refund.show', $refund))->assertJsonPath('data.CanProcess', true);

            $this->post(route('admin.refund.approve', $refund), ['GhiChuXuLy' => 'Đã tiếp nhận'])
                ->assertRedirect(route('admin.refund.index'))
                ->assertSessionHas('success', 'Đã duyệt yêu cầu đổi trả. Cửa hàng sẽ liên hệ khách hàng để thực hiện đổi trả.');

            $refund->refresh();
            $this->assertSame('DaDuyet', $refund->TrangThai);
            $this->assertSame('Đã tiếp nhận', $refund->GhiChuXuLy);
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
            $refund = $this->createRefund(['TrangThai' => $status]);
            $this->delete(route('refund.cancel', $refund))->assertRedirect(route('refund.index'));
            $this->assertSame('DaHuy', $refund->fresh()->TrangThai);
            $this->postJson(route('admin.refund.approve', $refund))->assertUnprocessable();
        }
    }

    public function test_overview_counts_all_pending_statuses(): void
    {
        DB::connection()->getPdo()->sqliteCreateFunction('GREATEST', 'max');
        Schema::create('sanpham', function (Blueprint $table): void {
            $table->increments('SanPhamID');
            $table->string('TenSanPham');
            $table->string('TrangThai');
            $table->integer('DaBan');
        });
        Schema::create('bienthe', function (Blueprint $table): void {
            $table->increments('BienTheID');
            $table->unsignedInteger('SanPhamID');
            $table->integer('SoLuong');
            $table->integer('SoLuongTamGiu');
            $table->integer('LuongTonKhoThap');
            $table->string('MauSac');
            $table->string('KichThuoc');
        });

        foreach (YeuCauDoiTra::PENDING_STATUSES as $pending) {
            $this->createRefund(['TrangThai' => $pending]);
        }
        $this->createRefund(['TrangThai' => 'DaHuy']);

        $this->get(route('admin.overview'))
            ->assertOk()
            ->assertSee('Đổi trả chờ xử lý')
            ->assertViewHas('thongKe', fn (array $thongKe) => $thongKe['hoanTienChoXuLy'] === 3);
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
}
