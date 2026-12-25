<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

require_once __DIR__ . '/photo_upload.php';
require_once __DIR__ . '/registration_progress.php';
require_once __DIR__ . '/wizard_ui.php';

if (!function_exists('defaultStudentRegValues')) {
    /**
     * Default form values for Student Registration.
     * $centreId = '' (unselected), '0' (Direct Registration — ACESD), or positive int (Authorized Institute).
     */
    function defaultStudentRegValues(int|string $centreId = '', int $courseId = 0): array
    {
        $cVal = ($centreId === '' || $centreId === null) ? '' : (string)$centreId;
        return [
            'centre_id'           => $cVal,
            'course_id'           => $courseId,
            'full_name'           => '',
            'email'               => '',
            'mobile'              => '',
            'date_of_birth'       => '',
            'gender'              => '',
            'address'             => '',
            'city'                => '',
            'state'               => '',
            'pincode'             => '',
            'declaration_consent' => '',
            'idempotency_key'     => function_exists('generateIdempotencyToken') ? generateIdempotencyToken() : bin2hex(random_bytes(16)),
        ];
    }
}

if (!function_exists('getStudentRegInstitutesAndCourses')) {
    /**
     * Loads eligible Authorized Training Institutes + course map.
     * Key '0' holds all active published courses for Direct Registration — ACESD.
     */
    function getStudentRegInstitutesAndCourses(int $lockedCentreId = 0): array
    {
        $institutes = [];
        $courseMap  = [];

        $formatCourse = static fn(array $co): array => [
            'id'          => (int)$co['id'],
            'title'       => (string)($co['title'] ?? $co['name'] ?? ''),
            'course_code' => (string)($co['course_code'] ?? ''),
            'duration'    => (string)($co['duration'] ?? ''),
        ];

        if ($lockedCentreId > 0) {
            $c = getCentreById($lockedCentreId);
            if ($c) {
                $institutes[] = $c;
                $courseMap[(string)$lockedCentreId] = array_map(
                    $formatCourse,
                    getInstituteAuthorizedCourses($lockedCentreId, true)
                );
            }
            return ['institutes' => $institutes, 'course_map' => $courseMap];
        }

        // Direct ACESD Registration courses (all active published courses)
        $allActive = function_exists('getAllActiveCourses') ? getAllActiveCourses() : [];
        $courseMap['0'] = array_map($formatCourse, $allActive);

        $institutes = listPublicAuthorisedInstitutes([]);
        foreach ($institutes as $inst) {
            $cid = (int)$inst['id'];
            $courseMap[(string)$cid] = array_map(
                $formatCourse,
                getInstituteAuthorizedCourses($cid, true)
            );
        }

        return ['institutes' => $institutes, 'course_map' => $courseMap];
    }
}

