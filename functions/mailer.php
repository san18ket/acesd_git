<?php
declare(strict_types=1);

/**
 * Email Delivery Service Contract (RFC-5321/4954 Authenticated SMTP + Local Preview)
 * Supports MAIL_DRIVER=disabled | local_log (non-production) | smtp (STARTTLS/SSL/Auth).
 */

function sanitizeMailHeaderText(string $value): string
{
    return trim((string)preg_replace('/[\r\n\x00-\x1F\x7F]+/', ' ', $value));
}

function getMailConfigurationStatus(): array
{
    $driver = defined('MAIL_DRIVER') ? (string)MAIL_DRIVER : 'disabled';
    if (defined('APP_ENV') && APP_ENV === 'production' && $driver === 'local_log') {
        $driver = 'disabled';
    }
    $from = defined('MAIL_FROM_ADDRESS') ? sanitizeMailHeaderText((string)MAIL_FROM_ADDRESS) : '';
    $host = defined('MAIL_HOST') ? sanitizeMailHeaderText((string)MAIL_HOST) : '';
    return [
        'driver'       => $driver,
        'configured'   => $driver === 'smtp' && $host !== '' && $from !== '' && validateEmail($from),
        'host'         => $host,
        'port'         => defined('MAIL_PORT') ? (int)MAIL_PORT : 587,
        'encryption'   => defined('MAIL_ENCRYPTION') ? (string)MAIL_ENCRYPTION : 'tls',
        'from_address' => $from,
        'from_name'    => defined('MAIL_FROM_NAME') ? sanitizeMailHeaderText((string)MAIL_FROM_NAME) : APP_NAME,
    ];
}

function renderAcesdEmailHtml(string $subject, string $bodyText): string
{
    $brandName = e(defined('APP_NAME') ? APP_NAME : 'ACESD');
    $safeSub   = e($subject);
    $paras     = preg_split('/\r\n|\r|\n/', trim($bodyText)) ?: [];
    $bodyHtml  = '';
    foreach ($paras as $line) {
        $trim = trim($line);
        if ($trim === '') {
            continue;
        }
        $escaped = e($trim);
        $escaped = preg_replace(
            '~(https?://[^\s&lt;&gt;"]+)~i',
            '<a href="$1" style="color:#1C5973;text-decoration:underline;">$1</a>',
            $escaped
        ) ?? $escaped;
        $bodyHtml .= '<p style="margin:0 0 12px;color:#3f3e3b;font-size:14px;line-height:1.6;">' . $escaped . '</p>';
    }

    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>' . $safeSub . '</title></head>'
        . '<body style="margin:0;padding:24px;background:#f8f7f3;font-family:\'Onest\',\'Segoe UI\',Arial,sans-serif;color:#171717;">'
        . '<div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #d9d6d0;border-radius:16px;overflow:hidden;">'
        . '<div style="background:#1C5973;padding:20px 28px;color:#ffffff;">'
        . '<div style="font-size:18px;font-weight:700;letter-spacing:-0.02em;">' . $brandName . '</div>'
        . '<div style="font-size:12px;opacity:0.85;margin-top:2px;">Official Notification &middot; Computer Education &amp; Certification</div>'
        . '</div>'
        . '<div style="padding:26px 28px;">'
        . '<h1 style="margin:0 0 16px;font-size:18px;color:#171717;">' . $safeSub . '</h1>'
        . $bodyHtml
        . '</div>'
        . '<div style="background:#f8f7f3;border-top:1px solid #efede7;padding:14px 28px;font-size:11px;color:#74716c;">'
        . '&copy; ' . date('Y') . ' ' . $brandName . '. Automated message &mdash; do not share private verification tokens.'
        . '</div></div></body></html>';
}

function smtpReadResponse($socket): array
{
    $lines = '';
    $code  = 0;
    while (!feof($socket)) {
        $line = fgets($socket, 2048);
        if ($line === false) {
            break;
        }
        $lines .= $line;
        if (preg_match('/^(\d{3})([\s-])/', $line, $m)) {
            $code = (int)$m[1];
            if ($m[2] === ' ') {
                break;
            }
        } else {
            break;
        }
    }
    return ['code' => $code, 'raw' => trim($lines)];
}

