<?php
declare(strict_types=1);

/**
 * SEYLORI — Lightweight Zero-Dependency SMTP Mailer
 * Supports Spacemail SSL (port 465), STARTTLS (port 587), and optional .ics attachments.
 */

function sendSeyloriEmail(
    string $toEmail,
    string $toName,
    string $subject,
    string $htmlBody,
    string $textBody = '',
    ?array $icsAttachment = null
): array {
    global $CONFIG;
    $smtp = $CONFIG['smtp'] ?? [];

    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['sent' => false, 'reason' => 'Invalid recipient email'];
    }

    if (empty($smtp['enabled'])) {
        return ['sent' => false, 'reason' => 'SMTP disabled in api/config.php'];
    }

    $fromEmail = $smtp['from_email'] ?? ($CONFIG['site']['business_email'] ?? 'enquiries@seylori.com');
    $fromName = $smtp['from_name'] ?? 'SEYLORI Private Sri Lanka Tours';
    $boundary = '=_Seylori_' . bin2hex(random_bytes(8));
    $altBoundary = '=_SeyloriAlt_' . bin2hex(random_bytes(8));

    $headers = [
        'Date: ' . date('r'),
        'From: ' . encodeMailHeader($fromName) . " <{$fromEmail}>",
        'To: ' . encodeMailHeader($toName ?: $toEmail) . " <{$toEmail}>",
        'Reply-To: ' . $fromEmail,
        'Subject: ' . encodeMailHeader($subject),
        'MIME-Version: 1.0',
    ];

    if ($textBody === '') {
        $textBody = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $htmlBody)));
    }

    if ($icsAttachment !== null) {
        $headers[] = "Content-Type: multipart/mixed; boundary=\"{$boundary}\"";
        $body  = "--{$boundary}\r\n";
        $body .= "Content-Type: multipart/alternative; boundary=\"{$altBoundary}\"\r\n\r\n";
        $body .= buildAlternativePart($altBoundary, $textBody, $htmlBody);
        $body .= "--{$boundary}\r\n";
        $icsFilename = $icsAttachment['filename'] ?? 'consultation.ics';
        $icsContent = $icsAttachment['content'] ?? '';
        $body .= "Content-Type: text/calendar; charset=\"UTF-8\"; method=REQUEST; name=\"{$icsFilename}\"\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n";
        $body .= "Content-Disposition: attachment; filename=\"{$icsFilename}\"\r\n\r\n";
        $body .= chunk_split(base64_encode($icsContent)) . "\r\n";
        $body .= "--{$boundary}--\r\n";
    } else {
        $headers[] = "Content-Type: multipart/alternative; boundary=\"{$altBoundary}\"";
        $body = buildAlternativePart($altBoundary, $textBody, $htmlBody);
    }

    $rawMessage = implode("\r\n", $headers) . "\r\n\r\n" . $body;

    try {
        smtpDispatch($smtp, $fromEmail, $toEmail, $rawMessage);
        return ['sent' => true, 'reason' => 'Delivered via SMTP'];
    } catch (Throwable $e) {
        error_log('SEYLORI SMTP error: ' . $e->getMessage());
        return ['sent' => false, 'reason' => $e->getMessage()];
    }
}

function buildAlternativePart(string $boundary, string $textBody, string $htmlBody): string
{
    $part  = "--{$boundary}\r\n";
    $part .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $part .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $part .= chunk_split(base64_encode($textBody)) . "\r\n";
    $part .= "--{$boundary}\r\n";
    $part .= "Content-Type: text/html; charset=UTF-8\r\n";
    $part .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $part .= chunk_split(base64_encode($htmlBody)) . "\r\n";
    $part .= "--{$boundary}--\r\n";
    return $part;
}

function encodeMailHeader(string $value): string
{
    if (preg_match('/[^\x20-\x7E]/', $value)) {
        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }
    return $value;
}

function smtpDispatch(array $smtp, string $fromEmail, string $toEmail, string $rawMessage): void
{
    $host = (string)$smtp['host'];
    $port = (int)($smtp['port'] ?? 465);
    $encryption = strtolower((string)($smtp['encryption'] ?? 'ssl'));
    $username = (string)$smtp['username'];
    $password = (string)$smtp['password'];

    $transport = ($encryption === 'ssl') ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";
    $socket = @stream_socket_client($transport, $errno, $errstr, 12);
    if (!$socket) {
        throw new RuntimeException("SMTP connect failed ({$errno}): {$errstr}");
    }
    stream_set_timeout($socket, 12);

    smtpExpect($socket, [220]);
    $ehloHost = $_SERVER['SERVER_NAME'] ?? 'seylori.com';
    smtpCommand($socket, "EHLO {$ehloHost}", [250]);

    if ($encryption === 'tls') {
        smtpCommand($socket, 'STARTTLS', [220]);
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            throw new RuntimeException('STARTTLS handshake failed');
        }
        smtpCommand($socket, "EHLO {$ehloHost}", [250]);
    }

    if ($username !== '') {
        smtpCommand($socket, 'AUTH LOGIN', [334]);
        smtpCommand($socket, base64_encode($username), [334]);
        smtpCommand($socket, base64_encode($password), [235]);
    }

    smtpCommand($socket, "MAIL FROM:<{$fromEmail}>", [250]);
    smtpCommand($socket, "RCPT TO:<{$toEmail}>", [250, 251]);
    smtpCommand($socket, 'DATA', [354]);

    // Dot-stuff lines starting with '.'
    $safeBody = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $rawMessage));
    $safeBody = str_replace("\n", "\r\n", $safeBody);
    fwrite($socket, $safeBody . "\r\n.\r\n");
    smtpExpect($socket, [250]);

    @fwrite($socket, "QUIT\r\n");
    fclose($socket);
}

function smtpCommand($socket, string $cmd, array $expectedCodes): void
{
    fwrite($socket, $cmd . "\r\n");
    smtpExpect($socket, $expectedCodes);
}

function smtpExpect($socket, array $expectedCodes): void
{
    $response = '';
    while ($line = fgets($socket, 515)) {
        $response .= $line;
        if (strlen($line) >= 4 && $line[3] === ' ') {
            break;
        }
    }
    $code = (int)substr($response, 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        throw new RuntimeException("Unexpected SMTP response ({$code}): " . trim($response));
    }
}
