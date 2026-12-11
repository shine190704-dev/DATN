<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\user\PayOSController;
use App\Models\DonHang;
use App\Services\OrderStatusService;
use App\Services\PayOSService;
use Illuminate\Http\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PayOS\Models\V2\PaymentRequests\PaymentLink;
use PayOS\Models\V2\PaymentRequests\PaymentLinkStatus;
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

    public function test_admin_new_orders_exclude_unpaid_and_partially_paid_payos_orders(): void
    {
        $codOrderId = $this->createOrder('Chờ xác nhận', 'cod');
        $unpaidOrderId = $this->createOrder('Chờ xác nhận', 'payos');
        $partialOrderId = $this->createOrder(
            'Chờ xác nhận',
            'payos',
            DonHang::PARTIALLY_PAID
        );
        $paidOrderId = $this->createOrder(
            'Chờ xác nhận',
            'payos',
            'DaThanhToan'
        );
        $hiddenOrderId = $this->createOrder(
            'DaHuy',
            'payos',
            DonHang::CANCELLED_PAYMENT
        );

        $this->app['session.store']->put('AdminNguoiDungID', 8);
        $this->app['session.store']->put('AdminVaiTro', 'Admin');

        $newOrdersView = app(AdminOrderController::class)->index(
            Request::create('/admin/orders?status=new')
        );
        $newOrders = $newOrdersView->getData()['orders']->getCollection();

        $this->assertEqualsCanonicalizing(
            [$codOrderId, $paidOrderId],
            $newOrders->pluck('DonHangID')->all()
        );
        $this->assertSame(2, $newOrdersView->getData()['counts']['new']);

        $allOrdersView = app(AdminOrderController::class)->index(
            Request::create('/admin/orders?status=all')
        );

        $this->assertCount(4, $allOrdersView->getData()['orders']->getCollection());
        $this->assertSame(2, $allOrdersView->getData()['counts']['new']);
        $this->assertSame(4, $allOrdersView->getData()['counts']['all']);
        $this->assertContains($unpaidOrderId, $allOrdersView->getData()['orders']->getCollection()->pluck('DonHangID'));
        $this->assertContains($partialOrderId, $allOrdersView->getData()['orders']->getCollection()->pluck('DonHangID'));
        $this->assertNotContains($hiddenOrderId, $allOrdersView->getData()['orders']->getCollection()->pluck('DonHangID'));
    }

    public function test_paid_payos_order_can_continue_through_shipping_statuses_without_requerying_payos(): void
    {
        $orderId = $this->createOrder('DaXacNhan', 'payos', 'DaThanhToan');
        $variantId = $this->createProductAndVariant(10, 0, 1);
        $this->createItem($orderId, $variantId, 1, 1);

        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldNotReceive('getPaymentLink');
        $this->app->instance(PayOSService::class, $payOS);

        $changed = app(OrderStatusService::class)->change(
            $orderId,
            'DangGiao',
            'admin',
            'Đơn hàng đang được giao',
            8
        );

        $this->assertTrue($changed);
        $this->assertSame(
            'DangGiao',
            DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai')
        );
    }

    public function test_customer_can_resume_existing_payos_link_before_deadline(): void
    {
        $orderId = $this->createOrder('Chờ xác nhận', 'payos');
        $paymentLink = $this->paymentLink(
            $orderId,
            1000,
            0,
            1000,
            PaymentLinkStatus::PENDING
        );
        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')
            ->once()
            ->with($orderId)
            ->andReturn($paymentLink);
        $payOS->shouldNotReceive('createPaymentLink');
        $this->app->instance(PayOSService::class, $payOS);

        $this->withSession(['NguoiDungID' => 7])
            ->get(route('payos.continue', $orderId))
            ->assertRedirect(PayOSService::checkoutUrlFor($paymentLink));
    }

    public function test_customer_can_resume_underpaid_payos_link_before_deadline(): void
    {
        $orderId = $this->createOrder(
            'Chờ xác nhận',
            'payos',
            DonHang::PARTIALLY_PAID
        );
        $paymentLink = $this->paymentLink(
            $orderId,
            1000,
            250,
            750,
            PaymentLinkStatus::UNDERPAID,
            [(object) ['amount' => 250]]
        );
        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')
            ->once()
            ->with($orderId)
            ->andReturn($paymentLink);
        $payOS->shouldNotReceive('createPaymentLink');
        $this->app->instance(PayOSService::class, $payOS);

        $this->withSession(['NguoiDungID' => 7])
            ->get(route('payos.continue', $orderId))
            ->assertRedirect(PayOSService::checkoutUrlFor($paymentLink));
    }

    public function test_customer_cannot_resume_payos_link_after_deadline(): void
    {
        $orderId = $this->createOrder('Chờ xác nhận', 'payos');
        DB::table('donhang')
            ->where('DonHangID', $orderId)
            ->update(['ThoiHanThanhToan' => now()->subMinute()]);

        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldNotReceive('getPaymentLink');
        $this->app->instance(PayOSService::class, $payOS);

        $this->withSession(['NguoiDungID' => 7])
            ->get(route('payos.continue', $orderId))
            ->assertRedirect(route('order.index'))
            ->assertSessionHas('error');
    }

    public function test_payos_cancel_callback_keeps_order_in_database_but_hides_it_from_admin(): void
    {
        $orderId = $this->createOrder('MoiTao', 'payos');
        $variantId = $this->createProductAndVariant(10, 1);
        $this->createItem($orderId, $variantId, 1, 1);

        $pendingLink = $this->paymentLink(
            $orderId,
            1000,
            0,
            1000,
            PaymentLinkStatus::PENDING
        );
        $cancelledLink = $this->paymentLink(
            $orderId,
            1000,
            0,
            1000,
            PaymentLinkStatus::CANCELLED
        );
        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')
            ->twice()
            ->with($orderId)
            ->andReturn($pendingLink, $pendingLink);
        $payOS->shouldReceive('cancelPaymentLink')
            ->once()
            ->with($pendingLink->id)
            ->andReturn($cancelledLink);
        $this->app->instance(PayOSService::class, $payOS);

        $this->withSession(['NguoiDungID' => 7])
            ->get(route('payos.cancel', ['orderCode' => $orderId, 'cancel' => 'true']))
            ->assertRedirect(route('order.index'))
            ->assertSessionHas('success');

        $order = DB::table('donhang')->where('DonHangID', $orderId)->first();
        $this->assertNotNull($order);
        $this->assertSame('DaHuy', $order->TrangThai);
        $this->assertSame(DonHang::CANCELLED_PAYMENT, $order->TrangThaiThanhToan);
        $this->assertSame(
            0,
            (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu')
        );

        $this->app['session.store']->put('AdminNguoiDungID', 8);
        $this->app['session.store']->put('AdminVaiTro', 'Admin');
        $adminOrdersView = app(AdminOrderController::class)->index(
            Request::create('/admin/orders?status=all')
        );
        $adminOrders = $adminOrdersView->getData()['orders']->getCollection();

        $this->assertNotContains($orderId, $adminOrders->pluck('DonHangID'));
        $this->assertSame(0, $adminOrdersView->getData()['counts']['all']);
    }

    public function test_payos_cancel_callback_without_cancel_confirmation_does_not_change_order(): void
    {
        $orderId = $this->createOrder('MoiTao', 'payos');
        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldNotReceive('getPaymentLink');
        $this->app->instance(PayOSService::class, $payOS);

        $this->withSession(['NguoiDungID' => 7])
            ->get(route('payos.cancel', ['orderCode' => $orderId]))
            ->assertRedirect(route('order.index'))
            ->assertSessionHas('error');

        $order = DB::table('donhang')->where('DonHangID', $orderId)->first();
        $this->assertSame('MoiTao', $order->TrangThai);
        $this->assertSame('Chưa thanh toán', $order->TrangThaiThanhToan);
    }

    public function test_expired_payos_order_is_cancelled_only_after_link_is_closed_and_unpaid(): void
    {
        $orderId = $this->createOrder('Chờ xác nhận', 'payos');
        DB::table('donhang')
            ->where('DonHangID', $orderId)
            ->update([
                'ThoiHanThanhToan' => now()->subMinute(),
                'NgayTao' => now()->subMinutes(20),
            ]);
        $variantId = $this->createProductAndVariant(10, 2);
        $this->createItem($orderId, $variantId, 1, 2);

        $openLink = $this->paymentLink(
            $orderId,
            1000,
            0,
            1000,
            PaymentLinkStatus::PENDING
        );
        $closedLink = $this->paymentLink(
            $orderId,
            1000,
            0,
            1000,
            PaymentLinkStatus::CANCELLED
        );
        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')
            ->once()
            ->with($orderId)
            ->andReturn($openLink);
        $payOS->shouldReceive('cancelPaymentLink')
            ->once()
            ->with($openLink->id)
            ->andReturn($closedLink);
        $this->app->instance(PayOSService::class, $payOS);

        $this->assertSame(1, app(OrderStatusService::class)->autoCancelExpiredPayOSOrders());
        $this->assertSame(
            'DaHuy',
            DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai')
        );
        $this->assertSame(
            DonHang::EXPIRED_PAYMENT,
            DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThaiThanhToan')
        );
        $this->assertSame(
            0,
            (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu')
        );
        $this->assertSame(1, DB::table('donhang')->where('DonHangID', $orderId)->count());
        $this->assertSame(1, DB::table('lichsudonhang')->where('DonHangID', $orderId)->count());
    }

    public function test_legacy_payos_order_with_expired_link_is_cancelled_using_created_at_deadline(): void
    {
        $orderId = $this->createOrder('Chờ xác nhận', 'payos');
        DB::table('donhang')
            ->where('DonHangID', $orderId)
            ->update([
                'ThoiHanThanhToan' => null,
                'NgayTao' => now()->subMinutes(16),
            ]);
        $variantId = $this->createProductAndVariant(10, 1);
        $this->createItem($orderId, $variantId, 1, 1);

        $expiredLink = $this->paymentLink(
            $orderId,
            1000,
            0,
            1000,
            PaymentLinkStatus::EXPIRED
        );
        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')
            ->once()
            ->with($orderId)
            ->andReturn($expiredLink);
        $payOS->shouldNotReceive('cancelPaymentLink');
        $this->app->instance(PayOSService::class, $payOS);

        $this->assertSame(1, app(OrderStatusService::class)->autoCancelExpiredPayOSOrders());
        $this->assertSame(
            DonHang::EXPIRED_PAYMENT,
            DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThaiThanhToan')
        );
        $this->assertSame(
            0,
            (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu')
        );
    }

    public function test_expired_payos_order_is_not_cancelled_when_partial_funds_exist(): void
    {
        $orderId = $this->createOrder('Chờ xác nhận', 'payos');
        DB::table('donhang')
            ->where('DonHangID', $orderId)
            ->update(['ThoiHanThanhToan' => now()->subMinute()]);
        $variantId = $this->createProductAndVariant(10, 1);
        $this->createItem($orderId, $variantId, 1, 1);

        $partialLink = $this->paymentLink(
            $orderId,
            1000,
            250,
            750,
            PaymentLinkStatus::PENDING,
            [(object) ['amount' => 250]]
        );
        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')
            ->once()
            ->with($orderId)
            ->andReturn($partialLink);
        $payOS->shouldNotReceive('cancelPaymentLink');
        $this->app->instance(PayOSService::class, $payOS);

        $this->assertSame(0, app(OrderStatusService::class)->autoCancelExpiredPayOSOrders());
        $this->assertSame(
            'Chờ xác nhận',
            DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai')
        );
        $this->assertSame(
            1,
            (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu')
        );
    }

    public function test_expired_payos_order_is_not_cancelled_when_payos_api_fails(): void
    {
        $orderId = $this->createOrder('Chờ xác nhận', 'payos');
        DB::table('donhang')
            ->where('DonHangID', $orderId)
            ->update(['ThoiHanThanhToan' => now()->subMinute()]);
        $variantId = $this->createProductAndVariant(10, 1);
        $this->createItem($orderId, $variantId, 1, 1);

        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')
            ->once()
            ->with($orderId)
            ->andThrow(new \RuntimeException('PayOS is unavailable.'));
        $payOS->shouldNotReceive('cancelPaymentLink');
        $this->app->instance(PayOSService::class, $payOS);

        $this->assertSame(0, app(OrderStatusService::class)->autoCancelExpiredPayOSOrders());
        $this->assertSame(
            'Chờ xác nhận',
            DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai')
        );
        $this->assertSame(
            1,
            (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu')
        );
    }

    public function test_expired_payos_order_is_not_cancelled_when_cancel_response_keeps_link_open(): void
    {
        $orderId = $this->createOrder('Chờ xác nhận', 'payos');
        DB::table('donhang')
            ->where('DonHangID', $orderId)
            ->update(['ThoiHanThanhToan' => now()->subMinute()]);
        $variantId = $this->createProductAndVariant(10, 1);
        $this->createItem($orderId, $variantId, 1, 1);

        $openLink = $this->paymentLink(
            $orderId,
            1000,
            0,
            1000,
            PaymentLinkStatus::PENDING
        );
        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')
            ->once()
            ->with($orderId)
            ->andReturn($openLink);
        $payOS->shouldReceive('cancelPaymentLink')
            ->once()
            ->with($openLink->id)
            ->andReturn($openLink);
        $this->app->instance(PayOSService::class, $payOS);

        $this->assertSame(0, app(OrderStatusService::class)->autoCancelExpiredPayOSOrders());
        $this->assertSame(
            'Chờ xác nhận',
            DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai')
        );
        $this->assertSame(
            1,
            (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu')
        );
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

    public function test_repeating_receipt_confirmation_for_completed_order_returns_success(): void
    {
        $orderId = $this->createOrder('HoanThanh');

        $this->withSession(['NguoiDungID' => 7])
            ->post(route('order.receive', $orderId))
            ->assertRedirect(route('order.index'))
            ->assertSessionHas('success', 'Đơn hàng đã được xác nhận nhận hàng trước đó.');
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

    public function test_customer_can_confirm_receipt_for_paid_payos_order(): void
    {
        $orderId = $this->createOrder('DaGiao', 'payos', 'DaThanhToan');
        $variantId = $this->createProductAndVariant(10, 0, 2);
        $this->createItem($orderId, $variantId, 1, 1);

        $this->withSession(['NguoiDungID' => 7])
            ->post(route('order.receive', $orderId))
            ->assertRedirect(route('order.index'))
            ->assertSessionHas('success');

        $order = DB::table('donhang')->where('DonHangID', $orderId)->first();

        $this->assertSame('HoanThanh', $order->TrangThai);
        $this->assertSame('DaThanhToan', $order->TrangThaiThanhToan);
        $this->assertSame(3, (int) DB::table('sanpham')->where('SanPhamID', 1)->value('DaBan'));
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
            $table->string('MaDonHang')->nullable();
            $table->decimal('TongTien', 12, 0)->default(1000);
            $table->string('TrangThai');
            $table->string('PhuongThucThanhToan');
            $table->string('TrangThaiThanhToan');
            $table->string('MaThanhToan')->nullable();
            $table->dateTime('ThoiHanThanhToan')->nullable();
            $table->dateTime('ThoiGianThanhToan')->nullable();
            $table->dateTime('NgayTao')->nullable();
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
        $orderId = (int) DB::table('donhang')->insertGetId([
            'NguoiDungID' => 7,
            'MaDonHang' => '',
            'TongTien' => 1000,
            'TrangThai' => $status,
            'PhuongThucThanhToan' => $paymentMethod,
            'TrangThaiThanhToan' => $paymentStatus,
            'MaThanhToan' => null,
            'ThoiHanThanhToan' => null,
            'NgayTao' => now(),
            'NgayCapNhat' => now(),
        ]);

        $update = [
            'MaDonHang' => 'DH' . str_pad((string) $orderId, 3, '0', STR_PAD_LEFT),
        ];

        if ($paymentMethod === 'payos') {
            $update['MaThanhToan'] = (string) $orderId;
            $update['ThoiHanThanhToan'] = now()->addMinutes(15);
        }

        DB::table('donhang')->where('DonHangID', $orderId)->update($update);

        return $orderId;
    }

    private function paymentLink(
        int $orderCode,
        int $amount,
        int $amountPaid,
        int $amountRemaining,
        PaymentLinkStatus $status,
        array $transactions = []
    ): PaymentLink {
        return new PaymentLink(
            id: 'payos-link-' . $orderCode,
            orderCode: $orderCode,
            amount: $amount,
            amountPaid: $amountPaid,
            amountRemaining: $amountRemaining,
            status: $status,
            createdAt: now()->toIso8601String(),
            transactions: $transactions,
        );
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
