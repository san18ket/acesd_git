<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$rawId    = trim((string)($_GET['id'] ?? $_GET['certificate_id'] ?? ''));
$certDbId = ctype_digit($rawId) ? (int)$rawId : (int)($_GET['cert_id'] ?? 0);
$certCode = (!ctype_digit($rawId) && $rawId !== '') ? $rawId : '';

$cert = ($certCode !== '' || $certDbId > 0) ? getCertificateDataForView($certCode, 0, $certDbId) : null;

$denyAccess = static function (string $title, string $message, int $httpCode = 403): never {
    http_response_code($httpCode);
    $backHref = instituteUrl('students/completed.php');
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <?php include __DIR__ . '/../includes/head.php'; ?>
        <title><?= e($title) ?> — Institute Portal</title>
    </head>
    <body class="bg-slate-100 p-6">
        <div class="max-w-lg mx-auto mt-10 glass-card text-center space-y-4">
            <div class="mx-auto size-12 rounded-2xl bg-rose-100 text-rose-800 flex items-center justify-center">
                <i class="fas fa-lock text-lg"></i>
            </div>
            <h4 class="font-bold text-slate-900 mb-0"><?= e($title) ?></h4>
            <p class="text-xs text-slate-600 mb-0"><?= e($message) ?></p>
            <div class="flex flex-wrap justify-center gap-2 pt-2">
                <a href="<?= e($backHref) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">Back to Student Records</a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
};

if (!$cert) {
    $denyAccess('Certificate Not Found', 'The requested official certificate record does not exist.', 404);
}

$ownerCentreId  = (int)($cert['resolved_centre_id'] ?? 0);
$sharedCentreId = (int)($cert['shared_centre_id'] ?? 0);
$isShared       = (int)($cert['shared_with_institute'] ?? 0) === 1;
$isValid        = strtolower((string)($cert['status'] ?? '')) === 'valid';

if ($ownerCentreId !== INSTITUTE_CENTRE_ID || $sharedCentreId !== INSTITUTE_CENTRE_ID || !$isShared) {
    $denyAccess('Access Restricted', 'This certificate has not been shared with your Authorized Training Institute.');
}

if (!$isValid) {
    $denyAccess('Certificate Revoked', 'This certificate has been revoked by ACESD administration and is no longer available for preview or printing.');
}

$certCode   = (string)$cert['certificate_id'];
$resolved   = resolveOfficialCertificateForRender($cert);
$renderData = $resolved['render_data'];
$hasSignature = !empty($resolved['template_settings']['signature_enabled'])
    && !empty($resolved['template_settings']['signature_asset'])
    && resolveCertificateAssetDataUri((string)$resolved['template_settings']['signature_asset'], 'signature') !== '';
$artwork    = renderCertificateArtworkHtml($resolved['template_settings'], $renderData, [
    'include_signature' => $hasSignature,
]);
$iframeDoc  = renderIsolatedCertificateDocument($artwork, [
    'title'            => 'Official Certificate — ' . $certCode,
    'auto_print'       => false,
    'for_print'        => true,
    'embed_font'       => true,
    'no_stage_padding' => false,
]);
$printUrl   = instituteUrl('certificates/print.php?id=' . urlencode($certCode) . '&sig=' . ($hasSignature ? '1' : '0'));
$certTok    = (string)($renderData['verification_token'] ?? $cert['verification_token'] ?? '');
$verifyUrl  = ($certTok !== '' && isValidVerificationTokenFormat($certTok))
    ? buildCertificateVerificationUrl($certTok, true)
    : appUrl('verify-certificate.php?id=' . urlencode($certCode));
