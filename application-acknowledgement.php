<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';

header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$publicShell = getPublicShellState();
$company     = (array)($publicShell['company'] ?? []);
$siteName    = trim((string)($company['name'] ?? $publicShell['siteName'] ?? 'ACESD'));
$ack         = (isset($_SESSION['last_app_ack']) && is_array($_SESSION['last_app_ack']))
    ? $_SESSION['last_app_ack']
    : null;

$isDownload  = isset($_GET['download']) && (string)$_GET['download'] === '1';
$isPrintMode = isset($_GET['print']) && (string)$_GET['print'] === '1';

if (!$ack) {
    http_response_code(403);
    if ($isDownload) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['error' => 'Acknowledgement is available only during the authorized submission session.']);
        exit;
    }
}

$safeRef  = $ack ? (preg_replace('/[^A-Za-z0-9\-]/', '', (string)($ack['reference_no'] ?? '')) ?: 'Application') : '';
$filename = 'ACESD-Acknowledgement-' . $safeRef . '.pdf';

$contactEmail   = trim((string)($company['email'] ?? ''));
$contactPhone   = trim((string)($company['mobile'] ?? ''));
$contactAddress = trim((string)($company['address'] ?? ''));
$trackingUrl    = appFullUrl('track-application.php');

// Resolve actual company logo on disk strictly under BASE_PATH (fallback to built-in ACESD logo)
$resolveLogoDiskPath = static function () use ($company): string {
    $compRaw = function_exists('getCompanyDetails') ? (getCompanyDetails()['logo'] ?? '') : '';
    $compRaw = trim((string)$compRaw);
    if ($compRaw !== '' && !str_contains($compRaw, '..')) {
        $norm = str_replace('\\', '/', ltrim($compRaw, '/'));
        $candidate = str_starts_with($norm, 'uploads/')
            ? BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $norm)
            : uploadDiskDir('company') . DIRECTORY_SEPARATOR . basename($norm);
        if (is_file($candidate) && is_readable($candidate)) {
            return $candidate;
        }
    }
    $fallback = BASE_PATH . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'acesd-logo.jpg';
    return (is_file($fallback) && is_readable($fallback)) ? $fallback : '';
};

