<?php
declare(strict_types=1);

$requiredPermission = 'institute_applications_manage';
require_once __DIR__ . '/../includes/auth_check.php';
require_once INCLUDES_PATH . '/institute_registration_form.php';

$formValues  = defaultInstituteFormValues();
$fieldErrors = [];
$formError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = handleInstituteRegistrationSubmit($_POST, $_FILES, 'admin');
    $formValues = (array)($res['values'] ?? $formValues);
    if (!empty($res['success'])) {
        flashSet('inst_app_success', sprintf(
            'Institute application submitted successfully! Inquiry No: %s',
            (string)$res['inquiry_no']
        ));
        header('Location: applications.php');
        exit;
    }
    $fieldErrors = (array)($res['errors'] ?? []);
    $formError   = (string)($res['message'] ?? 'Unable to submit institute application.');
}

$flashSuccess = flashGet('inst_app_success');
$flashError   = flashGet('inst_app_error');
$csrf         = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Add Institute Application — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <?= renderListingMobileHeader([
            'title'       => 'Add Institute Application',
            'back_url'    => adminUrl('centres/applications.php'),
            'show_search' => false,
        ]) ?>

        <?= renderListingPageHeader([
            'title'       => 'New Institute Authorization Application',
            'description' => 'Submit a new partner institute application using the unified registration form. Creates a pending application for review.',
            'icon'        => 'fa-solid fa-building-circle-check',
            'breadcrumbs' => [
                ['label' => 'Admin', 'url' => adminUrl('index.php')],
                ['label' => 'Institutes', 'url' => adminUrl('centres/index.php?type=authorised_centre')],
                ['label' => 'Applications', 'url' => adminUrl('centres/applications.php')],
                ['label' => 'Add Application'],
            ],
            'actions'     => '<a href="applications.php" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back to Applications</span></a>',
        ]) ?>

        <?php if ($flashSuccess): ?>
            <div class="alert alert-success rounded-2xl mb-4"><?= e($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError): ?>
            <div class="alert alert-danger rounded-2xl mb-4"><?= e($flashError) ?></div>
        <?php endif; ?>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-12 xl:items-start">
            <div class="xl:col-span-9">
                <div class="glass-card">
                    <?= renderInstituteRegistrationForm([
                        'action_url'   => 'add.php',
                        'csrf_token'   => $csrf,
                        'values'       => $formValues,
                        'errors'       => $fieldErrors,
                        'form_error'   => $formError,
                        'context'      => 'admin',
                        'cancel_url'   => 'applications.php',
                        'submit_label' => 'Submit Institute Application',
                    ]) ?>
                </div>
            </div>

            <div class="xl:col-span-3 space-y-4">
                <div class="glass-card text-xs space-y-3">
                    <h6 class="font-bold text-sm text-[#002d54] mb-1">Approval Workflow</h6>
                    <p class="text-slate-600 mb-0">1. Submitted applications enter <strong>Institute Applications</strong> as Pending.</p>
                    <p class="text-slate-600 mb-0">2. Approving an application generates the unique Centre Code, Portal Login, and Authorized Courses.</p>
                    <p class="text-slate-600 mb-0">3. Approved institutes immediately appear in Authorized Institutes and student registration.</p>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
