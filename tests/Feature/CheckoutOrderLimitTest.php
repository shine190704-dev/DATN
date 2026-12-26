<?php

namespace Tests\Feature;

use App\Services\CheckoutOrderLimit;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CheckoutOrderLimitTest extends TestCase
{
    private const PAYOS_MESSAGE = 'Bạn đang có đơn hàng chờ thanh toán. Vui lòng hoàn tất thanh toán hoặc hủy đơn hàng trước khi tiếp tục đặt hàng.';
    private const COD_MESSAGE = 'Bạn đã có 3 đơn hàng đang chờ xác nhận. Vui lòng chờ cửa hàng xử lý hoặc hủy đơn hàng trước khi tiếp tục đặt hàng.';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-26 12:00:00');

        Schema::dropIfExists('donhang');
        Schema::dropIfExists('nguoidung');

        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
        });
        Schema::create('donhang', function (Blueprint $table): void {
            $table->increments('DonHangID');
            $table->unsignedInteger('NguoiDungID');
            $table->string('PhuongThucThanhToan');
            $table->string('TrangThai');
            $table->string('TrangThaiThanhToan');
            $table->dateTime('ThoiHanThanhToan')->nullable();
            $table->dateTime('NgayTao')->nullable();
        });

        DB::table('nguoidung')->insert([['NguoiDungID' => 1], ['NguoiDungID' => 2]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_payos_blocks_one_unpaid_unexpired_order_but_allows_paid_cancelled_or_expired_orders(): void
    {
        $id = $this->createOrder('payos', 'Chờ xác nhận', 'Chưa thanh toán', now()->addMinutes(15));
        $this->assertBlocked('payos', self::PAYOS_MESSAGE);

        DB::table('donhang')->where('DonHangID', $id)->update(['TrangThaiThanhToan' => 'DaThanhToan']);
        $this->assertAllowed('payos');

        DB::table('donhang')->where('DonHangID', $id)->update([
            'TrangThai' => 'DaHuy',
            'TrangThaiThanhToan' => 'Chưa thanh toán',
        ]);
        $this->assertAllowed('payos');

        DB::table('donhang')->where('DonHangID', $id)->update([
            'TrangThai' => 'Chờ xác nhận',
            'ThoiHanThanhToan' => now()->subSecond(),
        ]);
        $this->assertAllowed('payos');
    }

    public function test_payos_pending_limit_is_scoped_to_the_customer_account(): void
    {
        $this->createOrder('payos', 'Chờ xác nhận', 'Chưa thanh toán', now()->addMinutes(15), 2);

        $this->assertAllowed('payos', 1);
        $this->assertBlocked('payos', self::PAYOS_MESSAGE, 2);
    }

    public function test_legacy_payos_order_without_expiry_or_creation_time_still_counts_as_pending(): void
    {
        $this->createOrder('payos', 'Chờ xác nhận', 'Chưa thanh toán');

        $this->assertBlocked('payos', self::PAYOS_MESSAGE);
    }

    public function test_cod_blocks_the_fourth_pending_confirmation_order_and_reopens_after_confirmation_or_cancellation(): void
    {
        $first = $this->createOrder('cod', 'Chờ xác nhận', 'Chưa thanh toán');
        $this->createOrder('cod', 'Chờ xác nhận', 'Chưa thanh toán');
        $this->createOrder('cod', 'Chờ xác nhận', 'Chưa thanh toán');

        $this->assertBlocked('cod', self::COD_MESSAGE);

        DB::table('donhang')->where('DonHangID', $first)->update(['TrangThai' => 'DaXacNhan']);
        $this->assertAllowed('cod');

        DB::table('donhang')->where('DonHangID', $first)->update(['TrangThai' => 'DaHuy']);
        $this->assertAllowed('cod');
    }

    public function test_second_payos_submission_is_blocked_after_the_first_order_commits(): void
    {
        $this->assertAllowed('payos');

        DB::table('donhang')->insert([
            'NguoiDungID' => 1,
            'PhuongThucThanhToan' => 'payos',
            'TrangThai' => 'Chờ xác nhận',
            'TrangThaiThanhToan' => 'Chưa thanh toán',
            'ThoiHanThanhToan' => now()->addMinutes(15),
            'NgayTao' => now(),
        ]);

        $this->assertBlocked('payos', self::PAYOS_MESSAGE);
    }

    public function test_order_limit_check_requires_an_active_transaction_for_the_customer_lock(): void
    {
        try {
            app(CheckoutOrderLimit::class)->assertCanCreate(1, 'payos');
            $this->fail('Expected the limit service to require a transaction.');
        } catch (\LogicException $exception) {
            $this->assertSame('Order limits must be checked inside the order transaction.', $exception->getMessage());
        }
    }

    private function assertAllowed(string $method, int $userId = 1): void
    {
        DB::transaction(fn () => app(CheckoutOrderLimit::class)->assertCanCreate($userId, $method));
        $this->assertTrue(true);
    }

    private function assertBlocked(string $method, string $message, int $userId = 1): void
    {
        try {
            DB::transaction(fn () => app(CheckoutOrderLimit::class)->assertCanCreate($userId, $method));
        } catch (ValidationException $exception) {
            $this->assertSame($message, $exception->errors()['order'][0]);
            return;
        }

        $this->fail('Expected the customer order limit to reject this order.');
    }

    private function createOrder(
        string $method,
        string $status,
        string $paymentStatus,
        ?Carbon $deadline = null,
        int $userId = 1
    ): int {
        return (int) DB::table('donhang')->insertGetId([
            'NguoiDungID' => $userId,
            'PhuongThucThanhToan' => $method,
            'TrangThai' => $status,
            'TrangThaiThanhToan' => $paymentStatus,
            'ThoiHanThanhToan' => $deadline,
            'NgayTao' => now(),
        ]);
    }
}
