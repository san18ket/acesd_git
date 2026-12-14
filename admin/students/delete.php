<?php
$requiredPermission = 'students_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['confirm_delete'])) {
    redirect('index.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    redirect('index.php?error=' . urlencode('Security token expired. Please try again.'));
}

$id  = (int)($_POST['student_id'] ?? 0);
$res = deleteStudent($id);

if ($res['success']) {
    logAdminActivity('student_deleted', 'student', $id, "Deleted student #{$id}.");
    redirect('index.php?deleted=1');
}
redirect('index.php?error=' . urlencode($res['message'] ?? 'Unable to delete student.'));
