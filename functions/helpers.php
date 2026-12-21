<?php
declare(strict_types=1);

/**
 * Common Output Escaping, Logging, Slug & Response Helpers
 */

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function normalizeText(mixed $value, int $maxLength = 255): string
{
    $value = trim((string)($value ?? ''));
    if ($maxLength > 0 && mb_strlen($value) > $maxLength) {
        $value = mb_substr($value, 0, $maxLength);
    }
    return $value;
}

function generateUrlSlug(string $text, int $maxLength = 200): string
{
    $slug = strtolower(trim($text));
    $slug = (string)preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');
    if ($slug === '') {
        $slug = 'item';
    }
    if (mb_strlen($slug) > $maxLength) {
        $slug = rtrim(mb_substr($slug, 0, $maxLength), '-');
    }
    return $slug ?: 'item';
}

function jsonResponse(bool $success, string $message, array $data = [], int $statusCode = 200): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(['success' => $success, 'message' => $message, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function jsonValidationError(string $message, array $errors = [], int $statusCode = 422): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode([
        'success' => false,
        'message' => $message,
        'errors'  => $errors,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function isJsonRequest(): bool
{
    $xhr = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    $acc = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
    return $xhr === 'xmlhttprequest' || str_contains($acc, 'application/json');
}

/**
 * Exact monetary conversion from rupees string/decimal to integer minor units (paise).
 * Avoids floating-point arithmetic inaccuracies in financial totals.
 */
function moneyToMinorUnits(string|int|float $amount): int
{
    $raw = trim((string)$amount);
    if ($raw === '' || !preg_match('/^-?\d+(?:\.\d+)?$/', $raw)) {
        return 0;
    }
    $neg = str_starts_with($raw, '-');
    if ($neg) {
        $raw = substr($raw, 1);
    }
    [$whole, $frac] = array_pad(explode('.', $raw, 2), 2, '0');
    $fracPadded = str_pad(substr($frac, 0, 2), 2, '0', STR_PAD_RIGHT);
    $units = ((int)$whole * 100) + (int)$fracPadded;
    return $neg ? -$units : $units;
}

function minorUnitsToDecimal(int $minorUnits): string
{
    $neg = $minorUnits < 0;
    $abs = abs($minorUnits);
    return ($neg ? '-' : '') . intdiv($abs, 100) . '.' . str_pad((string)($abs % 100), 2, '0', STR_PAD_LEFT);
}

function formatMoneyMinorUnits(int $minorUnits, string $currency = 'INR'): string
{
    $symbol = strtoupper($currency) === 'INR' ? '₹' : (strtoupper($currency) . ' ');
    $neg = $minorUnits < 0;
    $abs = abs($minorUnits);
    $whole = number_format(intdiv($abs, 100));
    $cents = $abs % 100;
    $formatted = $cents === 0 ? $whole : ($whole . '.' . str_pad((string)$cents, 2, '0', STR_PAD_LEFT));
    return ($neg ? '-' : '') . $symbol . $formatted;
}

/**
 * Neutralize spreadsheet formula injection payloads on CSV export.
 */
function sanitizeCsvCell(mixed $value): string
{
    $str = (string)($value ?? '');
    if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
        return "'" . $str;
    }
    return $str;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function redactSensitiveLogData(string $message): string
{
    foreach (['DB_PASS', 'DB_INIT_PASS', 'APP_KEY', 'APP_SETUP_SECRET', 'MAIL_PASSWORD'] as $constName) {
        if (defined($constName)) {
            $val = (string)constant($constName);
            if ($val !== '' && strlen($val) >= 4) {
                $message = str_replace($val, '[REDACTED]', $message);
            }
        }
    }
    return (string)preg_replace('/(password|pwd|pass|secret|token)=([^\s&;,]+)/i', '$1=[REDACTED]', $message);
}

/**
 * Concurrency-safe atomic integer sequence backed by `reference_sequences`.
 * Safe inside an existing transaction or standalone; supports > 9,999 numbers without truncation.
 */
function nextAtomicSequence(PDO $pdo, string $sequenceKey, callable $seedMaxFn): int
{
    $startedTxn = !$pdo->inTransaction();
    if ($startedTxn) {
        $pdo->beginTransaction();
    }
    try {
        $pdo->prepare('INSERT IGNORE INTO `reference_sequences` (`sequence_key`, `current_value`) VALUES (:k, 0)')
            ->execute([':k' => $sequenceKey]);

        $sel = $pdo->prepare('SELECT `current_value` FROM `reference_sequences` WHERE `sequence_key` = :k LIMIT 1 FOR UPDATE');
        $sel->execute([':k' => $sequenceKey]);
        $current = (int)($sel->fetchColumn() ?: 0);

        $maxExisting = max(0, (int)$seedMaxFn($pdo));
        $next        = max($current, $maxExisting) + 1;

        $pdo->prepare('UPDATE `reference_sequences` SET `current_value` = :v WHERE `sequence_key` = :k')
            ->execute([':v' => $next, ':k' => $sequenceKey]);

        if ($startedTxn) {
            $pdo->commit();
        }
        return $next;
    } catch (Throwable $e) {
        if ($startedTxn && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function generateIdempotencyToken(): string
{
    return bin2hex(random_bytes(16));
}

function logAppError(string $message, string $level = 'error'): void
{
    $levels       = ['debug' => 0, 'info' => 1, 'warning' => 2, 'error' => 3];
    $minLevelName = defined('LOG_LEVEL') ? strtolower((string)LOG_LEVEL) : 'error';
    $minLevel     = $levels[$minLevelName] ?? 3;
    $msgLevel     = $levels[strtolower($level)] ?? 3;

    if ($msgLevel < $minLevel) {
        return;
    }

    $logDir = defined('LOG_PATH') ? LOG_PATH : (dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs');
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }

    $logFile = $logDir . DIRECTORY_SEPARATOR . 'app.log';
    // Prevent uncontrolled log file growth by rotating at 5 MB
    if (is_file($logFile) && @filesize($logFile) >= (5 * 1024 * 1024)) {
        @rename($logFile, $logDir . DIRECTORY_SEPARATOR . 'app.log.1');
    }

    $safeMsg = redactSensitiveLogData($message);
    $line    = '[' . date('Y-m-d H:i:s') . '] [' . strtoupper($level) . '] ' . $safeMsg . PHP_EOL;
    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}

function flashSet(string $key, string $message): void
{
    $_SESSION['_flash'][$key] = $message;
}

function flashGet(string $key): string
{
    $msg = (string)($_SESSION['_flash'][$key] ?? '');
    unset($_SESSION['_flash'][$key]);
    return $msg;
}

/**
 * Check uniqueness of a column value inside an explicitly whitelisted table/column pair.
 */
function isUniqueColumnValue(string $table, string $column, string $value, int $excludeId = 0): bool
{
    $allowed = [
        'courses'            => ['course_code', 'slug'],
        'centres'            => ['centre_code', 'authorization_ref'],
        'institute_accounts' => ['username', 'email'],
    ];
    if (!isset($allowed[$table]) || !in_array($column, $allowed[$table], true)) {
        throw new InvalidArgumentException('Unsupported uniqueness check target.');
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare("SELECT `id` FROM `{$table}` WHERE `{$column}` = :val AND `id` != :exclude_id LIMIT 1");
    $stmt->execute([':val' => trim($value), ':exclude_id' => $excludeId]);
    return !$stmt->fetch();
}

/**
 * Shared binary status updater (0 or 1) for whitelisted tables.
 */
function toggleEntityStatus(string $table, int $id, int $status): bool
{
    $allowedTables = ['courses', 'centres'];
    if ($id <= 0 || ($status !== 0 && $status !== 1) || !in_array($table, $allowedTables, true)) {
        return false;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare("UPDATE `{$table}` SET `status` = :status WHERE `id` = :id");
    return $stmt->execute([':status' => $status, ':id' => $id]);
}

/**
 * Shared controller helper for Admin binary status toggle POST endpoints.
 */
function handleStatusToggleEndpoint(
    callable $findById,
    callable $toggleStatus,
    string $notFoundMessage,
    string $successMessage,
    string $flashPrefix,
    ?callable $kpiStatsProvider = null
): never {
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'Method not allowed.', [], 405);
    }
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        jsonResponse(false, 'Security token expired. Please refresh and try again.', [], 419);
    }

    $id     = parseStrictInt($_POST['id'] ?? null, 0) ?? 0;
    $status = parseStrictStatus($_POST['status'] ?? null);

    if ($status === null) {
        if ($isAjax) {
            jsonResponse(false, 'Status must be strictly 0 or 1.', [], 422);
        }
        flashSet($flashPrefix . '_error', 'Status must be strictly 0 or 1.');
        redirect('index.php');
    }

    if ($id <= 0 || !$findById($id)) {
        jsonResponse(false, $notFoundMessage, [], 404);
    }

    $ok = (bool)$toggleStatus($id, $status);
    if ($isAjax) {
        $payload = ['status' => $status];
        if ($ok && $kpiStatsProvider !== null) {
            $extra = $kpiStatsProvider();
            if (is_array($extra)) {
                if (isset($extra['kpi_counts']) || isset($extra['pill_counts'])) {
                    $payload = array_merge($payload, $extra);
                } else {
                    $payload['kpi_counts'] = $extra;
                }
            }
        }
        jsonResponse($ok, $ok ? $successMessage : 'Update failed.', $payload);
    }

    flashSet($ok ? ($flashPrefix . '_success') : ($flashPrefix . '_error'), $ok ? $successMessage : 'Failed to update status.');
    redirect('index.php');
}
