<?php
declare(strict_types=1);

require_once __DIR__ . '/branding.php';

/**
 * SEYLORI — Shared API Bootstrap, Database & Security Helpers
 */

$configPath = __DIR__ . '/config.php';
if (!file_exists($configPath)) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'error' => 'Backend not configured yet. Copy api/config.example.php to api/config.php with your MySQL credentials.'
    ]);
    exit;
}

$CONFIG = require $configPath;

date_default_timezone_set($CONFIG['site']['timezone'] ?? 'Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? 80) == 443)
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    ini_set('session.use_strict_mode', '1');
    session_name($CONFIG['security']['session_name'] ?? 'seylori_session');
    session_set_cookie_params([
        'lifetime' => (int)($CONFIG['security']['session_lifetime'] ?? 28800),
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function getDB(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = $CONFIG['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $db['host'],
        (int)($db['port'] ?? 3306),
        $db['name'],
        $db['charset'] ?? 'utf8mb4'
    );

    $pdo = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function jsonResponse(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function currentUser(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    return [
        'id' => (int)$_SESSION['user_id'],
        'name' => (string)$_SESSION['user_name'],
        'email' => (string)$_SESSION['user_email'],
        'role' => (string)$_SESSION['user_role'],
    ];
}

function requireAuth(): array
{
    $user = currentUser();
    if (!$user) {
        jsonResponse(['ok' => false, 'error' => 'Authentication required. Please log in.'], 401);
    }
    return $user;
}

function requireOwner(): array
{
    $user = requireAuth();
    if ($user['role'] !== 'owner') {
        jsonResponse([
            'ok' => false,
            'error' => 'Owner permission required. Local Staff cannot change prices, publish markets, edit tours, or manage financial statuses.'
        ], 403);
    }
    return $user;
}

function logAudit(PDO $pdo, string $actorLabel, string $action, ?int $actorUserId = null): void
{
    $stmt = $pdo->prepare('INSERT INTO audit_logs (actor_user_id, actor_label, action) VALUES (?, ?, ?)');
    $stmt->execute([$actorUserId, mb_substr($actorLabel, 0, 150), $action]);
}

function verifySpamProtection(array $data): void
{
    global $CONFIG;

    // 1. Honeypot check
    if (!empty($data['website_hp'])) {
        jsonResponse(['ok' => false, 'error' => 'Submission rejected.'], 400);
    }

    // 2. Cloudflare Turnstile (if configured)
    $secret = trim((string)($CONFIG['turnstile']['secret_key'] ?? ''));
    if ($secret !== '') {
        $token = trim((string)($data['turnstileToken'] ?? ''));
        if ($token === '') {
            jsonResponse(['ok' => false, 'error' => 'Please complete the human verification check.'], 400);
        }
        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_POSTFIELDS => http_build_query([
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
            ]),
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);
        $parsed = json_decode((string)$resp, true);
        if (empty($parsed['success'])) {
            jsonResponse(['ok' => false, 'error' => 'Turnstile verification failed. Please retry.'], 400);
        }
        return;
    }

    // 3. Fallback math check when Turnstile is not configured
    if (isset($data['spamCheck']) && trim((string)$data['spamCheck']) !== '7') {
        jsonResponse(['ok' => false, 'error' => 'Spam protection answer is incorrect (expected 7).'], 400);
    }
}

function getSiteSettings(PDO $pdo): array
{
    $rows = $pdo->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll();
    $out = [];
    foreach ($rows as $row) {
        $out[$row['setting_key']] = $row['setting_value'];
    }
    foreach (['brand_logo' => false, 'brand_favicon' => true, 'home_hero_image' => false] as $key => $favicon) {
        if (isset($out[$key]) && !validBrandImage($out[$key], $favicon, dirname(__DIR__) . '/uploads')) {
            error_log("Invalid {$key} setting; using the default image.");
            $out[$key] = '';
        }
    }
    return $out;
}
