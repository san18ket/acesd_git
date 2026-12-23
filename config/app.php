<?php
declare(strict_types=1);

/**
 * Core Application Configuration
 * Dynamic values come exclusively from centralized .env via config/env.php.
 * Fixed domain/PDF rules remain defined here.
 */

$envCfg = loadAppEnvironment();

define('APP_NAME', (string)$envCfg['APP_NAME']);
define('APP_VERSION', '2.5.0');
define('APP_ENV', (string)$envCfg['APP_ENV']);
define('APP_DEBUG', (bool)$envCfg['APP_DEBUG']);
define('APP_URL', (string)$envCfg['APP_URL']);
define('APP_TIMEZONE', (string)$envCfg['APP_TIMEZONE']);

define('APP_KEY', (string)$envCfg['APP_KEY']);
define('APP_SETUP_SECRET', (string)$envCfg['APP_SETUP_SECRET']);
define('APP_SETUP_ENABLED', (bool)$envCfg['APP_SETUP_ENABLED']);

define('SESSION_SECURE', (bool)$envCfg['SESSION_SECURE']);
define('SESSION_SAME_SITE', (string)$envCfg['SESSION_SAME_SITE']);
define('SESSION_IDLE_TIMEOUT', 3600); // 60 minutes inactivity timeout
define('LOG_LEVEL', (string)$envCfg['LOG_LEVEL']);

// Sandbox payment & mail contract configuration
define('PAYMENT_MODE', (string)($envCfg['PAYMENT_MODE'] ?? 'disabled'));
define('PAYMENT_CURRENCY', (string)($envCfg['PAYMENT_CURRENCY'] ?? 'INR'));
define('PAYMENT_TEST_ENABLED', (bool)($envCfg['PAYMENT_TEST_ENABLED'] ?? false));
define('MAIL_DRIVER', (string)($envCfg['MAIL_DRIVER'] ?? 'disabled'));
define('MAIL_HOST', (string)($envCfg['MAIL_HOST'] ?? ''));
define('MAIL_PORT', (int)($envCfg['MAIL_PORT'] ?? 587));
define('MAIL_USERNAME', (string)($envCfg['MAIL_USERNAME'] ?? ''));
define('MAIL_PASSWORD', (string)($envCfg['MAIL_PASSWORD'] ?? ''));
define('MAIL_ENCRYPTION', (string)($envCfg['MAIL_ENCRYPTION'] ?? 'tls'));
define('MAIL_TIMEOUT', (int)($envCfg['MAIL_TIMEOUT'] ?? 15));
define('MAIL_FROM_ADDRESS', (string)($envCfg['MAIL_FROM_ADDRESS'] ?? ''));
define('MAIL_FROM_NAME', (string)($envCfg['MAIL_FROM_NAME'] ?? APP_NAME));
define('TRUSTED_PROXIES', (string)($envCfg['TRUSTED_PROXIES'] ?? ''));
define('QR_VERIFICATION_BASE_URL', (string)($envCfg['QR_VERIFICATION_BASE_URL'] ?? ''));

// Private LMS resource storage directory (outside docroot if PRIVATE_STORAGE_DIR configured, else protected storage/private)
$_privDir = trim((string)($envCfg['PRIVATE_STORAGE_DIR'] ?? ''));
define(
    'PRIVATE_RESOURCES_PATH',
    $_privDir !== '' ? rtrim($_privDir, '/\\') : (BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'resources')
);
unset($_privDir);

date_default_timezone_set(APP_TIMEZONE);

// Fixed PDF & upload size constraints
define('COURSE_THUMB_MAX_BYTES', 2 * 1024 * 1024);   // 2 MB per PDF specification
define('GENERAL_IMAGE_MAX_BYTES', 5 * 1024 * 1024);  // 5 MB for gallery/hero/student/company
define('SYLLABUS_PDF_MAX_BYTES', 10 * 1024 * 1024);  // 10 MB for syllabus PDFs
define('LMS_RESOURCE_MAX_BYTES', 50 * 1024 * 1024);  // 50 MB for private LMS learning files

// Strict error visibility policy driven by APP_DEBUG
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('display_startup_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(APP_DEBUG ? E_ALL : (E_ALL & ~E_DEPRECATED));
