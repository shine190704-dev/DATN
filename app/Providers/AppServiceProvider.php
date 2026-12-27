<?php

namespace App\Providers;


use App\Observers\AdminAuditObserver;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);
        AdminAuditObserver::register();
//cộng các số lượng trong session và gửi cho mọi trang.
        View::composer('*', function ($view) {
            $view->with('cartCount', array_sum(session('shopping_cart', [])));
        });
    }
}
