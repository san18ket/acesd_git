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
            'website'             => '',
            'message'             => '',
            'declaration_consent' => '',
            'idempotency_key'     => function_exists('generateIdempotencyToken') ? generateIdempotencyToken() : bin2hex(random_bytes(16)),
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
            'website'             => trim((string)($post['website'] ?? '')),
            'message'             => trim((string)($post['message'] ?? '')),
            'declaration_consent' => !empty($post['declaration_consent']) ? '1' : '',
            'idempotency_key'     => trim((string)($post['idempotency_key'] ?? '')) ?: (function_exists('generateIdempotencyToken') ? generateIdempotencyToken() : ''),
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

        $res = createInstituteInquiry($values, $ownerPhoto);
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
            <div class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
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
                </div>
            </div>

            <!-- Section 2: Institute Owner & Photograph -->
            <div class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 space-y-4">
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
            <div class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 space-y-4">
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
            <div class="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 sm:p-5 space-y-4">
                <label class="flex items-start gap-2.5 cursor-pointer text-xs text-slate-700 leading-relaxed">
                    <input type="checkbox" name="declaration_consent" value="1" required <?= !empty($values['declaration_consent']) ? 'checked' : '' ?> class="mt-0.5 size-4 rounded border-slate-300 accent-[#1C5973]" />
                    <span>I confirm that the institute information and owner photograph submitted above are accurate and agree to ACESD Authorized Training Partner verification guidelines. <span class="text-rose-600 font-bold">*</span></span>
                </label>
                <?= $errHtml('declaration_consent') ?>

                <div class="flex flex-wrap items-center justify-end gap-3 pt-1">
                    <?php if (!empty($opts['cancel_url'])): ?>
                        <a href="<?= e((string)$opts['cancel_url']) ?>" class="inline-flex h-11 items-center rounded-xl border border-slate-300 bg-white px-5 text-xs font-semibold text-slate-700 no-underline hover:bg-slate-50">Cancel</a>
                    <?php endif; ?>
                    <button type="submit" class="inline-flex h-11 cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#1C5973] px-6 text-sm font-bold text-white shadow-sm transition hover:bg-[#144257]">
                        <span><?= e($submitLabel) ?></span>
                    </button>
                </div>
            </div>
        </form>
        <?php
        return (string)ob_get_clean();
    }
}
