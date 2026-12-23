<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

require_once __DIR__ . '/photo_upload.php';

if (!function_exists('defaultStudentRegValues')) {
    function defaultStudentRegValues(int $centreId = 0, int $courseId = 0): array
    {
        return [
            'centre_id'           => $centreId,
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
    function getStudentRegInstitutesAndCourses(int $lockedCentreId = 0): array
    {
        $institutes = [];
        $courseMap  = [];

        if ($lockedCentreId > 0) {
            $c = getCentreById($lockedCentreId);
            if ($c) {
                $institutes[] = $c;
                $courseMap[(string)$lockedCentreId] = array_map(static fn(array $co): array => [
                    'id'          => (int)$co['id'],
                    'title'       => (string)($co['title'] ?? $co['name'] ?? ''),
                    'course_code' => (string)($co['course_code'] ?? ''),
                    'duration'    => (string)($co['duration'] ?? ''),
                ], getInstituteAuthorizedCourses($lockedCentreId, true));
            }
            return ['institutes' => $institutes, 'course_map' => $courseMap];
        }

        $institutes = listPublicAuthorisedInstitutes([]);
        foreach ($institutes as $inst) {
            $cid = (int)$inst['id'];
            $courseMap[(string)$cid] = array_map(static fn(array $co): array => [
                'id'          => (int)$co['id'],
                'title'       => (string)($co['title'] ?? $co['name'] ?? ''),
                'course_code' => (string)($co['course_code'] ?? ''),
                'duration'    => (string)($co['duration'] ?? ''),
            ], getInstituteAuthorizedCourses($cid, true));
        }

        return ['institutes' => $institutes, 'course_map' => $courseMap];
    }
}

if (!function_exists('handleStudentRegistrationSubmit')) {
    /**
     * Shared Student Registration handler across Public Website, Main Admin Panel, and Institute Portal.
     * All submissions enter Student Inquiries (`student_inquiries`) with identical validation & photo upload.
     */
    function handleStudentRegistrationSubmit(
        array $post,
        array $files,
        string $context = 'public',
        int $sessionCentreId = 0,
        int $sessionInstAccountId = 0
    ): array {
        $centreId = $context === 'institute'
            ? $sessionCentreId
            : (int)($post['centre_id'] ?? 0);
        $courseId = (int)($post['course_id'] ?? 0);

        $values = [
            'centre_id'           => $centreId,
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
                'message' => 'Security token is invalid or expired. Please refresh and try again.',
                'values'  => $values,
                'errors'  => [],
            ];
        }

        if ($context === 'public' && trim((string)($post['website_hp'] ?? '')) !== '') {
            return [
                'success' => false,
                'code'    => 422,
                'message' => 'Invalid submission detected.',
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
                    'message'     => 'Too many registration submissions. Please wait before trying again.',
                    'values'      => $values,
                    'errors'      => [],
                ];
            }
        }

        $errors = [];
        $centre = $centreId > 0 ? getCentreById($centreId) : null;
        if (
            !$centre
            || ($centre['centre_type'] ?? '') !== 'authorised_centre'
            || ($centre['auth_status'] ?? 'active') !== 'active'
            || (int)($centre['status'] ?? 0) !== 1
        ) {
            $errors['centre_id'] = 'Please select an active Authorized Training Institute.';
        }

        $targetCourse = $courseId > 0 ? getActiveCourseBySlugOrId('', $courseId) : null;
        if (!$targetCourse) {
            $errors['course_id'] = 'Please select a valid authorized course.';
        } elseif ($centreId > 0 && empty($errors['centre_id']) && !isCourseAuthorizedForInstitute($centreId, $courseId)) {
            $errors['course_id'] = 'The selected course is not authorized for the chosen training institute.';
        }

        if ($values['full_name'] === '' || mb_strlen($values['full_name']) < 2) {
            $errors['full_name'] = 'Student full name is required (at least 2 characters).';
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
            $errors['date_of_birth'] = 'Please enter a valid date of birth.';
        } elseif ($values['date_of_birth'] > date('Y-m-d')) {
            $errors['date_of_birth'] = 'Date of birth cannot be in the future.';
        }

        if (!in_array($values['gender'], ['Male', 'Female', 'Other'], true)) {
            $errors['gender'] = 'Please select gender.';
        }
        if ($values['address'] === '') {
            $errors['address'] = 'Complete address is required.';
        }
        if ($values['city'] === '') {
            $errors['city'] = 'City is required.';
        }
        if ($values['state'] === '') {
            $errors['state'] = 'State is required.';
        }
        if (!preg_match('/^\d{6}$/', $values['pincode'])) {
            $errors['pincode'] = 'Please enter a valid 6-digit PIN code.';
        }
        if (empty($values['declaration_consent'])) {
            $errors['declaration_consent'] = 'Please accept the registration declaration and consent.';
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
                'message' => 'Please correct the highlighted fields below.',
                'values'  => $values,
                'errors'  => $errors,
            ];
        }

        if ($context === 'public' && function_exists('consumeRateLimit')) {
            consumeRateLimit('api_stu_inquiry', 100, 300, $values['email'], 12, true);
        }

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
            'centre_id'                 => $centreId,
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
                'message' => (string)($res['message'] ?? 'Unable to submit student registration.'),
                'values'  => $values,
                'errors'  => [],
            ];
        }

        return [
            'success'        => true,
            'application_no' => (string)$res['application_no'],
            'inquiry_id'     => (int)$res['inquiry_id'],
            'full_name'      => (string)$res['full_name'],
            'course_title'   => (string)($targetCourse['title'] ?? ''),
            'centre_label'   => $centre ? ($centre['centre_name'] . ' (' . ($centre['centre_code'] ?? '') . ')') : '',
            'values'         => $values,
            'errors'         => [],
        ];
    }
}

