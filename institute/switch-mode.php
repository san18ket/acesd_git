<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !INSTITUTE_IS_DELEGATED || !defined('INSTITUTE_ACTIVE_CONTEXT')) {
    header('Location: ' . instituteUrl('index.php'));
    exit;
}

if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
    flashSet('inst_portal_err', 'Security token invalid or expired.');
    header('Location: ' . instituteUrl('index.php'));
    exit;
}

$targetMode = ((string)($_POST['target_mode'] ?? 'view') === 'manage') ? 'manage' : 'view';
if ($targetMode === 'manage' && !userCanAccess('institute_portal_manage')) {
    flashSet('inst_portal_err', 'You do not have permission to activate Manage Mode.');
    header('Location: ' . instituteUrl('index.php'));
    exit;
}

$res = switchDelegatedInstituteMode(INSTITUTE_ACTIVE_CONTEXT, $targetMode, INSTITUTE_ADMIN_ID);
if (!empty($res['success'])) {
    flashSet('inst_portal_ok', $targetMode === 'manage'
        ? 'Authorized Manage Mode activated. All operations are audited under your Admin identity.'
        : 'Switched back to Read-Only View Mode.');
} else {
    flashSet('inst_portal_err', (string)($res['message'] ?? 'Unable to switch mode.'));
}

header('Location: ' . instituteUrl('index.php'));
exit;
