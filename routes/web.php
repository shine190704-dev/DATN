<?php

use Illuminate\Support\Facades\Route;

// Routes khách hàng
require __DIR__ . '/user/home.php';
require __DIR__ . '/user/category.php';
require __DIR__ . '/user/product.php';
require __DIR__ . '/user/cart.php';
require __DIR__ . '/user/checkout.php';
require __DIR__ . '/user/payos.php';
require __DIR__ . '/user/order.php';
require __DIR__ . '/user/profile.php';
require __DIR__ . '/user/auth.php';
require __DIR__ . '/user/wishlist.php';
require __DIR__ . '/user/address.php';
require __DIR__ . '/user/review.php';
require __DIR__ . '/user/refund.php';
require __DIR__ . '/user/promotion.php';

// Routes quản trị
require __DIR__ . '/admin/auth.php';
require __DIR__ . '/admin/category.php';
require __DIR__ . '/admin/brand.php';
require __DIR__ . '/admin/promotion.php';
require __DIR__ . '/admin/refund.php';
require __DIR__ . '/admin/order.php';
require __DIR__ . '/admin/product.php';
require __DIR__ . '/admin/inventory.php';
require __DIR__ . '/admin/supplier.php';
require __DIR__ . '/admin/system-log.php';
require __DIR__ . '/admin/review.php';
require __DIR__ . '/admin/employee.php';
require __DIR__ . '/admin/customer.php';
require __DIR__ . '/admin/purchase.php';
require __DIR__ . '/admin/account.php';
