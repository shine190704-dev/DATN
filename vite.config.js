import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [

                // CSS chung
                'resources/css/app.css',

                // CSS khách hàng
                'resources/css/user/home.css',
                'resources/css/user/auth.css',
                'resources/css/user/profile.css',
                'resources/css/user/address.css',
                'resources/css/user/cart.css',
                'resources/css/user/my-promotions.css',
                'resources/css/user/promotion.css',
                'resources/css/user/product-detail.css',
                'resources/css/user/order-tracking.css',
                'resources/css/user/orders.css',
                'resources/css/user/account-search.css',
                'resources/css/user/refund.css',
                'resources/css/user/reviews.css',

                // CSS quản trị
                'resources/css/admin/auth.css',
                'resources/css/admin/dashboard.css',
                'resources/css/admin/overview.css',
                'resources/css/admin/category.css',
                'resources/css/admin/promotion.css',
                'resources/css/admin/refund.css',
                'resources/css/admin/orders.css',
                'resources/css/admin/product.css',
                'resources/css/admin/inventory.css',
                'resources/css/admin/supplier.css',
                'resources/css/admin/system-log.css',
                'resources/css/admin/review.css',
                'resources/css/admin/employee.css',
                'resources/css/admin/purchase.css',
                'resources/css/admin/account.css',
                'resources/css/admin/customer.css',

                
                'resources/js/app.js',
                'resources/js/auth.js',
                'resources/js/reviews.js',
                'resources/js/checkout.js',
                'resources/js/address.js',
                'resources/js/password.js',
                'resources/js/refund.js',

                // JavaScript quản trị
                'resources/js/admin/category.js',
                'resources/js/admin/promotion.js',
                'resources/js/admin/refund.js',
                'resources/js/admin/order.js',
                'resources/js/admin/product.js',
                'resources/js/admin/supplier.js',
                'resources/js/admin/system-log.js',
                'resources/js/admin/review.js',
                'resources/js/admin/employee.js',
                'resources/js/admin/purchase.js',
                'resources/js/admin/account.js',
                'resources/js/admin/brand.js',
                'resources/js/admin/customer.js',

            ],

            refresh: true,
        }),

        tailwindcss(),
    ],

    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
