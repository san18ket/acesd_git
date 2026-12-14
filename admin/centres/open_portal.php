<?php
declare(strict_types=1);

/**
 * Mandatory One-Click Open Institute Portal Entry Point (POST + CSRF verified).
 * Generates a short-lived, single-use grant token and opens an isolated browser-tab session.
 */
$requiredPermission = 'institute_portal_view';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php?type=authorised_centre');
    exit;
}

if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
    flashSet('centres_error', 'Security token invalid or expired while opening Institute Portal.');
    header('Location: index.php?type=authorised_centre');
    exit;
}

$centreId = (int)($_POST['centre_id'] ?? 0);
$adminId  = (int)($_SESSION['admin_id'] ?? 0);
$mode     = ((string)($_POST['mode'] ?? 'view') === 'manage' && userCanAccess('institute_portal_manage'))
    ? 'manage'
    : 'view';

$res = createAdminInstituteAccessGrant($adminId, $centreId, $mode);
$token = (string)($res['grant'] ?? $res['grant_token'] ?? '');
if (empty($res['success']) || $token === '') {
    flashSet('centres_error', (string)($res['message'] ?? 'Unable to generate delegated portal access.'));
    header('Location: index.php?type=authorised_centre');
    exit;
}

$redirectUrl = instituteUrl('admin-access.php?grant=' . urlencode($token));
header('Location: ' . $redirectUrl);
exit;
