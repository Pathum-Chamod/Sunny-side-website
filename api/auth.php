<?php
declare(strict_types=1);

/*
 * Router contract: POST login {email,password}; POST verify {code}; POST forgot
 * {email}; POST reset {token,password}. Verify uses the same PHP session as login.
 * authCurrentUser($pdo) returns ?array, and MUST be called before currentUser()
 * or any authorization check on every request, including bootstrap and logout.
 * Replace the old login route; never leave a password-only login available.
 *
 * Set security.auth_secret to an independent, randomly generated secret of at
 * least 32 bytes and security.password_reset_url to a fixed HTTPS frontend URL
 * without query or fragment. The frontend reads #token=... and POSTs it to reset,
 * then removes the fragment from browser history. Never log request bodies.
 * All endpoints require HTTPS, same-origin/CSRF protection and no-store responses.
 * Run authProcessRecoveryQueue($pdo) from a trusted CLI scheduler at least once
 * per minute; it intentionally sends email outside the forgot HTTP response.
 */

function authSecret(): string
{
    global $CONFIG;
    $secret = $CONFIG['security']['auth_secret'] ?? null;
    if (!is_string($secret) || strlen($secret) < 32) {
        throw new RuntimeException('Authentication is not configured.');
    }
    return $secret;
}

function authHash(string $purpose, string $value): string
{
    return hash_hmac('sha256', $purpose . "\0" . $value, authSecret());
}

function authField(array $data, string $key): string
{
    return isset($data[$key]) && is_string($data[$key]) ? $data[$key] : '';
}

function validResetPassword(string $password): bool
{
    return mb_strlen($password, 'UTF-8') >= 12 && strlen($password) <= 72
        && !str_contains($password, "\0")
        && (bool)preg_match('/[A-Z]/', $password)
        && (bool)preg_match('/[0-9]/', $password);
}

function authEmail(array $data): string
{
    return strtolower(trim(authField($data, 'email')));
}

function authClearUser(): void
{
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email'],
        $_SESSION['user_role'], $_SESSION['auth_version'], $_SESSION['auth_verified_at']);
}

/**
 * Fixed-window limits use independent, atomic IP and account buckets in MySQL,
 * not PHP sessions or untrusted forwarded headers. Both buckets are charged.
 */
function authRateLimit(PDO $pdo, string $purpose, string $account, int $ipLimit, int $accountLimit): bool
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $packed = @inet_pton($ip);
    $ip = $packed === false ? 'unknown' : bin2hex($packed);
    $keys = [
        [authHash('rate', $purpose . ':ip:' . $ip), $ipLimit],
        [authHash('rate', $purpose . ':account:' . $account), $accountLimit],
    ];
    $upsert = $pdo->prepare(
        'INSERT INTO auth_rate_limits (bucket, hits, expires_at) VALUES (?, 1, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE))
         ON DUPLICATE KEY UPDATE hits = IF(expires_at <= UTC_TIMESTAMP(), 1, hits + 1),
         expires_at = IF(expires_at <= UTC_TIMESTAMP(), DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), expires_at)'
    );
    $select = $pdo->prepare('SELECT hits FROM auth_rate_limits WHERE bucket = ?');
    $allowed = true;
    foreach ($keys as [$key, $limit]) {
        $upsert->execute([$key]);
        $select->execute([$key]);
        if ((int)$select->fetchColumn() > $limit) {
            $allowed = false;
        }
    }
    return $allowed;
}

function authResetUrl(): string
{
    global $CONFIG;
    $url = $CONFIG['security']['password_reset_url'] ?? '';
    if (!is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
        throw new RuntimeException('Password recovery is not configured.');
    }
    $parts = parse_url($url);
    if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https'
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['query']) || isset($parts['fragment'])) {
        throw new RuntimeException('Password recovery is not configured.');
    }
    return $url;
}

function authLogin(PDO $pdo): void
{
    $data = getJsonBody();
    $email = authEmail($data);
    $password = authField($data, 'password');
    authClearUser();
    unset($_SESSION['auth_pending']);
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Could not renew session.');
    }
    $allowed = authRateLimit($pdo, 'login', $email, 30, 8);
    if (!$allowed) {
        jsonResponse(['ok' => false, 'error' => 'Too many attempts. Try again later.'], 429);
    }
    $stmt = $pdo->prepare('SELECT id, name, email, password_hash, is_active, auth_version FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    // Keep an expensive password verification for unknown accounts.
    $hash = $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    $valid = strlen($password) <= 4096 && password_verify($password, $hash);
    if (!$user || !(int)$user['is_active'] || !$valid || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['ok' => false, 'error' => 'Invalid email or password.'], 401);
    }

    $id = bin2hex(random_bytes(32));
    $code = str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    $stmt = $pdo->prepare('INSERT INTO auth_challenges (id, user_id, user_version, code_hash, expires_at)
        VALUES (?, ?, ?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE))');
    $stmt->execute([$id, $user['id'], $user['auth_version'], authHash('otp:' . $id, $code)]);
    try {
        $result = sendSeyloriEmail($user['email'], $user['name'], 'Your SEYLORI verification code',
            '<p>Your verification code is <strong>' . $code . '</strong>. It expires in 10 minutes.</p>',
            "Your verification code is {$code}. It expires in 10 minutes.");
        if (empty($result['sent'])) {
            throw new RuntimeException('Mail delivery failed.');
        }
        $pdo->prepare('UPDATE auth_challenges SET ready = 1 WHERE id = ?')->execute([$id]);
    } catch (Throwable $e) {
        $pdo->prepare('DELETE FROM auth_challenges WHERE id = ?')->execute([$id]);
        error_log('SEYLORI login: verification email delivery failed.');
        jsonResponse(['ok' => false, 'error' => 'Verification email could not be sent.'], 503);
    }
    $_SESSION['auth_pending'] = $id;
    jsonResponse(['ok' => true, 'verificationRequired' => true]);
}

