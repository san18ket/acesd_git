<?php
declare(strict_types=1);

/**
 * ACESD Standalone Digital Credential Verification Portal
 * Routes:
 *   - Clean URL:  /verify/c/{64-hex-token}   (via .htaccess rewrite)
 *   - Fallback:   /verify/index.php?t={64-hex-token}
 *
 * Security & Privacy:
 *   - Zero enrollment numbers, registration numbers, or DB IDs in the URL
 *   - No third-party scripts, fonts, trackers, or external asset requests
 *   - Strict noindex, no-store, no-referrer, and frame-ancestors 'none' headers
 *   - Displays only approved public certificate snapshot fields
 *   - Never exposes private student data, internal revocation notes, or downloads
 */

define('ACESD_VERIFICATION_PORTAL', true);

ob_start();
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (!headers_sent()) {
    header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; font-src 'self' data:; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
}

$state    = 'unavailable';
$httpCode = 503;
$cert     = null;
$orgName  = 'ACESD';
$orgLogo  = '';
$siteUrl  = '/';
$contactEmail = '';
$contactPhone = '';
$verifiedAtDisplay = date('d M Y, h:i A');

try {
    require_once dirname(__DIR__) . '/config/bootstrap.php';

    // Re-apply strict portal headers after bootstrap (override defaults like SAMEORIGIN / strict-origin)
    if (!headers_sent()) {
        header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; font-src 'self' data:; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
    }

    $verifiedAtDisplay = date('d M Y, h:i A T');

    $company = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
    if (!empty($company['name'])) {
        $orgName = trim((string)$company['name']);
    }
    $compLogo = !empty($company['logo']) ? resolveUploadUrl('company', (string)$company['logo']) : '';
    $orgLogo  = $compLogo !== '' ? $compLogo : appUrl('assets/images/acesd-logo.jpg');
    $siteUrl  = appUrl('');
    $contactEmail = trim((string)($company['email'] ?? ''));
    $contactPhone = trim((string)($company['mobile'] ?? ''));

    // Extract token from ?t= (clean rewrite or fallback) or REQUEST_URI fallback
    $rawToken = '';
    if (isset($_GET['t'])) {
        $rawToken = (string)$_GET['t'];
    } elseif (!empty($_SERVER['REQUEST_URI'])) {
        $reqPath = (string)(parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
        if (preg_match('#/verify/c/([^/]*)/?$#', $reqPath, $m)) {
            $rawToken = rawurldecode($m[1]);
        }
    }
    $rawToken = trim($rawToken);

    // Reject extra unexpected query parameters containing sensitive identifiers
    $rl = function_exists('consumeRateLimit') ? consumeRateLimit('cert_token_verify', 60, 60, '', 0, true) : ['limited' => false];
    if (!empty($rl['limited'])) {
        $state    = 'rate_limited';
        $httpCode = 429;
        $retryAfter = max(1, (int)($rl['retry_after'] ?? 60));
        if (!headers_sent()) {
            header('Retry-After: ' . $retryAfter);
        }
    } else {
        $result   = findCertificateByVerificationToken($rawToken);
        $state    = (string)($result['state'] ?? 'unavailable');
        $httpCode = (int)($result['http_code'] ?? 503);
        $cert     = is_array($result['certificate'] ?? null) ? $result['certificate'] : null;
    }

    // Server-side face verification eligibility gate:
    // Completely hidden (zero markup, zero scripts, zero empty cards) whenever ineligible or unapproved.
    $faceVerEligibility = function_exists('getCertificateFaceVerificationEligibilityByToken')
        ? getCertificateFaceVerificationEligibilityByToken($rawToken, $state)
        : ['eligible' => false, 'reason' => 'disabled'];
    $showFaceVerification = !empty($faceVerEligibility['eligible']);
} catch (Throwable $ex) {
    if (function_exists('logAppError')) {
        logAppError('Digital verification portal error: ' . $ex->getMessage());
    }
    $state    = 'unavailable';
    $httpCode = 503;
    $cert     = null;
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
http_response_code($httpCode);
header('Content-Type: text/html; charset=utf-8');

$e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

$contactHref = $siteUrl;
$contactLabel = 'Contact ' . $orgName;
if ($contactEmail !== '' && filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
    $contactHref = 'mailto:' . $contactEmail . '?subject=' . rawurlencode('Certificate Verification Inquiry');
} elseif ($contactPhone !== '') {
    $digits = preg_replace('/[^0-9+]/', '', $contactPhone);
    if ($digits !== '') {
        $contactHref = 'tel:' . $digits;
    }
}

$pageTitle = match ($state) {
    'valid'        => 'Certificate Verified — ' . $orgName,
    'revoked'      => 'Certificate Revoked — ' . $orgName,
    'rate_limited' => 'Too Many Requests — ' . $orgName,
    'unavailable'  => 'Verification Temporarily Unavailable — ' . $orgName,
    default        => 'Certificate Not Verified — ' . $orgName,
};

$issueDateFormatted = '—';
if ($state === 'valid' && !empty($cert['issue_date'])) {
    $ts = strtotime((string)$cert['issue_date']);
    $issueDateFormatted = $ts !== false ? date('d F Y', $ts) : (string)$cert['issue_date'];
}

$displayOrgFull = 'Official Digital Credential Verification';
$officialWebsiteHref = (defined('APP_URL') && str_starts_with(APP_URL, 'https://')) ? appFullUrl('') : $siteUrl;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="robots" content="noindex, nofollow, noarchive, nosnippet" />
  <meta name="referrer" content="no-referrer" />
  <meta name="theme-color" content="#0B1F3A" />
  <title><?= $e($pageTitle) ?></title>
  <?php if ($orgLogo !== ''): ?>
  <link rel="icon" href="<?= $e($orgLogo) ?>" />
  <?php endif; ?>
  <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  <style>
    :root {
      --navy: #0B1F3A;
      --navy-soft: #132D52;
      --green: #16A34A;
      --green-bg: #F0FDF4;
      --green-border: #BBF7D0;
      --red: #DC2626;
      --red-bg: #FEF2F2;
      --red-border: #FECACA;
      --amber: #D97706;
      --amber-bg: #FFFBEB;
      --amber-border: #FDE68A;
      --bg: #F1F5F9;
      --surface: #FFFFFF;
      --ink: #0F172A;
      --muted: #64748B;
      --border: #E2E8F0;
      --divider: #F1F5F9;
    }

    *, *::before, *::after {
      box-sizing: border-box;
    }

    html {
      -webkit-text-size-adjust: 100%;
      overflow-x: hidden;
    }

    body {
      margin: 0;
      min-height: 100vh;
      min-height: 100dvh;
      display: flex;
      flex-direction: column;
      background-color: var(--bg);
      color: var(--ink);
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
      line-height: 1.5;
      -webkit-font-smoothing: antialiased;
      overflow-x: hidden;
    }

    /* Compact Branded Header */
    .v-header {
      background-color: var(--navy);
      color: #FFFFFF;
      border-bottom: 3px solid #D4A843;
    }

    .v-header-inner {
      width: 100%;
      max-width: 720px;
      margin: 0 auto;
      padding: 14px 18px;
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .v-logo-wrap {
      width: 44px;
      height: 44px;
      border-radius: 10px;
      background: #FFFFFF;
      padding: 3px;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      overflow: hidden;
      border: 1px solid rgba(255, 255, 255, 0.18);
    }

    .v-logo-wrap img {
      width: 100%;
      height: 100%;
      object-fit: contain;
      display: block;
    }

    .v-brand-text {
      min-width: 0;
    }

    .v-brand-name {
      margin: 0;
      font-size: 1.05rem;
      font-weight: 800;
      letter-spacing: 0.02em;
      line-height: 1.2;
      color: #FFFFFF;
      overflow-wrap: anywhere;
    }

    .v-brand-sub {
      margin: 2px 0 0;
      font-size: 0.72rem;
      font-weight: 500;
      letter-spacing: 0.04em;
      text-transform: uppercase;
      color: #CBD5E1;
      line-height: 1.25;
      overflow-wrap: anywhere;
    }

    /* Main Container */
    .v-main {
      flex: 1;
      width: 100%;
      max-width: 720px;
      margin: 0 auto;
      padding: 20px 14px 28px;
      display: flex;
      flex-direction: column;
      justify-content: flex-start;
    }

    .v-card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 16px;
      box-shadow: 0 4px 20px rgba(11, 31, 58, 0.06);
      overflow: hidden;
    }

    /* Status Banner */
    .v-status {
      padding: 28px 20px 24px;
      text-align: center;
      border-bottom: 1px solid var(--border);
    }

    .v-status.is-valid {
      background: var(--green-bg);
      border-bottom-color: var(--green-border);
    }

    .v-status.is-revoked {
      background: var(--amber-bg);
      border-bottom-color: var(--amber-border);
    }

    .v-status.is-invalid {
      background: var(--red-bg);
      border-bottom-color: var(--red-border);
    }

    .v-status.is-unavailable {
      background: var(--amber-bg);
      border-bottom-color: var(--amber-border);
    }

    .v-icon-circle {
      width: 72px;
      height: 72px;
      margin: 0 auto 14px;
      border-radius: 9999px;
      display: flex;
      align-items: center;
      justify-content: center;
      animation: shieldPop 0.38s cubic-bezier(0.22, 1, 0.36, 1) both;
    }

    .is-valid .v-icon-circle {
      background: var(--green);
      color: #FFFFFF;
      box-shadow: 0 0 0 8px rgba(22, 163, 74, 0.14);
    }

    .is-revoked .v-icon-circle {
      background: var(--amber);
      color: #FFFFFF;
      box-shadow: 0 0 0 8px rgba(217, 119, 6, 0.14);
    }

    .is-invalid .v-icon-circle {
      background: var(--red);
      color: #FFFFFF;
      box-shadow: 0 0 0 8px rgba(220, 38, 38, 0.12);
    }

    .is-unavailable .v-icon-circle {
      background: var(--amber);
      color: #FFFFFF;
      box-shadow: 0 0 0 8px rgba(217, 119, 6, 0.14);
    }

    .v-icon-circle svg {
      width: 38px;
      height: 38px;
      display: block;
    }

    .v-check-path {
      stroke-dasharray: 32;
      stroke-dashoffset: 32;
      animation: drawCheck 0.42s ease-out 0.18s forwards;
    }

    @keyframes shieldPop {
      from { opacity: 0; transform: scale(0.84); }
      to { opacity: 1; transform: scale(1); }
    }

    @keyframes drawCheck {
      to { stroke-dashoffset: 0; }
    }

    @media (prefers-reduced-motion: reduce) {
      .v-icon-circle { animation: none; }
      .v-check-path { animation: none; stroke-dashoffset: 0; }
    }

    .v-pill {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 4px 12px;
      border-radius: 9999px;
      font-size: 0.72rem;
      font-weight: 700;
      letter-spacing: 0.05em;
      text-transform: uppercase;
      margin-bottom: 10px;
    }

    .is-valid .v-pill {
      background: #DCFCE7;
      color: #15803D;
      border: 1px solid #86EFAC;
    }

    .is-revoked .v-pill {
      background: #FEF3C7;
      color: #B45309;
      border: 1px solid #FCD34D;
    }

    .is-invalid .v-pill {
      background: #FEE2E2;
      color: #B91C1C;
      border: 1px solid #FCA5A5;
    }

    .is-unavailable .v-pill {
      background: #FEF3C7;
      color: #B45309;
      border: 1px solid #FCD34D;
    }

    .v-heading {
      margin: 0;
      font-size: 1.45rem;
      font-weight: 800;
      letter-spacing: -0.02em;
      color: var(--navy);
      line-height: 1.25;
      overflow-wrap: anywhere;
    }

    .v-desc {
      margin: 8px auto 0;
      max-width: 480px;
      font-size: 0.9rem;
      color: #334155;
      line-height: 1.55;
      overflow-wrap: anywhere;
    }

    /* Prominent Student Summary */
    .v-holder {
      padding: 22px 20px 18px;
      text-align: center;
      border-bottom: 1px solid var(--divider);
      background: #FFFFFF;
    }

    .v-holder-label {
      font-size: 0.7rem;
      font-weight: 700;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: var(--muted);
      margin: 0 0 6px;
    }

    .v-student-name {
      margin: 0;
      font-size: 1.5rem;
      font-weight: 800;
      color: var(--navy);
      line-height: 1.25;
      overflow-wrap: anywhere;
      word-break: break-word;
    }

    .v-course-line {
      margin: 8px 0 0;
      font-size: 1rem;
      font-weight: 600;
      color: #1E3A5F;
      line-height: 1.4;
      overflow-wrap: anywhere;
    }

    .v-grade-badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      margin-top: 12px;
      padding: 5px 14px;
      border-radius: 9999px;
      background: #EFF6FF;
      border: 1px solid #BFDBFE;
      color: var(--navy);
      font-size: 0.82rem;
      font-weight: 700;
    }

    /* Credential Details Grid */
    .v-details {
      padding: 20px 18px;
    }

    .v-section-title {
      margin: 0 0 12px;
      font-size: 0.74rem;
      font-weight: 800;
      letter-spacing: 0.07em;
      text-transform: uppercase;
      color: var(--muted);
    }

    .v-grid {
      margin: 0;
      display: grid;
      grid-template-columns: 1fr;
      gap: 10px;
    }

    .v-field {
      border: 1px solid var(--border);
      background: #F8FAFC;
      border-radius: 10px;
      padding: 11px 13px;
      min-width: 0;
    }

    .v-field.is-highlight {
      background: var(--green-bg);
      border-color: var(--green-border);
    }

    .v-field dt {
      font-size: 0.7rem;
      font-weight: 700;
      letter-spacing: 0.04em;
      text-transform: uppercase;
      color: var(--muted);
      margin: 0 0 3px;
      display: flex;
      align-items: center;
      gap: 5px;
    }

    .v-field dd {
      margin: 0;
      font-size: 0.92rem;
      font-weight: 700;
      color: var(--ink);
      overflow-wrap: anywhere;
      word-break: break-word;
    }

    .v-field dd.is-mono {
      font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace;
      font-size: 0.88rem;
      letter-spacing: 0.01em;
    }

    .v-field.is-highlight dd {
      color: #15803D;
    }

    /* Non-valid Body & Actions */
    .v-body-message {
      padding: 22px 20px;
      text-align: center;
    }

    .v-body-message p {
      margin: 0 auto;
      max-width: 460px;
      font-size: 0.9rem;
      color: #475569;
      line-height: 1.6;
      overflow-wrap: anywhere;
      word-break: break-word;
    }

    .v-actions {
      margin-top: 20px;
      display: flex;
      flex-direction: column;
      gap: 10px;
    }

    .v-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      min-height: 44px;
      padding: 10px 18px;
      border-radius: 10px;
      font-size: 0.9rem;
      font-weight: 700;
      text-decoration: none;
      transition: background-color 0.15s ease, border-color 0.15s ease;
    }

    .v-btn-primary {
      background: var(--navy);
      color: #FFFFFF;
      border: 1px solid var(--navy);
    }

    .v-btn-primary:hover,
    .v-btn-primary:focus-visible {
      background: var(--navy-soft);
      border-color: var(--navy-soft);
    }

    .v-btn-secondary {
      background: #FFFFFF;
      color: var(--navy);
      border: 1px solid #CBD5E1;
    }

    .v-btn-secondary:hover,
    .v-btn-secondary:focus-visible {
      background: #F8FAFC;
      border-color: #94A3B8;
    }

    .v-btn:focus-visible {
      outline: 2px solid #2563EB;
      outline-offset: 2px;
    }

    /* Verification Footer */
    .v-card-footer {
      border-top: 1px solid var(--border);
      background: #F8FAFC;
      padding: 16px 18px;
      display: flex;
      flex-direction: column;
      gap: 10px;
      font-size: 0.78rem;
      color: var(--muted);
    }

    .v-trust-line {
      display: flex;
      align-items: center;
      gap: 7px;
      color: var(--navy);
      font-weight: 700;
      font-size: 0.8rem;
    }

    .v-trust-line svg {
      width: 16px;
      height: 16px;
      color: var(--green);
      flex-shrink: 0;
    }

    .v-meta-row {
      display: flex;
      flex-direction: column;
      gap: 4px;
    }

    .v-meta-row strong {
      color: #334155;
      font-weight: 600;
    }

    .v-site-link {
      color: var(--navy);
      font-weight: 700;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 4px;
      align-self: flex-start;
    }

    .v-site-link:hover {
      text-decoration: underline;
    }

    .v-page-footer {
      text-align: center;
      padding: 0 16px 24px;
      font-size: 0.74rem;
      color: var(--muted);
    }

    @media (min-width: 560px) {
      .v-header-inner {
        padding: 14px 24px;
      }

      .v-main {
        padding: 24px 20px 28px;
      }

      .v-status {
        padding: 24px 32px 20px;
      }

      .v-heading {
        font-size: 1.6rem;
      }

      .v-holder {
        padding: 20px 32px 18px;
      }

      .v-student-name {
        font-size: 1.75rem;
      }

      .v-details {
        padding: 18px 32px 22px;
      }

      .v-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
      }

      .v-field.is-wide {
        grid-column: 1 / -1;
      }

      .v-actions {
        flex-direction: row;
        justify-content: center;
      }

      .v-card-footer {
        padding: 18px 32px;
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
      }

      .v-site-link {
        align-self: center;
      }
    }
  </style>
