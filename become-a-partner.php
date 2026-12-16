<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';
require_once INCLUDES_PATH . '/institute_registration_form.php';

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

// Shared institute registration handler
$formValues       = defaultInstituteFormValues();
$fieldErrors      = [];
$formError        = '';
$submissionResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['partner_apply_fallback'])) {
    $res = handleInstituteRegistrationSubmit($_POST, $_FILES, 'public');
    $formValues = (array)($res['values'] ?? $formValues);
    if (!empty($res['success'])) {
        $submissionResult = [
            'inquiry_no'     => (string)$res['inquiry_no'],
            'institute_name' => (string)$res['institute_name'],
        ];
    } else {
        $code = (int)($res['code'] ?? 422);
        if ($code === 429 && !empty($res['retry_after'])) {
            header('Retry-After: ' . (int)$res['retry_after']);
        }
        http_response_code($code);
        $fieldErrors = (array)($res['errors'] ?? []);
        $formError   = (string)($res['message'] ?? 'Unable to submit partner application.');
    }
}

$publicConfig = $publicShell['publicConfig'];
$publicConfig['partnerApiUrl'] = appUrl('api/partner.php');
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
                <div class="border-b border-[#d9d6d0]/80 pb-5 mb-6">
                  <p class="text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">New Partner Application</p>
                  <h2 class="mt-1 text-2xl font-medium tracking-[-0.02em] text-[#171717]">Institute Authorization Inquiry Form</h2>
                  <p class="mt-1 text-xs leading-relaxed text-[#74716c]">
                    All applications undergo manual verification by ACESD Administration before an official centre code and Institute Portal account are activated.
                  </p>
                </div>

                <?= renderInstituteRegistrationForm([
                    'action_url'   => appUrl('become-a-partner.php') . '#partner-apply-section',
                    'csrf_token'   => $publicConfig['csrfToken'],
                    'values'       => $formValues,
                    'errors'       => $fieldErrors,
                    'form_error'   => $formError,
                    'context'      => 'public',
                    'submit_label' => 'Submit Partner Application',
                ]) ?>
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
