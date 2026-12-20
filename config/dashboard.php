<?php

return [
    'groups' => [
        'api' => ['API', [
            ['postal', 'postal', 'postal', 'تست API تاپین', 'تست درخواست‌های پست، تیپاکس و قطاربار'],
        ]],
        'woo' => ['WooCommerce', [
            ['woocommerce', 'woocommerce', 'view.woo', 'بررسی ووکامرس', 'بررسی اتصال فروشگاه و مدیریت سفارش‌ها'],
        ]],
        'mixin' => ['Mixin', [
            ['mixin', 'mixin', 'view.mixin', 'بررسی میکسین', 'دریافت سفارش‌ها، ثبت سفارش و خروجی اکسل'],
        ]],
        'financial' => ['Financial', [
            ['financial.index', 'financial', 'view.financial', 'گزارش‌گیری مالی', 'مغایرت‌گیری کیف پول و دریافت گزارش Excel'],
            ['wallet.index', 'wallet', 'wallet', 'بررسی کسر کیف پول', 'مقایسهٔ شارژ فروشگاه قبل و بعد از ثبت سفارش پست'],
        ]],
        'settings' => ['Settings', [
            ['settings', 'settings', 'settings', 'تنظیمات', 'زمان انتظار درخواست، اتصال‌ها و مدیریت کاربران'],
        ]],
    ],
];
