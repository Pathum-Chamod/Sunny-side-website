<?php
declare(strict_types=1);

/**
 * SEYLORI — REST API Router (PHP 8 + MySQL PDO)
 */

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/review_book.php';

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
    authCurrentUser($pdo);
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    if ($method === 'POST' && (!isset($_SERVER['HTTP_X_CSRF_TOKEN'])
        || !hash_equals($_SESSION['csrf_token'], (string)$_SERVER['HTTP_X_CSRF_TOKEN']))) {
        jsonResponse(['ok' => false, 'error' => 'Your session expired. Refresh the page and try again.'], 403);
    }
    if (str_starts_with($route, 'auth/') && $method === 'POST') {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
        $localTest = PHP_SAPI === 'cli-server' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
        if (!$https && !$localTest) {
            jsonResponse(['ok' => false, 'error' => 'Secure HTTPS is required.'], 403);
        }
    }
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
            handleConsultationRequest($pdo);
            break;

        case 'auth/login':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            authLogin($pdo);
            break;

        case 'auth/verify':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            authVerify($pdo);
            break;

        case 'auth/forgot':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            authForgot($pdo);
            break;

        case 'auth/reset':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            authReset($pdo);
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

        case 'admin/consultations/meeting':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleConsultationMeeting($pdo);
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

        case 'admin/review-book/save':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleAdminSaveReviewBook($pdo);
            break;

        case 'admin/bank-transfer/save':
            if ($method !== 'POST') jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
            handleAdminSaveBankTransfer($pdo);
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

function fetchMarkets(PDO $pdo, bool $publicOnly = false): array
{
    $rows = $pdo->query('SELECT * FROM pricing_markets ORDER BY FIELD(code, "AU", "UK", "EU")')->fetchAll();
    $markets = [];
    foreach ($rows as $r) {
        $showRates = !$publicOnly || ((bool)$r['published'] && $r['rate_status'] === 'Confirmed');
        $markets[$r['code']] = [
            'code' => $r['code'],
            'name' => $r['name'],
            'currency' => $r['currency'],
            'symbol' => $r['symbol'],
            'published' => (bool)$r['published'] && $showRates,
            'rateStatus' => $showRates ? $r['rate_status'] : 'Enquiry Only',
            'tiers' => [
                '2' => $showRates && $r['tier_2'] !== null ? (float)$r['tier_2'] : null,
                '4' => $showRates && $r['tier_4'] !== null ? (float)$r['tier_4'] : null,
                '5' => $showRates && $r['tier_5'] !== null ? (float)$r['tier_5'] : null,
                '6' => $showRates && $r['tier_6'] !== null ? (float)$r['tier_6'] : null,
            ],
            'seasonalNotes' => $showRates ? ($r['seasonal_notes'] ?? '') : '',
        ];
    }
    return $markets;
}

