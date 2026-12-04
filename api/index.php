<?php
declare(strict_types=1);

/**
 * SEYLORI — REST API Router (PHP 8 + MySQL PDO)
 */

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/mailer.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$route = trim((string)($_GET['route'] ?? ''), '/');
if ($route === '') {
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
    if ($scriptDir !== '' && str_starts_with($uriPath, $scriptDir)) {
        $uriPath = substr($uriPath, strlen($scriptDir));
    }
    $route = trim($uriPath, '/');
}

$pdo = getDB();

try {
    switch ($route) {
        case 'bootstrap':
            if ($method !== 'GET') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleBootstrap($pdo);
            break;

        case 'consultations/availability':
            if ($method !== 'GET') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleConsultationAvailability($pdo);
            break;

        case 'enquiries':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleCreateEnquiry($pdo);
            break;

        case 'consultations':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleCreateConsultation($pdo);
            break;

        case 'auth/login':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleLogin($pdo);
            break;

        case 'auth/logout':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleLogout($pdo);
            break;

        case 'admin/dashboard':
            if ($method !== 'GET') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleAdminDashboard($pdo);
            break;

        case 'admin/enquiries/update':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleAdminUpdateEnquiry($pdo);
            break;

        case 'admin/quotes/save':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleAdminSaveQuote($pdo);
            break;

        case 'admin/pricing/save':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleAdminSavePricing($pdo);
            break;

        case 'admin/tours/save':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleAdminSaveTour($pdo);
            break;

        case 'admin/settings/save':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleAdminSaveSettings($pdo);
            break;

        case 'admin/users/save':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleAdminSaveUser($pdo);
            break;

        case 'admin/upload':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleAdminUpload($pdo);
            break;

        default:
            jsonResponse(['ok' => false, 'error' => 'Endpoint not found'], 404);
    }
} catch (Throwable $e) {
    error_log('SEYLORI API Error: ' . $e->getMessage());
    jsonResponse(['ok' => false, 'error' => 'Server error occurred. Please check logs or try again.'], 500);
}

/* =========================================================================
   DATA SERIALIZERS
   ========================================================================= */

function fetchMarkets(PDO $pdo): array
{
    $rows = $pdo->query('SELECT * FROM pricing_markets ORDER BY FIELD(code, "AU", "UK", "EU")')->fetchAll();
    $markets = [];
    foreach ($rows as $r) {
        $markets[$r['code']] = [
            'code' => $r['code'],
            'name' => $r['name'],
            'currency' => $r['currency'],
            'symbol' => $r['symbol'],
            'published' => (bool)$r['published'],
            'rateStatus' => $r['rate_status'],
            'tiers' => [
                '2' => $r['tier_2'] !== null ? (float)$r['tier_2'] : null,
                '4' => $r['tier_4'] !== null ? (float)$r['tier_4'] : null,
                '5' => $r['tier_5'] !== null ? (float)$r['tier_5'] : null,
                '6' => $r['tier_6'] !== null ? (float)$r['tier_6'] : null,
            ],
            'seasonalNotes' => $r['seasonal_notes'] ?? '',
        ];
    }
    return $markets;
}

function fetchSeasonalRates(PDO $pdo, bool $onlyActive = true): array
{
    $sql = 'SELECT * FROM seasonal_rates' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY start_date ASC';
    return $pdo->query($sql)->fetchAll();
}

