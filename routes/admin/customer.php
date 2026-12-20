<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\CustomerController;

Route::prefix('admin/customers')
    ->name('admin.customer.')
    ->group(function () {

        // Admin và Nhân viên đang hoạt động được xem danh sách và chi tiết khách hàng.
        Route::get('/', [CustomerController::class, 'index'])
            ->name('index');

        // Xem chi tiết khách hàng
        Route::get('/{id}', [CustomerController::class, 'show'])
            ->whereNumber('id')
            ->name('show');

        // Cả khóa và mở khóa dùng cùng route. updateStatus() kiểm tra quyền Admin trước khi lưu.
        Route::patch('/{id}/status', [CustomerController::class, 'updateStatus'])
            ->whereNumber('id')
            ->name('updateStatus');
    });
