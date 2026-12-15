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

if (empty($requiredPermission) || !userCanAccess((string)$requiredPermission)) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>403 Access Denied</title><link rel="icon" href="data:,"></head><body><h1>403 Access Denied</h1><p>Access denied.</p></body></html>';
    exit;
}

$csrfToken = ensureCsrfToken();