function smtpExpect($socket, array $expectedCodes): array
{
    $res = smtpReadResponse($socket);
    if (!in_array($res['code'], $expectedCodes, true)) {
        throw new RuntimeException('SMTP unexpected response (' . $res['code'] . '): ' . mb_substr($res['raw'], 0, 200));
    }
    return $res;
}

function smtpCommand($socket, string $command, array $expectedCodes): array
{
    fwrite($socket, $command . "\r\n");
    return smtpExpect($socket, $expectedCodes);
}

function sendViaSmtpSocket(
    string $toEmail,
    string $fromAddr,
    string $fromName,
    string $subject,
    string $plainBody,
    string $htmlBody
): array {
    $host    = defined('MAIL_HOST') ? sanitizeMailHeaderText((string)MAIL_HOST) : '';
    $port    = defined('MAIL_PORT') ? (int)MAIL_PORT : 587;
    $user    = defined('MAIL_USERNAME') ? (string)MAIL_USERNAME : '';
    $pass    = defined('MAIL_PASSWORD') ? (string)MAIL_PASSWORD : '';
    $enc     = defined('MAIL_ENCRYPTION') ? strtolower((string)MAIL_ENCRYPTION) : 'tls';
    $timeout = defined('MAIL_TIMEOUT') ? max(3, (int)MAIL_TIMEOUT) : 15;

    if ($host === '' || $port < 1 || $port > 65535) {
        return ['sent' => false, 'driver' => 'smtp', 'message' => 'SMTP host/port configuration is missing.'];
    }

    $remote   = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $ctx      = stream_context_create([
        'ssl' => [
            'verify_peer'       => !in_array($host, ['127.0.0.1', 'localhost'], true),
            'verify_peer_name'  => !in_array($host, ['127.0.0.1', 'localhost'], true),
            'allow_self_signed' => in_array($host, ['127.0.0.1', 'localhost'], true),
        ],
    ]);
    $errno  = 0;
    $errstr = '';
    $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
    if (!is_resource($socket)) {
        logAppError("SMTP connect failed ({$host}:{$port}): [{$errno}] {$errstr}", 'error');
        return ['sent' => false, 'driver' => 'smtp', 'message' => 'Unable to connect to SMTP server.'];
    }

    stream_set_timeout($socket, $timeout);
    try {
        smtpExpect($socket, [220]);
        $ehloHost = preg_replace('/[^A-Za-z0-9.\-]/', '', (string)(parse_url(APP_URL, PHP_URL_HOST) ?: 'localhost')) ?: 'localhost';
        $ehloRes  = smtpCommand($socket, 'EHLO ' . $ehloHost, [250]);

        if ($enc === 'tls') {
            if (!str_contains(strtoupper($ehloRes['raw']), 'STARTTLS')) {
                throw new RuntimeException('SMTP server does not advertise STARTTLS.');
            }
            smtpCommand($socket, 'STARTTLS', [220]);
            $cryptoMask = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $cryptoMask |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }
            if (!@stream_socket_enable_crypto($socket, true, $cryptoMask)) {
                throw new RuntimeException('Failed to establish TLS encryption with SMTP server.');
            }
            smtpCommand($socket, 'EHLO ' . $ehloHost, [250]);
        }

        if ($user !== '') {
            $resp = smtpCommand($socket, 'AUTH LOGIN', [334]);
            if ($resp['code'] === 334) {
                smtpCommand($socket, base64_encode($user), [334]);
                smtpCommand($socket, base64_encode($pass), [235]);
            }
        }

        smtpCommand($socket, 'MAIL FROM:<' . $fromAddr . '>', [250]);
        smtpCommand($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
        smtpCommand($socket, 'DATA', [354]);

        $boundary = '=_acesd_' . bin2hex(random_bytes(12));
        $msgId    = '<' . bin2hex(random_bytes(10)) . '@' . $ehloHost . '>';
        $encSub   = mb_encode_mimeheader($subject, 'UTF-8', 'B');
        $encFrom  = mb_encode_mimeheader($fromName, 'UTF-8', 'B');

        $headers = [
            'Date: ' . date('r'),
            'From: ' . $encFrom . ' <' . $fromAddr . '>',
            'To: <' . $toEmail . '>',
            'Subject: ' . $encSub,
            'Message-ID: ' . $msgId,
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];

        $plainNorm = str_replace(["\r\n", "\r"], "\n", $plainBody);
        $htmlNorm  = str_replace(["\r\n", "\r"], "\n", $htmlBody);

        $mimeBody = implode("\r\n", $headers) . "\r\n\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($plainNorm), 76, "\r\n") . "\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($htmlNorm), 76, "\r\n") . "\r\n"
            . "--{$boundary}--\r\n";

        // Dot-stuff lines beginning with '.' per RFC 5321 Section 4.5.2
        $mimeBody = (string)preg_replace('/^\./m', '..', $mimeBody);
        fwrite($socket, $mimeBody . "\r\n.\r\n");
        smtpExpect($socket, [250]);
        @fwrite($socket, "QUIT\r\n");

        return ['sent' => true, 'driver' => 'smtp', 'message' => 'Email delivered via authenticated SMTP.'];
    } catch (Throwable $e) {
        logAppError('SMTP delivery failed: ' . $e->getMessage(), 'error');
        return ['sent' => false, 'driver' => 'smtp', 'message' => 'SMTP transport failed cleanly (see error logs).'];
    } finally {
        fclose($socket);
    }
}

