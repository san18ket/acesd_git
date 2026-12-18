<?php
declare(strict_types=1);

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
$adminId        = (int)($_SESSION['admin_id'] ?? 0);

if ($studentId <= 0) {
    redirect(adminUrl('students/index.php?error=' . urlencode('Invalid student.')));
}
if ($courseId <= 0) {
    redirect(adminUrl('students/index.php?error=' . urlencode('Please select a course to certify.')));
}

$pdo = getPdo();
// Prevent accidental bypass of institute Certificate Request verification & payment workflow
$reqStmt = $pdo->prepare("
    SELECT `id`, `request_no`, `status`
    FROM `certificate_requests`
    WHERE `student_id` = :sid AND `course_id` = :cid AND `status` != 'rejected'
    ORDER BY `id` DESC
    LIMIT 1
");
$reqStmt->execute([':sid' => $studentId, ':cid' => $courseId]);
$openReq = $reqStmt->fetch(PDO::FETCH_ASSOC);

if ($openReq) {
    $elig = evaluateCertificateRequestEligibility((int)$openReq['id'], $pdo);
    if (empty($elig['is_payment_settled'])) {
        redirect(adminUrl('certificates/requests.php?search=' . urlencode((string)$openReq['request_no']) . '&error=' . urlencode('Cannot bypass payment verification for institute request ' . $openReq['request_no'])));
    }
    if (empty($elig['can_issue'])) {
        redirect(adminUrl('certificates/requests.php?search=' . urlencode((string)$openReq['request_no']) . '&error=' . urlencode((string)($elig['approve_blockers'][0] ?? 'Complete verification and number generation in Certificate Requests first.'))));
    }
    $res = reviewCertificateRequest((int)$openReq['id'], 'issue', $adminId, [
        'registration_no' => $registrationNo,
        'enrollment_no'   => $enrollmentNo,
        'grade'           => $grade,
    ]);
    if (!empty($res['success'])) {
        redirect(adminUrl('students/index.php?certified=' . urlencode((string)$res['certificate_id'])));
    }
    redirect(adminUrl('students/index.php?error=' . urlencode((string)($res['message'] ?? 'Unable to certify.'))));
}

// Check institute enrollment without an active certificate request (must submit/settle request if institute enrollment)
$scStmt = $pdo->prepare("
    SELECT sc.*, ce.`centre_type`, ce.`auth_status`
    FROM `student_courses` sc
    LEFT JOIN `centres` ce ON ce.`id` = sc.`centre_id`
    WHERE sc.`student_id` = :sid AND sc.`course_id` = :cid
    LIMIT 1
");
$scStmt->execute([':sid' => $studentId, ':cid' => $courseId]);
$sc = $scStmt->fetch(PDO::FETCH_ASSOC);
if (!$sc) {
    redirect(adminUrl('students/index.php?error=' . urlencode('Student is not enrolled in the selected course.')));
}

$isExternalInstitute = !empty($sc['centre_id']) && ($sc['centre_type'] ?? '') === 'authorised_centre';
if ($isExternalInstitute && !in_array((string)($sc['registration_source'] ?? ''), ['acetech', 'legacy'], true)) {
    redirect(adminUrl('students/index.php?error=' . urlencode('Institute student enrollments must follow the Certificate Request, Payment Verification, Student Verification, and Number Allocation workflow.')));
}

// Direct / ACETECH / legacy eligible certification: allocate Reg & Enroll numbers safely if absent, then issue with snapshot
if ($registrationNo === '' || $enrollmentNo === '') {
    $alloc = allocateStudentAndEnrollmentNumbers($pdo, $studentId, $courseId, (int)$sc['id']);
    if (empty($alloc['success'])) {
        redirect(adminUrl('students/index.php?error=' . urlencode((string)($alloc['message'] ?? 'Both Registration No. and Enrollment No. are required.'))));
    }
    $registrationNo = (string)$alloc['registration_no'];
    $enrollmentNo   = (string)$alloc['enrollment_no'];
}

$result = certifyStudentCourse(
    $studentId,
    $courseId,
    $adminId,
    $grade,
    $registrationNo,
    $enrollmentNo,
    !empty($sc['centre_id']) ? (int)$sc['centre_id'] : null,
    (int)$sc['id'],
    null
);

if (!empty($result['success'])) {
    logAdminActivity('certificate_issued', 'certificate', $studentId, "Issued certificate {$result['certificate_id']} for course #{$courseId}.");
    redirect(adminUrl('students/index.php?certified=' . urlencode((string)$result['certificate_id'])));
}

redirect(adminUrl('students/index.php?error=' . urlencode((string)($result['message'] ?? 'Unable to certify.'))));
