<?php

use App\Http\Middleware\AdminAuditTransaction;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Middleware chỉ xử lý các thao tác ghi của phân hệ quản trị đã đăng ký trong AdminAuditObserver.
        $middleware->web(append: [AdminAuditTransaction::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
