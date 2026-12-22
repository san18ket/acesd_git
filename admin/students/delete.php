<?php
declare(strict_types=1);

$requiredPermission = 'students_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['confirm_delete'])) {
    http_response_code($_SERVER['REQUEST_METHOD'] !== 'POST' ? 405 : 400);
    redirect('index.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    redirect('index.php?error=' . urlencode('Security token expired. Please try again.'));
}

$id     = (int)($_POST['student_id'] ?? 0);
$reason = mb_substr(trim((string)($_POST['delete_reason'] ?? '')), 0, 250);
$actor  = currentAdminDeleteActor();

$auth = canDeleteRecord('students', $actor, $id);
if (!$auth['allowed']) {
    logDeniedDeletionAttempt('students', $id, $auth['reason'], $actor);
    redirect('index.php?error=' . urlencode($auth['reason']));
}

$res = deleteStudent($id);
if (!empty($res['success'])) {
    $ident  = $auth['identifier'] !== '' ? $auth['identifier'] : ('#' . $id);
    $detail = "Deleted student {$ident} (ID #{$id})." . ($reason !== '' ? " Reason: {$reason}" : '');
    logAdminActivity('student_deleted', 'student', $id, $detail);
    redirect('index.php?deleted=1');
}
redirect('index.php?error=' . urlencode($res['message'] ?? 'Unable to delete student.'));
