<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\PurchaseController;

// QUẢN LÝ NHẬP HÀNG
Route::prefix('admin/purchase')
    ->name('admin.purchase.')
    ->group(function () {

        // Danh sách phiếu nhập
        Route::get('/', [PurchaseController::class, 'index'])
            ->name('index');

        // Nhập hàng
        Route::post('/', [PurchaseController::class, 'store'])
            ->name('store');

        // Xem chi tiết phiếu nhập
        Route::get('/{id}', [PurchaseController::class, 'show'])
            ->whereNumber('id')
            ->name('show');

    });