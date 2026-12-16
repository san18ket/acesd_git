<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once INCLUDES_PATH . '/student_registration_form.php';

$formValues  = defaultStudentRegValues(INSTITUTE_CENTRE_ID, 0);
$fieldErrors = [];
$formError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('students/register.php'));
    $res = handleStudentRegistrationSubmit(
        $_POST,
        $_FILES,
        'institute',
        INSTITUTE_CENTRE_ID,
        INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : 0
    );
    $formValues = (array)($res['values'] ?? $formValues);
    if (!empty($res['success'])) {
        flashSet('inst_inq_ok', sprintf(
            'Student inquiry submitted! Reference No: %s (%s). Approve it below to enroll the student.',
            (string)$res['application_no'],
            (string)$res['full_name']
        ));
        header('Location: ' . instituteUrl('students/inquiries.php'));
        exit;
    }
    $fieldErrors = (array)($res['errors'] ?? []);
    $formError   = (string)($res['message'] ?? 'Unable to submit student registration.');
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Register Student — <?= e($__instCentre['centre_name'] ?? 'Institute Portal') ?></title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <?= renderListingPageHeader([
            'title'       => 'Register Student',
            'description' => 'Submit a student registration under ' . (string)($__instCentre['centre_name'] ?? 'your institute') . '. All registrations enter Student Inquiries.',
            'icon'        => 'fas fa-user-plus',
            'breadcrumbs' => [
                ['label' => 'Institute Portal', 'url' => instituteUrl('index.php')],
                ['label' => 'Student Inquiries', 'url' => instituteUrl('students/inquiries.php')],
                ['label' => 'Register Student'],
            ],
            'actions'     => '<a href="' . e(instituteUrl('students/inquiries.php')) . '" class="btn btn-outline"><i class="fas fa-inbox"></i><span>Student Inquiries</span></a>'
                           . '<a href="' . e(instituteUrl('students/index.php')) . '" class="btn btn-outline"><i class="fas fa-users"></i><span>All Students</span></a>',
        ]) ?>

        <?= renderListingMobileHeader([
            'title'       => 'Register Student',
            'back_url'    => instituteUrl('students/inquiries.php'),
            'show_search' => false,
            'action_html' => '<a href="' . e(instituteUrl('students/inquiries.php')) . '" class="mv-add-btn"><i class="fas fa-inbox"></i><span>Inquiries</span></a>',
        ]) ?>

        <?php if (instituteIsReadOnly()): ?>
            <div class="alert alert-warning rounded-2xl text-xs mb-4">
                <strong>Read-Only View Mode Active:</strong> Student registration is disabled until you enable Manage Mode.
            </div>
        <?php endif; ?>

        <div class="glass-card">
            <?= renderStudentRegistrationForm([
                'action_url'        => instituteUrl('students/register.php'),
                'csrf_token'        => ensureCsrfToken(),
                'context'           => 'institute',
                'session_centre_id' => INSTITUTE_CENTRE_ID,
                'values'            => $formValues,
                'errors'            => $fieldErrors,
                'form_error'        => $formError,
                'cancel_url'        => instituteUrl('students/inquiries.php'),
                'submit_label'      => 'Submit Student Registration',
                'disabled'          => instituteIsReadOnly(),
            ]) ?>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
