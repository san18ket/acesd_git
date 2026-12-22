<?php
declare(strict_types=1);

/**
 * Centralized Application Bootstrap
 * Included by every public page, admin page, and backend endpoint.
 */

if (defined('ACESD_BOOTSTRAPPED')) {
    return;
}
define('ACESD_BOOTSTRAPPED', true);

require_once __DIR__ . '/paths.php';
require_once __DIR__ . '/env.php';

try {
    loadAppEnvironment();
} catch (Throwable $e) {
    $logDir = LOG_PATH;
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    @file_put_contents(
        $logDir . DIRECTORY_SEPARATOR . 'app.log',
        '[' . date('Y-m-d H:i:s') . '] [ERROR] Environment bootstrap error: ' . $e->getMessage() . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Configuration error: " . $e->getMessage() . "\n");
        exit(1);
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(503);
    $isJsonEnvErr = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_SERVER['HTTP_ACCEPT']) && str_contains(strtolower((string)$_SERVER['HTTP_ACCEPT']), 'application/json'))
        || (isset($_SERVER['CONTENT_TYPE']) && str_contains(strtolower((string)$_SERVER['CONTENT_TYPE']), 'application/json'))
        || str_contains(str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '')), '/api/');
    if ($isJsonEnvErr) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'valid' => false, 'message' => 'Application configuration unavailable.']);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Application Configuration Error</title>'
           . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#f1f5f9;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;}'
           . '.box{max-width:520px;background:#fff;border:1px solid #cbd5e1;border-radius:14px;padding:32px;text-align:center;box-shadow:0 10px 30px rgba(0,0,0,.06);}'
           . 'h1{font-size:1.25rem;margin:0 0 10px;color:#002d54;}p{color:#475569;font-size:.92rem;line-height:1.6;margin:0;}</style></head>'
           . '<body><div class="box"><h1>Configuration Error</h1>'
           . '<p>The application environment configuration is missing or invalid. Please contact the system administrator.</p>'
           . '</div></body></html>';
    }
    exit;
}

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/db.php';

// Ensure private log directory exists cleanly
if (!is_dir(LOG_PATH)) {
    @mkdir(LOG_PATH, 0755, true);
}

// Safe global exception handler in non-debug mode to prevent path/credential leakage
if (!APP_DEBUG && PHP_SAPI !== 'cli') {
    set_exception_handler(static function (Throwable $ex): void {
        if (function_exists('logAppError')) {
            logAppError('Unhandled exception [' . get_class($ex) . ']: ' . $ex->getMessage() . ' in ' . $ex->getFile() . ':' . $ex->getLine());
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(500);
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (isset($_SERVER['HTTP_ACCEPT']) && str_contains(strtolower((string)$_SERVER['HTTP_ACCEPT']), 'application/json'))
            || (isset($_SERVER['CONTENT_TYPE']) && str_contains(strtolower((string)$_SERVER['CONTENT_TYPE']), 'application/json'))
            || str_contains(str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '')), '/api/');
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'An unexpected error occurred. Please try again.']);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Server Error</title></head>'
               . '<body style="font-family:system-ui,sans-serif;padding:40px;text-align:center;color:#0f172a;">'
               . '<h1>Something went wrong</h1><p>Please try again later or contact the system administrator.</p></body></html>';
        }
        exit;
    });
}

// Configure secure session cookie parameters before starting session
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $requestIsHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => SESSION_SECURE || ($requestIsHttps && APP_ENV === 'production'),
        'httponly' => true,
        'samesite' => SESSION_SAME_SITE,
    ]);
    session_start();
}

// Security headers for web responses
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'");
    header('Permissions-Policy: geolocation=(), microphone=(), camera=(self)');

    $requestIsHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
    if (APP_ENV === 'production' && str_starts_with(APP_URL, 'https://') && $requestIsHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// Load core modular function libraries
$functionModules = [
    'helpers.php',
    'assets.php',
    'csrf.php',
    'validation.php',
    'uploads.php',
    'policies.php',
    'mailer.php',
    'activity_logs.php',
    'auth.php',
    'account_management.php',
    'delete_permissions.php',
    'frontend.php',
    'pricing.php',
    'courses.php',
    'centres.php',
    'students.php',
    'inquiries.php',
    'certificates.php',
    'qrcode.php',
    'certificate_templates.php',
    'certificate_renderer.php',
    'student_accounts.php',
    'enrollments.php',
    'newsletter.php',
    'reports.php',
    'notifications.php',
    'partners.php',
    'certificate_requests.php',
    'institute_payments.php',
    'record_deletion.php',
];

foreach ($functionModules as $moduleFile) {
    $fullPath = FUNCTIONS_PATH . DIRECTORY_SEPARATOR . $moduleFile;
    if (is_file($fullPath)) {
        require_once $fullPath;
    }
}

// Load and run idempotent automatic database & table initialization
require_once DATABASE_PATH . DIRECTORY_SEPARATOR . 'initializer.php';

try {
    ensureDatabaseInitialized();
} catch (Throwable $e) {
    logAppError('Bootstrap DB initialization failed: ' . $e->getMessage());

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Database service unavailable. Check configuration and logs.\n");
        exit(1);
    }

    $isJsonRequest = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_SERVER['HTTP_ACCEPT']) && str_contains(strtolower((string)$_SERVER['HTTP_ACCEPT']), 'application/json'))
        || (isset($_SERVER['CONTENT_TYPE']) && str_contains(strtolower((string)$_SERVER['CONTENT_TYPE']), 'application/json'))
        || str_contains(str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '')), '/api/');

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(503);

    if ($isJsonRequest) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'valid'   => false,
            'message' => 'Service temporarily unavailable. Please try again later.',
        ]);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Service Temporarily Unavailable</title>'
           . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#f1f5f9;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;}'
           . '.box{max-width:520px;background:#fff;border:1px solid #cbd5e1;border-radius:14px;padding:32px;text-align:center;box-shadow:0 10px 30px rgba(0,0,0,.06);}'
           . 'h1{font-size:1.25rem;margin:0 0 10px;color:#002d54;}p{color:#475569;font-size:.92rem;line-height:1.6;margin:0;}</style></head>'
           . '<body><div class="box"><h1>Database Service Unavailable</h1>'
           . '<p>The portal could not connect to or initialize the database. Verify your <code>.env</code> database settings and permissions.</p>'
           . '</div></body></html>';
    }
    exit;
}
