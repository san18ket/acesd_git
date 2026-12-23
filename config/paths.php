<?php
declare(strict_types=1);

/**
 * Centralized Filesystem & URL Path Configuration
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}
define('CONFIG_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'config');
define('DATABASE_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'database');
define('FUNCTIONS_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'functions');
define('INCLUDES_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'includes');
define('ADMIN_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'admin');
define('INSTITUTE_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'institute');
define('ASSETS_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'assets');
define('UPLOADS_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('STORAGE_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'storage');
define('LOG_PATH', STORAGE_PATH . DIRECTORY_SEPARATOR . 'logs');

function encodeUrlPathSegments(string $path): string
{
    $trimmed = trim($path, '/');
    if ($trimmed === '') {
        return '';
    }
    $segments = array_map(
        static fn(string $seg): string => rawurlencode(rawurldecode($seg)),
        explode('/', $trimmed)
    );
    return '/' . implode('/', $segments);
}

/**
 * Return validated origin (scheme://host[:port]) derived strictly from APP_URL.
 * Prevents untrusted HTTP Host header injection.
 */
function appOrigin(): string
{
    $parts = parse_url(defined('APP_URL') ? APP_URL : 'http://localhost');
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return '';
    }
    $origin = strtolower($parts['scheme']) . '://' . $parts['host'];
    if (!empty($parts['port'])) {
        $origin .= ':' . (int)$parts['port'];
    }
    return $origin;
}

/**
 * Determine the normalized web base path derived strictly from APP_URL
 * (e.g., '' for domain root, '/portal' for subdirectory, '/MY-PROJECTS/...' locally).
 */
function appBaseUrl(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    if (defined('APP_URL') && APP_URL !== '') {
        $path   = (string)(parse_url(APP_URL, PHP_URL_PATH) ?? '');
        $cached = encodeUrlPathSegments($path);
        return $cached;
    }

    $cached = '';
    return $cached;
}

/**
 * Build a URL relative to the configured application root.
 */
function appUrl(string $path = ''): string
{
    $base  = appBaseUrl();
    $clean = ltrim($path, '/');
    return ($base === '' ? '' : $base) . '/' . $clean;
}

/**
 * Build a URL relative to the admin directory.
 */
function adminUrl(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return appUrl('admin/' . $clean);
}

/**
 * Build a URL relative to the institute directory, preserving delegated admin tab context (?ctx=...) when active.
 */
function instituteUrl(string $path = '', ?string $ctx = null): string
{
    $clean = ltrim($path, '/');
    $url   = appUrl('institute/' . $clean);
    $activeCtx = $ctx;
    if ($activeCtx === null && defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '') {
        $activeCtx = INSTITUTE_ACTIVE_CONTEXT;
    }
    if ($activeCtx !== null && $activeCtx !== '') {
        $sep = str_contains($url, '?') ? '&' : '?';
        $url .= $sep . 'ctx=' . rawurlencode($activeCtx);
    }
    return $url;
}

/**
 * Build a full absolute URL derived from validated APP_URL (QR codes, canonical links, etc.).
 */
function appFullUrl(string $path = ''): string
{
    return appOrigin() . appUrl($path);
}

/**
 * Resolve the trusted base URL for certificate verification QR codes.
 * Uses optional QR_VERIFICATION_BASE_URL (for local Wi-Fi mobile QR testing while APP_URL remains localhost),
 * falling back to trusted APP_URL. Never reads untrusted HTTP Host headers.
 */
function qrVerificationBaseUrl(): string
{
    $raw = (defined('QR_VERIFICATION_BASE_URL') && trim((string)QR_VERIFICATION_BASE_URL) !== '')
        ? trim((string)QR_VERIFICATION_BASE_URL)
        : (defined('APP_URL') ? trim((string)APP_URL) : '');

    if ($raw === '') {
        return '';
    }

    $parts = parse_url($raw);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return '';
    }

    $origin = strtolower($parts['scheme']) . '://' . $parts['host'];
    if (!empty($parts['port'])) {
        $origin .= ':' . (int)$parts['port'];
    }
    $basePath = encodeUrlPathSegments((string)($parts['path'] ?? ''));
    return $origin . $basePath;
}

/**
 * Build a full absolute URL for certificate QR verification using qrVerificationBaseUrl().
 */
function qrVerificationFullUrl(string $path = ''): string
{
    $base  = qrVerificationBaseUrl();
    $clean = ltrim($path, '/');
    return ($base === '' ? '' : $base) . '/' . $clean;
}

/**
 * Detect whether the effective QR verification base URL points to a loopback address
 * (localhost / 127.0.0.1 / ::1), which mobile phones cannot reach over Wi-Fi.
 */
function qrVerificationUrlUsesLocalLoopback(): bool
{
    $base = qrVerificationBaseUrl();
    if ($base === '') {
        return false;
    }
    $host = strtolower(trim((string)(parse_url($base, PHP_URL_HOST) ?? ''), '[]'));
    return $host === 'localhost'
        || $host === '127.0.0.1'
        || $host === '::1'
        || str_ends_with($host, '.localhost');
}

/**
 * Resolve disk path for a category upload safely (preventing path traversal).
 */
