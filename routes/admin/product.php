<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Middleware\RequireActiveAdmin;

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

        // Xóa cả sản phẩm chỉ dành cho Admin. Quyền sửa sản phẩm và biến thể dùng kiểm tra riêng của Controller.
        Route::delete('/{id}', [ProductController::class, 'destroy'])
            ->whereNumber('id')
            ->middleware(RequireActiveAdmin::class)
            ->name('destroy');
    });