function sendSystemMail(string $toEmail, string $subject, string $bodyText, string $htmlBody = ''): array
{
    $toEmail = sanitizeMailHeaderText($toEmail);
    if (!validateEmail($toEmail)) {
        return ['sent' => false, 'driver' => 'none', 'message' => 'Invalid recipient email address.'];
    }

    $safeSubject = sanitizeMailHeaderText($subject);
    $driver      = defined('MAIL_DRIVER') ? (string)MAIL_DRIVER : 'disabled';

    if (defined('APP_ENV') && APP_ENV === 'production' && $driver === 'local_log') {
        $driver = 'disabled';
    }

    if ($driver === 'disabled') {
        return [
            'sent'    => false,
            'driver'  => 'disabled',
            'message' => 'Mail delivery is currently disabled (MAIL_DRIVER=disabled).',
        ];
    }

    if ($driver === 'local_log') {
        $logDir = defined('LOG_PATH') ? LOG_PATH : (dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs');
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $redacted = (string)preg_replace('/(token\s*[=:]\s*)([A-Za-z0-9]+)/i', '$1[REDACTED]', $bodyText);
        $redacted = (string)preg_replace('/\b[a-f0-9]{32,64}\b/i', '[REDACTED_TOKEN]', $redacted);
        $entry = str_repeat('-', 56) . PHP_EOL
               . 'Time: ' . date('Y-m-d H:i:s') . PHP_EOL
               . 'To: ' . $toEmail . PHP_EOL
               . 'Subject: ' . $safeSubject . PHP_EOL
               . 'BodyPreview: ' . mb_substr($redacted, 0, 220) . PHP_EOL;
        @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'mail_preview.log', $entry, FILE_APPEND | LOCK_EX);
        return [
            'sent'    => true,
            'driver'  => 'local_log',
            'message' => 'Mail recorded to local preview log (tokens redacted).',
        ];
    }

    $fromAddr = defined('MAIL_FROM_ADDRESS') ? sanitizeMailHeaderText((string)MAIL_FROM_ADDRESS) : '';
    $fromName = defined('MAIL_FROM_NAME') ? sanitizeMailHeaderText((string)MAIL_FROM_NAME) : sanitizeMailHeaderText(APP_NAME);
    if ($fromAddr === '' || !validateEmail($fromAddr)) {
        return ['sent' => false, 'driver' => 'smtp', 'message' => 'Valid MAIL_FROM_ADDRESS is required.'];
    }

    $htmlContent = $htmlBody !== '' ? $htmlBody : renderAcesdEmailHtml($safeSubject, $bodyText);
    return sendViaSmtpSocket($toEmail, $fromAddr, $fromName, $safeSubject, $bodyText, $htmlContent);
}
