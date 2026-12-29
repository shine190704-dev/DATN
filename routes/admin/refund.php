<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\RefundController;

// RefundController kiểm tra Admin hoặc Nhân viên đang hoạt động ở từng route quản lý đổi trả.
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

        // Xác nhận đã nhận hàng trả về, nhập lại kho hàng còn bán được
        Route::post('/refund/{id}/receive', [RefundController::class, 'receive'])
            ->whereNumber('id')
            ->name('refund.receive');

        // Không đủ hàng để đổi: chuyển yêu cầu sang trả hàng hoàn tiền
        Route::post('/refund/{id}/convert-to-return', [RefundController::class, 'convertToReturn'])
            ->whereNumber('id')->name('refund.convert');

        // Xác nhận đã hoàn tiền: trừ đã bán, trừ doanh thu và hoàn thành yêu cầu
        Route::post('/refund/{id}/complete-return', [RefundController::class, 'completeReturn'])
            ->whereNumber('id')->name('refund.completeReturn');
    });
