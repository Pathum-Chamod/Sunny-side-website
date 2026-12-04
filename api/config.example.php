<?php
/**
 * SEYLORI — Configuration Template
 * Copy this file to `api/config.php` on Spaceship cPanel and fill in your real values.
 * NEVER commit `api/config.php` to Git.
 */

return [
    // MySQL / MariaDB connection (from cPanel -> Manage My Databases)
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'seylori_db',
        'user' => 'seylori_user',
        'pass' => 'CHANGE_THIS_STRONG_PASSWORD',
        'charset' => 'utf8mb4',
    ],

    // Site & Business Identity
    'site' => [
        'name' => 'SEYLORI — Private Sri Lanka Tours',
        'url' => 'https://seylori.com', // No trailing slash
        'business_email' => 'enquiries@seylori.com',
        'whatsapp_url' => 'https://wa.me/', // Replace with verified e.g. https://wa.me/94770000000
        'consultation_meet_base' => 'https://meet.google.com/', // Optional static room or leave blank to use Cal.com/manual link
        'timezone' => 'Asia/Colombo',
    ],

    // Spacemail / SMTP settings for sending enquiry alerts, quotes & consultation confirmations
    'smtp' => [
        'enabled' => false, // Set to true once Spacemail credentials are configured
        'host' => 'mail.spacemail.com',
        'port' => 465,
        'encryption' => 'ssl', // 'ssl' (465) or 'tls' (587)
        'username' => 'enquiries@seylori.com',
        'password' => 'CHANGE_THIS_EMAIL_PASSWORD',
        'from_email' => 'enquiries@seylori.com',
        'from_name' => 'SEYLORI Private Sri Lanka Tours',
    ],

    // Optional Cloudflare Turnstile spam protection (leave empty to use built-in math + honeypot check)
    'turnstile' => [
        'site_key' => '',
        'secret_key' => '',
    ],

    // Security settings
    'security' => [
        'session_name' => 'seylori_session',
        'session_lifetime' => 28800, // 8 hours
        'allow_install_route' => true, // Automatically blocked once an Owner user exists; set false after setup
    ],
];
