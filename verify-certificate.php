<?php
declare(strict_types=1);

/**
 * ACESD — Manual Certificate Verification Portal
 *
 * Mobile-first, lightweight verification page matching the standalone
 * QR digital credential verification portal (verify/index.php).
 *
 * Security & Architecture:
 * - POST submission with CSRF protection & server-side rate limiting
 * - Reuses canonical certificate verification functions (no duplicate logic)
 * - Valid/revoked matches redirect (302) to /verify/c/{64-hex-token}
 * - Enrollment numbers never appear in resulting verification URLs
 * - Preserves full compatibility with legacy QR URLs (?enrollment_no= / ?id= / ?cert= / ?query=)
 */

ob_start();
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/config/bootstrap.php';

$company      = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
$siteName     = !empty($company['name']) ? trim((string)$company['name']) : 'ACESD';
$compLogo     = !empty($company['logo']) ? resolveUploadUrl('company', (string)$company['logo']) : '';
$logoUrl      = $compLogo !== '' ? $compLogo : appUrl('assets/images/acesd-logo.jpg');
$homeUrl      = appUrl('');
$contactEmail = trim((string)($company['email'] ?? ''));
$contactPhone = trim((string)($company['mobile'] ?? ''));

$isPost            = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST');
$hasExplicitEnroll = !$isPost && array_key_exists('enrollment_no', $_GET);
$rawEnrollParam    = $hasExplicitEnroll ? trim((string)$_GET['enrollment_no']) : '';
$rawQuery          = $isPost
    ? trim((string)($_POST['enrollment_no'] ?? $_POST['query'] ?? $_POST['certificate_id'] ?? ''))
    : ($hasExplicitEnroll
        ? $rawEnrollParam
        : trim((string)($_GET['query'] ?? $_GET['certificate_id'] ?? $_GET['cert'] ?? $_GET['id'] ?? '')));

$redirectToToken = static function (string $token): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('Location: ' . buildCertificateVerificationUrl($token, false), true, 302);
    exit;
};

// Always prevent stale browser caching of verification status/CSRF tokens
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: ' . (($isPost || $rawQuery !== '') ? 'no-referrer' : 'strict-origin-when-cross-origin'));
    if ($isPost || $rawQuery !== '') {
        header('X-Robots-Tag: noindex, nofollow, noarchive');
    }
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'");
}

$initialState   = 'idle'; // idle | valid | revoked | invalid | error | rate_limited
$initialTitle   = '';
$initialMessage = '';
$initialCerts   = [];
$httpCode       = 200;

