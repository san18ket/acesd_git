<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';

$student  = null;
$courses  = [];
$error    = '';
$searched = false;

// Post/Redirect/Get to avoid browser form resubmission prompts
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postQuery = trim((string)($_POST['query'] ?? ''));
    header('Location: ' . appUrl('studentverification.php' . ($postQuery !== '' ? '?query=' . urlencode($postQuery) : '')));
    exit;
}

$query = trim((string)($_GET['query'] ?? $_GET['id'] ?? ''));

if ($query !== '') {
    $rlVer = consumeRateLimit('cert_verify', 45, 60, '', 0, true);
    if (!empty($rlVer['limited'])) {
        emitRateLimitHeaderAndRespond((int)$rlVer['retry_after'], false, 'Too many verification lookups. Please wait briefly before retrying.');
    }
    $searched = true;
    $student  = findStudentForPublicVerification($query);

    if ($student) {
        $courses = getStudentCoursesCertStatus((int)$student['id']);
    } else {
        $error = 'No student record found matching "' . $query . '". Please check the ID and try again.';
    }
}

function maskEmail(?string $email): string
{
    $email = trim((string)$email);
    if ($email === '' || !str_contains($email, '@')) {
        return '—';
    }
    [$user, $domain] = explode('@', $email, 2);
    $len = strlen($user);
    if ($len <= 2) {
        $masked = substr($user, 0, 1) . '*';
    } else {
        $masked = substr($user, 0, 2) . str_repeat('•', min(5, $len - 2)) . substr($user, -1);
    }
    return $masked . '@' . $domain;
}

function maskPhone(?string $phone): string
{
    $clean = preg_replace('/[^0-9]/', '', (string)$phone);
    if (strlen($clean) >= 10) {
        return substr($clean, 0, 3) . '••••' . substr($clean, -3);
    }
    return '—';
}

$company  = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
$orgName  = !empty($company['name']) ? trim((string)$company['name']) : 'ACESD';
$orgLogo  = !empty($company['logo']) ? resolveUploadUrl('company', (string)$company['logo']) : '';
$shareUrl = appFullUrl('studentverification.php' . ($query !== '' ? '?query=' . urlencode($query) : ''));
$localQrSvg = function_exists('renderLocalCertificateQrSvg')
    ? renderLocalCertificateQrSvg($shareUrl, '0', '0', '78', '78', '#111111', '#ffffff')
    : '';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Student Profile Verification — <?= e($orgName) ?></title>
  <meta name="robots" content="noindex,nofollow" />
  <link rel="icon" href="<?= $orgLogo !== '' ? e($orgLogo) : 'data:,' ?>" />
  <?= renderViteAssets(['assets/src/css/frontend.css']) ?>
