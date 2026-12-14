<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';

$hasIdParam      = array_key_exists('id', $_GET);
$lockedCourseId  = 0;
$selectedCourse  = null;
$allCourses      = [];
$courseNotFound  = false;

if ($hasIdParam) {
    $rawId          = $_GET['id'];
    $lockedCourseId = (is_string($rawId) && ctype_digit($rawId) && (int)$rawId > 0) ? (int)$rawId : 0;
    $selectedCourse = $lockedCourseId > 0 ? getActiveCourseBySlugOrId('', $lockedCourseId) : null;
    if (!$selectedCourse) {
        $courseNotFound = true;
        http_response_code(404);
    }
} else {
    $allCourses = function_exists('getAllActiveCourses') ? getAllActiveCourses() : [];
    if (empty($allCourses)) {
        $courseNotFound = true;
        http_response_code(404);
    } else {
        $selectedCourse = $allCourses[0];
    }
}

$formValues = [
    'course_id'       => $selectedCourse ? (int)$selectedCourse['id'] : 0,
    'full_name'       => '',
    'email'           => '',
    'mobile'          => '',
    'address'         => '',
    'idempotency_key' => generateIdempotencyToken(),
];
$fieldErrors      = [];
$formError        = '';
$submissionResult = null;

// Server-side fallback handler for standard HTTP POST requests (also preserves CSRF & validation)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$courseNotFound) {
    $csrfToken = (string)($_POST['csrf_token'] ?? '');
    $postEmail = strtolower(trim((string)($_POST['email'] ?? '')));
    if (!verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        $formError = 'Security token is invalid or expired. Please refresh and try again.';
    } else {
        $rlInq = consumeRateLimit('api_stu_inquiry', 15, 300, $postEmail, 8, true);
        if (!empty($rlInq['limited'])) {
            header('Retry-After: ' . max(1, (int)$rlInq['retry_after']));
            http_response_code(429);
            $formError = 'Too many inquiry submissions. Please wait a few minutes before trying again.';
        } else {
            $postedCourseId = $hasIdParam ? $lockedCourseId : (int)($_POST['course_id'] ?? 0);
            $targetCourse   = $postedCourseId > 0 ? getActiveCourseBySlugOrId('', $postedCourseId) : null;

            $formValues = [
                'course_id'       => $postedCourseId,
                'full_name'       => trim((string)($_POST['full_name'] ?? '')),
                'email'           => trim((string)($_POST['email'] ?? '')),
                'mobile'          => trim((string)($_POST['mobile'] ?? '')),
                'address'         => trim((string)($_POST['address'] ?? '')),
                'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? '')) ?: generateIdempotencyToken(),
            ];

        if ($targetCourse) {
            $selectedCourse = $targetCourse;
        } else {
            $fieldErrors['course_id'] = 'Please select a valid published course.';
        }

        if ($formValues['full_name'] === '') {
            $fieldErrors['full_name'] = 'Full name is required.';
        } elseif (mb_strlen($formValues['full_name']) > 255) {
            $fieldErrors['full_name'] = 'Full name must not exceed 255 characters.';
        }

        if ($formValues['email'] === '' || !validateEmail($formValues['email'])) {
            $fieldErrors['email'] = 'Please enter a valid email address.';
        }

        $normMobile = (string)preg_replace('/[^0-9]/', '', $formValues['mobile']);
        if (strlen($normMobile) === 12 && str_starts_with($normMobile, '91')) {
            $normMobile = substr($normMobile, 2);
        } elseif (strlen($normMobile) === 11 && str_starts_with($normMobile, '0')) {
            $normMobile = substr($normMobile, 1);
        }
        if (!validatePhone($normMobile)) {
            $fieldErrors['mobile'] = 'Please enter a valid 10-digit mobile number.';
        }

        if (!empty($fieldErrors)) {
            http_response_code(422);
            $formError = 'Please correct the highlighted fields below.';
        } else {
            $res = createInquiry([
                'full_name'       => $formValues['full_name'],
                'email'           => $formValues['email'],
                'mobile'          => $normMobile,
                'address'         => $formValues['address'],
                'idempotency_key' => $formValues['idempotency_key'],
                'course_ids'      => [(int)$targetCourse['id']],
            ]);
            if (empty($res['success'])) {
                http_response_code(!empty($res['code']) ? (int)$res['code'] : 422);
                $formError = (string)($res['message'] ?? 'Unable to submit your enrollment request.');
            } else {
                $submissionResult = [
                    'application_no' => (string)$res['application_no'],
                    'course_title'   => (string)$targetCourse['title'],
                    'full_name'      => $formValues['full_name'],
                ];
            }
        }
        }
    }
}

