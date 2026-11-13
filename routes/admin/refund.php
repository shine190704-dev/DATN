<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\RefundController;

// QUẢN LÝ YÊU CẦU HOÀN TIỀN
Route::prefix('admin')
    ->name('admin.')
    ->group(function () {

        // Danh sách yêu cầu hoàn tiền
        Route::get('/refund', [RefundController::class, 'index'])
            ->name('refund.index');

        // Lấy thông tin chi tiết để hiển thị popup
        Route::get('/refund/{id}', [RefundController::class, 'show'])
            ->whereNumber('id')
            ->name('refund.show');

        // Duyệt yêu cầu hoàn tiền
        Route::post('/refund/{id}/approve', [RefundController::class, 'approve'])
            ->whereNumber('id')
            ->name('refund.approve');

        // Từ chối yêu cầu hoàn tiền
        Route::post('/refund/{id}/reject', [RefundController::class, 'reject'])
            ->whereNumber('id')
            ->name('refund.reject');
    });
