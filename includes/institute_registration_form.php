<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

require_once __DIR__ . '/photo_upload.php';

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
            'institute_name'      => '',
            'institute_type'      => '',
            'registration_no'     => '',
            'contact_person'      => '',
            'mobile'              => '',
            'email'               => '',
            'address'             => '',
            'city'                => '',
            'state'               => '',
            'pincode'             => '',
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
     */
    function handleInstituteRegistrationSubmit(array $post, array $files, string $context = 'public'): array
    {
        $values = [
            'institute_name'      => trim((string)($post['institute_name'] ?? '')),
            'institute_type'      => trim((string)($post['institute_type'] ?? '')),
            'registration_no'     => trim((string)($post['registration_no'] ?? '')),
            'contact_person'      => trim((string)($post['contact_person'] ?? '')),
            'mobile'              => trim((string)($post['mobile'] ?? '')),
            'email'               => trim((string)($post['email'] ?? '')),
            'address'             => trim((string)($post['address'] ?? '')),
            'city'                => trim((string)($post['city'] ?? '')),
            'state'               => trim((string)($post['state'] ?? '')),
            'pincode'             => trim((string)($post['pincode'] ?? '')),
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
                'message' => 'Security token invalid or expired. Please refresh and try again.',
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
            $rl = consumeRateLimit('api_partner_inquiry', 50, 600, strtolower($values['email']), 10, false);
            if (!empty($rl['limited'])) {
                return [
                    'success'     => false,
                    'code'        => 429,
                    'retry_after' => max(1, (int)$rl['retry_after']),
                    'message'     => 'Too many partnership applications submitted recently. Please wait before trying again.',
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

        if ($context === 'public' && !empty($validCourseLabels) && empty($values['requested_course_ids'])) {
            return [
                'success' => false,
                'code'    => 422,
                'message' => 'Please select at least one course for authorization.',
                'values'  => $values,
                'errors'  => ['requested_course_ids' => 'Please select at least one course.'],
            ];
        }

        $uploadRes = uploadProtectedPhoto('owner_photo', 'institute_owners', 2097152);
        if (empty($uploadRes['success'])) {
            return [
                'success' => false,
                'code'    => 422,
                'message' => (string)$uploadRes['error'],
                'values'  => $values,
                'errors'  => ['owner_photo' => (string)$uploadRes['error']],
            ];
        }
        $ownerPhoto = $uploadRes['filename'];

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
                $errs['declaration_consent'] = $errs['consent_given'];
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
            'values'         => $values,
            'errors'         => [],
        ];
    }
}

if (!function_exists('renderInstituteRegistrationForm')) {
    /**
     * Shared Institute Registration Form rendered identically on Public Website and Main Admin Panel.
     */
    function renderInstituteRegistrationForm(array $opts): string
    {
        $actionUrl   = (string)($opts['action_url'] ?? '');
        $csrfToken   = (string)($opts['csrf_token'] ?? ensureCsrfToken());
        $values      = array_merge(defaultInstituteFormValues(), (array)($opts['values'] ?? []));
        $errors      = (array)($opts['errors'] ?? []);
        $formError   = trim((string)($opts['form_error'] ?? ''));
        $context     = (string)($opts['context'] ?? 'public');
        $submitLabel = (string)($opts['submit_label'] ?? 'Submit Partnership Application');
        $types       = getSharedInstituteTypes();
        $courses     = function_exists('getAllActiveCourses') ? getAllActiveCourses() : [];
        $selectedIds = array_map('intval', is_array($values['requested_course_ids'] ?? null) ? $values['requested_course_ids'] : []);
        $courseReq   = ($context === 'public' && !empty($courses));

        $fieldCls = static function (string $key) use ($errors): string {
            $hasErr = !empty($errors[$key]);
            return 'w-full min-h-11 rounded-xl border px-3.5 py-2.5 text-base text-slate-900 placeholder:text-slate-400 transition focus:outline-none focus:ring-4 sm:min-h-10.5 sm:text-sm '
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

        ob_start();
        ?>
        <?php if ($formError !== ''): ?>
            <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-800" role="alert">
                <i class="fas fa-exclamation-circle mr-1.5"></i><?= e($formError) ?>
            </div>
        <?php endif; ?>

        <form id="shared-institute-reg-form" method="POST" action="<?= e($actionUrl) ?>" enctype="multipart/form-data" class="space-y-6" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>" />
            <input type="hidden" name="idempotency_key" value="<?= e((string)$values['idempotency_key']) ?>" />
            <input type="hidden" name="partner_apply_fallback" value="1" />
            <?php if ($context === 'public'): ?>
                <div class="hidden" aria-hidden="true">
                    <label for="inst-website-hp">Website</label>
                    <input id="inst-website-hp" name="website_hp" type="text" tabindex="-1" autocomplete="off" />
                </div>
            <?php endif; ?>

            <!-- Section 1: Institute Information -->
            <div data-inst-section="1" class="rounded-2xl border border-slate-200/80 bg-white p-3.5 sm:p-5 space-y-4">
                <div class="flex flex-col gap-1 border-b border-slate-100 pb-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <h3 class="text-xs font-extrabold tracking-[0.1em] text-[#002d54] uppercase m-0">
                        1. Institute Information
                    </h3>
                    <span class="text-[11px] text-slate-400">Fields marked <span class="text-rose-600 font-bold">*</span> are required</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="inst_name" class="mb-1.5 block text-xs font-bold text-slate-700">Institute Name <span class="text-rose-600">*</span></label>
                        <input id="inst_name" name="institute_name" type="text" required maxlength="200" value="<?= e((string)$values['institute_name']) ?>" placeholder="e.g. Apex Computer Education Centre" class="<?= $fieldCls('institute_name') ?>" />
                        <?= $errHtml('institute_name') ?>
                    </div>

                    <div>
                        <label for="inst_type" class="mb-1.5 block text-xs font-bold text-slate-700">Institute Type <span class="text-rose-600">*</span></label>
                        <select id="inst_type" name="institute_type" required class="<?= $fieldCls('institute_type') ?>">
                            <option value="">-- Select Institute Type --</option>
                            <?php foreach ($types as $t): ?>
                                <option value="<?= e($t) ?>" <?= $values['institute_type'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $errHtml('institute_type') ?>
                    </div>

                    <div>
                        <label for="inst_reg_no" class="mb-1.5 block text-xs font-bold text-slate-700">Registration / Trust / Society No. <span class="text-slate-400 font-normal">(Optional)</span></label>
                        <input id="inst_reg_no" name="registration_no" type="text" maxlength="100" value="<?= e((string)$values['registration_no']) ?>" placeholder="e.g. REG/2026/12345" class="<?= $fieldCls('registration_no') ?>" />
                        <?= $errHtml('registration_no') ?>
                    </div>

                    <div>
                        <label for="inst_website" class="mb-1.5 block text-xs font-bold text-slate-700">Website URL <span class="text-slate-400 font-normal">(Optional)</span></label>
                        <input id="inst_website" name="website" type="url" maxlength="255" value="<?= e((string)$values['website']) ?>" placeholder="https://example.edu.in" class="<?= $fieldCls('website') ?>" />
                        <?= $errHtml('website') ?>
                    </div>

                    <?php if (!empty($courses)): ?>
                    <div class="sm:col-span-2" data-course-multiselect>
                        <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                            <label id="inst_courses_label" class="block text-xs font-bold text-slate-700">
                                Courses for Authorization
                                <?php if ($courseReq): ?><span class="text-rose-600">*</span><?php endif; ?>
                                <span class="ml-1 font-normal text-slate-400">(Multiple allowed)</span>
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
                                class="flex min-h-[46px] w-full cursor-pointer items-center justify-between gap-2 rounded-xl border px-3 py-2 text-sm transition focus:outline-none focus:ring-4 <?= !empty($errors['requested_course_ids']) ? 'border-rose-400 bg-rose-50/60 focus:border-rose-500 focus:ring-rose-500/15' : 'border-slate-200 bg-slate-50/70 hover:border-slate-300 hover:bg-white focus:border-[#1C5973] focus:bg-white focus:ring-[#1C5973]/15' ?>"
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
                                class="hidden absolute inset-x-0 top-full z-30 mt-2 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-[0_18px_40px_-14px_rgba(15,23,42,0.22)]"
                            >
                                <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 bg-slate-50/90 p-2.5">
                                    <div class="relative min-w-0 flex-1">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-slate-400">
                                            <circle cx="11" cy="11" r="8"></circle>
                                            <path d="m21 21-4.3-4.3"></path>
                                        </svg>
                                        <input
                                            type="search"
                                            data-ms-search
                                            placeholder="Search courses by name or code..."
                                            aria-label="Search courses"
                                            autocomplete="off"
                                            class="h-8.5 w-full rounded-lg border border-slate-200 bg-white pr-3 pl-8.5 text-xs text-slate-900 placeholder:text-slate-400 focus:border-[#1C5973] focus:outline-none"
                                        />
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1.5">
                                        <button type="button" data-ms-select-all class="cursor-pointer rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-[11px] font-semibold text-[#1C5973] transition hover:border-[#1C5973] hover:bg-[#1C5973]/5">
                                            Select All
                                        </button>
                                        <button type="button" data-ms-clear class="cursor-pointer rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-[11px] font-semibold text-slate-600 transition hover:border-slate-300 hover:bg-slate-100">
                                            Clear
                                        </button>
                                    </div>
                                </div>

                                <div class="max-h-60 overflow-y-auto p-1.5" role="listbox" aria-multiselectable="true" data-ms-list>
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
                                            class="flex cursor-pointer items-center gap-3 rounded-xl px-3 py-2.5 text-sm transition-colors hover:bg-slate-50 <?= $checked ? 'bg-[#1C5973]/8' : '' ?>"
                                        >
                                            <input
                                                type="checkbox"
                                                name="requested_course_ids[]"
                                                value="<?= $cid ?>"
                                                <?= $checked ? 'checked' : '' ?>
                                                class="size-4 shrink-0 rounded border-slate-300 accent-[#1C5973]"
                                            />
                                            <span class="min-w-0 flex-1">
                                                <span class="block truncate text-[13px] font-semibold text-slate-800"><?= e($cTitle) ?></span>
                                                <?php if ($cCode !== '' || $cDur !== ''): ?>
                                                    <span class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500">
                                                        <?php if ($cCode !== ''): ?>
                                                            <span class="rounded bg-slate-100 px-1.5 py-px font-mono font-semibold text-[#1C5973]"><?= e($cCode) ?></span>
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
            </div>

            <!-- Section 2: Institute Owner & Photograph -->
            <div data-inst-section="2" class="rounded-2xl border border-slate-200/80 bg-white p-3.5 sm:p-5 space-y-4">
                <div class="border-b border-slate-100 pb-2.5">
                    <h3 class="text-xs font-extrabold tracking-[0.1em] text-[#002d54] uppercase m-0">
                        2. Owner / Authorized Signatory &amp; Photograph
                    </h3>
                </div>

                <?= renderPhotoUploadComponent([
                    'input_name'   => 'owner_photo',
                    'id_prefix'    => 'inst_owner_photo',
                    'label'        => 'Institute Owner Photograph',
                    'sub_label'    => 'Upload institute owner / director passport photograph',
                    'is_owner'     => true,
                    'error'        => (string)($errors['owner_photo'] ?? ''),
                ]) ?>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="inst_contact" class="mb-1.5 block text-xs font-bold text-slate-700">Owner / Contact Person <span class="text-rose-600">*</span></label>
                        <input id="inst_contact" name="contact_person" type="text" required maxlength="150" value="<?= e((string)$values['contact_person']) ?>" placeholder="Full name" class="<?= $fieldCls('contact_person') ?>" />
                        <?= $errHtml('contact_person') ?>
                    </div>

                    <div>
                        <label for="inst_mobile" class="mb-1.5 block text-xs font-bold text-slate-700">Mobile Number <span class="text-rose-600">*</span></label>
                        <input id="inst_mobile" name="mobile" type="tel" required maxlength="15" value="<?= e((string)$values['mobile']) ?>" placeholder="10-digit mobile" class="<?= $fieldCls('mobile') ?>" />
                        <?= $errHtml('mobile') ?>
                    </div>

                    <div>
                        <label for="inst_email" class="mb-1.5 block text-xs font-bold text-slate-700">Official Email <span class="text-rose-600">*</span></label>
                        <input id="inst_email" name="email" type="email" required maxlength="191" value="<?= e((string)$values['email']) ?>" placeholder="director@institute.edu" class="<?= $fieldCls('email') ?>" />
                        <?= $errHtml('email') ?>
                    </div>
                </div>
            </div>

            <!-- Section 3: Institute Address -->
            <div data-inst-section="3" class="rounded-2xl border border-slate-200/80 bg-white p-3.5 sm:p-5 space-y-4">
                <div class="border-b border-slate-100 pb-2.5">
                    <h3 class="text-xs font-extrabold tracking-[0.1em] text-[#002d54] uppercase m-0">
                        3. Institute Location &amp; Address
                    </h3>
                </div>

                <div>
                    <label for="inst_address" class="mb-1.5 block text-xs font-bold text-slate-700">Complete Address <span class="text-rose-600">*</span></label>
                    <textarea id="inst_address" name="address" rows="2" required maxlength="2000" placeholder="Building, Street, Landmark" class="<?= $fieldCls('address') ?>"><?= e((string)$values['address']) ?></textarea>
                    <?= $errHtml('address') ?>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="inst_city" class="mb-1.5 block text-xs font-bold text-slate-700">City <span class="text-rose-600">*</span></label>
                        <input id="inst_city" name="city" type="text" required maxlength="100" value="<?= e((string)$values['city']) ?>" placeholder="City" class="<?= $fieldCls('city') ?>" />
                        <?= $errHtml('city') ?>
                    </div>

                    <div>
                        <label for="inst_state" class="mb-1.5 block text-xs font-bold text-slate-700">State <span class="text-rose-600">*</span></label>
                        <input id="inst_state" name="state" type="text" required maxlength="100" value="<?= e((string)$values['state']) ?>" placeholder="State" class="<?= $fieldCls('state') ?>" />
                        <?= $errHtml('state') ?>
                    </div>

                    <div>
                        <label for="inst_pincode" class="mb-1.5 block text-xs font-bold text-slate-700">PIN Code <span class="text-rose-600">*</span></label>
                        <input id="inst_pincode" name="pincode" type="text" required maxlength="10" value="<?= e((string)$values['pincode']) ?>" placeholder="6-digit PIN" class="<?= $fieldCls('pincode') ?>" />
                        <?= $errHtml('pincode') ?>
                    </div>
                </div>

                <div>
                    <label for="inst_msg" class="mb-1.5 block text-xs font-bold text-slate-700">Additional Notes / Infrastructure Details <span class="text-slate-400 font-normal">(Optional)</span></label>
                    <textarea id="inst_msg" name="message" rows="2" maxlength="2000" placeholder="Lab capacity, trainer availability, or remarks..." class="<?= $fieldCls('message') ?>"><?= e((string)$values['message']) ?></textarea>
                </div>
            </div>

            <!-- Section 4: Declaration & Submit -->
            <div data-inst-section="4" class="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-3.5 sm:p-5 space-y-4">
                <label class="flex items-start gap-2.5 cursor-pointer text-xs text-slate-700 leading-relaxed sm:text-[13px]">
                    <input type="checkbox" name="declaration_consent" value="1" required <?= !empty($values['declaration_consent']) ? 'checked' : '' ?> class="mt-0.5 size-4.5 shrink-0 rounded border-slate-300 accent-[#1C5973]" />
                    <span>I confirm that the institute information and owner photograph submitted above are accurate and agree to ACESD Authorized Training Partner verification guidelines. <span class="text-rose-600 font-bold">*</span></span>
                </label>
                <?= $errHtml('declaration_consent') ?>

                <div class="flex flex-col-reverse gap-2.5 pt-1 sm:flex-row sm:items-center sm:justify-end sm:gap-3">
                    <?php if (!empty($opts['cancel_url'])): ?>
                        <a href="<?= e((string)$opts['cancel_url']) ?>" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-slate-300 bg-white px-5 text-xs font-semibold text-slate-700 no-underline hover:bg-slate-50 sm:w-auto">Cancel</a>
                    <?php endif; ?>
                    <button type="submit" class="course-btn-enroll inline-flex min-h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-xl px-6 text-sm font-bold text-white shadow-sm transition sm:min-h-11 sm:w-auto">
                        <span><?= e($submitLabel) ?></span>
                    </button>
                </div>
            </div>
        </form>
        <?php
        return (string)ob_get_clean();
    }
}