function authVerify(PDO $pdo): void
{
    $data = getJsonBody();
    $code = authField($data, 'code');
    $id = $_SESSION['auth_pending'] ?? '';
    if (!is_string($id) || !preg_match('/\A[0-9a-f]{64}\z/', $id)) {
        jsonResponse(['ok' => false, 'error' => 'Verification failed.'], 401);
    }
    $stmt = $pdo->prepare('SELECT user_id FROM auth_challenges WHERE id = ?');
    $stmt->execute([$id]);
    $userId = $stmt->fetchColumn();
    if (!$userId) {
        unset($_SESSION['auth_pending']);
        jsonResponse(['ok' => false, 'error' => 'Verification failed.'], 401);
    }
    if (!authRateLimit($pdo, 'verify', (string)$userId, 30, 10)) {
        jsonResponse(['ok' => false, 'error' => 'Too many attempts. Try again later.'], 429);
    }
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id, name, email, role, is_active, auth_version FROM users WHERE id = ? FOR UPDATE');
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = $pdo->prepare('SELECT *, expires_at > UTC_TIMESTAMP() AS unexpired FROM auth_challenges WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $challenge = $stmt->fetch(PDO::FETCH_ASSOC);
        $usable = $user && (int)$user['is_active'] && $challenge && (int)$challenge['ready']
            && (int)$challenge['unexpired'] && (int)$challenge['attempts'] < 5
            && (string)$challenge['user_version'] === (string)$user['auth_version'];
        $valid = $usable && preg_match('/\A[0-9]{8}\z/', $code)
            && hash_equals($challenge['code_hash'], authHash('otp:' . $id, $code));
        if (!$valid) {
            if ($challenge) {
                $pdo->prepare('UPDATE auth_challenges SET attempts = LEAST(attempts + 1, 5) WHERE id = ?')->execute([$id]);
            }
            $pdo->commit();
            jsonResponse(['ok' => false, 'error' => 'Verification failed.'], 401);
        }
        $pdo->prepare('DELETE FROM auth_challenges WHERE id = ?')->execute([$id]);
        $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$userId]);
        logAudit($pdo, $user['name'] . ' (' . ucfirst($user['role']) . ')', 'Logged into Admin Portal.', (int)$userId);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    unset($_SESSION['auth_pending']);
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Could not renew session.');
    }
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['auth_version'] = (string)$user['auth_version'];
    $_SESSION['auth_verified_at'] = time();
    jsonResponse(['ok' => true, 'user' => authCurrentUser($pdo)]);
}

function authForgot(PDO $pdo): void
{
    $email = authEmail(getJsonBody());
    authResetUrl();
    $allowed = authRateLimit($pdo, 'forgot', $email, 20, 3);
    if ($allowed) {
        // Identical database work for existent, nonexistent and malformed emails.
        $pdo->prepare('INSERT INTO auth_recovery_queue (email, created_at) VALUES (?, UTC_TIMESTAMP())')
            ->execute([strlen($email) <= 190 ? $email : '']);
    }
    jsonResponse(['ok' => true, 'message' => 'If the account is eligible, recovery instructions will be sent.']);
}

/**
 * Run only in a trusted CLI scheduler. Claims are at-most-once: a process crash
 * may lose a request, in which case the user can request another recovery email.
 */
