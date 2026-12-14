<?php
$requiredPermission = 'students_certify';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['confirm_certify'])) {
    redirect(adminUrl('students/index.php'));
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    redirect(adminUrl('students/index.php?error=' . urlencode('Security token expired. Please try again.')));
}

$studentId      = (int)($_POST['student_id'] ?? 0);
$courseId       = (int)($_POST['course_id']  ?? 0);
$grade          = trim((string)($_POST['grade'] ?? ''));
$registrationNo = trim((string)($_POST['registration_no'] ?? ''));
$enrollmentNo   = trim((string)($_POST['enrollment_no'] ?? ''));

if ($studentId <= 0) {
    redirect(adminUrl('students/index.php?error=' . urlencode('Invalid student.')));
}
if ($courseId <= 0) {
    redirect(adminUrl('students/index.php?error=' . urlencode('Please select a course to certify.')));
}
if ($registrationNo === '' || $enrollmentNo === '') {
    redirect(adminUrl('students/index.php?error=' . urlencode('Both Registration No. and Enrollment No. are required to certify a course.')));
}

$result = certifyStudentCourse($studentId, $courseId, (int)$_SESSION['admin_id'], $grade, $registrationNo, $enrollmentNo);

if ($result['success']) {
    logAdminActivity('certificate_issued', 'certificate', $studentId, "Issued certificate {$result['certificate_id']} for course #{$courseId}.");
    redirect(adminUrl('students/index.php?certified=' . urlencode((string)$result['certificate_id'])));
}

redirect(adminUrl('students/index.php?error=' . urlencode($result['message'] ?? 'Unable to certify.')));
