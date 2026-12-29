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
use PayOS\Models\V2\PaymentRequests\Transaction;
use PayOS\Models\Webhooks\WebhookData;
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

    public function test_cod_confirmation_keeps_stock_reserved_until_shipping(): void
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
        $this->assertSame(10, (int) DB::table('bienthe')->where('BienTheID', $adminVariantId)->value('SoLuong'));
        $this->assertSame(2, (int) DB::table('bienthe')->where('BienTheID', $adminVariantId)->value('SoLuongTamGiu'));
        $this->assertSame(8, (int) DB::table('bienthe')->where('BienTheID', $employeeVariantId)->value('SoLuong'));
        $this->assertSame(1, (int) DB::table('bienthe')->where('BienTheID', $employeeVariantId)->value('SoLuongTamGiu'));
        $this->assertSame(4, DB::table('lichsudonhang')->count());
        $this->assertSame(2, DB::table('nhatkyhethong')->count());

        $this->assertFalse($service->change($adminOrderId, 'DaXacNhan', 'Admin', null, 8));
        $this->assertSame(4, DB::table('lichsudonhang')->count());
        $this->assertTrue($service->change($adminOrderId, 'DangGiao', 'Admin', null, 8));
        $this->assertFalse($service->change($adminOrderId, 'DangGiao', 'Admin', null, 8));
        $this->assertSame(8, (int) DB::table('bienthe')->where('BienTheID', $adminVariantId)->value('SoLuong'));
        $this->assertSame(0, (int) DB::table('bienthe')->where('BienTheID', $adminVariantId)->value('SoLuongTamGiu'));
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

    public function test_cancelling_an_order_returns_its_coupon_to_the_customer(): void
    {
        $service = app(OrderStatusService::class);

        foreach ([['khach_hang', 7], ['admin', 8], ['nhan_vien', 9]] as [$actor, $actorId]) {
            $orderId = $this->createOrderWithCoupon();
            $this->assertTrue($service->change($orderId, 'DaHuy', $actor, null, $actorId));
            $this->assertCoupons(usedByOwner: false);
            $this->assertSame(1, (int) DB::table('donhang')->where('DonHangID', $orderId)->value('MaGiamGiaID'));
        }
    }

    public function test_expired_payos_order_returns_its_coupon_only_when_it_is_really_cancelled(): void
    {
        $orderId = $this->createOrderWithCoupon('payos');
        DB::table('donhang')->where('DonHangID', $orderId)->update(['ThoiHanThanhToan' => now()->subMinute()]);
        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')->twice()->andReturn(
            $this->paymentLink($orderId, 1000, 500, 500, PaymentLinkStatus::UNDERPAID),
            $this->paymentLink($orderId, 1000, 0, 1000, PaymentLinkStatus::EXPIRED),
        );
        $this->app->instance(PayOSService::class, $payOS);
        $service = app(OrderStatusService::class);

        $this->assertSame(0, $service->autoCancelExpiredPayOSOrders());
        $this->assertCoupons(usedByOwner: true);
        $this->assertSame(1, $service->autoCancelExpiredPayOSOrders());
        $this->assertCoupons(usedByOwner: false);
    }

    public function test_coupon_stays_used_when_the_order_is_completed_or_cancelling_is_refused(): void
    {
        $service = app(OrderStatusService::class);
        $orderId = $this->createOrderWithCoupon();

        $this->assertFalse($service->change($orderId, 'DaHuy', 'khach_hang', null, 10));
        foreach (['DaXacNhan', 'DangGiao'] as $status) {
            $this->assertTrue($service->change($orderId, $status, 'admin', null, 8));
        }
        $this->assertFalse($service->change($orderId, 'DaHuy', 'admin', null, 8));
        $this->assertTrue($service->change($orderId, 'DaGiao', 'admin', null, 8));
        $this->assertTrue($service->change($orderId, 'HoanThanh', 'khach_hang', null, 7));
        $this->assertCoupons(usedByOwner: true);
    }

    private function createOrderWithCoupon(string $paymentMethod = 'cod'): int
    {
        $orderId = $this->createOrder('MoiTao', $paymentMethod);
        $variantId = $this->createProductAndVariant(10, 1);
        $productId = (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SanPhamID');
        $this->createItem($orderId, $variantId, $productId, 1);
        DB::table('donhang')->where('DonHangID', $orderId)->update(['MaGiamGiaID' => 1]);
        // Khách 10 cũng có mã này, mã 2 là mã khác của khách 7: cả hai không được thay đổi.
        DB::table('capmagiamgia')->delete();
        DB::table('capmagiamgia')->insert(array_map(
            fn (array $row) => ['NguoiDungID' => $row[0], 'MaGiamGiaID' => $row[1], 'DaSuDung' => 1, 'NgaySuDung' => now()],
            [[7, 1], [10, 1], [7, 2]]
        ));

        return $orderId;
    }

    private function assertCoupons(bool $usedByOwner): void
    {
        $coupons = DB::table('capmagiamgia')->orderBy('CapMaGiamGiaID')->get();
        $this->assertSame([(int) $usedByOwner, 1, 1], $coupons->pluck('DaSuDung')->map(intval(...))->all());
        $this->assertSame($usedByOwner, $coupons[0]->NgaySuDung !== null);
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
        $expiredOrderId = $this->createOrder('DaHuy', 'payos', DonHang::EXPIRED_PAYMENT);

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

        $this->assertCount(3, $allOrdersView->getData()['orders']->getCollection());
        $this->assertSame(2, $allOrdersView->getData()['counts']['new']);
        $this->assertSame(3, $allOrdersView->getData()['counts']['all']);
        $this->assertNotContains($unpaidOrderId, $allOrdersView->getData()['orders']->getCollection()->pluck('DonHangID'));
        $this->assertContains($partialOrderId, $allOrdersView->getData()['orders']->getCollection()->pluck('DonHangID'));
        $this->assertNotContains($hiddenOrderId, $allOrdersView->getData()['orders']->getCollection()->pluck('DonHangID'));
        $this->assertNotContains($expiredOrderId, $allOrdersView->getData()['orders']->getCollection()->pluck('DonHangID'));
    }

    public function test_admin_new_filter_matches_tab_when_orders_are_awaiting_confirmation(): void
    {
        $awaitingId = $this->createOrder('ChoXacNhan');
        $legacyAwaitingId = $this->createOrder('Chờ xác nhận');

        $this->withoutVite()->withSession(['AdminNguoiDungID' => 8, 'AdminVaiTro' => 'Admin']);

        foreach (['new', 'created'] as $status) {
            $response = $this->get(route('admin.order.index', ['status' => $status]))
                ->assertOk()
                ->assertSee('<option value="new" selected>Đơn mới</option>', false);
            $orders = $response->viewData('orders');

            $this->assertSame($response->viewData('counts')['new'], $orders->total());
            $this->assertEqualsCanonicalizing([$awaitingId, $legacyAwaitingId], $orders->pluck('DonHangID')->all());
        }
    }

    public function test_admin_order_list_combines_status_and_payment_method_with_search_and_pagination(): void
    {
        DB::connection()->getPdo()->sqliteCreateFunction(
            'CONCAT_WS',
            fn ($separator, ...$values) => implode($separator, array_filter($values, fn ($value) => $value !== null))
        );

        for ($i = 0; $i < 11; $i++) {
            $this->createOrder('DaXacNhan', ' COD ', $i % 2 === 0 ? 'Chưa thanh toán' : 'unpaid');
        }
        $this->createOrder('DaGiao', 'cod', 'ChuaThanhToan');
        $onlineOrderId = $this->createOrder('DaXacNhan', 'payos', 'paid');
        $this->createOrder('DaXacNhan', 'payos', 'ChuaThanhToan');
        $createdId = $this->createOrder('MoiTao');
        $awaitingId = $this->createOrder('ChoXacNhan');
        $legacyAwaitingId = $this->createOrder('Chờ xác nhận');

        $this->withoutVite()->withSession(['AdminNguoiDungID' => 8, 'AdminVaiTro' => 'Admin']);

        $filters = ['search' => 'DH', 'payment_method' => 'cod'];
        $response = $this->get(route('admin.order.index', ['status' => 'confirmed', ...$filters]))
            ->assertOk()
            ->assertSee('Phương thức thanh toán')
            ->assertSee('Trạng thái đơn hàng')
            ->assertDontSee('Đơn mới và chờ xác nhận')
            ->assertDontSee('<option value="awaiting_confirmation"', false)
            ->assertSee('<option value="delivered"', false)
            ->assertSee(route('admin.order.index', ['status' => 'delivered', ...$filters]));

        $orders = $response->viewData('orders');
        $this->assertSame(11, $orders->total());
        $this->assertSame(11, $response->viewData('counts')['confirmed']);
        $this->assertSame(1, $response->viewData('counts')['delivered']);
        $this->assertStringContainsString('status=confirmed&search=DH&payment_method=cod&page=2', $orders->nextPageUrl());
        $this->assertCount(1, $this->get($orders->nextPageUrl())->assertOk()->viewData('orders')->items());

        $online = $this->get(route('admin.order.index', ['payment_method' => 'online']))
            ->assertOk()
            ->viewData('orders');
        $this->assertSame([$onlineOrderId], $online->pluck('DonHangID')->all());

        $created = $this->get(route('admin.order.index', ['status' => 'created']))->assertOk();
        $this->assertSame('new', $created->viewData('activeTab'));
        $this->assertEqualsCanonicalizing(
            [$createdId, $awaitingId, $legacyAwaitingId],
            $created->viewData('orders')->pluck('DonHangID')->all()
        );

        $awaiting = $this->get(route('admin.order.index', ['status' => 'awaiting_confirmation']))->assertOk();
        $this->assertSame('new', $awaiting->viewData('activeTab'));
        $this->assertEqualsCanonicalizing(
            [$awaitingId, $legacyAwaitingId],
            $awaiting->viewData('orders')->pluck('DonHangID')->all()
        );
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

    public function test_payos_deducts_stock_once_at_full_payment_and_counts_sales_at_completion(): void
    {
        $orderID = $this->createOrder('MoiTao', 'payos');
        $variantID = $this->createProductAndVariant(10, 5);
        $this->createItem($orderID, $variantID, 1, 2);
        $time = now()->toIso8601String();
        $partial = new Transaction('part', 400, '123', 'Test', $time);
        $final = new Transaction('last', 600, '123', 'Test', $time);
        $partialLink = $this->paymentLink($orderID, 1000, 400, 600, PaymentLinkStatus::UNDERPAID, [$partial]);
        $paidLink = $this->paymentLink($orderID, 1000, 1000, 0, PaymentLinkStatus::PAID, [$partial, $final]);
        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')->times(5)->with($orderID)
            ->andReturn($partialLink, $paidLink, $paidLink, $paidLink, $paidLink);
        $payOS->shouldReceive('verifyWebhook')->times(3)->andReturn(
            new WebhookData($orderID, 400, 'Test', '123', 'part', $time, 'VND', $paidLink->id, '00', 'OK'),
            new WebhookData($orderID, 600, 'Test', '123', 'last', $time, 'VND', $paidLink->id, '00', 'OK')
        );
        $this->app->instance(PayOSService::class, $payOS);
        $stock = fn () => DB::table('bienthe')->where('BienTheID', $variantID)->first();
        $sold = fn () => (int) DB::table('sanpham')->where('SanPhamID', 1)->value('DaBan');

        $this->postJson(route('payos.webhook'))->assertNoContent();
        $this->assertSame(DonHang::PARTIALLY_PAID, DonHang::findOrFail($orderID)->TrangThaiThanhToan);
        $this->assertSame([10, 5], [(int) $stock()->SoLuong, (int) $stock()->SoLuongTamGiu]);

        $this->postJson(route('payos.webhook'))->assertNoContent();
        $this->assertSame('DaThanhToan', DonHang::findOrFail($orderID)->TrangThaiThanhToan);
        $this->assertSame([8, 3], [(int) $stock()->SoLuong, (int) $stock()->SoLuongTamGiu]);
        $this->assertSame(0, $sold());

        $this->postJson(route('payos.webhook'))->assertNoContent();
        $this->withSession(['NguoiDungID' => 7])->get(route('payos.return', ['orderCode' => $orderID]))
            ->assertRedirect(route('order.index'))->assertSessionHas('success');
        $this->assertSame(1, DB::table('lichsudonhang')->where('DonHangID', $orderID)->count());

        $service = app(OrderStatusService::class);
        $this->assertTrue($service->change($orderID, 'DaXacNhan', 'admin', null, 8));
        $this->assertSame([8, 3], [(int) $stock()->SoLuong, (int) $stock()->SoLuongTamGiu]);
        $this->assertSame(0, $sold());
        $this->assertTrue($service->change($orderID, 'DangGiao', 'admin', null, 8));
        $this->assertTrue($service->change($orderID, 'DaGiao', 'admin', null, 8));
        $this->assertTrue($service->change($orderID, 'HoanThanh', 'khach_hang', null, 7));
        $this->assertFalse($service->change($orderID, 'HoanThanh', 'khach_hang', null, 7));
        $this->assertSame(2, $sold());
    }

    public function test_legacy_paid_payos_order_still_consumes_its_reservation_on_first_confirmation(): void
    {
        $orderID = $this->createOrder('MoiTao', 'payos', 'DaThanhToan');
        $variantID = $this->createProductAndVariant(10, 2);
        $this->createItem($orderID, $variantID, 1, 2);
        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')->once()->with($orderID)
            ->andReturn($this->paymentLink($orderID, 1000, 1000, 0, PaymentLinkStatus::PAID));
        $this->app->instance(PayOSService::class, $payOS);

        $service = app(OrderStatusService::class);
        $this->assertTrue($service->change($orderID, 'DaXacNhan', 'admin', null, 8));
        $this->assertFalse($service->change($orderID, 'DaXacNhan', 'admin', null, 8));
        $stock = DB::table('bienthe')->where('BienTheID', $variantID)->first();
        $this->assertSame([8, 0], [(int) $stock->SoLuong, (int) $stock->SoLuongTamGiu]);
    }

    public function test_paid_webhook_rolls_back_stock_and_history_when_stock_or_payment_cannot_be_saved(): void
    {
        config(['logging.default' => 'null']);
        $orderID = $this->createOrder('MoiTao', 'payos');
        $validVariantID = $this->createProductAndVariant(10, 2);
        $invalidVariantID = $this->createProductAndVariant(10, 0);
        $this->createItem($orderID, $validVariantID, 1, 2);
        $this->createItem($orderID, $invalidVariantID, 2, 1);
        $time = now()->toIso8601String();
        $transaction = new Transaction('paid', 1000, '123', 'Test', $time);
        $link = $this->paymentLink($orderID, 1000, 1000, 0, PaymentLinkStatus::PAID, [$transaction]);
        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')->twice()->with($orderID)->andReturn($link);
        $payOS->shouldReceive('verifyWebhook')->twice()->andReturn(
            new WebhookData($orderID, 1000, 'Test', '123', 'paid', $time, 'VND', $link->id, '00', 'OK')
        );
        $this->app->instance(PayOSService::class, $payOS);

        $this->postJson(route('payos.webhook'))->assertServerError();
        $this->assertSame('Chưa thanh toán', DonHang::findOrFail($orderID)->TrangThaiThanhToan);
        $this->assertSame(0, DB::table('lichsudonhang')->count());
        $stock = DB::table('bienthe')->where('BienTheID', $validVariantID)->first();
        $this->assertSame([10, 2], [(int) $stock->SoLuong, (int) $stock->SoLuongTamGiu]);

        DB::table('bienthe')->where('BienTheID', $invalidVariantID)->update(['SoLuongTamGiu' => 1]);
        DB::unprepared("CREATE TRIGGER reject_payment_update BEFORE UPDATE OF TrangThaiThanhToan ON donhang
            BEGIN SELECT RAISE(ABORT, 'Mock payment update failure'); END");

        $this->postJson(route('payos.webhook'))->assertServerError();
        $this->assertSame('Chưa thanh toán', DonHang::findOrFail($orderID)->TrangThaiThanhToan);
        $this->assertSame(0, DB::table('lichsudonhang')->count());
        $stock = DB::table('bienthe')->where('BienTheID', $validVariantID)->first();
        $this->assertSame([10, 2], [(int) $stock->SoLuong, (int) $stock->SoLuongTamGiu]);
    }

    public function test_customer_can_cancel_confirmed_cod_and_shipped_order_cannot_be_canceled(): void
    {
        $orderID = $this->createOrder('MoiTao');
        $variantID = $this->createProductAndVariant(10, 4);
        $this->createItem($orderID, $variantID, 1, 2);
        $shippedID = $this->createOrder('MoiTao');
        $this->createItem($shippedID, $variantID, 1, 2);
        $service = app(OrderStatusService::class);

        $this->assertTrue($service->change($orderID, 'DaXacNhan', 'admin', null, 8));
        $this->assertTrue($service->change($orderID, 'DaHuy', 'khach_hang', null, 7));
        $this->assertFalse($service->change($orderID, 'DaHuy', 'nhan_vien', null, 9));
        $this->assertFalse($service->change($orderID, 'DaHuy', 'admin', null, 8));
        $stock = DB::table('bienthe')->where('BienTheID', $variantID)->first();
        $this->assertSame([10, 2], [(int) $stock->SoLuong, (int) $stock->SoLuongTamGiu]);

        $this->assertTrue($service->change($shippedID, 'DaXacNhan', 'admin', null, 8));
        $this->assertTrue($service->change($shippedID, 'DangGiao', 'admin', null, 8));
        $this->assertFalse($service->change($shippedID, 'DaHuy', 'admin', null, 8));
        $stock = DB::table('bienthe')->where('BienTheID', $variantID)->first();
        $this->assertSame([8, 0], [(int) $stock->SoLuong, (int) $stock->SoLuongTamGiu]);
    }

    public function test_legacy_confirmed_cod_stock_is_not_deducted_twice_on_shipping_or_cancellation(): void
    {
        $service = app(OrderStatusService::class);
        $shippingOrder = $this->createOrder('DaXacNhan');
        $shippingVariant = $this->createProductAndVariant(8, 0);
        $this->createItem($shippingOrder, $shippingVariant, 1, 2);
        DB::table('lichsudonhang')->insert(['DonHangID' => $shippingOrder, 'TrangThaiCu' => 'MoiTao',
            'TrangThaiMoi' => 'DaXacNhan', 'NgayCapNhat' => now(), 'NguoiThayDoiID' => 8]);
        $this->assertTrue($service->change($shippingOrder, 'DangGiao', 'admin', null, 8));
        $stock = DB::table('bienthe')->where('BienTheID', $shippingVariant)->first();
        $this->assertSame([8, 0], [(int) $stock->SoLuong, (int) $stock->SoLuongTamGiu]);

        $cancelOrder = $this->createOrder('DaXacNhan');
        $cancelVariant = $this->createProductAndVariant(8, 0);
        $this->createItem($cancelOrder, $cancelVariant, 2, 2);
        DB::table('lichsudonhang')->insert(['DonHangID' => $cancelOrder, 'TrangThaiCu' => 'MoiTao',
            'TrangThaiMoi' => 'DaXacNhan', 'NgayCapNhat' => now(), 'NguoiThayDoiID' => 8]);
        $this->assertTrue($service->change($cancelOrder, 'DaHuy', 'khach_hang', null, 7));
        $stock = DB::table('bienthe')->where('BienTheID', $cancelVariant)->first();
        $this->assertSame([10, 0], [(int) $stock->SoLuong, (int) $stock->SoLuongTamGiu]);
    }

    public function test_admin_can_cancel_confirmed_cod_and_only_release_its_reservation(): void
    {
        $orderId = $this->createOrder('MoiTao');
        $variantId = $this->createProductAndVariant(10, 3);
        $this->createItem($orderId, $variantId, 1, 2);
        $service = app(OrderStatusService::class);

        $this->assertTrue($service->change($orderId, 'DaXacNhan', 'admin', null, 8));
        $this->assertTrue($service->change($orderId, 'DaHuy', 'admin', null, 8));
        $this->assertFalse($service->change($orderId, 'DangGiao', 'admin', null, 8));
        $stock = DB::table('bienthe')->where('BienTheID', $variantId)->first();
        $this->assertSame([10, 1], [(int) $stock->SoLuong, (int) $stock->SoLuongTamGiu]);
    }

    public function test_cod_shipping_fails_without_changing_stock_when_reservation_is_inconsistent(): void
    {
        $orderId = $this->createOrder('MoiTao');
        $firstVariant = $this->createProductAndVariant(10, 2);
        $secondVariant = $this->createProductAndVariant(10, 1);
        $this->createItem($orderId, $firstVariant, 1, 2);
        $this->createItem($orderId, $secondVariant, 2, 1);
        $service = app(OrderStatusService::class);

        $this->assertTrue($service->change($orderId, 'DaXacNhan', 'admin', null, 8));
        DB::table('bienthe')->where('BienTheID', $secondVariant)->update(['SoLuongTamGiu' => 0]);
        $this->assertFalse($service->change($orderId, 'DangGiao', 'admin', null, 8));
        $first = DB::table('bienthe')->where('BienTheID', $firstVariant)->first();
        $this->assertSame([10, 2], [(int) $first->SoLuong, (int) $first->SoLuongTamGiu]);
        $this->assertSame('DaXacNhan', DB::table('donhang')->where('DonHangID', $orderId)->value('TrangThai'));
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
            ->andReturn($cancelledLink);
        $payOS->shouldNotReceive('cancelPaymentLink');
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

    public function test_payos_cancel_callback_for_pending_link_leaves_cancellation_to_the_customer(): void
    {
        $orderId = $this->createOrder('MoiTao', 'payos');
        $variantId = $this->createProductAndVariant(10, 1);
        $this->createItem($orderId, $variantId, 1, 1);
        $pendingLink = $this->paymentLink($orderId, 1000, 0, 1000, PaymentLinkStatus::PENDING);
        $cancelledLink = $this->paymentLink($orderId, 1000, 0, 1000, PaymentLinkStatus::CANCELLED);
        $payOS = Mockery::mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')->twice()->with($orderId)->andReturn($pendingLink);
        $payOS->shouldReceive('cancelPaymentLink')->once()->with($pendingLink->id)->andReturn($cancelledLink);
        $this->app->instance(PayOSService::class, $payOS);

        $this->withSession(['NguoiDungID' => 7])
            ->get(route('payos.cancel', ['orderCode' => $orderId, 'cancel' => 'true']))
            ->assertRedirect(route('order.index', ['payment' => $orderId]));
        $this->assertSame('MoiTao', DonHang::findOrFail($orderId)->TrangThai);

        $this->post(route('order.cancel', $orderId))->assertRedirect(route('order.index'))->assertSessionHas('success');
        $this->assertSame(DonHang::CANCELLED_PAYMENT, DonHang::findOrFail($orderId)->TrangThaiThanhToan);
        $this->assertSame(0, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuongTamGiu'));
    }

    public function test_legacy_payos_callbacks_switch_to_the_configured_local_host(): void
    {
        config(['app.url' => 'http://127.0.0.1:8000']);

        foreach (['return', 'cancel'] as $action) {
            $this->get('http://localhost:8000/payos/' . $action . '?orderCode=39&cancel=true')
                ->assertRedirect('http://127.0.0.1:8000/payos/' . $action . '?orderCode=39&cancel=true');
        }
    }

    public function test_customer_payment_prompt_shows_only_actions_available_for_the_selected_order(): void
    {
        $this->withoutVite();
        $order = DonHang::findOrFail($this->createOrder('MoiTao', 'payos'));
        $order->items = collect();
        $render = function (int $paymentID) use ($order): string {
            $this->app->instance('request', Request::create('/don-hang-cua-toi', 'GET', ['payment' => $paymentID]));

            return view('user.account.orders', [
                'orders' => collect([$order]),
                'danhMucs' => collect(),
                'orderCounts' => [],
                'search' => '',
                'user' => null,
            ])->render();
        };

        $html = $render($order->DonHangID);
        $this->assertStringContainsString('id="payOSPaymentDialog"', $html);
        $this->assertStringContainsString(route('payos.continue', $order->DonHangID), $html);
        $this->assertStringContainsString('Hủy thanh toán</button>', $html);
        $this->assertStringNotContainsString('id="payOSPaymentDialog"', $render($order->DonHangID + 1));

        $order->TrangThaiThanhToan = DonHang::PARTIALLY_PAID;
        $html = $render($order->DonHangID);
        $this->assertStringContainsString('id="payOSPaymentDialog"', $html);
        $this->assertStringNotContainsString('Hủy thanh toán</button>', $html);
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
        // Nhật ký hệ thống chỉ dành cho Admin và Nhân viên, thao tác của khách nằm trong lịch sử đơn.
        $this->assertSame(0, DB::table('nhatkyhethong')->count());
        $this->assertSame(7, (int) DB::table('lichsudonhang')->value('NguoiThayDoiID'));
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

        $this->assertNotNull($systemUser);
        $this->assertSame('HeThong', $systemUser->VaiTro);
        $this->assertSame('VoHieuHoa', $systemUser->TrangThai);
        $this->assertSame('HoanThanh', $order->TrangThai);
        $this->assertSame(5, (int) DB::table('sanpham')->where('SanPhamID', 1)->value('DaBan'));
        $this->assertSame(10, (int) DB::table('bienthe')->where('BienTheID', $variantId)->value('SoLuong'));
        $this->assertSame(2, DB::table('lichsudonhang')->count());
        $this->assertSame((int) $systemUser->NguoiDungID, (int) $latestHistory->NguoiThayDoiID);
        $this->assertSame(0, DB::table('nhatkyhethong')->count());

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
            $table->string('TenNguoiNhan')->nullable();
            $table->string('SoDienThoaiNguoiNhan')->nullable();
            $table->decimal('TongTien', 12, 0)->default(1000);
            $table->string('TrangThai');
            $table->string('PhuongThucThanhToan');
            $table->string('TrangThaiThanhToan');
            $table->string('MaThanhToan')->nullable();
            $table->string('MaGiaoDich')->nullable();
            $table->unsignedInteger('MaGiamGiaID')->nullable();
            $table->dateTime('ThoiHanThanhToan')->nullable();
            $table->dateTime('ThoiGianThanhToan')->nullable();
            $table->dateTime('NgayTao')->nullable();
            $table->dateTime('NgayCapNhat')->nullable();
        });

        Schema::create('capmagiamgia', function (Blueprint $table): void {
            $table->increments('CapMaGiamGiaID');
            $table->unsignedInteger('NguoiDungID');
            $table->unsignedInteger('MaGiamGiaID');
            $table->boolean('DaSuDung')->default(false);
            $table->dateTime('NgaySuDung')->nullable();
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

        Schema::create('yeucaudoitra', function (Blueprint $table): void {
            $table->increments('YeuCauDoiTraID');
            $table->unsignedInteger('DonHangID');
            $table->string('LoaiYeuCau', 30);
            $table->string('TrangThai', 30);
        });

        Schema::create('chitietyeucaudoitra', function (Blueprint $table): void {
            $table->increments('ChiTietYeuCauDoiTraID');
            $table->unsignedInteger('YeuCauDoiTraID');
            $table->unsignedInteger('ChiTietDonHangID');
            $table->unsignedInteger('SoLuongDoiTra');
            $table->unsignedInteger('SoLuongDaNhan')->default(0);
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
