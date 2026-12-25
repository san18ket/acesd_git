<?php
declare(strict_types=1);

$requiredPermission = 'institute_applications_manage';
require_once __DIR__ . '/../includes/auth_check.php';
require_once INCLUDES_PATH . '/institute_registration_form.php';
require_once INCLUDES_PATH . '/success_modal.php';

$formValues       = defaultInstituteFormValues();
$fieldErrors      = [];
$formError        = '';
$submissionResult = null;

if (isset($_SESSION['admin_inst_add_flash']) && is_array($_SESSION['admin_inst_add_flash'])) {
    $submissionResult = $_SESSION['admin_inst_add_flash'];
    unset($_SESSION['admin_inst_add_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = handleInstituteRegistrationSubmit($_POST, $_FILES, 'admin');
    $formValues = (array)($res['values'] ?? $formValues);
    if (!empty($res['success'])) {
        $_SESSION['admin_inst_add_flash'] = [
            'inquiry_no'     => (string)$res['inquiry_no'],
            'institute_name' => (string)$res['institute_name'],
            'contact_person' => (string)($res['contact_person'] ?? ''),
        ];
        header('Location: add.php', true, 303);
        exit;
    }
    $fieldErrors = (array)($res['errors'] ?? []);
    $formError   = (string)($res['message'] ?? 'Unable to submit institute application.');
}

$csrf = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Add Institute — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <?= renderListingMobileHeader([
            'title'       => 'Add Institute',
            'back_url'    => adminUrl('centres/applications.php'),
            'show_search' => false,
        ]) ?>

        <?= renderListingPageHeader([
            'title'       => 'Add Institute Application',
            'description' => 'Submit a new partner institute application using the unified registration form. Creates a pending application for review.',
            'icon'        => 'fa-solid fa-building-circle-check',
            'breadcrumbs' => [
                ['label' => 'Admin', 'url' => adminUrl('index.php')],
                ['label' => 'Institutes', 'url' => adminUrl('centres/index.php?type=authorised_centre')],
                ['label' => 'Applications', 'url' => adminUrl('centres/applications.php')],
                ['label' => 'Add Institute'],
            ],
            'actions'     => '<a href="applications.php" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back to Applications</span></a>',
        ]) ?>

        <div class="glass-card" style="padding:1.25rem;">
            <?= renderInstituteRegistrationForm([
                'action_url'   => 'add.php',
                'csrf_token'   => $csrf,
                'values'       => $formValues,
                'errors'       => $fieldErrors,
                'form_error'   => $formError,
                'context'      => 'admin',
                'cancel_url'   => 'applications.php',
                'submit_label' => 'Save Institute Application',
            ]) ?>
        </div>
    </div>

    <?= renderRegistrationSuccessModal([
        'id'          => 'admin-inst-add-modal',
        'open'        => is_array($submissionResult),
        'kicker'      => 'Application Recorded',
        'title'       => 'Institute Added Successfully!',
        'message'     => $submissionResult
            ? ('The application for ' . (string)$submissionResult['institute_name'] . ' has been submitted for approval.')
            : '',
        'ref_label'   => 'Inquiry Reference No.',
        'ref_value'   => (string)($submissionResult['inquiry_no'] ?? ''),
        'status_text' => 'Pending Review',
        'status_tone' => 'amber',
        'details'     => $submissionResult ? [
            ['label' => 'Institute Name', 'value' => (string)($submissionResult['institute_name'] ?? '')],
            ['label' => 'Owner / Director', 'value' => (string)($submissionResult['contact_person'] ?? '')],
        ] : [],
        'note'        => 'Review and approve this application from Institute Applications to issue a Centre Code and portal login.',
        'actions'     => [
            ['label' => 'Back to List', 'url' => adminUrl('centres/index.php?type=authorised_centre'), 'variant' => 'secondary'],
            ['label' => 'Add Another', 'url' => adminUrl('centres/add.php'), 'variant' => 'secondary'],
            ['label' => 'View Institute', 'url' => adminUrl('centres/applications.php' . (!empty($submissionResult['inquiry_no']) ? '?search=' . urlencode((string)$submissionResult['inquiry_no']) : '')), 'variant' => 'primary'],
        ],
    ]) ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