if (!function_exists('handleStudentRegistrationSubmit')) {
    /**
     * Shared Student Registration handler across Public Website, Main Admin Panel, and Institute Portal.
     *
     * Security:
     * - NEVER trusts browser-submitted centre_code or registration_source
     * - For 'institute' context, strictly forces centre_id from authenticated session
     * - For 'public' & 'admin' contexts, '0' = Direct Registration — ACESD (routed to Main Admin);
     *   positive int must match an active Authorized Training Institute
     * - Allows shared parent/guardian email & mobile numbers (siblings)
     */
    function handleStudentRegistrationSubmit(
        array $post,
        array $files,
        string $context = 'public',
        int $sessionCentreId = 0,
        int $sessionInstAccountId = 0
    ): array {
        $rawCentreId = $context === 'institute'
            ? (string)$sessionCentreId
            : trim((string)($post['centre_id'] ?? ''));

        $centreId = ($rawCentreId !== '' && ctype_digit($rawCentreId)) ? (int)$rawCentreId : -1;
        $courseId = (int)($post['course_id'] ?? 0);

        $values = [
            'centre_id'           => $context === 'institute' ? (string)$sessionCentreId : $rawCentreId,
            'course_id'           => $courseId,
            'full_name'           => trim((string)($post['full_name'] ?? '')),
            'email'               => strtolower(trim((string)($post['email'] ?? ''))),
            'mobile'              => trim((string)($post['mobile'] ?? '')),
            'date_of_birth'       => trim((string)($post['date_of_birth'] ?? '')),
            'gender'              => trim((string)($post['gender'] ?? '')),
            'address'             => trim((string)($post['address'] ?? '')),
            'city'                => trim((string)($post['city'] ?? '')),
            'state'               => trim((string)($post['state'] ?? '')),
            'pincode'             => trim((string)($post['pincode'] ?? '')),
            'declaration_consent' => !empty($post['declaration_consent']) ? '1' : '',
            'idempotency_key'     => trim((string)($post['idempotency_key'] ?? '')) ?: (function_exists('generateIdempotencyToken') ? generateIdempotencyToken() : ''),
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
            $rlInq = consumeRateLimit('api_stu_inquiry', 100, 300, $values['email'], 12, false);
            if (!empty($rlInq['limited'])) {
                return [
                    'success'     => false,
                    'code'        => 429,
                    'retry_after' => max(1, (int)$rlInq['retry_after']),
                    'message'     => 'Too many registration submissions. Please wait a few minutes and try again.',
                    'values'      => $values,
                    'errors'      => [],
                ];
            }
        }

        $errors = [];
        $centre = null;
        $isDirectAcesd = false;

        if ($context === 'institute') {
            $centre = $sessionCentreId > 0 ? getCentreById($sessionCentreId) : null;
            if (
                !$centre
                || ($centre['centre_type'] ?? '') !== 'authorised_centre'
                || ($centre['auth_status'] ?? 'active') !== 'active'
                || (int)($centre['status'] ?? 0) !== 1
            ) {
                $errors['centre_id'] = 'Your training institute authorization is not currently active.';
            }
        } elseif ($rawCentreId === '' || $centreId < 0) {
            $errors['centre_id'] = 'Please choose Direct Registration — ACESD or select an authorized institute.';
        } elseif ($centreId === 0) {
            // Direct Registration — ACESD (Main Admin approval workflow)
            $isDirectAcesd = true;
        } else {
            $centre = getCentreById($centreId);
            if (
                !$centre
                || ($centre['centre_type'] ?? '') !== 'authorised_centre'
                || ($centre['auth_status'] ?? 'active') !== 'active'
                || (int)($centre['status'] ?? 0) !== 1
            ) {
                $errors['centre_id'] = 'The selected institute is not active. Please choose another institute or Direct Registration — ACESD.';
            }
        }

        $targetCourse = $courseId > 0 ? getActiveCourseBySlugOrId('', $courseId) : null;
        if (!$targetCourse) {
            $errors['course_id'] = 'Please select a course.';
        } elseif (!$isDirectAcesd && $centreId > 0 && empty($errors['centre_id']) && !isCourseAuthorizedForInstitute($centreId, $courseId)) {
            $errors['course_id'] = 'The selected course is not available at the chosen institute.';
        }

        if ($values['full_name'] === '' || mb_strlen($values['full_name']) < 2) {
            $errors['full_name'] = 'Please enter the student’s full name (at least 2 characters).';
        }
        if ($values['email'] === '' || !validateEmail($values['email']) || mb_strlen($values['email']) > 191) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        $normMobile = (string)preg_replace('/[^0-9]/', '', $values['mobile']);
        if (strlen($normMobile) === 12 && str_starts_with($normMobile, '91')) {
            $normMobile = substr($normMobile, 2);
        } elseif (strlen($normMobile) === 11 && str_starts_with($normMobile, '0')) {
            $normMobile = substr($normMobile, 1);
        }
        if (!validatePhone($normMobile)) {
            $errors['mobile'] = 'Please enter a valid 10-digit mobile number.';
        }

        if ($values['date_of_birth'] === '' || !isValidDate($values['date_of_birth'])) {
            $errors['date_of_birth'] = 'Please select a valid date of birth.';
        } elseif ($values['date_of_birth'] > date('Y-m-d')) {
            $errors['date_of_birth'] = 'Date of birth cannot be in the future.';
        }

        if (!in_array($values['gender'], ['Male', 'Female', 'Other'], true)) {
            $errors['gender'] = 'Please select gender.';
        }
        if ($values['address'] === '') {
            $errors['address'] = 'Please enter the complete address.';
        }
        if ($values['city'] === '') {
            $errors['city'] = 'Please enter the city.';
        }
        if ($values['state'] === '') {
            $errors['state'] = 'Please enter the state.';
        }
        if (!preg_match('/^\d{6}$/', $values['pincode'])) {
            $errors['pincode'] = 'Please enter a valid 6-digit PIN code.';
        }
        if (empty($values['declaration_consent'])) {
            $errors['declaration_consent'] = 'Please confirm the declaration before submitting your application.';
        }

        $photoFile = null;
        if (empty($errors)) {
            $uploadRes = uploadProtectedPhoto('profile_photo', 'students', 2097152);
            if (empty($uploadRes['success'])) {
                $errors['profile_photo'] = (string)$uploadRes['error'];
            } else {
                $photoFile = $uploadRes['filename'];
            }
        }

        if (!empty($errors)) {
            if ($photoFile !== null) {
                safeUnlinkUpload('students', $photoFile);
            }
            return [
                'success' => false,
                'code'    => 422,
                'message' => 'Please review and fix the highlighted fields below.',
                'values'  => $values,
                'errors'  => $errors,
            ];
        }

        if ($context === 'public' && function_exists('consumeRateLimit')) {
            consumeRateLimit('api_stu_inquiry', 100, 300, $values['email'], 12, true);
        }

        // Server-derived registration source — NEVER trust browser input
        $regSource = $context === 'institute' ? 'institute' : 'self';
        $res = createInquiry([
            'full_name'                 => $values['full_name'],
            'email'                     => $values['email'],
            'mobile'                    => $normMobile,
            'date_of_birth'             => $values['date_of_birth'],
            'gender'                    => $values['gender'],
            'address'                   => $values['address'],
            'city'                      => $values['city'],
            'state'                     => $values['state'],
            'pincode'                   => $values['pincode'],
            'centre_id'                 => $isDirectAcesd ? 0 : $centreId,
            'registration_source'       => $regSource,
            'submitted_by_institute_id' => $context === 'institute' ? $sessionInstAccountId : 0,
            'idempotency_key'           => $values['idempotency_key'],
            'course_ids'                => [$courseId],
        ], $photoFile);

        if (empty($res['success'])) {
            if ($photoFile !== null) {
                safeUnlinkUpload('students', $photoFile);
            }
            return [
                'success' => false,
                'code'    => (int)($res['code'] ?? 422),
                'message' => (string)($res['message'] ?? 'Unable to submit registration. Please try again.'),
                'values'  => $values,
                'errors'  => [],
            ];
        }

        $centreLabel = $isDirectAcesd
            ? 'Direct Registration — ACESD'
            : ($centre ? ($centre['centre_name'] . ' (' . ($centre['centre_code'] ?? '') . ')') : 'ACESD');

        return [
            'success'             => true,
            'application_no'      => (string)$res['application_no'],
            'inquiry_id'          => (int)$res['inquiry_id'],
            'full_name'           => (string)$res['full_name'],
            'course_id'           => $courseId,
            'course_title'        => (string)($targetCourse['title'] ?? ''),
            'centre_id'           => $isDirectAcesd ? 0 : $centreId,
            'centre_label'        => $centreLabel,
            'is_direct'           => $isDirectAcesd,
            'registration_source' => $regSource,
            'photo_filename'      => $photoFile,
            'duplicate_warning'   => (string)($res['duplicate_warning'] ?? ''),
            'values'              => $values,
            'errors'              => [],
        ];
    }
}

