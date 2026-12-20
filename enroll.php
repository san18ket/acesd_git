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
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  </head>
  <body class="min-h-screen bg-[#f8f7f3] text-[#171717]">
    <div class="n3-root n3-bg w-full antialiased text-[#171717]">
      <?php require INCLUDES_PATH . '/public_header.php'; ?>

      <main class="pb-16 sm:pb-24">
        <?php if ($courseNotFound): ?>
          <section class="n3-frame mx-auto max-w-360 pt-10 pb-16 sm:pt-14">
            <div class="mx-auto max-w-xl rounded-3xl border border-[#d9d6d0] bg-white p-8 text-center shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)] sm:p-10">
              <div class="mx-auto grid size-14 place-items-center rounded-2xl bg-[#1C5973]/10 text-[#1C5973]">
                <i data-lucide="alert-circle" class="size-7"></i>
              </div>
              <h1 class="mt-5 text-2xl font-medium tracking-[-0.02em] text-[#171717] sm:text-3xl">Course Unavailable</h1>
              <p class="mt-3 text-sm leading-relaxed text-[#74716c]">
                This course could not be found or is not currently open for registration. Please select an active authorized course.
              </p>
              <div class="mt-7 flex flex-wrap items-center justify-center gap-3">
                <a href="<?= e(appUrl('enroll.php')) ?>" class="inline-flex h-11 items-center rounded-full bg-[#1C5973] px-6 text-sm font-medium text-white">Open Student Registration</a>
                <a href="<?= e(appUrl('')) ?>" class="inline-flex h-11 items-center rounded-full border border-[#d9d6d0] bg-white px-6 text-sm font-medium text-[#171717]">Return to Homepage</a>
              </div>
            </div>
          </section>
        <?php else: ?>
          <section class="n3-frame mx-auto max-w-360 pt-6 pb-8 sm:pt-10 sm:pb-10">
            <div class="flex flex-wrap items-center justify-between gap-4">
              <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 text-xs font-medium text-[#74716c] sm:text-sm">
                <a href="<?= e(appUrl('')) ?>" class="transition-colors hover:text-[#1C5973]">Home</a>
                <span aria-hidden="true">/</span>
                <a href="<?= e(appUrl('become-a-partner.php#authorized-directory')) ?>" class="transition-colors hover:text-[#1C5973]">Authorized Institutes</a>
                <span aria-hidden="true">/</span>
                <span class="font-semibold text-[#171717]" aria-current="page">Register Student</span>
              </nav>

              <div class="flex flex-wrap items-center gap-2">
                <a href="<?= e(appUrl('become-a-partner.php#authorized-directory')) ?>" class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-white/80 px-3.5 py-1.5 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]">
                  <i data-lucide="building-2" class="size-3.5"></i>
                  Authorized Institutes
                </a>
                <a href="<?= e(appUrl('courses.php')) ?>" class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-white/80 px-3.5 py-1.5 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]">
                  <i data-lucide="arrow-left" class="size-3.5"></i>
                  All Courses
                </a>
              </div>
            </div>

            <div class="mt-6 max-w-3xl">
              <p class="inline-flex items-center gap-2 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-3.5 py-1 text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">
                <i data-lucide="award" class="size-3.5"></i>
                Official Student Registration
              </p>
              <h1 class="mt-3 text-3xl leading-[1.12] font-medium tracking-[-0.03em] text-[#171717] sm:text-4xl">
                Register for ACESD Certification Training
              </h1>
              <p class="mt-2.5 text-sm leading-relaxed text-[#74716c] sm:text-base">
                Select an ACESD Authorized Training Institute and course below. Your registration enters Student Inquiries for verification and enrollment.
              </p>
            </div>

            <div class="mt-8 grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_340px]">
              <div class="min-w-0">
                <div id="enroll-form-card" class="scroll-mt-24 rounded-3xl border border-[#d9d6d0] bg-white p-5 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)] sm:p-7">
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

              <aside class="space-y-5">
                <div class="rounded-3xl border border-[#d9d6d0] bg-white p-6">
                  <p class="text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">How Certification Works</p>
                  <ol class="mt-4 space-y-3.5 text-xs text-[#4a4845]">
                    <li class="flex items-start gap-2.5">
                      <span class="grid size-6 shrink-0 place-items-center rounded-full bg-[#1C5973] text-[11px] font-bold text-white">1</span>
                      <span>Submit your registration inquiry for an ACESD Authorized Training Institute.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                      <span class="grid size-6 shrink-0 place-items-center rounded-full bg-[#1C5973] text-[11px] font-bold text-white">2</span>
                      <span>The institute verifies your inquiry and generates your official ACESD Student ID.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                      <span class="grid size-6 shrink-0 place-items-center rounded-full bg-[#1C5973] text-[11px] font-bold text-white">3</span>
                      <span>Complete your course training and receive an official QR-verifiable physical ACESD certificate.</span>
                    </li>
                  </ol>
                </div>

                <div class="rounded-3xl border border-[#d9d6d0] bg-white p-6">
                  <p class="text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">Institute Portal</p>
                  <p class="mt-2 text-xs leading-relaxed text-[#74716c]">Authorized Training Partners can sign in to approve student inquiries and manage certificate requests.</p>
                  <a href="<?= e(instituteUrl('login.php')) ?>" class="mt-4 inline-flex h-10 w-full items-center justify-center gap-2 rounded-full border border-[#1C5973]/25 bg-[#1C5973]/8 px-4 text-xs font-semibold text-[#1C5973] hover:bg-[#1C5973] hover:text-white">
                    <i data-lucide="building-2" class="size-3.5"></i>
                    Open Institute Login
                  </a>
                </div>
              </aside>
            </div>
          </section>
        <?php endif; ?>

        <!-- Centered Professional Student Registration Success Modal -->
        <div
          id="enroll-success-modal"
          class="<?= $submissionResult ? 'flex ' : 'hidden ' ?>fixed inset-0 z-50 items-center justify-center bg-[#171717]/60 p-4 backdrop-blur-sm"
          role="dialog"
          aria-modal="true"
          aria-labelledby="enroll-modal-title"
        >
          <div class="relative w-full max-w-lg overflow-hidden rounded-3xl border border-[#d9d6d0] bg-white shadow-[0_28px_64px_-20px_rgba(23,23,23,0.45)]">
            <div class="relative bg-[#1C5973] px-6 py-6 text-white sm:px-7">
              <button
                type="button"
                data-close-enroll-modal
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
                  <p id="enroll-modal-kicker" class="text-[11px] font-semibold tracking-[0.14em] text-white/80 uppercase">Registration Recorded</p>
                  <h2 id="enroll-modal-title" class="mt-0.5 text-xl font-semibold tracking-[-0.015em] text-white sm:text-2xl">
                    Student Registration Submitted
                  </h2>
                </div>
              </div>
            </div>

            <div class="space-y-5 p-6 sm:p-7">
              <p id="enroll-modal-message" class="text-sm leading-relaxed text-[#45433f]">
                <?php if ($submissionResult): ?>
                  Thank you, <strong><?= e($submissionResult['full_name']) ?></strong>. Your registration inquiry for <strong><?= e($submissionResult['course_title']) ?></strong> has been sent to <strong><?= e($submissionResult['centre_label']) ?></strong>.
                <?php endif; ?>
              </p>

              <div class="rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <p id="enroll-modal-ref-label" class="text-[11px] font-semibold tracking-[0.08em] text-[#74716c] uppercase">Application Reference No.</p>
                    <p id="enroll-modal-ref" class="mt-1 font-mono text-lg font-bold tracking-wide text-[#1C5973]">
                      <?= e($submissionResult['application_no'] ?? 'APP-XXXX') ?>
                    </p>
                  </div>
                  <div class="flex items-center gap-2">
                    <span id="enroll-modal-status-badge" class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">
                      <span class="size-1.5 rounded-full bg-amber-600"></span>
                      <span>Pending Verification</span>
                    </span>
                    <button
                      type="button"
                      id="enroll-modal-copy-btn"
                      class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-white px-3 text-xs font-medium text-[#171717] transition hover:border-[#1C5973] hover:text-[#1C5973]"
                    >
                      <i data-lucide="copy" class="size-3.5"></i>
                      <span>Copy Ref</span>
                    </button>
                  </div>
                </div>
                <div class="mt-3 border-t border-[#d9d6d0]/70 pt-3">
                  <p class="text-[11px] font-semibold tracking-[0.08em] text-[#74716c] uppercase">Selected Course</p>
                  <p id="enroll-modal-course" class="mt-0.5 text-sm font-semibold text-[#171717]">
                    <?= e($submissionResult['course_title'] ?? '') ?>
                  </p>
                </div>
              </div>

              <div class="flex items-start gap-2.5 rounded-xl border border-[#1C5973]/15 bg-[#1C5973]/5 px-4 py-3 text-xs leading-relaxed text-[#45433f]">
                <i data-lucide="shield-check" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                <span id="enroll-modal-note">
                  Please save your Reference No. The Authorized Training Institute will review your details and issue your official ACESD Student ID.
                </span>
              </div>

              <div class="flex flex-wrap items-center justify-end gap-3 border-t border-[#d9d6d0]/70 pt-4">
                <a
                  href="<?= e(appUrl('')) ?>"
                  class="inline-flex h-10.5 items-center justify-center gap-1.5 rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-5 text-sm font-medium text-[#171717] transition hover:border-[#1C5973] hover:text-[#1C5973]"
                >
                  Homepage
                </a>
                <button
                  type="button"
                  data-close-enroll-modal
                  class="inline-flex h-10.5 cursor-pointer items-center justify-center gap-1.5 rounded-full bg-[#1C5973] px-6 text-sm font-medium text-white transition hover:bg-[#17485d]"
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
