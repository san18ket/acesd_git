<?php
declare(strict_types=1);

$requiredPermission = 'students_manage';
require_once __DIR__ . '/../includes/auth_check.php';
require_once INCLUDES_PATH . '/student_registration_form.php';

$formValues  = defaultStudentRegValues(0, 0);
$fieldErrors = [];
$formError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = handleStudentRegistrationSubmit($_POST, $_FILES, 'admin', 0, 0);
    $formValues = (array)($res['values'] ?? $formValues);
    if (!empty($res['success'])) {
        flashSet('stu_inq_ok', sprintf(
            'Student registration inquiry submitted! Reference No: %s (%s)',
            (string)$res['application_no'],
            (string)$res['full_name']
        ));
        header('Location: inquiries.php');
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
    <title>Register Student — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <?= renderListingMobileHeader([
            'title'       => 'Register Student',
            'back_url'    => adminUrl('students/inquiries.php'),
            'show_search' => false,
        ]) ?>

        <?= renderListingPageHeader([
            'title'       => 'Register Student',
            'description' => 'Submit a student registration using the unified registration form. All registrations enter Student Inquiries.',
            'icon'        => 'fa-solid fa-user-plus',
            'breadcrumbs' => [
                ['label' => 'Admin', 'url' => adminUrl('index.php')],
                ['label' => 'Students', 'url' => adminUrl('students/index.php')],
                ['label' => 'Register Student'],
            ],
            'actions'     => '<a href="inquiries.php" class="btn btn-outline"><i class="fas fa-inbox"></i><span>Student Inquiries</span></a>'
                           . '<a href="index.php" class="btn btn-outline"><i class="fas fa-users"></i><span>All Students</span></a>',
        ]) ?>

        <div class="glass-card">
            <?= renderStudentRegistrationForm([
                'action_url'   => 'add.php',
                'csrf_token'   => $csrf,
                'context'      => 'admin',
                'values'       => $formValues,
                'errors'       => $fieldErrors,
                'form_error'   => $formError,
                'cancel_url'   => 'inquiries.php',
                'submit_label' => 'Submit Student Registration',
            ]) ?>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
