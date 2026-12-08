<?php

return [
    'database_key' => (string) env('DATABASE_KEY', ''),
    'creator_user' => env('CREATOR_USER'),
    'creator_password' => env('CREATOR_PASSWORD'),
    'dashboard_user' => (string) env('DASHBOARD_USER', 'admin'),
    'dashboard_password' => (string) env('DASHBOARD_PASSWORD', ''),
];
