<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Middleware\RequireActiveAdmin;

Route::get('/category', [CategoryController::class, 'index'])
    ->name('admin.category.index');

Route::post('/category', [CategoryController::class, 'store'])
    ->name('admin.category.store');

Route::put('/category/{id}', [CategoryController::class, 'update'])
    ->name('admin.category.update');

// Trong nhóm route danh mục, chỉ thao tác xóa cần middleware dành riêng cho Admin.
// Gửi DELETE trực tiếp vẫn phải qua middleware trước khi gọi CategoryController::destroy().
Route::delete('/category/{id}', [CategoryController::class, 'destroy'])
    ->middleware(RequireActiveAdmin::class)
    ->name('admin.category.destroy');