function fetchSeasonalRates(PDO $pdo, bool $onlyActive = true): array
{
    $sql = $onlyActive
        ? "SELECT s.* FROM seasonal_rates s JOIN pricing_markets m ON m.code = s.market_code WHERE s.is_active = 1 AND m.published = 1 AND m.rate_status = 'Confirmed' ORDER BY s.start_date ASC"
        : 'SELECT * FROM seasonal_rates ORDER BY start_date ASC';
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

function getBankTransferSettings(array $settings): array
{
    $emptyAccount = ['enabled' => false, 'bankName' => '', 'accountName' => '', 'accountNumber' => '', 'routing' => '', 'currency' => '', 'instructions' => ''];
    if (!array_key_exists('bank_transfer', $settings)) {
        return ['enabled' => false, 'accounts' => [$emptyAccount, $emptyAccount]];
    }
    $value = json_decode($settings['bank_transfer'], true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($value) || !is_bool($value['enabled'] ?? null)
        || !isset($value['accounts']) || !is_array($value['accounts']) || count($value['accounts']) !== 2) {
        throw new RuntimeException('Invalid bank transfer settings.');
    }
    foreach ($value['accounts'] as $account) {
        if (!is_array($account) || !is_bool($account['enabled'] ?? null)) {
            throw new RuntimeException('Invalid bank transfer account.');
        }
        foreach (['bankName', 'accountName', 'accountNumber', 'routing', 'currency', 'instructions'] as $field) {
            if (!isset($account[$field]) || !is_string($account[$field])) {
                throw new RuntimeException('Invalid bank transfer account field.');
            }
        }
    }
    return $value;
}

function publicBankTransfer(array $settings): array
{
    $transfer = getBankTransferSettings($settings);
    if (!$transfer['enabled']) return [];
    $accounts = [];
    foreach ($transfer['accounts'] as $index => $account) {
        if ($account['enabled']) {
            $accounts[] = [
                'label' => $index === 0 ? 'Primary account' : 'Secondary account',
                'bankName' => $account['bankName'],
                'accountName' => $account['accountName'],
                'accountNumber' => $account['accountNumber'],
                'routing' => $account['routing'],
                'currency' => $account['currency'],
                'instructions' => $account['instructions'],
            ];
        }
    }
    return $accounts;
}

function handleBootstrap(PDO $pdo): void
{
    global $CONFIG;
    $settings = getSiteSettings($pdo);
    $publicSettings = [
        'contact_email' => $settings['contact_email'] ?? ($CONFIG['site']['business_email'] ?? 'enquiries@seylori.com'),
        'whatsapp_url' => $settings['whatsapp_url'] ?? ($CONFIG['site']['whatsapp_url'] ?? 'https://wa.me/'),
        'instagram_url' => $settings['instagram_url'] ?? '',
        'facebook_url' => $settings['facebook_url'] ?? '',
        'brand_logo' => $settings['brand_logo'] ?? '',
        'brand_favicon' => $settings['brand_favicon'] ?? '',
        'home_hero_image' => $settings['home_hero_image'] ?? '',
        'team_photo_owner' => $settings['team_photo_owner'] ?? '',
        'team_photo_hotel' => $settings['team_photo_hotel'] ?? '',
        'team_photo_drivers' => $settings['team_photo_drivers'] ?? '',
    ];

    jsonResponse([
        'ok' => true,
        'csrfToken' => $_SESSION['csrf_token'],
        'markets' => fetchMarkets($pdo, true),
        'seasonalRates' => fetchSeasonalRates($pdo, true),
        'tours' => fetchTours($pdo, true),
        'settings' => $publicSettings,
        'reviewBook' => getReviewBook($settings),
        'bankTransfer' => publicBankTransfer($settings),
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
    $businessMail = sendSeyloriEmail($bizEmail, 'SEYLORI Enquiries', "[SEYLORI] New {$type} ({$ref}) — {$name}", $bizHtml);

    $guestHtml = "<p>Dear " . htmlspecialchars($name) . ",</p>"
        . "<p>Thank you for contacting <strong>SEYLORI — Private Sri Lanka Tours</strong>. Your reference is <strong>{$ref}</strong>.</p>"
        . "<p>We are verifying local hotel, vehicle, and guide availability for your request and will reply personally with an itemised quote. No payment has been taken.</p>"
        . "<p>Warm regards,<br>Adeesha Haljothi &amp; the SEYLORI Team</p>";
    $guestMail = sendSeyloriEmail($email, $name, "We received your SEYLORI enquiry ({$ref})", $guestHtml);
    if (!$businessMail['sent'] || !$guestMail['sent']) {
        error_log("SEYLORI enquiry {$ref}: notification delivery failed.");
    }

    jsonResponse([
        'ok' => true,
        'reference' => $ref,
        'type' => $type,
        'createdAt' => date('Y-m-d H:i'),
        'emailSent' => $guestMail['sent'],
        'notificationSent' => $businessMail['sent'],
    ], 201);
}

function handleConsultationRequest(PDO $pdo): void
{
    global $CONFIG;
    $data = getJsonBody();
    verifySpamProtection($data);
    if (trim((string)($data['spamCheck'] ?? '')) !== '7' && empty($CONFIG['turnstile']['secret_key'])) {
        jsonResponse(['ok' => false, 'error' => 'Please answer the spam check correctly.'], 400);
    }

    $name = trim((string)($data['name'] ?? ''));
    $email = trim((string)($data['email'] ?? ''));
    $country = trim((string)($data['country'] ?? ''));
    $phone = trim((string)($data['phone'] ?? ''));
    $notes = trim((string)($data['notes'] ?? ''));
    $timezone = trim((string)($data['timezone'] ?? ''));
    $local = trim((string)($data['localDateTime'] ?? ''));
    $market = (string)($data['market'] ?? '');
    if ($name === '' || mb_strlen($name) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 190 || $country === '' || mb_strlen($country) > 100
        || mb_strlen($phone) > 60 || mb_strlen($notes) > 4000
        || !in_array($market, ['AU', 'UK', 'EU'], true) || empty($data['privacyAccepted'])) {
        jsonResponse(['ok' => false, 'error' => 'Please complete the required fields and accept the privacy notice.'], 400);
    }
    if (!in_array($timezone, timezone_identifiers_list(), true) || strlen($timezone) > 80) {
        jsonResponse(['ok' => false, 'error' => 'Please select a valid timezone.'], 400);
    }
    $zone = new DateTimeZone($timezone);
    $requested = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $local, $zone);
    if (!$requested || $requested->format('Y-m-d\TH:i') !== $local
        || $requested <= new DateTimeImmutable('now', new DateTimeZone('UTC'))
        || $requested > new DateTimeImmutable('+1 year', new DateTimeZone('UTC'))) {
        jsonResponse(['ok' => false, 'error' => 'Please choose a valid future date and time within the next year.'], 400);
    }
    $transitions = $zone->getTransitions($requested->getTimestamp() - 86400, $requested->getTimestamp() + 86400);
    foreach ($transitions ?: [] as $transition) {
        $alternative = $requested->getTimestamp() + $requested->getOffset() - $transition['offset'];
        if ($alternative !== $requested->getTimestamp()
            && (new DateTimeImmutable('@' . $alternative))->setTimezone($zone)->format('Y-m-d\TH:i') === $local) {
            jsonResponse(['ok' => false, 'error' => 'That local time occurs twice during a daylight-saving change. Please choose another time.'], 400);
        }
    }
    $utc = $requested->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $ref = 'CALL-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(5)));
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO enquiries (id, type, name, email, country, phone, market, party_size, start_date, rooms, package_choice, interests_json, message, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$ref, 'Consultation Call', $name, $email, $country, $phone, $market, 'TBD', $requested->format('Y-m-d'), 'Consultation', 'Free Consultation Call', '[]', $notes, 'Availability Pending', 'Requested via website; time not yet confirmed.']);
        $pdo->prepare('INSERT INTO consultation_requests (enquiry_id, requested_at_utc, guest_timezone) VALUES (?, ?, ?)')->execute([$ref, $utc, $timezone]);
        logAudit($pdo, 'Guest (' . $name . ')', "Requested consultation {$ref}.");
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $displayTime = $requested->format('Y-m-d H:i T') . ' (' . $timezone . ')';
    $settings = getSiteSettings($pdo);
    $bizEmail = $settings['contact_email'] ?? ($CONFIG['site']['business_email'] ?? '');
    $business = sendSeyloriEmail($bizEmail, 'SEYLORI', "Consultation request {$ref}", '<p>New consultation request. Please review the admin dashboard and confirm availability.</p><p>Reference: ' . htmlspecialchars($ref) . '<br>Requested time: ' . htmlspecialchars($displayTime) . '</p>');
    $guest = sendSeyloriEmail($email, $name, "Consultation request {$ref}", '<p>Thank you for your request. Your preferred time is ' . htmlspecialchars($displayTime) . '.</p><p>This is not yet confirmed. Our team will contact you about availability and send a meeting link.</p><p>Reference: ' . htmlspecialchars($ref) . '</p>');
    if (!$business['sent'] || !$guest['sent']) {
        error_log("SEYLORI consultation {$ref}: notification delivery failed.");
    }
    jsonResponse(['ok' => true, 'reference' => $ref, 'emailSent' => $guest['sent'], 'notificationSent' => $business['sent']], 201);
}

function handleConsultationMeeting(PDO $pdo): void
{
    $user = requireAuth();
    $data = getJsonBody();
    $id = trim((string)($data['id'] ?? ''));
    $url = trim((string)($data['meetingLink'] ?? ''));
    $parts = parse_url($url);
    if (strlen($url) > 1000 || !filter_var($url, FILTER_VALIDATE_URL) || !is_array($parts)
        || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
        || isset($parts['user']) || isset($parts['pass'])) {
        jsonResponse(['ok' => false, 'error' => 'Enter a valid HTTPS meeting link.'], 400);
    }
    $stmt = $pdo->prepare('SELECT e.id, e.name, e.email, e.status, c.requested_at_utc, c.guest_timezone FROM enquiries e JOIN consultation_requests c ON c.enquiry_id = e.id WHERE e.id = ?');
    $stmt->execute([$id]);
    $request = $stmt->fetch();
    if (!$request) jsonResponse(['ok' => false, 'error' => 'Consultation request not found.'], 404);
    if (in_array($request['status'], ['Cancelled', 'Completed'], true)) {
        jsonResponse(['ok' => false, 'error' => 'This consultation is closed.'], 400);
    }
    $requested = new DateTimeImmutable($request['requested_at_utc'], new DateTimeZone('UTC'));
    if ($requested <= new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
        jsonResponse(['ok' => false, 'error' => 'The requested time has passed. Arrange a new time with the guest.'], 400);
    }
    $pdo->prepare('UPDATE consultation_requests SET meeting_link = ?, link_sent_at = NULL WHERE enquiry_id = ?')->execute([$url, $id]);
    $pdo->prepare("UPDATE enquiries SET status = 'Availability Pending' WHERE id = ?")->execute([$id]);
    logAudit($pdo, $user['name'] . ' (' . ucfirst($user['role']) . ')', "Saved meeting link for consultation {$id}.", $user['id']);
    $displayTime = $requested->setTimezone(new DateTimeZone($request['guest_timezone']))->format('Y-m-d H:i T') . ' (' . $request['guest_timezone'] . ')';
    $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $html = '<p>Dear ' . htmlspecialchars($request['name'], ENT_QUOTES, 'UTF-8') . ',</p><p>Your consultation is confirmed for ' . htmlspecialchars($displayTime, ENT_QUOTES, 'UTF-8') . '.</p><p>Meeting link: <a href="' . $safeUrl . '">' . $safeUrl . '</a></p><p>Reference: ' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '</p>';
    $sent = sendSeyloriEmail($request['email'], $request['name'], "Consultation confirmation {$id}", $html);
    if (!$sent['sent']) {
        error_log("SEYLORI consultation {$id}: confirmation delivery failed.");
        jsonResponse(['ok' => false, 'error' => 'The link was saved, but the confirmation email could not be sent. Check SMTP and retry.'], 503);
    }
    $pdo->prepare('UPDATE consultation_requests SET link_sent_at = NOW() WHERE enquiry_id = ?')->execute([$id]);
    $pdo->prepare("UPDATE enquiries SET status = 'Confirmed' WHERE id = ?")->execute([$id]);
    logAudit($pdo, $user['name'] . ' (' . ucfirst($user['role']) . ')', "Sent consultation confirmation for {$id}.", $user['id']);
    jsonResponse(['ok' => true]);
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
        SELECT e.*, c.slot_date, c.slot_ist, c.guest_timezone, c.guest_local_time, c.meeting_link,
               r.requested_at_utc, r.guest_timezone AS request_timezone, r.meeting_link AS request_meeting_link, r.link_sent_at
        FROM enquiries e
        LEFT JOIN consultations c ON c.enquiry_id = e.id
        LEFT JOIN consultation_requests r ON r.enquiry_id = e.id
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
            'consultationRequest' => $r['requested_at_utc'] ? [
                'requestedAtUtc' => str_replace(' ', 'T', $r['requested_at_utc']) . 'Z',
                'timezone' => $r['request_timezone'],
                'meetingLink' => $r['request_meeting_link'],
                'linkSentAt' => $r['link_sent_at'],
            ] : null,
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

    $settings = getSiteSettings($pdo);
    $bankTransferSettings = $user['role'] === 'owner' ? getBankTransferSettings($settings) : null;
    unset($settings['bank_transfer']);
    jsonResponse([
        'ok' => true,
        'user' => $user,
        'enquiries' => $enquiries,
        'auditLogs' => $auditLogs,
        'tours' => fetchTours($pdo, false),
        'markets' => fetchMarkets($pdo),
        'seasonalRates' => fetchSeasonalRates($pdo, false),
        'settings' => $settings,
        'bankTransferSettings' => $bankTransferSettings,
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

    if ($sendEmail && empty($emailResult['sent'])) {
        error_log("SEYLORI quote {$id}: email delivery failed.");
    }
    jsonResponse(['ok' => true, 'emailSent' => $sendEmail ? !empty($emailResult['sent']) : null]);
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
    $allowedKeys = ['contact_email', 'whatsapp_url', 'instagram_url', 'facebook_url', 'brand_logo', 'brand_favicon', 'home_hero_image', 'team_photo_owner', 'team_photo_hotel', 'team_photo_drivers'];

    foreach (['brand_logo' => false, 'brand_favicon' => true, 'home_hero_image' => false] as $key => $favicon) {
        if (array_key_exists($key, $settings) && (!is_string($settings[$key])
            || !validBrandImage(trim($settings[$key]), $favicon, dirname(__DIR__) . '/uploads'))) {
            jsonResponse(['ok' => false, 'error' => $favicon
                ? 'Upload a square PNG favicon, or clear the field to restore the default.'
                : 'Upload a valid JPG, PNG, or WebP image, or clear the field to restore the default.'], 400);
        }
    }

    $stmt = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    foreach ($allowedKeys as $k) {
        if (array_key_exists($k, $settings)) {
            $stmt->execute([$k, trim((string)$settings[$k])]);
        }
    }

    logAudit($pdo, $user['name'] . ' (Owner)', 'Updated verified contact details & team photo settings.', $user['id']);
    $settings = getSiteSettings($pdo);
    unset($settings['bank_transfer']);
    jsonResponse(['ok' => true, 'settings' => $settings]);
}

function handleAdminSaveReviewBook(PDO $pdo): void
{
    $user = requireOwner();
    $data = getJsonBody();
    if (!empty($data['pages']) && ($data['approved'] ?? false) !== true) {
        jsonResponse(['ok' => false, 'error' => 'Confirm permission and the privacy check before saving.'], 400);
    }
    try {
        $pages = validateReviewBook($data['pages'] ?? null, dirname(__DIR__) . '/uploads');
    } catch (InvalidArgumentException $e) {
        jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
    }
    $value = json_encode($pages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        $stmt->execute(['review_book', $value]);
        logAudit($pdo, $user['name'] . ' (Owner)', 'Updated the public guest review book.', $user['id']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    jsonResponse(['ok' => true, 'reviewBook' => $pages]);
}

function handleAdminSaveBankTransfer(PDO $pdo): void
{
    $user = requireOwner();
    $input = getJsonBody();
    if (!is_bool($input['enabled'] ?? null) || !isset($input['accounts'])
        || !is_array($input['accounts']) || !array_is_list($input['accounts']) || count($input['accounts']) !== 2) {
        jsonResponse(['ok' => false, 'error' => 'Please provide both account settings and a valid visibility choice.'], 400);
    }
    $fields = ['bankName' => 120, 'accountName' => 150, 'accountNumber' => 120, 'routing' => 180, 'currency' => 3, 'instructions' => 500];
    $accounts = [];
    foreach ($input['accounts'] as $index => $account) {
        if (!is_array($account) || !is_bool($account['enabled'] ?? null)) {
            jsonResponse(['ok' => false, 'error' => 'Invalid account visibility choice.'], 400);
        }
        $clean = ['enabled' => $account['enabled']];
        foreach ($fields as $field => $limit) {
            if (!isset($account[$field]) || !is_string($account[$field])) {
                jsonResponse(['ok' => false, 'error' => 'Please provide valid account details.'], 400);
            }
            $value = trim($account[$field]);
            if (mb_strlen($value) > $limit || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                jsonResponse(['ok' => false, 'error' => 'Account details contain invalid characters or are too long.'], 400);
            }
            $clean[$field] = $field === 'currency' ? strtoupper($value) : $value;
        }
        if ($clean['currency'] !== '' && !preg_match('/^[A-Z]{3}$/', $clean['currency'])) {
            jsonResponse(['ok' => false, 'error' => 'Currency must be a three-letter code, such as AUD.'], 400);
        }
        if ($input['enabled'] && $clean['enabled']
            && ($clean['bankName'] === '' || $clean['accountName'] === '' || $clean['accountNumber'] === '' || $clean['currency'] === '')) {
            jsonResponse(['ok' => false, 'error' => 'A visible account requires a bank, account holder, account number and currency.'], 400);
        }
        $accounts[] = $clean;
    }
    if ($input['enabled'] && !$accounts[0]['enabled'] && !$accounts[1]['enabled']) {
        jsonResponse(['ok' => false, 'error' => 'Select at least one account to show, or hide bank transfers.'], 400);
    }
    $value = ['enabled' => $input['enabled'], 'accounts' => $accounts];
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        $stmt->execute(['bank_transfer', json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        logAudit($pdo, $user['name'] . ' (Owner)', 'Updated bank transfer details and visibility.', $user['id']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    jsonResponse(['ok' => true, 'bankTransferSettings' => $value, 'bankTransfer' => publicBankTransfer(['bank_transfer' => json_encode($value, JSON_THROW_ON_ERROR)])]);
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