$backUrl    = instituteUrl('students/view.php?id=' . (int)$cert['student_id']);
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Certificate <?= e($certCode) ?> — Institute Portal</title>
    <style>
        .icv-iframe { width:100%; height:820px; border:0; border-radius:14px; background:#e5e5e5; display:block; }
        @media (max-width: 991.98px) { .icv-iframe { height: clamp(420px, 134vw, 760px); } }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="vapp-pms-wrap">
        <!-- Compact Header Banner -->
        <div class="client-header">
            <div class="header-content">
                <div class="header-with-actions">
                    <div class="header-title-section">
                        <div class="client-title-row">
                            <h1 class="client-title"><?= e($renderData['student_name'] ?: $cert['full_name']) ?></h1>
                            <span class="header-status-pill is-success">Verified &amp; Shared</span>
                        </div>
                        <div class="client-meta">
                            <span class="client-meta-item">
                                <i class="fa-solid fa-certificate"></i>
                                <span><?= e($certCode) ?></span>
                            </span>
                            <span class="client-meta-item">
                                <i class="fa-solid fa-book-open"></i>
                                <span><?= e($renderData['course_name'] ?: $cert['course_name']) ?></span>
                            </span>
                            <?php if (!empty($renderData['enrollment_no'])): ?>
                            <span class="client-meta-item">
                                <i class="fa-solid fa-id-card"></i>
                                <span><?= e($renderData['enrollment_no']) ?></span>
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="action-buttons">
                        <a href="<?= e($printUrl) ?>" data-sig-print-link target="_blank" class="vapp-btn-action is-approve">
                            <i class="fa-solid fa-print"></i>
                            <span>Print A4</span>
                        </a>
                        <a href="<?= e($verifyUrl) ?>" target="_blank" class="vapp-btn-action">
                            <i class="fa-solid fa-shield-halved"></i>
                            <span>Public Verification</span>
                        </a>
                        <a href="<?= e($backUrl) ?>" class="vapp-btn-action">
                            <i class="fa-solid fa-arrow-left"></i>
                            <span>Back</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <?= function_exists('renderLocalQrHostWarningBanner') ? renderLocalQrHostWarningBanner() : '' ?>

        <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
            <div class="xl:col-span-4 space-y-4">
                <div class="info-card">
                    <div class="card-header-modern">
                        <div class="card-title-section">
                            <div class="card-icon-modern client"><i class="fa-solid fa-certificate"></i></div>
                            <h3 class="card-title-modern">Credential Details</h3>
                        </div>
                        <div class="card-badge">Shared</div>
                    </div>
                    <div class="card-body-modern space-y-2.5 text-xs">
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><span class="text-slate-500">Certificate ID</span><strong class="font-mono text-slate-900"><?= e($certCode) ?></strong></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><span class="text-slate-500">Student Name</span><strong class="text-right text-slate-900"><?= e($renderData['student_name']) ?></strong></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><span class="text-slate-500">Course</span><strong class="text-right text-slate-900"><?= e($renderData['course_name']) ?></strong></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><span class="text-slate-500">Registration No.</span><strong class="font-mono text-slate-900"><?= e($renderData['registration_no'] ?: '—') ?></strong></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><span class="text-slate-500">Enrollment No.</span><strong class="font-mono text-slate-900"><?= e($renderData['enrollment_no'] ?: '—') ?></strong></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><span class="text-slate-500">Grade</span><strong class="text-slate-900"><?= e($renderData['grade'] ?: '—') ?></strong></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><span class="text-slate-500">Issue Date</span><strong class="text-slate-900"><?= e($renderData['issue_date'] ? date('d M Y', strtotime((string)$renderData['issue_date'])) : '—') ?></strong></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Shared On</span><strong class="text-emerald-700"><?= !empty($cert['shared_at']) ? e(date('d M Y, h:i A', strtotime((string)$cert['shared_at']))) : 'Shared' ?></strong></div>

                        <div class="pt-3 border-t border-slate-100 space-y-2">
                            <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-xs <?= $hasSignature ? 'cursor-pointer' : 'opacity-75' ?>">
                                <input
                                    type="checkbox"
                                    id="printWithSigToggle"
                                    class="mt-0.5 size-4 rounded border-slate-300 accent-[#0B1F3A]"
                                    <?= $hasSignature ? 'checked' : 'disabled' ?>
                                />
                                <span class="min-w-0">
                                    <span class="block font-bold text-[#0B1F3A]">Print with Director Signature</span>
                                    <span class="block text-[11px] text-slate-500 mt-0.5">
                                        <?= $hasSignature
                                            ? 'Applies only to this print. Uncheck to leave the signature line blank for manual signing.'
                                            : 'No director signature is configured for this certificate.' ?>
                                    </span>
                                </span>
                            </label>
                            <a href="<?= e($printUrl) ?>" data-sig-print-link target="_blank" class="btn btn-sm btn-primary w-full font-semibold" style="background:#002d54;border-color:#002d54;">
                                <i class="fas fa-print mr-1.5"></i> Print Official Certificate (A4)
                            </a>
                            <a href="<?= e($verifyUrl) ?>" target="_blank" class="btn btn-sm btn-outline-success w-full">
                                <i class="fas fa-shield-check mr-1.5"></i> Open Public Verification
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="xl:col-span-8 info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern creds"><i class="fa-solid fa-award"></i></div>
                        <h3 class="card-title-modern">Official A4 Certificate Preview</h3>
                    </div>
                    <div class="card-badge">210 mm &times; 297 mm Portrait</div>
                </div>
                <div class="card-body-modern p-3">
                    <iframe id="certPreviewIframe" class="icv-iframe" srcdoc="<?= e($iframeDoc) ?>" title="Official Certificate <?= e($certCode) ?>"></iframe>
                    <p class="text-[11px] text-slate-500 mt-2 mb-0">
                        <i class="fas fa-info-circle mr-1"></i>
                        When printing, select Paper Size: <strong>A4 (not Letter)</strong>, Orientation: <strong>Portrait</strong>, Margins: <strong>None</strong>, Scale: <strong>100%</strong>, disable <strong>Headers and footers</strong>, and enable <strong>Background graphics</strong>.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        const cb = document.getElementById('printWithSigToggle');
        const iframe = document.getElementById('certPreviewIframe');
        const links = document.querySelectorAll('[data-sig-print-link]');
        const basePrint = <?= json_encode(instituteUrl('certificates/print.php?id=' . urlencode($certCode))) ?>;
        const syncSig = () => {
            const on = !!(cb && cb.checked && !cb.disabled);
            links.forEach((a) => {
                a.setAttribute('href', `${basePrint}&sig=${on ? '1' : '0'}`);
            });
            try {
                const sigImg = iframe?.contentDocument?.getElementById('director-signature-img');
                if (sigImg) sigImg.style.display = on ? '' : 'none';
            } catch {}
        };
        cb?.addEventListener('change', syncSig);
        iframe?.addEventListener('load', syncSig);
    })();
    </script>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