if ($isPost && !verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
    $initialState   = 'error';
    $initialTitle   = 'Session Expired';
    $initialMessage = 'Your verification session expired. Please submit the enrollment number again.';
    $httpCode       = 403;
} elseif ($isPost && $rawQuery === '') {
    $initialState   = 'invalid';
    $initialTitle   = 'Enrollment Number Required';
    $initialMessage = 'Please enter the enrollment number printed on your certificate and try again.';
    $httpCode       = 400;
} elseif ($hasExplicitEnroll && $rawEnrollParam === '') {
    $initialState   = 'invalid';
    $initialTitle   = 'Certificate Not Verified';
    $initialMessage = 'The enrollment number is missing from this verification link. Please enter your enrollment number below.';
    $httpCode       = 400;
} elseif ($rawQuery !== '') {
    $rlVer = consumeRateLimit('cert_verify', 45, 60, '', 0, true);
    if (!empty($rlVer['limited'])) {
        $initialState   = 'rate_limited';
        $initialTitle   = 'Too Many Attempts';
        $initialMessage = 'Too many verification lookups. Please wait a moment and try again.';
        $httpCode       = 429;
        if (!headers_sent()) {
            header('Retry-After: ' . max(1, (int)($rlVer['retry_after'] ?? 60)));
        }
    } elseif (mb_strlen($rawQuery) > 100 || !preg_match('/^[A-Za-z0-9\/\-\s._]+$/', $rawQuery)) {
        $initialState   = 'invalid';
        $initialTitle   = 'Certificate Not Verified';
        $initialMessage = 'We could not find a valid certificate with this enrollment number. Please check the number printed on your certificate and try again.';
        $httpCode       = 404;
    } else {
        try {
            $issuerName = $siteName;
            if ($hasExplicitEnroll) {
                $enrRes = verifyCertificateByEnrollmentNo($rawEnrollParam);
                $st     = (string)($enrRes['status'] ?? 'not_found');
                if ((!empty($enrRes['valid']) || $st === 'revoked')
                    && !empty($enrRes['verification_token'])
                    && isValidVerificationTokenFormat((string)$enrRes['verification_token'])
                ) {
                    $redirectToToken((string)$enrRes['verification_token']);
                }
                if ($st === 'revoked') {
                    $initialState   = 'revoked';
                    $initialTitle   = 'Certificate Revoked';
                    $initialMessage = 'This certificate has been revoked and is no longer valid according to official ' . $siteName . ' records.';
                    $httpCode       = 410;
                } elseif ($st === 'ambiguous') {
                    $initialState   = 'invalid';
                    $initialTitle   = 'Exact Reference Required';
                    $initialMessage = 'Multiple legacy certificate records share this enrollment number. Please enter the exact Certificate ID printed on your certificate.';
                    $httpCode       = 404;
                } else {
                    $initialState   = 'invalid';
                    $initialTitle   = 'Certificate Not Verified';
                    $initialMessage = 'We could not find a valid certificate with this enrollment number. Please check the number printed on your certificate and try again.';
                    $httpCode       = 404;
                }
            } else {
                // 1. Direct Certificate ID match
                $certRes = verifyCertificateCode($rawQuery);
                if ((!empty($certRes['valid']) || ($certRes['message'] ?? '') === 'Certificate Revoked')
                    && !empty($certRes['verification_token'])
                    && isValidVerificationTokenFormat((string)$certRes['verification_token'])
                ) {
                    $redirectToToken((string)$certRes['verification_token']);
                }
                if (($certRes['message'] ?? '') === 'Certificate Revoked') {
                    $initialState   = 'revoked';
                    $initialTitle   = 'Certificate Revoked';
                    $initialMessage = 'This certificate has been revoked and is no longer valid according to official ' . $siteName . ' records.';
                    $httpCode       = 410;
                } else {
                    // 2. Exact course-wise Enrollment Number match (covers modern, legacy & ACETECH formats)
                    $enrRes = verifyCertificateByEnrollmentNo($rawQuery);
                    $enrSt  = (string)($enrRes['status'] ?? 'not_found');
                    if ((!empty($enrRes['valid']) || $enrSt === 'revoked')
                        && !empty($enrRes['verification_token'])
                        && isValidVerificationTokenFormat((string)$enrRes['verification_token'])
                    ) {
                        $redirectToToken((string)$enrRes['verification_token']);
                    }
                    if ($enrSt === 'revoked') {
                        $initialState   = 'revoked';
                        $initialTitle   = 'Certificate Revoked';
                        $initialMessage = 'This certificate has been revoked and is no longer valid according to official ' . $siteName . ' records.';
                        $httpCode       = 410;
                    } elseif ($enrSt === 'ambiguous') {
                        $initialState   = 'invalid';
                        $initialTitle   = 'Exact Reference Required';
                        $initialMessage = 'Multiple legacy certificate records share this enrollment number. Please enter the exact Certificate ID printed on your certificate.';
                        $httpCode       = 404;
                    } elseif ($enrSt === 'not_issued') {
                        // Generic unavailable message to prevent record enumeration
                        $initialState   = 'invalid';
                        $initialTitle   = 'Certificate Not Verified';
                        $initialMessage = 'We could not find a valid certificate with this enrollment number. Please check the number printed on your certificate and try again.';
                        $httpCode       = 404;
                    } else {
                        // 3. Fallback Student ID / Registration No. lookup (preserves multi-course & legacy compatibility)
                        $student = getStudentByStudentCode($rawQuery)
                                ?? getStudentByRegistrationNo($rawQuery)
                                ?? getStudentByEnrollmentNo($rawQuery);

                        if (!$student) {
                            $initialState   = 'invalid';
                            $initialTitle   = 'Certificate Not Verified';
                            $initialMessage = 'We could not find a valid certificate with this enrollment number. Please check the number printed on your certificate and try again.';
                            $httpCode       = 404;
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
                                    'course'             => (string)($sc['course_name'] ?? 'Certified Programme'),
                                    'grade'              => (string)($sc['grade'] ?? ''),
                                    'issue_date'         => (string)($sc['issue_date'] ?? ''),
                                    'issued_by'          => $issuerName,
                                ];
                            }

                            if (count($initialCerts) === 1 && !empty($initialCerts[0]['verification_token']) && isValidVerificationTokenFormat((string)$initialCerts[0]['verification_token'])) {
                                $redirectToToken((string)$initialCerts[0]['verification_token']);
                            } elseif (!empty($initialCerts)) {
                                $initialState = 'valid';
                                $httpCode     = 200;
                            } else {
                                $revStmt = getPdo()->prepare('SELECT `id`, `verification_token` FROM `certificates` WHERE `student_id` = :sid AND `status` = "revoked" ORDER BY `id` DESC LIMIT 1');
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
                                    $initialTitle   = 'Certificate Revoked';
                                    $initialMessage = 'This certificate has been revoked and is no longer valid according to official ' . $siteName . ' records.';
                                    $httpCode       = 410;
                                } else {
                                    $initialState   = 'invalid';
                                    $initialTitle   = 'Certificate Not Verified';
                                    $initialMessage = 'We could not find a valid certificate with this enrollment number. Please check the number printed on your certificate and try again.';
                                    $httpCode       = 404;
                                }
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            if (function_exists('logAppError')) {
                logAppError('Public manual certificate verification error: ' . $e->getMessage());
            }
            $initialState   = 'error';
            $initialTitle   = 'Verification Temporarily Unavailable';
            $initialMessage = 'Verification Temporarily Unavailable. Please try again shortly.';
            $httpCode       = 503;
        }
    }
}

$contactHref = $homeUrl;
if ($contactEmail !== '' && filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
    $contactHref = 'mailto:' . $contactEmail . '?subject=' . rawurlencode('Certificate Verification Inquiry');
} elseif ($contactPhone !== '') {
    $digits = preg_replace('/[^0-9+]/', '', $contactPhone);
    if ($digits !== '') {
        $contactHref = 'tel:' . $digits;
    }
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
http_response_code($httpCode);
header('Content-Type: text/html; charset=utf-8');
$csrfToken = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Verify Your Certificate — <?= e($siteName) ?></title>
  <meta name="description" content="Verify the authenticity of official <?= e($siteName) ?> certificates by entering your enrollment number." />
  <meta name="theme-color" content="#0B1F3A" />
  <?php if ($isPost || $rawQuery !== ''): ?>
  <meta name="robots" content="noindex, nofollow, noarchive" />
  <meta name="referrer" content="no-referrer" />
  <?php else: ?>
  <link rel="canonical" href="<?= e(appFullUrl('verify-certificate.php')) ?>" />
  <?php endif; ?>
  <link rel="icon" href="<?= e($logoUrl) ?>" />
  <?= renderViteAssets(['assets/src/css/frontend.css']) ?>
  <style>
    @keyframes vcSpin { to { transform: rotate(360deg); } }
    .vc-spin { animation: vcSpin 0.75s linear infinite; }
    @media (prefers-reduced-motion: reduce) {
      .vc-spin { animation: none; }
    }
    html, body {
      overflow-x: hidden;
      background-color: #F1F5F9;
    }
    .vc-header-border {
      border-bottom: 3px solid #D4A843;
    }
    .vc-input:focus {
      outline: none;
      border-color: #0B1F3A;
      box-shadow: 0 0 0 3px rgba(11, 31, 58, 0.14);
    }
    .vc-input[aria-invalid="true"] {
      border-color: #DC2626;
      box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.10);
    }
    @media (max-height: 480px) and (min-width: 640px) {
      #main-content { padding-top: 16px; padding-bottom: 16px; align-items: center; }
      .vc-grid-shell { grid-template-columns: repeat(12, minmax(0, 1fr)) !important; gap: 20px !important; }
      .vc-brand-col { grid-column: span 5 / span 5 !important; text-align: left !important; }
      .vc-brand-col .vc-shield-wrap { margin-left: 0 !important; margin-right: 0 !important; }
      .vc-brand-col p { margin-left: 0 !important; margin-right: 0 !important; }
      .vc-form-col { grid-column: span 7 / span 7 !important; margin-left: auto !important; margin-right: 0 !important; }
    }
  </style>
</head>
<body class="min-h-screen min-h-dvh flex flex-col bg-[#F1F5F9] text-slate-900 antialiased">

  <!-- Compact Branded Header -->
  <header class="bg-[#0B1F3A] text-white vc-header-border">
    <div class="mx-auto flex w-full max-w-5xl items-center justify-between gap-3 px-4 py-3 sm:px-6 sm:py-3.5">
      <a href="<?= e($homeUrl) ?>" class="flex items-center gap-2.5 sm:gap-3 min-w-0 focus-visible:outline-2 focus-visible:outline-[#D4A843] focus-visible:outline-offset-2 rounded-lg">
        <span class="flex h-10 w-10 sm:h-11 sm:w-11 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white p-1 border border-white/20">
          <img src="<?= e($logoUrl) ?>" alt="<?= e($siteName) ?> Logo" width="38" height="38" class="h-full w-full object-contain" />
        </span>
        <span class="min-w-0">
          <span class="block font-display text-sm sm:text-base font-extrabold tracking-wide leading-tight text-white truncate"><?= e($siteName) ?></span>
          <span class="block text-[10px] sm:text-[11px] font-medium uppercase tracking-[0.06em] text-slate-300 leading-tight truncate">Certificate Verification</span>
        </span>
      </a>

      <a href="<?= e($homeUrl) ?>" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-white/20 bg-white/10 px-3 py-2 text-xs sm:text-sm font-semibold text-white transition hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-[#D4A843] min-h-[38px]">
        <svg viewBox="0 0 24 24" class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="m15 18-6-6 6-6"></path>
        </svg>
        <span class="sm:hidden">Home</span>
        <span class="hidden sm:inline">Back to Website</span>
      </a>
    </div>
  </header>

  <!-- Main Content -->
  <main id="main-content" class="flex-1 flex items-start lg:items-center justify-center px-4 py-6 sm:px-6 sm:py-10 lg:py-12">
    <div class="w-full max-w-5xl">

      <div class="vc-grid-shell grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-12 items-center">

        <!-- Left Branding & Trust Column (Centered on Mobile, Left-aligned on Desktop) -->
        <section class="vc-brand-col lg:col-span-6 text-center lg:text-left">
          <div class="vc-shield-wrap mx-auto lg:mx-0 inline-flex h-16 w-16 sm:h-[72px] sm:w-[72px] items-center justify-center rounded-2xl bg-[#0B1F3A] text-white shadow-sm ring-8 ring-[#0B1F3A]/8">
            <svg viewBox="0 0 24 24" class="h-8 w-8 sm:h-9 sm:w-9" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
              <path d="m9 12 2 2 4-4"></path>
            </svg>
          </div>

          <div class="mt-4">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-white border border-slate-200 px-3 py-1 text-[11px] font-bold uppercase tracking-[0.06em] text-[#0B1F3A] shadow-2xs">
              <span class="h-2 w-2 rounded-full bg-[#16A34A]" aria-hidden="true"></span>
              Official Credential Portal
            </span>
          </div>

          <h1 class="mt-3 font-display text-[1.65rem] sm:text-4xl font-extrabold tracking-tight text-[#0B1F3A] leading-tight">
            Verify Your Certificate
          </h1>

          <p class="mt-2.5 mx-auto lg:mx-0 max-w-md text-sm sm:text-[15px] text-slate-600 leading-relaxed">
            Confirm the authenticity of any official <?= e($siteName) ?> certificate instantly against our verified digital records.
          </p>

          <!-- Desktop Verification Benefits -->
          <ul class="hidden lg:mt-7 lg:flex lg:flex-col lg:gap-3.5 text-left" aria-label="Verification benefits">
            <li class="flex items-start gap-3">
              <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#F0FDF4] border border-[#BBF7D0] text-[#16A34A]" aria-hidden="true">
                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"></path></svg>
              </span>
              <span>
                <strong class="block text-sm font-bold text-[#0B1F3A]">Authentic Official Records</strong>
                <span class="block text-xs text-slate-600 mt-0.5">Checked directly against issued <?= e($siteName) ?> credential snapshots.</span>
              </span>
            </li>
            <li class="flex items-start gap-3">
              <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white border border-slate-200 text-[#0B1F3A]" aria-hidden="true">
                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
              </span>
              <span>
                <strong class="block text-sm font-bold text-[#0B1F3A]">Secure Token Redirect</strong>
                <span class="block text-xs text-slate-600 mt-0.5">Enrollment numbers stay hidden from the resulting verification URL.</span>
              </span>
            </li>
            <li class="flex items-start gap-3">
              <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white border border-slate-200 text-[#0B1F3A]" aria-hidden="true">
                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
              </span>
              <span>
                <strong class="block text-sm font-bold text-[#0B1F3A]">Privacy Protected</strong>
                <span class="block text-xs text-slate-600 mt-0.5">Displays only approved public credential details with zero private data.</span>
              </span>
            </li>
          </ul>
        </section>

        <!-- Right Verification Card Column -->
        <section class="vc-form-col lg:col-span-6 w-full max-w-[460px] mx-auto lg:ml-auto lg:mr-0">
          <div class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7 shadow-[0_6px_28px_rgba(11,31,58,0.07)]">

            <!-- Server-Side Error / Revoked / Unavailable Status Alert -->
            <?php if ($initialState === 'invalid'): ?>
              <div role="alert" aria-live="assertive" class="mb-5 rounded-xl border border-[#FECACA] bg-[#FEF2F2] p-4 text-[#991B1B]">
                <div class="flex items-start gap-3">
                  <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#DC2626] text-white" aria-hidden="true">
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                  </span>
                  <div class="min-w-0">
                    <h2 class="font-display text-sm font-bold text-[#991B1B]"><?= e($initialTitle !== '' ? $initialTitle : 'Certificate Not Verified') ?></h2>
                    <p class="mt-1 text-xs sm:text-[13px] leading-relaxed text-[#7F1D1D]"><?= e($initialMessage) ?></p>
                  </div>
                </div>
              </div>
            <?php elseif ($initialState === 'revoked'): ?>
              <div role="alert" aria-live="assertive" class="mb-5 rounded-xl border border-[#FDE68A] bg-[#FFFBEB] p-4 text-[#92400E]">
                <div class="flex items-start gap-3">
                  <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#D97706] text-white" aria-hidden="true">
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                  </span>
                  <div class="min-w-0">
                    <h2 class="font-display text-sm font-bold text-[#92400E]"><?= e($initialTitle !== '' ? $initialTitle : 'Certificate Revoked') ?></h2>
                    <p class="mt-1 text-xs sm:text-[13px] leading-relaxed text-[#78350F]"><?= e($initialMessage) ?></p>
                    <a href="<?= e($contactHref) ?>" class="mt-2 inline-flex text-xs font-bold text-[#B45309] underline underline-offset-2 hover:text-[#92400E]">Contact <?= e($siteName) ?></a>
                  </div>
                </div>
              </div>
            <?php elseif ($initialState === 'error' || $initialState === 'rate_limited'): ?>
              <div role="alert" aria-live="assertive" class="mb-5 rounded-xl border border-[#FDE68A] bg-[#FFFBEB] p-4 text-[#92400E]">
                <div class="flex items-start gap-3">
                  <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#D97706] text-white" aria-hidden="true">
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                  </span>
                  <div class="min-w-0">
                    <h2 class="font-display text-sm font-bold text-[#92400E]"><?= e($initialTitle !== '' ? $initialTitle : 'Verification Temporarily Unavailable') ?></h2>
                    <p class="mt-1 text-xs sm:text-[13px] leading-relaxed text-[#78350F]"><?= e($initialMessage) ?></p>
                  </div>
                </div>
              </div>
            <?php endif; ?>

            <!-- Client-Side Validation Message (Hidden by default) -->
            <div id="vcClientError" role="alert" aria-live="polite" class="hidden mb-4 rounded-xl border border-[#FECACA] bg-[#FEF2F2] px-3.5 py-2.5 text-xs sm:text-[13px] font-medium text-[#991B1B]"></div>

            <!-- Manual Verification Form (POST + CSRF) -->
            <form id="verifyCertForm" method="POST" action="<?= e(appUrl('verify-certificate.php')) ?>" novalidate class="space-y-4">
              <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>" />

              <div>
                <label for="enrollmentInput" class="block text-sm font-bold text-[#0B1F3A]">
                  Enrollment Number
                </label>
                <p id="enrollmentHint" class="mt-0.5 text-xs text-slate-500">
                  Enter the enrollment number printed on your certificate.
                </p>

                <div class="relative mt-2">
                  <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400" aria-hidden="true">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                      <rect x="3" y="4" width="18" height="16" rx="2"></rect>
                      <path d="M7 9h10"></path>
                      <path d="M7 13h6"></path>
                    </svg>
                  </span>
                  <input
                    id="enrollmentInput"
                    name="enrollment_no"
                    type="text"
                    inputmode="text"
                    value="<?= e($rawQuery) ?>"
                    placeholder="Enter enrollment number"
                    autocomplete="off"
                    autocorrect="off"
                    autocapitalize="characters"
                    spellcheck="false"
                    enterkeyhint="go"
                    maxlength="100"
                    required
                    aria-describedby="enrollmentHint enrollmentExample"
                    aria-invalid="<?= $initialState === 'invalid' ? 'true' : 'false' ?>"
                    class="vc-input block w-full min-h-[52px] rounded-xl border border-slate-300 bg-slate-50/70 pl-11 pr-4 py-3 text-[16px] font-medium font-mono text-slate-900 placeholder:font-sans placeholder:font-normal placeholder:text-slate-400 transition focus:bg-white"
                  />
                </div>

                <p id="enrollmentExample" class="mt-2 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                  <span>Example:</span>
                  <code class="rounded-md bg-slate-100 border border-slate-200 px-2 py-0.5 font-mono text-[11.5px] font-semibold text-[#0B1F3A] select-all">ACE/2026/FULL/1</code>
                </p>
              </div>

              <button
                id="verifySubmitBtn"
                type="submit"
                class="w-full min-h-[52px] inline-flex cursor-pointer items-center justify-center gap-2.5 rounded-xl bg-[#0B1F3A] px-5 py-3 text-[15px] font-bold text-white shadow-sm transition hover:bg-[#132D52] active:scale-[0.99] focus-visible:outline-2 focus-visible:outline-[#D4A843] focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:opacity-75"
              >
                <svg id="verifyBtnIcon" viewBox="0 0 24 24" class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                  <path d="m9 12 2 2 4-4"></path>
                </svg>
                <svg id="verifyBtnSpinner" viewBox="0 0 24 24" class="vc-spin hidden h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                  <circle cx="12" cy="12" r="9" stroke-opacity="0.3"></circle>
                  <path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"></path>
                </svg>
                <span id="verifyBtnLabel">Verify Certificate</span>
              </button>
            </form>

            <!-- Multi-Certificate Results (Student ID fallback only — links use secure tokens) -->
            <?php if ($initialState === 'valid' && !empty($initialCerts)): ?>
              <div class="mt-6 border-t border-slate-200 pt-5 space-y-3" aria-live="polite">
                <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-[#16A34A]">
                  <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"></path></svg>
                  <span><?= count($initialCerts) ?> Verified Certificates Found</span>
                </div>
                <?php foreach ($initialCerts as $vc): ?>
                  <div class="rounded-xl border border-[#BBF7D0] bg-[#F0FDF4] p-3.5">
                    <div class="font-bold text-sm text-[#0B1F3A] break-words"><?= e($vc['student_name']) ?></div>
                    <div class="text-xs font-medium text-slate-700 mt-0.5 break-words"><?= e($vc['course']) ?></div>
                    <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2">
                      <span class="text-[11px] font-semibold text-[#15803D]">
                        <?= $vc['grade'] !== '' ? 'Grade ' . e($vc['grade']) : 'Authentic & Valid' ?>
                      </span>
                      <?php if (!empty($vc['verification_url'])): ?>
                        <a href="<?= e((string)$vc['verification_url']) ?>" class="inline-flex items-center gap-1 rounded-lg bg-[#0B1F3A] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#132D52] transition">
                          View Verification &rarr;
                        </a>
                      <?php endif; ?>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <!-- QR Scanning Tip -->
            <div class="mt-5 rounded-xl border border-slate-200 bg-[#F8FAFC] p-3.5 flex items-start gap-3">
              <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white border border-slate-200 text-[#0B1F3A]" aria-hidden="true">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                  <rect x="3" y="3" width="7" height="7" rx="1"></rect>
                  <rect x="14" y="3" width="7" height="7" rx="1"></rect>
                  <rect x="3" y="14" width="7" height="7" rx="1"></rect>
                  <path d="M14 14h3v3h-3z"></path>
                  <path d="M17 17h4v4h-4z"></path>
                  <path d="M21 14v.01"></path>
                  <path d="M14 21h.01"></path>
                </svg>
              </span>
              <p class="text-xs leading-relaxed text-slate-600 m-0">
                <strong class="text-[#0B1F3A] font-semibold">Have a certificate QR code?</strong>
                Scan it using your mobile camera for instant verification.
              </p>
            </div>

          </div>

          <!-- Compact Secondary Links -->
          <div class="mt-4 flex flex-wrap items-center justify-center lg:justify-between gap-x-5 gap-y-2 text-xs text-slate-500 px-1">
            <span class="inline-flex items-center gap-1.5">
              <svg viewBox="0 0 24 24" class="h-3.5 w-3.5 text-[#16A34A]" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
              Secure Verification
            </span>
            <a href="<?= e(appUrl('studentverification.php')) ?>" class="font-semibold text-[#0B1F3A] hover:underline underline-offset-2">
              Student Registry Lookup &rarr;
            </a>
          </div>
        </section>

      </div>
    </div>
  </main>

  <!-- Compact Verification Footer -->
  <footer class="border-t border-slate-200 bg-white px-4 py-4 text-center text-xs text-slate-500">
    <div class="mx-auto flex max-w-5xl flex-col sm:flex-row items-center justify-between gap-2">
      <span>&copy; <?= date('Y') ?> <?= e($siteName) ?> &middot; Official Digital Credential Verification</span>
      <a href="<?= e($homeUrl) ?>" class="font-semibold text-[#0B1F3A] hover:underline underline-offset-2">Visit Official Website</a>
    </div>
  </footer>

  <script>
  (function () {
    var form = document.getElementById('verifyCertForm');
    var input = document.getElementById('enrollmentInput');
    var btn = document.getElementById('verifySubmitBtn');
    var label = document.getElementById('verifyBtnLabel');
    var icon = document.getElementById('verifyBtnIcon');
    var spinner = document.getElementById('verifyBtnSpinner');
    var errBox = document.getElementById('vcClientError');
    var submitting = false;

    function resetButton() {
      submitting = false;
      if (btn) btn.disabled = false;
      if (label) label.textContent = 'Verify Certificate';
      if (icon) icon.classList.remove('hidden');
      if (spinner) spinner.classList.add('hidden');
    }

    function showError(msg) {
      if (errBox) {
        errBox.textContent = msg;
        errBox.classList.remove('hidden');
      }
      if (input) {
        input.setAttribute('aria-invalid', 'true');
        input.focus();
      }
    }

    function clearError() {
      if (errBox) {
        errBox.textContent = '';
        errBox.classList.add('hidden');
      }
      if (input) {
        input.setAttribute('aria-invalid', 'false');
      }
    }

    if (input) {
      input.addEventListener('input', clearError);
      input.addEventListener('paste', function () {
        setTimeout(function () {
          input.value = input.value.trim();
          clearError();
        }, 0);
      });
    }

    if (form) {
      form.addEventListener('submit', function (e) {
        if (submitting) {
          e.preventDefault();
          return;
        }
        var val = input ? input.value.trim() : '';
        if (input) input.value = val;

        if (!val) {
          e.preventDefault();
          showError('Please enter the enrollment number printed on your certificate.');
          return;
        }
        if (val.length > 100 || !/^[A-Za-z0-9\/\-\s._]+$/.test(val)) {
          e.preventDefault();
          showError('Please enter a valid enrollment number using letters, numbers, hyphens, or slashes.');
          return;
        }

        clearError();
        submitting = true;
        if (btn) btn.disabled = true;
        if (label) label.textContent = 'Verifying...';
        if (icon) icon.classList.add('hidden');
        if (spinner) spinner.classList.remove('hidden');
      });
    }

    window.addEventListener('pageshow', resetButton);
  })();
  </script>
</body>
</html>
