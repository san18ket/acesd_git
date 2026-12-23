<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';
require_once INCLUDES_PATH . '/student_registration_form.php';

$preselectCentreId = isset($_GET['centre_id']) && ctype_digit((string)$_GET['centre_id']) ? (int)$_GET['centre_id'] : 0;
$preselectCourseId = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;

$selectedCourse = $preselectCourseId > 0 ? getActiveCourseBySlugOrId('', $preselectCourseId) : null;
$courseNotFound = ($preselectCourseId > 0 && !$selectedCourse);
if ($courseNotFound) {
    http_response_code(404);
}

$formValues       = defaultStudentRegValues($preselectCentreId, $selectedCourse ? (int)$selectedCourse['id'] : 0);
$fieldErrors      = [];
$formError        = '';
$submissionResult = null;

if (isset($_SESSION['enroll_submission_flash']) && is_array($_SESSION['enroll_submission_flash'])) {
    $submissionResult = $_SESSION['enroll_submission_flash'];
    unset($_SESSION['enroll_submission_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$courseNotFound) {
    $res = handleStudentRegistrationSubmit($_POST, $_FILES, 'public', 0, 0);
    if (!empty($res['success'])) {
        $_SESSION['enroll_submission_flash'] = [
            'application_no' => (string)$res['application_no'],
            'full_name'      => (string)$res['full_name'],
            'course_title'   => (string)$res['course_title'],
            'centre_label'   => (string)$res['centre_label'],
        ];
        $redirectParams = [];
        if ($preselectCourseId > 0) {
            $redirectParams['id'] = $preselectCourseId;
        }
        if ($preselectCentreId > 0) {
            $redirectParams['centre_id'] = $preselectCentreId;
        }
        $redirectUrl = appUrl('enroll.php' . (!empty($redirectParams) ? '?' . http_build_query($redirectParams) : ''));
        header('Location: ' . $redirectUrl, true, 303);
        exit;
    } else {
        $formValues = (array)($res['values'] ?? $formValues);
        $code = (int)($res['code'] ?? 422);
        if ($code === 429 && !empty($res['retry_after'])) {
            header('Retry-After: ' . (int)$res['retry_after']);
        }
        http_response_code($code);
        $fieldErrors = (array)($res['errors'] ?? []);
        $formError   = (string)($res['message'] ?? 'Unable to submit registration.');
    }
}

$activePublicPage = 'enroll';
$publicShell      = getPublicShellState($selectedCourse ? (int)$selectedCourse['id'] : null);
$siteName         = $publicShell['siteName'];
$publicConfig     = $publicShell['publicConfig'];

$pageTitle       = $courseNotFound ? ('Course Unavailable — ' . $siteName) : ('Student Registration — ' . $siteName);
$metaDescription = 'Register for ACESD certification training through an Authorized Training Institute.';
?>
<!doctype html>
<html lang="en"<?= function_exists('getPublicThemeAttr') ? getPublicThemeAttr() : '' ?>>
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" type="image/jpeg" href="<?= e($publicShell['logoAssetUrl']) ?>" />
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($metaDescription) ?>" />
    <meta name="theme-color" content="#0B1F3A" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  </head>
  <body class="min-h-screen bg-[#f4f7fb] text-[#0f172a] antialiased">
    <div class="n3-root acesd-home-shell acesd-partner-shell relative isolate flex min-h-screen w-full flex-col overflow-x-clip">
      <?php require INCLUDES_PATH . '/public_header.php'; ?>

      <main class="relative flex-1 py-4 sm:py-6 lg:py-7">
        <div aria-hidden="true" class="acesd-partner-mesh pointer-events-none absolute inset-0 -z-10"></div>

        <?php if ($courseNotFound): ?>
          <section class="mx-auto w-full max-w-360 px-3 sm:px-5 lg:px-7 py-6 sm:py-10">
            <div class="acesd-partner-card mx-auto max-w-xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-[0_24px_60px_-28px_rgba(11,31,58,0.28)]">
              <div aria-hidden="true" class="h-1 w-full bg-gradient-to-r from-[#0B1F3A] via-[#1C5973] to-[#2B82A4]"></div>
              <div class="p-7 text-center sm:p-10">
                <div class="mx-auto grid size-14 place-items-center rounded-2xl bg-[#1C5973]/10 text-[#1C5973]">
                  <i data-lucide="alert-circle" class="size-7"></i>
                </div>
                <h1 class="mt-5 text-2xl font-bold tracking-[-0.02em] text-[#0B1F3A] sm:text-3xl">Course Unavailable</h1>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">
                  This course could not be found or is not currently open for registration. Please select an active authorized course.
                </p>
                <div class="mt-7 flex flex-col justify-center gap-2.5 sm:flex-row sm:flex-wrap sm:gap-3">
                  <a href="<?= e(appUrl('enroll.php')) ?>" class="acesd-partner-pill-primary inline-flex min-h-11 items-center justify-center rounded-xl bg-gradient-to-r from-[#0B1F3A] to-[#1C5973] px-6 text-sm font-semibold text-white shadow-xs transition hover:opacity-95">Open Student Registration</a>
                  <a href="<?= e(appUrl('')) ?>" class="acesd-partner-pill-secondary inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-6 text-sm font-semibold text-[#0B1F3A] transition hover:border-[#1C5973] hover:text-[#1C5973]">Return to Homepage</a>
                </div>
              </div>
            </div>
          </section>
        <?php else: ?>
          <section id="enroll-apply-section" class="mx-auto w-full max-w-360 px-3 sm:px-5 lg:px-7">
            <!-- Compact Breadcrumb Row -->
            <div class="mb-3.5 flex items-center justify-between gap-2 sm:mb-4">
              <nav aria-label="Breadcrumb" class="flex min-w-0 items-center gap-1.5 text-xs font-medium text-slate-500 sm:text-[13px]">
                <a href="<?= e(appUrl('')) ?>" class="shrink-0 transition-colors hover:text-[#1C5973]">Home</a>
                <span aria-hidden="true">/</span>
                <span class="truncate font-semibold text-[#0B1F3A]" aria-current="page">Register Student</span>
              </nav>

              <a
                href="<?= e(appUrl('')) ?>"
                class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-full border border-slate-200 bg-white/90 px-3.5 text-xs font-semibold text-[#0B1F3A] shadow-2xs transition-colors hover:border-[#1C5973] hover:text-[#1C5973]"
              >
                <i data-lucide="arrow-left" class="size-3.5"></i>
                <span>Back to Home</span>
              </a>
            </div>

            <!-- Clean Full-Width Form Card (NO Sidebar — Light Theme-Matching Header + Balanced Wide Grid) -->
            <div id="enroll-form-card" class="acesd-partner-card scroll-mt-24 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-[0_24px_60px_-28px_rgba(11,31,58,0.28)] sm:rounded-3xl">

              <!-- Slim Top Brand Accent Bar -->
              <div aria-hidden="true" class="h-1 w-full bg-gradient-to-r from-[#0B1F3A] via-[#1C5973] to-[#2B82A4]"></div>

              <!-- Light Theme-Matching Header Band -->
              <div class="acesd-partner-header flex flex-col gap-4 border-b border-slate-200/90 px-4 py-4.5 sm:flex-row sm:items-center sm:justify-between sm:px-7 sm:py-5 lg:px-8">
                <div class="flex items-start gap-3.5 sm:items-center">
                  <div class="acesd-logo-badge flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-slate-200/90 bg-white p-1 shadow-xs sm:size-12">
                    <img src="<?= e($publicShell['logoAssetUrl']) ?>" alt="<?= e($publicShell['siteName']) ?> Logo" class="size-full object-contain mix-blend-multiply" />
                  </div>
                  <div class="min-w-0">
                    <p class="acesd-partner-eyebrow inline-flex items-center gap-1.5 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-2.5 py-0.5 text-[10.5px] font-semibold tracking-[0.09em] text-[#1C5973] uppercase">
                      <span class="size-1.5 shrink-0 rounded-full bg-[#1C5973]" aria-hidden="true"></span>
                      Official Student Registration
                    </p>
                    <h1 class="mt-1 text-xl leading-tight font-bold tracking-[-0.025em] text-[#0B1F3A] sm:text-2xl">
                      Register for <?= e($siteName) ?> Training
                    </h1>
                    <p class="mt-0.5 text-xs text-slate-600 sm:text-[13px]">
                      Select an Authorized Training Institute and course below. Your inquiry is verified before enrollment.
                    </p>
                  </div>
                </div>

                <!-- Compact Action Pills (Desktop/Tablet Right Side) -->
                <div class="hidden shrink-0 items-center gap-2 sm:flex">
                  <a
                    href="<?= e(appUrl('courses.php')) ?>"
                    class="acesd-partner-pill-secondary inline-flex min-h-9.5 items-center gap-1.5 rounded-xl border border-slate-300/90 bg-white px-3.5 text-xs font-semibold whitespace-nowrap text-[#0B1F3A] shadow-2xs transition hover:border-[#1C5973] hover:text-[#1C5973]"
                  >
                    <i data-lucide="book-open" class="size-3.5 text-[#1C5973]"></i>
                    <span>All Courses</span>
                  </a>
                  <a
                    href="<?= e(instituteUrl('login.php')) ?>"
                    class="acesd-partner-pill-primary inline-flex min-h-9.5 items-center gap-1.5 rounded-xl bg-gradient-to-r from-[#0B1F3A] to-[#1C5973] px-3.5 text-xs font-semibold whitespace-nowrap text-white shadow-xs transition hover:opacity-95"
                  >
                    <i data-lucide="building-2" class="size-3.5"></i>
                    <span>Institute Login</span>
                  </a>
                </div>
              </div>

              <!-- Thin Horizontal 4-Section Indicator Strip (Laptop & Tablet Only) -->
              <div class="acesd-partner-steps hidden grid-cols-4 border-b border-slate-200/80 bg-slate-50/80 px-7 py-3 md:grid lg:px-8" aria-hidden="true">
                <div class="flex items-center gap-2 text-xs font-semibold text-[#0B1F3A]">
                  <span class="grid size-6 shrink-0 place-items-center rounded-full bg-[#0B1F3A] font-mono text-[10.5px] font-bold text-white">01</span>
                  <span class="truncate">Institute &amp; Course</span>
                </div>
                <div class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                  <span class="grid size-6 shrink-0 place-items-center rounded-full bg-[#1C5973]/12 font-mono text-[10.5px] font-bold text-[#1C5973]">02</span>
                  <span class="truncate">Personal &amp; Photo</span>
                </div>
                <div class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                  <span class="grid size-6 shrink-0 place-items-center rounded-full bg-[#1C5973]/12 font-mono text-[10.5px] font-bold text-[#1C5973]">03</span>
                  <span class="truncate">Address Details</span>
                </div>
                <div class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                  <span class="grid size-6 shrink-0 place-items-center rounded-full bg-[#1C5973]/12 font-mono text-[10.5px] font-bold text-[#1C5973]">04</span>
                  <span class="truncate">Declaration &amp; Submit</span>
                </div>
              </div>

              <!-- Full-Width Spacious Form Workspace -->
              <div class="enroll-wide-form p-3.5 sm:p-6 lg:p-7 xl:p-8">
                <?php
                  $enrollActionQs = array_filter([
                      'id'        => $preselectCourseId > 0 ? $preselectCourseId : null,
                      'centre_id' => $preselectCentreId > 0 ? $preselectCentreId : null,
                  ]);
                  $enrollActionUrl = appUrl('enroll.php' . (!empty($enrollActionQs) ? '?' . http_build_query($enrollActionQs) : ''));
                ?>
                <?= renderStudentRegistrationForm([
                    'action_url'   => $enrollActionUrl,
                    'csrf_token'   => $publicConfig['csrfToken'],
                    'context'      => 'public',
                    'values'       => $formValues,
                    'errors'       => $fieldErrors,
                    'form_error'   => $formError,
                    'submit_label' => 'Submit Registration Inquiry',
                ]) ?>
              </div>
            </div>

            <!-- Compact Secondary Links Below Form (Mobile Only — moved to Header Band on sm+) -->
            <div class="mt-4 flex flex-col items-center justify-between gap-2 rounded-2xl border border-slate-200/80 bg-white/85 px-4 py-3 text-center text-xs text-slate-600 backdrop-blur-xs sm:hidden">
              <p class="m-0">
                Authorized Training Partner?
                <a href="<?= e(instituteUrl('login.php')) ?>" class="font-bold text-[#1C5973] hover:underline">Institute Login &rarr;</a>
              </p>
              <a
                href="<?= e(appUrl('courses.php')) ?>"
                class="inline-flex min-h-9 items-center gap-1.5 font-semibold text-[#0B1F3A] transition-colors hover:text-[#1C5973]"
              >
                <i data-lucide="book-open" class="size-3.5 text-[#1C5973]"></i>
                <span>Browse All Courses</span>
              </a>
            </div>
          </section>
        <?php endif; ?>

        <!-- Centered Professional Student Registration Success Modal -->
        <div
          id="enroll-success-modal"
          class="<?= $submissionResult ? 'flex ' : 'hidden ' ?>fixed inset-0 z-50 items-center justify-center bg-[#0B1F3A]/65 p-4 backdrop-blur-sm"
          role="dialog"
          aria-modal="true"
          aria-labelledby="enroll-modal-title"
        >
          <div class="relative w-full max-w-lg overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-[0_28px_64px_-20px_rgba(11,31,58,0.5)]">
            <div class="relative border-b-[3px] border-[#D4A843] bg-[#0B1F3A] px-5 py-5 text-white sm:px-7 sm:py-6">
              <button
                type="button"
                data-close-enroll-modal
                aria-label="Close confirmation dialog"
                class="absolute top-4 right-4 grid size-9 cursor-pointer place-items-center rounded-full bg-white/15 text-white transition hover:bg-white/25"
              >
                <i data-lucide="x" class="size-4"></i>
              </button>
              <div class="flex items-center gap-3.5 pr-10">
                <div class="grid size-11 shrink-0 place-items-center rounded-2xl bg-white/12 text-[#86efac] ring-1 ring-white/20 sm:size-12">
                  <i data-lucide="check-circle-2" class="size-6"></i>
                </div>
                <div>
                  <p id="enroll-modal-kicker" class="text-[10.5px] font-semibold tracking-[0.14em] text-slate-300 uppercase">Registration Recorded</p>
                  <h2 id="enroll-modal-title" class="mt-0.5 text-lg font-bold tracking-[-0.015em] text-white sm:text-xl">
                    Student Registration Submitted
                  </h2>
                </div>
              </div>
            </div>

            <div class="space-y-4 p-5 sm:space-y-5 sm:p-7">
              <p id="enroll-modal-message" class="text-sm leading-relaxed text-slate-600">
                <?php if ($submissionResult): ?>
                  Thank you, <strong class="text-[#0B1F3A]"><?= e($submissionResult['full_name']) ?></strong>. Your registration inquiry for <strong class="text-[#0B1F3A]"><?= e($submissionResult['course_title']) ?></strong> has been sent to <strong class="text-[#0B1F3A]"><?= e($submissionResult['centre_label']) ?></strong>.
                <?php endif; ?>
              </p>

              <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <p id="enroll-modal-ref-label" class="text-[10.5px] font-bold tracking-[0.08em] text-slate-500 uppercase">Application Reference No.</p>
                    <p id="enroll-modal-ref" class="mt-1 font-mono text-lg font-bold tracking-wide text-[#0B1F3A]">
                      <?= e($submissionResult['application_no'] ?? 'APP-XXXX') ?>
                    </p>
                  </div>
                  <div class="flex flex-wrap items-center gap-2">
                    <span id="enroll-modal-status-badge" class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">
                      <span class="size-1.5 rounded-full bg-amber-600"></span>
                      <span>Pending Verification</span>
                    </span>
                    <button
                      type="button"
                      id="enroll-modal-copy-btn"
                      class="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3 text-xs font-semibold text-[#0B1F3A] transition hover:border-[#1C5973] hover:text-[#1C5973]"
                    >
                      <i data-lucide="copy" class="size-3.5"></i>
                      <span>Copy Ref</span>
                    </button>
                  </div>
                </div>
                <div class="mt-3 border-t border-slate-200/80 pt-3">
                  <p class="text-[10.5px] font-bold tracking-[0.08em] text-slate-500 uppercase">Selected Course</p>
                  <p id="enroll-modal-course" class="mt-0.5 text-sm font-semibold text-[#0B1F3A]">
                    <?= e($submissionResult['course_title'] ?? '') ?>
                  </p>
                </div>
              </div>

              <div class="flex items-start gap-2.5 rounded-xl border border-[#1C5973]/18 bg-[#1C5973]/6 px-4 py-3 text-xs leading-relaxed text-slate-600">
                <i data-lucide="shield-check" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                <span id="enroll-modal-note">
                  Please save your Reference No. The Authorized Training Institute will review your details and issue your official ACESD Student ID.
                </span>
              </div>

              <div class="flex flex-wrap items-center justify-end gap-3 border-t border-slate-200/80 pt-4">
                <a
                  href="<?= e(appUrl('')) ?>"
                  class="inline-flex min-h-10.5 items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 px-5 text-sm font-semibold text-[#0B1F3A] transition hover:border-[#1C5973] hover:text-[#1C5973]"
                >
                  Homepage
                </a>
                <button
                  type="button"
                  data-close-enroll-modal
                  class="inline-flex min-h-10.5 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-[#0B1F3A] to-[#1C5973] px-6 text-sm font-semibold text-white transition hover:opacity-95"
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
