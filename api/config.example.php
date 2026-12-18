<?php
declare(strict_types=1);

return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => '',
        'user' => '',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
    'site' => [
        'timezone' => 'Asia/Colombo',
        'business_email' => '',
        'whatsapp_url' => '',
    ],
    'smtp' => [
        'enabled' => false,
        'host' => '',
        'port' => 465,
        'encryption' => 'ssl',
        'username' => '',
        'password' => '',
        'from_email' => '',
        'from_name' => 'SEYLORI Private Sri Lanka Tours',
    ],
    'turnstile' => [
        'site_key' => '',
        'secret_key' => '',
    ],
    'security' => [
        'session_name' => 'seylori_session',
        'session_lifetime' => 28800,
        'allow_install_route' => false,
        'auth_secret' => '',
        'password_reset_url' => 'https://www.example.com/reset.html',
    ],
];
