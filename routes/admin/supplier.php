<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\SupplierController;

// SupplierController cho Admin và Nhân viên xem qua GET. Thêm, sửa và xóa yêu cầu quyền Admin.
Route::prefix('admin/suppliers')
    ->name('admin.supplier.')
    ->group(function () {

        // Hiển thị danh sách và tìm kiếm nhà cung cấp
        Route::get('/', [SupplierController::class, 'index'])
            ->name('index');

        // Thêm nhà cung cấp
        Route::post('/', [SupplierController::class, 'store'])
            ->name('store');

        // Lấy thông tin chi tiết nhà cung cấp
        Route::get('/{id}', [SupplierController::class, 'show'])
            ->whereNumber('id')
            ->name('show');

        // Cập nhật nhà cung cấp
        Route::put('/{id}', [SupplierController::class, 'update'])
            ->whereNumber('id')
            ->name('update');

        // Xóa nhà cung cấp
        Route::delete('/{id}', [SupplierController::class, 'destroy'])
            ->whereNumber('id')
            ->name('destroy');

    });
