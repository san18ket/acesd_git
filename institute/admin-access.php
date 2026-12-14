<?php
declare(strict_types=1);

/**
 * Delegated ACESD Administrator Institute Portal Grant Consumer.
 * Validates main admin session, verifies & consumes single-use token, binds an isolated tab context.
 */
require_once __DIR__ . '/../config/bootstrap.php';

$adminId = (int)($_SESSION['admin_id'] ?? 0);
if ($adminId <= 0) {
    http_response_code(403);
    exit('Main ACESD Administrator authentication is required to consume delegated portal access.');
}

if (!userCanAccess('institute_portal_view')) {
    http_response_code(403);
    exit('Your administrator role does not have Institute Portal access permission.');
}

$rawGrant = trim((string)($_GET['grant'] ?? ''));
$res      = consumeAdminInstituteAccessGrant($rawGrant, $adminId);
if (empty($res['success']) || empty($res['ctx'])) {
    http_response_code(403);
    exit(e((string)($res['message'] ?? 'Invalid, expired, or already consumed access grant.')));
}

header('Location: ' . instituteUrl('index.php', (string)$res['ctx']));
exit;
