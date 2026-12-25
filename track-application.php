<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';

// Privacy & caching headers: never index or cache individual application lookup results
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$activePublicPage = 'track-application';
$publicShell      = getPublicShellState();
$siteName         = $publicShell['siteName'];
$company          = (array)($publicShell['company'] ?? []);
$contactEmail     = trim((string)($company['email'] ?? ''));
$contactPhone     = trim((string)($company['mobile'] ?? ''));

// Clear any legacy session prefill so normal visits always start empty
if (isset($_SESSION['track_app_prefill'])) {
    unset($_SESSION['track_app_prefill']);
}

/**
 * Server-side privacy masking helpers.
 * Unmasked PII is NEVER returned in HTML, JSON, hidden fields, data attributes, or JS.
 */
function maskTrackName(string $raw): string
{
    $name = trim(preg_replace('/\s+/', ' ', $raw) ?? $raw);
    if ($name === '') {
        return '';
    }
    $parts = explode(' ', $name);
    $masked = [];
    foreach ($parts as $p) {
        $len = mb_strlen($p);
        $masked[] = $len <= 1 ? '*' : mb_substr($p, 0, 1) . str_repeat('*', min($len - 1, 7));
    }
    return implode(' ', $masked);
}

function maskTrackMobile(string $raw): string
{
    $digits = preg_replace('/\D+/', '', $raw) ?? '';
    $len = strlen($digits);
    if ($len === 0) {
        return '';
    }
    if ($len <= 2) {
        return str_repeat('*', max(4, $len));
    }
    return str_repeat('*', min(max(4, $len - 2), 8)) . substr($digits, -2);
}

function maskTrackEmail(string $raw): string
{
    $email = trim($raw);
    if ($email === '' || !str_contains($email, '@')) {
        return '';
    }
    [$local, $domain] = explode('@', $email, 2);
    $localMasked = mb_strlen($local) <= 1 ? '*' : mb_substr($local, 0, 1) . str_repeat('*', min(max(3, mb_strlen($local) - 1), 6));
    $dotPos = strrpos($domain, '.');
    if ($dotPos === false || $dotPos === 0) {
        $domainMasked = str_repeat('*', 5);
    } else {
        $host = substr($domain, 0, $dotPos);
        $tld  = substr($domain, $dotPos);
        $domainMasked = substr($host, 0, 1) . str_repeat('*', min(max(3, strlen($host) - 1), 6)) . $tld;
    }
    return $localMasked . '@' . $domainMasked;
}

/**
 * Canonical data-minimized public lookup.
 * Returns ONLY approved public-safe fields (never DOB, address, location, photos,
 * gender, qualification, Aadhaar, notes, course fees/descriptions, or internal DB IDs).
 *
 * @return array{state: string, data?: array<string,mixed>}
 */
