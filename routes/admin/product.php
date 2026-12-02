<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\ProductController;

Route::prefix('admin/products')
    ->name('admin.product.')
    ->group(function () {

        // Hiển thị danh sách sản phẩm
        Route::get('/', [ProductController::class, 'index'])
            ->name('index');

        // Thêm sản phẩm mới
        Route::post('/', [ProductController::class, 'store'])
            ->name('store');

        // Lấy thông tin chi tiết sản phẩm
        Route::get('/{id}', [ProductController::class, 'show'])
            ->whereNumber('id')
            ->name('show');

        // Cập nhật sản phẩm
        Route::put('/{id}', [ProductController::class, 'update'])
            ->whereNumber('id')
            ->name('update');

        // Xóa sản phẩm
        Route::delete('/{id}', [ProductController::class, 'destroy'])
            ->whereNumber('id')
            ->name('destroy');
    });