</head>
<body class="bg-brand-ivory text-brand-ink flex min-h-screen flex-col">
  <header class="no-print border-b border-brand-border bg-white">
    <div class="mx-auto flex h-16 max-w-4xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
      <a href="<?= e(appUrl('')) ?>" class="flex items-center gap-3 min-w-0">
        <?php if ($orgLogo !== ''): ?>
          <img src="<?= e($orgLogo) ?>" alt="<?= e($orgName) ?>" class="h-9 w-9 rounded-lg border border-brand-border bg-white object-contain p-0.5 shrink-0" />
        <?php endif; ?>
        <span class="font-display text-base font-extrabold text-brand-navy truncate"><?= e($orgName) ?></span>
      </a>
      <nav aria-label="Verification navigation" class="flex items-center gap-2 text-xs sm:text-sm font-semibold">
        <a href="<?= e(appUrl('verify-certificate.php')) ?>" class="shrink-0 whitespace-nowrap rounded-lg border border-brand-border bg-brand-ivory px-3 py-2 text-xs font-semibold text-brand-navy hover:bg-brand-ice transition sm:text-sm">
          Verify Cert
        </a>
      </nav>
    </div>
  </header>

  <main id="main-content" class="flex-1">
    <div class="no-print bg-brand-navy text-white border-b border-white/10">
      <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8 py-10 sm:py-12">
        <div class="text-xs font-bold uppercase tracking-[0.16em] text-brand-gold">Central Registry Lookup</div>
        <h1 class="mt-2 font-display text-2xl sm:text-4xl font-extrabold tracking-tight">Student Profile Verification</h1>
        <p class="mt-2 max-w-2xl text-sm sm:text-base text-slate-300">Authenticate candidate enrollment status, registered programmes, and issued certificate records.</p>
      </div>
    </div>

    <section class="py-8 sm:py-12">
      <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8 space-y-6">
        <!-- Search Box -->
        <div class="no-print rounded-2xl border border-brand-border bg-white p-5 sm:p-7 shadow-xs">
          <form method="GET" action="<?= e(appUrl('studentverification.php')) ?>" class="space-y-3">
            <label for="svQueryInput" class="block text-xs font-bold uppercase tracking-wider text-brand-muted">
              Enter Student ID, Registration No., Enrollment No., or Certificate ID
            </label>
            <div class="flex flex-col sm:flex-row gap-3">
              <input
                type="text"
                id="svQueryInput"
                name="query"
                value="<?= e($query) ?>"
                placeholder="e.g. STU-2026-0001, E-3864, or ACESD-CERT-2026-0001"
                required
                class="h-12 flex-1 rounded-[10px] border border-brand-border bg-brand-ivory px-4 text-base font-medium text-brand-ink focus:border-brand-blue focus:bg-white focus:outline-none sm:text-sm"
              />
              <button type="submit" class="inline-flex h-12 shrink-0 items-center justify-center gap-2 rounded-[10px] bg-brand-navy px-6 text-sm font-semibold text-white hover:bg-brand-deep transition cursor-pointer">
                <span>Verify Profile</span>
              </button>
            </div>
          </form>

          <div class="mt-4 flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-brand-border text-xs text-brand-muted">
            <span>Masking is applied automatically to protect student contact privacy.</span>
            <a href="<?= e(appUrl('verify-certificate.php')) ?>" class="font-semibold text-brand-blue hover:underline">
              Verify by Enrollment Number &rarr;
            </a>
          </div>
        </div>

        <?php if ($error !== ''): ?>
          <div role="alert" class="rounded-2xl border border-red-200 bg-red-50 p-5 text-red-800">
            <h2 class="font-display text-sm font-bold">Record Not Found</h2>
            <p class="mt-1 text-sm text-red-700"><?= e($error) ?></p>
          </div>
        <?php endif; ?>

        <?php if ($student): ?>
          <?php
            $initials = '';
            if (!empty($student['full_name'])) {
                $parts    = preg_split('/\s+/', trim((string)$student['full_name'])) ?: [];
                $initials = strtoupper(substr((string)($parts[0] ?? ''), 0, 1) . (isset($parts[1]) ? substr((string)$parts[1], 0, 1) : ''));
            }
            if ($initials === '') {
                $initials = 'ST';
            }

            $photoFile = (string)($student['profile_photo'] ?? '');
            $photoUrl  = $photoFile !== '' ? verifiedStudentPhotoUrl((int)$student['id'], $photoFile) : '';
            $statusVal = (string)($student['status'] ?? 'Active');
            $statusCls = match ($statusVal) {
                'Certified'           => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                'Partially Certified' => 'bg-amber-50 text-amber-800 border-amber-200',
                default               => 'bg-brand-ice text-brand-navy border-blue-200',
            };
          ?>
          <article id="verificationRecord" class="overflow-hidden rounded-2xl border border-brand-border bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-4 bg-brand-navy px-6 py-4 text-white">
              <div>
                <div class="font-display text-sm font-bold">Verified Student Dossier</div>
                <div class="text-xs text-slate-300"><?= e($orgName) ?> Central Academic Registry</div>
              </div>
              <button type="button" onclick="window.print()" class="no-print inline-flex items-center gap-1.5 rounded-lg border border-white/20 bg-white/10 px-3 py-1.5 text-xs font-semibold text-white hover:bg-white/20 transition cursor-pointer">
                <span>Print Record</span>
              </button>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-6 p-6 border-b border-brand-border">
              <div class="flex items-center gap-4 sm:gap-5">
                <div class="h-20 w-20 shrink-0 overflow-hidden rounded-2xl border border-brand-border bg-brand-ivory flex items-center justify-center">
                  <?php if ($photoUrl !== ''): ?>
                    <img src="<?= e($photoUrl) ?>" alt="<?= e((string)$student['full_name']) ?>" class="h-full w-full object-cover" />
                  <?php else: ?>
                    <span class="font-display text-2xl font-extrabold text-brand-navy"><?= e($initials) ?></span>
                  <?php endif; ?>
                </div>
                <div class="min-w-0">
                  <div class="text-[11px] font-bold uppercase tracking-widest text-brand-muted">Candidate Profile</div>
                  <h2 class="mt-0.5 font-display text-xl sm:text-2xl font-extrabold text-brand-navy truncate">
                    <?= e((string)($student['full_name'] ?? '—')) ?>
                  </h2>
                  <div class="mt-2 flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-brand-ivory border border-brand-border px-2.5 py-1 font-mono text-xs font-semibold text-brand-navy">
                      <span>ID: <strong id="txtStudentId"><?= e((string)($student['student_id'] ?: ('#' . $student['id']))) ?></strong></span>
                      <button type="button" onclick="copyStudentId()" aria-label="Copy Student ID" class="no-print text-brand-blue hover:text-brand-navy cursor-pointer text-[11px] underline">Copy</button>
                    </span>
                    <span class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-bold <?= $statusCls ?>">
                      <span><?= e($statusVal) ?></span>
                    </span>
                  </div>
                </div>
              </div>

              <div class="hidden sm:flex flex-col items-center rounded-xl border border-brand-border bg-brand-ivory p-2.5 shrink-0">
                <?php if ($localQrSvg !== ''): ?>
                  <div class="h-[78px] w-[78px] rounded-md bg-white p-1 overflow-hidden"><?= $localQrSvg ?></div>
                <?php endif; ?>
                <span class="mt-1 text-[10px] font-semibold uppercase tracking-wider text-brand-muted">Verify URL</span>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-brand-border border-b border-brand-border bg-brand-ivory/40">
              <div class="p-4 sm:p-5">
                <div class="text-[11px] font-bold uppercase tracking-wider text-brand-muted">Registration No.</div>
                <div class="mt-1 font-mono text-sm font-semibold text-brand-ink"><?= e((string)($student['registration_no'] ?: '—')) ?></div>
              </div>
              <div class="p-4 sm:p-5">
                <div class="text-[11px] font-bold uppercase tracking-wider text-brand-muted">Enrollment No.</div>
                <div class="mt-1 font-mono text-sm font-semibold text-brand-ink"><?= e((string)($student['enrollment_no'] ?: '—')) ?></div>
              </div>
              <div class="p-4 sm:p-5">
                <div class="text-[11px] font-bold uppercase tracking-wider text-brand-muted">Admission Date</div>
                <div class="mt-1 text-sm font-semibold text-brand-ink">
                  <?= !empty($student['registration_date']) ? e(date('d M Y', strtotime((string)$student['registration_date']))) : '—' ?>
                </div>
              </div>
              <div class="p-4 sm:p-5 border-t border-brand-border">
                <div class="text-[11px] font-bold uppercase tracking-wider text-brand-muted">Gender</div>
                <div class="mt-1 text-sm font-semibold text-brand-ink"><?= e((string)($student['gender'] ?: '—')) ?></div>
              </div>
              <div class="p-4 sm:p-5 border-t border-brand-border">
                <div class="text-[11px] font-bold uppercase tracking-wider text-brand-muted">Email (Masked)</div>
                <div class="mt-1 text-sm font-semibold text-brand-ink"><?= e(maskEmail($student['email'] ?? '')) ?></div>
              </div>
              <div class="p-4 sm:p-5 border-t border-brand-border">
                <div class="text-[11px] font-bold uppercase tracking-wider text-brand-muted">Mobile (Masked)</div>
                <div class="mt-1 text-sm font-semibold text-brand-ink"><?= e(maskPhone($student['mobile'] ?? '')) ?></div>
              </div>
            </div>

            <div class="p-6">
              <h3 class="font-display text-sm font-bold uppercase tracking-wider text-brand-navy mb-4">
                Academic Courses &amp; Credentials (<?= count($courses) ?>)
              </h3>
              <div class="overflow-x-auto rounded-xl border border-brand-border">
                <table class="w-full text-left text-sm">
                  <thead class="bg-brand-ivory text-xs font-bold uppercase tracking-wider text-brand-muted border-b border-brand-border">
                    <tr>
                      <th class="px-4 py-3">#</th>
                      <th class="px-4 py-3">Course / Programme</th>
                      <th class="px-4 py-3">Certificate ID</th>
                      <th class="px-4 py-3">Issue Date</th>
                      <th class="px-4 py-3">Grade</th>
                      <th class="px-4 py-3 text-right no-print">Action</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-brand-border">
                    <?php if (empty($courses)): ?>
                      <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-brand-muted">No enrolled courses recorded for this student yet.</td>
                      </tr>
                    <?php else: ?>
                      <?php foreach ($courses as $idx => $c):
                        $hasCert = !empty($c['is_certified']) && !empty($c['certificate_id']);
                        $retId   = (string)($student['student_id'] ?: ($student['registration_no'] ?: $student['id']));
                      ?>
                        <tr>
                          <td class="px-4 py-3.5 text-brand-muted"><?= $idx + 1 ?></td>
                          <td class="px-4 py-3.5 font-semibold text-brand-ink"><?= e((string)($c['course_name'] ?? 'Course')) ?></td>
                          <td class="px-4 py-3.5">
                            <?php if ($hasCert): ?>
                              <span class="inline-flex items-center rounded-md bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 font-mono text-xs font-semibold text-emerald-800">
                                <?= e((string)$c['certificate_id']) ?>
                              </span>
                            <?php else: ?>
                              <span class="inline-flex items-center rounded-md bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600">In Progress</span>
                            <?php endif; ?>
                          </td>
                          <td class="px-4 py-3.5 text-slate-600">
                            <?= ($hasCert && !empty($c['issue_date'])) ? e(date('d M Y', strtotime((string)$c['issue_date']))) : '—' ?>
                          </td>
                          <td class="px-4 py-3.5">
                            <?php if ($hasCert && !empty($c['grade'])): ?>
                              <span class="inline-flex items-center rounded-md bg-amber-50 border border-amber-200 px-2 py-0.5 text-xs font-bold text-amber-800">
                                <?= e((string)$c['grade']) ?>
                              </span>
                            <?php else: ?>
                              <span class="text-brand-muted">—</span>
                            <?php endif; ?>
                          </td>
                          <td class="px-4 py-3.5 text-right no-print">
                            <?php if ($hasCert): ?>
                              <a href="<?= e(appUrl('verify_certificate.php?certificate_id=' . urlencode((string)$c['certificate_id']) . '&return_id=' . urlencode($retId))) ?>" class="inline-flex items-center gap-1 rounded-lg bg-brand-navy px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-blue transition">
                                Verify &rarr;
                              </a>
                            <?php else: ?>
                              <span class="text-xs text-brand-muted">—</span>
                            <?php endif; ?>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-brand-border bg-brand-ivory px-6 py-4 text-xs text-brand-muted">
              <span>Authenticated on <?= e(date('d M Y, h:i A')) ?> &middot; <?= e($orgName) ?></span>
              <span class="font-semibold text-emerald-700">Official Registry Record</span>
            </div>
          </article>
        <?php endif; ?>
      </div>
    </section>
  </main>

  <footer class="no-print border-t border-brand-border bg-white px-4 py-5 text-center text-xs text-brand-muted">
    &copy; <?= date('Y') ?> <?= e($orgName) ?> &middot; Credential Verification Service
  </footer>

  <script>
    function copyStudentId() {
      const el = document.getElementById('txtStudentId');
      if (!el || !navigator.clipboard) return;
      navigator.clipboard.writeText(el.textContent.trim()).catch(() => {});
    }
  </script>
</body>
</html>