// Direct binary PDF download (?download=1) — zero print dialog, zero new tab, never redirects
if ($ack && $isDownload) {
    require_once FUNCTIONS_PATH . '/pdf_acknowledgement.php';
    $logoFile = $resolveLogoDiskPath();
    try {
        $pdfBytes = buildApplicationAcknowledgementPdf($ack, [
            'site_name'       => $siteName,
            'logo_path'       => $logoFile,
            'tracking_url'    => $trackingUrl,
            'contact_email'   => $contactEmail,
            'contact_phone'   => $contactPhone,
            'contact_address' => $contactAddress,
        ]);
        if (strlen($pdfBytes) < 100 || strncmp($pdfBytes, '%PDF-', 5) !== 0) {
            throw new RuntimeException('Generated PDF stream failed header validation.');
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        echo $pdfBytes;
        exit;
    } catch (Throwable $e) {
        if (function_exists('logAppError')) {
            logAppError('Acknowledgement PDF generation failed: ' . $e->getMessage());
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(500);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['error' => 'Unable to download your acknowledgement. Please try again.']);
        exit;
    }
}

$isInstitute = $ack && (($ack['app_type'] ?? 'student') === 'institute');
$typeLabel   = $ack ? (string)($ack['type_label'] ?? ($isInstitute ? 'Institute Partner Application' : 'Student Registration Application')) : '';
$statusText  = $ack ? (string)($ack['status_text'] ?? 'Pending Review') : '';
$submittedAt = $ack ? (string)($ack['submitted_at'] ?? date('d M Y, h:i A')) : '';
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <link rel="icon" type="image/jpeg" href="<?= e($publicShell['logoAssetUrl']) ?>" />
    <title>Application Acknowledgement — <?= e($siteName) ?></title>
    <style>
      /* Canonical Official A4 Document Styles (always white, never inherits dark mode) */
      @page {
        size: A4 portrait;
        margin: 12mm 14mm;
      }
      * { box-sizing: border-box; }
      html, body {
        margin: 0;
        padding: 0;
        background: #eef2f6;
        color: #0f172a;
        font-family: Helvetica, Arial, -apple-system, "Segoe UI", sans-serif;
        font-size: 13px;
        line-height: 1.48;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
      }
      body.is-print-mode {
        background: #ffffff;
      }
      .ack-toolbar {
        max-width: 210mm;
        margin: 18px auto 12px;
        padding: 0 12px;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
      }
      .ack-toolbar-btns {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
      }
      .ack-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 40px;
        padding: 0 18px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        border: 1px solid #0B1F3A;
      }
      .ack-btn-primary { background: #0B1F3A; color: #ffffff; }
      .ack-btn-secondary { background: #ffffff; color: #0B1F3A; }
      .ack-print-tip {
        max-width: 210mm;
        margin: 0 auto 12px;
        padding: 0 12px;
        font-size: 11.5px;
        color: #475569;
      }
      .ack-page {
        width: 210mm;
        min-height: 297mm;
        margin: 0 auto 24px;
        background: #ffffff;
        box-shadow: 0 14px 36px rgba(11, 31, 58, 0.14);
        display: flex;
        flex-direction: column;
        position: relative;
      }
      .ack-top-bar { height: 7pt; background: #0B1F3A; width: 100%; }
      .ack-sub-bar { height: 2.5pt; background: #1C5973; width: 100%; }
      .ack-inner {
        padding: 14mm 14mm 12mm;
        flex: 1 1 auto;
        display: flex;
        flex-direction: column;
      }
      .ack-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        padding-bottom: 14px;
        border-bottom: 2px solid #0B1F3A;
      }
      .ack-brand {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        min-width: 0;
      }
      .ack-logo {
        width: 54px;
        height: 54px;
        object-fit: contain;
        flex-shrink: 0;
      }
      .ack-org-name {
        margin: 0;
        font-size: 20px;
        font-weight: 700;
        color: #0B1F3A;
        line-height: 1.2;
      }
      .ack-org-meta {
        margin: 3px 0 0;
        font-size: 11px;
        color: #475569;
      }
      .ack-ref-block {
        text-align: right;
        flex-shrink: 0;
      }
      .ack-ref-label {
        font-size: 9.5px;
        font-weight: 700;
        letter-spacing: 0.08em;
        color: #64748b;
        text-transform: uppercase;
      }
      .ack-ref-value {
        margin-top: 2px;
        font-family: "Courier New", Courier, monospace;
        font-size: 15px;
        font-weight: 700;
        color: #0B1F3A;
      }
      .ack-doc-title {
        margin: 22px 0 3px;
        font-size: 22px;
        font-weight: 700;
        color: #0B1F3A;
        line-height: 1.2;
      }
      .ack-doc-subtitle {
        margin: 0 0 18px;
        font-size: 13.5px;
        font-weight: 500;
        color: #1C5973;
      }
      .ack-status-strip {
        background: #fffbeb;
        border: 1px solid #fde68a;
        border-left: 4px solid #d97706;
        padding: 10px 14px;
        margin-bottom: 22px;
      }
      .ack-status-main {
        font-size: 13.5px;
        font-weight: 700;
        color: #78350f;
        margin: 0;
      }
      .ack-status-note {
        font-size: 11px;
        color: #92400e;
        margin: 2px 0 0;
      }
      .ack-section-heading {
        margin: 0 0 6px;
        font-size: 13px;
        font-weight: 700;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: #0B1F3A;
        padding-bottom: 5px;
        border-bottom: 1.5px solid #0B1F3A;
      }
      .ack-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 24px;
        font-size: 13px;
      }
      .ack-table th,
      .ack-table td {
        padding: 8px 12px;
        border-bottom: 1px solid #e2e8f0;
        vertical-align: top;
        text-align: left;
      }
      .ack-table th {
        width: 38%;
        background: #f8fafc;
        color: #475569;
        font-weight: 600;
        font-size: 12.2px;
      }
      .ack-table td {
        width: 62%;
        color: #0B1F3A;
        font-weight: 600;
        overflow-wrap: anywhere;
      }
      .ack-table td.mono {
        font-family: "Courier New", Courier, monospace;
      }
      .ack-steps {
        margin: 8px 0 24px;
        padding-left: 20px;
        font-size: 12.8px;
        color: #1e293b;
        line-height: 1.65;
      }
      .ack-steps li { margin-bottom: 4px; }
      .ack-track-box {
        background: #f1f5f9;
        border: 1px solid #cbd5e1;
        border-left: 4px solid #0B1F3A;
        padding: 12px 15px;
        margin-top: 8px;
        font-size: 12.5px;
        color: #334155;
      }
      .ack-track-box p { margin: 3px 0; }
      .ack-track-url {
        font-weight: 700;
        color: #1C5973;
        word-break: break-all;
      }
      .ack-track-ref {
        font-family: "Courier New", Courier, monospace;
        font-weight: 700;
        color: #0B1F3A;
      }
      .ack-footer {
        margin-top: auto;
        padding-top: 12px;
        border-top: 1.5px solid #0B1F3A;
        text-align: center;
      }
      .ack-disclaimer {
        margin: 0;
        font-size: 11.8px;
        font-weight: 700;
        color: #0B1F3A;
      }
      .ack-footer-meta {
        margin: 4px 0 0;
        font-size: 10.5px;
        color: #64748b;
      }
      .ack-unauth {
        max-width: 480px;
        margin: 60px auto;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 14px;
        padding: 32px;
        text-align: center;
      }
      @media screen and (max-width: 820px) {
        .ack-page { width: 100%; min-height: auto; box-shadow: none; }
        .ack-inner { padding: 18px 16px; }
        .ack-header { flex-direction: column; }
        .ack-ref-block { text-align: left; }
      }
      @media print {
        html, body { background: #ffffff !important; }
        .ack-no-print { display: none !important; }
        .ack-page {
          width: 100% !important;
          min-height: 270mm !important;
          margin: 0 !important;
          box-shadow: none !important;
        }
        .ack-inner { padding: 6mm 2mm 4mm !important; }
      }
    </style>
  </head>
  <body class="<?= $isPrintMode ? 'is-print-mode' : '' ?>">
    <?php if (!$ack): ?>
      <div class="ack-unauth">
        <img src="<?= e($publicShell['logoAssetUrl']) ?>" alt="<?= e($siteName) ?>" style="width:60px;height:60px;object-fit:contain;margin-bottom:12px;" />
        <h1 style="margin:0 0 8px;font-size:19px;color:#0B1F3A;">Acknowledgement Unavailable</h1>
        <p style="margin:0 0 20px;font-size:13px;color:#475569;">
          For applicant privacy, application acknowledgements are available only during the authorized submission session immediately after submitting your application.
        </p>
        <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
          <a href="<?= e(appUrl('track-application.php')) ?>" class="ack-btn ack-btn-primary">Track Application</a>
          <a href="<?= e(appUrl('')) ?>" class="ack-btn ack-btn-secondary">Back to Home</a>
        </div>
      </div>
    <?php else: ?>
      <?php if (!$isPrintMode): ?>
        <div class="ack-no-print ack-toolbar">
          <a href="<?= e(appUrl('track-application.php')) ?>" class="ack-btn ack-btn-secondary">&larr; Track Application</a>
          <div class="ack-toolbar-btns">
            <a href="<?= e(appUrl('application-acknowledgement.php?download=1')) ?>" download="<?= e($filename) ?>" class="ack-btn ack-btn-primary">Download Acknowledgement</a>
            <button type="button" onclick="window.print()" class="ack-btn ack-btn-secondary">Print Acknowledgement</button>
          </div>
        </div>
        <p class="ack-no-print ack-print-tip">
          Tip: When printing from your browser, disable <strong>Headers and footers</strong> in the print dialog for the cleanest A4 copy.
        </p>
      <?php endif; ?>

      <article class="ack-page">
        <div class="ack-top-bar"></div>
        <div class="ack-sub-bar"></div>

        <div class="ack-inner">
          <!-- 1. Official Header -->
          <header class="ack-header">
            <div class="ack-brand">
              <img src="<?= e($publicShell['logoAssetUrl']) ?>" alt="<?= e($siteName) ?> Logo" class="ack-logo" />
              <div>
                <h1 class="ack-org-name"><?= e($siteName) ?></h1>
                <?php if ($contactEmail !== '' || $contactPhone !== ''): ?>
                  <p class="ack-org-meta">
                    <?= e(implode('  |  ', array_filter([$contactEmail, $contactPhone]))) ?>
                  </p>
                <?php endif; ?>
                <?php if ($contactAddress !== ''): ?>
                  <p class="ack-org-meta"><?= e($contactAddress) ?></p>
                <?php endif; ?>
              </div>
            </div>
            <div class="ack-ref-block">
              <div class="ack-ref-label">Reference Number</div>
              <div class="ack-ref-value"><?= e((string)($ack['reference_no'] ?? '-')) ?></div>
            </div>
          </header>

          <!-- 2. Main Document Title -->
          <h2 class="ack-doc-title">Application Acknowledgement</h2>
          <p class="ack-doc-subtitle"><?= e($typeLabel) ?></p>

          <!-- 3. Status Strip -->
          <div class="ack-status-strip">
            <p class="ack-status-main">Application Received Successfully — <?= e($statusText) ?></p>
            <p class="ack-status-note">Historical status at the time of submission. This does not confirm approval or admission.</p>
          </div>

          <!-- 4. Application Details Label-Value Table -->
          <h3 class="ack-section-heading">Application Details</h3>
          <table class="ack-table">
            <tbody>
              <tr>
                <th>Application Reference Number</th>
                <td class="mono"><?= e((string)($ack['reference_no'] ?? '-')) ?></td>
              </tr>
              <?php if ($isInstitute): ?>
                <?php if (!empty($ack['applicant_name'])): ?>
                  <tr><th>Owner Name</th><td><?= e((string)$ack['applicant_name']) ?></td></tr>
                <?php endif; ?>
                <?php if (!empty($ack['institute_name'])): ?>
                  <tr><th>Institute Name</th><td><?= e((string)$ack['institute_name']) ?></td></tr>
                <?php endif; ?>
                <tr><th>Application Type</th><td><?= e($typeLabel) ?></td></tr>
                <?php if (!empty($ack['submitted_to'])): ?>
                  <tr><th>Submitted To</th><td><?= e((string)$ack['submitted_to']) ?></td></tr>
                <?php endif; ?>
              <?php else: ?>
                <?php if (!empty($ack['applicant_name'])): ?>
                  <tr><th>Applicant Name</th><td><?= e((string)$ack['applicant_name']) ?></td></tr>
                <?php endif; ?>
                <tr><th>Application Type</th><td><?= e($typeLabel) ?></td></tr>
                <?php if (!empty($ack['course_title'])): ?>
                  <tr><th>Selected Course(s)</th><td><?= e((string)$ack['course_title']) ?></td></tr>
                <?php endif; ?>
                <?php if (!empty($ack['submitted_to'])): ?>
                  <tr><th>Submitted To</th><td><?= e((string)$ack['submitted_to']) ?></td></tr>
                <?php endif; ?>
              <?php endif; ?>
              <tr>
                <th>Submission Date and Time</th>
                <td><?= e($submittedAt) ?></td>
              </tr>
              <tr>
                <th>Application Status at Submission</th>
                <td><?= e($statusText) ?></td>
              </tr>
            </tbody>
          </table>

          <!-- 5. What Happens Next -->
          <h3 class="ack-section-heading">What Happens Next</h3>
          <ol class="ack-steps">
            <?php if ($isInstitute): ?>
              <li>Your institute partner application has been received for review.</li>
              <li>The ACESD authorization team will verify your submitted institute details.</li>
              <li>Submitting this form does not automatically approve an institute or issue a Centre Code.</li>
              <li>Use your Application Reference Number to track your application status anytime.</li>
            <?php else: ?>
              <li>Your application has been received for review.</li>
              <li>The concerned ACESD administrator or authorized institute will review your application.</li>
              <li>Your Student Registration Number will be assigned after successful approval.</li>
              <li>Use your Application Reference Number to track your application status.</li>
            <?php endif; ?>
          </ol>

          <!-- 6. Track Your Application -->
          <h3 class="ack-section-heading">Track Your Application</h3>
          <div class="ack-track-box">
            <p><strong>Official Tracking URL:</strong> <span class="ack-track-url"><?= e($trackingUrl) ?></span></p>
            <p><strong>Application Reference Number:</strong> <span class="ack-track-ref"><?= e((string)($ack['reference_no'] ?? '-')) ?></span></p>
            <p>Open the tracking page and enter your reference number manually to check live status.</p>
          </div>

          <!-- 7. Official Footer -->
          <footer class="ack-footer">
            <p class="ack-disclaimer">This is an application acknowledgement, not a certificate or proof of admission.</p>
            <p class="ack-footer-meta">
              <?= e(implode('  |  ', array_filter(['System-generated acknowledgement — ' . $siteName, $contactEmail, $contactPhone]))) ?>
            </p>
          </footer>
        </div>
      </article>
    <?php endif; ?>
  </body>
</html>
