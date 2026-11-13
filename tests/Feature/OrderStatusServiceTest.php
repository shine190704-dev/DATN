<?php

namespace Tests\Feature;

use App\Services\OrderStatusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderStatusServiceTest extends TestCase
{
    public function test_receiving_a_cod_order_marks_it_paid(): void
    {
        $this->createOrdersTable();
        $orderId = $this->createOrder('cod', 'Chưa thanh toán');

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
    }

    public function test_receiving_a_bank_transfer_order_does_not_change_its_payment_status(): void
    {
        $this->createOrdersTable();
        $orderId = $this->createOrder('bank_transfer', 'Chưa thanh toán');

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
        $this->assertSame('Chưa thanh toán', $order->TrangThaiThanhToan);
        $this->assertNull($order->ThoiGianThanhToan);
    }

    private function createOrdersTable(): void
    {
        Schema::create('donhang', function (Blueprint $table): void {
            $table->increments('DonHangID');
            $table->unsignedInteger('NguoiDungID');
            $table->string('TrangThai');
            $table->string('PhuongThucThanhToan');
            $table->string('TrangThaiThanhToan');
            $table->dateTime('ThoiGianThanhToan')->nullable();
            $table->dateTime('NgayCapNhat')->nullable();
        });
    }

    private function createOrder(string $paymentMethod, string $paymentStatus): int
    {
        return (int) DB::table('donhang')->insertGetId([
            'NguoiDungID' => 7,
            'TrangThai' => 'DaGiao',
            'PhuongThucThanhToan' => $paymentMethod,
            'TrangThaiThanhToan' => $paymentStatus,
        ]);
    }
}