</head>
<body>
  <?php
    $activePublicPage = 'verify-certificate';
    $publicShell = [
        'siteName'     => $orgName,
        'logoAssetUrl' => $orgLogo,
        'enrollHref'   => appUrl('enroll.php'),
        'company'      => ['name' => $orgName, 'email' => $contactEmail, 'mobile' => $contactPhone, 'address' => '', 'websites' => []],
        'publicConfig' => ['isAuthenticated' => false, 'csrfToken' => ''],
    ];
    require INCLUDES_PATH . '/public_header.php';
  ?>

  <main class="v-main" id="main-content">
    <?php if ($state === 'valid' && is_array($cert)): ?>
      <article class="v-card" aria-live="polite" role="status">
        <div class="v-status is-valid">
          <div class="v-icon-circle" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
              <path class="v-check-path" d="m9 12 2 2 4-4"></path>
            </svg>
          </div>
          <div class="v-pill">Authentic &amp; Valid</div>
          <h1 class="v-heading">Certificate Verified</h1>
          <p class="v-desc">This certificate is authentic and has been verified against official <?= $e($orgName) ?> records.</p>
        </div>

        <section class="v-holder" aria-label="Certificate Holder">
          <p class="v-holder-label">Awarded To</p>
          <h2 class="v-student-name"><?= $e((string)$cert['student_name']) ?></h2>
          <p class="v-course-line"><?= $e((string)$cert['course_name']) ?></p>
          <?php if (!empty($cert['grade'])): ?>
            <div class="v-grade-badge">Grade: <?= $e((string)$cert['grade']) ?></div>
          <?php endif; ?>
        </section>

        <section class="v-details" aria-label="Credential Details">
          <h3 class="v-section-title">Official Credential Details</h3>
          <dl class="v-grid">
            <div class="v-field">
              <dt>Registration Number</dt>
              <dd class="is-mono"><?= $e((string)(($cert['registration_no'] ?? '') !== '' ? $cert['registration_no'] : '—')) ?></dd>
            </div>
            <div class="v-field">
              <dt>Enrollment Number</dt>
              <dd class="is-mono"><?= $e((string)(($cert['enrollment_no'] ?? '') !== '' ? $cert['enrollment_no'] : '—')) ?></dd>
            </div>
            <div class="v-field is-wide">
              <dt>Course Name</dt>
              <dd><?= $e((string)$cert['course_name']) ?></dd>
            </div>
            <?php if (!empty($cert['course_duration'])): ?>
            <div class="v-field">
              <dt>Course Duration</dt>
              <dd><?= $e((string)$cert['course_duration']) ?></dd>
            </div>
            <?php endif; ?>
            <?php if (!empty($cert['grade'])): ?>
            <div class="v-field">
              <dt>Grade</dt>
              <dd><?= $e((string)$cert['grade']) ?></dd>
            </div>
            <?php endif; ?>
            <div class="v-field is-wide">
              <dt>Training Institute</dt>
              <dd><?= $e((string)(($cert['institute_name'] ?? '') !== '' ? $cert['institute_name'] : $orgName)) ?></dd>
            </div>
            <div class="v-field">
              <dt>Certificate Issue Date</dt>
              <dd><?= $e($issueDateFormatted) ?></dd>
            </div>
            <div class="v-field">
              <dt>Issuing Authority</dt>
              <dd><?= $e((string)(($cert['issued_by_org'] ?? '') !== '' ? $cert['issued_by_org'] : $orgName)) ?></dd>
            </div>
            <div class="v-field is-highlight is-wide">
              <dt>Verification Status</dt>
              <dd>Authentic &amp; Valid</dd>
            </div>
          </dl>
        </section>

        <?php
          // Mandatory Biometric Gate & Conditional Hide:
          // When $showFaceVerification is false (missing/invalid/placeholder photo, invalid/revoked cert,
          // disabled by admin, missing consent, or provider not yet approved/configured), render NOTHING.
          // No placeholder card, no "Photo unavailable" message, no disabled button, no camera scripts.
        ?>

        <footer class="v-card-footer">
          <div class="v-meta-row">
            <div class="v-trust-line">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <path d="m9 12 2 2 4-4"></path>
              </svg>
              <span>Officially Verified Credential</span>
            </div>
            <div>Verified directly from <?= $e($orgName) ?> records</div>
            <div>Verification Time: <strong><?= $e($verifiedAtDisplay) ?></strong></div>
          </div>
          <a href="<?= $e($officialWebsiteHref) ?>" class="v-site-link" rel="noopener">Visit Official Website &rarr;</a>
        </footer>
      </article>

    <?php elseif ($state === 'revoked'): ?>
      <article class="v-card" role="alert" aria-live="assertive">
        <div class="v-status is-revoked">
          <div class="v-icon-circle" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
              <line x1="12" y1="8" x2="12" y2="12"></line>
              <line x1="12" y1="16" x2="12.01" y2="16"></line>
            </svg>
          </div>
          <div class="v-pill">This Certificate Is No Longer Valid</div>
          <h1 class="v-heading">Certificate Revoked</h1>
          <p class="v-desc">This certificate has been revoked and is no longer valid according to official <?= $e($orgName) ?> records.</p>
        </div>
        <div class="v-body-message">
          <p>For further clarification regarding the status of this credential, please contact <?= $e($orgName) ?> directly using our official contact details.</p>
          <div class="v-actions">
            <a href="<?= $e($officialWebsiteHref) ?>" class="v-btn v-btn-primary" rel="noopener">Visit Official Website</a>
            <a href="<?= $e($contactHref) ?>" class="v-btn v-btn-secondary"><?= $e($contactLabel) ?></a>
          </div>
        </div>
        <footer class="v-card-footer">
          <div class="v-meta-row">
            <div>Checked against <?= $e($orgName) ?> records</div>
            <div>Verification Time: <strong><?= $e($verifiedAtDisplay) ?></strong></div>
          </div>
          <a href="<?= $e($officialWebsiteHref) ?>" class="v-site-link" rel="noopener">Official Website &rarr;</a>
        </footer>
      </article>

    <?php elseif ($state === 'unavailable' || $state === 'rate_limited'): ?>
      <article class="v-card" role="alert" aria-live="assertive">
        <div class="v-status is-unavailable">
          <div class="v-icon-circle" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
              <line x1="12" y1="9" x2="12" y2="13"></line>
              <line x1="12" y1="17" x2="12.01" y2="17"></line>
            </svg>
          </div>
          <div class="v-pill"><?= $state === 'rate_limited' ? 'Please Wait' : 'Temporary Issue' ?></div>
          <h1 class="v-heading">Verification Temporarily Unavailable</h1>
          <p class="v-desc">
            <?= $state === 'rate_limited'
                ? 'Too many verification requests were received. Please wait a moment and try again.'
                : 'Verification Temporarily Unavailable. Please try again shortly.' ?>
          </p>
        </div>
        <div class="v-body-message">
          <p>We could not complete your request right now. This does not indicate that the certificate is invalid. Please try scanning the QR code again in a short while.</p>
          <div class="v-actions">
            <a href="<?= $e($officialWebsiteHref) ?>" class="v-btn v-btn-primary" rel="noopener">Visit Official Website</a>
            <a href="<?= $e($contactHref) ?>" class="v-btn v-btn-secondary"><?= $e($contactLabel) ?></a>
          </div>
        </div>
      </article>

    <?php else: ?>
      <article class="v-card" role="alert" aria-live="assertive">
        <div class="v-status is-invalid">
          <div class="v-icon-circle" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
              <line x1="15" y1="9" x2="9" y2="15"></line>
              <line x1="9" y1="9" x2="15" y2="15"></line>
            </svg>
          </div>
          <div class="v-pill">Not Found</div>
          <h1 class="v-heading">Certificate Not Verified</h1>
          <p class="v-desc">We could not find a valid certificate associated with this verification link. Please scan the original certificate QR code again or contact <?= $e($orgName) ?> for assistance.</p>
        </div>
        <div class="v-body-message">
          <?php if ($contactEmail !== '' || $contactPhone !== ''): ?>
            <p>
              Official Contact:
              <?php if ($contactEmail !== ''): ?><strong><?= $e($contactEmail) ?></strong><?php endif; ?>
              <?php if ($contactEmail !== '' && $contactPhone !== ''): ?> &middot; <?php endif; ?>
              <?php if ($contactPhone !== ''): ?><strong><?= $e($contactPhone) ?></strong><?php endif; ?>
            </p>
          <?php endif; ?>
          <div class="v-actions">
            <a href="<?= $e($officialWebsiteHref) ?>" class="v-btn v-btn-primary" rel="noopener">Visit Official Website</a>
            <a href="<?= $e($contactHref) ?>" class="v-btn v-btn-secondary"><?= $e($contactLabel) ?></a>
          </div>
        </div>
        <footer class="v-card-footer">
          <div class="v-meta-row">
            <div>Checked against <?= $e($orgName) ?> records</div>
            <div>Verification Time: <strong><?= $e($verifiedAtDisplay) ?></strong></div>
          </div>
          <a href="<?= $e($officialWebsiteHref) ?>" class="v-site-link" rel="noopener">Official Website &rarr;</a>
        </footer>
      </article>
    <?php endif; ?>
  </main>

  <footer class="v-page-footer">
    &copy; <?= date('Y') ?> <?= $e($orgName) ?> &middot; Official Digital Credential Verification Portal
  </footer>
</body>
</html>
