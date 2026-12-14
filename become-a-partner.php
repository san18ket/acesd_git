<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';

$activePublicPage = 'become-a-partner';
$publicShell      = getPublicShellState();

$allCourses = function_exists('getAllActiveCourses') ? getAllActiveCourses() : [];

// Directory search parameters (progressive enhancement)
$dirSearch   = trim((string)($_GET['search'] ?? ''));
$dirCity     = trim((string)($_GET['city'] ?? ''));
$dirState    = trim((string)($_GET['state'] ?? ''));
$dirCourseId = (int)($_GET['course_id'] ?? 0);

$directoryInstitutes = listPublicAuthorisedInstitutes([
    'search'    => $dirSearch,
    'city'      => $dirCity,
    'state'     => $dirState,
    'course_id' => $dirCourseId,
]);

// Progressive fallback POST handling for the application form
$formValues = [
    'institute_name'  => '',
    'institute_type'  => '',
    'registration_no' => '',
    'contact_person'  => '',
    'mobile'          => '',
    'email'           => '',
    'address'         => '',
    'city'            => '',
    'state'           => '',
    'pincode'         => '',
    'website'         => '',
    'message'         => '',
];
$fieldErrors      = [];
$formError        = '';
$submissionResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['partner_apply_fallback'])) {
    $csrfToken = (string)($_POST['csrf_token'] ?? '');
    if (!verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        $formError = 'Security token invalid or expired. Please refresh and try again.';
    } elseif (trim((string)($_POST['website_hp'] ?? '')) !== '') {
        http_response_code(422);
        $formError = 'Invalid submission detected.';
    } else {
        $formValues = [
            'institute_name'  => trim((string)($_POST['institute_name'] ?? '')),
            'institute_type'  => trim((string)($_POST['institute_type'] ?? '')),
            'registration_no' => trim((string)($_POST['registration_no'] ?? '')),
            'contact_person'  => trim((string)($_POST['contact_person'] ?? '')),
            'mobile'          => trim((string)($_POST['mobile'] ?? '')),
            'email'           => trim((string)($_POST['email'] ?? '')),
            'address'         => trim((string)($_POST['address'] ?? '')),
            'city'            => trim((string)($_POST['city'] ?? '')),
            'state'           => trim((string)($_POST['state'] ?? '')),
            'pincode'         => trim((string)($_POST['pincode'] ?? '')),
            'website'         => trim((string)($_POST['website'] ?? '')),
            'message'         => trim((string)($_POST['message'] ?? '')),
        ];

        $rl = consumeRateLimit('api_partner_inquiry', 50, 600, strtolower($formValues['email']), 10, false);
        if (!empty($rl['limited'])) {
            header('Retry-After: ' . max(1, (int)$rl['retry_after']));
            http_response_code(429);
            $formError = 'Too many partnership applications submitted recently. Please wait before trying again.';
        } elseif (empty($_POST['declaration_consent'])) {
            $fieldErrors['declaration_consent'] = 'Please confirm the declaration and consent.';
            $formError = 'Please confirm the authorization declaration and consent.';
        } else {
            $res = createInstituteInquiry($formValues);
            if (!empty($res['success'])) {
                consumeRateLimit('api_partner_inquiry', 50, 600, strtolower($formValues['email']), 10, true);
                $submissionResult = [
                    'inquiry_no'     => (string)$res['inquiry_no'],
                    'institute_name' => (string)$res['institute_name'],
                ];
            } else {
                $fieldErrors = (array)($res['errors'] ?? []);
                $formError   = (string)($res['message'] ?? 'Unable to submit partner application.');
            }
        }
    }
}

$publicConfig = $publicShell['publicConfig'];
$publicConfig['partnerApiUrl'] = appUrl('api/partner.php');