function authProcessRecoveryQueue(PDO $pdo, int $maxJobs = 100): int
{
    if (PHP_SAPI !== 'cli') throw new RuntimeException('CLI only.');
    $url = authResetUrl();
    authSecret();
    $processed = 0;
    $maxJobs = max(1, min($maxJobs, 1000));
    while ($processed < $maxJobs) {
        $pdo->beginTransaction();
        try {
            $job = $pdo->query('SELECT id, email, created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 MINUTE) AS fresh
                FROM auth_recovery_queue ORDER BY id LIMIT 1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
            if (!$job) {
                $pdo->commit();
                break;
            }
            $pdo->prepare('DELETE FROM auth_recovery_queue WHERE id = ?')->execute([$job['id']]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        ++$processed;
        $email = $job['email'];
        if (!(int)$job['fresh'] || !filter_var($email, FILTER_VALIDATE_EMAIL)) continue;
        $stmt = $pdo->prepare('SELECT id, name, email, is_active, auth_version FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user && (int)$user['is_active']) {
            $token = bin2hex(random_bytes(32));
            $hash = authHash('reset', $token);
            $stmt = $pdo->prepare('INSERT INTO auth_resets (token_hash, user_id, user_version, expires_at)
                VALUES (?, ?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 MINUTE))');
            $stmt->execute([$hash, $user['id'], $user['auth_version']]);
            $link = $url . '#token=' . $token;
            try {
                $result = sendSeyloriEmail($user['email'], $user['name'], 'Reset your SEYLORI password',
                    '<p>Open this link to reset your password. It expires in 30 minutes:</p><p><a href="'
                    . htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">Reset password</a></p>',
                    "Open this link to reset your password. It expires in 30 minutes:\n" . $link);
                if (empty($result['sent'])) {
                    throw new RuntimeException('Mail delivery failed.');
                }
                $pdo->prepare('UPDATE auth_resets SET ready = 1 WHERE token_hash = ?')->execute([$hash]);
            } catch (Throwable $e) {
                $pdo->prepare('DELETE FROM auth_resets WHERE token_hash = ?')->execute([$hash]);
                error_log('SEYLORI password recovery: email delivery failed.');
            }
        }
    }
    return $processed;
}

function authReset(PDO $pdo): void
{
    $data = getJsonBody();
    $token = authField($data, 'token');
    $password = authField($data, 'password');
    $hash = authHash('reset', $token);
    if (!authRateLimit($pdo, 'reset', $hash, 30, 5)) {
        jsonResponse(['ok' => false, 'error' => 'Too many attempts. Try again later.'], 429);
    }
    if (!validResetPassword($password)) {
        jsonResponse(['ok' => false, 'error' => 'Password must be at least 12 characters, at most 72 UTF-8 bytes, and include a capital letter (A–Z) and a number (0–9).'], 400);
    }
    if (!preg_match('/\A[0-9a-f]{64}\z/', $token)) {
        jsonResponse(['ok' => false, 'error' => 'Invalid or expired link.'], 400);
    }
    $stmt = $pdo->prepare('SELECT user_id FROM auth_resets WHERE token_hash = ?');
    $stmt->execute([$hash]);
    $userId = $stmt->fetchColumn();
    if (!$userId) {
        jsonResponse(['ok' => false, 'error' => 'Invalid or expired link.'], 400);
    }
    $newHash = password_hash($password, PASSWORD_DEFAULT);
    if (!is_string($newHash)) throw new RuntimeException('Could not hash password.');
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id, name, role, is_active, auth_version FROM users WHERE id = ? FOR UPDATE');
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = $pdo->prepare('SELECT *, expires_at > UTC_TIMESTAMP() AS unexpired FROM auth_resets WHERE token_hash = ? FOR UPDATE');
        $stmt->execute([$hash]);
        $reset = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || !(int)$user['is_active'] || !$reset || !(int)$reset['ready']
            || !(int)$reset['unexpired'] || (string)$reset['user_version'] !== (string)$user['auth_version']) {
            $pdo->rollBack();
            jsonResponse(['ok' => false, 'error' => 'Invalid or expired link.'], 400);
        }
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, $userId]);
        $pdo->prepare('DELETE FROM auth_resets WHERE user_id = ?')->execute([$userId]);
        $pdo->prepare('DELETE FROM auth_challenges WHERE user_id = ?')->execute([$userId]);
        logAudit($pdo, $user['name'] . ' (' . ucfirst($user['role']) . ')', 'Password reset.', (int)$userId);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    authClearUser();
    unset($_SESSION['auth_pending']);
    if (!session_regenerate_id(true)) throw new RuntimeException('Could not renew session.');
    jsonResponse(['ok' => true, 'message' => 'Password changed. Please sign in.']);
}

function authCurrentUser(PDO $pdo): ?array
{
    global $CONFIG;
    $lifetime = max(60, (int)($CONFIG['security']['session_lifetime'] ?? 28800));
    if (empty($_SESSION['user_id']) || !isset($_SESSION['auth_version'], $_SESSION['auth_verified_at'])
        || !is_int($_SESSION['auth_verified_at']) || time() - $_SESSION['auth_verified_at'] >= $lifetime) {
        authClearUser();
        return null;
    }
    $stmt = $pdo->prepare('SELECT id, name, email, role, is_active, auth_version FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user || !(int)$user['is_active'] || (string)$user['auth_version'] !== (string)$_SESSION['auth_version']) {
        authClearUser();
        return null;
    }
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role'] = $user['role'];
    return ['id' => (int)$user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']];
}
