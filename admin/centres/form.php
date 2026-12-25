<?php
declare(strict_types=1);

$requiredPermission = 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if (!isset($form) || !is_array($form)) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

require_once INCLUDES_PATH . '/photo_upload.php';
require_once INCLUDES_PATH . '/registration_progress.php';
require_once INCLUDES_PATH . '/wizard_ui.php';
require_once INCLUDES_PATH . '/success_modal.php';

$isEdit      = !empty($isEdit);
$centreId    = (int)($id ?? 0);
$pageHeading = $isEdit ? ('Edit Institute: ' . (string)($centre['centre_name'] ?? '')) : 'Add Office / Authorised Centre';
$submitLabel = $isEdit ? 'Save Changes' : 'Save Location';
$existingOwnerPhotoUrl = ($isEdit && !empty($centre['owner_photo']))
    ? adminUrl('centres/photo.php?centre_id=' . $centreId)
    : '';

$updateResult = null;
if (isset($_SESSION['admin_centre_edit_flash']) && is_array($_SESSION['admin_centre_edit_flash'])) {
    $updateResult = $_SESSION['admin_centre_edit_flash'];
    unset($_SESSION['admin_centre_edit_flash']);
}

$formId = 'admin-centre-form';
$wizardSteps = [
    ['num' => 1, 'title' => 'Owner Details', 'short' => 'Owner'],
    ['num' => 2, 'title' => 'Contact & Address', 'short' => 'Contact'],
    ['num' => 3, 'title' => 'Institute Details', 'short' => 'Institute'],
    ['num' => 4, 'title' => 'Review & Save', 'short' => 'Review'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title><?= e($pageHeading) ?> — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <?= renderListingPageHeader([
            'title'       => $pageHeading,
            'description' => 'Update official enrollment office or authorised training partner institute details.',
            'icon'        => 'fas fa-building',
            'breadcrumbs' => [
                ['label' => 'Admin', 'url' => adminUrl('index.php')],
                ['label' => 'Institutes', 'url' => adminUrl('centres/index.php')],
                ['label' => $isEdit ? 'Edit Institute' : 'Add Location'],
            ],
            'actions'     => ($isEdit ? '<a href="details.php?id=' . $centreId . '" class="btn btn-outline"><i class="fas fa-eye"></i><span>View Institute</span></a>' : '')
                           . '<a href="index.php" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back to List</span></a>',
        ]) ?>
        <?= renderListingMobileHeader([
            'title'       => $isEdit ? 'Edit Institute' : 'Add Location',
            'back_url'    => adminUrl('centres/index.php'),
            'show_search' => false,
        ]) ?>

        <div class="glass-card" style="padding:1.25rem;">
            <div class="acesd-reg-form-wrap">
                <?= renderRegistrationProgressBar([
                    'form_id'       => $formId,
                    'label'         => 'Form Completion',
                    'complete_text' => 'All required information completed.',
                    'sticky'        => true,
                ]) ?>

                <?= renderWizardStepper($wizardSteps, $formId, 1) ?>

                <?php if ($error !== ''): ?>
                    <div class="acesd-form-alert" role="alert">
                        <i class="fas fa-exclamation-circle mt-0.5"></i>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <form
                    id="<?= $formId ?>"
                    method="POST"
                    enctype="multipart/form-data"
                    class="acesd-reg-form"
                    data-reg-form
                    data-wizard-mode="<?= $isEdit ? 'edit' : 'create' ?>"
                    data-no-loading-guard="1"
                    novalidate
                >
                    <?= csrfField() ?>
                    <input type="hidden" name="save_centre" value="1" />
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="id" value="<?= $centreId ?>" />
                    <?php endif; ?>

                    <!-- STEP 1: Owner Details (Owner Photograph + Owner Info) -->
                    <div class="acesd-wizard-step is-current" data-wizard-step="1" data-step-title="Owner Details">
                        <section class="acesd-form-section acesd-form-section--combined" aria-labelledby="centre-sec-owner">
                            <div class="acesd-section-head">
                                <div class="acesd-section-title-group">
                                    <span class="acesd-section-icon" aria-hidden="true"><i class="fas fa-user-tie"></i></span>
                                    <h2 id="centre-sec-owner" class="acesd-section-title">Step 1 — Owner Details</h2>
                                </div>
                                <span class="acesd-section-req-note">Fields marked <span class="acesd-req-star">*</span> are required</span>
                            </div>

                            <div class="acesd-step1-photo-block">
                                <?= renderPhotoUploadComponent([
                                    'input_name'      => 'owner_photo',
                                    'remove_name'     => 'remove_owner_photo',
                                    'id_prefix'       => 'centre_owner_photo',
                                    'label'           => 'Institute Owner Photograph',
                                    'sub_label'       => 'Passport-size photograph of institute owner or nodal head (JPG, PNG, or WEBP, max 2 MB).',
                                    'existing_url'    => $existingOwnerPhotoUrl,
                                    'required'        => false,
                                    'is_owner'        => true,
                                    'reselect_notice' => ($error !== ''),
                                ]) ?>
                            </div>

                            <div class="acesd-step1-divider">
                                <span class="acesd-step1-divider__label">Owner / Nodal Officer Information</span>
                            </div>

                            <div class="acesd-form-grid acesd-form-grid--2">
                                <div class="acesd-field">
                                    <label for="c_contact_person" class="acesd-label">Owner / Nodal Officer Name <span class="acesd-opt-tag">(Optional)</span></label>
                                    <input id="c_contact_person" type="text" name="contact_person" class="acesd-input" maxlength="150" value="<?= e($form['contact_person']) ?>" placeholder="Full name" />
                                </div>
                            </div>

                            <p class="acesd-step-error" data-step-error role="alert"></p>

                            <div class="acesd-wizard-nav">
                                <a href="index.php" class="acesd-btn-secondary">Cancel</a>
                                <button type="button" class="acesd-btn-submit" data-wizard-next>
                                    <span>Next: Contact &amp; Address</span>
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"></path></svg>
                                </button>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 2: Contact & Address -->
                    <div class="acesd-wizard-step" data-wizard-step="2" data-step-title="Contact & Address">
                        <section class="acesd-form-section" aria-labelledby="centre-sec-contact">
                            <div class="acesd-section-head">
                                <div class="acesd-section-title-group">
                                    <span class="acesd-section-icon" aria-hidden="true"><i class="fas fa-phone"></i></span>
                                    <h2 id="centre-sec-contact" class="acesd-section-title">Step 2 — Contact &amp; Address</h2>
                                </div>
                            </div>

                            <div class="acesd-form-grid acesd-form-grid--2">
                                <div class="acesd-field">
                                    <label for="c_phone" class="acesd-label">Official Phone <span class="acesd-req-star">*</span></label>
                                    <input id="c_phone" type="tel" name="phone" class="acesd-input" required maxlength="50" value="<?= e($form['phone']) ?>" placeholder="Phone or mobile number" />
                                </div>
                                <div class="acesd-field">
                                    <label for="c_email" class="acesd-label">Official Email <span class="acesd-opt-tag">(Optional)</span></label>
                                    <input id="c_email" type="email" name="email" class="acesd-input" maxlength="150" value="<?= e($form['email']) ?>" placeholder="institute@example.edu" />
                                </div>
                            </div>

                            <div class="acesd-form-grid acesd-form-grid--3 mt-5 pt-5 border-t border-slate-200/80">
                                <div class="acesd-field acesd-col-span-full">
                                    <label for="c_address_line" class="acesd-label">Complete Address <span class="acesd-req-star">*</span></label>
                                    <textarea id="c_address_line" name="address_line" class="acesd-input" rows="2" required placeholder="Building name, street, landmark"><?= e($form['address_line']) ?></textarea>
                                </div>
                                <div class="acesd-field">
                                    <label for="c_city" class="acesd-label">City <span class="acesd-req-star">*</span></label>
                                    <input id="c_city" type="text" name="city" class="acesd-input" required maxlength="100" value="<?= e($form['city']) ?>" />
                                </div>
                                <div class="acesd-field">
                                    <label for="c_state" class="acesd-label">State <span class="acesd-req-star">*</span></label>
                                    <input id="c_state" type="text" name="state" class="acesd-input" required maxlength="100" value="<?= e($form['state']) ?>" />
                                </div>
                                <div class="acesd-field">
                                    <label for="c_pincode" class="acesd-label">PIN Code <span class="acesd-req-star">*</span></label>
                                    <input id="c_pincode" type="text" name="pincode" class="acesd-input" required maxlength="20" value="<?= e($form['pincode']) ?>" />
                                </div>
                            </div>

                            <p class="acesd-step-error" data-step-error role="alert"></p>

                            <div class="acesd-wizard-nav">
                                <button type="button" class="acesd-btn-secondary" data-wizard-prev>
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>
                                    <span>Previous</span>
                                </button>
                                <button type="button" class="acesd-btn-submit" data-wizard-next>
                                    <span>Next: Institute Details</span>
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"></path></svg>
                                </button>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 3: Institute Details -->
                    <div class="acesd-wizard-step" data-wizard-step="3" data-step-title="Institute Details">
                        <section class="acesd-form-section" aria-labelledby="centre-sec-info">
                            <div class="acesd-section-head">
                                <div class="acesd-section-title-group">
                                    <span class="acesd-section-icon" aria-hidden="true"><i class="fas fa-building"></i></span>
                                    <h2 id="centre-sec-info" class="acesd-section-title">Step 3 — Institute Details</h2>
                                </div>
                            </div>

                            <div class="acesd-form-grid acesd-form-grid--3">
                                <div class="acesd-field">
                                    <label for="c_centre_type" class="acesd-label">Location Type <span class="acesd-req-star">*</span></label>
                                    <select id="c_centre_type" name="centre_type" class="acesd-input" required>
                                        <option value="enrollment_office" <?= $form['centre_type'] === 'enrollment_office' ? 'selected' : '' ?>>Official Enrollment Office</option>
                                        <option value="authorised_centre" <?= $form['centre_type'] === 'authorised_centre' ? 'selected' : '' ?>>Authorised Centre</option>
                                    </select>
                                </div>
                                <div class="acesd-field">
                                    <label for="c_centre_code" class="acesd-label">Centre / Office Code <span class="acesd-req-star">*</span></label>
                                    <input id="c_centre_code" type="text" name="centre_code" class="acesd-input font-mono font-semibold" required maxlength="50" pattern="[A-Za-z0-9\-]{1,50}" title="Alphanumeric characters and hyphens only (max 50 characters)" value="<?= e($form['centre_code']) ?>" placeholder="e.g. ACESD-ATC-0001" />
                                </div>
                                <div class="acesd-field">
                                    <label for="c_status" class="acesd-label">Status</label>
                                    <select id="c_status" name="status" class="acesd-input">
                                        <option value="1" <?= (string)$form['status'] === '1' ? 'selected' : '' ?>>Active</option>
                                        <option value="0" <?= (string)$form['status'] === '0' ? 'selected' : '' ?>>Inactive</option>
                                    </select>
                                </div>
                                <div class="acesd-field acesd-col-span-full">
                                    <label for="c_centre_name" class="acesd-label">Official Name <span class="acesd-req-star">*</span></label>
                                    <input id="c_centre_name" type="text" name="centre_name" class="acesd-input" required maxlength="200" value="<?= e($form['centre_name']) ?>" placeholder="Official name of the office or authorised partner institute" />
                                </div>
                                <div class="acesd-field">
                                    <label for="c_display_order" class="acesd-label">Display Order <span class="acesd-opt-tag">(Optional)</span></label>
                                    <input id="c_display_order" type="number" name="display_order" class="acesd-input" value="<?= e($form['display_order']) ?>" />
                                </div>
                                <div class="acesd-field" style="grid-column: span 2 / span 2;">
                                    <label for="c_map_url" class="acesd-label">Google Maps URL <span class="acesd-opt-tag">(Optional)</span></label>
                                    <input id="c_map_url" type="url" name="google_map_url" class="acesd-input" maxlength="500" value="<?= e($form['google_map_url']) ?>" placeholder="https://maps.google.com/?q=..." />
                                </div>
                            </div>

                            <p class="acesd-step-error" data-step-error role="alert"></p>

                            <div class="acesd-wizard-nav">
                                <button type="button" class="acesd-btn-secondary" data-wizard-prev>
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>
                                    <span>Previous</span>
                                </button>
                                <button type="button" class="acesd-btn-submit" data-wizard-next>
                                    <span>Next: Review &amp; Save</span>
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"></path></svg>
                                </button>
                            </div>
                        </section>
                    </div>

                    <!-- STEP 4: Review & Save -->
                    <div class="acesd-wizard-step" data-wizard-step="4" data-step-title="Review & Save">
                        <section class="acesd-form-section acesd-form-section--submit" aria-labelledby="centre-sec-review">
                            <div class="acesd-section-head">
                                <div class="acesd-section-title-group">
                                    <span class="acesd-section-icon" aria-hidden="true"><i class="fas fa-check-double"></i></span>
                                    <h2 id="centre-sec-review" class="acesd-section-title">Step 4 — Review &amp; Save</h2>
                                </div>
                            </div>

                            <div class="acesd-review-stack" data-review-summary>
                                <div class="acesd-review-card">
                                    <div class="acesd-review-card__head">
                                        <h3>Owner Details</h3>
                                        <button type="button" class="acesd-review-edit" data-wizard-goto="1">Edit</button>
                                    </div>
                                    <div class="acesd-review-photo-row border-b border-slate-100">
                                        <img class="acesd-review-photo hidden" data-rev-photo-img alt="Owner photograph preview" />
                                        <span class="acesd-review-photo-empty" data-rev-photo-empty><i class="fas fa-user"></i></span>
                                        <span class="text-sm font-medium text-slate-600" data-rev-photo-label>No photograph</span>
                                    </div>
                                    <dl class="acesd-review-grid">
                                        <div class="is-wide"><dt>Owner / Nodal Officer Name</dt><dd data-rev-field="contact_person">—</dd></div>
                                    </dl>
                                </div>

                                <div class="acesd-review-card">
                                    <div class="acesd-review-card__head">
                                        <h3>Contact &amp; Address</h3>
                                        <button type="button" class="acesd-review-edit" data-wizard-goto="2">Edit</button>
                                    </div>
                                    <dl class="acesd-review-grid">
                                        <div><dt>Official Phone</dt><dd data-rev-field="phone">—</dd></div>
                                        <div><dt>Official Email</dt><dd data-rev-field="email">—</dd></div>
                                        <div class="is-wide"><dt>Complete Address</dt><dd data-rev-field="address_line">—</dd></div>
                                        <div><dt>City</dt><dd data-rev-field="city">—</dd></div>
                                        <div><dt>State</dt><dd data-rev-field="state">—</dd></div>
                                        <div><dt>PIN Code</dt><dd data-rev-field="pincode">—</dd></div>
                                    </dl>
                                </div>

                                <div class="acesd-review-card">
                                    <div class="acesd-review-card__head">
                                        <h3>Institute Details</h3>
                                        <button type="button" class="acesd-review-edit" data-wizard-goto="3">Edit</button>
                                    </div>
                                    <dl class="acesd-review-grid">
                                        <div class="is-wide"><dt>Complete Address</dt><dd data-rev-field="address_line">—</dd></div>
                                        <div><dt>City</dt><dd data-rev-field="city">—</dd></div>
                                        <div><dt>State</dt><dd data-rev-field="state">—</dd></div>
                                        <div><dt>PIN Code</dt><dd data-rev-field="pincode">—</dd></div>
                                    </dl>
                                </div>
                            </div>

                            <div class="acesd-wizard-nav">
                                <button type="button" class="acesd-btn-secondary" data-wizard-prev>
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>
                                    <span>Previous</span>
                                </button>
                                <div class="flex flex-wrap items-center gap-2.5 w-full sm:w-auto justify-end">
                                    <a href="index.php" class="acesd-btn-secondary">Cancel</a>
                                    <button type="submit" class="acesd-btn-submit js-reg-submit" data-loading-text="Saving...">
                                        <span><?= e($submitLabel) ?></span>
                                    </button>
                                </div>
                            </div>
                        </section>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?= renderRegistrationSuccessModal([
        'id'          => 'admin-centre-edit-modal',
        'open'        => is_array($updateResult),
        'kicker'      => 'Changes Saved',
        'title'       => $isEdit ? 'Institute Updated Successfully!' : 'Institute Added Successfully!',
        'message'     => $updateResult
            ? ((string)$updateResult['centre_name'] . ' has been saved successfully.')
            : '',
        'ref_label'   => 'Centre Code',
        'ref_value'   => (string)($updateResult['centre_code'] ?? ''),
        'photo_url'   => $existingOwnerPhotoUrl,
        'status_text' => 'Saved',
        'status_tone' => 'green',
        'details'     => $updateResult ? [
            ['label' => 'Institute Name', 'value' => (string)($updateResult['centre_name'] ?? ''), 'wide' => true],
        ] : [],
        'actions'     => [
            ['label' => 'Back to List', 'url' => adminUrl('centres/index.php?type=' . urlencode((string)($form['centre_type'] ?? 'authorised_centre'))), 'variant' => 'secondary'],
            ['label' => 'View Institute', 'url' => adminUrl('centres/details.php?id=' . $centreId), 'variant' => 'primary'],
        ],
    ]) ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
