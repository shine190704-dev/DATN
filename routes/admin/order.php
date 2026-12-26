<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Middleware\RequireActiveAdmin;

Route::prefix('admin/orders')
    ->name('admin.order.')
    ->group(function () {

        // Danh sách đơn hàng
        Route::get('/', [OrderController::class, 'index'])
            ->name('index');

        // Đồng bộ token với phiên quản trị hiện tại
        Route::get('/csrf-token', [OrderController::class, 'csrfToken'])
            ->name('csrfToken');

        // Tìm kiếm khách hàng
        Route::get('/search-customers', [OrderController::class, 'searchCustomers'])
            ->name('searchCustomers');

        // Tìm kiếm sản phẩm và biến thể
        Route::get('/search-products', [OrderController::class, 'searchProducts'])
            ->name('searchProducts');

        // Trả danh sách yêu cầu đổi hàng đủ điều kiện cho popup của Admin và Nhân viên.
        Route::get('/replacement-options', [OrderController::class, 'replacementOptions'])
            ->name('replacementOptions');

        // Cùng route tạo đơn đặt hộ và đơn thay thế. Controller phân biệt theo LoaiDonHang.
        Route::post('/', [OrderController::class, 'store'])
            ->name('store');

        // Xem chi tiết đơn hàng
        Route::get('/{id}', [OrderController::class, 'show'])
            ->whereNumber('id')
            ->name('show');

        // Cập nhật trạng thái đơn hàng
        Route::patch('/{id}/status', [OrderController::class, 'updateStatus'])
            ->whereNumber('id')
            ->name('updateStatus');

        Route::post('/{id}/edit', [OrderController::class, 'editCod'])
            ->middleware(RequireActiveAdmin::class)->whereNumber('id')->name('edit');
    });