function lookupPublicApplicationStatus(string $rawRef): array
{
    $ref = strtoupper(trim($rawRef));
    if ($ref === '' || strlen($ref) < 3 || strlen($ref) > 45 || !preg_match('/^[A-Z0-9\-\/]+$/', $ref)) {
        return ['state' => 'invalid_format'];
    }

    try {
        $pdo = getPdo();

        // 1. Student Registration Applications
        $stuStmt = $pdo->prepare('
            SELECT si.`id`, si.`application_no`, si.`full_name`, si.`mobile`, si.`email`,
                   si.`status`, si.`centre_id`, si.`created_at`, si.`registration_date`, si.`reviewed_at`,
                   ce.`centre_name`, ce.`centre_code`
            FROM `student_inquiries` si
            LEFT JOIN `centres` ce ON ce.`id` = si.`centre_id`
            WHERE UPPER(TRIM(si.`application_no`)) = :ref
            LIMIT 1
        ');
        $stuStmt->execute([':ref' => $ref]);
        $stuRow = $stuStmt->fetch(PDO::FETCH_ASSOC);

        if ($stuRow) {
            $rawStatus = (string)($stuRow['status'] ?? 'Pending');
            $normStatus = match ($rawStatus) {
                'Accepted' => 'approved',
                'Rejected' => 'rejected',
                default    => 'pending',
            };
            $submittedRaw = !empty($stuRow['created_at']) ? (string)$stuRow['created_at'] : (string)($stuRow['registration_date'] ?? '');
            $decidedRaw   = ($normStatus !== 'pending' && !empty($stuRow['reviewed_at'])) ? (string)$stuRow['reviewed_at'] : '';

            // Retrieve ALL selected courses (names only)
            $courseList = [];
            try {
                $cStmt = $pdo->prepare('
                    SELECT COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_title
                    FROM `student_inquiry_courses` sic
                    INNER JOIN `courses` co ON co.`id` = sic.`course_id`
                    WHERE sic.`inquiry_id` = :iid
                    ORDER BY sic.`id` ASC
                ');
                $cStmt->execute([':iid' => (int)$stuRow['id']]);
                $courseList = array_values(array_filter(array_map('trim', $cStmt->fetchAll(PDO::FETCH_COLUMN))));
            } catch (Throwable $e) {
                $courseList = [];
            }

            $isDirect   = empty($stuRow['centre_name']);
            $instName   = $isDirect ? 'ACESD' : trim((string)$stuRow['centre_name']);
            $centreCode = $isDirect ? '' : trim((string)($stuRow['centre_code'] ?? ''));

            return [
                'state' => 'found',
                'data'  => [
                    'reference_no'   => (string)$stuRow['application_no'],
                    'app_type'       => 'student',
                    'status'         => $normStatus,
                    'status_label'   => match ($normStatus) { 'approved' => 'Approved', 'rejected' => 'Rejected', default => 'Pending Review' },
                    'submitted_at'   => $submittedRaw,
                    'decision_at'    => $decidedRaw,
                    'masked_name'    => maskTrackName((string)($stuRow['full_name'] ?? '')),
                    'masked_mobile'  => maskTrackMobile((string)($stuRow['mobile'] ?? '')),
                    'masked_email'   => maskTrackEmail((string)($stuRow['email'] ?? '')),
                    'courses'        => $courseList,
                    'institute_name' => $instName,
                    'centre_code'    => $centreCode,
                    'reg_type'       => $isDirect ? 'Direct Registration' : 'Institute Registration',
                ],
            ];
        }

        // 2. Institute Partner Applications
        $instStmt = $pdo->prepare('
            SELECT ii.`inquiry_no`, ii.`institute_name`, ii.`contact_person`,
                   ii.`mobile`, ii.`email`, ii.`status`, ii.`created_at`, ii.`reviewed_at`,
                   ce.`centre_code` AS assigned_centre_code
            FROM `institute_inquiries` ii
            LEFT JOIN `centres` ce ON ce.`id` = ii.`centre_id`
            WHERE UPPER(TRIM(ii.`inquiry_no`)) = :ref
            LIMIT 1
        ');
        $instStmt->execute([':ref' => $ref]);
        $instRow = $instStmt->fetch(PDO::FETCH_ASSOC);

        if ($instRow) {
            $rawStatus = strtolower((string)($instRow['status'] ?? 'pending'));
            $normStatus = match ($rawStatus) {
                'approved' => 'approved',
                'rejected' => 'rejected',
                default    => 'pending',
            };
            $submittedRaw = (string)($instRow['created_at'] ?? '');
            $decidedRaw   = ($normStatus !== 'pending' && !empty($instRow['reviewed_at'])) ? (string)$instRow['reviewed_at'] : '';
            return [
                'state' => 'found',
                'data'  => [
                    'reference_no'   => (string)$instRow['inquiry_no'],
                    'app_type'       => 'institute',
                    'status'         => $normStatus,
                    'status_label'   => match ($normStatus) { 'approved' => 'Approved', 'rejected' => 'Rejected', default => 'Pending Review' },
                    'submitted_at'   => $submittedRaw,
                    'decision_at'    => $decidedRaw,
                    'masked_name'    => maskTrackName((string)($instRow['contact_person'] ?? '')),
                    'masked_mobile'  => maskTrackMobile((string)($instRow['mobile'] ?? '')),
                    'masked_email'   => maskTrackEmail((string)($instRow['email'] ?? '')),
                    'courses'        => [],
                    'institute_name' => maskTrackName((string)($instRow['institute_name'] ?? '')),
                    'centre_code'    => ($normStatus === 'approved') ? trim((string)($instRow['assigned_centre_code'] ?? '')) : '',
                    'reg_type'       => 'Institute Partner Application',
                ],
            ];
        }

        return ['state' => 'not_found'];
    } catch (Throwable $e) {
        if (function_exists('logAppError')) {
            logAppError('Application tracking lookup failed: ' . $e->getMessage());
        }
        return ['state' => 'db_error'];
    }
}

function runRateLimitedTrackingLookup(string $ref): array
{
    $rl = function_exists('consumeRateLimit')
        ? consumeRateLimit('public_track_app', 30, 300, 'lookup', 25, true)
        : ['limited' => false];
    if (!empty($rl['limited'])) {
        http_response_code(429);
        return [
            'state'       => 'rate_limited',
            'retry_after' => max(0, (int)($rl['retry_after'] ?? 0)),
        ];
    }
    return lookupPublicApplicationStatus($ref);
}

$refInput     = '';
$isAutoFilled = false;
$lookupResult = null;
$errorState   = ''; // '' | 'empty' | 'invalid_format' | 'not_found' | 'db_error' | 'rate_limited' | 'csrf'
$retryAfter   = 0;

// One-time secure handoff triggered EXCLUSIVELY by registration success modal's Track Application button
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'prefill_from_modal') {
    $postedToken = trim((string)($_POST['handoff_token'] ?? ''));
    $sessToken   = (string)($_SESSION['track_handoff_token'] ?? '');
    $sessRef     = trim((string)($_SESSION['track_handoff_ref'] ?? ''));
    unset($_SESSION['track_handoff_token'], $_SESSION['track_handoff_ref']);
    if (
        verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))
        && $postedToken !== ''
        && $sessToken !== ''
        && $sessRef !== ''
        && hash_equals($sessToken, $postedToken)
    ) {
        $_SESSION['track_modal_prefill'] = $sessRef;
    }
    header('Location: ' . appUrl('track-application.php'), true, 303);
    exit;
}