$instituteTypes = [
    'Computer Training Institute',
    'Vocational & Skill Training Centre',
    'Coaching & Technical Academy',
    'College / Higher Education Department',
    'Registered Educational Trust / NGO',
    'Other Training Organization',
];
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Become an Authorized Training Partner — <?= e($publicShell['siteName']) ?></title>
    <meta
      name="description"
      content="Apply to become an ACESD Authorized Training Partner or search verified ACESD Authorized Training Centres across India."
    />
    <link rel="icon" type="image/jpeg" href="<?= e($publicShell['logoAssetUrl']) ?>" />
    <link rel="canonical" href="<?= e(appFullUrl('become-a-partner.php')) ?>" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  </head>
  <body class="min-h-screen bg-[#f8f7f3] text-[#171717]">
    <div class="n3-root n3-bg w-full antialiased text-[#171717]">
      <?php require INCLUDES_PATH . '/public_header.php'; ?>

      <main class="pb-16 sm:pb-24">
        <!-- Hero & Breadcrumb -->
        <section class="n3-frame mx-auto max-w-360 pt-6 pb-10 sm:pt-10 sm:pb-12">
          <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 text-xs font-medium text-[#74716c] sm:text-sm">
            <a href="<?= e(appUrl('')) ?>" class="transition-colors hover:text-[#1C5973]">Home</a>
            <span aria-hidden="true">/</span>
            <span class="font-semibold text-[#171717]" aria-current="page">Become a Partner</span>
          </nav>

          <div class="mt-6 grid items-start gap-8 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,0.85fr)]">
            <div>
              <p class="inline-flex items-center gap-2 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-3.5 py-1 text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">
                <i data-lucide="building-2" class="size-3.5"></i>
                Authorized Training Partner Program
              </p>
              <h1 class="mt-3 text-3xl leading-[1.1] font-medium tracking-[-0.03em] text-[#171717] sm:text-4xl lg:text-5xl">
                Become an Authorized Training Partner
              </h1>
              <p class="mt-4 max-w-2xl text-base leading-relaxed text-[#74716c]">
                Partner with <?= e($publicShell['siteName']) ?> to deliver structured technical and computer science education under an official authorization centre code, dedicated Institute Admin Portal, verifiable student certification, and centralized academic oversight.
              </p>

              <div class="mt-6 flex flex-wrap items-center gap-3">
                <a href="#partner-apply-section" class="n3-flip inline-flex h-12 items-center rounded-full bg-[#1C5973] px-6 text-sm font-medium text-white">
                  <span class="n3-flip-box">
                    <span class="n3-flip-face gap-2">Apply for Authorization <i data-lucide="arrow-right" class="size-4"></i></span>
                    <span aria-hidden="true" class="n3-flip-face n3-flip-back gap-2">Apply for Authorization <i data-lucide="arrow-right" class="size-4"></i></span>
                  </span>
                </a>
                <a href="#authorized-directory" class="inline-flex h-12 items-center gap-2 rounded-full border border-[#d9d6d0] bg-white px-5 text-sm font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]">
                  <i data-lucide="search" class="size-4"></i>
                  Browse Authorized Directory
                </a>
                <a href="<?= e(appUrl('verify-institute.php')) ?>" class="inline-flex h-12 items-center gap-2 rounded-full border border-[#d9d6d0] bg-white/70 px-5 text-sm font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]">
                  <i data-lucide="shield-check" class="size-4 text-[#1C5973]"></i>
                  Verify Institute Code
                </a>
              </div>
            </div>

            <!-- Program Overview Highlights -->
            <div class="rounded-3xl border border-[#d9d6d0] bg-white p-6 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.16)] sm:p-7">
              <p class="text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">How Authorization Works</p>
              <ol class="mt-4 space-y-4">
                <li class="flex items-start gap-3.5">
                  <span class="grid size-7 shrink-0 place-items-center rounded-full bg-[#1C5973] text-xs font-semibold text-white">1</span>
                  <div>
                    <p class="text-sm font-semibold text-[#171717]">Submit Institute Application</p>
                    <p class="mt-0.5 text-xs leading-relaxed text-[#74716c]">Provide your legal, contact, and facility details to receive a unique application reference number.</p>
                  </div>
                </li>
                <li class="flex items-start gap-3.5">
                  <span class="grid size-7 shrink-0 place-items-center rounded-full bg-[#1C5973] text-xs font-semibold text-white">2</span>
                  <div>
                    <p class="text-sm font-semibold text-[#171717]">Review, Centre Code &amp; Portal Access</p>
                    <p class="mt-0.5 text-xs leading-relaxed text-[#74716c]">Upon manual ACESD verification, you receive an official Centre Code (<code class="font-mono font-semibold text-[#171717]">ACESD-ATC-XXXX</code>), Authorized Courses list, and Institute Portal credentials.</p>
                  </div>
                </li>
                <li class="flex items-start gap-3.5">
                  <span class="grid size-7 shrink-0 place-items-center rounded-full bg-[#1C5973] text-xs font-semibold text-white">3</span>
                  <div>
                    <p class="text-sm font-semibold text-[#171717]">Student Registration &amp; Training</p>
                    <p class="mt-0.5 text-xs leading-relaxed text-[#74716c]">Receive self-registered inquiries or register students directly (individual &amp; bulk CSV) and track course completion inside your portal.</p>
                  </div>
                </li>
                <li class="flex items-start gap-3.5">
                  <span class="grid size-7 shrink-0 place-items-center rounded-full bg-[#1C5973] text-xs font-semibold text-white">4</span>
                  <div>
                    <p class="text-sm font-semibold text-[#171717]">Certification &amp; Public Verification</p>
                    <p class="mt-0.5 text-xs leading-relaxed text-[#74716c]">Submit certificate requests with verified certification fees. Official QR-verifiable certificates are issued centrally by ACESD.</p>
                  </div>
                </li>
              </ol>
            </div>
          </div>

          <!-- Value Pillars Grid -->
          <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <article class="rounded-2xl border border-[#d9d6d0] bg-white p-5">
              <div class="grid size-10 place-items-center rounded-xl bg-[#1C5973]/10 text-[#1C5973]">
                <i data-lucide="award" class="size-5"></i>
              </div>
              <h2 class="mt-3.5 text-base font-semibold text-[#171717]">What ACESD Provides</h2>
              <p class="mt-1.5 text-xs leading-relaxed text-[#74716c]">Structured course curricula, official partner authorization certificates, centralized student registration IDs, and QR-verifiable final certification.</p>
            </article>
            <article class="rounded-2xl border border-[#d9d6d0] bg-white p-5">
              <div class="grid size-10 place-items-center rounded-xl bg-[#1C5973]/10 text-[#1C5973]">
                <i data-lucide="layout-dashboard" class="size-5"></i>
              </div>
              <h2 class="mt-3.5 text-base font-semibold text-[#171717]">Dedicated Institute Portal</h2>
              <p class="mt-1.5 text-xs leading-relaxed text-[#74716c]">Manage student inquiries, batch enrollments, bulk CSV uploads, completion grades, certification requests, and fee receipts in one isolated workspace.</p>
            </article>
            <article class="rounded-2xl border border-[#d9d6d0] bg-white p-5">
              <div class="grid size-10 place-items-center rounded-xl bg-[#1C5973]/10 text-[#1C5973]">
                <i data-lucide="users" class="size-5"></i>
              </div>
              <h2 class="mt-3.5 text-base font-semibold text-[#171717]">Two-Channel Admissions</h2>
              <p class="mt-1.5 text-xs leading-relaxed text-[#74716c]">Students can select your centre during public self-registration or be enrolled directly by your institute team while preserving clear source tracking.</p>
            </article>
            <article class="rounded-2xl border border-[#d9d6d0] bg-white p-5">
              <div class="grid size-10 place-items-center rounded-xl bg-[#1C5973]/10 text-[#1C5973]">
                <i data-lucide="shield-check" class="size-5"></i>
              </div>
              <h2 class="mt-3.5 text-base font-semibold text-[#171717]">Transparent Governance</h2>
              <p class="mt-1.5 text-xs leading-relaxed text-[#74716c]">Every issued certificate and partner centre carries live public status verification so employers and students trust every credential.</p>
            </article>
          </div>
        </section>

        <!-- Partner Application Form + Portal Benefits Sidebar -->
        <section id="partner-apply-section" class="n3-frame mx-auto max-w-360 py-8 sm:py-10">
          <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_360px]">
            <div>
              <!-- Success Panel -->
              <div
                id="partner-success-panel"
                class="<?= $submissionResult ? '' : 'hidden ' ?>rounded-3xl border border-[#1C5973]/25 bg-white p-6 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)] sm:p-8"
                role="status"
                aria-live="polite"
              >
                <div class="flex items-start gap-4">
                  <div class="grid size-12 shrink-0 place-items-center rounded-2xl bg-[#1C5973] text-white">
                    <i data-lucide="check-circle-2" class="size-6"></i>
                  </div>
                  <div class="min-w-0 flex-1">
                    <p class="text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">Application Received</p>
                    <h2 class="mt-1 text-2xl font-medium tracking-[-0.02em] text-[#171717]">Partnership Application Submitted</h2>
                    <p id="partner-success-message" class="mt-2 text-sm leading-relaxed text-[#74716c]">
                      <?php if ($submissionResult): ?>
                        Thank you. Your application for <strong><?= e($submissionResult['institute_name']) ?></strong> has been logged for administrative verification. Submitting an application does not confer automatic authorization; our review team will evaluate your details before issuing an official Centre Code.
                      <?php endif; ?>
                    </p>
                    <div class="mt-5 grid gap-3 rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-4 sm:grid-cols-2">
                      <div>
                        <p class="text-[11px] font-semibold tracking-[0.08em] text-[#74716c] uppercase">Application Reference No.</p>
                        <p id="partner-success-ref" class="mt-1 font-mono text-base font-semibold text-[#1C5973]">
                          <?= e($submissionResult['inquiry_no'] ?? 'PART-XXXX') ?>
                        </p>
                      </div>
                      <div>
                        <p class="text-[11px] font-semibold tracking-[0.08em] text-[#74716c] uppercase">Current Status</p>
                        <p class="mt-1 text-sm font-medium text-[#171717]">Pending Review</p>
                      </div>
                    </div>
                    <div class="mt-6 flex flex-wrap gap-3">
                      <a href="<?= e(appUrl('become-a-partner.php')) ?>" class="inline-flex h-11 items-center rounded-full border border-[#d9d6d0] bg-white px-5 text-sm font-medium text-[#171717] transition-colors hover:border-[#1C5973]">
                        Submit Another Inquiry
                      </a>
                      <a href="<?= e(appUrl('')) ?>" class="inline-flex h-11 items-center rounded-full bg-[#1C5973] px-5 text-sm font-medium text-white">
                        Return to Homepage
                      </a>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Application Form Card -->
              <div id="partner-form-card" class="<?= $submissionResult ? 'hidden ' : '' ?>rounded-3xl border border-[#d9d6d0] bg-white p-6 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)] sm:p-8">
                <div class="border-b border-[#d9d6d0]/80 pb-5">
                  <p class="text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">New Partner Application</p>
                  <h2 class="mt-1 text-2xl font-medium tracking-[-0.02em] text-[#171717]">Institute Authorization Inquiry Form</h2>
                  <p class="mt-1 text-xs leading-relaxed text-[#74716c]">
                    All applications undergo manual verification by ACESD Administration before an official centre code and Institute Portal account are activated.
                  </p>
                </div>

                <div
                  id="partner-form-error"
                  class="<?= $formError !== '' ? '' : 'hidden ' ?>mt-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700"
                  role="alert"
                >
                  <?= e($formError) ?>
                </div>

                <form id="partner-application-form" method="post" action="<?= e(appUrl('become-a-partner.php')) ?>#partner-apply-section" class="mt-6 space-y-5" novalidate>
                  <input type="hidden" name="csrf_token" value="<?= e($publicConfig['csrfToken']) ?>" />
                  <input type="hidden" name="partner_apply_fallback" value="1" />
                  <div class="hidden" aria-hidden="true">
                    <label for="partner-website-hp">Leave this field blank</label>
                    <input id="partner-website-hp" name="website_hp" type="text" tabindex="-1" autocomplete="off" />
                  </div>

                  <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                      <label for="partner-institute-name" class="block text-xs font-semibold tracking-[0.06em] text-[#171717] uppercase">
                        Institute Name <span class="text-red-600">*</span>
                      </label>
                      <input
                        id="partner-institute-name"
                        name="institute_name"
                        type="text"
                        required
                        maxlength="255"
                        placeholder="e.g., Horizon Computer Academy"
                        value="<?= e($formValues['institute_name']) ?>"
                        class="mt-1.5 w-full rounded-xl border <?= isset($fieldErrors['institute_name']) ? 'border-red-500' : 'border-[#d9d6d0]' ?> bg-[#f8f7f3]/60 px-4 py-3 text-sm text-[#171717] transition focus:border-[#1C5973] focus:bg-white focus:outline-none"
                      />
                      <p id="err-partner-institute_name" class="mt-1 text-xs text-red-600 <?= isset($fieldErrors['institute_name']) ? '' : 'hidden' ?>"><?= e($fieldErrors['institute_name'] ?? '') ?></p>
                    </div>

                    <div>
                      <label for="partner-institute-type" class="block text-xs font-semibold tracking-[0.06em] text-[#171717] uppercase">
                        Institute Type <span class="text-red-600">*</span>
                      </label>
                      <select
                        id="partner-institute-type"
                        name="institute_type"
                        required
                        class="mt-1.5 w-full rounded-xl border <?= isset($fieldErrors['institute_type']) ? 'border-red-500' : 'border-[#d9d6d0]' ?> bg-[#f8f7f3]/60 px-4 py-3 text-sm text-[#171717] transition focus:border-[#1C5973] focus:bg-white focus:outline-none"
                      >
                        <option value="">-- Select Institute Type --</option>
                        <?php foreach ($instituteTypes as $typeOpt): ?>
                          <option value="<?= e($typeOpt) ?>" <?= $formValues['institute_type'] === $typeOpt ? 'selected' : '' ?>><?= e($typeOpt) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <p id="err-partner-institute_type" class="mt-1 text-xs text-red-600 <?= isset($fieldErrors['institute_type']) ? '' : 'hidden' ?>"><?= e($fieldErrors['institute_type'] ?? '') ?></p>
                    </div>
                  </div>

                  <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                      <label for="partner-registration-no" class="block text-xs font-semibold tracking-[0.06em] text-[#171717] uppercase">
                        Registration Number <span class="text-[11px] font-normal text-[#74716c]">(if applicable)</span>
                      </label>
                      <input
                        id="partner-registration-no"
                        name="registration_no"
                        type="text"
                        maxlength="120"
                        placeholder="Trust / Society / MSME / Govt Reg. No."
                        value="<?= e($formValues['registration_no']) ?>"
                        class="mt-1.5 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/60 px-4 py-3 text-sm text-[#171717] transition focus:border-[#1C5973] focus:bg-white focus:outline-none"
                      />
                    </div>

                    <div>
                      <label for="partner-contact-person" class="block text-xs font-semibold tracking-[0.06em] text-[#171717] uppercase">
                        Contact Person Name <span class="text-red-600">*</span>
                      </label>
                      <input
                        id="partner-contact-person"
                        name="contact_person"
                        type="text"
                        required
                        maxlength="150"
                        placeholder="Director / Principal full name"
                        value="<?= e($formValues['contact_person']) ?>"
                        class="mt-1.5 w-full rounded-xl border <?= isset($fieldErrors['contact_person']) ? 'border-red-500' : 'border-[#d9d6d0]' ?> bg-[#f8f7f3]/60 px-4 py-3 text-sm text-[#171717] transition focus:border-[#1C5973] focus:bg-white focus:outline-none"
                      />
                      <p id="err-partner-contact_person" class="mt-1 text-xs text-red-600 <?= isset($fieldErrors['contact_person']) ? '' : 'hidden' ?>"><?= e($fieldErrors['contact_person'] ?? '') ?></p>
                    </div>
                  </div>

                  <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                      <label for="partner-mobile" class="block text-xs font-semibold tracking-[0.06em] text-[#171717] uppercase">
                        Mobile Number <span class="text-red-600">*</span>
                      </label>
                      <input
                        id="partner-mobile"
                        name="mobile"
                        type="tel"
                        required
                        maxlength="20"
                        placeholder="10-digit mobile number"
                        value="<?= e($formValues['mobile']) ?>"
                        class="mt-1.5 w-full rounded-xl border <?= isset($fieldErrors['mobile']) ? 'border-red-500' : 'border-[#d9d6d0]' ?> bg-[#f8f7f3]/60 px-4 py-3 text-sm text-[#171717] transition focus:border-[#1C5973] focus:bg-white focus:outline-none"
                      />
                      <p id="err-partner-mobile" class="mt-1 text-xs text-red-600 <?= isset($fieldErrors['mobile']) ? '' : 'hidden' ?>"><?= e($fieldErrors['mobile'] ?? '') ?></p>
                    </div>

                    <div>
                      <label for="partner-email" class="block text-xs font-semibold tracking-[0.06em] text-[#171717] uppercase">
                        Email Address <span class="text-red-600">*</span>
                      </label>
                      <input
                        id="partner-email"
                        name="email"
                        type="email"
                        required
                        maxlength="191"
                        placeholder="director@institute.edu.in"
                        value="<?= e($formValues['email']) ?>"
                        class="mt-1.5 w-full rounded-xl border <?= isset($fieldErrors['email']) ? 'border-red-500' : 'border-[#d9d6d0]' ?> bg-[#f8f7f3]/60 px-4 py-3 text-sm text-[#171717] transition focus:border-[#1C5973] focus:bg-white focus:outline-none"
                      />
                      <p id="err-partner-email" class="mt-1 text-xs text-red-600 <?= isset($fieldErrors['email']) ? '' : 'hidden' ?>"><?= e($fieldErrors['email'] ?? '') ?></p>
                    </div>
                  </div>

                  <div>
                    <label for="partner-address" class="block text-xs font-semibold tracking-[0.06em] text-[#171717] uppercase">
                      Complete Address <span class="text-red-600">*</span>
                    </label>
                    <textarea
                      id="partner-address"
                      name="address"
                      rows="2"
                      required
                      maxlength="500"
                      placeholder="Building, floor, street, landmark"
                      class="mt-1.5 w-full rounded-xl border <?= isset($fieldErrors['address']) ? 'border-red-500' : 'border-[#d9d6d0]' ?> bg-[#f8f7f3]/60 px-4 py-3 text-sm text-[#171717] transition focus:border-[#1C5973] focus:bg-white focus:outline-none"
                    ><?= e($formValues['address']) ?></textarea>
                    <p id="err-partner-address" class="mt-1 text-xs text-red-600 <?= isset($fieldErrors['address']) ? '' : 'hidden' ?>"><?= e($fieldErrors['address'] ?? '') ?></p>
                  </div>

                  <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                      <label for="partner-city" class="block text-xs font-semibold tracking-[0.06em] text-[#171717] uppercase">
                        City <span class="text-red-600">*</span>
                      </label>
                      <input
                        id="partner-city"
                        name="city"
                        type="text"
                        required
                        maxlength="100"
                        value="<?= e($formValues['city']) ?>"
                        class="mt-1.5 w-full rounded-xl border <?= isset($fieldErrors['city']) ? 'border-red-500' : 'border-[#d9d6d0]' ?> bg-[#f8f7f3]/60 px-4 py-3 text-sm text-[#171717] transition focus:border-[#1C5973] focus:bg-white focus:outline-none"
                      />
                      <p id="err-partner-city" class="mt-1 text-xs text-red-600 <?= isset($fieldErrors['city']) ? '' : 'hidden' ?>"><?= e($fieldErrors['city'] ?? '') ?></p>
                    </div>

                    <div>
                      <label for="partner-state" class="block text-xs font-semibold tracking-[0.06em] text-[#171717] uppercase">
                        State <span class="text-red-600">*</span>
                      </label>
                      <input
                        id="partner-state"
                        name="state"
                        type="text"
                        required
                        maxlength="100"
                        value="<?= e($formValues['state']) ?>"
                        class="mt-1.5 w-full rounded-xl border <?= isset($fieldErrors['state']) ? 'border-red-500' : 'border-[#d9d6d0]' ?> bg-[#f8f7f3]/60 px-4 py-3 text-sm text-[#171717] transition focus:border-[#1C5973] focus:bg-white focus:outline-none"
                      />
                      <p id="err-partner-state" class="mt-1 text-xs text-red-600 <?= isset($fieldErrors['state']) ? '' : 'hidden' ?>"><?= e($fieldErrors['state'] ?? '') ?></p>
                    </div>

                    <div>
                      <label for="partner-pincode" class="block text-xs font-semibold tracking-[0.06em] text-[#171717] uppercase">
                        PIN Code <span class="text-red-600">*</span>
                      </label>
                      <input
                        id="partner-pincode"
                        name="pincode"
                        type="text"
                        required
                        maxlength="10"
                        placeholder="6-digit PIN"
                        value="<?= e($formValues['pincode']) ?>"
                        class="mt-1.5 w-full rounded-xl border <?= isset($fieldErrors['pincode']) ? 'border-red-500' : 'border-[#d9d6d0]' ?> bg-[#f8f7f3]/60 px-4 py-3 text-sm text-[#171717] transition focus:border-[#1C5973] focus:bg-white focus:outline-none"
                      />
                      <p id="err-partner-pincode" class="mt-1 text-xs text-red-600 <?= isset($fieldErrors['pincode']) ? '' : 'hidden' ?>"><?= e($fieldErrors['pincode'] ?? '') ?></p>
                    </div>
                  </div>

                  <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                      <label for="partner-website" class="block text-xs font-semibold tracking-[0.06em] text-[#171717] uppercase">
                        Website <span class="text-[11px] font-normal text-[#74716c]">(optional)</span>
                      </label>
                      <input
                        id="partner-website"
                        name="website"
                        type="url"
                        maxlength="255"
                        placeholder="https://yourinstitute.in"
                        value="<?= e($formValues['website']) ?>"
                        class="mt-1.5 w-full rounded-xl border <?= isset($fieldErrors['website']) ? 'border-red-500' : 'border-[#d9d6d0]' ?> bg-[#f8f7f3]/60 px-4 py-3 text-sm text-[#171717] transition focus:border-[#1C5973] focus:bg-white focus:outline-none"
                      />
                      <p id="err-partner-website" class="mt-1 text-xs text-red-600 <?= isset($fieldErrors['website']) ? '' : 'hidden' ?>"><?= e($fieldErrors['website'] ?? '') ?></p>
                    </div>

                    <div>
                      <label for="partner-message" class="block text-xs font-semibold tracking-[0.06em] text-[#171717] uppercase">
                        Additional Message <span class="text-[11px] font-normal text-[#74716c]">(optional)</span>
                      </label>
                      <input
                        id="partner-message"
                        name="message"
                        type="text"
                        maxlength="1000"
                        placeholder="Infrastructure capacity, courses interested in, etc."
                        value="<?= e($formValues['message']) ?>"
                        class="mt-1.5 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/60 px-4 py-3 text-sm text-[#171717] transition focus:border-[#1C5973] focus:bg-white focus:outline-none"
                      />
                    </div>
                  </div>

                  <div class="rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-4">
                    <label class="flex cursor-pointer items-start gap-3">
                      <input
                        id="partner-consent"
                        name="declaration_consent"
                        type="checkbox"
                        value="1"
                        required
                        class="mt-1 size-4 shrink-0 rounded border-[#d9d6d0] text-[#1C5973] focus:ring-[#1C5973]"
                      />
                      <span class="text-xs leading-relaxed text-[#45433f]">
                        <strong>Declaration &amp; Consent:</strong> I declare that the institute information provided above is true and accurate. I understand that submitting this application does not automatically authorize our centre, and that student certificates are issued solely by <?= e($publicShell['siteName']) ?> after course completion and fee verification.
                      </span>
                    </label>
                    <p id="err-partner-declaration_consent" class="mt-1.5 text-xs text-red-600 <?= isset($fieldErrors['declaration_consent']) ? '' : 'hidden' ?>"><?= e($fieldErrors['declaration_consent'] ?? '') ?></p>
                  </div>

                  <button
                    id="partner-submit-btn"
                    type="submit"
                    class="n3-flip inline-flex h-12 w-full cursor-pointer items-center justify-center rounded-full bg-[#1C5973] px-6 text-sm font-medium text-white shadow-sm sm:w-auto sm:min-w-64"
                  >
                    <span class="n3-flip-box">
                      <span class="n3-flip-face gap-2">Submit Partner Application <i data-lucide="arrow-right" class="size-4"></i></span>
                      <span aria-hidden="true" class="n3-flip-face n3-flip-back gap-2">Submit Partner Application <i data-lucide="arrow-right" class="size-4"></i></span>
                    </span>
                  </button>
                </form>
              </div>
            </div>

            <!-- Right Rail: Portal Benefits & Existing Partners -->
            <aside class="space-y-5">
              <div class="rounded-3xl border border-[#d9d6d0] bg-white p-6">
                <p class="text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">Already Authorized?</p>
                <h3 class="mt-2 text-lg font-semibold text-[#171717]">Institute Portal Access</h3>
                <p class="mt-1.5 text-xs leading-relaxed text-[#74716c]">
                  Sign in with your assigned username and password to review student inquiries, register candidates, submit certification requests, and download receipts.
                </p>
                <a
                  href="<?= e(instituteUrl('login.php')) ?>"
                  class="mt-4 inline-flex h-11 w-full items-center justify-center gap-2 rounded-full bg-[#171717] px-5 text-sm font-medium text-white transition-colors hover:bg-[#1C5973]"
                >
                  <i data-lucide="building-2" class="size-4"></i>
                  Open Institute Login
                </a>
              </div>

              <div class="rounded-3xl border border-[#d9d6d0] bg-white p-6">
                <p class="text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">Certification Governance</p>
                <ul class="mt-3 space-y-2.5 text-xs leading-relaxed text-[#45433f]">
                  <li class="flex items-start gap-2">
                    <i data-lucide="check" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                    <span>Unique permanent Centre Code (<code class="font-mono font-semibold text-[#171717]">ACESD-ATC-XXXX</code>) and downloadable Authorization Certificate.</span>
                  </li>
                  <li class="flex items-start gap-2">
                    <i data-lucide="check" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                    <span>Course-by-course authorization controlled centrally so students enroll only in approved programs.</span>
                  </li>
                  <li class="flex items-start gap-2">
                    <i data-lucide="check" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                    <span>Multi-course &amp; partial certification fee allocation with auditable verification receipts.</span>
                  </li>
                  <li class="flex items-start gap-2">
                    <i data-lucide="check" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                    <span>Every certificate issued carries live QR verification via ACESD public registry.</span>
                  </li>
                </ul>
              </div>
            </aside>
          </div>
        </section>

        <!-- Public Authorized Institute Directory -->
        <section id="authorized-directory" class="n3-frame mx-auto max-w-360 pt-8 sm:pt-12">
          <div class="rounded-3xl border border-[#d9d6d0] bg-white p-6 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.14)] sm:p-8">
            <div class="flex flex-wrap items-end justify-between gap-4 border-b border-[#d9d6d0]/80 pb-6">
              <div>
                <p class="text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">Public Partner Registry</p>
                <h2 class="mt-1 text-2xl font-medium tracking-[-0.02em] text-[#171717] sm:text-3xl">Authorized Training Institute Directory</h2>
                <p class="mt-1.5 text-sm text-[#74716c]">
                  Search currently active ACESD Authorized Training Centres by name, centre code, city, state, or authorized course.
                </p>
              </div>
              <a href="<?= e(appUrl('verify-institute.php')) ?>" class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-4 py-2 text-xs font-semibold text-[#1C5973] transition-colors hover:border-[#1C5973]">
                <i data-lucide="shield-check" class="size-4"></i>
                Verify Authorization Status
              </a>
            </div>

            <form id="directory-search-form" method="get" action="<?= e(appUrl('become-a-partner.php')) ?>#authorized-directory" class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
              <div>
                <label for="dir-search" class="block text-[11px] font-semibold tracking-[0.06em] text-[#74716c] uppercase">Institute / Centre Code</label>
                <input
                  id="dir-search"
                  name="search"
                  type="search"
                  value="<?= e($dirSearch) ?>"
                  placeholder="Name or ACESD-ATC-..."
                  class="mt-1 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/70 px-3.5 py-2.5 text-sm focus:border-[#1C5973] focus:bg-white focus:outline-none"
                />
              </div>
              <div>
                <label for="dir-city" class="block text-[11px] font-semibold tracking-[0.06em] text-[#74716c] uppercase">City</label>
                <input
                  id="dir-city"
                  name="city"
                  type="text"
                  value="<?= e($dirCity) ?>"
                  placeholder="Filter by city"
                  class="mt-1 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/70 px-3.5 py-2.5 text-sm focus:border-[#1C5973] focus:bg-white focus:outline-none"
                />
              </div>
              <div>
                <label for="dir-state" class="block text-[11px] font-semibold tracking-[0.06em] text-[#74716c] uppercase">State</label>
                <input
                  id="dir-state"
                  name="state"
                  type="text"
                  value="<?= e($dirState) ?>"
                  placeholder="Filter by state"
                  class="mt-1 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/70 px-3.5 py-2.5 text-sm focus:border-[#1C5973] focus:bg-white focus:outline-none"
                />
              </div>
              <div>
                <label for="dir-course" class="block text-[11px] font-semibold tracking-[0.06em] text-[#74716c] uppercase">Authorized Course</label>
                <select
                  id="dir-course"
                  name="course_id"
                  class="mt-1 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/70 px-3.5 py-2.5 text-sm focus:border-[#1C5973] focus:bg-white focus:outline-none"
                >
                  <option value="0">All Authorized Courses</option>
                  <?php foreach ($allCourses as $cRow): ?>
                    <option value="<?= (int)$cRow['id'] ?>" <?= $dirCourseId === (int)$cRow['id'] ? 'selected' : '' ?>>
                      <?= e($cRow['title']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="flex items-end gap-2">
                <button type="submit" class="inline-flex h-10.5 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-[#1C5973] px-4 text-sm font-medium text-white transition hover:bg-[#17485d]">
                  <i data-lucide="search" class="size-4"></i>
                  Search
                </button>
                <a href="<?= e(appUrl('become-a-partner.php')) ?>#authorized-directory" id="dir-reset-btn" class="inline-flex h-10.5 items-center justify-center rounded-xl border border-[#d9d6d0] bg-white px-3 text-xs font-medium text-[#74716c] hover:text-[#171717]">
                  Reset
                </a>
              </div>
            </form>

            <div id="directory-results" class="mt-6 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
              <?php if (empty($directoryInstitutes)): ?>
                <div class="col-span-full rounded-2xl border border-dashed border-[#d9d6d0] bg-[#f8f7f3]/60 p-8 text-center">
                  <p class="text-sm font-medium text-[#171717]">No active authorized training institutes match your filters right now.</p>
                  <p class="mt-1 text-xs text-[#74716c]">Try clearing filters or apply above to authorize your training institute in this city.</p>
                </div>
              <?php else: ?>
                <?php foreach ($directoryInstitutes as $inst): ?>
                  <article class="flex flex-col justify-between rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3]/45 p-5 transition-shadow hover:shadow-md">
                    <div>
                      <div class="flex items-start justify-between gap-2">
                        <span class="inline-flex items-center rounded-full border border-[#1C5973]/25 bg-[#1C5973]/10 px-2.5 py-0.5 font-mono text-[11px] font-semibold text-[#1C5973]">
                          <?= e($inst['centre_code'] ?? '') ?>
                        </span>
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700">
                          <span class="size-1.5 rounded-full bg-emerald-600"></span>
                          Active Partner
                        </span>
                      </div>
                      <h3 class="mt-3 text-lg font-semibold text-[#171717]"><?= e($inst['centre_name']) ?></h3>
                      <p class="mt-1 flex items-center gap-1.5 text-xs text-[#74716c]">
                        <i data-lucide="map-pin" class="size-3.5 shrink-0 text-[#1C5973]"></i>
                        <span><?= e(implode(', ', array_filter([$inst['city'] ?? '', $inst['state'] ?? '']))) ?: 'India' ?></span>
                      </p>
                      <?php if (!empty($inst['authorized_courses'])): ?>
                        <div class="mt-3 flex flex-wrap gap-1.5">
                          <?php foreach (array_slice((array)$inst['authorized_courses'], 0, 4) as $ac): ?>
                            <span class="rounded-lg border border-[#d9d6d0] bg-white px-2 py-0.5 text-[11px] font-medium text-[#45433f]">
                              <?= e($ac['title']) ?>
                            </span>
                          <?php endforeach; ?>
                          <?php if (count((array)$inst['authorized_courses']) > 4): ?>
                            <span class="rounded-lg bg-[#d9d6d0]/50 px-2 py-0.5 text-[11px] font-medium text-[#74716c]">
                              +<?= count((array)$inst['authorized_courses']) - 4 ?> more
                            </span>
                          <?php endif; ?>
                        </div>
                      <?php endif; ?>
                    </div>

                    <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-[#d9d6d0]/70 pt-4">
                      <a
                        href="<?= e(appUrl('enroll.php?centre_id=' . (int)$inst['id'])) ?>"
                        class="inline-flex h-9.5 flex-1 items-center justify-center gap-1.5 rounded-full bg-[#1C5973] px-3.5 text-xs font-medium text-white transition hover:bg-[#17485d]"
                      >
                        Register at this Institute
                        <i data-lucide="arrow-right" class="size-3.5"></i>
                      </a>
                      <?php if (!empty($inst['centre_code'])): ?>
                        <a
                          href="<?= e(appUrl('verify-institute.php?code=' . urlencode((string)$inst['centre_code']))) ?>"
                          class="inline-flex h-9.5 items-center justify-center rounded-full border border-[#d9d6d0] bg-white px-3 text-xs font-medium text-[#171717] hover:border-[#1C5973]"
                          title="Verify Partner Authorization"
                        >
                          Verify
                        </a>
                      <?php endif; ?>
                    </div>
                  </article>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>
        </section>

        <!-- Centered Professional Application Success Modal -->
        <div
          id="partner-success-modal"
          class="<?= $submissionResult ? 'flex ' : 'hidden ' ?>fixed inset-0 z-50 items-center justify-center bg-[#171717]/60 p-4 backdrop-blur-sm"
          role="dialog"
          aria-modal="true"
          aria-labelledby="partner-modal-title"
        >
          <div class="relative w-full max-w-lg overflow-hidden rounded-3xl border border-[#d9d6d0] bg-white shadow-[0_28px_64px_-20px_rgba(23,23,23,0.45)]">
            <div class="relative bg-[#1C5973] px-6 py-6 text-white sm:px-7">
              <button
                type="button"
                data-close-partner-modal
                aria-label="Close confirmation dialog"
                class="absolute top-4 right-4 grid size-9 cursor-pointer place-items-center rounded-full bg-white/15 text-white transition hover:bg-white/25"
              >
                <i data-lucide="x" class="size-4"></i>
              </button>
              <div class="flex items-center gap-3.5 pr-10">
                <div class="grid size-12 shrink-0 place-items-center rounded-2xl bg-white/15 ring-1 ring-white/25">
                  <i data-lucide="check-circle-2" class="size-6 text-white"></i>
                </div>
                <div>
                  <p class="text-[11px] font-semibold tracking-[0.14em] text-white/80 uppercase">Application Received</p>
                  <h2 id="partner-modal-title" class="mt-0.5 text-xl font-semibold tracking-[-0.015em] text-white sm:text-2xl">
                    Partner Application Submitted
                  </h2>
                </div>
              </div>
            </div>

            <div class="space-y-5 p-6 sm:p-7">
              <p id="partner-modal-message" class="text-sm leading-relaxed text-[#45433f]">
                <?php if ($submissionResult): ?>
                  Thank you. Your authorization application for <strong><?= e($submissionResult['institute_name']) ?></strong> has been received and queued for review by the ACESD Administration team.
                <?php endif; ?>
              </p>

              <div class="rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <p class="text-[11px] font-semibold tracking-[0.08em] text-[#74716c] uppercase">Application Reference No.</p>
                    <p id="partner-modal-ref" class="mt-1 font-mono text-lg font-bold tracking-wide text-[#1C5973]">
                      <?= e($submissionResult['inquiry_no'] ?? 'INST-XXXX') ?>
                    </p>
                  </div>
                  <div class="flex items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">
                      <span class="size-1.5 rounded-full bg-amber-600"></span>
                      Pending Review
                    </span>
                    <button
                      type="button"
                      id="partner-modal-copy-btn"
                      class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-white px-3 text-xs font-medium text-[#171717] transition hover:border-[#1C5973] hover:text-[#1C5973]"
                    >
                      <i data-lucide="copy" class="size-3.5"></i>
                      <span>Copy Ref</span>
                    </button>
                  </div>
                </div>
              </div>

              <div class="flex items-start gap-2.5 rounded-xl border border-[#1C5973]/15 bg-[#1C5973]/5 px-4 py-3 text-xs leading-relaxed text-[#45433f]">
                <i data-lucide="shield-check" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                <span>
                  Please save your Reference No. Submitting this form does not automatically authorize an institute; once verified, ACESD will activate your official Centre Code and Institute Portal credentials.
                </span>
              </div>

              <div class="flex flex-wrap items-center justify-end gap-3 border-t border-[#d9d6d0]/70 pt-4">
                <a
                  href="<?= e(appUrl('become-a-partner.php')) ?>"
                  class="inline-flex h-10.5 items-center justify-center rounded-full border border-[#d9d6d0] bg-white px-4.5 text-sm font-medium text-[#171717] transition hover:border-[#1C5973]"
                >
                  Submit Another Inquiry
                </a>
                <a
                  href="<?= e(appUrl('')) ?>"
                  class="inline-flex h-10.5 items-center justify-center gap-1.5 rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-4.5 text-sm font-medium text-[#171717] transition hover:border-[#1C5973]"
                >
                  Homepage
                </a>
                <button
                  type="button"
                  data-close-partner-modal
                  class="inline-flex h-10.5 cursor-pointer items-center justify-center gap-1.5 rounded-full bg-[#1C5973] px-5 text-sm font-medium text-white transition hover:bg-[#17485d]"
                >
                  <span>Done</span>
                  <i data-lucide="check" class="size-4"></i>
                </button>
              </div>
            </div>
          </div>
        </div>
      </main>

      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>

    <script id="acesd-public-config" type="application/json"><?= json_encode($publicConfig, JSON_UNESCAPED_SLASHES) ?></script>
  </body>
</html>
