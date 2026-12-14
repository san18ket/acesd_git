<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';

$hasIdParam         = array_key_exists('id', $_GET);
$preselectCentreId  = isset($_GET['centre_id']) && ctype_digit((string)$_GET['centre_id']) ? (int)$_GET['centre_id'] : 0;
$requestedTab       = (string)($_GET['tab'] ?? '');
$lockedCourseId     = 0;
$selectedCourse     = null;
$allCourses         = [];
$courseNotFound     = false;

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
    if (!empty($allCourses)) {
        $selectedCourse = $allCourses[0];
    }
}

$activeInstitutes = listPublicAuthorisedInstitutes([]);
$activeInstMap    = [];
foreach ($activeInstitutes as $ai) {
    $activeInstMap[(int)$ai['id']] = $ai;
}
if ($preselectCentreId > 0 && !isset($activeInstMap[$preselectCentreId])) {
    $preselectCentreId = 0;
}

// Check if an authorized institute account is authenticated in the current session
$authInstAccount = null;
$authInstCourses = [];
if (!empty($_SESSION['institute_account_id'])) {
    $candAcc = getInstituteAccountById((int)$_SESSION['institute_account_id']);
    if (
        $candAcc
        && (int)$candAcc['is_active'] === 1
        && (int)$candAcc['must_change_password'] === 0
        && ($candAcc['ownership_type'] ?? '') === 'external_partner'
        && ($candAcc['auth_status'] ?? '') === 'active'
        && (int)($candAcc['centre_status'] ?? 0) === 1
    ) {
        $authInstAccount = $candAcc;
        $authInstCourses = getInstituteAuthorizedCourses((int)$candAcc['centre_id'], true);
    }
}

$activeTab = ($requestedTab === 'institute') ? 'institute' : 'self';

$selfValues = [
    'centre_id'       => $preselectCentreId,
    'course_id'       => $selectedCourse ? (int)$selectedCourse['id'] : 0,
    'full_name'       => '',
    'email'           => '',
    'mobile'          => '',
    'date_of_birth'   => '',
    'gender'          => '',
    'address'         => '',
    'city'            => '',
    'state'           => '',
    'pincode'         => '',
    'idempotency_key' => generateIdempotencyToken(),
];

$instValues = [
    'course_id'     => !empty($authInstCourses) ? (int)$authInstCourses[0]['id'] : 0,
    'full_name'     => '',
    'email'         => '',
    'mobile'        => '',
    'date_of_birth' => '',
    'gender'        => '',
    'address'       => '',
    'city'          => '',
    'state'         => '',
    'pincode'       => '',
    'batch_name'    => '',
];

$fieldErrors      = [];
$formError        = '';
$submissionResult = null;

