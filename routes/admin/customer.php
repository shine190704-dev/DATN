<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\CustomerController;

Route::prefix('admin/customers')
    ->name('admin.customer.')
    ->group(function () {

        // Danh sách khách hàng
        Route::get('/', [CustomerController::class, 'index'])
            ->name('index');

        // Xem chi tiết khách hàng
        Route::get('/{id}', [CustomerController::class, 'show'])
            ->whereNumber('id')
            ->name('show');

        // Khóa hoặc mở khóa tài khoản
        Route::patch('/{id}/status', [CustomerController::class, 'updateStatus'])
            ->whereNumber('id')
            ->name('updateStatus');
    });