function uploadDiskDir(string $category): string
{
    $map = [
        'company'            => UPLOADS_PATH . DIRECTORY_SEPARATOR . 'company',
        'hero'               => UPLOADS_PATH . DIRECTORY_SEPARATOR . 'hero',
        'gallery'            => UPLOADS_PATH . DIRECTORY_SEPARATOR . 'gallery',
        'courses_thumbnails' => UPLOADS_PATH . DIRECTORY_SEPARATOR . 'courses' . DIRECTORY_SEPARATOR . 'thumbnails',
        'courses_syllabus'   => UPLOADS_PATH . DIRECTORY_SEPARATOR . 'courses' . DIRECTORY_SEPARATOR . 'syllabus',
        'students'           => UPLOADS_PATH . DIRECTORY_SEPARATOR . 'students',
        'institute_owners'   => UPLOADS_PATH . DIRECTORY_SEPARATOR . 'institute_owners',
        'payment_proofs'     => STORAGE_PATH . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'payment_proofs',
    ];
    return $map[$category] ?? UPLOADS_PATH;
}

/**
 * Resolve a stored upload filename or relative path into a public web URL.
 * Supports both new relative paths (e.g. 'uploads/courses/thumbnails/x.png')
 * and legacy bare filenames (e.g. 'img_xxx.png').
 */
function resolveUploadUrl(string $category, ?string $stored): string
{
    $stored = trim((string)$stored);
    if ($stored === '') {
        return '';
    }

    // If stored already contains 'uploads/' safely without traversal
    $norm = str_replace('\\', '/', ltrim($stored, '/'));
    if (str_contains($norm, '..')) {
        return '';
    }

    if (str_starts_with($norm, 'uploads/students/')) {
        $safeFile = basename($norm);
        $disk = uploadDiskDir('students') . DIRECTORY_SEPARATOR . $safeFile;
        return ($safeFile !== '' && is_file($disk)) ? adminUrl('students/photo.php?file=' . rawurlencode($safeFile)) : '';
    }
    if (str_starts_with($norm, 'uploads/institute_owners/')) {
        $safeFile = basename($norm);
        $disk = uploadDiskDir('institute_owners') . DIRECTORY_SEPARATOR . $safeFile;
        return ($safeFile !== '' && is_file($disk)) ? adminUrl('centres/photo.php?file=' . rawurlencode($safeFile)) : '';
    }

    if (str_starts_with($norm, 'uploads/')) {
        $disk = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $norm);
        return is_file($disk) ? appUrl($norm) : '';
    }

    $safeFile = basename($norm);
    if ($category === 'students') {
        $disk = uploadDiskDir('students') . DIRECTORY_SEPARATOR . $safeFile;
        return ($safeFile !== '' && is_file($disk)) ? adminUrl('students/photo.php?file=' . rawurlencode($safeFile)) : '';
    }
    if ($category === 'institute_owners') {
        $disk = uploadDiskDir('institute_owners') . DIRECTORY_SEPARATOR . $safeFile;
        return ($safeFile !== '' && is_file($disk)) ? adminUrl('centres/photo.php?file=' . rawurlencode($safeFile)) : '';
    }

    $relMap = [
        'company'            => 'uploads/company/' . $safeFile,
        'hero'               => 'uploads/hero/' . $safeFile,
        'gallery'            => 'uploads/gallery/' . $safeFile,
        'courses_thumbnails' => 'uploads/courses/thumbnails/' . $safeFile,
        'courses_syllabus'   => 'uploads/courses/syllabus/' . $safeFile,
        'students'           => 'uploads/students/' . $safeFile,
    ];

    $rel = $relMap[$category] ?? ('uploads/' . $safeFile);
    $disk = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (is_file($disk)) {
        return appUrl($rel);
    }

    // Fallback for course files placed directly in uploads/courses/
    if ($category === 'courses_thumbnails' || $category === 'courses_syllabus') {
        $altRel = 'uploads/courses/' . $safeFile;
        if (is_file(BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $altRel))) {
            return appUrl($altRel);
        }
    }

    return '';
}

/**
 * Purpose-specific HMAC signing key derived from centralized APP_KEY (.env).
 * Used for short-lived verified student photo URLs without exposing APP_KEY.
 */
function getMediaSigningKey(): string
{
    if (!defined('APP_KEY') || APP_KEY === '') {
        throw new RuntimeException('APP_KEY is not configured.');
    }
    return hash_hmac('sha256', 'acesd-media-signing-v1', APP_KEY);
}

function signStudentPhotoToken(int $studentDbId, string $storedPhoto, int $expires): string
{
    if ($studentDbId <= 0 || $storedPhoto === '') {
        return '';
    }
    $safe = basename(str_replace('\\', '/', $storedPhoto));
    return hash_hmac('sha256', $studentDbId . '|' . $safe . '|' . $expires, getMediaSigningKey());
}

/**
 * Generate a short-lived signed URL for verified public student profile lookup.
 */
function verifiedStudentPhotoUrl(int $studentDbId, ?string $storedPhoto): string
{
    $stored = trim((string)$storedPhoto);
    if ($studentDbId <= 0 || $stored === '' || str_contains($stored, '..')) {
        return '';
    }
    $safeFile = basename(str_replace('\\', '/', $stored));
    $disk     = uploadDiskDir('students') . DIRECTORY_SEPARATOR . $safeFile;
    if ($safeFile === '.htaccess' || !is_file($disk)) {
        return '';
    }
    $expires = time() + 600;
    $sig     = signStudentPhotoToken($studentDbId, $safeFile, $expires);
    return appUrl('student_photo.php?sid=' . $studentDbId . '&e=' . $expires . '&t=' . urlencode($sig));
}
