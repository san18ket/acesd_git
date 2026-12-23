<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';

$activePublicPage = 'verify-certificate';
$publicShell      = getPublicShellState();
$siteName         = $publicShell['siteName'];

$isPost            = ($_SERVER['REQUEST_METHOD'] === 'POST');
$hasExplicitEnroll = !$isPost && array_key_exists('enrollment_no', $_GET);
$rawEnrollParam    = $hasExplicitEnroll ? trim((string)$_GET['enrollment_no']) : '';
$rawQuery          = $isPost
    ? trim((string)($_POST['query'] ?? $_POST['certificate_id'] ?? $_POST['enrollment_no'] ?? ''))
    : ($hasExplicitEnroll
        ? $rawEnrollParam
        : trim((string)($_GET['query'] ?? $_GET['certificate_id'] ?? $_GET['cert'] ?? $_GET['id'] ?? '')));

$redirectToToken = static function (string $token): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    header('Location: ' . buildCertificateVerificationUrl($token, false), true, 302);
    exit;
};

$initialState   = 'idle'; // idle | valid | revoked | invalid | error
$initialMessage = '';
$initialCerts   = [];

if ($isPost && !verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
    $initialState   = 'error';
    $initialMessage = 'Security token expired. Please refresh the page and try again.';
} elseif ($hasExplicitEnroll && $rawEnrollParam === '') {
    $initialState   = 'invalid';
    $initialMessage = 'Enrollment number is missing from the verification link. Please enter your Enrollment Number or Certificate ID below.';
} elseif ($rawQuery !== '') {
    $rlVer = consumeRateLimit('cert_verify', 45, 60, '', 0, true);
    if (!empty($rlVer['limited'])) {
        $initialState   = 'error';
        $initialMessage = 'Too many verification lookups. Please wait briefly before retrying.';
    } elseif (mb_strlen($rawQuery) > 100 || !preg_match('/^[A-Za-z0-9\/\-\s._]+$/', $rawQuery)) {
        $initialState   = 'invalid';
        $initialMessage = $hasExplicitEnroll
            ? 'Malformed enrollment number format. Use letters, numbers, hyphens, or slashes only.'
            : 'Invalid verification reference format. Use letters, numbers, hyphens, or slashes only.';
    } else {
        try {
            $issuerName = $siteName;
            if ($hasExplicitEnroll) {
                $enrRes = verifyCertificateByEnrollmentNo($rawEnrollParam);
                $st     = (string)($enrRes['status'] ?? 'not_found');
                if ((!empty($enrRes['valid']) || $st === 'revoked') && !empty($enrRes['verification_token']) && isValidVerificationTokenFormat((string)$enrRes['verification_token'])) {
                    $redirectToToken((string)$enrRes['verification_token']);
                }
                if (!empty($enrRes['valid'])) {
                    $initialState   = 'valid';
                    $initialCerts[] = [
                        'certificate_id'     => (string)($enrRes['certificate_id'] ?? ''),
                        'verification_token' => (string)($enrRes['verification_token'] ?? ''),
                        'student_name'       => (string)($enrRes['student_name'] ?? ''),
                        'student_id'         => (string)($enrRes['student_code'] ?? ''),
                        'enrollment_no'      => (string)($enrRes['enrollment_no'] ?? ''),
                        'registration_no'    => (string)($enrRes['registration_no'] ?? ''),
                        'course'             => (string)($enrRes['course_name'] ?? 'Certified Programme'),
                        'grade'              => (string)($enrRes['grade'] ?? ''),
                        'issue_date'         => (string)($enrRes['issue_date'] ?? ''),
                        'status'             => 'Valid',
                        'issued_by'          => $issuerName,
                    ];
                } elseif ($st === 'revoked') {
                    $initialState   = 'revoked';
                    $initialMessage = 'This certificate has been revoked by administration and is no longer valid.';
                } elseif ($st === 'not_issued') {
                    $initialState   = 'invalid';
                    $initialMessage = 'An enrollment record was found for this reference, but an official certificate has not been issued yet.';
                } elseif ($st === 'ambiguous') {
                    $initialState   = 'invalid';
                    $initialMessage = 'Multiple legacy certificate records share this enrollment number. Please enter the exact Certificate ID printed on the certificate.';
                } elseif ($st === 'malformed' || $st === 'missing') {
                    $initialState   = 'invalid';
                    $initialMessage = (string)($enrRes['message'] ?? 'Invalid enrollment number.');
                } else {
                    $initialState   = 'invalid';
                    $initialMessage = 'No matching issued certificate was found for this enrollment number.';
                }
            } else {
                $certRes = verifyCertificateCode($rawQuery);
                if ((!empty($certRes['valid']) || ($certRes['message'] ?? '') === 'Certificate Revoked')
                    && !empty($certRes['verification_token'])
                    && isValidVerificationTokenFormat((string)$certRes['verification_token'])
                ) {
                    $redirectToToken((string)$certRes['verification_token']);
                }
                if (!empty($certRes['valid'])) {
                    $initialState = 'valid';
                    $initialCerts[] = [
                        'certificate_id'     => (string)($certRes['certificate_id'] ?? ''),
                        'verification_token' => (string)($certRes['verification_token'] ?? ''),
                        'student_name'       => (string)($certRes['student_name'] ?? ''),
                        'student_id'         => (string)($certRes['student_code'] ?? ''),
                        'enrollment_no'      => (string)($certRes['enrollment_no'] ?? ''),
                        'registration_no'    => (string)($certRes['registration_no'] ?? ''),
                        'course'             => (string)($certRes['course_name'] ?? 'Certified Programme'),
                        'grade'              => (string)($certRes['grade'] ?? ''),
                        'issue_date'         => (string)($certRes['issue_date'] ?? ''),
                        'status'             => ucfirst(strtolower((string)($certRes['status'] ?? 'valid'))),
                        'issued_by'          => $issuerName,
                    ];
                } elseif (($certRes['message'] ?? '') === 'Certificate Revoked') {
                    $initialState   = 'revoked';
                    $initialMessage = 'This certificate has been revoked by administration and is no longer valid.';
                } else {
                    // Check exact course-wise Enrollment Number match before broader Student ID / Registration No. lookup
                    $enrRes = verifyCertificateByEnrollmentNo($rawQuery);
                    $enrSt  = (string)($enrRes['status'] ?? 'not_found');
                    if ((!empty($enrRes['valid']) || $enrSt === 'revoked') && !empty($enrRes['verification_token']) && isValidVerificationTokenFormat((string)$enrRes['verification_token'])) {
                        $redirectToToken((string)$enrRes['verification_token']);
                    }
                    if (!empty($enrRes['valid'])) {
                        $initialState   = 'valid';
                        $initialCerts[] = [
                            'certificate_id'     => (string)($enrRes['certificate_id'] ?? ''),
                            'verification_token' => (string)($enrRes['verification_token'] ?? ''),
                            'student_name'       => (string)($enrRes['student_name'] ?? ''),
                            'student_id'         => (string)($enrRes['student_code'] ?? ''),
                            'enrollment_no'      => (string)($enrRes['enrollment_no'] ?? ''),
                            'registration_no'    => (string)($enrRes['registration_no'] ?? ''),
                            'course'             => (string)($enrRes['course_name'] ?? 'Certified Programme'),
                            'grade'              => (string)($enrRes['grade'] ?? ''),
                            'issue_date'         => (string)($enrRes['issue_date'] ?? ''),
                            'status'             => 'Valid',
                            'issued_by'          => $issuerName,
                        ];
                    } elseif ($enrSt === 'revoked') {
                        $initialState   = 'revoked';
                        $initialMessage = 'This certificate has been revoked by administration and is no longer valid.';
                    } elseif ($enrSt === 'ambiguous') {
                        $initialState   = 'invalid';
                        $initialMessage = (string)$enrRes['message'];
                    } elseif ($enrSt === 'not_issued') {
                        $initialState   = 'invalid';
                        $initialMessage = 'An enrollment record exists for this reference, but no official certificate has been issued yet.';
                    } else {
                        $student = getStudentByStudentCode($rawQuery)
                                ?? getStudentByRegistrationNo($rawQuery)
                                ?? getStudentByEnrollmentNo($rawQuery);

                        if (!$student) {
                            $initialState   = 'invalid';
                            $initialMessage = 'No matching issued certificate was found for this reference.';
                        } else {
                            $allCourses = getStudentCoursesCertStatus((int)$student['id']);
                            $qLower     = strtolower($rawQuery);
                            $isStuMatch = strtolower((string)($student['student_id'] ?? '')) === $qLower;
                            foreach ($allCourses as $sc) {
                                if (empty($sc['is_certified']) || empty($sc['certificate_id'])) {
                                    continue;
                                }
                                if (!$isStuMatch) {
                                    $scEnr  = strtolower((string)($sc['enrollment_no'] ?? ''));
                                    $scReg  = strtolower((string)($sc['registration_no'] ?? ''));
                                    $stuEnr = strtolower((string)($student['enrollment_no'] ?? ''));
                                    $stuReg = strtolower((string)($student['registration_no'] ?? ''));
                                    $courseMatches  = ($scEnr !== '' && $scEnr === $qLower) || ($scReg !== '' && $scReg === $qLower);
                                    $studentMatches = ($stuEnr !== '' && $stuEnr === $qLower) || ($stuReg !== '' && $stuReg === $qLower);
                                    if (!$courseMatches && !$studentMatches) {
                                        continue;
                                    }
                                }
                                $tok = strtolower(trim((string)($sc['verification_token'] ?? '')));
                                if (!isValidVerificationTokenFormat($tok) && !empty($sc['cert_db_id'])) {
                                    $tok = ensureCertificateVerificationToken(getPdo(), (int)$sc['cert_db_id']);
                                }
                                $initialCerts[] = [
                                    'certificate_id'     => (string)$sc['certificate_id'],
                                    'verification_token' => $tok,
                                    'verification_url'   => isValidVerificationTokenFormat($tok) ? buildCertificateVerificationUrl($tok, false) : '',
                                    'student_name'       => (string)$student['full_name'],
                                    'student_id'         => (string)($student['student_id'] ?? ''),
                                    'enrollment_no'      => (string)($sc['enrollment_no'] ?: ($student['enrollment_no'] ?? '')),
                                    'registration_no'    => (string)($sc['registration_no'] ?: ($student['registration_no'] ?? '')),
                                    'course'             => (string)($sc['course_name'] ?? 'Certified Programme'),
                                    'grade'              => (string)($sc['grade'] ?? ''),
                                    'issue_date'         => (string)($sc['issue_date'] ?? ''),
                                    'status'             => 'Valid',
                                    'issued_by'          => $issuerName,
                                ];
                            }

                            if (count($initialCerts) === 1 && !empty($initialCerts[0]['verification_token']) && isValidVerificationTokenFormat((string)$initialCerts[0]['verification_token'])) {
                                $redirectToToken((string)$initialCerts[0]['verification_token']);
                            } elseif (!empty($initialCerts)) {
                                $initialState = 'valid';
                            } else {
                                $revStmt = getPdo()->prepare('SELECT `id`, `certificate_id`, `verification_token` FROM `certificates` WHERE `student_id` = :sid AND `status` = "revoked" ORDER BY `id` DESC LIMIT 1');
                                $revStmt->execute([':sid' => (int)$student['id']]);
                                $revRow = $revStmt->fetch(PDO::FETCH_ASSOC);
                                if ($revRow) {
                                    $revTok = strtolower(trim((string)($revRow['verification_token'] ?? '')));
                                    if (!isValidVerificationTokenFormat($revTok)) {
                                        $revTok = ensureCertificateVerificationToken(getPdo(), (int)$revRow['id']);
                                    }
                                    if (isValidVerificationTokenFormat($revTok)) {
                                        $redirectToToken($revTok);
                                    }
                                    $initialState   = 'revoked';
                                    $initialMessage = 'The certificate associated with this record has been revoked and is no longer valid.';
                                } else {
                                    $initialState   = 'invalid';
                                    $initialMessage = 'A student record exists for this reference, but no valid certificate has been issued yet.';
                                }
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            if (function_exists('logAppError')) {
                logAppError('Public certificate verification error: ' . $e->getMessage());
            }
            $initialState   = 'error';
            $initialMessage = 'Verification Temporarily Unavailable. Please try again shortly.';
        }
    }
}
?>
<!doctype html>
<html lang="en"<?= function_exists('getPublicThemeAttr') ? getPublicThemeAttr() : '' ?>>
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" type="image/jpeg" href="<?= e($publicShell['logoAssetUrl']) ?>" />
    <title>Verify Certificate — <?= e($siteName) ?></title>
    <meta name="description" content="Verify the authenticity of official <?= e($siteName) ?> certificates by Certificate ID, Student ID, Enrollment Number, or Registration Number." />
    <link rel="canonical" href="<?= e(appFullUrl('verify-certificate.php')) ?>" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  </head>
  <body class="min-h-screen bg-[#f8f7f3] text-[#171717]">
    <div class="n3-root n3-bg flex min-h-screen w-full flex-col antialiased text-[#171717]">
      <?php require INCLUDES_PATH . '/public_header.php'; ?>

      <main class="mx-auto w-full max-w-360 flex-1 px-5 py-10 sm:px-8 sm:py-14 lg:px-14">
        <div class="mx-auto max-w-3xl">
          <!-- Page Heading -->
          <div class="text-center">
            <p class="inline-flex items-center gap-2 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-3.5 py-1 text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">
              <i data-lucide="shield-check" class="size-3.5"></i>
              Official Credential Registry
            </p>
            <h1 class="mt-3 text-3xl font-medium tracking-[-0.03em] text-[#171717] sm:text-4xl">
              Verify Certificate
            </h1>
            <p class="mx-auto mt-2.5 max-w-xl text-sm leading-relaxed text-[#74716c] sm:text-base">
              Enter a Certificate ID, Student ID, Enrollment Number, or Registration Number to confirm whether an official <?= e($siteName) ?> credential has been issued and remains valid.
            </p>
          </div>

          <!-- Search Form Card -->
          <div class="mt-8 rounded-3xl border border-[#d9d6d0] bg-white p-6 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)] sm:p-8">
            <form id="verify-cert-form" method="POST" action="<?= e(appUrl('verify-certificate.php')) ?>" novalidate class="space-y-3">
              <input type="hidden" name="csrf_token" value="<?= e(ensureCsrfToken()) ?>" />
              <label for="verify-cert-input" class="block text-xs font-semibold tracking-[0.06em] text-[#171717] uppercase">
                Certificate ID / Student ID / Enrollment No. / Registration No.
              </label>
              <div class="flex flex-col gap-3 sm:flex-row">
                <div class="relative flex-1">
                  <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-[#74716c]"></i>
                  <input
                    id="verify-cert-input"
                    name="query"
                    type="text"
                    value="<?= e($rawQuery) ?>"
                    placeholder="e.g. ACE/2026/PY/08 or ACESD-CERT-2026-0001"
                    autocomplete="off"
                    required
                    class="h-12 w-full rounded-full border border-[#d9d6d0] bg-[#f8f7f3] pr-4 pl-11 text-sm text-[#171717] transition-colors focus:border-[#1C5973] focus:bg-white focus:outline-none"
                  />
                </div>
                <button
                  type="submit"
                  id="verify-cert-submit"
                  class="inline-flex h-12 shrink-0 cursor-pointer items-center justify-center gap-2 rounded-full bg-[#1C5973] px-7 text-sm font-semibold text-white transition-colors hover:bg-[#144257] disabled:cursor-not-allowed disabled:opacity-60"
                >
                  <i data-lucide="shield-check" class="size-4"></i>
                  <span id="verify-cert-submit-label">Verify Certificate</span>
                </button>
              </div>
              <p class="text-xs text-[#74716c]">
                Only issued, active certificates are confirmed as verified. An uncertified student enrollment does not constitute an issued certificate.
              </p>
            </form>

            <!-- Loading State -->
            <div id="verify-cert-loading" class="mt-6 hidden items-center justify-center gap-2.5 rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-5 text-sm font-medium text-[#1C5973]">
              <i data-lucide="clock" class="size-4"></i>
              <span>Checking central certificate registry...</span>
            </div>

            <!-- Valid Certificate Result Container -->
            <div id="verify-cert-valid" class="<?= $initialState === 'valid' ? '' : 'hidden ' ?>mt-6 space-y-4" aria-live="polite">
              <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-emerald-900">
                <div class="flex items-center gap-2 text-sm font-semibold">
                  <i data-lucide="badge-check" class="size-5 text-emerald-700"></i>
                  <span id="verify-valid-heading">
                    <?= count($initialCerts) > 1 ? count($initialCerts) . ' Verified Certificates Found' : 'Verified Authentic Certificate' ?>
                  </span>
                </div>
                <span class="rounded-full bg-emerald-700 px-2.5 py-0.5 text-[11px] font-semibold text-white">Valid</span>
              </div>

              <div id="verify-cert-cards" class="space-y-4">
                <?php if ($initialState === 'valid'): ?>
                  <?php foreach ($initialCerts as $vc): ?>
                    <article class="rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-5">
                      <div class="flex flex-wrap items-start justify-between gap-3 border-b border-[#d9d6d0] pb-3.5">
                        <div>
                          <p class="text-[11px] font-semibold tracking-[0.08em] text-[#74716c] uppercase">Certificate Holder</p>
                          <h2 class="mt-0.5 text-lg font-semibold text-[#171717]"><?= e($vc['student_name']) ?></h2>
                          <p class="text-sm font-medium text-[#1C5973]"><?= e($vc['course']) ?></p>
                        </div>
                        <span class="inline-flex items-center gap-1 rounded-full bg-white px-3 py-1 text-xs font-semibold text-[#1C5973] border border-[#1C5973]/25">
                          <i data-lucide="award" class="size-3.5"></i>
                          <?= e($vc['grade'] !== '' ? 'Grade: ' . $vc['grade'] : 'Certified') ?>
                        </span>
                      </div>

                      <dl class="mt-3.5 grid gap-2.5 text-xs sm:grid-cols-2">
                        <div class="rounded-xl bg-white px-3.5 py-2.5 border border-[#efede7]">
                          <dt class="text-[#74716c]">Certificate ID</dt>
                          <dd class="mt-0.5 font-mono font-semibold text-[#171717]"><?= e($vc['certificate_id']) ?></dd>
                        </div>
                        <div class="rounded-xl bg-white px-3.5 py-2.5 border border-[#efede7]">
                          <dt class="text-[#74716c]">Student ID</dt>
                          <dd class="mt-0.5 font-mono font-semibold text-[#171717]"><?= e($vc['student_id'] !== '' ? $vc['student_id'] : '—') ?></dd>
                        </div>
                        <?php if ($vc['enrollment_no'] !== ''): ?>
                        <div class="rounded-xl bg-white px-3.5 py-2.5 border border-[#efede7]">
                          <dt class="text-[#74716c]">Enrollment No.</dt>
                          <dd class="mt-0.5 font-mono font-semibold text-[#171717]"><?= e($vc['enrollment_no']) ?></dd>
                        </div>
                        <?php endif; ?>
                        <?php if ($vc['registration_no'] !== ''): ?>
                        <div class="rounded-xl bg-white px-3.5 py-2.5 border border-[#efede7]">
                          <dt class="text-[#74716c]">Registration No.</dt>
                          <dd class="mt-0.5 font-mono font-semibold text-[#171717]"><?= e($vc['registration_no']) ?></dd>
                        </div>
                        <?php endif; ?>
                        <div class="rounded-xl bg-white px-3.5 py-2.5 border border-[#efede7]">
                          <dt class="text-[#74716c]">Issue Date</dt>
                          <dd class="mt-0.5 font-semibold text-[#171717]">
                            <?= $vc['issue_date'] !== '' ? e(date('d M Y', strtotime($vc['issue_date']))) : 'Issued' ?>
                          </dd>
                        </div>
                        <div class="rounded-xl bg-white px-3.5 py-2.5 border border-[#efede7]">
                          <dt class="text-[#74716c]">Grade</dt>
                          <dd class="mt-0.5 font-semibold text-[#171717]"><?= e($vc['grade'] !== '' ? $vc['grade'] : 'Certified') ?></dd>
                        </div>
                        <div class="rounded-xl bg-white px-3.5 py-2.5 border border-[#efede7]">
                          <dt class="text-[#74716c]">Issued By</dt>
                          <dd class="mt-0.5 font-semibold text-[#171717]"><?= e($vc['issued_by']) ?></dd>
                        </div>
                      </dl>

                      <div class="mt-3.5 flex flex-wrap items-center justify-between gap-2 text-xs text-[#74716c]">
                        <span>Current Validity: <strong class="text-emerald-700"><?= e($vc['status']) ?></strong></span>
                        <?php if (!empty($vc['verification_url'])): ?>
                          <a href="<?= e((string)$vc['verification_url']) ?>" class="font-semibold text-[#1C5973] hover:underline">Open Official Digital Credential &rarr;</a>
                        <?php else: ?>
                          <span class="font-medium text-[#1C5973]">Official Registry Record</span>
                        <?php endif; ?>
                      </div>
                    </article>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </div>

            <!-- Revoked Certificate Result -->
            <div id="verify-cert-revoked" class="<?= $initialState === 'revoked' ? '' : 'hidden ' ?>mt-6 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-amber-950" role="alert">
              <div class="flex items-start gap-3">
                <i data-lucide="alert-circle" class="mt-0.5 size-5 shrink-0 text-amber-700"></i>
                <div>
                  <h2 class="text-sm font-semibold">Certificate Revoked</h2>
                  <p id="verify-revoked-msg" class="mt-1 text-xs leading-relaxed text-amber-900">
                    <?= $initialState === 'revoked' ? e($initialMessage) : '' ?>
                  </p>
                </div>
              </div>
            </div>

            <!-- Invalid / Not Found Result -->
            <div id="verify-cert-invalid" class="<?= $initialState === 'invalid' ? '' : 'hidden ' ?>mt-6 rounded-2xl border border-[#b45309]/30 bg-[#fffbeb] p-5 text-[#92400e]" role="alert">
              <div class="flex items-start gap-3">
                <i data-lucide="alert-circle" class="mt-0.5 size-5 shrink-0 text-[#b45309]"></i>
                <div>
                  <h2 class="text-sm font-semibold">Certificate Not Verified</h2>
                  <p id="verify-invalid-msg" class="mt-1 text-xs leading-relaxed">
                    <?= $initialState === 'invalid' ? e($initialMessage) : '' ?>
                  </p>
                </div>
              </div>
            </div>

            <!-- Network / Server Error Result -->
            <div id="verify-cert-error" class="<?= $initialState === 'error' ? '' : 'hidden ' ?>mt-6 rounded-2xl border border-red-200 bg-red-50 p-5 text-red-900" role="alert">
              <div class="flex items-start gap-3">
                <i data-lucide="alert-circle" class="mt-0.5 size-5 shrink-0 text-red-700"></i>
                <div>
                  <h2 class="text-sm font-semibold">Verification Service Unavailable</h2>
                  <p id="verify-error-msg" class="mt-1 text-xs leading-relaxed">
                    <?= $initialState === 'error' ? e($initialMessage) : '' ?>
                  </p>
                </div>
              </div>
            </div>
          </div>

          <div class="mt-6 flex flex-wrap items-center justify-between gap-3 text-xs text-[#74716c]">
            <a href="<?= e(appUrl('#certificate')) ?>" class="inline-flex items-center gap-1.5 font-medium text-[#1C5973] hover:underline">
              <i data-lucide="arrow-left" class="size-3.5"></i>
              View Sample Certificate Specimen
            </a>
            <a href="<?= e(appUrl('studentverification.php')) ?>" class="font-medium text-[#74716c] hover:text-[#1C5973] hover:underline">
              Student Registry Lookup &rarr;
            </a>
          </div>
        </div>
      </main>

      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>
  </body>
</html>
