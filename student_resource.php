<?php
declare(strict_types=1);

/**
 * Protected LMS Learning Resource Delivery Endpoint (Phase 09 / 11)
 * Delivers private learning files stored in PRIVATE_RESOURCES_PATH only after
 * verifying active student authentication, account status, published states,
 * and active course enrollment in `student_courses`.
 */
require_once __DIR__ . '/config/bootstrap.php';

$studentAccount = getCurrentStudentAccount();
if (!$studentAccount) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Active student authentication required.']);
    exit;
}

$resourceId = (int)($_GET['id'] ?? $_GET['resource_id'] ?? 0);
if ($resourceId <= 0) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Valid resource ID required.']);
    exit;
}

$auth = canStudentAccessResource($studentAccount, $resourceId);
if (empty($auth['allowed'])) {
    http_response_code((int)($auth['code'] ?? 403));
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => (string)($auth['message'] ?? 'Access denied.')]);
    exit;
}

streamProtectedLmsResource($resourceId, $studentAccount);
