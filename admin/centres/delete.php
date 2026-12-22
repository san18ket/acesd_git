<?php
declare(strict_types=1);

$requiredPermission = 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';

/**
 * Build a strictly allowlisted internal redirect URL back to centres/index.php
 * preserving filter and pagination state without open-redirect risk.
 */
function buildCentresReturnUrl(array $post): string
{
    $params = [];

    $type = trim((string)($post['return_type'] ?? ''));
    if (in_array($type, ['authorised_centre', 'enrollment_office'], true)) {
        $params['type'] = $type;
    }

    $status = trim((string)($post['return_status'] ?? ''));
    if (in_array($status, ['0', '1'], true)) {
        $params['status'] = $status;
    }

    $authStatus = trim((string)($post['return_auth_status'] ?? ''));
    if (in_array($authStatus, ['active', 'suspended', 'revoked', 'inactive'], true)) {
        $params['auth_status'] = $authStatus;
    }

    $state = trim(preg_replace('/[\x00-\x1F\x7F]+/', '', (string)($post['return_state'] ?? '')) ?? '');
    if ($state !== '' && $state !== 'all') {
        $params['state'] = mb_substr($state, 0, 80);
    }

    $search = trim(preg_replace('/[\x00-\x1F\x7F]+/', '', (string)($post['return_search'] ?? '')) ?? '');
    if ($search !== '') {
        $params['search'] = mb_substr($search, 0, 120);
    }

    $page = (int)($post['return_page'] ?? 1);
    if ($page > 1) {
        $params['page'] = $page;
    }

    $limit = (int)($post['return_limit'] ?? 15);
    if (in_array($limit, [10, 15, 20, 25, 50, 100], true) && $limit !== 15) {
        $params['limit'] = $limit;
    }

    return 'index.php' . ($params !== [] ? '?' . http_build_query($params) : '');
}

$returnUrl = buildCentresReturnUrl($_POST);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    redirect('index.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    flashSet('centres_error', 'Security token expired. Please try again.');
    redirect($returnUrl);
}

$id        = (int)($_POST['id'] ?? 0);
$mode      = trim((string)($_POST['mode'] ?? 'delete'));
$permanent = ($mode === 'delete');
$actor     = currentAdminDeleteActor();

if ($id <= 0) {
    flashSet('centres_error', 'Invalid institute or location ID.');
    redirect($returnUrl);
}

if (!in_array($mode, ['delete', 'deactivate'], true)) {
    flashSet('centres_error', 'Unsupported operation mode.');
    redirect($returnUrl);
}

if ($permanent) {
    $auth = canDeleteRecord('institutes', $actor, $id);
    if (!$auth['allowed']) {
        logDeniedDeletionAttempt('institutes', $id, $auth['reason'], $actor);
        flashSet('centres_error', $auth['reason']);
        redirect($returnUrl);
    }
}

$res = deleteOrDeactivateCentre($id, $permanent);
if (!empty($res['success']) && $permanent) {
    logAdminActivity('institute_deleted', 'centre', $id, "Deleted eligible centre/institute #{$id}.");
}

flashSet($res['success'] ? 'centres_success' : 'centres_error', $res['message'] ?? 'Operation completed.');
redirect($returnUrl);