$activePublicPage = 'enroll';
$publicShell      = getPublicShellState($selectedCourse ? (int)$selectedCourse['id'] : null);
$siteName         = $publicShell['siteName'];

$courseSummaryMap = [];
$coursesToMap     = $hasIdParam && $selectedCourse ? [$selectedCourse] : $allCourses;
foreach ($coursesToMap as $cItem) {
    $cid     = (int)$cItem['id'];
    $pricing = resolveCoursePricing($cItem);
    $thumb   = !empty($cItem['thumbnail_path'])
        ? resolveUploadUrl('courses_thumbnails', (string)$cItem['thumbnail_path'])
        : '';
    $courseSummaryMap[(string)$cid] = [
        'id'                 => $cid,
        'title'              => (string)$cItem['title'],
        'course_code'        => (string)$cItem['course_code'],
        'duration'           => (string)$cItem['duration'],
        'eligibility'        => (string)($cItem['eligibility'] ?? ''),
        'thumbnail_url'      => $thumb,
        'syllabus_url'       => appUrl('syllabus.php?id=' . $cid),
        'original_formatted' => $pricing['original_formatted'],
        'payable_formatted'  => $pricing['payable_formatted'],
        'savings_formatted'  => $pricing['savings_minor'] > 0
            ? formatMoneyMinorUnits((int)$pricing['savings_minor'], (string)$pricing['currency'])
            : '',
        'discount_percent'   => (int)$pricing['discount_percent'],
        'has_valid_discount' => (bool)$pricing['has_valid_discount'],
    ];
}

