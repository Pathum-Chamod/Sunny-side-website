<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/auth.php';

try {
    $pdo = getDB();
    $count = authProcessRecoveryQueue($pdo);
    $pdo->exec('DELETE FROM auth_challenges WHERE expires_at < UTC_TIMESTAMP()');
    $pdo->exec('DELETE FROM auth_resets WHERE expires_at < UTC_TIMESTAMP()');
    $pdo->exec('DELETE FROM auth_rate_limits WHERE expires_at < UTC_TIMESTAMP()');
    $pdo->exec('DELETE FROM auth_recovery_queue WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 MINUTE)');
    echo "Processed {$count} password recovery requests.\n";
} catch (Throwable $e) {
    error_log('SEYLORI recovery worker failed: ' . $e->getMessage());
    exit(1);
}