if (!function_exists('renderStudentRegistrationForm')) {
    /**
     * Unified 4-Step Student Registration Wizard — identical design system across
     * Public Website, Main Admin Panel, and Institute Portal.
     *
     * Steps:
     *   1. Personal Details (Student Photograph + Personal Info)
     *   2. Contact & Address
     *   3. Institute & Course
     *   4. Review & Submit
     */
    function renderStudentRegistrationForm(array $opts): string
    {
        $actionUrl      = (string)($opts['action_url'] ?? '');
        $csrfToken      = (string)($opts['csrf_token'] ?? ensureCsrfToken());
        $context        = (string)($opts['context'] ?? 'public'); // 'public' | 'admin' | 'institute'
        $lockedCentreId = $context === 'institute' ? (int)($opts['session_centre_id'] ?? 0) : 0;
        $values         = array_merge(defaultStudentRegValues($lockedCentreId > 0 ? $lockedCentreId : '', 0), (array)($opts['values'] ?? []));
        if ($lockedCentreId > 0) {
            $values['centre_id'] = (string)$lockedCentreId;
        }
        $errors      = (array)($opts['errors'] ?? []);
        $formError   = trim((string)($opts['form_error'] ?? ''));
        $submitLabel = (string)($opts['submit_label'] ?? 'Submit Registration');
        $disabled    = !empty($opts['disabled']);
        $postFailed  = ($formError !== '' || !empty($errors));

        $data       = getStudentRegInstitutesAndCourses($lockedCentreId);
        $institutes = $data['institutes'];
        $courseMap  = $data['course_map'];

        $selectedCentreStr = trim((string)($values['centre_id'] ?? ''));
        $selectedCentreInt = ($selectedCentreStr !== '' && ctype_digit($selectedCentreStr)) ? (int)$selectedCentreStr : -1;
        $initialCourses    = $selectedCentreInt >= 0 ? ($courseMap[(string)$selectedCentreInt] ?? []) : [];

        $selectedInstObj = null;
        if ($selectedCentreInt > 0) {
            foreach ($institutes as $inst) {
                if ((int)$inst['id'] === $selectedCentreInt) {
                    $selectedInstObj = $inst;
                    break;
                }
            }
        }

        $fieldCls = static fn(string $key): string => 'acesd-input' . (!empty($errors[$key]) ? ' is-invalid' : '');
        $ariaInv  = static fn(string $key): string => !empty($errors[$key]) ? ' aria-invalid="true"' : '';
        $errHtml  = static function (string $key) use ($errors): string {
            if (empty($errors[$key])) {
                return '';
            }
            return '<p class="acesd-field-error" role="alert">' . e((string)$errors[$key]) . '</p>';
        };

        $lockedInstitute = $lockedCentreId > 0 && !empty($institutes) ? $institutes[0] : null;

        $pickerInstitutes = array_map(static fn(array $inst): array => [
            'id'          => (int)$inst['id'],
            'centre_code' => (string)($inst['centre_code'] ?? ''),
            'centre_name' => (string)($inst['centre_name'] ?? ''),
            'city'        => (string)($inst['city'] ?? ''),
            'state'       => (string)($inst['state'] ?? ''),
        ], $institutes);

        $formId = 'shared-student-reg-form';
        $wizardSteps = [
            ['num' => 1, 'title' => 'Personal Details', 'short' => 'Personal'],
            ['num' => 2, 'title' => 'Contact & Address', 'short' => 'Contact'],
            ['num' => 3, 'title' => 'Institute & Course', 'short' => 'Institute'],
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
                <?php if ($context === 'public'): ?>
                    <div class="hidden" aria-hidden="true">
                        <label for="stu-website-hp">Website</label>
                        <input id="stu-website-hp" name="website_hp" type="text" tabindex="-1" autocomplete="off" />
                    </div>
                <?php endif; ?>

                <!-- STEP 1: Personal Details (Student Photograph + Personal Info) -->
                <div class="acesd-wizard-step is-current" data-wizard-step="1" data-step-title="Personal Details">
                    <section class="acesd-form-section acesd-form-section--combined" aria-labelledby="stu-sec-personal">
                        <div class="acesd-section-head">
                            <div class="acesd-section-title-group">
                                <span class="acesd-section-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                                </span>
                                <h2 id="stu-sec-personal" class="acesd-section-title">Step 1 — Personal Details</h2>
                            </div>
                            <span class="acesd-section-req-note">Fields marked <span class="acesd-req-star">*</span> are required</span>
                        </div>

                        <div class="acesd-step1-photo-block">
                            <?= renderPhotoUploadComponent([
                                'input_name'      => 'profile_photo',
                                'id_prefix'       => 'stu_profile_photo',
                                'label'           => 'Student Photograph',
                                'sub_label'       => 'Take a clear front-facing photo using your camera or choose a passport-size image (JPG, PNG, or WEBP, max 2 MB).',
                                'is_owner'        => false,
                                'required'        => false,
                                'error'           => (string)($errors['profile_photo'] ?? ''),
                                'reselect_notice' => $postFailed,
                            ]) ?>
                        </div>

                        <div class="acesd-step1-divider">
                            <span class="acesd-step1-divider__label">Basic Personal Information</span>
                        </div>

                        <div class="acesd-form-grid acesd-form-grid--3">
                            <div class="acesd-field">
                                <label for="stu_full_name" class="acesd-label">Full Name <span class="acesd-req-star">*</span></label>
                                <input
                                    id="stu_full_name"
                                    name="full_name"
                                    type="text"
                                    required
                                    minlength="2"
                                    maxlength="255"
                                    autocomplete="name"
                                    value="<?= e((string)$values['full_name']) ?>"
                                    placeholder="e.g. Aarav Sharma"
                                    class="<?= $fieldCls('full_name') ?>"<?= $ariaInv('full_name') ?>
                                />
                                <?= $errHtml('full_name') ?>
                            </div>

                            <div class="acesd-field">
                                <label for="stu_dob" class="acesd-label">Date of Birth <span class="acesd-req-star">*</span></label>
                                <input
                                    id="stu_dob"
                                    name="date_of_birth"
                                    type="date"
                                    required
                                    max="<?= e(date('Y-m-d')) ?>"
                                    autocomplete="bday"
                                    value="<?= e((string)$values['date_of_birth']) ?>"
                                    class="<?= $fieldCls('date_of_birth') ?>"<?= $ariaInv('date_of_birth') ?>
                                />
                                <?= $errHtml('date_of_birth') ?>
                            </div>

                            <div class="acesd-field">
                                <label for="stu_gender" class="acesd-label">Gender <span class="acesd-req-star">*</span></label>
                                <select
                                    id="stu_gender"
                                    name="gender"
                                    required
                                    class="<?= $fieldCls('gender') ?>"<?= $ariaInv('gender') ?>
                                >
                                    <option value="">Select gender</option>
                                    <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                                        <option value="<?= e($g) ?>" <?= $values['gender'] === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?= $errHtml('gender') ?>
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
                    <section class="acesd-form-section" aria-labelledby="stu-sec-contact">
                        <div class="acesd-section-head">
                            <div class="acesd-section-title-group">
                                <span class="acesd-section-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                                </span>
                                <h2 id="stu-sec-contact" class="acesd-section-title">Step 2 — Contact &amp; Address</h2>
                            </div>
                        </div>

                        <div class="acesd-form-grid acesd-form-grid--2">
                            <div class="acesd-field">
                                <label for="stu_mobile" class="acesd-label">Mobile Number <span class="acesd-req-star">*</span></label>
                                <input
                                    id="stu_mobile"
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
                                <p class="acesd-field-hint">Parents or guardians may use the same mobile number for siblings.</p>
                                <?= $errHtml('mobile') ?>
                            </div>

                            <div class="acesd-field">
                                <label for="stu_email" class="acesd-label">Email Address <span class="acesd-req-star">*</span></label>
                                <input
                                    id="stu_email"
                                    name="email"
                                    type="email"
                                    inputmode="email"
                                    required
                                    maxlength="191"
                                    autocomplete="email"
                                    value="<?= e((string)$values['email']) ?>"
                                    placeholder="e.g. name@example.com"
                                    class="<?= $fieldCls('email') ?>"<?= $ariaInv('email') ?>
                                />
                                <p class="acesd-field-hint">Parents or guardians may use the same email address for siblings.</p>
                                <?= $errHtml('email') ?>
                            </div>
                        </div>

                        <div class="acesd-form-grid acesd-form-grid--3 mt-5 pt-5 border-t border-slate-200/80">
                            <div class="acesd-field acesd-col-span-full">
                                <label for="stu_address" class="acesd-label">Complete Address <span class="acesd-req-star">*</span></label>
                                <textarea
                                    id="stu_address"
                                    name="address"
                                    rows="2"
                                    required
                                    maxlength="500"
                                    autocomplete="street-address"
                                    placeholder="House No., Street, Area, Landmark"
                                    class="<?= $fieldCls('address') ?>"<?= $ariaInv('address') ?>
                                ><?= e((string)$values['address']) ?></textarea>
                                <?= $errHtml('address') ?>
                            </div>

                            <div class="acesd-field">
                                <label for="stu_city" class="acesd-label">City <span class="acesd-req-star">*</span></label>
                                <input
                                    id="stu_city"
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
                                <label for="stu_state" class="acesd-label">State <span class="acesd-req-star">*</span></label>
                                <input
                                    id="stu_state"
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
                                <label for="stu_pincode" class="acesd-label">PIN Code <span class="acesd-req-star">*</span></label>
                                <input
                                    id="stu_pincode"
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
                        </div>

                        <p class="acesd-step-error" data-step-error role="alert"></p>

                        <div class="acesd-wizard-nav">
                            <button type="button" class="acesd-btn-secondary" data-wizard-prev>
                                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>
                                <span>Previous</span>
                            </button>
                            <button type="button" class="acesd-btn-submit" data-wizard-next>
                                <span>Next: Institute &amp; Course</span>
                                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"></path></svg>
                            </button>
                        </div>
                    </section>
                </div>

                <!-- STEP 3: Institute & Course -->
                <div class="acesd-wizard-step" data-wizard-step="3" data-step-title="Institute & Course">
                    <section class="acesd-form-section" aria-labelledby="stu-sec-course">
                        <div class="acesd-section-head">
                            <div class="acesd-section-title-group">
                                <span class="acesd-section-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path></svg>
                                </span>
                                <h2 id="stu-sec-course" class="acesd-section-title">Step 3 — Institute &amp; Course</h2>
                            </div>
                        </div>

                        <div class="acesd-form-grid acesd-form-grid--2">
                            <div class="acesd-field">
                                <label for="<?= $lockedInstitute ? 'stu_centre_locked' : 'stu_centre_trigger' ?>" class="acesd-label">
                                    Select Institute <span class="acesd-req-star">*</span>
                                </label>

                                <?php if ($lockedInstitute): ?>
                                    <input type="hidden" id="stu_centre_id" name="centre_id" value="<?= (int)$lockedInstitute['id'] ?>" data-progress-track-hidden="1" data-progress-required="1" />
                                    <div id="stu_centre_locked" class="acesd-input flex items-center justify-between gap-2 font-semibold" style="cursor:default;">
                                        <span class="truncate"><?= e((string)$lockedInstitute['centre_name']) ?></span>
                                        <span class="acesd-search-select__code"><?= e((string)($lockedInstitute['centre_code'] ?? '')) ?></span>
                                    </div>
                                <?php else: ?>
                                    <input
                                        type="hidden"
                                        id="stu_centre_id"
                                        name="centre_id"
                                        value="<?= e($selectedCentreStr) ?>"
                                        required
                                        data-progress-track-hidden="1"
                                        data-progress-required="1"
                                    />

                                    <div class="acesd-search-select" data-institute-picker>
                                        <button
                                            type="button"
                                            id="stu_centre_trigger"
                                            class="acesd-search-select__trigger<?= !empty($errors['centre_id']) ? ' is-invalid' : '' ?>"
                                            aria-haspopup="listbox"
                                            aria-expanded="false"
                                            aria-controls="stu_centre_listbox"
                                            data-inst-trigger
                                        >
                                            <span class="truncate font-medium" data-inst-trigger-label>
                                                <?php if ($selectedCentreInt === 0): ?>
                                                    Direct Registration — ACESD
                                                <?php elseif ($selectedInstObj): ?>
                                                    <?= e((string)$selectedInstObj['centre_name']) ?><?= !empty($selectedInstObj['city']) ? ' — ' . e((string)$selectedInstObj['city']) : '' ?>
                                                <?php else: ?>
                                                    -- Select Direct Registration or an Institute --
                                                <?php endif; ?>
                                            </span>
                                            <span class="flex items-center gap-2 shrink-0">
                                                <span
                                                    data-inst-trigger-code
                                                    class="acesd-search-select__code<?= $selectedCentreInt === 0 ? ' is-direct' : ($selectedInstObj ? '' : ' hidden') ?>"
                                                ><?= $selectedCentreInt === 0 ? 'DIRECT' : ($selectedInstObj ? e((string)($selectedInstObj['centre_code'] ?? '')) : '') ?></span>
                                                <svg viewBox="0 0 24 24" class="size-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
                                            </span>
                                        </button>

                                        <div class="acesd-search-select__panel hidden" data-inst-panel>
                                            <div class="acesd-search-select__search-wrap">
                                                <input
                                                    type="search"
                                                    class="acesd-search-select__search"
                                                    placeholder="Search institute name, city, or centre code..."
                                                    aria-label="Search institutes"
                                                    autocomplete="off"
                                                    data-inst-search
                                                />
                                            </div>
                                            <div id="stu_centre_listbox" class="acesd-search-select__list" role="listbox">
                                                <button
                                                    type="button"
                                                    role="option"
                                                    data-inst-option
                                                    data-value="0"
                                                    data-search="direct registration acesd main admin headquarters"
                                                    aria-selected="<?= $selectedCentreInt === 0 ? 'true' : 'false' ?>"
                                                    class="acesd-search-select__option<?= $selectedCentreInt === 0 ? ' is-selected' : '' ?>"
                                                >
                                                    <span class="min-w-0">
                                                        <span class="block text-sm font-bold">Direct Registration — ACESD</span>
                                                        <span class="block text-xs text-slate-500">Reviewed directly by ACESD Main Admin</span>
                                                    </span>
                                                    <span class="acesd-search-select__code is-direct">DIRECT</span>
                                                </button>

                                                <?php foreach ($institutes as $inst):
                                                    $iid  = (int)$inst['id'];
                                                    $code = (string)($inst['centre_code'] ?? '');
                                                    $name = (string)($inst['centre_name'] ?? '');
                                                    $city = (string)($inst['city'] ?? '');
                                                    $st   = (string)($inst['state'] ?? '');
                                                    $isSel = ($selectedCentreInt === $iid);
                                                ?>
                                                    <button
                                                        type="button"
                                                        role="option"
                                                        data-inst-option
                                                        data-value="<?= $iid ?>"
                                                        data-search="<?= e(strtolower($name . ' ' . $code . ' ' . $city . ' ' . $st)) ?>"
                                                        aria-selected="<?= $isSel ? 'true' : 'false' ?>"
                                                        class="acesd-search-select__option<?= $isSel ? ' is-selected' : '' ?>"
                                                    >
                                                        <span class="min-w-0">
                                                            <span class="block truncate text-sm font-semibold"><?= e($name) ?></span>
                                                            <?php if ($city !== '' || $st !== ''): ?>
                                                                <span class="block truncate text-xs text-slate-500"><?= e(implode(', ', array_filter([$city, $st]))) ?></span>
                                                            <?php endif; ?>
                                                        </span>
                                                        <?php if ($code !== ''): ?>
                                                            <span class="acesd-search-select__code"><?= e($code) ?></span>
                                                        <?php endif; ?>
                                                    </button>
                                                <?php endforeach; ?>

                                                <p class="hidden px-3 py-4 text-center text-xs text-slate-500" data-inst-empty>
                                                    No institutes matched your search.
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <?= $errHtml('centre_id') ?>
                            </div>

                            <div class="acesd-field">
                                <label for="stu_course_id" class="acesd-label">Select Course <span class="acesd-req-star">*</span></label>
                                <select
                                    id="stu_course_id"
                                    name="course_id"
                                    required
                                    class="<?= $fieldCls('course_id') ?>"<?= $ariaInv('course_id') ?>
                                >
                                    <?php if ($selectedCentreInt < 0): ?>
                                        <option value="">-- Select Institute or Direct Registration First --</option>
                                    <?php elseif (empty($initialCourses)): ?>
                                        <option value="">No courses available for this selection</option>
                                    <?php else: ?>
                                        <option value="">-- Select Course --</option>
                                        <?php foreach ($initialCourses as $co): ?>
                                            <option value="<?= (int)$co['id'] ?>" <?= (int)$values['course_id'] === (int)$co['id'] ? 'selected' : '' ?>>
                                                <?= e((string)$co['title']) ?><?= !empty($co['course_code']) ? ' (' . e((string)$co['course_code']) . ')' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                                <?= $errHtml('course_id') ?>
                            </div>

                            <?php if (!$lockedInstitute): ?>
                            <div id="stu-centre-code-display" class="acesd-field<?= $selectedInstObj ? '' : ' hidden' ?>">
                                <span class="acesd-label">Institute Centre Code</span>
                                <div class="acesd-input flex items-center gap-2 font-mono font-bold" style="cursor:default;background:#f1f5f9;">
                                    <svg viewBox="0 0 24 24" class="size-4 text-[#1C5973] shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"></rect><path d="M7 9h10"></path><path d="M7 13h6"></path></svg>
                                    <span id="stu-centre-code-value"><?= $selectedInstObj ? e((string)($selectedInstObj['centre_code'] ?? '')) : '' ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>

                        <?php if (!$lockedInstitute): ?>
                            <div
                                id="stu-routing-explanation"
                                class="acesd-routing-info<?= $selectedCentreInt === 0 ? ' is-direct' : ($selectedInstObj ? '' : ' hidden') ?>"
                                role="status"
                                aria-live="polite"
                            >
                                <svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                                <span id="stu-routing-text">
                                    <?php if ($selectedCentreInt === 0): ?>
                                        Your application will be submitted directly to the ACESD Main Admin team for review and enrollment.
                                    <?php elseif ($selectedInstObj): ?>
                                        Your application will be sent to <?= e((string)$selectedInstObj['centre_name']) ?> (<?= e((string)($selectedInstObj['centre_code'] ?? '')) ?>) for review and enrollment confirmation.
                                    <?php endif; ?>
                                </span>
                            </div>
                        <?php endif; ?>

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
                    <section class="acesd-form-section acesd-form-section--submit" aria-labelledby="stu-sec-review">
                        <div class="acesd-review-head">
                            <div>
                                <p class="acesd-review-eyebrow">Step 4 of 4</p>
                                <h2 id="stu-sec-review" class="acesd-review-title">Review Your Application</h2>
                                <p class="acesd-review-sub">Please verify all information carefully before submitting.</p>
                            </div>
                        </div>

                        <div class="acesd-review-stack" data-review-summary>
                            <!-- Applicant Summary Card -->
                            <div class="acesd-review-hero">
                                <div class="acesd-review-hero__avatar">
                                    <img class="acesd-review-photo hidden" data-rev-photo-img alt="Selected student photograph" />
                                    <span class="acesd-review-photo-empty" data-rev-photo-empty>
                                        <svg viewBox="0 0 24 24" class="size-7" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="12" cy="8" r="4"></circle><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"></path></svg>
                                    </span>
                                </div>
                                <div class="acesd-review-hero__meta">
                                    <p class="acesd-review-hero__type">Student Registration Application</p>
                                    <h3 class="acesd-review-hero__name" data-rev-hero-name>Applicant Name</h3>
                                    <p class="acesd-review-hero__sub">
                                        <span data-rev-institute>—</span>
                                        <span class="mx-1.5 opacity-40" aria-hidden="true">&bull;</span>
                                        <span data-rev-photo-label>No photograph added</span>
                                    </p>
                                </div>
                            </div>

                            <!-- Personal Information Card -->
                            <div class="acesd-review-card">
                                <div class="acesd-review-card__head">
                                    <span class="acesd-review-card__titlewrap">
                                        <svg viewBox="0 0 24 24" class="size-4 text-[#1C5973]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                                        <h3>Personal Information</h3>
                                    </span>
                                    <button type="button" class="acesd-review-edit" data-wizard-goto="1">Edit</button>
                                </div>
                                <dl class="acesd-review-grid">
                                    <div><dt>Full Name</dt><dd data-rev-field="full_name">—</dd></div>
                                    <div><dt>Date of Birth</dt><dd data-rev-field="date_of_birth">—</dd></div>
                                    <div><dt>Gender</dt><dd data-rev-field="gender">—</dd></div>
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
                                </dl>
                            </div>

                            <!-- Institute & Course Card -->
                            <div class="acesd-review-card">
                                <div class="acesd-review-card__head">
                                    <span class="acesd-review-card__titlewrap">
                                        <svg viewBox="0 0 24 24" class="size-4 text-[#1C5973]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path></svg>
                                        <h3>Institute &amp; Course</h3>
                                    </span>
                                    <button type="button" class="acesd-review-edit" data-wizard-goto="3">Edit</button>
                                </div>
                                <dl class="acesd-review-grid">
                                    <div><dt>Registration Type</dt><dd data-rev-reg-type>—</dd></div>
                                    <div><dt>Centre Code</dt><dd data-rev-centre-code class="font-mono">—</dd></div>
                                    <div class="is-wide"><dt>Selected Institute</dt><dd data-rev-institute-detail>—</dd></div>
                                    <div class="is-wide"><dt>Selected Course</dt><dd data-rev-field="course_id">—</dd></div>
                                </dl>
                            </div>
                        </div>

                        <!-- Separate Declaration Card -->
                        <div class="acesd-declaration-card<?= !empty($errors['declaration_consent']) ? ' is-invalid' : '' ?>" data-declaration-box>
                            <div class="acesd-declaration-card__head">
                                <svg viewBox="0 0 24 24" class="size-4 text-[#0B1F3A]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><path d="m9 12 2 2 4-4"></path></svg>
                                <span>Applicant Declaration</span>
                            </div>
                            <label class="acesd-consent-label" for="stu_declaration_consent">
                                <input
                                    id="stu_declaration_consent"
                                    type="checkbox"
                                    name="declaration_consent"
                                    value="1"
                                    required
                                    aria-describedby="stu_declaration_err"
                                    <?= !empty($errors['declaration_consent']) ? 'aria-invalid="true"' : '' ?>
                                    <?= !empty($values['declaration_consent']) ? 'checked' : '' ?>
                                />
                                <span>I confirm that the information provided above is true and accurate to the best of my knowledge. <span class="acesd-req-star">*</span></span>
                            </label>
                            <p id="stu_declaration_err" class="acesd-declaration-error<?= empty($errors['declaration_consent']) ? ' hidden' : '' ?>" data-declaration-error role="alert" aria-live="assertive">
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
                                    <?= $disabled ? 'disabled' : '' ?>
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

            <?php if (!$lockedInstitute): ?>
            <script id="stu-course-map-data" type="application/json"><?= json_encode([
                'institutes'          => $pickerInstitutes,
                'courseMap'           => $courseMap,
                'preselectedCourseId' => (int)$values['course_id'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
            <?php endif; ?>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}
