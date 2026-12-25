<?php
declare(strict_types=1);

$requiredPermission = 'students_manage';
require_once __DIR__ . '/../includes/auth_check.php';
require_once INCLUDES_PATH . '/student_registration_form.php';
require_once INCLUDES_PATH . '/success_modal.php';

$formValues       = defaultStudentRegValues('', 0);
$fieldErrors      = [];
$formError        = '';
$submissionResult = null;

if (isset($_SESSION['admin_stu_add_flash']) && is_array($_SESSION['admin_stu_add_flash'])) {
    $submissionResult = $_SESSION['admin_stu_add_flash'];
    unset($_SESSION['admin_stu_add_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = handleStudentRegistrationSubmit($_POST, $_FILES, 'admin', 0, 0);
    $formValues = (array)($res['values'] ?? $formValues);
    if (!empty($res['success'])) {
        $adminId = (int)($_SESSION['admin_id'] ?? 0);
        $accRes  = acceptInquiry((int)$res['inquiry_id'], $adminId, []);
        if (!empty($accRes['success'])) {
            $_SESSION['admin_stu_accepted_flash'] = [
                'title'             => 'Student Added Successfully!',
                'kicker'            => 'Student Registered',
                'is_add'            => true,
                'student_db_id'     => (int)($accRes['student_db_id'] ?? 0),
                'student_id'        => (string)($accRes['student_id'] ?? ''),
                'application_no'    => (string)($res['application_no'] ?? ''),
                'full_name'         => (string)($accRes['full_name'] ?? $res['full_name']),
                'registration_no'   => (string)($accRes['registration_no'] ?? ''),
                'enrollment_nos'    => (array)($accRes['enrollment_nos'] ?? []),
                'courses'           => (array)($accRes['courses'] ?? [$res['course_title']]),
                'centre_label'      => (string)($accRes['centre_label'] ?? $res['centre_label']),
                'photo_url'         => !empty($accRes['profile_photo']) ? resolveUploadUrl('students', (string)$accRes['profile_photo']) : '',
                'status_text'       => 'Active Student',
                'duplicate_warning' => (string)($res['duplicate_warning'] ?? ''),
            ];
            header('Location: index.php', true, 303);
            exit;
        }
        // Fallback if automatic numbering/acceptance failed: inquiry still exists cleanly for review
        $_SESSION['admin_stu_add_flash'] = [
            'application_no'    => (string)$res['application_no'],
            'full_name'         => (string)$res['full_name'],
            'course_title'      => (string)$res['course_title'],
            'centre_label'      => (string)$res['centre_label'],
            'duplicate_warning' => trim(((string)($res['duplicate_warning'] ?? '')) . ' Note: ' . (string)($accRes['message'] ?? '')),
        ];
        header('Location: add.php', true, 303);
        exit;
    }
    $fieldErrors = (array)($res['errors'] ?? []);
    $formError   = (string)($res['message'] ?? 'Unable to submit student registration.');
}

$csrf = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Add Student — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <?= renderListingMobileHeader([
            'title'       => 'Add Student',
            'back_url'    => adminUrl('students/inquiries.php'),
            'show_search' => false,
        ]) ?>

        <?= renderListingPageHeader([
            'title'       => 'Add Student',
            'description' => 'Register a student directly under ACESD or an Authorized Training Institute. Submissions enter Student Inquiries.',
            'icon'        => 'fa-solid fa-user-plus',
            'breadcrumbs' => [
                ['label' => 'Admin', 'url' => adminUrl('index.php')],
                ['label' => 'Students', 'url' => adminUrl('students/index.php')],
                ['label' => 'Add Student'],
            ],
            'actions'     => '<a href="inquiries.php" class="btn btn-outline"><i class="fas fa-inbox"></i><span>Student Inquiries</span></a>'
                           . '<a href="index.php" class="btn btn-outline"><i class="fas fa-users"></i><span>All Students</span></a>',
        ]) ?>

        <div class="glass-card" style="padding:1.25rem;">
            <?= renderStudentRegistrationForm([
                'action_url'   => 'add.php',
                'csrf_token'   => $csrf,
                'context'      => 'admin',
                'values'       => $formValues,
                'errors'       => $fieldErrors,
                'form_error'   => $formError,
                'cancel_url'   => 'inquiries.php',
                'submit_label' => 'Save Student',
            ]) ?>
        </div>
    </div>

    <?php
        $note = 'The registration inquiry is now queued for review. Approve it from Student Inquiries to issue an official Student ID.';
        if (!empty($submissionResult['duplicate_warning'])) {
            $note .= ' ' . (string)$submissionResult['duplicate_warning'];
        }
        echo renderRegistrationSuccessModal([
            'id'          => 'admin-stu-add-modal',
            'open'        => is_array($submissionResult),
            'kicker'      => 'Student Recorded',
            'title'       => 'Student Added Successfully!',
            'message'     => $submissionResult
                ? ((string)$submissionResult['full_name'] . ' has been added to Student Inquiries.')
                : '',
            'ref_label'   => 'Application Reference No.',
            'ref_value'   => (string)($submissionResult['application_no'] ?? ''),
            'status_text' => 'Pending Review',
            'status_tone' => 'amber',
            'details'     => $submissionResult ? [
                ['label' => 'Student Name', 'value' => (string)($submissionResult['full_name'] ?? '')],
                ['label' => 'Course', 'value' => (string)($submissionResult['course_title'] ?? '')],
                ['label' => 'Assigned To', 'value' => (string)($submissionResult['centre_label'] ?? ''), 'wide' => true],
            ] : [],
            'note'        => $note,
            'actions'     => [
                ['label' => 'Back to List', 'url' => adminUrl('students/index.php'), 'variant' => 'secondary'],
                ['label' => 'Add Another', 'url' => adminUrl('students/add.php'), 'variant' => 'secondary'],
                ['label' => 'View Student Inquiries', 'url' => adminUrl('students/inquiries.php' . (!empty($submissionResult['application_no']) ? '?search=' . urlencode((string)$submissionResult['application_no']) : '')), 'variant' => 'primary'],
            ],
        ]);
    ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
