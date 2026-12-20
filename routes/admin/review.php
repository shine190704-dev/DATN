<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Middleware\RequireActiveAdmin;

// Mọi route trong nhóm quản lý đánh giá đều yêu cầu Admin, kể cả danh sách và chi tiết.
// Các route khách hàng viết và xem đánh giá được khai báo riêng.
Route::prefix('admin/reviews')
    ->name('admin.review.')
    ->middleware(RequireActiveAdmin::class)
    ->group(function () {

        // Danh sách đánh giá
        Route::get('/', [ReviewController::class, 'index'])
            ->name('index');

        // Xem chi tiết đánh giá
        Route::get('/{id}', [ReviewController::class, 'show'])
            ->whereNumber('id')
            ->name('show');

        // Ẩn hoặc hiện lại đánh giá
        Route::patch('/{id}/status', [ReviewController::class, 'updateStatus'])
            ->whereNumber('id')
            ->name('updateStatus');

    });
