<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\OrderController;

Route::prefix('admin/orders')
    ->name('admin.order.')
    ->group(function () {

        Route::get('/', [OrderController::class, 'index'])
            ->name('index');

        Route::get('/{id}', [OrderController::class, 'show'])
            ->whereNumber('id')
            ->name('show');

        Route::patch('/{id}/status', [OrderController::class, 'updateStatus'])
            ->whereNumber('id')
            ->name('updateStatus');
    });