if (!function_exists('renderStudentRegistrationForm')) {
    /**
     * Shared Student Registration Form rendered identically across Public Website, Main Admin, and Institute Portal.
     */
    function renderStudentRegistrationForm(array $opts): string
    {
        $actionUrl      = (string)($opts['action_url'] ?? '');
        $csrfToken      = (string)($opts['csrf_token'] ?? ensureCsrfToken());
        $context        = (string)($opts['context'] ?? 'public'); // 'public' | 'admin' | 'institute'
        $lockedCentreId = $context === 'institute' ? (int)($opts['session_centre_id'] ?? 0) : 0;
        $values         = array_merge(defaultStudentRegValues($lockedCentreId, 0), (array)($opts['values'] ?? []));
        if ($lockedCentreId > 0) {
            $values['centre_id'] = $lockedCentreId;
        }
        $errors      = (array)($opts['errors'] ?? []);
        $formError   = trim((string)($opts['form_error'] ?? ''));
        $submitLabel = (string)($opts['submit_label'] ?? 'Submit Student Registration');
        $disabled    = !empty($opts['disabled']);

        $data       = getStudentRegInstitutesAndCourses($lockedCentreId);
        $institutes = $data['institutes'];
        $courseMap  = $data['course_map'];

        $selectedCentreId = (int)$values['centre_id'];
        if ($selectedCentreId <= 0 && count($institutes) === 1) {
            $selectedCentreId    = (int)$institutes[0]['id'];
            $values['centre_id'] = $selectedCentreId;
        }
        $initialCourses = $selectedCentreId > 0 ? ($courseMap[(string)$selectedCentreId] ?? []) : [];

        $fieldCls = static function (string $key) use ($errors): string {
            $hasErr = !empty($errors[$key]);
            return 'w-full rounded-xl border px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 transition focus:outline-none focus:ring-4 '
                . ($hasErr
                    ? 'border-rose-400 bg-rose-50/60 focus:border-rose-500 focus:ring-rose-500/15'
                    : 'border-slate-200 bg-slate-50/70 hover:border-slate-300 hover:bg-white focus:border-[#1C5973] focus:bg-white focus:ring-[#1C5973]/15');
        };
        $errHtml = static function (string $key) use ($errors): string {
            if (empty($errors[$key])) {
                return '';
            }
            return '<p class="mt-1 text-xs font-medium text-rose-600">' . e((string)$errors[$key]) . '</p>';
        };

        $lockedInstitute = $lockedCentreId > 0 && !empty($institutes) ? $institutes[0] : null;

        ob_start();
        ?>
        <?php if ($formError !== ''): ?>
            <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-800" role="alert">
                <i class="fas fa-exclamation-circle mr-1.5"></i><?= e($formError) ?>
            </div>
        <?php endif; ?>

        <form id="shared-student-reg-form" method="POST" action="<?= e($actionUrl) ?>" enctype="multipart/form-data" class="space-y-6" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>" />
            <input type="hidden" name="idempotency_key" value="<?= e((string)$values['idempotency_key']) ?>" />
            <?php if ($context === 'public'): ?>
                <div class="hidden" aria-hidden="true">
                    <label for="stu-website-hp">Website</label>
                    <input id="stu-website-hp" name="website_hp" type="text" tabindex="-1" autocomplete="off" />
                </div>
            <?php endif; ?>

            <!-- Section 1: Institute & Course Selection -->
            <div data-stu-section="1" class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 space-y-4">
                <div class="flex flex-col gap-1 border-b border-slate-100 pb-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <h3 class="text-xs font-extrabold tracking-[0.1em] text-[#002d54] uppercase m-0">
                        1. Authorized Training Institute &amp; Course
                    </h3>
                    <span class="text-[11px] text-slate-400">Fields marked <span class="text-rose-600 font-bold">*</span> are required</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="stu_centre_id" class="mb-1.5 block text-xs font-bold text-slate-700">Authorized Institute <span class="text-rose-600">*</span></label>
                        <?php if ($lockedInstitute): ?>
                            <input type="hidden" id="stu_centre_id" name="centre_id" value="<?= (int)$lockedInstitute['id'] ?>" />
                            <div class="flex items-center justify-between gap-2 rounded-xl border border-sky-200 bg-sky-50/70 px-3.5 py-2.5 text-sm font-semibold text-[#002d54]">
                                <span class="truncate"><?= e((string)$lockedInstitute['centre_name']) ?></span>
                                <span class="shrink-0 rounded-md bg-white px-2 py-0.5 font-mono text-xs font-bold text-[#1C5973] border border-sky-200"><?= e((string)($lockedInstitute['centre_code'] ?? '')) ?></span>
                            </div>
                        <?php else: ?>
                            <select id="stu_centre_id" name="centre_id" required class="<?= $fieldCls('centre_id') ?>">
                                <option value="">-- Select Authorized Institute --</option>
                                <?php foreach ($institutes as $inst): ?>
                                    <option value="<?= (int)$inst['id'] ?>" <?= $selectedCentreId === (int)$inst['id'] ? 'selected' : '' ?>>
                                        <?= e((string)$inst['centre_name']) ?> (<?= e((string)($inst['centre_code'] ?? '')) ?>)<?= !empty($inst['city']) ? ' - ' . e((string)$inst['city']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <?= $errHtml('centre_id') ?>
                    </div>

                    <div>
                        <label for="stu_course_id" class="mb-1.5 block text-xs font-bold text-slate-700">Authorized Course <span class="text-rose-600">*</span></label>
                        <select id="stu_course_id" name="course_id" required class="<?= $fieldCls('course_id') ?>">
                            <?php if ($selectedCentreId <= 0): ?>
                                <option value="">-- Select Institute First --</option>
                            <?php elseif (empty($initialCourses)): ?>
                                <option value="">No authorized courses available for this institute</option>
                            <?php else: ?>
                                <option value="">-- Select Authorized Course --</option>
                                <?php foreach ($initialCourses as $co): ?>
                                    <option value="<?= (int)$co['id'] ?>" <?= (int)$values['course_id'] === (int)$co['id'] ? 'selected' : '' ?>>
                                        <?= e((string)$co['title']) ?><?= !empty($co['course_code']) ? ' (' . e((string)$co['course_code']) . ')' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                        <?= $errHtml('course_id') ?>
                    </div>
                </div>
            </div>

            <!-- Section 2: Personal Information -->
            <div data-stu-section="2" class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 space-y-4">
                <div class="border-b border-slate-100 pb-2.5">
                    <h3 class="text-xs font-extrabold tracking-[0.1em] text-[#002d54] uppercase m-0">
                        2. Student Personal Details
                    </h3>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <div class="sm:col-span-2 lg:col-span-1">
                        <label for="stu_full_name" class="mb-1.5 block text-xs font-bold text-slate-700">Full Name <span class="text-rose-600">*</span></label>
                        <input id="stu_full_name" name="full_name" type="text" required maxlength="255" value="<?= e((string)$values['full_name']) ?>" placeholder="Student full name" class="<?= $fieldCls('full_name') ?>" />
                        <?= $errHtml('full_name') ?>
                    </div>

                    <div>
                        <label for="stu_mobile" class="mb-1.5 block text-xs font-bold text-slate-700">Mobile Number <span class="text-rose-600">*</span></label>
                        <input id="stu_mobile" name="mobile" type="tel" required maxlength="15" value="<?= e((string)$values['mobile']) ?>" placeholder="10-digit mobile" class="<?= $fieldCls('mobile') ?>" />
                        <?= $errHtml('mobile') ?>
                    </div>

                    <div>
                        <label for="stu_email" class="mb-1.5 block text-xs font-bold text-slate-700">Email Address <span class="text-rose-600">*</span></label>
                        <input id="stu_email" name="email" type="email" required maxlength="191" value="<?= e((string)$values['email']) ?>" placeholder="student@example.com" class="<?= $fieldCls('email') ?>" />
                        <?= $errHtml('email') ?>
                    </div>

                    <div>
                        <label for="stu_dob" class="mb-1.5 block text-xs font-bold text-slate-700">Date of Birth <span class="text-rose-600">*</span></label>
                        <input id="stu_dob" name="date_of_birth" type="date" required max="<?= e(date('Y-m-d')) ?>" value="<?= e((string)$values['date_of_birth']) ?>" class="<?= $fieldCls('date_of_birth') ?>" />
                        <?= $errHtml('date_of_birth') ?>
                    </div>

                    <div>
                        <label for="stu_gender" class="mb-1.5 block text-xs font-bold text-slate-700">Gender <span class="text-rose-600">*</span></label>
                        <select id="stu_gender" name="gender" required class="<?= $fieldCls('gender') ?>">
                            <option value="">-- Select Gender --</option>
                            <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                                <option value="<?= e($g) ?>" <?= $values['gender'] === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $errHtml('gender') ?>
                    </div>
                </div>
            </div>

            <!-- Section 3: Student Photograph -->
            <div data-stu-section="3" class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 space-y-4">
                <div class="border-b border-slate-100 pb-2.5">
                    <h3 class="text-xs font-extrabold tracking-[0.1em] text-[#002d54] uppercase m-0">
                        3. Student Photograph
                    </h3>
                </div>

                <?= renderPhotoUploadComponent([
                    'input_name' => 'profile_photo',
                    'id_prefix'  => 'stu_profile_photo',
                    'label'      => 'Student Photograph',
                    'sub_label'  => 'Upload recent passport-size student photograph',
                    'is_owner'   => false,
                    'error'      => (string)($errors['profile_photo'] ?? ''),
                ]) ?>
            </div>

            <!-- Section 4: Address Information -->
            <div data-stu-section="4" class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 space-y-4">
                <div class="border-b border-slate-100 pb-2.5">
                    <h3 class="text-xs font-extrabold tracking-[0.1em] text-[#002d54] uppercase m-0">
                        4. Address Details
                    </h3>
                </div>

                <div>
                    <label for="stu_address" class="mb-1.5 block text-xs font-bold text-slate-700">Complete Address <span class="text-rose-600">*</span></label>
                    <textarea id="stu_address" name="address" rows="2" required maxlength="500" placeholder="House No., Street, Locality" class="<?= $fieldCls('address') ?>"><?= e((string)$values['address']) ?></textarea>
                    <?= $errHtml('address') ?>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="stu_city" class="mb-1.5 block text-xs font-bold text-slate-700">City <span class="text-rose-600">*</span></label>
                        <input id="stu_city" name="city" type="text" required maxlength="100" value="<?= e((string)$values['city']) ?>" placeholder="City" class="<?= $fieldCls('city') ?>" />
                        <?= $errHtml('city') ?>
                    </div>

                    <div>
                        <label for="stu_state" class="mb-1.5 block text-xs font-bold text-slate-700">State <span class="text-rose-600">*</span></label>
                        <input id="stu_state" name="state" type="text" required maxlength="100" value="<?= e((string)$values['state']) ?>" placeholder="State" class="<?= $fieldCls('state') ?>" />
                        <?= $errHtml('state') ?>
                    </div>

                    <div>
                        <label for="stu_pincode" class="mb-1.5 block text-xs font-bold text-slate-700">PIN Code <span class="text-rose-600">*</span></label>
                        <input id="stu_pincode" name="pincode" type="text" required maxlength="6" pattern="\d{6}" value="<?= e((string)$values['pincode']) ?>" placeholder="6-digit PIN" class="<?= $fieldCls('pincode') ?>" />
                        <?= $errHtml('pincode') ?>
                    </div>
                </div>
            </div>

            <!-- Section 5: Declaration & Submit -->
            <div data-stu-section="5" class="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 sm:p-5 space-y-4">
                <label class="flex items-start gap-2.5 cursor-pointer text-xs text-slate-700 leading-relaxed">
                    <input type="checkbox" name="declaration_consent" value="1" required <?= !empty($values['declaration_consent']) ? 'checked' : '' ?> class="mt-0.5 size-4 rounded border-slate-300 accent-[#1C5973]" />
                    <span>I confirm that all student details and photograph provided are accurate. Registration enters Student Inquiries for verification before enrollment. <span class="text-rose-600 font-bold">*</span></span>
                </label>
                <?= $errHtml('declaration_consent') ?>

                <div class="flex flex-wrap items-center justify-end gap-3 pt-1">
                    <?php if (!empty($opts['cancel_url'])): ?>
                        <a href="<?= e((string)$opts['cancel_url']) ?>" class="inline-flex h-11 items-center rounded-xl border border-slate-300 bg-white px-5 text-xs font-semibold text-slate-700 no-underline hover:bg-slate-50">Cancel</a>
                    <?php endif; ?>
                    <button type="submit" <?= $disabled ? 'disabled' : '' ?> class="stu-submit-btn inline-flex h-11 cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#1C5973] px-6 text-sm font-bold text-white shadow-sm transition hover:bg-[#144257] disabled:cursor-not-allowed disabled:opacity-50">
                        <span><?= e($submitLabel) ?></span>
                    </button>
                </div>
            </div>
        </form>

        <?php if (!$lockedInstitute): ?>
        <script id="stu-course-map-data" type="application/json"><?= json_encode([
            'courseMap'           => $courseMap,
            'preselectedCourseId' => (int)$values['course_id'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
        <?php endif; ?>
        <?php
        return (string)ob_get_clean();
    }
}
