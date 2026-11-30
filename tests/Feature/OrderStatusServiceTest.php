<?php

namespace Tests\Feature;

use App\Services\OrderStatusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderStatusServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();
        $this->createUser(7, 'KhachHang');
        $this->createUser(8, 'Admin');
        $this->createUser(9, 'NhanVien');
        $this->createUser(10, 'KhachHang');
    }

    public function test_admin_and_employee_confirmation_decrease_stock_and_holds_once(): void
    {
        $adminOrderId = $this->createOrder('MoiTao');
        $adminVariantId = $this->createProductAndVariant(10, 2);
        $this->createItem($adminOrderId, $adminVariantId, 1, 2);

        $employeeOrderId = $this->createOrder('Chờ xác nhận');
        $employeeVariantId = $this->createProductAndVariant(8, 1);
        $this->createItem($employeeOrderId, $employeeVariantId, 2, 1);

        $service = app(OrderStatusService::class);
        $adminChanged = $service->change($adminOrderId, 'DaXacNhan', 'Admin', null, 8);
        $employeeChanged = $service->change($employeeOrderId, 'Đã xác nhận', 'NhanVien', null, 9);

        $this->assertTrue($adminChanged);
        $this->assertTrue($employeeChanged);
        $this->assertSame(8, (int) DB::table('bienthe')->where('BienTheID', $adminVariantId)->value('SoLuong'));
        $this->assertSame(0, (int) DB::table('bienthe')->where('BienTheID', $adminVariantId)->value('SoLuongTamGiu'));
        $this->assertSame(7, (int) DB::table('bienthe')->where('BienTheID', $employeeVariantId)->value('SoLuong'));
        $this->assertSame(0, (int) DB::table('bienthe')->where('BienTheID', $employeeVariantId)->value('SoLuongTamGiu'));
        $this->assertSame(2, DB::table('lichsudonhang')->count());
        $this->assertSame(2, DB::table('nhatkyhethong')->count());

        $this->assertFalse($service->change($adminOrderId, 'DaXacNhan', 'Admin', null, 8));
        $this->assertSame(2, DB::table('lichsudonhang')->count());
    }

    public function test_customer_cannot_confirm_and_online_orders_require_payment(): void
    {
        $orderId = $this->createOrder('MoiTao', 'bank_transfer', 'Chưa thanh toán');
        $variantId = $this->createProductAndVariant(10, 2);
        $this->createItem($orderId, $variantId, 1, 2);

        $service = app(OrderStatusService::class);
        $changed = $service->change(
            $orderId,
            'DaXacNhan',
            'khach_hang',
            null,
            7
        );

        $this->assertFalse($changed);
        $this->assertSame('MoiTao', DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai'));
        $this->assertSame(10, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuong'));
        $this->assertSame(2, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu'));
        $this->assertSame(0, DB::table('lichsudonhang')->count());

        DB::table('donhang')
            ->where('DonHangID', $orderId)
            ->update(['TrangThaiThanhToan' => 'DaThanhToan']);

        $paidOrderChanged = $service->change($orderId, 'DaXacNhan', 'Admin', null, 8);

        $this->assertTrue($paidOrderChanged);
        $this->assertSame('DaXacNhan', DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai'));
        $this->assertSame(8, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuong'));
        $this->assertSame(0, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu'));
        $this->assertSame(1, DB::table('lichsudonhang')->count());
    }

    public function test_customer_cannot_change_another_customers_order(): void
    {
        $orderId = $this->createOrder('MoiTao');
        $variantId = $this->createProductAndVariant(10, 1);
        $this->createItem($orderId, $variantId, 1, 1);

        $changed = app(OrderStatusService::class)->change(
            $orderId,
            'DaHuy',
            'khach_hang',
            null,
            10
        );

        $this->assertFalse($changed);
        $this->assertSame('MoiTao', DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai'));
        $this->assertSame(1, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu'));
        $this->assertSame(0, DB::table('lichsudonhang')->count());
    }

    public function test_confirmation_rejects_insufficient_holds_without_negative_stock(): void
    {
        $orderId = $this->createOrder('MoiTao');
        $variantId = $this->createProductAndVariant(1, 0);
        $this->createItem($orderId, $variantId, 1, 2);

        $changed = app(OrderStatusService::class)->change($orderId, 'DaXacNhan', 'Admin', null, 8);

        $this->assertFalse($changed);
        $this->assertSame(1, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuong'));
        $this->assertSame(0, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu'));
        $this->assertSame('MoiTao', DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai'));
        $this->assertSame(0, DB::table('lichsudonhang')->count());
    }

    public function test_customer_cancellation_releases_only_reserved_stock(): void
    {
        $orderId = $this->createOrder('Chờ xác nhận');
        $variantId = $this->createProductAndVariant(10, 3);
        $this->createItem($orderId, null, 1, 2);

        $changed = app(OrderStatusService::class)->change(
            $orderId,
            'DaHuy',
            'khach_hang',
            'Khách hủy đơn',
            7
        );

        $this->assertTrue($changed);
        $this->assertSame(10, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuong'));
        $this->assertSame(1, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu'));
        $this->assertSame('DaHuy', DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai'));
        $this->assertSame('Chờ xác nhận', DB::table('lichsudonhang')->value('TrangThaiCu'));
    }

    public function test_ambiguous_legacy_variant_mapping_does_not_change_the_order(): void
    {
        $orderId = $this->createOrder('MoiTao');
        $variantId = $this->createProductAndVariant(10, 1);
        DB::table('bienthe')->insert([
            'SanPhamID' => 1,
            'MauSac' => 'Đen',
            'KichThuoc' => 'M',
            'SoLuong' => 10,
            'SoLuongTamGiu' => 1,
        ]);
        $this->createItem($orderId, null, 1, 1);

        $changed = app(OrderStatusService::class)->change(
            $orderId,
            'DaHuy',
            'khach_hang',
            null,
            7
        );

        $this->assertFalse($changed);
        $this->assertSame('MoiTao', DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai'));
        $this->assertSame(1, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu'));
        $this->assertSame(0, DB::table('lichsudonhang')->count());
    }

    public function test_paid_online_order_cannot_be_cancelled(): void
    {
        $orderId = $this->createOrder('MoiTao', 'bank_transfer', 'DaThanhToan');
        $variantId = $this->createProductAndVariant(10, 1);
        $this->createItem($orderId, $variantId, 1, 1);

        $changed = app(OrderStatusService::class)->change(
            $orderId,
            'DaHuy',
            'khach_hang',
            null,
            7
        );

        $this->assertFalse($changed);
        $this->assertSame('MoiTao', DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai'));
        $this->assertSame(1, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu'));
        $this->assertSame(0, DB::table('lichsudonhang')->count());
    }

    public function test_customer_receipt_updates_sales_and_cod_payment_and_histories(): void
    {
        $orderId = $this->createOrder('Đã giao', 'cod', 'Chưa thanh toán');
        $variantId = $this->createProductAndVariant(10, 0, 5);
        $this->createItem($orderId, $variantId, 1, 2);

        $changed = app(OrderStatusService::class)->change(
            $orderId,
            'HoanThanh',
            'khach_hang',
            'Khách xác nhận đã nhận hàng',
            7
        );

        $order = DB::table('donhang')->where('DonHangID', $orderId)->first();

        $this->assertTrue($changed);
        $this->assertSame('HoanThanh', $order->TrangThai);
        $this->assertSame('DaThanhToan', $order->TrangThaiThanhToan);
        $this->assertNotNull($order->ThoiGianThanhToan);
        $this->assertSame(7, (int) DB::table('sanpham')->where('SanPhamID', 1)->value('DaBan'));
        $this->assertSame(1, DB::table('lichsudonhang')->count());
        $this->assertSame(1, DB::table('nhatkyhethong')->count());
        $this->assertSame('Đã giao', DB::table('lichsudonhang')->value('TrangThaiCu'));
    }

    public function test_customer_cannot_confirm_receipt_while_order_is_still_shipping(): void
    {
        $orderId = $this->createOrder('DangGiao');
        $variantId = $this->createProductAndVariant(10, 0, 3);
        $this->createItem($orderId, $variantId, 1, 2);

        $changed = app(OrderStatusService::class)->change(
            $orderId,
            'HoanThanh',
            'khach_hang',
            'Khách xác nhận đã nhận hàng',
            7
        );

        $this->assertFalse($changed);
        $this->assertSame('DangGiao', DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai'));
        $this->assertSame(3, (int) DB::table('sanpham')->where('SanPhamID', 1)->value('DaBan'));
        $this->assertSame(0, DB::table('lichsudonhang')->count());
    }

    public function test_customer_receipt_does_not_overwrite_online_payment_status(): void
    {
        $orderId = $this->createOrder('DaGiao', 'bank_transfer', 'DaThanhToan');
        $variantId = $this->createProductAndVariant(10, 0, 3);
        $this->createItem($orderId, $variantId, 1, 2);

        $changed = app(OrderStatusService::class)->change(
            $orderId,
            'HoanThanh',
            'khach_hang',
            'Khách xác nhận đã nhận hàng',
            7
        );

        $order = DB::table('donhang')->where('DonHangID', $orderId)->first();

        $this->assertTrue($changed);
        $this->assertSame('HoanThanh', $order->TrangThai);
        $this->assertSame('DaThanhToan', $order->TrangThaiThanhToan);
        $this->assertNull($order->ThoiGianThanhToan);
        $this->assertSame(5, (int) DB::table('sanpham')->where('SanPhamID', 1)->value('DaBan'));
    }

    public function test_system_auto_completes_after_seven_days_and_only_once(): void
    {
        $orderId = $this->createOrder('DaGiao');
        $variantId = $this->createProductAndVariant(10, 0, 3);
        $this->createItem($orderId, $variantId, 1, 2);

        $deliveredAt = now()->subDays(7);
        DB::table('lichsudonhang')->insert([
            'TrangThaiCu' => 'DangGiao',
            'TrangThaiMoi' => 'DaGiao',
            'GhiChu' => 'Admin đã giao hàng',
            'NgayCapNhat' => $deliveredAt,
            'DonHangID' => $orderId,
            'NguoiThayDoiID' => 8,
        ]);

        $service = app(OrderStatusService::class);

        $this->assertSame(1, $service->autoCompleteDeliveredOrders());

        $systemUser = DB::table('nguoidung')
            ->where('Email', 'order-auto-completion@internal.invalid')
            ->first();
        $order = DB::table('donhang')->where('DonHangID', $orderId)->first();
        $latestHistory = DB::table('lichsudonhang')
            ->where('DonHangID', $orderId)
            ->orderByDesc('LichSuDonHangID')
            ->first();
        $systemLog = DB::table('nhatkyhethong')->first();

        $this->assertNotNull($systemUser);
        $this->assertSame('HeThong', $systemUser->VaiTro);
        $this->assertSame('VoHieuHoa', $systemUser->TrangThai);
        $this->assertSame('HoanThanh', $order->TrangThai);
        $this->assertSame(5, (int) DB::table('sanpham')->where('SanPhamID', 1)->value('DaBan'));
        $this->assertSame(10, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuong'));
        $this->assertSame(2, DB::table('lichsudonhang')->count());
        $this->assertSame((int) $systemUser->NguoiDungID, (int) $latestHistory->NguoiThayDoiID);
        $this->assertSame((int) $systemUser->NguoiDungID, (int) $systemLog->NguoiThaoTacID);

        $this->assertSame(0, $service->autoCompleteDeliveredOrders());
        $this->assertFalse($service->change(
            $orderId,
            'HoanThanh',
            'khach_hang',
            'Khách xác nhận đã nhận hàng',
            7
        ));
        $this->assertSame(5, (int) DB::table('sanpham')->where('SanPhamID', 1)->value('DaBan'));
        $this->assertSame(2, DB::table('lichsudonhang')->count());
    }

    public function test_system_does_not_complete_before_seven_days_or_without_staff_delivery_history(): void
    {
        $recentOrderId = $this->createOrder('DaGiao');
        $recentVariantId = $this->createProductAndVariant(10, 0);
        $this->createItem($recentOrderId, $recentVariantId, 1, 1);
        $this->createDeliveryHistory($recentOrderId, 8, now()->subDays(7)->addMinute());

        $customerMarkedOrderId = $this->createOrder('DaGiao');
        $customerMarkedVariantId = $this->createProductAndVariant(10, 0);
        $this->createItem($customerMarkedOrderId, $customerMarkedVariantId, 2, 1);
        $this->createDeliveryHistory($customerMarkedOrderId, 7, now()->subDays(8));

        $this->assertSame(0, app(OrderStatusService::class)->autoCompleteDeliveredOrders());
        $this->assertSame('DaGiao', DB::table('donhang')->where('DonHangID', $recentOrderId)->value('TrangThai'));
        $this->assertSame('DaGiao', DB::table('donhang')->where('DonHangID', $customerMarkedOrderId)->value('TrangThai'));
        $this->assertSame(0, DB::table('nguoidung')->where('VaiTro', 'HeThong')->count());
    }

    private function createSchema(): void
    {
        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('Ho');
            $table->string('Ten');
            $table->string('Email')->unique();
            $table->string('SoDienThoai', 10)->unique();
            $table->string('MatKhau');
            $table->string('VaiTro');
            $table->string('TrangThai');
            $table->dateTime('NgayTao')->nullable();
            $table->dateTime('NgayCapNhat')->nullable();
        });

        Schema::create('donhang', function (Blueprint $table): void {
            $table->increments('DonHangID');
            $table->unsignedInteger('NguoiDungID');
            $table->string('TrangThai');
            $table->string('PhuongThucThanhToan');
            $table->string('TrangThaiThanhToan');
            $table->dateTime('ThoiGianThanhToan')->nullable();
            $table->dateTime('NgayCapNhat')->nullable();
        });

        Schema::create('sanpham', function (Blueprint $table): void {
            $table->increments('SanPhamID');
            $table->integer('DaBan')->nullable();
        });

        Schema::create('bienthe', function (Blueprint $table): void {
            $table->increments('BienTheID');
            $table->unsignedInteger('SanPhamID');
            $table->string('MauSac');
            $table->string('KichThuoc');
            $table->integer('SoLuong');
            $table->integer('SoLuongTamGiu');
        });

        Schema::create('chitietdonhang', function (Blueprint $table): void {
            $table->increments('ChiTietDonHangID');
            $table->unsignedInteger('DonHangID');
            $table->unsignedInteger('SanPhamID');
            $table->unsignedInteger('BienTheID')->nullable();
            $table->string('MauSac');
            $table->string('KichThuoc');
            $table->integer('SoLuong');
        });

        Schema::create('lichsudonhang', function (Blueprint $table): void {
            $table->increments('LichSuDonHangID');
            $table->string('TrangThaiCu')->nullable();
            $table->string('TrangThaiMoi');
            $table->string('GhiChu', 100)->nullable();
            $table->dateTime('NgayCapNhat');
            $table->unsignedInteger('DonHangID');
            $table->unsignedInteger('NguoiThayDoiID')->nullable();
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
    }

    private function createUser(int $id, string $role): void
    {
        DB::table('nguoidung')->insert([
            'NguoiDungID' => $id,
            'Ho' => 'Test',
            'Ten' => 'User'.$id,
            'Email' => 'user'.$id.'@example.invalid',
            'SoDienThoai' => str_pad((string) $id, 10, '0', STR_PAD_LEFT),
            'MatKhau' => 'test-password-hash',
            'VaiTro' => $role,
            'TrangThai' => 'HoatDong',
            'NgayTao' => now(),
            'NgayCapNhat' => now(),
        ]);
    }

    private function createOrder(
        string $status,
        string $paymentMethod = 'cod',
        string $paymentStatus = 'Chưa thanh toán'
    ): int {
        return (int) DB::table('donhang')->insertGetId([
            'NguoiDungID' => 7,
            'TrangThai' => $status,
            'PhuongThucThanhToan' => $paymentMethod,
            'TrangThaiThanhToan' => $paymentStatus,
            'NgayCapNhat' => now(),
        ]);
    }

    private function createDeliveryHistory(int $orderId, int $actorId, $deliveredAt): void
    {
        DB::table('lichsudonhang')->insert([
            'TrangThaiCu' => 'DangGiao',
            'TrangThaiMoi' => 'DaGiao',
            'GhiChu' => null,
            'NgayCapNhat' => $deliveredAt,
            'DonHangID' => $orderId,
            'NguoiThayDoiID' => $actorId,
        ]);
    }

    private function createProductAndVariant(
        int $stock,
        int $reserved,
        int $sold = 0
    ): int {
        $productId = (int) DB::table('sanpham')->insertGetId([
            'DaBan' => $sold,
        ]);

        return (int) DB::table('bienthe')->insertGetId([
            'SanPhamID' => $productId,
            'MauSac' => 'Đen',
            'KichThuoc' => 'M',
            'SoLuong' => $stock,
            'SoLuongTamGiu' => $reserved,
        ]);
    }

    private function createItem(int $orderId, ?int $variantId, int $productId, int $quantity): void
    {
        DB::table('chitietdonhang')->insert([
            'DonHangID' => $orderId,
            'SanPhamID' => $productId,
            'BienTheID' => $variantId,
            'MauSac' => 'Đen',
            'KichThuoc' => 'M',
            'SoLuong' => $quantity,
        ]);
    }
}