if ($courseNotFound) {
    $pageTitle       = 'Course Unavailable — ' . $siteName;
    $metaDescription = 'The selected course is unavailable or unpublished for enrollment.';
} else {
    $selSummary      = $courseSummaryMap[(string)$selectedCourse['id']];
    $pageTitle       = 'Enroll in ' . $selectedCourse['title'] . ' — ' . $siteName;
    $metaDescription = 'Submit an enrollment request for ' . $selectedCourse['title'] . ' at ' . $siteName . '.';
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" type="image/jpeg" href="<?= e($publicShell['logoAssetUrl']) ?>" />
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($metaDescription) ?>" />
    <?php if (!$courseNotFound): ?>
      <link rel="canonical" href="<?= e(appFullUrl($hasIdParam ? ('enroll.php?id=' . (int)$selectedCourse['id']) : 'enroll.php')) ?>" />
    <?php endif; ?>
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
              <h1 class="mt-5 text-2xl font-medium tracking-[-0.02em] text-[#171717] sm:text-3xl">
                Course Unavailable for Enrollment
              </h1>
              <p class="mt-3 text-sm leading-relaxed text-[#74716c]">
                This course could not be found or is not currently open for new enrollment requests. Please select an active published course.
              </p>
              <div class="mt-7 flex flex-wrap items-center justify-center gap-3">
                <a href="<?= e(appUrl('#courses')) ?>" class="n3-flip inline-flex h-12 items-center rounded-full bg-[#1C5973] px-6 text-sm font-medium text-white">
                  <span class="n3-flip-box">
                    <span class="n3-flip-face gap-2"><i data-lucide="arrow-left" class="size-4"></i> Back to Courses</span>
                    <span aria-hidden="true" class="n3-flip-face n3-flip-back gap-2"><i data-lucide="arrow-left" class="size-4"></i> Back to Courses</span>
                  </span>
                </a>
                <a href="<?= e(appUrl('')) ?>" class="inline-flex h-12 items-center rounded-full border border-[#d9d6d0] bg-white px-6 text-sm font-medium text-[#171717] transition-colors hover:border-[#171717]">
                  Return to Homepage
                </a>
              </div>
            </div>
          </section>
        <?php else: ?>
          <section class="n3-frame mx-auto max-w-360 pt-6 pb-8 sm:pt-10 sm:pb-10">
            <div class="flex flex-wrap items-center justify-between gap-4">
              <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 text-xs font-medium text-[#74716c] sm:text-sm">
                <a href="<?= e(appUrl('')) ?>" class="transition-colors hover:text-[#1C5973]">Home</a>
                <span aria-hidden="true">/</span>
                <a href="<?= e(appUrl('#courses')) ?>" class="transition-colors hover:text-[#1C5973]">Courses</a>
                <span aria-hidden="true">/</span>
                <a id="enroll-breadcrumb-syllabus" href="<?= e($selSummary['syllabus_url']) ?>" class="transition-colors hover:text-[#1C5973]"><?= e($selSummary['title']) ?></a>
                <span aria-hidden="true">/</span>
                <span class="font-semibold text-[#171717]" aria-current="page">Enroll</span>
              </nav>

              <div class="flex flex-wrap items-center gap-2">
                <a
                  id="enroll-view-syllabus-link"
                  href="<?= e($selSummary['syllabus_url']) ?>"
                  class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-white/80 px-3.5 py-1.5 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]"
                >
                  <i data-lucide="book-open" class="size-3.5"></i>
                  View Syllabus
                </a>
                <a
                  href="<?= e(appUrl('#courses')) ?>"
                  class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-white/80 px-3.5 py-1.5 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]"
                >
                  <i data-lucide="arrow-left" class="size-3.5"></i>
                  Back to Courses
                </a>
              </div>
            </div>

            <div class="mt-6 max-w-2xl">
              <p class="inline-flex items-center gap-2 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-3.5 py-1 text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">
                <i data-lucide="award" class="size-3.5"></i>
                Course Enrollment Inquiry
              </p>
              <h1 class="mt-3 text-3xl leading-[1.12] font-medium tracking-[-0.03em] text-[#171717] sm:text-4xl">
                Enroll in <?= e($selSummary['title']) ?>
              </h1>
              <p class="mt-2.5 text-sm leading-relaxed text-[#74716c] sm:text-base">
                Submit your enrollment request below. Our admissions team will review your application, confirm batch schedules, and activate your course access.
              </p>
            </div>

            <div class="mt-8 grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_360px] xl:grid-cols-[minmax(0,1fr)_390px] xl:gap-12">
              <!-- Left Column: Form or Success Panel -->
              <div class="min-w-0">
                <!-- Success Confirmation Card -->
                <div
                  id="enroll-success-panel"
                  class="<?= $submissionResult ? '' : 'hidden ' ?>rounded-3xl border border-[#1C5973]/25 bg-white p-6 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)] sm:p-8"
                  role="status"
                  aria-live="polite"
                >
                  <div class="flex items-center gap-3">
                    <div class="grid size-12 shrink-0 place-items-center rounded-2xl bg-[#1C5973]/10 text-[#1C5973]">
                      <i data-lucide="check-circle-2" class="size-7"></i>
                    </div>
                    <div>
                      <p class="text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">Application Received</p>
                      <h2 class="text-xl font-semibold text-[#171717] sm:text-2xl">Enrollment Request Submitted</h2>
                    </div>
                  </div>

                  <p id="enroll-success-message" class="mt-4 text-sm leading-relaxed text-[#4a4845]">
                    <?php if ($submissionResult): ?>
                      Thank you, <?= e($submissionResult['full_name']) ?>. Your enrollment inquiry for <strong><?= e($submissionResult['course_title']) ?></strong> has been registered for review.
                    <?php endif; ?>
                  </p>

                  <div class="mt-5 grid gap-3 rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-4 sm:grid-cols-2">
                    <div>
                      <p class="text-[11px] font-medium text-[#74716c] uppercase">Application Reference No.</p>
                      <p id="enroll-success-ref" class="mt-1 text-lg font-bold text-[#1C5973]">
                        <?= $submissionResult ? e($submissionResult['application_no']) : '' ?>
                      </p>
                    </div>
                    <div>
                      <p class="text-[11px] font-medium text-[#74716c] uppercase">Selected Course</p>
                      <p id="enroll-success-course" class="mt-1 text-sm font-semibold text-[#171717]">
                        <?= $submissionResult ? e($submissionResult['course_title']) : '' ?>
                      </p>
                    </div>
                  </div>

                  <div class="mt-5 rounded-2xl border border-[#efede7] bg-[#f8f7f3]/70 p-4 text-xs leading-relaxed text-[#4a4845]">
                    <p class="font-semibold text-[#171717]">What happens next?</p>
                    <ul class="mt-2 space-y-1.5">
                      <li class="flex items-start gap-2">
                        <i data-lucide="check-circle-2" class="mt-0.5 size-3.5 shrink-0 text-[#1C5973]"></i>
                        <span>Admissions reviews your inquiry under reference number above.</span>
                      </li>
                      <li class="flex items-start gap-2">
                        <i data-lucide="check-circle-2" class="mt-0.5 size-3.5 shrink-0 text-[#1C5973]"></i>
                        <span>Our team contacts you on your registered email/mobile to confirm batch timings and fee instructions.</span>
                      </li>
                      <li class="flex items-start gap-2">
                        <i data-lucide="check-circle-2" class="mt-0.5 size-3.5 shrink-0 text-[#1C5973]"></i>
                        <span>No online payment has been charged during this inquiry step.</span>
                      </li>
                    </ul>
                  </div>

                  <div class="mt-6 flex flex-wrap gap-3">
                    <a href="<?= e(appUrl('#courses')) ?>" class="n3-flip inline-flex h-11 items-center rounded-full bg-[#1C5973] px-6 text-sm font-semibold text-white">
                      <span class="n3-flip-box">
                        <span class="n3-flip-face gap-2"><i data-lucide="arrow-left" class="size-4"></i> Back to Courses</span>
                        <span aria-hidden="true" class="n3-flip-face n3-flip-back gap-2"><i data-lucide="arrow-left" class="size-4"></i> Back to Courses</span>
                      </span>
                    </a>
                    <a href="<?= e(appUrl('')) ?>" class="inline-flex h-11 items-center rounded-full border border-[#d9d6d0] bg-white px-6 text-sm font-medium text-[#171717] transition-colors hover:border-[#171717]">
                      Return to Homepage
                    </a>
                  </div>
                </div>

                <!-- Enrollment Form Card -->
                <div id="enroll-form-card" class="<?= $submissionResult ? 'hidden ' : '' ?>rounded-3xl border border-[#d9d6d0] bg-white p-6 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)] sm:p-8">
                  <div class="flex items-center gap-3 border-b border-[#efede7] pb-5">
                    <img src="<?= e($publicShell['logoAssetUrl']) ?>" alt="ACESD Logo" class="size-11 rounded-xl border border-[#d9d6d0] bg-[#f8f7f3] p-0.5 object-contain" />
                    <div>
                      <h2 class="text-lg font-semibold text-[#171717]">Student Enrollment Details</h2>
                      <p class="text-xs text-[#74716c]">Fields marked * are required for inquiry registration.</p>
                    </div>
                  </div>

                  <div
                    id="enroll-form-error"
                    role="alert"
                    class="<?= $formError !== '' ? '' : 'hidden ' ?>mt-5 rounded-2xl border border-[#b45309]/25 bg-[#fffbeb] px-4 py-3 text-xs font-medium text-[#b45309]"
                  >
                    <?= e($formError) ?>
                  </div>

                  <form
                    id="enroll-page-form"
                    method="POST"
                    action="<?= e($hasIdParam ? appUrl('enroll.php?id=' . (int)$selectedCourse['id']) : appUrl('enroll.php')) ?>"
                    novalidate
                    class="mt-6 space-y-5"
                  >
                    <?= csrfField() ?>
                    <input type="hidden" id="enroll-idempotency-key" name="idempotency_key" value="<?= e($formValues['idempotency_key']) ?>" />

                    <div>
                      <label for="enroll-course-input" class="mb-1.5 block text-xs font-semibold text-[#171717]">
                        Selected Course *
                      </label>
                      <?php if ($hasIdParam): ?>
                        <input type="hidden" id="enroll-course-input" name="course_id" value="<?= (int)$selectedCourse['id'] ?>" />
                        <div class="flex items-center justify-between gap-3 rounded-xl border border-[#1C5973]/25 bg-[#f8f7f3] px-4 py-3 text-sm">
                          <span class="font-semibold text-[#171717]">
                            <?= e($selSummary['title']) ?>
                            <?php if ($selSummary['course_code'] !== ''): ?>
                              <span class="ml-1.5 text-xs font-medium text-[#74716c]">(<?= e($selSummary['course_code']) ?>)</span>
                            <?php endif; ?>
                          </span>
                          <span class="shrink-0 font-semibold text-[#1C5973]"><?= e($selSummary['payable_formatted']) ?></span>
                        </div>
                      <?php else: ?>
                        <select
                          id="enroll-course-input"
                          name="course_id"
                          class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm text-[#171717] focus:border-[#1C5973] focus:outline-none"
                        >
                          <?php foreach ($allCourses as $ac):
                            $acId  = (int)$ac['id'];
                            $acSum = $courseSummaryMap[(string)$acId];
                          ?>
                            <option value="<?= $acId ?>" <?= $acId === (int)$formValues['course_id'] ? 'selected' : '' ?>>
                              <?= e($acSum['title']) ?> — <?= e($acSum['payable_formatted']) ?>
                            </option>
                          <?php endforeach; ?>
                        </select>
                      <?php endif; ?>
                      <p id="err-course_id" class="mt-1 <?= !empty($fieldErrors['course_id']) ? '' : 'hidden ' ?>text-xs font-medium text-[#b45309]">
                        <?= e($fieldErrors['course_id'] ?? '') ?>
                      </p>
                    </div>

                    <div>
                      <label for="enroll-full-name" class="mb-1.5 block text-xs font-semibold text-[#171717]">
                        Full Name (for Certificate &amp; Records) *
                      </label>
                      <input
                        id="enroll-full-name"
                        type="text"
                        name="full_name"
                        required
                        maxlength="255"
                        autocomplete="name"
                        value="<?= e($formValues['full_name']) ?>"
                        placeholder="e.g. Aarav Sharma"
                        aria-invalid="<?= !empty($fieldErrors['full_name']) ? 'true' : 'false' ?>"
                        aria-describedby="err-full_name"
                        class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm text-[#171717] focus:border-[#1C5973] focus:outline-none"
                      />
                      <p id="err-full_name" class="mt-1 <?= !empty($fieldErrors['full_name']) ? '' : 'hidden ' ?>text-xs font-medium text-[#b45309]">
                        <?= e($fieldErrors['full_name'] ?? '') ?>
                      </p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                      <div>
                        <label for="enroll-email" class="mb-1.5 block text-xs font-semibold text-[#171717]">
                          Email Address *
                        </label>
                        <input
                          id="enroll-email"
                          type="email"
                          name="email"
                          required
                          maxlength="191"
                          autocomplete="email"
                          value="<?= e($formValues['email']) ?>"
                          placeholder="student@college.edu"
                          aria-invalid="<?= !empty($fieldErrors['email']) ? 'true' : 'false' ?>"
                          aria-describedby="err-email"
                          class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm text-[#171717] focus:border-[#1C5973] focus:outline-none"
                        />
                        <p id="err-email" class="mt-1 <?= !empty($fieldErrors['email']) ? '' : 'hidden ' ?>text-xs font-medium text-[#b45309]">
                          <?= e($fieldErrors['email'] ?? '') ?>
                        </p>
                      </div>

                      <div>
                        <label for="enroll-mobile" class="mb-1.5 block text-xs font-semibold text-[#171717]">
                          Mobile / WhatsApp Number *
                        </label>
                        <input
                          id="enroll-mobile"
                          type="tel"
                          inputmode="tel"
                          name="mobile"
                          required
                          maxlength="20"
                          autocomplete="tel"
                          value="<?= e($formValues['mobile']) ?>"
                          placeholder="10-digit mobile (e.g. 9876543210)"
                          aria-invalid="<?= !empty($fieldErrors['mobile']) ? 'true' : 'false' ?>"
                          aria-describedby="err-mobile"
                          class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm text-[#171717] focus:border-[#1C5973] focus:outline-none"
                        />
                        <p id="err-mobile" class="mt-1 <?= !empty($fieldErrors['mobile']) ? '' : 'hidden ' ?>text-xs font-medium text-[#b45309]">
                          <?= e($fieldErrors['mobile'] ?? '') ?>
                        </p>
                      </div>
                    </div>

                    <div>
                      <label for="enroll-address" class="mb-1.5 block text-xs font-semibold text-[#171717]">
                        City / Address <span class="font-normal text-[#74716c]">(Optional)</span>
                      </label>
                      <textarea
                        id="enroll-address"
                        name="address"
                        rows="2"
                        maxlength="500"
                        placeholder="City, State or any additional inquiry notes"
                        class="w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 py-2.5 text-sm text-[#171717] focus:border-[#1C5973] focus:outline-none"
                      ><?= e($formValues['address']) ?></textarea>
                    </div>

                    <div class="rounded-2xl border border-[#efede7] bg-[#f8f7f3] px-4 py-3 text-xs text-[#74716c]">
                      <span class="inline-flex items-center gap-1.5 font-medium text-[#1C5973]">
                        <i data-lucide="shield-check" class="size-4 shrink-0"></i>
                        Inquiry-based admission: submitting this form creates an official registration inquiry without online payment.
                      </span>
                    </div>

                    <button
                      type="submit"
                      id="enroll-page-submit"
                      class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#ff7a2f] px-6 text-sm font-semibold text-white transition-colors hover:bg-[#e86920] disabled:cursor-not-allowed disabled:opacity-60"
                    >
                      <span>Submit Enrollment Request</span>
                      <i data-lucide="arrow-right" class="size-4"></i>
                    </button>
                  </form>
                </div>
              </div>

              <!-- Right Column: Sticky Course & Pricing Summary -->
              <aside class="lg:sticky lg:top-28">
                <div class="overflow-hidden rounded-3xl border border-[#d9d6d0] bg-white shadow-[0_14px_34px_-18px_rgba(23,23,23,0.22)]">
                  <div class="relative h-40 overflow-hidden bg-[#142630]">
                    <img
                      id="summary-thumb"
                      src="<?= e($selSummary['thumbnail_url']) ?>"
                      alt="<?= e($selSummary['title']) ?>"
                      class="<?= $selSummary['thumbnail_url'] !== '' ? '' : 'hidden ' ?>size-full object-cover"
                    />
                    <div class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/20 to-transparent"></div>
                    <span
                      id="summary-code"
                      class="<?= $selSummary['course_code'] !== '' ? '' : 'hidden ' ?>absolute top-3 left-3 rounded-full bg-white/92 px-3 py-1 text-xs font-semibold text-[#171717]"
                    >
                      <?= e($selSummary['course_code']) ?>
                    </span>
                    <span class="absolute bottom-3 left-3 inline-flex items-center gap-1.5 rounded-full bg-[#1C5973]/95 px-3 py-1 text-xs font-medium text-white">
                      <i data-lucide="award" class="size-3.5 text-[#ffb07c]"></i>
                      ACESD Accredited
                    </span>
                  </div>

                  <div class="p-6">
                    <p class="text-xs font-semibold tracking-[0.1em] text-[#74716c] uppercase">Course &amp; Fee Summary</p>
                    <h2 id="summary-title" class="mt-1 text-lg leading-snug font-semibold text-[#171717]">
                      <?= e($selSummary['title']) ?>
                    </h2>

                    <dl class="mt-4 space-y-2.5 border-y border-[#efede7] py-4 text-sm">
                      <div id="summary-duration-row" class="<?= $selSummary['duration'] !== '' ? 'flex ' : 'hidden ' ?>items-center justify-between gap-3">
                        <dt class="text-[#74716c]">Duration</dt>
                        <dd id="summary-duration" class="font-medium text-[#171717]"><?= e($selSummary['duration']) ?></dd>
                      </div>
                      <div id="summary-elig-row" class="<?= $selSummary['eligibility'] !== '' ? 'flex ' : 'hidden ' ?>items-center justify-between gap-3">
                        <dt class="text-[#74716c]">Eligibility</dt>
                        <dd id="summary-elig" class="font-medium text-[#171717]"><?= e($selSummary['eligibility']) ?></dd>
                      </div>
                      <div id="summary-original-row" class="<?= $selSummary['original_formatted'] !== '' ? 'flex ' : 'hidden ' ?>items-center justify-between gap-3">
                        <dt class="text-[#74716c]">Original Course Fee</dt>
                        <dd id="summary-original" class="<?= $selSummary['has_valid_discount'] ? 'line-through text-[#74716c]' : 'font-medium text-[#171717]' ?>">
                          <?= e($selSummary['original_formatted']) ?>
                        </dd>
                      </div>
                      <div id="summary-discount-row" class="<?= $selSummary['has_valid_discount'] ? 'flex ' : 'hidden ' ?>items-center justify-between gap-3">
                        <dt class="text-[#74716c]">
                          Discount (<span id="summary-discount-pct"><?= (int)$selSummary['discount_percent'] ?></span>%)
                        </dt>
                        <dd id="summary-discount-amt" class="font-semibold text-[#ff7a2f]">
                          -<?= e($selSummary['savings_formatted']) ?>
                        </dd>
                      </div>
                    </dl>

                    <div class="mt-4 flex items-baseline justify-between gap-3">
                      <span class="text-sm font-semibold text-[#171717]">Final Course Fee</span>
                      <span id="summary-final-fee" class="text-2xl font-semibold tracking-tight text-[#1C5973]">
                        <?= e($selSummary['payable_formatted']) ?>
                      </span>
                    </div>

                    <a
                      id="summary-syllabus-link"
                      href="<?= e($selSummary['syllabus_url']) ?>"
                      class="mt-5 flex h-10 w-full items-center justify-center gap-2 rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-4 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:bg-white hover:text-[#1C5973]"
                    >
                      <i data-lucide="book-open" class="size-3.5"></i>
                      Review Full Syllabus
                    </a>
                  </div>
                </div>
              </aside>
            </div>
          </section>
        <?php endif; ?>
      </main>

      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>
    <script type="application/json" id="acesd-enroll-courses-data"><?= json_encode($courseSummaryMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
  </body>
</html>
