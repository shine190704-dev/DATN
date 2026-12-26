<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\user\Account\AuthController;

// =========================================================
// ĐĂNG NHẬP - ĐĂNG KÝ - ĐĂNG XUẤT
// =========================================================

Route::get('/dang-nhap', [AuthController::class, 'showLogin'])
    ->name('login');

Route::get('/dang-ky', [AuthController::class, 'showRegister'])  
    ->name('register');

Route::post('/dang-ky', [AuthController::class, 'register'])
    ->middleware('throttle:5,1,register')
    ->name('register.submit');

Route::post('/dang-nhap', [AuthController::class, 'login'])
    ->middleware('throttle:5,1,login')
    ->name('login.submit');

Route::post('/dang-xuat', [AuthController::class, 'logout'])
    ->name('logout');


// =========================================================
// XÁC THỰC EMAIL ĐĂNG KÝ
// =========================================================

// Trang thông báo yêu cầu xác thực email
Route::get('/xac-thuc-email', [AuthController::class, 'showVerifyEmail'])
    ->name('verification.notice');

// Xử lý đường dẫn xác thực được gửi qua email
Route::get('/xac-thuc-email/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->whereNumber('id')
    ->middleware('throttle:10,1,verify-email')
    ->name('verification.verify');

// Service giới hạn riêng theo IP và tài khoản để trang xác thực hiển thị thời gian chờ.
Route::post('/xac-thuc-email/gui-lai', [AuthController::class, 'resendVerificationEmail'])
    ->name('verification.resend');


// =========================================================
// QUÊN MẬT KHẨU
// =========================================================

Route::get('/quen-mat-khau', [AuthController::class, 'showForgotPassword'])
    ->name('password.request');

Route::post('/quen-mat-khau', [AuthController::class, 'sendResetLink'])
    ->middleware('throttle:3,1,forgot-password')
    ->name('password.email');

// Trang hiển thị form nhập mật khẩu mới
Route::get('/dat-lai-mat-khau/{token}', [AuthController::class, 'showResetPassword'])
    ->name('password.reset');

// Xử lý submit mật khẩu mới
Route::post('/dat-lai-mat-khau', [AuthController::class, 'resetPassword'])
    ->name('password.update');
