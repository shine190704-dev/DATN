<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Middleware\RequireActiveAdmin;

// QUẢN LÝ MÃ KHUYẾN MÃI: chỉ Admin đang hoạt động được xem, thêm, sửa và xóa.
Route::prefix('admin')
    ->name('admin.')
    ->middleware(RequireActiveAdmin::class)
    ->group(function () {

        Route::get('/promotion', [PromotionController::class, 'index'])
            ->name('promotion.index');

        Route::post('/promotion', [PromotionController::class, 'store'])
            ->name('promotion.store');

        Route::put('/promotion/{id}', [PromotionController::class, 'update'])
            ->name('promotion.update');

        Route::delete('/promotion/{id}', [PromotionController::class, 'destroy'])
            ->name('promotion.destroy');

    });
