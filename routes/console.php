<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Services\OrderStatusService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    app(OrderStatusService::class)->autoCompleteDeliveredOrders();
})
    ->name('auto-complete-delivered-orders')
    ->everyMinute()
    ->withoutOverlapping(10);

Schedule::call(function (): void {
    app(OrderStatusService::class)->autoCancelExpiredPayOSOrders();
})
    ->name('auto-cancel-expired-payos-orders')
    ->everyMinute()
    ->withoutOverlapping(10);
