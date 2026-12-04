<?php
declare(strict_types=1);

/**
 * SEYLORI — One-Time Setup Script
 * Creates Adeesha Haljothi's Owner account (and an optional Local Staff account).
 * Automatically locks itself as soon as any Owner account exists in `users`.
 */

require __DIR__ . '/bootstrap.php';

$pdo = getDB();
$ownerExists = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'owner'")->fetchColumn() > 0;

if ($ownerExists || empty($CONFIG['security']['allow_install_route'])) {
    http_response_code(403);
    echo '<!DOCTYPE html><html><body style="font-family:sans-serif;padding:2rem;background:#EDE5D8;color:#202421;">';
    echo '<h2>Setup Locked</h2><p>An Owner account already exists. For security, delete <code>api/install.php</code> or keep it locked.</p>';
    echo '<p><a href="../#admin">Go to SEYLORI Admin Login →</a></p></body></html>';
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ownerName = trim((string)($_POST['owner_name'] ?? 'Adeesha Haljothi'));
    $ownerEmail = trim((string)($_POST['owner_email'] ?? ''));
    $ownerPass = (string)($_POST['owner_password'] ?? '');

    $staffName = trim((string)($_POST['staff_name'] ?? ''));
    $staffEmail = trim((string)($_POST['staff_email'] ?? ''));
    $staffPass = (string)($_POST['staff_password'] ?? '');

    if (!filter_var($ownerEmail, FILTER_VALIDATE_EMAIL) || strlen($ownerPass) < 8) {
        $error = 'Please enter a valid Owner email and a password of at least 8 characters.';
    } else {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
            $stmt->execute([$ownerName, strtolower($ownerEmail), password_hash($ownerPass, PASSWORD_BCRYPT), 'owner']);

            if ($staffEmail !== '' && filter_var($staffEmail, FILTER_VALIDATE_EMAIL) && strlen($staffPass) >= 8) {
                $stmt->execute([
                    $staffName ?: 'Local Operations Staff',
                    strtolower($staffEmail),
                    password_hash($staffPass, PASSWORD_BCRYPT),
                    'staff'
                ]);
            }

            logAudit($pdo, $ownerName . ' (Owner)', 'Initialised SEYLORI Owner Admin account via install.php.');
            $pdo->commit();
            $success = 'Owner account created! This setup script is now locked. You may also delete api/install.php from File Manager.';
        } catch (Throwable $e) {
            $pdo->rollBack();
            $error = 'Setup failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>SEYLORI — Initial Admin Setup</title>
  <style>
    body { font-family: system-ui, sans-serif; background: #EDE5D8; color: #202421; margin: 0; padding: 2rem; }
    .card { max-width: 520px; margin: 0 auto; background: #F4EFE6; border: 1px solid #C8B69C; border-radius: 16px; padding: 2rem; }
    h1 { color: #263B30; margin-top: 0; font-family: Georgia, serif; }
    label { display: block; font-size: 0.8rem; font-weight: 600; margin-top: 1rem; color: #263B30; }
    input { width: 100%; box-sizing: border-box; padding: 0.65rem; border: 1px solid #C8B69C; border-radius: 8px; margin-top: 0.3rem; background: #EDE5D8; }
    button { margin-top: 1.5rem; width: 100%; padding: 0.85rem; background: #79543C; color: #fff; border: 0; border-radius: 8px; font-weight: 600; cursor: pointer; }
    .msg { padding: 0.85rem; border-radius: 8px; margin-bottom: 1rem; font-size: 0.9rem; }
    .err { background: #fee2e2; color: #991b1b; }
    .ok { background: #dcfce7; color: #166534; }
  </style>
</head>
<body>
  <div class="card">
    <h1>SEYLORI — Admin Setup</h1>
    <p style="font-size:0.9rem;color:#52574F;">Create Adeesha Haljothi's Owner login. Once submitted, this setup page permanently locks.</p>
    <?php if ($error): ?><div class="msg err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if ($success): ?>
      <div class="msg ok"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
      <p><a href="../#admin" style="color:#263B30;font-weight:600;">Open Owner Admin Login →</a></p>
    <?php else: ?>
      <form method="post">
        <label>Owner Full Name</label>
        <input type="text" name="owner_name" value="Adeesha Haljothi" required />
        <label>Owner Login Email *</label>
        <input type="email" name="owner_email" placeholder="adeesha@seylori.com" required />
        <label>Owner Password (min 8 chars) *</label>
        <input type="password" name="owner_password" minlength="8" required />

        <hr style="border:0;border-top:1px solid #C8B69C;margin:1.5rem 0;" />
        <p style="font-size:0.8rem;color:#52574F;">Optional: Create a Local Staff account now (you can also add staff later from Admin).</p>
        <label>Local Staff Name</label>
        <input type="text" name="staff_name" placeholder="Operations Staff" />
        <label>Local Staff Email</label>
        <input type="email" name="staff_email" placeholder="operations@seylori.com" />
        <label>Local Staff Password (min 8 chars)</label>
        <input type="password" name="staff_password" minlength="8" />

        <button type="submit">Create Admin Accounts & Lock Setup</button>
      </form>
    <?php endif; ?>
  </div>
</body>
</html>
