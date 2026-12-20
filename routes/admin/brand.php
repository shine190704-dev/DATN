<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Middleware\RequireActiveAdmin;

Route::get('/brand', [BrandController::class, 'index'])
    ->name('admin.brand.index');

Route::post('/brand', [BrandController::class, 'store'])
    ->name('admin.brand.store');

Route::put('/brand/{id}', [BrandController::class, 'update'])
    ->name('admin.brand.update');

// Chỉ Admin đang hoạt động được xóa thương hiệu. Yêu cầu DELETE trực tiếp cũng phải qua kiểm tra này.
Route::delete('/brand/{id}', [BrandController::class, 'destroy'])
    ->middleware(RequireActiveAdmin::class)
    ->name('admin.brand.destroy');
