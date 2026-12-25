<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';
require_once INCLUDES_PATH . '/student_registration_form.php';
require_once INCLUDES_PATH . '/success_modal.php';

$preselectCentreParam = isset($_GET['centre_id']) && ctype_digit((string)$_GET['centre_id']) ? (string)(int)$_GET['centre_id'] : '';
$preselectCourseId    = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;

$selectedCourse = $preselectCourseId > 0 ? getActiveCourseBySlugOrId('', $preselectCourseId) : null;
$courseNotFound = ($preselectCourseId > 0 && !$selectedCourse);
if ($courseNotFound) {
    http_response_code(404);
}

$formValues       = defaultStudentRegValues($preselectCentreParam, $selectedCourse ? (int)$selectedCourse['id'] : 0);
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
        $appNo = (string)$res['application_no'];
        $handoffToken = bin2hex(random_bytes(16));
        $_SESSION['enroll_submission_flash'] = [
            'application_no'    => $appNo,
            'handoff_token'     => $handoffToken,
            'full_name'         => (string)$res['full_name'],
            'course_title'      => (string)$res['course_title'],
            'centre_label'      => (string)$res['centre_label'],
            'is_direct'         => !empty($res['is_direct']),
            'duplicate_warning' => (string)($res['duplicate_warning'] ?? ''),
        ];
        $_SESSION['track_handoff_token'] = $handoffToken;
        $_SESSION['track_handoff_ref']   = $appNo;
        $_SESSION['last_app_ack'] = [
            'reference_no'   => $appNo,
            'app_type'       => 'student',
            'type_label'     => 'Student Registration Application',
            'applicant_name' => (string)$res['full_name'],
            'course_title'   => (string)$res['course_title'],
            'submitted_to'   => (string)$res['centre_label'],
            'submitted_at'   => date('d M Y, h:i A'),
            'status_text'    => 'Pending Review',
        ];
        $redirectParams = [];
        if ($preselectCourseId > 0) {
            $redirectParams['id'] = $preselectCourseId;
        }
        if ($preselectCentreParam !== '') {
            $redirectParams['centre_id'] = $preselectCentreParam;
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
$metaDescription = 'Register directly with ACESD or through an Authorized Training Institute using one simple registration form.';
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

      <main class="relative flex-1 py-4 sm:py-6 lg:py-8">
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
                  This course could not be found or is not currently open for registration. Please select an active course.
                </p>
                <div class="mt-7 flex flex-col justify-center gap-2.5 sm:flex-row sm:flex-wrap sm:gap-3">
                  <a href="<?= e(appUrl('enroll.php')) ?>" class="acesd-partner-pill-primary inline-flex min-h-11 items-center justify-center rounded-xl bg-gradient-to-r from-[#0B1F3A] to-[#1C5973] px-6 text-sm font-semibold text-white shadow-xs transition hover:opacity-95">Open Student Registration</a>
                  <a href="<?= e(appUrl('')) ?>" class="acesd-partner-pill-secondary inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-6 text-sm font-semibold text-[#0B1F3A] transition hover:border-[#1C5973] hover:text-[#1C5973]">Return to Homepage</a>
                </div>
              </div>
            </div>
          </section>
        <?php else: ?>
          <section id="enroll-apply-section" class="mx-auto w-full max-w-6xl px-3 sm:px-5 lg:px-7">
            <!-- Compact Breadcrumb Row -->
            <div class="mb-3.5 flex items-center justify-between gap-2 sm:mb-4">
              <nav aria-label="Breadcrumb" class="flex min-w-0 items-center gap-1.5 text-xs font-medium text-slate-500 sm:text-[13px]">
                <a href="<?= e(appUrl('')) ?>" class="shrink-0 transition-colors hover:text-[#1C5973]">Home</a>
                <span aria-hidden="true">/</span>
                <span class="truncate font-semibold text-[#0B1F3A]" aria-current="page">Student Registration</span>
              </nav>

              <a
                href="<?= e(appUrl('')) ?>"
                class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-full border border-slate-200 bg-white/90 px-3.5 text-xs font-semibold text-[#0B1F3A] shadow-2xs transition-colors hover:border-[#1C5973] hover:text-[#1C5973]"
              >
                <i data-lucide="arrow-left" class="size-3.5"></i>
                <span>Back to Home</span>
              </a>
            </div>

            <!-- Full-Width Registration Card (NO informational sidebar) -->
            <div id="enroll-form-card" class="acesd-partner-card scroll-mt-24 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-[0_24px_60px_-28px_rgba(11,31,58,0.24)] sm:rounded-3xl">
              <div aria-hidden="true" class="h-1 w-full bg-gradient-to-r from-[#0B1F3A] via-[#1C5973] to-[#2B82A4]"></div>

              <!-- Page Heading Header -->
              <div class="acesd-partner-header flex flex-col gap-4 border-b border-slate-200/90 px-4 py-4.5 sm:flex-row sm:items-center sm:justify-between sm:px-7 sm:py-5">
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
                      Student Registration
                    </h1>
                    <p class="mt-0.5 text-xs text-slate-600 sm:text-[13px]">
                      Apply directly with <?= e($siteName) ?> or through an Authorized Training Institute using the form below.
                    </p>
                  </div>
                </div>

                <div class="hidden shrink-0 items-center gap-2 sm:flex">
                  <a
                    href="<?= e(appUrl('track-application.php')) ?>"
                    class="acesd-partner-pill-secondary inline-flex min-h-9.5 items-center gap-1.5 rounded-xl border border-slate-300/90 bg-white px-3.5 text-xs font-semibold whitespace-nowrap text-[#0B1F3A] shadow-2xs transition hover:border-[#1C5973] hover:text-[#1C5973]"
                  >
                    <i data-lucide="radar" class="size-3.5 text-[#1C5973]"></i>
                    <span>Already registered? Track Application</span>
                  </a>
                </div>
              </div>

              <!-- Unified Full-Width Form Workspace -->
              <div class="p-3.5 sm:p-6 lg:p-7">
                <?php
                  $enrollActionQs = array_filter([
                      'id'        => $preselectCourseId > 0 ? $preselectCourseId : null,
                      'centre_id' => $preselectCentreParam !== '' ? $preselectCentreParam : null,
                  ], static fn($v) => $v !== null && $v !== '');
                  $enrollActionUrl = appUrl('enroll.php' . (!empty($enrollActionQs) ? '?' . http_build_query($enrollActionQs) : ''));
                ?>
                <?= renderStudentRegistrationForm([
                    'action_url'   => $enrollActionUrl,
                    'csrf_token'   => $publicConfig['csrfToken'],
                    'context'      => 'public',
                    'values'       => $formValues,
                    'errors'       => $fieldErrors,
                    'form_error'   => $formError,
                    'submit_label' => 'Submit Registration',
                ]) ?>
              </div>
            </div>

            <!-- Compact Mobile Secondary Links -->
            <div class="mt-4 flex flex-col items-center justify-between gap-2 rounded-2xl border border-slate-200/80 bg-white/85 px-4 py-3 text-center text-xs text-slate-600 backdrop-blur-xs sm:hidden">
              <p class="m-0">
                Already registered?
                <a href="<?= e(appUrl('track-application.php')) ?>" class="font-bold text-[#1C5973] hover:underline">Track Application &rarr;</a>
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
      </main>

      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>

    <?php
      $isDirectSucc = !empty($submissionResult['is_direct']);
      $succNote = 'Save your Application Reference Number to check your application status anytime. ' . ($isDirectSucc
          ? 'The ACESD Main Admin team will review your application and guide you on the next step.'
          : 'Your selected Authorized Training Institute will review your details and confirm your enrollment.');
      if (!empty($submissionResult['duplicate_warning'])) {
          $succNote .= ' ' . (string)$submissionResult['duplicate_warning'];
      }
      $ackRefSafe = preg_replace('/[^A-Za-z0-9\-]/', '', (string)($submissionResult['application_no'] ?? '')) ?: 'Application';
      echo renderRegistrationSuccessModal([
          'id'               => 'enroll-success-modal',
          'open'             => is_array($submissionResult),
          'wide'             => true,
          'kicker'           => 'Application Received',
          'title'            => 'Registration Successful!',
          'message'          => $submissionResult
              ? ('Thank you, ' . (string)$submissionResult['full_name'] . '. Your application has been submitted successfully.')
              : '',
          'ref_label'        => 'Application Reference No.',
          'ref_value'        => (string)($submissionResult['application_no'] ?? ''),
          'status_text'      => 'Pending Review',
          'status_tone'      => 'amber',
          'details'          => $submissionResult ? [
              ['label' => 'Student Name', 'value' => (string)($submissionResult['full_name'] ?? '')],
              ['label' => 'Selected Course', 'value' => (string)($submissionResult['course_title'] ?? '')],
              ['label' => 'Submitted To', 'value' => (string)($submissionResult['centre_label'] ?? ''), 'wide' => true],
          ] : [],
          'note'             => $succNote,
          'ack_download_url' => appUrl('application-acknowledgement.php?download=1'),
          'ack_print_url'    => appUrl('application-acknowledgement.php?print=1'),
          'ack_filename'     => 'ACESD-Acknowledgement-' . $ackRefSafe . '.pdf',
          'actions'          => [
              [
                  'label'         => 'Track Application',
                  'post_url'      => appUrl('track-application.php'),
                  'variant'       => 'secondary',
                  'hidden_fields' => [
                      'action'        => 'prefill_from_modal',
                      'csrf_token'    => $publicConfig['csrfToken'],
                      'handoff_token' => (string)($submissionResult['handoff_token'] ?? ''),
                  ],
              ],
              ['label' => 'Done', 'variant' => 'primary', 'close' => true],
          ],
      ]);
    ?>
    <script id="acesd-public-config" type="application/json"><?= json_encode($publicConfig, JSON_UNESCAPED_SLASHES) ?></script>
  </body>
</html>
