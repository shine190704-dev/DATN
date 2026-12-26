<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Dollie Shop')</title>
    

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Merriweather:wght@400;700&family=Momo+Signature&display=swap" rel="stylesheet">

    @vite([
        'resources/css/user/home.css',
        'resources/css/user/auth.css',
        'resources/css/user/profile.css',
        'resources/css/user/address.css',
        'resources/css/user/cart.css',
        'resources/css/user/product-detail.css',
        'resources/css/user/order-tracking.css',
        'resources/css/user/orders.css',
        'resources/css/user/account-search.css',
        'resources/css/user/refund.css',
        'resources/css/user/reviews.css',
        
        'resources/js/reviews.js',
        'resources/js/checkout.js',
        'resources/js/address.js',
        'resources/js/password.js',
        'resources/js/refund.js',
        'resources/js/app.js'
        
        
        
    ])
    @stack('styles')
</head>

<body>

    @include('partials.header')

    @include('partials.navbar')

    <div class="cart-toast" role="status" aria-live="polite"></div>

    @yield('content')

    @include('partials.footer')
    @stack('scripts')

</body>
</html>