function fetchTours(PDO $pdo, bool $publishedOnly = true): array
{
    $sql = 'SELECT * FROM tours' . ($publishedOnly ? ' WHERE published = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
    $rows = $pdo->query($sql)->fetchAll();
    return array_map(static function (array $r): array {
        return [
            'id' => $r['id'],
            'title' => $r['title'],
            'subtitle' => $r['subtitle'],
            'duration' => $r['duration'],
            'packageType' => $r['package_type'],
            'route' => $r['route'],
            'heroImage' => $r['hero_image'],
            'published' => (bool)$r['published'],
            'summary' => $r['summary'],
            'itinerary' => json_decode($r['itinerary_json'], true) ?: [],
            'inclusions' => json_decode($r['inclusions_json'], true) ?: [],
            'exclusions' => json_decode($r['exclusions_json'], true) ?: [],
            'optionalExtras' => json_decode($r['optional_extras_json'], true) ?: [],
            'faqs' => json_decode($r['faqs_json'], true) ?: [],
            'seoTitle' => $r['seo_title'] ?? '',
            'seoDescription' => $r['seo_description'] ?? '',
        ];
    }, $rows);
}

/* =========================================================================
   PUBLIC HANDLERS
   ========================================================================= */

function handleBootstrap(PDO $pdo): void
{
    global $CONFIG;
    $settings = getSiteSettings($pdo);
    $publicSettings = [
        'contact_email' => $settings['contact_email'] ?? ($CONFIG['site']['business_email'] ?? 'enquiries@seylori.com'),
        'whatsapp_url' => $settings['whatsapp_url'] ?? ($CONFIG['site']['whatsapp_url'] ?? 'https://wa.me/'),
        'instagram_url' => $settings['instagram_url'] ?? '',
        'facebook_url' => $settings['facebook_url'] ?? '',
        'team_photo_owner' => $settings['team_photo_owner'] ?? '',
        'team_photo_hotel' => $settings['team_photo_hotel'] ?? '',
        'team_photo_drivers' => $settings['team_photo_drivers'] ?? '',
    ];

    jsonResponse([
        'ok' => true,
        'markets' => fetchMarkets($pdo),
        'seasonalRates' => fetchSeasonalRates($pdo, true),
        'tours' => fetchTours($pdo, true),
        'settings' => $publicSettings,
        'turnstileSiteKey' => (string)($CONFIG['turnstile']['site_key'] ?? ''),
        'user' => currentUser(),
    ]);
}

function handleConsultationAvailability(PDO $pdo): void
{
    $date = trim((string)($_GET['date'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        jsonResponse(['ok' => false, 'error' => 'Invalid date format (YYYY-MM-DD expected).'], 400);
    }

    $stmt = $pdo->prepare('SELECT slot_ist FROM consultations WHERE slot_date = ?');
    $stmt->execute([$date]);
    $booked = $stmt->fetchAll(PDO::FETCH_COLUMN);

    jsonResponse(['ok' => true, 'date' => $date, 'bookedSlots' => $booked]);
}

function handleCreateEnquiry(PDO $pdo): void
{
    global $CONFIG;
    $data = getJsonBody();
    verifySpamProtection($data);

    $type = ($data['type'] ?? '') === 'General Contact' ? 'General Contact' : 'Tour Enquiry';
    $name = trim((string)($data['name'] ?? ''));
    $email = trim((string)($data['email'] ?? ''));
    $country = trim((string)($data['country'] ?? 'Australia'));
    $phone = trim((string)($data['phone'] ?? ''));
    $market = in_array(($data['market'] ?? 'AU'), ['AU', 'UK', 'EU'], true) ? $data['market'] : 'AU';
    $partySize = trim((string)($data['partySize'] ?? ($type === 'General Contact' ? 'N/A' : '2')));
    $startDate = trim((string)($data['startDate'] ?? 'N/A'));
    $rooms = trim((string)($data['rooms'] ?? 'N/A'));
    $packageChoice = trim((string)($data['packageChoice'] ?? ($type === 'General Contact' ? 'General Enquiry' : '10-Day Private Sri Lanka Explorer')));
    $interests = is_array($data['interests'] ?? null) ? $data['interests'] : [];
    $message = trim((string)($data['message'] ?? ''));
    $marketingOptIn = !empty($data['marketingOptIn']) ? 1 : 0;

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['ok' => false, 'error' => 'Please enter a valid name and email address.'], 400);
    }
    if ($type === 'Tour Enquiry' && empty($data['termsAccepted'])) {
        jsonResponse(['ok' => false, 'error' => 'Please accept the Privacy Policy and Booking Terms.'], 400);
    }
    if ($type === 'General Contact' && $message === '') {
        jsonResponse(['ok' => false, 'error' => 'Please enter your message.'], 400);
    }

    $prefix = $type === 'General Contact' ? 'MSG' : 'SEY';
    $ref = sprintf('%s-%s-%04d', $prefix, date('Y'), random_int(1000, 9999));

    $stmt = $pdo->prepare('
        INSERT INTO enquiries (
            id, type, name, email, country, phone, market, party_size, start_date, rooms,
            package_choice, interests_json, message, marketing_opt_in, status, notes
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([
        $ref,
        $type,
        mb_substr($name, 0, 150),
        mb_substr($email, 0, 190),
        mb_substr($country, 0, 100),
        mb_substr($phone ?: 'Not provided', 0, 60),
        $market,
        mb_substr($partySize, 0, 20),
        mb_substr($startDate, 0, 20),
        mb_substr($rooms, 0, 100),
        mb_substr($packageChoice, 0, 190),
        json_encode(array_values($interests), JSON_UNESCAPED_UNICODE),
        $message,
        $marketingOptIn,
        'New Enquiry',
        'Submitted via website ' . $type . ' form.',
    ]);

    logAudit($pdo, 'Guest (' . $name . ')', "Submitted {$type} {$ref} ({$market} / {$packageChoice}).");

    // Email notifications (non-blocking if SMTP not yet configured)
    $settings = getSiteSettings($pdo);
    $bizEmail = $settings['contact_email'] ?? ($CONFIG['site']['business_email'] ?? 'enquiries@seylori.com');

    $bizHtml = "<h2>New {$type}: {$ref}</h2>"
        . "<p><strong>Guest:</strong> " . htmlspecialchars($name) . " (" . htmlspecialchars($email) . ")</p>"
        . "<p><strong>Country / Market:</strong> " . htmlspecialchars($country) . " ({$market})</p>"
        . "<p><strong>Package:</strong> " . htmlspecialchars($packageChoice) . "</p>"
        . "<p><strong>Party Size / Date:</strong> " . htmlspecialchars($partySize) . " · " . htmlspecialchars($startDate) . "</p>"
        . "<p><strong>Rooms:</strong> " . htmlspecialchars($rooms) . "</p>"
        . "<p><strong>Message:</strong><br>" . nl2br(htmlspecialchars($message)) . "</p>";
    sendSeyloriEmail($bizEmail, 'SEYLORI Enquiries', "[SEYLORI] New {$type} ({$ref}) — {$name}", $bizHtml);

    $guestHtml = "<p>Dear " . htmlspecialchars($name) . ",</p>"
        . "<p>Thank you for contacting <strong>SEYLORI — Private Sri Lanka Tours</strong>. Your reference is <strong>{$ref}</strong>.</p>"
        . "<p>We are verifying local hotel, vehicle, and guide availability for your request and will reply personally with an itemised quote. No payment has been taken.</p>"
        . "<p>Warm regards,<br>Adeesha Haljothi &amp; the SEYLORI Team</p>";
    sendSeyloriEmail($email, $name, "We received your SEYLORI enquiry ({$ref})", $guestHtml);

    jsonResponse([
        'ok' => true,
        'reference' => $ref,
        'type' => $type,
        'createdAt' => date('Y-m-d H:i'),
    ], 201);
}

function handleCreateConsultation(PDO $pdo): void
{
    global $CONFIG;
    $data = getJsonBody();
    verifySpamProtection($data);

    $name = trim((string)($data['name'] ?? ''));
    $email = trim((string)($data['email'] ?? ''));
    $country = trim((string)($data['country'] ?? 'Australia'));
    $phone = trim((string)($data['phone'] ?? ''));
    $market = in_array(($data['market'] ?? 'AU'), ['AU', 'UK', 'EU'], true) ? $data['market'] : 'AU';
    $date = trim((string)($data['date'] ?? ''));
    $slotIst = trim((string)($data['slotIst'] ?? ''));
    $timezone = trim((string)($data['timezone'] ?? 'UTC'));
    $localTime = trim((string)($data['localTime'] ?? $slotIst));
    $notes = trim((string)($data['notes'] ?? ''));

    $slotUtcMap = [
        '10:00' => ['start' => '043000', 'end' => '050000'],
        '14:00' => ['start' => '083000', 'end' => '090000'],
        '17:30' => ['start' => '120000', 'end' => '123000'],
    ];

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['ok' => false, 'error' => 'Please enter a valid name and email address.'], 400);
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < date('Y-m-d')) {
        jsonResponse(['ok' => false, 'error' => 'Please select a valid upcoming date.'], 400);
    }
    if (!isset($slotUtcMap[$slotIst])) {
        jsonResponse(['ok' => false, 'error' => 'Invalid consultation time slot selected.'], 400);
    }

    $ref = sprintf('CALL-%s-%04d', date('Y'), random_int(1000, 9999));
    $meetBase = rtrim((string)($CONFIG['site']['consultation_meet_base'] ?? 'https://meet.google.com/'), '/');
    $meetCode = 'sey-' . substr(bin2hex(random_bytes(3)), 0, 4) . '-lka';
    $meetLink = $meetBase . '/' . $meetCode;

    $pdo->beginTransaction();
    try {
        $stmtEnq = $pdo->prepare('
            INSERT INTO enquiries (
                id, type, name, email, country, phone, market, party_size, start_date, rooms,
                package_choice, interests_json, message, status, notes
            ) VALUES (?, "Consultation Call", ?, ?, ?, ?, ?, "TBD", ?, "Consultation", "Free Consultation Call", "[]", ?, "Confirmed", ?)
        ');
        $summaryMsg = "Slot: {$localTime} ({$timezone}) / {$slotIst} IST. Notes: " . ($notes ?: 'None');
        $stmtEnq->execute([
            $ref,
            mb_substr($name, 0, 150),
            mb_substr($email, 0, 190),
            mb_substr($country, 0, 100),
            mb_substr($phone ?: 'Not provided', 0, 60),
            $market,
            $date,
            $summaryMsg,
            "Meeting link: {$meetLink}",
        ]);

        $stmtCon = $pdo->prepare('
            INSERT INTO consultations (enquiry_id, slot_date, slot_ist, guest_timezone, guest_local_time, meeting_link)
            VALUES (?, ?, ?, ?, ?, ?)
        ');
        $stmtCon->execute([$ref, $date, $slotIst, mb_substr($timezone, 0, 80), mb_substr($localTime, 0, 80), $meetLink]);

        logAudit($pdo, 'Guest (' . $name . ')', "Booked consultation {$ref} for {$date} at {$slotIst} IST ({$localTime} {$timezone}).");
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        if ($e->getCode() === '23000') {
            jsonResponse(['ok' => false, 'error' => 'Sorry, that time slot was just booked. Please pick another slot.'], 409);
        }
        throw $e;
    }

    // Build accurate .ics using exact UTC times for the chosen slot
    $cleanDate = str_replace('-', '', $date);
    $times = $slotUtcMap[$slotIst];
    $icsContent = implode("\r\n", [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//SEYLORI Private Sri Lanka Tours//Consultation//EN',
        'METHOD:REQUEST',
        'BEGIN:VEVENT',
        "UID:{$ref}@seylori.com",
        'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        "DTSTART:{$cleanDate}T{$times['start']}Z",
        "DTEND:{$cleanDate}T{$times['end']}Z",
        "SUMMARY:SEYLORI Private Sri Lanka Tours Consultation ({$ref})",
        "LOCATION:{$meetLink}",
        "DESCRIPTION:20-minute private Sri Lanka travel consultation. Local time: {$localTime} ({$timezone}) / {$slotIst} IST. Meeting link: {$meetLink}",
        'END:VEVENT',
        'END:VCALENDAR',
    ]);

    $settings = getSiteSettings($pdo);
    $bizEmail = $settings['contact_email'] ?? ($CONFIG['site']['business_email'] ?? 'enquiries@seylori.com');

    $icsAttach = ['filename' => "SEYLORI-Consultation-{$ref}.ics", 'content' => $icsContent];

    $bizHtml = "<h2>New Consultation Confirmed: {$ref}</h2>"
        . "<p><strong>Guest:</strong> " . htmlspecialchars($name) . " (" . htmlspecialchars($email) . ")</p>"
        . "<p><strong>Date:</strong> {$date} | <strong>Sri Lanka Time:</strong> {$slotIst} IST</p>"
        . "<p><strong>Guest Local Time:</strong> " . htmlspecialchars($localTime) . " (" . htmlspecialchars($timezone) . ")</p>"
        . "<p><strong>Meeting Link:</strong> <a href=\"{$meetLink}\">{$meetLink}</a></p>"
        . "<p><strong>Notes:</strong> " . nl2br(htmlspecialchars($notes ?: 'None')) . "</p>";
    sendSeyloriEmail($bizEmail, 'SEYLORI Consultations', "[SEYLORI] Consultation {$ref} — {$date} {$slotIst} IST", $bizHtml, '', $icsAttach);

    $guestHtml = "<p>Dear " . htmlspecialchars($name) . ",</p>"
        . "<p>Your complimentary 20-minute consultation with <strong>SEYLORI — Private Sri Lanka Tours</strong> is confirmed.</p>"
        . "<p><strong>Reference:</strong> {$ref}<br>"
        . "<strong>Date:</strong> {$date}<br>"
        . "<strong>Time:</strong> " . htmlspecialchars($localTime) . " (" . htmlspecialchars($timezone) . ") / {$slotIst} Sri Lanka (IST)<br>"
        . "<strong>Meeting Link:</strong> <a href=\"{$meetLink}\">{$meetLink}</a></p>"
        . "<p>A calendar invite (.ics) is attached to this email.</p>";
    sendSeyloriEmail($email, $name, "SEYLORI Consultation Confirmed ({$ref})", $guestHtml, '', $icsAttach);

    jsonResponse([
        'ok' => true,
        'reference' => $ref,
        'date' => $date,
        'slotIst' => $slotIst,
        'localTime' => $localTime,
        'timezone' => $timezone,
        'meetLink' => $meetLink,
        'icsContent' => $icsContent,
    ], 201);
}

/* =========================================================================
   AUTH HANDLERS
   ========================================================================= */

function handleLogin(PDO $pdo): void
{
    $data = getJsonBody();
    $email = strtolower(trim((string)($data['email'] ?? '')));
    $password = (string)($data['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        jsonResponse(['ok' => false, 'error' => 'Email and password are required.'], 400);
    }

    $stmt = $pdo->prepare('SELECT id, name, email, password_hash, role, is_active FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !(bool)$user['is_active'] || !password_verify($password, $user['password_hash'])) {
        jsonResponse(['ok' => false, 'error' => 'Invalid email or password.'], 401);
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role'] = $user['role'];

    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
    logAudit($pdo, $user['name'] . ' (' . ucfirst($user['role']) . ')', 'Logged into Admin Portal.', (int)$user['id']);

    jsonResponse([
        'ok' => true,
        'user' => currentUser(),
    ]);
}

function handleLogout(PDO $pdo): void
{
    $user = currentUser();
    if ($user) {
        logAudit($pdo, $user['name'] . ' (' . ucfirst($user['role']) . ')', 'Logged out of Admin Portal.', $user['id']);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    jsonResponse(['ok' => true]);
}

/* =========================================================================
   ADMIN HANDLERS (SERVER-SIDE RBAC ENFORCED)
   ========================================================================= */

function handleAdminDashboard(PDO $pdo): void
{
    $user = requireAuth();

    $enqRows = $pdo->query('
        SELECT e.*, c.slot_date, c.slot_ist, c.guest_timezone, c.guest_local_time, c.meeting_link
        FROM enquiries e
        LEFT JOIN consultations c ON c.enquiry_id = e.id
        ORDER BY e.created_at DESC
    ')->fetchAll();

    $enquiries = array_map(static function (array $r): array {
        return [
            'id' => $r['id'],
            'type' => $r['type'],
            'createdAt' => substr($r['created_at'], 0, 16),
            'name' => $r['name'],
            'email' => $r['email'],
            'country' => $r['country'],
            'phone' => $r['phone'],
            'market' => $r['market'],
            'partySize' => $r['party_size'],
            'startDate' => $r['start_date'],
            'rooms' => $r['rooms'],
            'packageChoice' => $r['package_choice'],
            'interests' => json_decode((string)$r['interests_json'], true) ?: [],
            'message' => $r['message'],
            'status' => $r['status'],
            'notes' => $r['notes'] ?? '',
            'quote' => $r['quote_total'] !== null ? [
                'currency' => $r['quote_currency'],
                'total' => (float)$r['quote_total'],
                'deposit' => (float)$r['quote_deposit'],
                'balance' => (float)$r['quote_balance'],
                'quoteStatus' => $r['quote_status'] ?? 'Provisional',
                'issuedAt' => $r['quote_issued_at'],
            ] : null,
            'consultation' => $r['slot_date'] ? [
                'date' => $r['slot_date'],
                'slotIst' => $r['slot_ist'],
                'timezone' => $r['guest_timezone'],
                'localTime' => $r['guest_local_time'],
                'meetingLink' => $r['meeting_link'],
            ] : null,
        ];
    }, $enqRows);

    $auditLogs = $pdo->query('SELECT actor_label AS actor, action, DATE_FORMAT(created_at, "%Y-%m-%d %H:%i") AS time FROM audit_logs ORDER BY id DESC LIMIT 150')->fetchAll();

    $staffUsers = [];
    if ($user['role'] === 'owner') {
        $staffUsers = $pdo->query('SELECT id, name, email, role, is_active, last_login_at FROM users ORDER BY role ASC, id ASC')->fetchAll();
    }

    jsonResponse([
        'ok' => true,
        'user' => $user,
        'enquiries' => $enquiries,
        'auditLogs' => $auditLogs,
        'tours' => fetchTours($pdo, false),
        'markets' => fetchMarkets($pdo),
        'seasonalRates' => fetchSeasonalRates($pdo, false),
        'settings' => getSiteSettings($pdo),
        'users' => $staffUsers,
    ]);
}

function handleAdminUpdateEnquiry(PDO $pdo): void
{
    $user = requireAuth();
    $data = getJsonBody();

    $id = trim((string)($data['id'] ?? ''));
    $status = isset($data['status']) ? trim((string)$data['status']) : null;
    $notes = isset($data['notes']) ? trim((string)$data['notes']) : null;

    $allStatuses = ['New Enquiry', 'Quoted', 'Availability Pending', 'Awaiting Payment', 'Confirmed', 'Balance Due', 'Paid', 'Completed', 'Cancelled', 'Refunded'];
    $ownerOnlyStatuses = ['Quoted', 'Awaiting Payment', 'Balance Due', 'Paid', 'Cancelled', 'Refunded'];

    $stmt = $pdo->prepare('SELECT id, status, notes FROM enquiries WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        jsonResponse(['ok' => false, 'error' => 'Enquiry not found.'], 404);
    }

    if ($status !== null) {
        if (!in_array($status, $allStatuses, true)) {
            jsonResponse(['ok' => false, 'error' => 'Invalid enquiry status.'], 400);
        }
        if ($user['role'] !== 'owner' && in_array($status, $ownerOnlyStatuses, true)) {
            jsonResponse(['ok' => false, 'error' => 'Only Adeesha Haljothi (Owner) can set financial or cancellation statuses.'], 403);
        }
    }

    $newStatus = $status ?? $existing['status'];
    $newNotes = $notes ?? $existing['notes'];

    $upd = $pdo->prepare('UPDATE enquiries SET status = ?, notes = ? WHERE id = ?');
    $upd->execute([$newStatus, $newNotes, $id]);

    $actorLabel = $user['name'] . ' (' . ucfirst($user['role']) . ')';
    if ($newStatus !== $existing['status']) {
        logAudit($pdo, $actorLabel, "Changed status of {$id} from \"{$existing['status']}\" to \"{$newStatus}\".", $user['id']);
    }
    if ($notes !== null && $newNotes !== $existing['notes']) {
        logAudit($pdo, $actorLabel, "Updated availability/internal notes on {$id}.", $user['id']);
    }

    jsonResponse(['ok' => true]);
}

function handleAdminSaveQuote(PDO $pdo): void
{
    $user = requireOwner();
    $data = getJsonBody();

    $id = trim((string)($data['id'] ?? ''));
    $currency = in_array(($data['currency'] ?? 'AUD'), ['AUD', 'GBP', 'EUR'], true) ? $data['currency'] : 'AUD';
    $total = (float)($data['total'] ?? 0);
    $quoteStatus = ($data['quoteStatus'] ?? 'Provisional') === 'Confirmed' ? 'Confirmed' : 'Provisional';
    $sendEmail = !empty($data['sendEmail']);

    if ($total <= 0) {
        jsonResponse(['ok' => false, 'error' => 'Quote total must be greater than zero.'], 400);
    }

    $stmt = $pdo->prepare('SELECT * FROM enquiries WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $enq = $stmt->fetch();
    if (!$enq) {
        jsonResponse(['ok' => false, 'error' => 'Enquiry not found.'], 404);
    }

    // 45-day arrival payment rule
    $within45 = false;
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$enq['start_date'])) {
        $diffDays = (int)ceil((strtotime($enq['start_date']) - time()) / 86400);
        $within45 = ($diffDays <= 45);
    }

    $deposit = $within45 ? round($total, 2) : round($total * 0.25, 2);
    $balance = $within45 ? 0.00 : round($total - $deposit, 2);
    $issuedAt = date('Y-m-d');

    $upd = $pdo->prepare('
        UPDATE enquiries
        SET quote_currency = ?, quote_total = ?, quote_deposit = ?, quote_balance = ?, quote_status = ?, quote_issued_at = ?, status = "Quoted"
        WHERE id = ?
    ');
    $upd->execute([$currency, $total, $deposit, $balance, $quoteStatus, $issuedAt, $id]);

    logAudit($pdo, $user['name'] . ' (Owner)', "Issued {$quoteStatus} {$currency} quote ({$total}) for {$id}.", $user['id']);

    $emailResult = null;
    if ($sendEmail && filter_var($enq['email'], FILTER_VALIDATE_EMAIL)) {
        $html = "<p>Dear " . htmlspecialchars($enq['name']) . ",</p>"
            . "<p>Here is your <strong>{$quoteStatus}</strong> itemised quote for reference <strong>{$id}</strong> ({$enq['package_choice']}):</p>"
            . "<ul>"
            . "<li><strong>Currency:</strong> {$currency}</li>"
            . "<li><strong>Total Approved Quote:</strong> {$currency} " . number_format($total, 2) . "</li>"
            . "<li><strong>" . ($within45 ? 'Full Payment (within 45 days of arrival)' : '25% Deposit') . ":</strong> {$currency} " . number_format($deposit, 2) . "</li>"
            . "<li><strong>Balance Due (45 days prior to arrival):</strong> {$currency} " . number_format($balance, 2) . "</li>"
            . "</ul>"
            . "<p>Please reply to confirm if you would like to proceed. Phase 1 bookings are confirmed directly with our team.</p>"
            . "<p>Warm regards,<br>Adeesha Haljothi — SEYLORI Private Sri Lanka Tours</p>";
        $emailResult = sendSeyloriEmail($enq['email'], $enq['name'], "Your SEYLORI {$quoteStatus} Quote ({$id})", $html);
    }

    jsonResponse(['ok' => true, 'emailResult' => $emailResult]);
}

function handleAdminSavePricing(PDO $pdo): void
{
    $user = requireOwner();
    $data = getJsonBody();

    if (!empty($data['market']) && is_array($data['market'])) {
        $m = $data['market'];
        $code = strtoupper(trim((string)($m['code'] ?? '')));
        if (!in_array($code, ['AU', 'UK', 'EU'], true)) {
            jsonResponse(['ok' => false, 'error' => 'Invalid market code.'], 400);
        }

        $published = !empty($m['published']) ? 1 : 0;
        $rateStatus = trim((string)($m['rateStatus'] ?? ($published ? 'Provisional' : 'Enquiry Only')));
        $t2 = isset($m['tiers']['2']) && $m['tiers']['2'] !== '' && $m['tiers']['2'] !== null ? (float)$m['tiers']['2'] : null;
        $t4 = isset($m['tiers']['4']) && $m['tiers']['4'] !== '' && $m['tiers']['4'] !== null ? (float)$m['tiers']['4'] : null;
        $t5 = isset($m['tiers']['5']) && $m['tiers']['5'] !== '' && $m['tiers']['5'] !== null ? (float)$m['tiers']['5'] : null;
        $t6 = isset($m['tiers']['6']) && $m['tiers']['6'] !== '' && $m['tiers']['6'] !== null ? (float)$m['tiers']['6'] : null;
        $notes = trim((string)($m['seasonalNotes'] ?? ''));

        $stmt = $pdo->prepare('
            UPDATE pricing_markets
            SET published = ?, rate_status = ?, tier_2 = ?, tier_4 = ?, tier_5 = ?, tier_6 = ?, seasonal_notes = ?
            WHERE code = ?
        ');
        $stmt->execute([$published, $rateStatus, $t2, $t4, $t5, $t6, $notes, $code]);

        logAudit($pdo, $user['name'] . ' (Owner)', "Updated {$code} pricing/publish status ({$rateStatus}, published={$published}).", $user['id']);
    }

    if (!empty($data['addSeasonal']) && is_array($data['addSeasonal'])) {
        $s = $data['addSeasonal'];
        $stmt = $pdo->prepare('
            INSERT INTO seasonal_rates (market_code, season_name, start_date, end_date, tier_2, tier_4, tier_5, tier_6, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
        ');
        $stmt->execute([
            $s['marketCode'] ?? 'AU',
            trim((string)($s['seasonName'] ?? 'Peak Season')),
            $s['startDate'],
            $s['endDate'],
            $s['tier2'] !== '' ? (float)$s['tier2'] : null,
            $s['tier4'] !== '' ? (float)$s['tier4'] : null,
            $s['tier5'] !== '' ? (float)$s['tier5'] : null,
            $s['tier6'] !== '' ? (float)$s['tier6'] : null,
        ]);
        logAudit($pdo, $user['name'] . ' (Owner)', "Added seasonal pricing window \"{$s['seasonName']}\" ({$s['marketCode']}).", $user['id']);
    }

    if (!empty($data['deleteSeasonalId'])) {
        $sid = (int)$data['deleteSeasonalId'];
        $pdo->prepare('DELETE FROM seasonal_rates WHERE id = ?')->execute([$sid]);
        logAudit($pdo, $user['name'] . ' (Owner)', "Deleted seasonal pricing window #{$sid}.", $user['id']);
    }

    jsonResponse([
        'ok' => true,
        'markets' => fetchMarkets($pdo),
        'seasonalRates' => fetchSeasonalRates($pdo, false),
    ]);
}

function handleAdminSaveTour(PDO $pdo): void
{
    $user = requireOwner();
    $data = getJsonBody();
    $t = $data['tour'] ?? null;
    if (!is_array($t) || empty($t['id']) || empty($t['title'])) {
        jsonResponse(['ok' => false, 'error' => 'Tour ID and title are required.'], 400);
    }

    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$t['id']);
    $stmt = $pdo->prepare('
        INSERT INTO tours (
            id, title, subtitle, duration, package_type, route, hero_image, published, summary,
            itinerary_json, inclusions_json, exclusions_json, optional_extras_json, faqs_json,
            seo_title, seo_description, sort_order
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            title = VALUES(title),
            subtitle = VALUES(subtitle),
            duration = VALUES(duration),
            package_type = VALUES(package_type),
            route = VALUES(route),
            hero_image = VALUES(hero_image),
            published = VALUES(published),
            summary = VALUES(summary),
            itinerary_json = VALUES(itinerary_json),
            inclusions_json = VALUES(inclusions_json),
            exclusions_json = VALUES(exclusions_json),
            optional_extras_json = VALUES(optional_extras_json),
            faqs_json = VALUES(faqs_json),
            seo_title = VALUES(seo_title),
            seo_description = VALUES(seo_description)
    ');
    $stmt->execute([
        $id,
        trim((string)$t['title']),
        trim((string)($t['subtitle'] ?? '')),
        trim((string)($t['duration'] ?? '10 Days / 9 Nights')),
        trim((string)($t['packageType'] ?? 'Land package only')),
        trim((string)($t['route'] ?? '')),
        trim((string)($t['heroImage'] ?? '')),
        !empty($t['published']) ? 1 : 0,
        trim((string)($t['summary'] ?? '')),
        json_encode($t['itinerary'] ?? [], JSON_UNESCAPED_UNICODE),
        json_encode($t['inclusions'] ?? [], JSON_UNESCAPED_UNICODE),
        json_encode($t['exclusions'] ?? [], JSON_UNESCAPED_UNICODE),
        json_encode($t['optionalExtras'] ?? [], JSON_UNESCAPED_UNICODE),
        json_encode($t['faqs'] ?? [], JSON_UNESCAPED_UNICODE),
        trim((string)($t['seoTitle'] ?? '')),
        trim((string)($t['seoDescription'] ?? '')),
        (int)($t['sortOrder'] ?? 10),
    ]);

    logAudit($pdo, $user['name'] . ' (Owner)', "Saved tour content for \"{$t['title']}\" ({$id}).", $user['id']);
    jsonResponse(['ok' => true, 'tours' => fetchTours($pdo, false)]);
}

function handleAdminSaveSettings(PDO $pdo): void
{
    $user = requireOwner();
    $data = getJsonBody();
    $settings = $data['settings'] ?? [];
    $allowedKeys = ['contact_email', 'whatsapp_url', 'instagram_url', 'facebook_url', 'team_photo_owner', 'team_photo_hotel', 'team_photo_drivers'];

    $stmt = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    foreach ($allowedKeys as $k) {
        if (array_key_exists($k, $settings)) {
            $stmt->execute([$k, trim((string)$settings[$k])]);
        }
    }

    logAudit($pdo, $user['name'] . ' (Owner)', 'Updated verified contact details & team photo settings.', $user['id']);
    jsonResponse(['ok' => true, 'settings' => getSiteSettings($pdo)]);
}

function handleAdminSaveUser(PDO $pdo): void
{
    $user = requireOwner();
    $data = getJsonBody();
    $action = (string)($data['action'] ?? 'create');

    if ($action === 'create') {
        $name = trim((string)($data['name'] ?? ''));
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $password = (string)($data['password'] ?? '');
        $role = ($data['role'] ?? 'staff') === 'owner' ? 'owner' : 'staff';

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            jsonResponse(['ok' => false, 'error' => 'Valid name, email, and 8+ character password required.'], 400);
        }

        $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT), $role]);
        logAudit($pdo, $user['name'] . ' (Owner)', "Created {$role} user account for {$name} ({$email}).", $user['id']);
    } elseif ($action === 'toggle') {
        $targetId = (int)($data['userId'] ?? 0);
        if ($targetId === $user['id']) {
            jsonResponse(['ok' => false, 'error' => 'You cannot deactivate your own Owner account.'], 400);
        }
        $pdo->prepare('UPDATE users SET is_active = NOT is_active WHERE id = ?')->execute([$targetId]);
        logAudit($pdo, $user['name'] . ' (Owner)', "Toggled active status for user #{$targetId}.", $user['id']);
    }

    $users = $pdo->query('SELECT id, name, email, role, is_active, last_login_at FROM users ORDER BY role ASC, id ASC')->fetchAll();
    jsonResponse(['ok' => true, 'users' => $users]);
}

function handleAdminUpload(PDO $pdo): void
{
    $user = requireOwner();

    if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        jsonResponse(['ok' => false, 'error' => 'No valid file uploaded.'], 400);
    }

    $file = $_FILES['file'];
    if ($file['size'] > 5 * 1024 * 1024) {
        jsonResponse(['ok' => false, 'error' => 'Image must be 5 MB or smaller.'], 400);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($extMap[$mime])) {
        jsonResponse(['ok' => false, 'error' => 'Only JPG, PNG, and WebP images are allowed.'], 400);
    }

    $uploadDir = dirname(__DIR__) . '/uploads';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $filename = 'seylori-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $extMap[$mime];
    $dest = $uploadDir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        jsonResponse(['ok' => false, 'error' => 'Failed to store uploaded file.'], 500);
    }

    $publicUrl = 'uploads/' . $filename;
    logAudit($pdo, $user['name'] . ' (Owner)', "Uploaded media file {$publicUrl}.", $user['id']);
    jsonResponse(['ok' => true, 'url' => $publicUrl]);
}
