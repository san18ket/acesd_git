<?php
declare(strict_types=1);

/**
 * Protected AJAX Endpoint for Dependency-Aware Deletion & Cascade Record Management.
 * Accepts POST only with valid CSRF token, role authorization, and centralized Delete Permission.
 * Never accepts arbitrary table names or raw SQL commands.
 */

$requiredPermission = 'content_manage';
require_once __DIR__ . '/../includes/auth_check.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Security token expired. Please refresh and try again.']);
    exit;
}

$action = trim((string)($_POST['action'] ?? ''));
$actor  = currentAdminDeleteActor();
$adminId = (int)$actor['id'];

if ($action === 'retry_files') {
    if (!isHighestAdminRole((string)$actor['role'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only the highest authorized administrator can retry file cleanup.']);
        exit;
    }
    $pending = (array)($_SESSION['acesd_pending_file_cleanup'] ?? []);
    if (empty($pending)) {
        echo json_encode(['success' => true, 'cleaned' => 0, 'pending' => []]);
        exit;
    }
    $res = delCleanupFilesPostCommit($pending);
    $_SESSION['acesd_pending_file_cleanup'] = $res['pending'];
    echo json_encode(['success' => true, 'cleaned' => count($res['cleaned']), 'pending' => $res['pending']]);
    exit;
}

$entities = getSupportedDeletionEntities();
$entity   = trim((string)($_POST['entity'] ?? ''));
$recordId = max(0, (int)($_POST['record_id'] ?? 0));

if (!isset($entities[$entity]) || $recordId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid entity type or record ID.']);
    exit;
}

$meta = $entities[$entity];
if (!userCanAccess($meta['role_perm'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Your role does not have permission to manage this module.']);
    exit;
}
if (!isMainAdminDeleteEnabled($meta['module_key'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Delete permission for ' . $meta['label'] . ' is currently disabled in Delete Permissions settings.']);
    exit;
}

$mode = trim((string)($_POST['mode'] ?? ''));
$targetCategoryId = max(0, (int)($_POST['target_category_id'] ?? 0));
$options = [
    'mode'               => $mode,
    'target_category_id' => $targetCategoryId,
    'preview_limit'      => 15,
];

if ($action === 'preview') {
    $analysis = analyzeRecordDependencies($entity, $recordId, $options);
    if (empty($analysis['success'])) {
        http_response_code((int)($analysis['code'] ?? 404));
        echo json_encode(['success' => false, 'message' => (string)($analysis['message'] ?? 'Unable to inspect record dependencies.')]);
        exit;
    }
    $planToken = storeDeletionPlan($adminId, $analysis, $options);
    $public    = publicizeDeletionAnalysis($analysis);
    $public['plan_token'] = $planToken;
    $public['expires_in'] = DELETION_PLAN_TTL_SECONDS;
    $public['is_highest_admin'] = isHighestAdminRole((string)$actor['role']);
    echo json_encode($public);
    exit;
}

if ($action === 'load_group') {
    $groupKey = trim((string)($_POST['group_key'] ?? ''));
    $offset   = max(0, (int)($_POST['offset'] ?? 0));
    $limit    = max(5, min(50, (int)($_POST['limit'] ?? 20)));

    $analysis = analyzeRecordDependencies($entity, $recordId, array_merge($options, ['preview_limit' => 500]));
    if (empty($analysis['success'])) {
        http_response_code((int)($analysis['code'] ?? 404));
        echo json_encode(['success' => false, 'message' => (string)($analysis['message'] ?? 'Unable to load group.')]);
        exit;
    }
    $grp = $analysis['_all_groups'][$groupKey] ?? null;
    if (!$grp) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Dependency group not found.']);
        exit;
    }
    $slice = array_slice($grp['items'], $offset, $limit);
    echo json_encode([
        'success'   => true,
        'group_key' => $groupKey,
        'total'     => $grp['total'],
        'offset'    => $offset,
        'items'     => $slice,
        'has_more'  => ($offset + count($slice)) < $grp['total'],
    ]);
    exit;
}

if ($action === 'execute') {
    $planToken = trim((string)($_POST['plan_token'] ?? ''));
    $consumed  = consumeDeletionPlan($planToken, $adminId, $entity, $recordId);
    if (empty($consumed['ok'])) {
        http_response_code((int)($consumed['code'] ?? 409));
        echo json_encode(['success' => false, 'stale' => true, 'message' => (string)$consumed['message']]);
        exit;
    }

    $confirmation = [
        'reason'           => (string)($_POST['reason'] ?? ''),
        'typed_identifier' => (string)($_POST['typed_identifier'] ?? ''),
        'ack_checkbox'     => !empty($_POST['ack_checkbox']),
        'admin_password'   => (string)($_POST['admin_password'] ?? ''),
    ];

    $result = executeApprovedDeletionPlan($consumed['plan'], $actor, $confirmation);
    http_response_code(!empty($result['success']) ? 200 : (int)($result['code'] ?? 400));
    echo json_encode($result);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unsupported action.']);
