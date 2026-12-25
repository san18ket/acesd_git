<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

require_once __DIR__ . '/photo_upload.php';
require_once __DIR__ . '/registration_progress.php';
require_once __DIR__ . '/wizard_ui.php';

if (!function_exists('getSharedInstituteTypes')) {
    function getSharedInstituteTypes(): array
    {
        return [
            'Computer Training Institute',
            'Vocational & Skill Training Centre',
            'Coaching & Technical Academy',
            'College / Higher Education Department',
            'Registered Educational Trust / NGO',
            'Other Training Organization',
        ];
    }
}

if (!function_exists('defaultInstituteFormValues')) {
    function defaultInstituteFormValues(): array
    {
        return [
            'institute_name'       => '',
            'institute_type'       => '',
            'registration_no'      => '',
            'contact_person'       => '',
            'mobile'               => '',
            'email'                => '',
            'address'              => '',
            'city'                 => '',
            'state'                => '',
            'pincode'              => '',
            'website'              => '',
            'message'              => '',
            'requested_course_ids' => [],
            'declaration_consent'  => '',
            'idempotency_key'      => function_exists('generateIdempotencyToken') ? generateIdempotencyToken() : bin2hex(random_bytes(16)),
        ];
    }
}

if (!function_exists('handleInstituteRegistrationSubmit')) {
    /**
     * Shared Institute Registration handler used identically by Public Website and Main Admin Panel.
     * Preserves inquiry review workflow — never auto-approves an institute.
     */
    function handleInstituteRegistrationSubmit(array $post, array $files, string $context = 'public'): array
    {
        $values = [
            'institute_name'       => trim((string)($post['institute_name'] ?? '')),
            'institute_type'       => trim((string)($post['institute_type'] ?? '')),
            'registration_no'      => trim((string)($post['registration_no'] ?? '')),
            'contact_person'       => trim((string)($post['contact_person'] ?? '')),
            'mobile'               => trim((string)($post['mobile'] ?? '')),
            'email'                => trim((string)($post['email'] ?? '')),
            'address'              => trim((string)($post['address'] ?? '')),
            'city'                 => trim((string)($post['city'] ?? '')),
            'state'                => trim((string)($post['state'] ?? '')),
            'pincode'              => trim((string)($post['pincode'] ?? '')),
            'website'              => trim((string)($post['website'] ?? '')),
            'message'              => trim((string)($post['message'] ?? '')),
            'requested_course_ids' => array_values(array_unique(array_filter(
                array_map('intval', is_array($post['requested_course_ids'] ?? null) ? $post['requested_course_ids'] : []),
                static fn(int $id): bool => $id > 0
            ))),
            'declaration_consent'  => !empty($post['declaration_consent']) ? '1' : '',
            'idempotency_key'      => trim((string)($post['idempotency_key'] ?? '')) ?: (function_exists('generateIdempotencyToken') ? generateIdempotencyToken() : ''),
        ];

        $csrfToken = (string)($post['csrf_token'] ?? '');
        if (!verifyCsrfToken($csrfToken)) {
            return [
                'success' => false,
                'code'    => 403,
                'message' => 'Your session expired. Please refresh the page and try again.',
                'values'  => $values,
                'errors'  => [],
            ];
        }

        if ($context === 'public' && trim((string)($post['website_hp'] ?? '')) !== '') {
            return [
                'success' => false,
                'code'    => 422,
                'message' => 'Unable to process this submission.',
                'values'  => $values,
                'errors'  => [],
            ];
        }

        if ($context === 'public' && function_exists('consumeRateLimit')) {
            $rl = consumeRateLimit('api_partner_inquiry', 50, 600, strtolower($values['email']), 10, false);
            if (!empty($rl['limited'])) {
                return [
                    'success'     => false,
                    'code'        => 429,
                    'retry_after' => max(1, (int)$rl['retry_after']),
                    'message'     => 'Too many applications submitted recently. Please wait a few minutes and try again.',
                    'values'      => $values,
                    'errors'      => [],
                ];
            }
        }

        $activeCoursesList = function_exists('getAllActiveCourses') ? getAllActiveCourses() : [];
        $validCourseLabels = [];
        foreach ($activeCoursesList as $co) {
            $cid = (int)($co['id'] ?? 0);
            if ($cid <= 0) {
                continue;
            }
            $cTitle = trim((string)($co['title'] ?? $co['name'] ?? ''));
            $cCode  = trim((string)($co['course_code'] ?? ''));
            $validCourseLabels[$cid] = $cTitle . ($cCode !== '' ? " ({$cCode})" : '');
        }
        $values['requested_course_ids'] = array_values(array_filter(
            $values['requested_course_ids'],
            static fn(int $id): bool => isset($validCourseLabels[$id])
        ));

        $earlyErrors = [];
        if ($context === 'public' && !empty($validCourseLabels) && empty($values['requested_course_ids'])) {
            $earlyErrors['requested_course_ids'] = 'Please select at least one course for authorization.';
        }

        $uploadRes = uploadProtectedPhoto('owner_photo', 'institute_owners', 2097152);
        if (empty($uploadRes['success'])) {
            $earlyErrors['owner_photo'] = (string)$uploadRes['error'];
        }
        $ownerPhoto = !empty($uploadRes['success']) ? $uploadRes['filename'] : null;

        if (!empty($earlyErrors)) {
            if ($ownerPhoto !== null) {
                safeUnlinkUpload('institute_owners', $ownerPhoto);
            }
            return [
                'success' => false,
                'code'    => 422,
                'message' => 'Please review and fix the highlighted fields below.',
                'values'  => $values,
                'errors'  => $earlyErrors,
            ];
        }

        $submitValues = $values;
        if (!empty($values['requested_course_ids'])) {
            $selectedLabels = array_map(
                static fn(int $id): string => $validCourseLabels[$id],
                $values['requested_course_ids']
            );
            $courseHeader = 'Requested Courses: ' . implode(', ', $selectedLabels);
            $mergedMsg    = $values['message'] !== ''
                ? ($courseHeader . "\n\n" . $values['message'])
                : $courseHeader;
            $submitValues['message'] = mb_substr($mergedMsg, 0, 2000);
        }

        $res = createInstituteInquiry($submitValues, $ownerPhoto);
        if (empty($res['success'])) {
            if ($ownerPhoto !== null) {
                safeUnlinkUpload('institute_owners', $ownerPhoto);
            }
            $errs = (array)($res['errors'] ?? []);
            if (isset($errs['consent_given']) && !isset($errs['declaration_consent'])) {
                $errs['declaration_consent'] = 'Please confirm the declaration before submitting your application.';
            }
            return [
                'success' => false,
                'code'    => (int)($res['code'] ?? 422),
                'message' => (string)($res['message'] ?? 'Unable to submit institute application.'),
                'values'  => $values,
                'errors'  => $errs,
            ];
        }

        if ($context === 'public' && function_exists('consumeRateLimit')) {
            consumeRateLimit('api_partner_inquiry', 50, 600, strtolower($values['email']), 10, true);
        }

        return [
            'success'        => true,
            'inquiry_id'     => (int)$res['inquiry_id'],
            'inquiry_no'     => (string)$res['inquiry_no'],
            'institute_name' => (string)$res['institute_name'],
            'contact_person' => $values['contact_person'],
            'institute_type' => $values['institute_type'],
            'values'         => $values,
            'errors'         => [],
        ];
    }
}

