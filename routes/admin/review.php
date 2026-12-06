<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\ReviewController;

Route::prefix('admin/reviews')
    ->name('admin.review.')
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