// Progressive HTTP POST fallback handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$courseNotFound) {
    $csrfToken = (string)($_POST['csrf_token'] ?? '');
    $postTab   = ((string)($_POST['reg_mode'] ?? 'self')) === 'institute' ? 'institute' : 'self';
    $activeTab = $postTab;

    if (!verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        $formError = 'Security token is invalid or expired. Please refresh and try again.';
    } elseif (trim((string)($_POST['website_hp'] ?? '')) !== '') {
        http_response_code(422);
        $formError = 'Invalid submission detected.';
    } elseif ($postTab === 'self') {
        $postEmail = strtolower(trim((string)($_POST['email'] ?? '')));
        $rlInq     = consumeRateLimit('api_stu_inquiry', 100, 300, $postEmail, 12, false);
        if (!empty($rlInq['limited'])) {
            header('Retry-After: ' . max(1, (int)$rlInq['retry_after']));
            http_response_code(429);
            $formError = 'Too many registration submissions. Please wait before trying again.';
        } else {
            $postedCentreId = (int)($_POST['centre_id'] ?? 0);
            $postedCourseId = $hasIdParam ? $lockedCourseId : (int)($_POST['course_id'] ?? 0);

            $selfValues = [
                'centre_id'       => $postedCentreId,
                'course_id'       => $postedCourseId,
                'full_name'       => trim((string)($_POST['full_name'] ?? '')),
                'email'           => $postEmail,
                'mobile'          => trim((string)($_POST['mobile'] ?? '')),
                'date_of_birth'   => trim((string)($_POST['date_of_birth'] ?? '')),
                'gender'          => trim((string)($_POST['gender'] ?? '')),
                'address'         => trim((string)($_POST['address'] ?? '')),
                'city'            => trim((string)($_POST['city'] ?? '')),
                'state'           => trim((string)($_POST['state'] ?? '')),
                'pincode'         => trim((string)($_POST['pincode'] ?? '')),
                'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? '')) ?: generateIdempotencyToken(),
            ];

            if (!empty($activeInstMap)) {
                if ($postedCentreId <= 0 || !isset($activeInstMap[$postedCentreId])) {
                    $fieldErrors['centre_id'] = 'Please select an active Authorized Training Institute.';
                } elseif (!isCourseAuthorizedForInstitute($postedCentreId, $postedCourseId)) {
                    $fieldErrors['course_id'] = 'Selected course is not authorized for the chosen training institute.';
                }
            }

            $targetCourse = $postedCourseId > 0 ? getActiveCourseBySlugOrId('', $postedCourseId) : null;
            if (!$targetCourse) {
                $fieldErrors['course_id'] = $fieldErrors['course_id'] ?? 'Please select a valid authorized course.';
            } else {
                $selectedCourse = $targetCourse;
            }
            if ($selfValues['full_name'] === '') {
                $fieldErrors['full_name'] = 'Student full name is required.';
            }
            if ($selfValues['email'] === '' || !validateEmail($selfValues['email'])) {
                $fieldErrors['email'] = 'Please enter a valid email address.';
            }
            $normMobile = (string)preg_replace('/[^0-9]/', '', $selfValues['mobile']);
            if (strlen($normMobile) === 12 && str_starts_with($normMobile, '91')) {
                $normMobile = substr($normMobile, 2);
            } elseif (strlen($normMobile) === 11 && str_starts_with($normMobile, '0')) {
                $normMobile = substr($normMobile, 1);
            }
            if (!validatePhone($normMobile)) {
                $fieldErrors['mobile'] = 'Please enter a valid 10-digit mobile number.';
            }
            if ($selfValues['date_of_birth'] === '' || !isValidDate($selfValues['date_of_birth'])) {
                $fieldErrors['date_of_birth'] = 'Please enter a valid date of birth.';
            }
            if (!in_array($selfValues['gender'], ['Male', 'Female', 'Other'], true)) {
                $fieldErrors['gender'] = 'Please select gender.';
            }
            if ($selfValues['address'] === '') {
                $fieldErrors['address'] = 'Complete address is required.';
            }
            if ($selfValues['city'] === '') {
                $fieldErrors['city'] = 'City is required.';
            }
            if ($selfValues['state'] === '') {
                $fieldErrors['state'] = 'State is required.';
            }
            if (!preg_match('/^\d{6}$/', $selfValues['pincode'])) {
                $fieldErrors['pincode'] = 'Please enter a valid 6-digit PIN code.';
            }
            if (empty($_POST['declaration_consent'])) {
                $fieldErrors['declaration_consent'] = 'Please accept the declaration and consent.';
            }

            if (!empty($fieldErrors)) {
                http_response_code(422);
                $formError = 'Please correct the highlighted fields below.';
            } else {
                consumeRateLimit('api_stu_inquiry', 100, 300, $postEmail, 12, true);
                $res = createInquiry([
                    'full_name'           => $selfValues['full_name'],
                    'email'               => $selfValues['email'],
                    'mobile'              => $normMobile,
                    'date_of_birth'       => $selfValues['date_of_birth'],
                    'gender'              => $selfValues['gender'],
                    'address'             => $selfValues['address'],
                    'city'                => $selfValues['city'],
                    'state'               => $selfValues['state'],
                    'pincode'             => $selfValues['pincode'],
                    'centre_id'           => $postedCentreId,
                    'registration_source' => 'self',
                    'idempotency_key'     => $selfValues['idempotency_key'],
                    'course_ids'          => [(int)$targetCourse['id']],
                ]);
                if (empty($res['success'])) {
                    http_response_code(!empty($res['code']) ? (int)$res['code'] : 422);
                    $formError = (string)($res['message'] ?? 'Unable to submit registration request.');
                } else {
                    $submissionResult = [
                        'mode'         => 'self',
                        'ref_label'    => 'Application Reference No.',
                        'ref_value'    => (string)$res['application_no'],
                        'course_title' => (string)$targetCourse['title'],
                        'full_name'    => $selfValues['full_name'],
                        'centre_label' => $postedCentreId > 0 && isset($activeInstMap[$postedCentreId])
                            ? $activeInstMap[$postedCentreId]['centre_name'] . ' (' . $activeInstMap[$postedCentreId]['centre_code'] . ')'
                            : 'ACESD Central Admissions',
                    ];
                }
            }
        }
    } else {
        // Institute Registration server fallback
        if (!$authInstAccount) {
            http_response_code(401);
            $formError = 'Institute Login is required for Institute Registration.';
        } else {
            $authCentreId   = (int)$authInstAccount['centre_id'];
            $postedCourseId = (int)($_POST['course_id'] ?? 0);
            $instValues     = [
                'course_id'     => $postedCourseId,
                'full_name'     => trim((string)($_POST['full_name'] ?? '')),
                'email'         => strtolower(trim((string)($_POST['email'] ?? ''))),
                'mobile'        => trim((string)($_POST['mobile'] ?? '')),
                'date_of_birth' => trim((string)($_POST['date_of_birth'] ?? '')),
                'gender'        => trim((string)($_POST['gender'] ?? '')),
                'address'       => trim((string)($_POST['address'] ?? '')),
                'city'          => trim((string)($_POST['city'] ?? '')),
                'state'         => trim((string)($_POST['state'] ?? '')),
                'pincode'       => trim((string)($_POST['pincode'] ?? '')),
                'batch_name'    => trim((string)($_POST['batch_name'] ?? '')),
            ];

            if (!isCourseAuthorizedForInstitute($authCentreId, $postedCourseId)) {
                $fieldErrors['inst_course_id'] = 'This course is not authorized for your institute.';
            }
            if ($instValues['full_name'] === '') {
                $fieldErrors['inst_full_name'] = 'Student full name is required.';
            }
            if ($instValues['email'] === '' || !validateEmail($instValues['email'])) {
                $fieldErrors['inst_email'] = 'Please enter a valid email address.';
            }
            $normMobile = (string)preg_replace('/[^0-9]/', '', $instValues['mobile']);
            if (strlen($normMobile) === 12 && str_starts_with($normMobile, '91')) {
                $normMobile = substr($normMobile, 2);
            } elseif (strlen($normMobile) === 11 && str_starts_with($normMobile, '0')) {
                $normMobile = substr($normMobile, 1);
            }
            if (!validatePhone($normMobile)) {
                $fieldErrors['inst_mobile'] = 'Please enter a valid 10-digit mobile number.';
            }
            if ($instValues['date_of_birth'] === '' || !isValidDate($instValues['date_of_birth'])) {
                $fieldErrors['inst_date_of_birth'] = 'Please enter a valid date of birth.';
            }
            if (!in_array($instValues['gender'], ['Male', 'Female', 'Other'], true)) {
                $fieldErrors['inst_gender'] = 'Please select gender.';
            }
            if ($instValues['address'] === '') {
                $fieldErrors['inst_address'] = 'Complete address is required.';
            }
            if (empty($_POST['declaration_consent'])) {
                $fieldErrors['inst_declaration_consent'] = 'Please accept the institute verification declaration.';
            }

            if (!empty($fieldErrors)) {
                http_response_code(422);
                $formError = 'Please correct the highlighted fields below.';
            } else {
                $res = registerInstituteStudentDirect($authCentreId, [
                    'full_name'     => $instValues['full_name'],
                    'email'         => $instValues['email'],
                    'mobile'        => $normMobile,
                    'date_of_birth' => $instValues['date_of_birth'],
                    'gender'        => $instValues['gender'],
                    'address'       => $instValues['address'],
                    'city'          => $instValues['city'],
                    'state'         => $instValues['state'],
                    'pincode'       => $instValues['pincode'],
                    'course_id'     => $postedCourseId,
                    'batch_name'    => $instValues['batch_name'],
                ], null, (int)$authInstAccount['id'], null);

                if (empty($res['success'])) {
                    http_response_code((int)($res['code'] ?? 422));
                    $formError = (string)($res['message'] ?? 'Unable to register student.');
                } else {
                    $cRow = getActiveCourseBySlugOrId('', $postedCourseId);
                    $submissionResult = [
                        'mode'         => 'institute',
                        'ref_label'    => 'Student ID / Enrollment No.',
                        'ref_value'    => (string)($res['student_id'] ?? '') . ' (' . (string)($res['enrollment_no'] ?? '') . ')',
                        'course_title' => $cRow ? (string)$cRow['title'] : 'Authorized Course',
                        'full_name'    => $instValues['full_name'],
                        'centre_label' => (string)$authInstAccount['centre_name'] . ' (' . (string)$authInstAccount['centre_code'] . ')',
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

// Initial course list for selected institute in Self Registration tab
$initialSelfCourses = $allCourses;
$selectedCentreCode = '';
if ($selfValues['centre_id'] > 0 && isset($activeInstMap[$selfValues['centre_id']])) {
    $selectedCentreCode = (string)($activeInstMap[$selfValues['centre_id']]['centre_code'] ?? '');
    $initialSelfCourses = getInstituteAuthorizedCourses($selfValues['centre_id'], true);
    if (!empty($initialSelfCourses)) {
        $authIds = array_map(static fn($c) => (int)$c['id'], $initialSelfCourses);
        if (!in_array((int)$selfValues['course_id'], $authIds, true)) {
            $selfValues['course_id'] = (int)$initialSelfCourses[0]['id'];
        }
    }
}

$selSummary = $selectedCourse && isset($courseSummaryMap[(string)$selectedCourse['id']])
    ? $courseSummaryMap[(string)$selectedCourse['id']]
    : null;

$publicConfig = $publicShell['publicConfig'];
$publicConfig['partnerApiUrl']      = appUrl('api/partner.php');
$publicConfig['hasPreselectedCourse'] = $hasIdParam;

if ($courseNotFound) {
    $pageTitle       = 'Course Unavailable — ' . $siteName;
    $metaDescription = 'The selected course is unavailable or unpublished for enrollment.';
} else {
    $pageTitle       = 'Student Registration — ' . $siteName;
    $metaDescription = 'Self Registration or Institute Registration at an ACESD Authorized Training Institute.';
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
              <h1 class="mt-5 text-2xl font-medium tracking-[-0.02em] text-[#171717] sm:text-3xl">Course Unavailable for Enrollment</h1>
              <p class="mt-3 text-sm leading-relaxed text-[#74716c]">
                This course could not be found or is not currently open for registration. Please select an active course.
              </p>
              <div class="mt-7 flex flex-wrap items-center justify-center gap-3">
                <a href="<?= e(appUrl('enroll.php')) ?>" class="n3-flip inline-flex h-12 items-center rounded-full bg-[#1C5973] px-6 text-sm font-medium text-white">
                  <span class="n3-flip-box">
                    <span class="n3-flip-face gap-2"><i data-lucide="arrow-left" class="size-4"></i> Open Student Registration</span>
                    <span aria-hidden="true" class="n3-flip-face n3-flip-back gap-2"><i data-lucide="arrow-left" class="size-4"></i> Open Student Registration</span>
                  </span>
                </a>
                <a href="<?= e(appUrl('')) ?>" class="inline-flex h-12 items-center rounded-full border border-[#d9d6d0] bg-white px-6 text-sm font-medium text-[#171717]">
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
                Register for ACESD Authorized Training
              </h1>
              <p class="mt-2.5 text-sm leading-relaxed text-[#74716c] sm:text-base">
                Choose <strong>Self Registration</strong> to apply directly to an authorized institute, or sign in under <strong>Institute Registration</strong> if an authorized training centre is enrolling students on their behalf.
              </p>
            </div>

            <div class="mt-8 grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_360px] xl:grid-cols-[minmax(0,1fr)_390px] xl:gap-12">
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
                      <p class="text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">Registration Recorded</p>
                      <h2 class="text-xl font-semibold text-[#171717] sm:text-2xl">
                        <?= ($submissionResult['mode'] ?? '') === 'institute' ? 'Student Registered Successfully' : 'Self-Registration Request Submitted' ?>
                      </h2>
                    </div>
                  </div>

                  <p id="enroll-success-message" class="mt-4 text-sm leading-relaxed text-[#4a4845]">
                    <?php if ($submissionResult): ?>
                      <?php if ($submissionResult['mode'] === 'institute'): ?>
                        <strong><?= e($submissionResult['full_name']) ?></strong> has been officially enrolled under <strong><?= e($submissionResult['centre_label']) ?></strong> for <strong><?= e($submissionResult['course_title']) ?></strong>.
                      <?php else: ?>
                        Thank you, <?= e($submissionResult['full_name']) ?>. Your self-registration inquiry for <strong><?= e($submissionResult['course_title']) ?></strong> has been routed to <strong><?= e($submissionResult['centre_label']) ?></strong>.
                      <?php endif; ?>
                    <?php endif; ?>
                  </p>

                  <div class="mt-5 grid gap-3 rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-4 sm:grid-cols-2">
                    <div>
                      <p id="enroll-success-ref-label" class="text-[11px] font-medium text-[#74716c] uppercase">
                        <?= e($submissionResult['ref_label'] ?? 'Application Reference No.') ?>
                      </p>
                      <p id="enroll-success-ref" class="mt-1 font-mono text-base font-bold text-[#1C5973]">
                        <?= $submissionResult ? e($submissionResult['ref_value']) : '' ?>
                      </p>
                    </div>
                    <div>
                      <p class="text-[11px] font-medium text-[#74716c] uppercase">Selected Course</p>
                      <p id="enroll-success-course" class="mt-1 text-sm font-semibold text-[#171717]">
                        <?= $submissionResult ? e($submissionResult['course_title']) : '' ?>
                      </p>
                    </div>
                  </div>

                  <div class="mt-6 flex flex-wrap gap-3">
                    <a href="<?= e(appUrl('enroll.php')) ?>" class="inline-flex h-11 items-center rounded-full bg-[#1C5973] px-6 text-sm font-semibold text-white">
                      Register Another Student
                    </a>
                    <?php if ($authInstAccount): ?>
                      <a href="<?= e(instituteUrl('students/index.php')) ?>" class="inline-flex h-11 items-center rounded-full border border-[#d9d6d0] bg-white px-6 text-sm font-medium text-[#171717]">
                        Go to Institute Students
                      </a>
                    <?php endif; ?>
                  </div>
                </div>

                <!-- Two-Tab Registration Card -->
                <div id="enroll-form-card" class="<?= $submissionResult ? 'hidden ' : '' ?>rounded-3xl border border-[#d9d6d0] bg-white p-5 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)] sm:p-8">
                  <!-- Tab Switcher -->
                  <div role="tablist" aria-label="Registration Mode" class="grid grid-cols-2 gap-2 rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-1.5">
                    <button
                      type="button"
                      role="tab"
                      id="tab-btn-self"
                      data-reg-tab="self"
                      aria-selected="<?= $activeTab === 'self' ? 'true' : 'false' ?>"
                      aria-controls="tab-panel-self"
                      class="flex cursor-pointer items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-xs font-semibold transition sm:text-sm <?= $activeTab === 'self' ? 'bg-white text-[#1C5973] shadow-xs' : 'text-[#74716c] hover:text-[#171717]' ?>"
                    >
                      <i data-lucide="user-plus" class="size-4"></i>
                      <span>Self Registration</span>
                    </button>
                    <button
                      type="button"
                      role="tab"
                      id="tab-btn-institute"
                      data-reg-tab="institute"
                      aria-selected="<?= $activeTab === 'institute' ? 'true' : 'false' ?>"
                      aria-controls="tab-panel-institute"
                      class="flex cursor-pointer items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-xs font-semibold transition sm:text-sm <?= $activeTab === 'institute' ? 'bg-white text-[#1C5973] shadow-xs' : 'text-[#74716c] hover:text-[#171717]' ?>"
                    >
                      <i data-lucide="building-2" class="size-4"></i>
                      <span>Institute Registration</span>
                    </button>
                  </div>

                  <div
                    id="enroll-form-error"
                    role="alert"
                    class="<?= $formError !== '' ? '' : 'hidden ' ?>mt-5 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700"
                  >
                    <?= e($formError) ?>
                  </div>

                  <!-- TAB 1: SELF REGISTRATION -->
                  <div id="tab-panel-self" role="tabpanel" aria-labelledby="tab-btn-self" class="<?= $activeTab === 'self' ? '' : 'hidden ' ?>mt-6">
                    <div class="mb-5 rounded-2xl border border-[#1C5973]/15 bg-[#1C5973]/5 p-4 text-xs text-[#45433f]">
                      <strong>Self Registration:</strong> Choose your Authorized Training Institute below. Your registration inquiry is sent directly to the selected institute's portal with <span class="font-mono font-semibold text-[#1C5973]">Self Registration</span> source tracking.
                    </div>

                    <form id="enroll-self-form" method="POST" action="<?= e(appUrl('enroll.php')) ?>" novalidate class="space-y-5">
                      <?= csrfField() ?>
                      <input type="hidden" name="reg_mode" value="self" />
                      <input type="hidden" id="enroll-idempotency-key" name="idempotency_key" value="<?= e($selfValues['idempotency_key']) ?>" />
                      <div class="hidden" aria-hidden="true">
                        <input name="website_hp" type="text" tabindex="-1" autocomplete="off" />
                      </div>

                      <!-- Institute & Auto Centre Code -->
                      <div class="grid gap-4 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                          <label for="self-centre-id" class="mb-1.5 block text-xs font-semibold text-[#171717]">
                            Authorized Training Institute *
                          </label>
                          <select
                            id="self-centre-id"
                            name="centre_id"
                            required
                            class="h-11 w-full rounded-xl border <?= isset($fieldErrors['centre_id']) ? 'border-red-500' : 'border-[#d9d6d0]' ?> bg-white px-3.5 text-sm text-[#171717] focus:border-[#1C5973] focus:outline-none"
                          >
                            <option value="">-- Select Authorized Training Institute --</option>
                            <?php foreach ($activeInstitutes as $ai): ?>
                              <option
                                value="<?= (int)$ai['id'] ?>"
                                data-centre-code="<?= e($ai['centre_code'] ?? '') ?>"
                                <?= (int)$selfValues['centre_id'] === (int)$ai['id'] ? 'selected' : '' ?>
                              >
                                <?= e($ai['centre_name']) ?><?= !empty($ai['city']) ? ' — ' . e($ai['city']) : '' ?>
                              </option>
                            <?php endforeach; ?>
                          </select>
                          <p id="err-self-centre_id" class="mt-1 <?= !empty($fieldErrors['centre_id']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600">
                            <?= e($fieldErrors['centre_id'] ?? '') ?>
                          </p>
                          <?php if (empty($activeInstitutes)): ?>
                            <p class="mt-1 text-xs text-amber-700">No external authorized institutes are currently active in the directory.</p>
                          <?php endif; ?>
                        </div>

                        <div>
                          <label for="self-centre-code" class="mb-1.5 block text-xs font-semibold text-[#171717]">
                            Institute Centre Code
                          </label>
                          <input
                            id="self-centre-code"
                            type="text"
                            readonly
                            value="<?= e($selectedCentreCode) ?>"
                            placeholder="Auto-filled"
                            class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 font-mono text-sm font-semibold text-[#1C5973] focus:outline-none"
                          />
                        </div>
                      </div>

                      <!-- Dynamic Authorized Course -->
                      <div>
                        <label for="self-course-id" class="mb-1.5 block text-xs font-semibold text-[#171717]">
                          Authorized Course *
                        </label>
                        <?php if ($hasIdParam && $selfValues['centre_id'] === 0): ?>
                          <select id="self-course-id" name="course_id" required class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm text-[#171717] focus:border-[#1C5973] focus:outline-none">
                            <option value="<?= (int)$selectedCourse['id'] ?>" selected><?= e($selectedCourse['title']) ?></option>
                          </select>
                        <?php else: ?>
                          <select
                            id="self-course-id"
                            name="course_id"
                            required
                            class="h-11 w-full rounded-xl border <?= isset($fieldErrors['course_id']) ? 'border-red-500' : 'border-[#d9d6d0]' ?> bg-white px-3.5 text-sm text-[#171717] focus:border-[#1C5973] focus:outline-none"
                          >
                            <?php if (empty($initialSelfCourses)): ?>
                              <option value="">-- Select an Institute to load authorized courses --</option>
                            <?php else: ?>
                              <?php foreach ($initialSelfCourses as $sc): ?>
                                <option value="<?= (int)$sc['id'] ?>" <?= (int)$selfValues['course_id'] === (int)$sc['id'] ? 'selected' : '' ?>>
                                  <?= e($sc['title']) ?><?= !empty($sc['course_code']) ? ' (' . e($sc['course_code']) . ')' : '' ?>
                                </option>
                              <?php endforeach; ?>
                            <?php endif; ?>
                          </select>
                        <?php endif; ?>
                        <p id="err-self-course_id" class="mt-1 <?= !empty($fieldErrors['course_id']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600">
                          <?= e($fieldErrors['course_id'] ?? '') ?>
                        </p>
                      </div>

                      <!-- Student Info -->
                      <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                          <label for="self-full-name" class="mb-1.5 block text-xs font-semibold text-[#171717]">Student Full Name *</label>
                          <input id="self-full-name" name="full_name" type="text" required maxlength="255" value="<?= e($selfValues['full_name']) ?>" placeholder="Full name for certificate" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                          <p id="err-self-full_name" class="mt-1 <?= !empty($fieldErrors['full_name']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['full_name'] ?? '') ?></p>
                        </div>
                        <div>
                          <label for="self-mobile" class="mb-1.5 block text-xs font-semibold text-[#171717]">Mobile Number *</label>
                          <input id="self-mobile" name="mobile" type="tel" required maxlength="20" value="<?= e($selfValues['mobile']) ?>" placeholder="10-digit mobile number" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                          <p id="err-self-mobile" class="mt-1 <?= !empty($fieldErrors['mobile']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['mobile'] ?? '') ?></p>
                        </div>
                      </div>

                      <div class="grid gap-4 sm:grid-cols-3">
                        <div class="sm:col-span-1">
                          <label for="self-email" class="mb-1.5 block text-xs font-semibold text-[#171717]">Email Address *</label>
                          <input id="self-email" name="email" type="email" required maxlength="191" value="<?= e($selfValues['email']) ?>" placeholder="student@email.com" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                          <p id="err-self-email" class="mt-1 <?= !empty($fieldErrors['email']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['email'] ?? '') ?></p>
                        </div>
                        <div>
                          <label for="self-dob" class="mb-1.5 block text-xs font-semibold text-[#171717]">Date of Birth *</label>
                          <input id="self-dob" name="date_of_birth" type="date" required value="<?= e($selfValues['date_of_birth']) ?>" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                          <p id="err-self-date_of_birth" class="mt-1 <?= !empty($fieldErrors['date_of_birth']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['date_of_birth'] ?? '') ?></p>
                        </div>
                        <div>
                          <label for="self-gender" class="mb-1.5 block text-xs font-semibold text-[#171717]">Gender *</label>
                          <select id="self-gender" name="gender" required class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none">
                            <option value="">-- Select --</option>
                            <option value="Male" <?= $selfValues['gender'] === 'Male' ? 'selected' : '' ?>>Male</option>
                            <option value="Female" <?= $selfValues['gender'] === 'Female' ? 'selected' : '' ?>>Female</option>
                            <option value="Other" <?= $selfValues['gender'] === 'Other' ? 'selected' : '' ?>>Other</option>
                          </select>
                          <p id="err-self-gender" class="mt-1 <?= !empty($fieldErrors['gender']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['gender'] ?? '') ?></p>
                        </div>
                      </div>

                      <div>
                        <label for="self-address" class="mb-1.5 block text-xs font-semibold text-[#171717]">Complete Address *</label>
                        <textarea id="self-address" name="address" rows="2" required maxlength="500" placeholder="House No., Street, Locality" class="w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 py-2.5 text-sm focus:border-[#1C5973] focus:outline-none"><?= e($selfValues['address']) ?></textarea>
                        <p id="err-self-address" class="mt-1 <?= !empty($fieldErrors['address']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['address'] ?? '') ?></p>
                      </div>

                      <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                          <label for="self-city" class="mb-1.5 block text-xs font-semibold text-[#171717]">City *</label>
                          <input id="self-city" name="city" type="text" required maxlength="100" value="<?= e($selfValues['city']) ?>" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                          <p id="err-self-city" class="mt-1 <?= !empty($fieldErrors['city']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['city'] ?? '') ?></p>
                        </div>
                        <div>
                          <label for="self-state" class="mb-1.5 block text-xs font-semibold text-[#171717]">State *</label>
                          <input id="self-state" name="state" type="text" required maxlength="100" value="<?= e($selfValues['state']) ?>" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                          <p id="err-self-state" class="mt-1 <?= !empty($fieldErrors['state']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['state'] ?? '') ?></p>
                        </div>
                        <div>
                          <label for="self-pincode" class="mb-1.5 block text-xs font-semibold text-[#171717]">PIN Code *</label>
                          <input id="self-pincode" name="pincode" type="text" required maxlength="10" value="<?= e($selfValues['pincode']) ?>" placeholder="6-digit PIN" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                          <p id="err-self-pincode" class="mt-1 <?= !empty($fieldErrors['pincode']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['pincode'] ?? '') ?></p>
                        </div>
                      </div>

                      <div class="rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-4">
                        <label class="flex cursor-pointer items-start gap-3">
                          <input id="self-consent" name="declaration_consent" type="checkbox" value="1" required class="mt-1 size-4 shrink-0 rounded border-[#d9d6d0] text-[#1C5973] focus:ring-[#1C5973]" />
                          <span class="text-xs leading-relaxed text-[#45433f]">
                            I confirm that the above details are accurate and consent to the selected ACESD Authorized Training Institute reviewing my registration for admission.
                          </span>
                        </label>
                        <p id="err-self-declaration_consent" class="mt-1.5 <?= !empty($fieldErrors['declaration_consent']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['declaration_consent'] ?? '') ?></p>
                      </div>

                      <button type="submit" id="enroll-self-submit" class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#1C5973] px-6 text-sm font-semibold text-white transition-colors hover:bg-[#17485d] disabled:cursor-not-allowed disabled:opacity-60">
                        <span>Submit Self Registration</span>
                        <i data-lucide="arrow-right" class="size-4"></i>
                      </button>
                    </form>
                  </div>

                  <!-- TAB 2: INSTITUTE REGISTRATION -->
                  <div id="tab-panel-institute" role="tabpanel" aria-labelledby="tab-btn-institute" class="<?= $activeTab === 'institute' ? '' : 'hidden ' ?>mt-6">
                    <?php if (!$authInstAccount): ?>
                      <div class="rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-6 text-center sm:p-8">
                        <div class="mx-auto grid size-12 place-items-center rounded-2xl bg-[#1C5973]/12 text-[#1C5973]">
                          <i data-lucide="lock" class="size-6"></i>
                        </div>
                        <h3 class="mt-4 text-lg font-semibold text-[#171717]">Authorized Institute Sign-In Required</h3>
                        <p class="mx-auto mt-2 max-w-md text-xs leading-relaxed text-[#74716c]">
                          Only verified ACESD Authorized Training Institutes can register students under <strong>Institute Registration</strong>. Anonymous submissions are disabled to protect centre identity integrity.
                        </p>
                        <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                          <a
                            href="<?= e(instituteUrl('login.php?next=' . urlencode('enroll.php?tab=institute'))) ?>"
                            class="inline-flex h-11 items-center gap-2 rounded-full bg-[#1C5973] px-6 text-sm font-medium text-white transition hover:bg-[#17485d]"
                          >
                            <i data-lucide="building-2" class="size-4"></i>
                            Sign In as Authorized Institute
                          </a>
                          <a
                            href="<?= e(appUrl('become-a-partner.php')) ?>"
                            class="inline-flex h-11 items-center rounded-full border border-[#d9d6d0] bg-white px-5 text-sm font-medium text-[#171717] hover:border-[#1C5973]"
                          >
                            Become a Partner
                          </a>
                        </div>
                      </div>
                    <?php else: ?>
                      <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 text-xs text-emerald-900">
                        <div>
                          <p class="font-semibold">Authenticated as <?= e($authInstAccount['centre_name']) ?></p>
                          <p class="mt-0.5 text-emerald-800">Registrations recorded here automatically receive <span class="font-mono font-semibold">Institute Registration</span> source tracking.</p>
                        </div>
                        <a href="<?= e(instituteUrl('index.php')) ?>" class="font-semibold text-[#1C5973] underline">Open Portal &rarr;</a>
                      </div>

                      <form id="enroll-institute-form" method="POST" action="<?= e(appUrl('enroll.php?tab=institute')) ?>" novalidate class="space-y-5">
                        <?= csrfField() ?>
                        <input type="hidden" name="reg_mode" value="institute" />
                        <div class="hidden" aria-hidden="true">
                          <input name="website_hp" type="text" tabindex="-1" autocomplete="off" />
                        </div>

                        <div class="grid gap-4 sm:grid-cols-3">
                          <div class="sm:col-span-2">
                            <label class="mb-1.5 block text-xs font-semibold text-[#171717]">Training Institute (Authenticated)</label>
                            <input type="text" readonly value="<?= e($authInstAccount['centre_name']) ?>" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 text-sm font-semibold text-[#171717]" />
                          </div>
                          <div>
                            <label class="mb-1.5 block text-xs font-semibold text-[#171717]">Centre Code</label>
                            <input type="text" readonly value="<?= e($authInstAccount['centre_code'] ?? '') ?>" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 font-mono text-sm font-semibold text-[#1C5973]" />
                          </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                          <div>
                            <label for="inst-course-id" class="mb-1.5 block text-xs font-semibold text-[#171717]">Authorized Course *</label>
                            <select id="inst-course-id" name="course_id" required class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none">
                              <?php if (empty($authInstCourses)): ?>
                                <option value="">No authorized courses assigned yet</option>
                              <?php else: ?>
                                <?php foreach ($authInstCourses as $ic): ?>
                                  <option value="<?= (int)$ic['id'] ?>" <?= (int)$instValues['course_id'] === (int)$ic['id'] ? 'selected' : '' ?>>
                                    <?= e($ic['title']) ?><?= !empty($ic['course_code']) ? ' (' . e($ic['course_code']) . ')' : '' ?>
                                  </option>
                                <?php endforeach; ?>
                              <?php endif; ?>
                            </select>
                            <p id="err-inst-course_id" class="mt-1 <?= !empty($fieldErrors['inst_course_id']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['inst_course_id'] ?? '') ?></p>
                          </div>
                          <div>
                            <label for="inst-batch-name" class="mb-1.5 block text-xs font-semibold text-[#171717]">Batch Name (Optional)</label>
                            <input id="inst-batch-name" name="batch_name" type="text" maxlength="100" value="<?= e($instValues['batch_name']) ?>" placeholder="e.g., Batch Morning-2026" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                          </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                          <div>
                            <label for="inst-full-name" class="mb-1.5 block text-xs font-semibold text-[#171717]">Student Full Name *</label>
                            <input id="inst-full-name" name="full_name" type="text" required maxlength="255" value="<?= e($instValues['full_name']) ?>" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                            <p id="err-inst-full_name" class="mt-1 <?= !empty($fieldErrors['inst_full_name']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['inst_full_name'] ?? '') ?></p>
                          </div>
                          <div>
                            <label for="inst-mobile" class="mb-1.5 block text-xs font-semibold text-[#171717]">Mobile Number *</label>
                            <input id="inst-mobile" name="mobile" type="tel" required maxlength="20" value="<?= e($instValues['mobile']) ?>" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                            <p id="err-inst-mobile" class="mt-1 <?= !empty($fieldErrors['inst_mobile']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['inst_mobile'] ?? '') ?></p>
                          </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-3">
                          <div>
                            <label for="inst-email" class="mb-1.5 block text-xs font-semibold text-[#171717]">Email Address *</label>
                            <input id="inst-email" name="email" type="email" required maxlength="191" value="<?= e($instValues['email']) ?>" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                            <p id="err-inst-email" class="mt-1 <?= !empty($fieldErrors['inst_email']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['inst_email'] ?? '') ?></p>
                          </div>
                          <div>
                            <label for="inst-dob" class="mb-1.5 block text-xs font-semibold text-[#171717]">Date of Birth *</label>
                            <input id="inst-dob" name="date_of_birth" type="date" required value="<?= e($instValues['date_of_birth']) ?>" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                            <p id="err-inst-date_of_birth" class="mt-1 <?= !empty($fieldErrors['inst_date_of_birth']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['inst_date_of_birth'] ?? '') ?></p>
                          </div>
                          <div>
                            <label for="inst-gender" class="mb-1.5 block text-xs font-semibold text-[#171717]">Gender *</label>
                            <select id="inst-gender" name="gender" required class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none">
                              <option value="">-- Select --</option>
                              <option value="Male" <?= $instValues['gender'] === 'Male' ? 'selected' : '' ?>>Male</option>
                              <option value="Female" <?= $instValues['gender'] === 'Female' ? 'selected' : '' ?>>Female</option>
                              <option value="Other" <?= $instValues['gender'] === 'Other' ? 'selected' : '' ?>>Other</option>
                            </select>
                            <p id="err-inst-gender" class="mt-1 <?= !empty($fieldErrors['inst_gender']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['inst_gender'] ?? '') ?></p>
                          </div>
                        </div>

                        <div>
                          <label for="inst-address" class="mb-1.5 block text-xs font-semibold text-[#171717]">Complete Address *</label>
                          <textarea id="inst-address" name="address" rows="2" required maxlength="500" class="w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 py-2.5 text-sm focus:border-[#1C5973] focus:outline-none"><?= e($instValues['address']) ?></textarea>
                          <p id="err-inst-address" class="mt-1 <?= !empty($fieldErrors['inst_address']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['inst_address'] ?? '') ?></p>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-3">
                          <div>
                            <label for="inst-city" class="mb-1.5 block text-xs font-semibold text-[#171717]">City</label>
                            <input id="inst-city" name="city" type="text" maxlength="100" value="<?= e($instValues['city']) ?>" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                          </div>
                          <div>
                            <label for="inst-state" class="mb-1.5 block text-xs font-semibold text-[#171717]">State</label>
                            <input id="inst-state" name="state" type="text" maxlength="100" value="<?= e($instValues['state']) ?>" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                          </div>
                          <div>
                            <label for="inst-pincode" class="mb-1.5 block text-xs font-semibold text-[#171717]">PIN Code</label>
                            <input id="inst-pincode" name="pincode" type="text" maxlength="10" value="<?= e($instValues['pincode']) ?>" class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-white px-3.5 text-sm focus:border-[#1C5973] focus:outline-none" />
                          </div>
                        </div>

                        <div class="rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-4">
                          <label class="flex cursor-pointer items-start gap-3">
                            <input id="inst-consent" name="declaration_consent" type="checkbox" value="1" required class="mt-1 size-4 shrink-0 rounded border-[#d9d6d0] text-[#1C5973] focus:ring-[#1C5973]" />
                            <span class="text-xs leading-relaxed text-[#45433f]">
                              I confirm as an authorized representative of <?= e($authInstAccount['centre_name']) ?> that student identity documents and admission eligibility have been verified.
                            </span>
                          </label>
                          <p id="err-inst-declaration_consent" class="mt-1.5 <?= !empty($fieldErrors['inst_declaration_consent']) ? '' : 'hidden ' ?>text-xs font-medium text-red-600"><?= e($fieldErrors['inst_declaration_consent'] ?? '') ?></p>
                        </div>

                        <button type="submit" id="enroll-inst-submit" <?= empty($authInstCourses) ? 'disabled' : '' ?> class="flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#ff7a2f] px-6 text-sm font-semibold text-white transition-colors hover:bg-[#e86920] disabled:cursor-not-allowed disabled:opacity-60">
                          <span>Register Student Under Institute</span>
                          <i data-lucide="arrow-right" class="size-4"></i>
                        </button>
                      </form>
                    <?php endif; ?>
                  </div>
                </div>
              </div>

              <!-- Right Column: Sticky Course Summary -->
              <?php if ($selSummary): ?>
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
              <?php endif; ?>
            </div>
          </section>
        <?php endif; ?>

        <!-- Centered Professional Registration Success Modal -->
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
                  <p id="enroll-modal-kicker" class="text-[11px] font-semibold tracking-[0.14em] text-white/80 uppercase">
                    <?= ($submissionResult['mode'] ?? '') === 'institute' ? 'Enrollment Completed' : 'Registration Recorded' ?>
                  </p>
                  <h2 id="enroll-modal-title" class="mt-0.5 text-xl font-semibold tracking-[-0.015em] text-white sm:text-2xl">
                    <?= ($submissionResult['mode'] ?? '') === 'institute' ? 'Student Registered Successfully' : 'Registration Request Submitted' ?>
                  </h2>
                </div>
              </div>
            </div>

            <div class="space-y-5 p-6 sm:p-7">
              <p id="enroll-modal-message" class="text-sm leading-relaxed text-[#45433f]">
                <?php if ($submissionResult): ?>
                  <?php if ($submissionResult['mode'] === 'institute'): ?>
                    <strong><?= e($submissionResult['full_name']) ?></strong> has been officially enrolled under <strong><?= e($submissionResult['centre_label']) ?></strong> for <strong><?= e($submissionResult['course_title']) ?></strong>.
                  <?php else: ?>
                    Thank you, <strong><?= e($submissionResult['full_name']) ?></strong>. Your self-registration inquiry for <strong><?= e($submissionResult['course_title']) ?></strong> has been routed to <strong><?= e($submissionResult['centre_label']) ?></strong>.
                  <?php endif; ?>
                <?php endif; ?>
              </p>

              <div class="rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <p id="enroll-modal-ref-label" class="text-[11px] font-semibold tracking-[0.08em] text-[#74716c] uppercase">
                      <?= e($submissionResult['ref_label'] ?? 'Application Reference No.') ?>
                    </p>
                    <p id="enroll-modal-ref" class="mt-1 font-mono text-lg font-bold tracking-wide text-[#1C5973]">
                      <?= $submissionResult ? e($submissionResult['ref_value']) : 'APP-XXXX' ?>
                    </p>
                  </div>
                  <div class="flex items-center gap-2">
                    <span id="enroll-modal-status-badge" class="inline-flex items-center gap-1.5 rounded-full <?= ($submissionResult['mode'] ?? '') === 'institute' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?> px-3 py-1 text-xs font-semibold">
                      <span class="size-1.5 rounded-full <?= ($submissionResult['mode'] ?? '') === 'institute' ? 'bg-emerald-600' : 'bg-amber-600' ?>"></span>
                      <span><?= ($submissionResult['mode'] ?? '') === 'institute' ? 'Officially Enrolled' : 'Pending Review' ?></span>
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
                <div class="border-t border-[#d9d6d0]/70 pt-2.5 text-xs text-[#45433f]">
                  <span class="font-semibold text-[#74716c] uppercase tracking-[0.06em]">Course:</span>
                  <span id="enroll-modal-course" class="ml-1 font-semibold text-[#171717]"><?= $submissionResult ? e($submissionResult['course_title']) : '' ?></span>
                </div>
              </div>

              <div class="flex items-start gap-2.5 rounded-xl border border-[#1C5973]/15 bg-[#1C5973]/5 px-4 py-3 text-xs leading-relaxed text-[#45433f]">
                <i data-lucide="shield-check" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                <span id="enroll-modal-note">
                  <?= ($submissionResult['mode'] ?? '') === 'institute'
                    ? 'The student record and course enrollment are now active in both your Institute Portal and the central ACESD registry.'
                    : 'Please save your Application Reference No. Your selected Authorized Training Institute will verify and confirm your enrollment.' ?>
                </span>
              </div>

              <div class="flex flex-wrap items-center justify-end gap-3 border-t border-[#d9d6d0]/70 pt-4">
                <a
                  href="<?= e(appUrl('enroll.php')) ?>"
                  class="inline-flex h-10.5 items-center justify-center rounded-full border border-[#d9d6d0] bg-white px-4.5 text-sm font-medium text-[#171717] transition hover:border-[#1C5973]"
                >
                  Register Another
                </a>
                <?php if ($authInstAccount): ?>
                  <a
                    href="<?= e(instituteUrl('students/index.php')) ?>"
                    class="inline-flex h-10.5 items-center justify-center rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-4.5 text-sm font-medium text-[#171717] transition hover:border-[#1C5973]"
                  >
                    Institute Students
                  </a>
                <?php else: ?>
                  <a
                    href="<?= e(appUrl('')) ?>"
                    class="inline-flex h-10.5 items-center justify-center rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-4.5 text-sm font-medium text-[#171717] transition hover:border-[#1C5973]"
                  >
                    Homepage
                  </a>
                <?php endif; ?>
                <button
                  type="button"
                  data-close-enroll-modal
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
    <script type="application/json" id="acesd-enroll-courses-data"><?= json_encode($courseSummaryMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
  </body>
</html>
