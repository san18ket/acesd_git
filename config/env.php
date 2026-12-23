<?php
declare(strict_types=1);

/**
 * Centralized Environment Loader & Configuration Validator
 * Loads once per request via config/bootstrap.php without executing file content.
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

/**
 * Resolve the path to the active .env configuration file.
 * Supports out-of-docroot storage via ACESD_ENV_FILE or parent .env/.env.acesd.
 */
function resolveEnvFilePath(): string
{
    $explicit = $_SERVER['ACESD_ENV_FILE'] ?? $_ENV['ACESD_ENV_FILE'] ?? getenv('ACESD_ENV_FILE');
    if (is_string($explicit) && trim($explicit) !== '') {
        $path = trim($explicit);
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Configured environment file path is missing or unreadable.');
        }
        return $path;
    }

    $candidates = [
        dirname(BASE_PATH) . DIRECTORY_SEPARATOR . '.env.acesd',
        BASE_PATH . DIRECTORY_SEPARATOR . '.env',
        dirname(BASE_PATH) . DIRECTORY_SEPARATOR . '.env',
    ];

    foreach ($candidates as $candidate) {
        if (is_file($candidate) && is_readable($candidate)) {
            return $candidate;
        }
    }

    throw new RuntimeException('Missing .env configuration file. Copy .env.example to .env and configure credentials.');
}

/**
 * Parse .env content strictly (UTF-8 BOM, CRLF/LF, quotes, escapes, inline comments, duplicates).
 *
 * @return array<string, string>
 */
function parseEnvFileContent(string $raw): array
{
    if (str_starts_with($raw, "\xEF\xBB\xBF")) {
        $raw = substr($raw, 3);
    }

    $lines  = preg_split('/\r\n|\n|\r/', $raw) ?: [];
    $values = [];

    foreach ($lines as $idx => $lineRaw) {
        $lineNo = $idx + 1;
        $line   = trim($lineRaw);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (str_starts_with($line, 'export ')) {
            $line = ltrim(substr($line, 7));
        }

        if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*=(.*)$/', $line, $matches)) {
            throw new RuntimeException("Malformed environment configuration syntax on line {$lineNo}.");
        }

        $key = $matches[1];
        if (array_key_exists($key, $values)) {
            throw new RuntimeException("Duplicate environment configuration key: {$key}.");
        }

        $rhs = ltrim($matches[2]);
        $values[$key] = parseEnvValue($rhs, $key, $lineNo);
    }

    return $values;
}

/**
 * Parse a single RHS environment value (quoted or unquoted).
 */
function parseEnvValue(string $rhs, string $key, int $lineNo): string
{
    if ($rhs === '') {
        return '';
    }

    $first = $rhs[0];
    if ($first === '"' || $first === "'") {
        $len    = strlen($rhs);
        $out    = '';
        $closed = false;

        for ($i = 1; $i < $len; $i++) {
            $ch = $rhs[$i];
            if ($first === '"' && $ch === '\\' && $i + 1 < $len) {
                $next = $rhs[$i + 1];
                $out .= match ($next) {
                    'n'  => "\n",
                    'r'  => "\r",
                    't'  => "\t",
                    '\\' => '\\',
                    '"'  => '"',
                    default => '\\' . $next,
                };
                $i++;
                continue;
            }
            if ($ch === $first) {
                $trailing = trim(substr($rhs, $i + 1));
                if ($trailing !== '' && !str_starts_with($trailing, '#')) {
                    throw new RuntimeException("Unexpected characters after closing quote for {$key} on line {$lineNo}.");
                }
                $closed = true;
                break;
            }
            $out .= $ch;
        }

        if (!$closed) {
            throw new RuntimeException("Unterminated quoted value for {$key} on line {$lineNo}.");
        }
        return $out;
    }

    // Unquoted value: strip optional inline '#' comment preceded by whitespace
    $hashPos = strpos($rhs, '#');
    if ($hashPos !== false) {
        $before = substr($rhs, 0, $hashPos);
        if ($before === '' || preg_match('/\s$/', $before)) {
            $rhs = $before;
        }
    }

    return trim($rhs);
}

/**
 * Parse strict boolean string ('true'/'false'/'1'/'0'/'yes'/'no'/'on'/'off').
 */
function parseEnvBoolean(string $raw, string $key): bool
{
    $norm = strtolower(trim($raw));
    if (in_array($norm, ['1', 'true', 'yes', 'on'], true)) {
        return true;
    }
    if (in_array($norm, ['0', 'false', 'no', 'off'], true)) {
        return false;
    }
    throw new RuntimeException("Invalid boolean value for environment key {$key}.");
}

/**
 * Parse strict integer string.
 */