if (!function_exists('renderInstituteRegistrationForm')) {
    /**
     * Unified 4-Step Institute Registration Wizard — matching Student Registration wizard:
     *   1. Owner Details (Owner Photograph + Owner Name)
     *   2. Contact & Address
     *   3. Institute Details
     *   4. Review & Submit
     */
    function renderInstituteRegistrationForm(array $opts): string
    {
        $actionUrl   = (string)($opts['action_url'] ?? '');
        $csrfToken   = (string)($opts['csrf_token'] ?? ensureCsrfToken());
        $values      = array_merge(defaultInstituteFormValues(), (array)($opts['values'] ?? []));
        $errors      = (array)($opts['errors'] ?? []);
        $formError   = trim((string)($opts['form_error'] ?? ''));
        $context     = (string)($opts['context'] ?? 'public');
        $submitLabel = (string)($opts['submit_label'] ?? 'Submit Application');
        $types       = getSharedInstituteTypes();
        $courses     = function_exists('getAllActiveCourses') ? getAllActiveCourses() : [];
        $selectedIds = array_map('intval', is_array($values['requested_course_ids'] ?? null) ? $values['requested_course_ids'] : []);
        $courseReq   = ($context === 'public' && !empty($courses));
        $postFailed  = ($formError !== '' || !empty($errors));

        $fieldCls = static fn(string $key): string => 'acesd-input' . (!empty($errors[$key]) ? ' is-invalid' : '');
        $ariaInv  = static fn(string $key): string => !empty($errors[$key]) ? ' aria-invalid="true"' : '';
        $errHtml  = static function (string $key) use ($errors): string {
            if (empty($errors[$key])) {
                return '';
            }
            return '<p class="acesd-field-error" role="alert">' . e((string)$errors[$key]) . '</p>';
        };

        $formId = 'shared-institute-reg-form';
        $wizardSteps = [
            ['num' => 1, 'title' => 'Owner Details', 'short' => 'Owner'],
            ['num' => 2, 'title' => 'Contact & Address', 'short' => 'Contact'],
            ['num' => 3, 'title' => 'Institute Details', 'short' => 'Institute'],
            ['num' => 4, 'title' => 'Review & Submit', 'short' => 'Review'],
        ];

        ob_start();
        ?>
        <div class="acesd-reg-form-wrap">
            <?= renderRegistrationProgressBar([
                'form_id'       => $formId,
                'label'         => 'Form Completion',
                'complete_text' => 'All required information completed.',
                'sticky'        => true,
            ]) ?>

            <?= renderWizardStepper($wizardSteps, $formId, 1) ?>

            <?php if ($formError !== ''): ?>
                <div class="acesd-form-alert" role="alert">
                    <svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <span><?= e($formError) ?></span>
                </div>
            <?php endif; ?>

            <form
                id="<?= $formId ?>"
                method="POST"
                action="<?= e($actionUrl) ?>"
                enctype="multipart/form-data"
                class="acesd-reg-form"
                data-reg-form
                data-no-loading-guard="1"
                novalidate
            >
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>" />
                <input type="hidden" name="idempotency_key" value="<?= e((string)$values['idempotency_key']) ?>" />
                <input type="hidden" name="partner_apply_fallback" value="1" />
                <?php if ($context === 'public'): ?>
                    <div class="hidden" aria-hidden="true">
                        <label for="inst-website-hp">Website</label>
                        <input id="inst-website-hp" name="website_hp" type="text" tabindex="-1" autocomplete="off" />
                    </div>
                <?php endif; ?>

                <!-- STEP 1: Owner Details (Owner Photograph + Owner Info) -->
                <div class="acesd-wizard-step is-current" data-wizard-step="1" data-step-title="Owner Details">
                    <section class="acesd-form-section acesd-form-section--combined" aria-labelledby="inst-sec-owner">
                        <div class="acesd-section-head">
                            <div class="acesd-section-title-group">
                                <span class="acesd-section-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                                </span>
                                <h2 id="inst-sec-owner" class="acesd-section-title">Step 1 — Owner Details</h2>
                            </div>
                            <span class="acesd-section-req-note">Fields marked <span class="acesd-req-star">*</span> are required</span>
                        </div>

                        <div class="acesd-step1-photo-block">
                            <?= renderPhotoUploadComponent([
                                'input_name'      => 'owner_photo',
                                'remove_name'     => 'remove_owner_photo',
                                'id_prefix'       => 'inst_owner_photo',
                                'label'           => 'Institute Owner Photograph',
                                'sub_label'       => 'Take a live photo using your camera or choose a passport-size photo of the owner or director (JPG, PNG, or WEBP, max 2 MB).',
                                'is_owner'        => true,
                                'required'        => false,
                                'error'           => (string)($errors['owner_photo'] ?? ''),
                                'reselect_notice' => $postFailed,
                            ]) ?>
                        </div>

                        <div class="acesd-step1-divider">
                            <span class="acesd-step1-divider__label">Owner / Director Information</span>
                        </div>

                        <div class="acesd-form-grid acesd-form-grid--2">
                            <div class="acesd-field">
                                <label for="inst_contact" class="acesd-label">Owner / Director Full Name <span class="acesd-req-star">*</span></label>
                                <input
                                    id="inst_contact"
                                    name="contact_person"
                                    type="text"
                                    required
                                    minlength="2"
                                    maxlength="150"
                                    autocomplete="name"
                                    value="<?= e((string)$values['contact_person']) ?>"
                                    placeholder="e.g. Rajesh Verma"
                                    class="<?= $fieldCls('contact_person') ?>"<?= $ariaInv('contact_person') ?>
                                />
                                <?= $errHtml('contact_person') ?>
                            </div>
                        </div>

                        <p class="acesd-step-error" data-step-error role="alert"></p>

                        <div class="acesd-wizard-nav">
                            <?php if (!empty($opts['cancel_url'])): ?>
                                <a href="<?= e((string)$opts['cancel_url']) ?>" class="acesd-btn-secondary">Cancel</a>
                            <?php else: ?>
                                <span></span>
                            <?php endif; ?>
                            <button type="button" class="acesd-btn-submit" data-wizard-next>
                                <span>Next: Contact &amp; Address</span>
                                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"></path></svg>
                            </button>
                        </div>
                    </section>
                </div>

                <!-- STEP 2: Contact & Address -->
                <div class="acesd-wizard-step" data-wizard-step="2" data-step-title="Contact & Address">
                    <section class="acesd-form-section" aria-labelledby="inst-sec-contact">
                        <div class="acesd-section-head">
                            <div class="acesd-section-title-group">
                                <span class="acesd-section-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                                </span>
                                <h2 id="inst-sec-contact" class="acesd-section-title">Step 2 — Contact &amp; Address</h2>
                            </div>
                        </div>

                        <div class="acesd-form-grid acesd-form-grid--2">
                            <div class="acesd-field">
                                <label for="inst_mobile" class="acesd-label">Mobile Number <span class="acesd-req-star">*</span></label>
                                <input
                                    id="inst_mobile"
                                    name="mobile"
                                    type="tel"
                                    inputmode="numeric"
                                    required
                                    maxlength="15"
                                    autocomplete="tel"
                                    value="<?= e((string)$values['mobile']) ?>"
                                    placeholder="10-digit mobile number"
                                    class="<?= $fieldCls('mobile') ?>"<?= $ariaInv('mobile') ?>
                                />
                                <?= $errHtml('mobile') ?>
                            </div>

                            <div class="acesd-field">
                                <label for="inst_email" class="acesd-label">Email Address <span class="acesd-req-star">*</span></label>
                                <input
                                    id="inst_email"
                                    name="email"
                                    type="email"
                                    inputmode="email"
                                    required
                                    maxlength="191"
                                    autocomplete="email"
                                    value="<?= e((string)$values['email']) ?>"
                                    placeholder="director@institute.edu"
                                    class="<?= $fieldCls('email') ?>"<?= $ariaInv('email') ?>
                                />
                                <?= $errHtml('email') ?>
                            </div>
                        </div>

                        <div class="acesd-form-grid acesd-form-grid--3 mt-5 pt-5 border-t border-slate-200/80">
                            <div class="acesd-field acesd-col-span-full">
                                <label for="inst_address" class="acesd-label">Complete Address <span class="acesd-req-star">*</span></label>
                                <textarea
                                    id="inst_address"
                                    name="address"
                                    rows="2"
                                    required
                                    maxlength="2000"
                                    autocomplete="street-address"
                                    placeholder="Building, Street, Landmark"
                                    class="<?= $fieldCls('address') ?>"<?= $ariaInv('address') ?>
                                ><?= e((string)$values['address']) ?></textarea>
                                <?= $errHtml('address') ?>
                            </div>

                            <div class="acesd-field">
                                <label for="inst_city" class="acesd-label">City <span class="acesd-req-star">*</span></label>
                                <input
                                    id="inst_city"
                                    name="city"
                                    type="text"
                                    required
                                    maxlength="100"
                                    autocomplete="address-level2"
                                    value="<?= e((string)$values['city']) ?>"
                                    placeholder="City or town"
                                    class="<?= $fieldCls('city') ?>"<?= $ariaInv('city') ?>
                                />
                                <?= $errHtml('city') ?>
                            </div>

                            <div class="acesd-field">
                                <label for="inst_state" class="acesd-label">State <span class="acesd-req-star">*</span></label>
                                <input
                                    id="inst_state"
                                    name="state"
                                    type="text"
                                    required
                                    maxlength="100"
                                    autocomplete="address-level1"
                                    value="<?= e((string)$values['state']) ?>"
                                    placeholder="State"
                                    class="<?= $fieldCls('state') ?>"<?= $ariaInv('state') ?>
                                />
                                <?= $errHtml('state') ?>
                            </div>

                            <div class="acesd-field">
                                <label for="inst_pincode" class="acesd-label">PIN Code <span class="acesd-req-star">*</span></label>
                                <input
                                    id="inst_pincode"
                                    name="pincode"
                                    type="text"
                                    inputmode="numeric"
                                    required
                                    maxlength="6"
                                    pattern="\d{6}"
                                    autocomplete="postal-code"
                                    value="<?= e((string)$values['pincode']) ?>"
                                    placeholder="6-digit PIN code"
                                    class="<?= $fieldCls('pincode') ?>"<?= $ariaInv('pincode') ?>
                                />
                                <?= $errHtml('pincode') ?>
                            </div>

                            <div class="acesd-field acesd-col-span-full">
                                <label for="inst_msg" class="acesd-label">Additional Details / Infrastructure Notes <span class="acesd-opt-tag">(Optional)</span></label>
                                <textarea
                                    id="inst_msg"
                                    name="message"
                                    rows="2"
                                    maxlength="2000"
                                    placeholder="Lab capacity, trainer availability, or remarks..."
                                    class="<?= $fieldCls('message') ?>"
                                ><?= e((string)$values['message']) ?></textarea>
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
                    <section class="acesd-form-section" aria-labelledby="inst-sec-info">
                        <div class="acesd-section-head">
                            <div class="acesd-section-title-group">
                                <span class="acesd-section-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"></path><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"></path><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"></path></svg>
                                </span>
                                <h2 id="inst-sec-info" class="acesd-section-title">Step 3 — Institute Details</h2>
                            </div>
                        </div>

                        <div class="acesd-form-grid acesd-form-grid--2">
                            <div class="acesd-field">
                                <label for="inst_name" class="acesd-label">Institute Name <span class="acesd-req-star">*</span></label>
                                <input
                                    id="inst_name"
                                    name="institute_name"
                                    type="text"
                                    required
                                    minlength="3"
                                    maxlength="200"
                                    autocomplete="organization"
                                    value="<?= e((string)$values['institute_name']) ?>"
                                    placeholder="e.g. Apex Computer Education Centre"
                                    class="<?= $fieldCls('institute_name') ?>"<?= $ariaInv('institute_name') ?>
                                />
                                <?= $errHtml('institute_name') ?>
                            </div>

                            <div class="acesd-field">
                                <label for="inst_type" class="acesd-label">Institute Type <span class="acesd-req-star">*</span></label>
                                <select
                                    id="inst_type"
                                    name="institute_type"
                                    required
                                    class="<?= $fieldCls('institute_type') ?>"<?= $ariaInv('institute_type') ?>
                                >
                                    <option value="">Select institute type</option>
                                    <?php foreach ($types as $t): ?>
                                        <option value="<?= e($t) ?>" <?= $values['institute_type'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?= $errHtml('institute_type') ?>
                            </div>

                            <div class="acesd-field">
                                <label for="inst_reg_no" class="acesd-label">Registration / Trust / Society No. <span class="acesd-opt-tag">(Optional)</span></label>
                                <input
                                    id="inst_reg_no"
                                    name="registration_no"
                                    type="text"
                                    maxlength="100"
                                    value="<?= e((string)$values['registration_no']) ?>"
                                    placeholder="e.g. REG/2026/12345"
                                    class="<?= $fieldCls('registration_no') ?>"<?= $ariaInv('registration_no') ?>
                                />
                                <?= $errHtml('registration_no') ?>
                            </div>

                            <div class="acesd-field">
                                <label for="inst_website" class="acesd-label">Website URL <span class="acesd-opt-tag">(Optional)</span></label>
                                <input
                                    id="inst_website"
                                    name="website"
                                    type="url"
                                    maxlength="255"
                                    autocomplete="url"
                                    value="<?= e((string)$values['website']) ?>"
                                    placeholder="https://example.edu.in"
                                    class="<?= $fieldCls('website') ?>"<?= $ariaInv('website') ?>
                                />
                                <?= $errHtml('website') ?>
                            </div>

                            <?php if (!empty($courses)): ?>
                            <div class="acesd-field acesd-col-span-full" data-course-multiselect data-required="<?= $courseReq ? '1' : '0' ?>">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <label id="inst_courses_label" class="acesd-label">
                                        Courses for Authorization
                                        <?php if ($courseReq): ?><span class="acesd-req-star">*</span><?php endif; ?>
                                        <span class="acesd-opt-tag">(Select one or more)</span>
                                    </label>
                                    <span data-ms-count class="hidden rounded-full bg-[#1C5973]/10 px-2.5 py-0.5 text-[11px] font-semibold text-[#1C5973]"></span>
                                </div>

                                <div class="relative">
                                    <div
                                        role="combobox"
                                        tabindex="0"
                                        aria-haspopup="listbox"
                                        aria-expanded="false"
                                        aria-labelledby="inst_courses_label"
                                        aria-controls="inst_courses_panel"
                                        data-ms-trigger
                                        class="acesd-search-select__trigger<?= !empty($errors['requested_course_ids']) ? ' is-invalid' : '' ?>"
                                        style="min-height:46px;"
                                    >
                                        <div class="flex min-w-0 flex-1 flex-wrap items-center gap-1.5" data-ms-chips>
                                            <span data-ms-placeholder class="text-sm text-slate-400">Select one or more courses...</span>
                                        </div>
                                        <svg data-ms-chevron viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="size-4 shrink-0 text-slate-500 transition-transform duration-200">
                                            <path d="m6 9 6 6 6-6"></path>
                                        </svg>
                                    </div>

                                    <div
                                        id="inst_courses_panel"
                                        data-ms-panel
                                        class="hidden acesd-search-select__panel"
                                    >
                                        <div class="flex flex-wrap items-center gap-2 acesd-search-select__search-wrap">
                                            <input
                                                type="search"
                                                data-ms-search
                                                placeholder="Search courses by name or code..."
                                                aria-label="Search courses"
                                                autocomplete="off"
                                                class="acesd-search-select__search min-w-0 flex-1"
                                            />
                                            <div class="flex shrink-0 items-center gap-1.5">
                                                <button type="button" data-ms-select-all class="acesd-btn-secondary" style="min-height:36px;padding:0.3rem 0.65rem;font-size:0.75rem;">Select All</button>
                                                <button type="button" data-ms-clear class="acesd-btn-secondary" style="min-height:36px;padding:0.3rem 0.65rem;font-size:0.75rem;">Clear</button>
                                            </div>
                                        </div>

                                        <div class="acesd-search-select__list" role="listbox" aria-multiselectable="true" data-ms-list>
                                            <?php foreach ($courses as $co):
                                                $cid      = (int)$co['id'];
                                                $cTitle   = trim((string)($co['title'] ?? $co['name'] ?? ''));
                                                $cCode    = trim((string)($co['course_code'] ?? ''));
                                                $cDur     = trim((string)($co['duration'] ?? ''));
                                                $checked  = in_array($cid, $selectedIds, true);
                                                $chipText = $cTitle . ($cCode !== '' ? " ({$cCode})" : '');
                                            ?>
                                                <label
                                                    data-ms-option
                                                    data-ms-search-text="<?= e(strtolower($cTitle . ' ' . $cCode . ' ' . $cDur)) ?>"
                                                    data-ms-label="<?= e($chipText) ?>"
                                                    class="acesd-search-select__option cursor-pointer<?= $checked ? ' is-selected' : '' ?>"
                                                    style="justify-content:flex-start;"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        name="requested_course_ids[]"
                                                        value="<?= $cid ?>"
                                                        <?= $checked ? 'checked' : '' ?>
                                                        class="size-4 shrink-0 rounded accent-[#0B1F3A]"
                                                    />
                                                    <span class="min-w-0 flex-1">
                                                        <span class="block truncate text-sm font-semibold"><?= e($cTitle) ?></span>
                                                        <?php if ($cCode !== '' || $cDur !== ''): ?>
                                                            <span class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                                                                <?php if ($cCode !== ''): ?>
                                                                    <span class="acesd-search-select__code"><?= e($cCode) ?></span>
                                                                <?php endif; ?>
                                                                <?php if ($cDur !== ''): ?>
                                                                    <span><?= e($cDur) ?></span>
                                                                <?php endif; ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </span>
                                                </label>
                                            <?php endforeach; ?>
                                            <p data-ms-empty class="hidden px-3 py-5 text-center text-xs text-slate-500">
                                                No courses match your search.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <?= $errHtml('requested_course_ids') ?>
                            </div>
                            <?php endif; ?>
                        </div>

                        <p class="acesd-step-error" data-step-error role="alert"></p>

                        <div class="acesd-wizard-nav">
                            <button type="button" class="acesd-btn-secondary" data-wizard-prev>
                                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>
                                <span>Previous</span>
                            </button>
                            <button type="button" class="acesd-btn-submit" data-wizard-next>
                                <span>Next: Review &amp; Submit</span>
                                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"></path></svg>
                            </button>
                        </div>
                    </section>
                </div>

                <!-- STEP 4: Review & Submit -->
                <div class="acesd-wizard-step" data-wizard-step="4" data-step-title="Review & Submit">
                    <section class="acesd-form-section acesd-form-section--submit" aria-labelledby="inst-sec-review">
                        <div class="acesd-review-head">
                            <div>
                                <p class="acesd-review-eyebrow">Step 4 of 4</p>
                                <h2 id="inst-sec-review" class="acesd-review-title">Review Your Application</h2>
                                <p class="acesd-review-sub">Please verify all owner and institute details carefully before submitting.</p>
                            </div>
                        </div>

                        <div class="acesd-review-stack" data-review-summary>
                            <!-- Owner / Institute Summary Card -->
                            <div class="acesd-review-hero">
                                <div class="acesd-review-hero__avatar">
                                    <img class="acesd-review-photo hidden" data-rev-photo-img alt="Selected owner photograph" />
                                    <span class="acesd-review-photo-empty" data-rev-photo-empty>
                                        <svg viewBox="0 0 24 24" class="size-7" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="12" cy="8" r="4"></circle><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"></path></svg>
                                    </span>
                                </div>
                                <div class="acesd-review-hero__meta">
                                    <p class="acesd-review-hero__type">Institute Partner Application</p>
                                    <h3 class="acesd-review-hero__name" data-rev-hero-inst-name>Institute Name</h3>
                                    <p class="acesd-review-hero__sub">
                                        Owner: <strong data-rev-hero-owner-name>—</strong>
                                        <span class="mx-1.5 opacity-40" aria-hidden="true">&bull;</span>
                                        <span data-rev-photo-label>No photograph added</span>
                                    </p>
                                </div>
                            </div>

                            <!-- Owner Details Card -->
                            <div class="acesd-review-card">
                                <div class="acesd-review-card__head">
                                    <span class="acesd-review-card__titlewrap">
                                        <svg viewBox="0 0 24 24" class="size-4 text-[#1C5973]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                                        <h3>Owner Details</h3>
                                    </span>
                                    <button type="button" class="acesd-review-edit" data-wizard-goto="1">Edit</button>
                                </div>
                                <dl class="acesd-review-grid">
                                    <div class="is-wide"><dt>Owner / Director Full Name</dt><dd data-rev-field="contact_person">—</dd></div>
                                </dl>
                            </div>

                            <!-- Contact & Address Card -->
                            <div class="acesd-review-card">
                                <div class="acesd-review-card__head">
                                    <span class="acesd-review-card__titlewrap">
                                        <svg viewBox="0 0 24 24" class="size-4 text-[#1C5973]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                                        <h3>Contact &amp; Address</h3>
                                    </span>
                                    <button type="button" class="acesd-review-edit" data-wizard-goto="2">Edit</button>
                                </div>
                                <dl class="acesd-review-grid">
                                    <div><dt>Mobile Number</dt><dd data-rev-field="mobile">—</dd></div>
                                    <div><dt>Email Address</dt><dd data-rev-field="email">—</dd></div>
                                    <div><dt>PIN Code</dt><dd data-rev-field="pincode">—</dd></div>
                                    <div><dt>City</dt><dd data-rev-field="city">—</dd></div>
                                    <div><dt>State</dt><dd data-rev-field="state">—</dd></div>
                                    <div class="is-wide"><dt>Complete Address</dt><dd data-rev-field="address">—</dd></div>
                                    <div class="is-wide"><dt>Additional Notes</dt><dd data-rev-field="message">—</dd></div>
                                </dl>
                            </div>

                            <!-- Institute Details Card -->
                            <div class="acesd-review-card">
                                <div class="acesd-review-card__head">
                                    <span class="acesd-review-card__titlewrap">
                                        <svg viewBox="0 0 24 24" class="size-4 text-[#1C5973]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"></path><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"></path><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"></path></svg>
                                        <h3>Institute Details</h3>
                                    </span>
                                    <button type="button" class="acesd-review-edit" data-wizard-goto="3">Edit</button>
                                </div>
                                <dl class="acesd-review-grid">
                                    <div><dt>Institute Name</dt><dd data-rev-field="institute_name">—</dd></div>
                                    <div><dt>Institute Type</dt><dd data-rev-field="institute_type">—</dd></div>
                                    <div><dt>Reg. / Trust No.</dt><dd data-rev-field="registration_no">—</dd></div>
                                    <div><dt>Website</dt><dd data-rev-field="website">—</dd></div>
                                    <?php if (!empty($courses)): ?>
                                        <div class="is-wide"><dt>Requested Courses</dt><dd data-rev-courses>—</dd></div>
                                    <?php endif; ?>
                                </dl>
                            </div>
                        </div>

                        <!-- Separate Declaration Card -->
                        <div class="acesd-declaration-card<?= !empty($errors['declaration_consent']) ? ' is-invalid' : '' ?>" data-declaration-box>
                            <div class="acesd-declaration-card__head">
                                <svg viewBox="0 0 24 24" class="size-4 text-[#0B1F3A]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><path d="m9 12 2 2 4-4"></path></svg>
                                <span>Applicant Declaration</span>
                            </div>
                            <label class="acesd-consent-label" for="inst_declaration_consent">
                                <input
                                    id="inst_declaration_consent"
                                    type="checkbox"
                                    name="declaration_consent"
                                    value="1"
                                    required
                                    aria-describedby="inst_declaration_err"
                                    <?= !empty($errors['declaration_consent']) ? 'aria-invalid="true"' : '' ?>
                                    <?= !empty($values['declaration_consent']) ? 'checked' : '' ?>
                                />
                                <span>I confirm that the information provided above is true and accurate to the best of my knowledge. <span class="acesd-req-star">*</span></span>
                            </label>
                            <p id="inst_declaration_err" class="acesd-declaration-error<?= empty($errors['declaration_consent']) ? ' hidden' : '' ?>" data-declaration-error role="alert" aria-live="assertive">
                                <svg viewBox="0 0 24 24" class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                                <span data-declaration-error-text><?= !empty($errors['declaration_consent']) ? e((string)$errors['declaration_consent']) : 'Please confirm the declaration before submitting your application.' ?></span>
                            </p>
                        </div>

                        <p class="acesd-step-error" data-step-error role="alert"></p>

                        <div class="acesd-wizard-nav">
                            <button type="button" class="acesd-btn-secondary" data-wizard-prev>
                                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>
                                <span>Previous</span>
                            </button>
                            <div class="flex flex-wrap items-center gap-2.5 w-full sm:w-auto justify-end">
                                <button type="reset" class="acesd-btn-secondary">Reset Form</button>
                                <button
                                    type="submit"
                                    class="acesd-btn-submit js-reg-submit"
                                    data-loading-text="Submitting..."
                                >
                                    <span><?= e($submitLabel) ?></span>
                                </button>
                            </div>
                        </div>
                    </section>
                </div>
            </form>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}
