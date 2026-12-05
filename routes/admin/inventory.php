<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\InventoryController;

// =========================================
// QUẢN LÝ KHO HÀNG
// =========================================
Route::prefix('admin/inventory')
    ->name('admin.inventory.')
    ->group(function () {

        // Hiển thị, tìm kiếm và lọc kho hàng
        Route::get('/', [InventoryController::class, 'index'])
            ->name('index');

    });