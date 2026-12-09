<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AccountController;

Route::prefix('admin/profile')
    ->name('admin.account.')
    ->group(function () {

        // Hiển thị thông tin tài khoản cá nhân
        Route::get('/', [AccountController::class, 'index'])
            ->name('index');

        // Cập nhật thông tin cá nhân
        Route::put('/', [AccountController::class, 'update'])
            ->name('update');

        // Đổi mật khẩu - chỉ dành cho Admin
        Route::patch('/change-password', [
            AccountController::class,
            'changePassword'
        ])->name('changePassword');

    });