// Consume one-time modal handoff on immediate redirected GET AND automatically display status inline
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_SESSION['track_modal_prefill'])) {
    $prefillRef = trim((string)$_SESSION['track_modal_prefill']);
    unset($_SESSION['track_modal_prefill']);
    if ($prefillRef !== '') {
        $refInput     = $prefillRef;
        $isAutoFilled = true;
        $res          = runRateLimitedTrackingLookup($prefillRef);
        if ($res['state'] === 'found' && isset($res['data'])) {
            $lookupResult = $res['data'];
        } else {
            $errorState = (string)$res['state'];
            $retryAfter = (int)($res['retry_after'] ?? 0);
        }
    }
}

// Manual Check Status submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'prefill_from_modal') {
    $refInput = trim((string)($_POST['reference_no'] ?? ''));

    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $errorState = 'csrf';
    } elseif ($refInput === '') {
        $errorState = 'empty';
    } else {
        $res = runRateLimitedTrackingLookup($refInput);
        if ($res['state'] === 'found' && isset($res['data'])) {
            $lookupResult = $res['data'];
        } else {
            $errorState = (string)$res['state'];
            $retryAfter = (int)($res['retry_after'] ?? 0);
        }
    }
}

$fmtDate = static function (string $raw): string {
    if ($raw === '') {
        return '';
    }
    $ts = strtotime($raw);
    return $ts === false ? '' : date('d M Y, h:i A', $ts);
};

