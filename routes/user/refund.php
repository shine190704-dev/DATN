<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\user\Account\RefundController;

// Trang yêu cầu đổi trả của khách hàng
Route::get('/yeu-cau-hoan-tien', [RefundController::class, 'index'])
    ->name('refund.index');

// Khách gửi yêu cầu đổi trả kèm ảnh minh chứng
Route::post('/yeu-cau-hoan-tien', [RefundController::class, 'store'])
    ->name('refund.store');

// Xem chi tiết một yêu cầu đổi trả
Route::get('/yeu-cau-hoan-tien/{id}', [RefundController::class, 'show'])
    ->name('refund.show');

// Khách hủy yêu cầu khi đang chờ xử lý
Route::delete('/yeu-cau-hoan-tien/{id}', [RefundController::class, 'cancel'])
    ->name('refund.cancel');