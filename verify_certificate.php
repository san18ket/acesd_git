<?php
declare(strict_types=1);

ob_start();
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

try {
    require_once __DIR__ . '/config/bootstrap.php';
} catch (Throwable $e) {
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['valid' => false, 'message' => 'Verification service unavailable']);
    exit;
}

$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
       || (isset($_SERVER['HTTP_ACCEPT']) && str_contains((string)$_SERVER['HTTP_ACCEPT'], 'application/json'))
       || (isset($_REQUEST['format']) && $_REQUEST['format'] === 'json');

function sendVerificationJson(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function formatStudentVerificationPayload(array $student): array
{
    $allCourses = getStudentCoursesCertStatus((int)$student['id']);
    return [
        'valid'           => true,
        'message'         => 'Student Found',
        'student_name'    => $student['full_name'],
        'student_id'      => $student['student_id'] ?? '',
        'enrollment_no'   => $student['enrollment_no'] ?? '',
        'registration_no' => $student['registration_no'] ?? '',
        'certificates'    => array_values(array_map(static fn($c) => [
            'certificate_id' => $c['certificate_id'] ?? '',
            'course'         => $c['course_name'],
            'grade'          => $c['grade'] ?? '',
            'issue_date'     => $c['issue_date'] ?? '',
            'is_certified'   => (bool)$c['is_certified'],
            'status'         => $c['is_certified'] ? 'Verified' : 'Not Verified',
        ], $allCourses)),
    ];
}

$certificateId  = trim((string)($_REQUEST['certificate_id'] ?? $_REQUEST['cert'] ?? $_REQUEST['id'] ?? ''));
$studentCode    = trim((string)($_REQUEST['student_id']      ?? ''));
$enrollmentNo   = trim((string)($_REQUEST['enrollment_no']   ?? ''));
$registrationNo = trim((string)($_REQUEST['registration_no'] ?? ''));
$unifiedQuery   = trim((string)($_REQUEST['query']           ?? ''));

if ($certificateId !== '' || $studentCode !== '' || $enrollmentNo !== '' || $registrationNo !== '' || $unifiedQuery !== '') {
    $rlVer = consumeRateLimit('cert_verify', 45, 60, '', 0, true);
    if (!empty($rlVer['limited'])) {
        emitRateLimitHeaderAndRespond((int)$rlVer['retry_after'], $isAjax, 'Too many verification lookups. Please wait briefly before retrying.');
    }
}

if ($isAjax) {
    if ($certificateId === '' && $studentCode === '' && $enrollmentNo === '' && $registrationNo === '' && $unifiedQuery === '') {
        sendVerificationJson(['valid' => false, 'message' => 'Please provide a certificate ID, student ID, enrollment number, or registration number.'], 400);
    }

    if ($unifiedQuery !== '') {
        if (mb_strlen($unifiedQuery) > 100 || !preg_match('/^[A-Za-z0-9\/\-\s._]+$/', $unifiedQuery)) {
            sendVerificationJson(['valid' => false, 'message' => 'Invalid verification reference format.'], 400);
        }

        $issuerName = function_exists('getCompanyDetails') ? (getCompanyDetails()['name'] ?? 'ACESD') : 'ACESD';
        $certResult = verifyCertificateCode($unifiedQuery);
        if (!empty($certResult['valid'])) {
            $primaryItem = [
                'certificate_id'  => $certResult['certificate_id'],
                'student_name'    => $certResult['student_name'],
                'student_id'      => $certResult['student_code'] ?? '',
                'enrollment_no'   => $certResult['enrollment_no'] ?? '',
                'registration_no' => $certResult['registration_no'] ?? '',
                'course'          => $certResult['course_name'] ?? '',
                'grade'           => $certResult['grade'] ?? '',
                'issue_date'      => $certResult['issue_date'] ?? '',
                'status'          => ucfirst(strtolower((string)($certResult['status'] ?? 'valid'))),
                'issued_by'       => $issuerName,
            ];
            sendVerificationJson(array_merge([
                'valid'        => true,
                'message'      => 'Certificate Verified',
                'certificates' => [$primaryItem],
            ], $primaryItem));
        }
        if (($certResult['message'] ?? '') === 'Certificate Revoked') {
            sendVerificationJson([
                'valid'          => false,
                'revoked'        => true,
                'status'         => 'Revoked',
                'certificate_id' => $certResult['certificate_id'] ?? $unifiedQuery,
                'student_name'   => $certResult['student_name'] ?? '',
                'message'        => 'Certificate Revoked',
            ], 404);
        }

        $student = getStudentByStudentCode($unifiedQuery)
                ?? getStudentByEnrollmentNo($unifiedQuery)
                ?? getStudentByRegistrationNo($unifiedQuery);

        if (!$student) {
            sendVerificationJson(['valid' => false, 'message' => 'No matching certificate or enrollment record found.'], 404);
        }

        $allCourses = getStudentCoursesCertStatus((int)$student['id']);
        $validCerts = [];
        $qLower     = strtolower($unifiedQuery);
        $isStudentCodeMatch = strtolower((string)($student['student_id'] ?? '')) === $qLower;

        foreach ($allCourses as $sc) {
            if (empty($sc['is_certified']) || empty($sc['certificate_id'])) {
                continue;
            }
            if (!$isStudentCodeMatch) {
                $scEnr = strtolower((string)($sc['enrollment_no'] ?? ''));
                $scReg = strtolower((string)($sc['registration_no'] ?? ''));
                $stuEnr = strtolower((string)($student['enrollment_no'] ?? ''));
                $stuReg = strtolower((string)($student['registration_no'] ?? ''));
                $courseMatches = ($scEnr !== '' && $scEnr === $qLower) || ($scReg !== '' && $scReg === $qLower);
                $studentMatches = ($stuEnr !== '' && $stuEnr === $qLower) || ($stuReg !== '' && $stuReg === $qLower);
                if (!$courseMatches && !$studentMatches) {
                    continue;
                }
            }
            $validCerts[] = [
                'certificate_id'  => $sc['certificate_id'],
                'student_name'    => $student['full_name'],
                'student_id'      => $student['student_id'] ?? '',
                'enrollment_no'   => $sc['enrollment_no'] ?: ($student['enrollment_no'] ?? ''),
                'registration_no' => $sc['registration_no'] ?: ($student['registration_no'] ?? ''),
                'course'          => $sc['course_name'] ?? '',
                'grade'           => $sc['grade'] ?? '',
                'issue_date'      => $sc['issue_date'] ?? '',
                'status'          => 'Valid',
                'issued_by'       => $issuerName,
            ];
        }

        if (!empty($validCerts)) {
            $first = $validCerts[0];
            sendVerificationJson(array_merge([
                'valid'        => true,
                'message'      => count($validCerts) > 1 ? 'Multiple Valid Certificates Found' : 'Certificate Verified',
                'certificates' => $validCerts,
            ], $first));
        }

        // Check whether student has any revoked certificate when no valid certificate exists
        $revStmt = getPdo()->prepare('SELECT `certificate_id`, `status` FROM `certificates` WHERE `student_id` = :sid AND `status` = "revoked" ORDER BY `id` DESC LIMIT 1');
        $revStmt->execute([':sid' => (int)$student['id']]);
        $revRow = $revStmt->fetch();
        if ($revRow) {
            sendVerificationJson([
                'valid'          => false,
                'revoked'        => true,
                'status'         => 'Revoked',
                'certificate_id' => $revRow['certificate_id'] ?? '',
                'student_name'   => $student['full_name'] ?? '',
                'message'        => 'Certificate Revoked',
            ], 404);
        }

        sendVerificationJson(['valid' => false, 'message' => 'No issued certificate found for this enrollment reference.'], 404);
    }

    if ($certificateId !== '') {
        $safe = preg_replace('/[^A-Za-z0-9\-]/', '', $certificateId);
        if ($safe === '') {
            sendVerificationJson(['valid' => false, 'message' => 'Invalid certificate ID format.'], 400);
        }
        $result = verifyCertificateCode($safe);
        if (!$result['valid']) {
            sendVerificationJson(['valid' => false, 'message' => $result['message'] ?? 'Certificate Not Found'], 404);
        }
        sendVerificationJson([
            'valid'           => true,
            'message'         => 'Certificate Verified',
            'certificate_id'  => $result['certificate_id'],
            'student_name'    => $result['student_name'],
            'student_id'      => $result['student_code'] ?? '',
            'enrollment_no'   => $result['enrollment_no'] ?? '',
            'registration_no' => $result['registration_no'] ?? '',
            'course'          => $result['course_name'] ?? '',
            'grade'           => $result['grade'] ?? '',
            'issue_date'      => $result['issue_date'] ?? '',
            'status'          => ucfirst(strtolower($result['status'] ?? 'valid')),
            'issued_by'       => function_exists('getCompanyDetails') ? (getCompanyDetails()['name'] ?? 'ACESD') : 'ACESD',
        ]);
    }

    if ($enrollmentNo !== '') {
        $student = getStudentByEnrollmentNo($enrollmentNo);
        $missingMsg = 'No student found with this enrollment number.';
    } elseif ($registrationNo !== '') {
        $student = getStudentByRegistrationNo($registrationNo);
        $missingMsg = 'No student found with this registration number.';
    } else {
        $student = getStudentByStudentCode($studentCode);
        $missingMsg = 'No student found with this Student ID.';
    }

    if (!$student) {
        sendVerificationJson(['valid' => false, 'message' => $missingMsg], 404);
    }
    sendVerificationJson(formatStudentVerificationPayload($student));
}

// Standalone HTML Verification Compatibility View (preserves QR links)
while (ob_get_level() > 0) ob_end_clean();

$company     = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
$orgName     = !empty($company['name']) ? trim((string)$company['name']) : 'ACESD';
$orgLogo     = !empty($company['logo']) ? resolveUploadUrl('company', (string)$company['logo']) : '';
$searchQuery = $certificateId !== '' ? $certificateId : ($studentCode !== '' ? $studentCode : ($registrationNo !== '' ? $registrationNo : $enrollmentNo));
$certData    = null;
$isValid     = false;

if ($searchQuery !== '') {
    $certData = verifyCertificateCode($searchQuery);
    if (!empty($certData['valid'])) {
        $isValid = true;
    } elseif (($certData['message'] ?? '') !== 'Certificate Revoked') {
        $student = getStudentByStudentCode($searchQuery)
                ?? getStudentByEnrollmentNo($searchQuery)
                ?? getStudentByRegistrationNo($searchQuery);

        if ($student) {
            $studentCerts = getStudentCoursesCertStatus((int)$student['id']);
            $qLower       = strtolower($searchQuery);
            $isStuMatch   = strtolower((string)($student['student_id'] ?? '')) === $qLower;
            foreach ($studentCerts as $sc) {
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
                $certData = [
                    'valid'           => true,
                    'certificate_id'  => $sc['certificate_id'],
                    'student_name'    => $student['full_name'],
                    'student_code'    => $student['student_id'] ?? '',
                    'registration_no' => $sc['registration_no'] ?: ($student['registration_no'] ?? ''),
                    'enrollment_no'   => $sc['enrollment_no'] ?: ($student['enrollment_no'] ?? ''),
                    'course_name'     => $sc['course_name'] ?? '',
                    'grade'           => $sc['grade'] ?? '',
                    'issue_date'      => $sc['issue_date'] ?? '',
                    'status'          => 'Valid',
                ];
                $isValid = true;
                break;
            }
            if (!$isValid) {
                $revStmt = getPdo()->prepare('SELECT `certificate_id` FROM `certificates` WHERE `student_id` = :sid AND `status` = "revoked" ORDER BY `id` DESC LIMIT 1');
                $revStmt->execute([':sid' => (int)$student['id']]);
                $revCertId = $revStmt->fetchColumn();
                if ($revCertId) {
                    $certData = ['valid' => false, 'message' => 'Certificate Revoked', 'certificate_id' => (string)$revCertId];
                }
            }
        }
    }
}

$returnStudentId = trim((string)($_REQUEST['return_id'] ?? $_REQUEST['student_id'] ?? ''));
if ($returnStudentId === '' && !empty($certData)) {
    $returnStudentId = (string)($certData['student_code'] ?? ($certData['student_id'] ?? ($certData['registration_no'] ?? '')));
}
$backUrl = appUrl('studentverification.php' . ($returnStudentId !== '' ? '?query=' . urlencode($returnStudentId) : ''));
$qrData  = appFullUrl('verify_certificate.php' . ($searchQuery !== '' ? '?certificate_id=' . urlencode($searchQuery) : ''));
$qrImg   = 'https://api.qrserver.com/v1/create-qr-code/?size=130x130&margin=0&data=' . urlencode($qrData);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Certificate Verification — <?= e($orgName) ?></title>
  <meta name="robots" content="noindex,nofollow" />
  <link rel="icon" href="<?= $orgLogo !== '' ? e($orgLogo) : 'data:,' ?>" />
  <?= renderViteAssets(['assets/src/css/frontend.css']) ?>
</head>
<body class="bg-brand-ivory text-brand-ink flex min-h-screen flex-col">
  <header class="no-print border-b border-brand-border bg-white">
    <div class="mx-auto flex h-16 max-w-3xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
      <a href="<?= e(appUrl('')) ?>" class="flex items-center gap-3 min-w-0">
        <?php if ($orgLogo !== ''): ?>
          <img src="<?= e($orgLogo) ?>" alt="<?= e($orgName) ?>" class="h-9 w-9 rounded-lg border border-brand-border bg-white object-contain p-0.5 shrink-0" />
        <?php endif; ?>
        <span class="font-display text-base font-extrabold text-brand-navy truncate"><?= e($orgName) ?></span>
      </a>
      <nav aria-label="Verification navigation" class="flex items-center gap-2 text-xs sm:text-sm font-semibold">
        <a href="<?= e(appUrl('studentverification.php')) ?>" class="rounded-lg border border-brand-border bg-brand-ivory px-3 py-1.5 text-brand-navy hover:bg-brand-ice transition">
          Student Verification
        </a>
      </nav>
    </div>
  </header>

  <main id="main-content" class="flex-1">
    <div class="no-print bg-brand-navy text-white border-b border-white/10">
      <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-10 sm:py-12">
        <div class="text-xs font-bold uppercase tracking-[0.16em] text-brand-gold">Credential Authentication</div>
        <h1 class="mt-2 font-display text-2xl sm:text-4xl font-extrabold tracking-tight">Certificate Verification</h1>
        <p class="mt-2 max-w-2xl text-sm sm:text-base text-slate-300">Confirm authenticity of issued certificates using a Certificate Number or QR verification link.</p>
      </div>
    </div>

    <section class="py-8 sm:py-12">
      <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="no-print rounded-2xl border border-brand-border bg-white p-5 sm:p-7 shadow-xs">
          <form method="GET" action="<?= e(appUrl('verify_certificate.php')) ?>" class="space-y-3">
            <label for="cvCertInput" class="block text-xs font-bold uppercase tracking-wider text-brand-muted">
              Certificate Number or Reference ID
            </label>
            <div class="flex flex-col sm:flex-row gap-3">
              <input
                type="text"
                id="cvCertInput"
                name="certificate_id"
                value="<?= e($searchQuery) ?>"
                placeholder="e.g. ACESD-CERT-2026-0001"
                required
                class="h-12 flex-1 rounded-[10px] border border-brand-border bg-brand-ivory px-4 font-mono text-sm text-brand-ink focus:border-brand-blue focus:bg-white focus:outline-none"
              />
              <button type="submit" class="inline-flex h-12 shrink-0 items-center justify-center gap-2 rounded-[10px] bg-brand-navy px-6 text-sm font-semibold text-white hover:bg-brand-deep transition cursor-pointer">
                <span>Verify Certificate</span>
              </button>
            </div>
          </form>

          <div class="mt-4 flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-brand-border text-xs text-brand-muted">
            <span>QR codes printed on certificates resolve directly to this verification endpoint.</span>
            <a href="<?= e($backUrl) ?>" class="font-semibold text-brand-blue hover:underline">
              Open Student Profile Lookup &rarr;
            </a>
          </div>
        </div>

        <?php if ($searchQuery !== ''): ?>
          <article class="overflow-hidden rounded-2xl border border-brand-border bg-white shadow-sm">
            <?php if ($isValid && $certData): ?>
              <div class="flex flex-wrap items-center justify-between gap-4 bg-emerald-700 px-6 py-5 text-white">
                <div>
                  <h2 class="font-display text-lg font-extrabold">Verified Authentic Credential</h2>
                  <p class="text-xs text-emerald-100">Matched in the <?= e($orgName) ?> central certificate database.</p>
                </div>
                <button type="button" onclick="window.print()" class="no-print inline-flex items-center gap-1.5 rounded-lg border border-white/25 bg-white/10 px-3 py-1.5 text-xs font-semibold text-white hover:bg-white/20 transition cursor-pointer">
                  Print
                </button>
              </div>

              <div class="p-6 sm:p-8 flex flex-col sm:flex-row gap-6 justify-between items-start">
                <dl class="flex-1 w-full divide-y divide-brand-border text-sm">
                  <div class="py-3 flex justify-between gap-4">
                    <dt class="text-brand-muted font-medium">Candidate Name</dt>
                    <dd class="font-semibold text-brand-navy text-right"><?= e((string)($certData['student_name'] ?? '—')) ?></dd>
                  </div>
                  <div class="py-3 flex justify-between gap-4">
                    <dt class="text-brand-muted font-medium">Student ID</dt>
                    <dd class="font-mono font-semibold text-brand-ink text-right"><?= e((string)($certData['student_code'] ?? $certData['student_id'] ?? '—')) ?></dd>
                  </div>
                  <div class="py-3 flex justify-between gap-4">
                    <dt class="text-brand-muted font-medium">Certificate Number</dt>
                    <dd class="font-mono font-bold text-brand-navy text-right"><?= e((string)($certData['certificate_id'] ?? '—')) ?></dd>
                  </div>
                  <div class="py-3 flex justify-between gap-4">
                    <dt class="text-brand-muted font-medium">Programme / Course</dt>
                    <dd class="font-semibold text-brand-ink text-right"><?= e((string)($certData['course_name'] ?? 'Course Credential')) ?></dd>
                  </div>
                  <div class="py-3 flex justify-between gap-4">
                    <dt class="text-brand-muted font-medium">Issue Date</dt>
                    <dd class="font-medium text-brand-ink text-right">
                      <?= !empty($certData['issue_date']) ? e(date('d M Y', strtotime((string)$certData['issue_date']))) : '—' ?>
                    </dd>
                  </div>
                  <div class="py-3 flex justify-between gap-4">
                    <dt class="text-brand-muted font-medium">Grade Standing</dt>
                    <dd class="font-bold text-brand-gold-deep text-right"><?= e((string)(!empty($certData['grade']) ? $certData['grade'] : 'Completed')) ?></dd>
                  </div>
                  <div class="py-3 flex justify-between gap-4">
                    <dt class="text-brand-muted font-medium">Issuing Institution</dt>
                    <dd class="font-semibold text-brand-ink text-right"><?= e($orgName) ?></dd>
                  </div>
                </dl>

                <div class="shrink-0 self-center sm:self-start rounded-xl border border-brand-border bg-brand-ivory p-3 text-center">
                  <img src="<?= e($qrImg) ?>" alt="Certificate Verification QR" width="110" height="110" class="h-[110px] w-[110px] rounded-md bg-white p-1" />
                  <div class="mt-1.5 text-[10px] font-bold uppercase tracking-wider text-brand-muted">QR Link</div>
                </div>
              </div>

              <div class="border-t border-brand-border bg-brand-ivory px-6 py-3.5 flex flex-wrap items-center justify-between gap-3 text-xs text-brand-muted">
                <span>Verified on <?= e(date('d M Y, h:i A')) ?></span>
                <span class="font-semibold text-emerald-700">Status: Valid Active Credential</span>
              </div>
            <?php elseif (($certData['message'] ?? '') === 'Certificate Revoked'): ?>
              <div class="bg-amber-600 px-6 py-5 text-white">
                <h2 class="font-display text-lg font-extrabold">Certificate Revoked</h2>
                <p class="text-xs text-amber-100">Certificate reference "<?= e($searchQuery) ?>" has been revoked by administration and is no longer valid.</p>
              </div>
              <div class="p-6 text-sm text-slate-600 leading-relaxed">
                This credential was invalidated in the central registry. Please contact <?= e($orgName) ?> administration for verification assistance.
              </div>
            <?php else: ?>
              <div class="bg-red-600 px-6 py-5 text-white">
                <h2 class="font-display text-lg font-extrabold">Certificate Not Verified</h2>
                <p class="text-xs text-red-100">No active certificate record matched reference "<?= e($searchQuery) ?>".</p>
              </div>
              <div class="p-6 text-sm text-slate-600 leading-relaxed">
                Please double-check the Certificate Number printed on the document (including hyphens) or search by Student ID on the <a href="<?= e($backUrl) ?>" class="font-semibold text-brand-blue hover:underline">Student Verification page</a>.
              </div>
            <?php endif; ?>
          </article>
        <?php endif; ?>
      </div>
    </section>
  </main>

  <footer class="no-print border-t border-brand-border bg-white px-4 py-5 text-center text-xs text-brand-muted">
    &copy; <?= date('Y') ?> <?= e($orgName) ?> &middot; Credential Verification Service
  </footer>
</body>
</html>
