<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

require_once __DIR__ . '/../../config/bootstrap.php';
require_once __DIR__ . '/../../includes/listing_ui.php';

if (empty($_SESSION['admin_id']) || empty($_SESSION['admin_role'])) {
    redirect(appUrl('login.php'));
}

$idleLimit = defined('SESSION_IDLE_TIMEOUT') ? (int)SESSION_IDLE_TIMEOUT : 3600;
if (!empty($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > $idleLimit) {
    logoutAdmin();
    redirect(appUrl('login.php'));
}
$_SESSION['last_activity'] = time();

$currentAdmin = getCurrentAdmin();
if (!$currentAdmin || (int)$currentAdmin['is_active'] !== 1) {
    logoutAdmin();
    redirect(appUrl('login.php'));
}

// Enforce immediate server-side session invalidation when credentials are reset or username changed
$__expectedVer = (int)($currentAdmin['session_version'] ?? 1);
$__sessionVer  = (int)($_SESSION['admin_session_version'] ?? $__expectedVer);
if (isset($_SESSION['admin_session_version']) && $__sessionVer !== $__expectedVer) {
    logoutAdmin();
    if (function_exists('isJsonRequest') && isJsonRequest()) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Your session has expired because your account credentials changed. Please sign in again.']);
        exit;
    }
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['login_error'] = 'Your session was signed out because your account credentials were updated. Please sign in again.';
    }
    redirect(appUrl('login.php'));
}
$_SESSION['admin_session_version'] = $__expectedVer;
$_SESSION['admin_username']        = (string)($currentAdmin['username'] ?? $currentAdmin['email'] ?? '');

// Enforce mandatory temporary password change on the server before granting access to any protected page
$__adminScript = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
if ((int)($currentAdmin['must_change_password'] ?? 0) === 1 && !in_array($__adminScript, ['change-password.php', 'logout.php'], true)) {
    if (function_exists('isJsonRequest') && isJsonRequest()) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'You must change your temporary password before continuing.']);
        exit;
    }
    redirect(adminUrl('change-password.php'));
}

if (empty($requiredPermission) || !userCanAccess((string)$requiredPermission)) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>403 Access Denied</title><link rel="icon" href="data:,"></head><body><h1>403 Access Denied</h1><p>Access denied.</p></body></html>';
    exit;
}

$csrfToken = ensureCsrfToken();
