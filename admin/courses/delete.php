<?php
declare(strict_types=1);

$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    redirect('index.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    flashSet('courses_error', 'Security token expired. Please try again.');
    redirect('index.php');
}

$id    = (int)($_POST['id'] ?? 0);
$actor = currentAdminDeleteActor();

$auth = canDeleteRecord('courses', $actor, $id);
if (!$auth['allowed']) {
    logDeniedDeletionAttempt('courses', $id, $auth['reason'], $actor);
    flashSet('courses_error', $auth['reason']);
    redirect('index.php');
}

$res = deleteOrArchiveCourse($id);
if (!empty($res['success'])) {
    logAdminActivity('course_deleted_or_archived', 'course', $id, (string)($res['message'] ?? 'Course archived safely.'));
    flashSet('courses_success', $res['message'] ?? 'Course archived safely.');
} else {
    flashSet('courses_error', $res['message'] ?? 'Unable to archive course.');
}
redirect('index.php');
