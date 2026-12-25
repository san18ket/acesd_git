<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once INCLUDES_PATH . '/student_registration_form.php';
require_once INCLUDES_PATH . '/success_modal.php';

$formValues       = defaultStudentRegValues(INSTITUTE_CENTRE_ID, 0);
$fieldErrors      = [];
$formError        = '';
$submissionResult = null;

if (isset($_SESSION['inst_stu_add_flash']) && is_array($_SESSION['inst_stu_add_flash'])) {
    $submissionResult = $_SESSION['inst_stu_add_flash'];
    unset($_SESSION['inst_stu_add_flash']);
}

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
        $_SESSION['inst_stu_add_flash'] = [
            'application_no'    => (string)$res['application_no'],
            'full_name'         => (string)$res['full_name'],
            'course_title'      => (string)$res['course_title'],
            'centre_label'      => (string)$res['centre_label'],
            'duplicate_warning' => (string)($res['duplicate_warning'] ?? ''),
        ];
        header('Location: ' . instituteUrl('students/register.php'), true, 303);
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
            'description' => 'Register a new student under ' . (string)($__instCentre['centre_name'] ?? 'your institute') . '. Submissions enter your Student Inquiries.',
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

        <div class="glass-card" style="padding:1.25rem;">
            <?= renderStudentRegistrationForm([
                'action_url'        => instituteUrl('students/register.php'),
                'csrf_token'        => ensureCsrfToken(),
                'context'           => 'institute',
                'session_centre_id' => INSTITUTE_CENTRE_ID,
                'values'            => $formValues,
                'errors'            => $fieldErrors,
                'form_error'        => $formError,
                'cancel_url'        => instituteUrl('students/inquiries.php'),
                'submit_label'      => 'Save Student Registration',
                'disabled'          => instituteIsReadOnly(),
            ]) ?>
        </div>
    </div>

    <?php
        $note = 'The registration inquiry is now in your institute’s Student Inquiries queue. Approve it to complete enrollment.';
        if (!empty($submissionResult['duplicate_warning'])) {
            $note .= ' ' . (string)$submissionResult['duplicate_warning'];
        }
        echo renderRegistrationSuccessModal([
            'id'          => 'inst-stu-add-modal',
            'open'        => is_array($submissionResult),
            'kicker'      => 'Student Recorded',
            'title'       => 'Student Added Successfully!',
            'message'     => $submissionResult
                ? ((string)$submissionResult['full_name'] . ' has been submitted under your institute.')
                : '',
            'ref_label'   => 'Application Reference No.',
            'ref_value'   => (string)($submissionResult['application_no'] ?? ''),
            'status_text' => 'Pending Review',
            'status_tone' => 'amber',
            'details'     => $submissionResult ? [
                ['label' => 'Student Name', 'value' => (string)($submissionResult['full_name'] ?? '')],
                ['label' => 'Selected Course', 'value' => (string)($submissionResult['course_title'] ?? '')],
                ['label' => 'Institute', 'value' => (string)($submissionResult['centre_label'] ?? ''), 'wide' => true],
            ] : [],
            'note'        => $note,
            'actions'     => [
                ['label' => 'Back to Students', 'url' => instituteUrl('students/index.php'), 'variant' => 'secondary'],
                ['label' => 'Add Another', 'url' => instituteUrl('students/register.php'), 'variant' => 'secondary'],
                ['label' => 'View Inquiries', 'url' => instituteUrl('students/inquiries.php'), 'variant' => 'primary'],
            ],
        ]);
    ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