function parseEnvInteger(string $raw, string $key): int
{
    $trimmed = trim($raw);
    if (!preg_match('/^-?\d+$/', $trimmed)) {
        throw new RuntimeException("Invalid integer value for environment key {$key}.");
    }
    return (int)$trimmed;
}

/**
 * Validate loaded environment configuration strictly (safe error messages, no secret exposure).
 *
 * @param array<string, string> $cfg
 * @return array<string, mixed>
 */
function validateEnvironmentConfig(array $cfg): array
{
    $required = [
        'APP_NAME', 'APP_ENV', 'APP_DEBUG', 'APP_URL', 'APP_TIMEZONE',
        'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS', 'DB_CHARSET',
        'DB_AUTO_CREATE', 'DB_AUTO_MIGRATE',
        'APP_KEY', 'APP_SETUP_ENABLED',
        'SESSION_SECURE', 'SESSION_SAME_SITE', 'LOG_LEVEL',
    ];

    foreach ($required as $reqKey) {
        if (!array_key_exists($reqKey, $cfg)) {
            throw new RuntimeException("Missing required environment key: {$reqKey}.");
        }
    }

    $appName = trim($cfg['APP_NAME']);
    if ($appName === '') {
        throw new RuntimeException('APP_NAME must not be empty.');
    }

    $appEnv = strtolower(trim($cfg['APP_ENV']));
    if (!in_array($appEnv, ['local', 'development', 'staging', 'testing', 'production'], true)) {
        throw new RuntimeException('Invalid APP_ENV value.');
    }

    $appDebug = parseEnvBoolean($cfg['APP_DEBUG'], 'APP_DEBUG');
    if ($appEnv === 'production' && $appDebug) {
        throw new RuntimeException('Unsafe configuration: APP_DEBUG must be false when APP_ENV=production.');
    }

    $appUrl = trim($cfg['APP_URL']);
    $urlParts = parse_url($appUrl);
    if (
        !filter_var($appUrl, FILTER_VALIDATE_URL)
        || !is_array($urlParts)
        || empty($urlParts['scheme'])
        || !in_array(strtolower($urlParts['scheme']), ['http', 'https'], true)
        || empty($urlParts['host'])
    ) {
        throw new RuntimeException('Invalid APP_URL. Expecting a full http:// or https:// URL.');
    }

    $timezone = trim($cfg['APP_TIMEZONE']);
    if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
        throw new RuntimeException('Invalid APP_TIMEZONE identifier.');
    }

    $dbHost = trim($cfg['DB_HOST']);
    if ($dbHost === '') {
        throw new RuntimeException('DB_HOST must not be empty.');
    }

    $dbPort = parseEnvInteger($cfg['DB_PORT'], 'DB_PORT');
    if ($dbPort < 1 || $dbPort > 65535) {
        throw new RuntimeException('DB_PORT must be between 1 and 65535.');
    }

    $dbName = trim($cfg['DB_NAME']);
    if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
        throw new RuntimeException('DB_NAME must contain only letters, numbers, and underscores.');
    }

    $dbUser    = trim($cfg['DB_USER']);
    $dbPass    = $cfg['DB_PASS'];
    $dbCharset = trim($cfg['DB_CHARSET']);
    if ($dbUser === '') {
        throw new RuntimeException('DB_USER must not be empty.');
    }
    if (!preg_match('/^[A-Za-z0-9_]+$/', $dbCharset)) {
        throw new RuntimeException('Invalid DB_CHARSET.');
    }

    $dbAutoCreate  = parseEnvBoolean($cfg['DB_AUTO_CREATE'], 'DB_AUTO_CREATE');
    $dbAutoMigrate = parseEnvBoolean($cfg['DB_AUTO_MIGRATE'], 'DB_AUTO_MIGRATE');

    $dbInitUser = trim((string)($cfg['DB_INIT_USER'] ?? ''));
    $dbInitPass = (string)($cfg['DB_INIT_PASS'] ?? '');

    if ($appEnv === 'production') {
        if (strtolower($dbUser) === 'root' || $dbPass === '') {
            throw new RuntimeException('Production database configuration must not use the root account or an empty password.');
        }
        if ($dbInitUser !== '' && strtolower($dbInitUser) === 'root') {
            throw new RuntimeException('DB_INIT_USER must not use the root account in production.');
        }
    }

    $appKey = trim($cfg['APP_KEY']);
    if (strlen($appKey) < 32) {
        throw new RuntimeException('APP_KEY must be configured with at least 32 characters.');
    }

    $setupEnabled = parseEnvBoolean($cfg['APP_SETUP_ENABLED'], 'APP_SETUP_ENABLED');
    $setupSecret  = trim((string)($cfg['APP_SETUP_SECRET'] ?? ''));
    if ($setupSecret !== '' && strlen($setupSecret) < 16) {
        throw new RuntimeException('APP_SETUP_SECRET must be at least 16 characters when configured.');
    }

    $sessionSecure   = parseEnvBoolean($cfg['SESSION_SECURE'], 'SESSION_SECURE');
    $sessionSameSite = ucfirst(strtolower(trim($cfg['SESSION_SAME_SITE'])));
    if (!in_array($sessionSameSite, ['Lax', 'Strict', 'None'], true)) {
        throw new RuntimeException('SESSION_SAME_SITE must be Lax, Strict, or None.');
    }
    if ($sessionSameSite === 'None' && !$sessionSecure) {
        throw new RuntimeException('SESSION_SECURE must be true when SESSION_SAME_SITE=None.');
    }

    $logLevel = strtolower(trim($cfg['LOG_LEVEL']));
    if (!in_array($logLevel, ['debug', 'info', 'warning', 'error'], true)) {
        throw new RuntimeException('LOG_LEVEL must be one of debug, info, warning, or error.');
    }

    // Optional Phase 10 Sandbox Payment Settings (disabled by default in production)
    $paymentMode = strtolower(trim((string)($cfg['PAYMENT_MODE'] ?? 'test')));
    if (!in_array($paymentMode, ['test', 'disabled'], true)) {
        throw new RuntimeException('Invalid PAYMENT_MODE value.');
    }
    $paymentCurrency = strtoupper(trim((string)($cfg['PAYMENT_CURRENCY'] ?? 'INR')));
    if (!preg_match('/^[A-Z]{3}$/', $paymentCurrency)) {
        throw new RuntimeException('PAYMENT_CURRENCY must be a 3-letter ISO currency code.');
    }
    $paymentTestEnabled = array_key_exists('PAYMENT_TEST_ENABLED', $cfg) && trim($cfg['PAYMENT_TEST_ENABLED']) !== ''
        ? parseEnvBoolean($cfg['PAYMENT_TEST_ENABLED'], 'PAYMENT_TEST_ENABLED')
        : false;
    if ($appEnv === 'production') {
        $paymentTestEnabled = false;
        $paymentMode = 'disabled';
    }

    // Optional Mail Contract Configuration (Phase 07; local_log preview disabled in production)
    $mailDriver = strtolower(trim((string)($cfg['MAIL_DRIVER'] ?? 'disabled')));
    if (!in_array($mailDriver, ['disabled', 'local_log', 'smtp'], true)) {
        $mailDriver = 'disabled';
    }
    if ($appEnv === 'production' && $mailDriver === 'local_log') {
        $mailDriver = 'disabled';
    }
    $mailFromAddress = trim((string)($cfg['MAIL_FROM_ADDRESS'] ?? ''));
    $mailFromName    = trim((string)($cfg['MAIL_FROM_NAME'] ?? $appName));
    $mailHost        = trim((string)($cfg['MAIL_HOST'] ?? ''));
    $mailPortRaw     = trim((string)($cfg['MAIL_PORT'] ?? '587'));
    $mailPort        = $mailPortRaw !== '' ? parseEnvInteger($mailPortRaw, 'MAIL_PORT') : 587;
    if ($mailPort < 1 || $mailPort > 65535) {
        throw new RuntimeException('MAIL_PORT must be between 1 and 65535.');
    }
    $mailUser        = trim((string)($cfg['MAIL_USERNAME'] ?? ''));
    $mailPass        = (string)($cfg['MAIL_PASSWORD'] ?? '');
    $mailEnc         = strtolower(trim((string)($cfg['MAIL_ENCRYPTION'] ?? 'tls')));
    if (!in_array($mailEnc, ['tls', 'ssl', 'none', ''], true)) {
        $mailEnc = 'tls';
    }
    $mailTimeoutRaw  = trim((string)($cfg['MAIL_TIMEOUT'] ?? '15'));
    $mailTimeout     = max(3, min(60, $mailTimeoutRaw !== '' ? parseEnvInteger($mailTimeoutRaw, 'MAIL_TIMEOUT') : 15));
    $trustedProxies  = trim((string)($cfg['TRUSTED_PROXIES'] ?? ''));
    $privateStorage  = trim((string)($cfg['PRIVATE_STORAGE_DIR'] ?? ''));

    // Optional dedicated base URL for certificate verification QR codes (e.g., laptop LAN IPv4 during local mobile testing).
    // Empty = falls back to trusted APP_URL. Never uses untrusted HTTP Host headers.
    $qrBaseUrlRaw = trim((string)($cfg['QR_VERIFICATION_BASE_URL'] ?? ''));
    $qrBaseUrl    = '';
    if ($qrBaseUrlRaw !== '') {
        $qrParts = parse_url($qrBaseUrlRaw);
        if (
            !filter_var($qrBaseUrlRaw, FILTER_VALIDATE_URL)
            || !is_array($qrParts)
            || empty($qrParts['scheme'])
            || !in_array(strtolower($qrParts['scheme']), ['http', 'https'], true)
            || empty($qrParts['host'])
            || isset($qrParts['user'])
            || isset($qrParts['pass'])
            || isset($qrParts['query'])
            || isset($qrParts['fragment'])
        ) {
            throw new RuntimeException('Invalid QR_VERIFICATION_BASE_URL. Expecting a clean http:// or https:// base URL without credentials, query, or fragment.');
        }

        if ($appEnv === 'production') {
            $qrScheme = strtolower($qrParts['scheme']);
            $qrHost   = strtolower(trim($qrParts['host'], '[]'));
            $isLocalHostName = ($qrHost === 'localhost' || str_ends_with($qrHost, '.localhost') || str_ends_with($qrHost, '.local'));
            $isIp = filter_var($qrHost, FILTER_VALIDATE_IP) !== false;
            $isNonPublicIp = $isIp && (filter_var($qrHost, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false);
            if ($qrScheme !== 'https' || $isLocalHostName || $isNonPublicIp) {
                throw new RuntimeException('Unsafe production configuration: QR_VERIFICATION_BASE_URL must use HTTPS and a public domain when APP_ENV=production.');
            }
        }

        $qrBaseUrl = rtrim($qrBaseUrlRaw, '/');
    }

    return [
        'APP_NAME'             => $appName,
        'APP_ENV'              => $appEnv,
        'APP_DEBUG'            => $appDebug,
        'APP_URL'              => rtrim($appUrl, '/'),
        'APP_TIMEZONE'         => $timezone,
        'DB_HOST'              => $dbHost,
        'DB_PORT'              => $dbPort,
        'DB_NAME'              => $dbName,
        'DB_USER'              => $dbUser,
        'DB_PASS'              => $dbPass,
        'DB_CHARSET'           => $dbCharset,
        'DB_AUTO_CREATE'       => $dbAutoCreate,
        'DB_AUTO_MIGRATE'      => $dbAutoMigrate,
        'DB_INIT_USER'         => $dbInitUser !== '' ? $dbInitUser : $dbUser,
        'DB_INIT_PASS'         => $dbInitUser !== '' ? $dbInitPass : $dbPass,
        'APP_KEY'              => $appKey,
        'APP_SETUP_SECRET'     => $setupSecret,
        'APP_SETUP_ENABLED'    => $setupEnabled,
        'SESSION_SECURE'       => $sessionSecure,
        'SESSION_SAME_SITE'    => $sessionSameSite,
        'LOG_LEVEL'            => $logLevel,
        'PAYMENT_MODE'         => $paymentMode,
        'PAYMENT_CURRENCY'     => $paymentCurrency,
        'PAYMENT_TEST_ENABLED' => $paymentTestEnabled,
        'MAIL_DRIVER'          => $mailDriver,
        'MAIL_HOST'            => $mailHost,
        'MAIL_PORT'            => $mailPort,
        'MAIL_USERNAME'        => $mailUser,
        'MAIL_PASSWORD'        => $mailPass,
        'MAIL_ENCRYPTION'      => $mailEnc === '' ? 'tls' : $mailEnc,
        'MAIL_TIMEOUT'         => $mailTimeout,
        'MAIL_FROM_ADDRESS'    => $mailFromAddress,
        'MAIL_FROM_NAME'       => $mailFromName,
        'TRUSTED_PROXIES'          => $trustedProxies,
        'PRIVATE_STORAGE_DIR'      => $privateStorage,
        'QR_VERIFICATION_BASE_URL' => $qrBaseUrl,
    ];
}

/**
 * Load and validate environment configuration once per request.
 *
 * @return array<string, mixed>
 */
function loadAppEnvironment(bool $reload = false): array
{
    static $loaded = null;
    if ($loaded !== null && !$reload) {
        return $loaded;
    }

    $envPath = resolveEnvFilePath();
    $raw     = @file_get_contents($envPath);
    if ($raw === false) {
        throw new RuntimeException('Unable to read environment configuration file.');
    }

    $parsed = parseEnvFileContent($raw);
    $loaded = validateEnvironmentConfig($parsed);
    return $loaded;
}

function appEnvConfig(string $key, mixed $default = null): mixed
{
    $cfg = loadAppEnvironment();
    return array_key_exists($key, $cfg) ? $cfg[$key] : $default;
}
