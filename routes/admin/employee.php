<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\EmployeeController;

/*
|--------------------------------------------------------------------------
| QUẢN LÝ NHÂN VIÊN
|--------------------------------------------------------------------------
*/

Route::prefix('admin/employees')
    ->name('admin.employee.')
    ->group(function () {

        // Danh sách và tìm kiếm nhân viên
        Route::get('/', [EmployeeController::class, 'index'])
            ->name('index');

        // Thêm nhân viên
        Route::post('/', [EmployeeController::class, 'store'])
            ->name('store');

        // Xem chi tiết nhân viên
        Route::get('/{id}', [EmployeeController::class, 'show'])
            ->whereNumber('id')
            ->name('show');

        // Cập nhật thông tin nhân viên
        Route::put('/{id}', [EmployeeController::class, 'update'])
            ->whereNumber('id')
            ->name('update');

        // Khóa và mở khóa tài khoản
        Route::patch('/{id}/status', [EmployeeController::class, 'updateStatus'])
            ->whereNumber('id')
            ->name('updateStatus');

        // Đặt lại mật khẩu nhân viên
        Route::patch('/{id}/reset-password', [EmployeeController::class, 'resetPassword'])
            ->whereNumber('id')
            ->name('resetPassword');
    });