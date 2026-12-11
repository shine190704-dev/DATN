<?php

use App\Http\Controllers\user\PayOSController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::prefix('payos')->name('payos.')->group(function () {
    Route::get('/continue/{id}', [PayOSController::class, 'continuePayment'])
        ->whereNumber('id')
        ->name('continue');
    Route::get('/return', [PayOSController::class, 'result'])->name('return');
    Route::get('/cancel', [PayOSController::class, 'cancel'])->name('cancel');
    Route::post('/webhook', [PayOSController::class, 'webhook'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->name('webhook');
});
