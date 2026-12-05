<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\SystemLogController;

Route::prefix('admin/system-logs')
    ->name('admin.system-log.')
    ->group(function () {

        Route::get('/', [SystemLogController::class, 'index'])
            ->name('index');

    });