$pageTitle = 'Track Your Application — ' . $siteName;
?>
<!doctype html>
<html lang="en"<?= function_exists('getPublicThemeAttr') ? getPublicThemeAttr() : '' ?>>
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <meta name="referrer" content="no-referrer" />
    <link rel="icon" type="image/jpeg" href="<?= e($publicShell['logoAssetUrl']) ?>" />
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="Check your latest application status using your Application Reference Number." />
    <meta name="theme-color" content="#0B1F3A" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  </head>
  <body class="acesd-tk-page min-h-screen antialiased">
    <div class="n3-root relative isolate flex min-h-screen w-full flex-col overflow-x-clip">
      <?php require INCLUDES_PATH . '/public_header.php'; ?>

      <main class="relative flex-1">
        <div class="acesd-tk-wrap">
          <!-- Compact Breadcrumb -->
          <nav aria-label="Breadcrumb" class="acesd-tk-breadcrumb">
            <a href="<?= e(appUrl('index.php')) ?>">Home</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">Track Application</span>
          </nav>

          <!-- Compact Page Heading (Icon beside heading) -->
          <header class="acesd-tk-head">
            <span class="acesd-tk-head__icon" aria-hidden="true">
              <i data-lucide="radar" class="size-5"></i>
            </span>
            <div>
              <h1 class="acesd-tk-head__title">Track Your Application</h1>
              <p class="acesd-tk-head__sub">Check your latest application status.</p>
            </div>
          </header>

          <!-- Compact Search Card -->
          <section class="acesd-tk-card acesd-tk-card--search" aria-label="Search Application Status">
            <form id="track-app-form" method="POST" action="<?= e(appUrl('track-application.php')) ?>" novalidate autocomplete="off">
              <input type="hidden" name="csrf_token" value="<?= e($publicShell['publicConfig']['csrfToken']) ?>" />

              <label for="reference_no" class="acesd-tk-label">
                Application Reference Number <span class="text-rose-600">*</span>
              </label>

              <div class="acesd-tk-search-row">
                <div class="acesd-tk-input-wrap">
                  <span class="acesd-tk-input-icon" aria-hidden="true">
                    <i data-lucide="hash" class="size-4"></i>
                  </span>
                  <input
                    id="reference_no"
                    name="reference_no"
                    type="text"
                    required
                    maxlength="45"
                    autocomplete="off"
                    autocapitalize="characters"
                    spellcheck="false"
                    aria-describedby="track-ref-help<?= $errorState === 'empty' ? ' track-client-err' : '' ?>"
                    aria-invalid="<?= in_array($errorState, ['empty', 'invalid_format'], true) ? 'true' : 'false' ?>"
                    value="<?= e($refInput) ?>"
                    placeholder="Enter your application reference number"
                    class="acesd-tk-input<?= in_array($errorState, ['empty', 'invalid_format'], true) ? ' is-invalid' : '' ?>"
                  />
                </div>
                <button id="track-app-submit" type="submit" class="acesd-tk-btn">
                  <i data-lucide="search" class="size-4" aria-hidden="true"></i>
                  <span>Check Status</span>
                </button>
              </div>

              <?php if ($isAutoFilled): ?>
                <p id="track-autofill-note" class="acesd-tk-inline-msg is-autofill" role="status">
                  <i data-lucide="check-circle-2" class="size-4 shrink-0" aria-hidden="true"></i>
                  <span>Your application reference has been filled automatically.</span>
                </p>
              <?php endif; ?>

              <p id="track-client-err" class="acesd-tk-inline-msg is-error<?= $errorState === 'empty' ? '' : ' hidden' ?>" role="alert" aria-live="assertive">
                <i data-lucide="alert-circle" class="size-4 shrink-0" aria-hidden="true"></i>
                <span>Please enter your Application Reference Number.</span>
              </p>

              <p id="track-loading-note" class="acesd-tk-inline-msg is-loading hidden" role="status" aria-live="polite">
                <span class="acesd-spinner" aria-hidden="true"></span>
                <span>Checking your application status…</span>
              </p>

              <p id="track-ref-help" class="acesd-tk-help">
                Find your reference number on your application acknowledgement.
              </p>
            </form>
          </section>

          <!-- Inline Warning & Error Cards (NO Modals) -->
          <?php if ($errorState === 'not_found'): ?>
            <div class="acesd-tk-alert" data-track-warning role="alert" aria-live="polite">
              <span class="acesd-tk-alert__icon" aria-hidden="true"><i data-lucide="search-x" class="size-4"></i></span>
              <div class="min-w-0 flex-1">
                <h2 class="acesd-tk-alert__title">Application Not Found</h2>
                <p class="acesd-tk-alert__text">We couldn't find an application matching your reference number. Please check your reference number and try again.</p>
                <?php if ($refInput !== ''): ?>
                  <span class="acesd-tk-alert__ref"><?= e($refInput) ?></span>
                <?php endif; ?>
                <div>
                  <button type="button" class="acesd-tk-alert__btn" data-track-try-again>
                    <i data-lucide="rotate-ccw" class="size-3.5" aria-hidden="true"></i>
                    <span>Try Again</span>
                  </button>
                </div>
              </div>
            </div>
          <?php elseif ($errorState === 'invalid_format'): ?>
            <div class="acesd-tk-alert" data-track-warning role="alert" aria-live="assertive">
              <span class="acesd-tk-alert__icon" aria-hidden="true"><i data-lucide="alert-triangle" class="size-4"></i></span>
              <div class="min-w-0 flex-1">
                <h2 class="acesd-tk-alert__title">Invalid Reference Number</h2>
                <p class="acesd-tk-alert__text">Please check your Application Reference Number and try again.</p>
                <div>
                  <button type="button" class="acesd-tk-alert__btn" data-track-try-again>
                    <i data-lucide="rotate-ccw" class="size-3.5" aria-hidden="true"></i>
                    <span>Try Again</span>
                  </button>
                </div>
              </div>
            </div>
          <?php elseif ($errorState === 'db_error'): ?>
            <div class="acesd-tk-alert is-error" data-track-warning role="alert">
              <span class="acesd-tk-alert__icon" aria-hidden="true"><i data-lucide="server-crash" class="size-4"></i></span>
              <div class="min-w-0 flex-1">
                <h2 class="acesd-tk-alert__title">Unable to Check Status</h2>
                <p class="acesd-tk-alert__text">We couldn't retrieve your application status right now. Please try again.</p>
                <div>
                  <button type="button" class="acesd-tk-alert__btn" data-track-retry>
                    <i data-lucide="refresh-cw" class="size-3.5" aria-hidden="true"></i>
                    <span>Retry</span>
                  </button>
                </div>
              </div>
            </div>
          <?php elseif ($errorState === 'rate_limited'): ?>
            <div class="acesd-tk-alert" data-track-warning role="alert">
              <span class="acesd-tk-alert__icon" aria-hidden="true"><i data-lucide="timer" class="size-4"></i></span>
              <div class="min-w-0 flex-1">
                <h2 class="acesd-tk-alert__title">Too Many Attempts</h2>
                <p class="acesd-tk-alert__text">
                  Please wait before checking another application.
                  <?php if ($retryAfter > 0): ?>
                    Try again in approximately <strong><?= (int)$retryAfter ?> second(s)</strong>.
                  <?php endif; ?>
                </p>
              </div>
            </div>
          <?php elseif ($errorState === 'csrf'): ?>
            <div class="acesd-tk-alert is-error" data-track-warning role="alert">
              <span class="acesd-tk-alert__icon" aria-hidden="true"><i data-lucide="shield-alert" class="size-4"></i></span>
              <div class="min-w-0 flex-1">
                <h2 class="acesd-tk-alert__title">Session Expired</h2>
                <p class="acesd-tk-alert__text">Please refresh this page and enter your Application Reference Number again.</p>
              </div>
            </div>
          <?php endif; ?>

          <!-- Single Primary Result Container (Only rendered on successful lookup) -->
          <?php if (is_array($lookupResult)):
            $st         = (string)$lookupResult['status'];
            $isStu      = ($lookupResult['app_type'] === 'student');
            $subDate    = $fmtDate((string)($lookupResult['submitted_at'] ?? ''));
            $decDate    = $fmtDate((string)($lookupResult['decision_at'] ?? ''));
            $courses    = (array)($lookupResult['courses'] ?? []);
            $instName   = trim((string)($lookupResult['institute_name'] ?? ''));
            $centreCode = trim((string)($lookupResult['centre_code'] ?? ''));
            $regType    = trim((string)($lookupResult['reg_type'] ?? ''));

            if ($st === 'approved') {
                $tone        = 'approved';
                $statusIcon  = 'check-circle-2';
                $statusTitle = 'Application Approved';
                $statusDesc  = 'Your registration application has been approved successfully.';
                $steps = [
                    ['title' => 'Application Submitted', 'meta' => 'Completed', 'state' => 'done', 'line_done' => true,  'time' => $subDate],
                    ['title' => 'Review Completed',      'meta' => 'Completed', 'state' => 'done', 'line_done' => true,  'time' => $decDate],
                    ['title' => 'Application Approved',  'meta' => 'Completed', 'state' => 'done', 'line_done' => false, 'time' => $decDate],
                ];
            } elseif ($st === 'rejected') {
                $tone        = 'rejected';
                $statusIcon  = 'x-circle';
                $statusTitle = 'Application Not Approved';
                $statusDesc  = 'Please contact the concerned authority for further assistance.';
                $steps = [
                    ['title' => 'Application Submitted', 'meta' => 'Completed',   'state' => 'done',     'line_done' => true,  'time' => $subDate],
                    ['title' => 'Review Completed',      'meta' => 'Completed',   'state' => 'done',     'line_done' => true,  'time' => $decDate],
                    ['title' => 'Application Rejected',  'meta' => 'Final stage', 'state' => 'rejected', 'line_done' => false, 'time' => $decDate],
                ];
            } else {
                $tone        = 'pending';
                $statusIcon  = 'clock';
                $statusTitle = 'Awaiting Review';
                $statusDesc  = 'Your application is waiting for review.';
                $steps = [
                    ['title' => 'Application Submitted', 'meta' => 'Completed',     'state' => 'done',    'line_done' => true,  'time' => $subDate],
                    ['title' => 'Awaiting Review',       'meta' => 'Current stage', 'state' => 'current', 'line_done' => false, 'time' => ''],
                    ['title' => 'Final Decision',        'meta' => 'Pending',       'state' => 'pending', 'line_done' => false, 'time' => ''],
                ];
            }
          ?>
            <article id="track-result-card" class="acesd-tk-card acesd-tk-result" aria-live="polite" aria-label="Application Tracking Result">
              <!-- 1. Compact Application Overview (Reference + Copy on Left, Status Badge on Right) -->
              <div class="acesd-tk-overview">
                <div class="min-w-0">
                  <span class="acesd-tk-ref-label">Application Reference</span>
                  <div class="acesd-tk-ref-row">
                    <span class="acesd-tk-ref-val"><?= e((string)$lookupResult['reference_no']) ?></span>
                    <button
                      type="button"
                      class="acesd-tk-copy"
                      data-track-copy-ref="<?= e((string)$lookupResult['reference_no']) ?>"
                      aria-label="Copy Application Reference Number"
                    >
                      <i data-lucide="copy" class="size-3.5" aria-hidden="true"></i>
                      <span>Copy Reference</span>
                    </button>
                  </div>
                </div>
                <span class="acesd-tk-badge is-<?= e($tone) ?>">
                  <span class="acesd-tk-badge__dot" aria-hidden="true"></span>
                  <span><?= e((string)$lookupResult['status_label']) ?></span>
                </span>
              </div>

              <!-- 2. Dynamic Status Message Strip -->
              <div class="acesd-tk-section">
                <div class="acesd-tk-status-strip is-<?= e($tone) ?>" role="status">
                  <span class="acesd-tk-status-strip__icon" aria-hidden="true">
                    <i data-lucide="<?= e($statusIcon) ?>" class="size-4.5"></i>
                  </span>
                  <div class="min-w-0">
                    <h2 class="acesd-tk-status-strip__title"><?= e($statusTitle) ?></h2>
                    <p class="acesd-tk-status-strip__desc"><?= e($statusDesc) ?></p>
                  </div>
                </div>
              </div>

              <!-- 3. Timeline (Horizontal Stepper Desktop/Tablet, Vertical Timeline Mobile) -->
              <div class="acesd-tk-section">
                <h3 class="acesd-tk-sec-title">
                  <i data-lucide="git-commit-horizontal" class="size-4" aria-hidden="true"></i>
                  <span>Application Tracking</span>
                </h3>
                <ol class="acesd-tk-timeline">
                  <?php foreach ($steps as $step): ?>
                    <li class="acesd-tk-step<?= $step['line_done'] ? ' is-line-done' : '' ?>">
                      <span class="acesd-tk-step__dot is-<?= e($step['state']) ?>" aria-hidden="true">
                        <?php if ($step['state'] === 'done'): ?>
                          <i data-lucide="check" class="size-3.5"></i>
                        <?php elseif ($step['state'] === 'rejected'): ?>
                          <i data-lucide="x" class="size-3.5"></i>
                        <?php elseif ($step['state'] === 'current'): ?>
                          <i data-lucide="clock" class="size-3.5"></i>
                        <?php else: ?>
                          <span class="size-1.5 rounded-full bg-slate-300"></span>
                        <?php endif; ?>
                      </span>
                      <div class="acesd-tk-step__body">
                        <p class="acesd-tk-step__title"><?= e($step['title']) ?></p>
                        <p class="acesd-tk-step__meta"><?= e($step['meta']) ?></p>
                        <?php if ($step['time'] !== ''): ?>
                          <p class="acesd-tk-step__time"><?= e($step['time']) ?></p>
                        <?php endif; ?>
                      </div>
                    </li>
                  <?php endforeach; ?>
                </ol>
              </div>

              <!-- 4. Applicant/Owner Details (Left) | Institute Details (Right) -->
              <div class="acesd-tk-info-grid<?= $instName !== '' ? ' has-two' : '' ?>">
                <section class="acesd-tk-info-col" aria-label="<?= $isStu ? 'Applicant Details' : 'Owner Details' ?>">
                  <h3 class="acesd-tk-sec-title">
                    <i data-lucide="user" class="size-4" aria-hidden="true"></i>
                    <span><?= $isStu ? 'Applicant Details' : 'Owner Details' ?></span>
                  </h3>
                  <dl class="acesd-tk-kv">
                    <?php if (!empty($lookupResult['masked_name'])): ?>
                      <div class="acesd-tk-kv-row">
                        <dt>Full Name</dt>
                        <dd class="is-mono"><?= e((string)$lookupResult['masked_name']) ?></dd>
                      </div>
                    <?php endif; ?>
                    <?php if (!empty($lookupResult['masked_mobile'])): ?>
                      <div class="acesd-tk-kv-row">
                        <dt>Mobile Number</dt>
                        <dd class="is-mono"><?= e((string)$lookupResult['masked_mobile']) ?></dd>
                      </div>
                    <?php endif; ?>
                    <?php if (!empty($lookupResult['masked_email'])): ?>
                      <div class="acesd-tk-kv-row">
                        <dt>Email Address</dt>
                        <dd class="is-mono"><?= e((string)$lookupResult['masked_email']) ?></dd>
                      </div>
                    <?php endif; ?>
                  </dl>
                </section>

                <?php if ($instName !== ''): ?>
                  <section class="acesd-tk-info-col" aria-label="Institute Details">
                    <h3 class="acesd-tk-sec-title">
                      <i data-lucide="building-2" class="size-4" aria-hidden="true"></i>
                      <span>Institute Details</span>
                    </h3>
                    <dl class="acesd-tk-kv">
                      <div class="acesd-tk-kv-row">
                        <dt>Institute Name</dt>
                        <dd><?= e($instName) ?></dd>
                      </div>
                      <?php if ($centreCode !== ''): ?>
                        <div class="acesd-tk-kv-row">
                          <dt>Centre Code</dt>
                          <dd class="is-mono"><?= e($centreCode) ?></dd>
                        </div>
                      <?php endif; ?>
                      <?php if ($isStu && $regType !== ''): ?>
                        <div class="acesd-tk-kv-row">
                          <dt>Registration Type</dt>
                          <dd><?= e($regType) ?></dd>
                        </div>
                      <?php endif; ?>
                    </dl>
                  </section>
                <?php endif; ?>
              </div>

              <!-- 5. Selected Courses (Students Only, compact chips, full width) -->
              <?php if ($isStu && !empty($courses)): ?>
                <section class="acesd-tk-section" aria-label="Selected Courses">
                  <h3 class="acesd-tk-sec-title">
                    <i data-lucide="book-open" class="size-4" aria-hidden="true"></i>
                    <span>Selected <?= count($courses) === 1 ? 'Course' : 'Courses' ?></span>
                  </h3>
                  <ul class="acesd-tk-courses" role="list">
                    <?php foreach ($courses as $cName): ?>
                      <li class="acesd-tk-course-chip">
                        <i data-lucide="graduation-cap" class="size-3.5" aria-hidden="true"></i>
                        <span><?= e((string)$cName) ?></span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                </section>
              <?php endif; ?>

              <!-- 6. Compact Privacy Notice -->
              <div class="acesd-tk-privacy">
                <i data-lucide="shield-check" class="size-4" aria-hidden="true"></i>
                <span>Personal information is partially hidden to protect your privacy.</span>
              </div>
            </article>
          <?php endif; ?>

          <?php if ($contactEmail !== '' || $contactPhone !== ''): ?>
            <p class="acesd-tk-support">
              Need help?
              <?php if ($contactEmail !== ''): ?>
                <a href="mailto:<?= e($contactEmail) ?>"><?= e($contactEmail) ?></a>
              <?php endif; ?>
              <?php if ($contactPhone !== ''): ?>
                <?= $contactEmail !== '' ? ' &bull; ' : '' ?><a href="tel:<?= e($contactPhone) ?>"><?= e($contactPhone) ?></a>
              <?php endif; ?>
            </p>
          <?php endif; ?>
        </div>
      </main>

      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>
  </body>
</html>
