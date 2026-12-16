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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$courseNotFound) {
    $res = handleStudentRegistrationSubmit($_POST, $_FILES, 'public', 0, 0);
    $formValues = (array)($res['values'] ?? $formValues);
    if (!empty($res['success'])) {
        $submissionResult = [
            'application_no' => (string)$res['application_no'],
            'full_name'      => (string)$res['full_name'],
            'course_title'   => (string)$res['course_title'],
            'centre_label'   => (string)$res['centre_label'],
        ];
    } else {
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
<html lang="en">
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
                <a href="<?= e(appUrl('#courses')) ?>" class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-white/80 px-3.5 py-1.5 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]">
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
                <?php if ($submissionResult): ?>
                  <div class="rounded-3xl border border-[#1C5973]/25 bg-white p-6 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)] sm:p-8" role="status" aria-live="polite">
                    <div class="flex items-center gap-3">
                      <div class="grid size-12 shrink-0 place-items-center rounded-2xl bg-[#1C5973]/10 text-[#1C5973]">
                        <i data-lucide="check-circle-2" class="size-7"></i>
                      </div>
                      <div>
                        <p class="text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">Registration Recorded</p>
                        <h2 class="text-xl font-semibold text-[#171717] sm:text-2xl">Student Registration Submitted</h2>
                      </div>
                    </div>

                    <p class="mt-4 text-sm leading-relaxed text-[#4a4845]">
                      Thank you, <strong><?= e($submissionResult['full_name']) ?></strong>. Your registration inquiry for <strong><?= e($submissionResult['course_title']) ?></strong> has been sent to <strong><?= e($submissionResult['centre_label']) ?></strong>.
                    </p>

                    <div class="mt-5 grid gap-3 rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-4 sm:grid-cols-2">
                      <div>
                        <p class="text-[11px] font-medium text-[#74716c] uppercase">Application Reference No.</p>
                        <p class="mt-1 font-mono text-base font-bold text-[#1C5973]"><?= e($submissionResult['application_no']) ?></p>
                      </div>
                      <div>
                        <p class="text-[11px] font-medium text-[#74716c] uppercase">Selected Course</p>
                        <p class="mt-1 text-sm font-semibold text-[#171717]"><?= e($submissionResult['course_title']) ?></p>
                      </div>
                    </div>

                    <div class="mt-6 flex flex-wrap gap-3">
                      <a href="<?= e(appUrl('enroll.php')) ?>" class="inline-flex h-11 items-center rounded-full bg-[#1C5973] px-6 text-sm font-semibold text-white">Register Another Student</a>
                      <a href="<?= e(appUrl('')) ?>" class="inline-flex h-11 items-center rounded-full border border-[#d9d6d0] bg-white px-6 text-sm font-medium text-[#171717]">Return to Homepage</a>
                    </div>
                  </div>
                <?php else: ?>
                  <div class="rounded-3xl border border-[#d9d6d0] bg-white p-5 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)] sm:p-7">
                    <?= renderStudentRegistrationForm([
                        'action_url'   => appUrl('enroll.php'),
                        'csrf_token'   => $publicConfig['csrfToken'],
                        'context'      => 'public',
                        'values'       => $formValues,
                        'errors'       => $fieldErrors,
                        'form_error'   => $formError,
                        'submit_label' => 'Submit Registration Inquiry',
                    ]) ?>
                  </div>
                <?php endif; ?>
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
      </main>

      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>
    <script id="acesd-public-config" type="application/json"><?= json_encode($publicConfig, JSON_UNESCAPED_SLASHES) ?></script>
  </body>
</html>
