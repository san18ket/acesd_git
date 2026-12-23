<?php
declare(strict_types=1);

$requiredPermission = 'students_view';
require_once __DIR__ . '/../includes/auth_check.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$adminId     = (int)($_SESSION['admin_id'] ?? 0);
$canManage   = userCanAccess('certificate_manage') || userCanAccess('certificate_requests_manage') || userCanAccess('students_certify');

$certCode    = trim((string)($_GET['id'] ?? $_GET['certificate_id'] ?? $_POST['certificate_code'] ?? ''));
$certDbIdGet = (int)($_GET['cert_id'] ?? $_POST['cert_db_id'] ?? 0);
$studentId   = (int)($_GET['student_id'] ?? 0);

$cert = getCertificateDataForView($certCode, $studentId, $certDbIdGet);
if (!$cert && $certDbIdGet <= 0 && $certCode !== '' && ctype_digit($certCode)) {
    $cert = getCertificateDataForView('', $studentId, (int)$certCode);
}
if (!$cert) {
    http_response_code(404);
    exit('Certificate record not found.');
}

$certDbId = (int)$cert['id'];
$certCode = (string)$cert['certificate_id'];
$selfUrl  = 'view.php?id=' . urlencode($certCode);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('cert_view_err', 'Security token invalid or expired. Please try again.');
    } else {
        $act = trim((string)($_POST['action'] ?? ''));
        if ($act === 'confirm_preview_review') {
            $res = confirmCertificatePreviewReview($certDbId, $adminId, trim((string)($_POST['notes'] ?? '')));
            flashSet(!empty($res['success']) ? 'cert_view_ok' : 'cert_view_err', (string)($res['message'] ?? 'Updated.'));
        } elseif ($act === 'share_with_institute') {
            $res = shareCertificateWithInstitute($certDbId, $adminId, trim((string)($_POST['notes'] ?? '')));
            flashSet(!empty($res['success']) ? 'cert_view_ok' : 'cert_view_err', (string)($res['message'] ?? 'Updated.'));
        } elseif ($act === 'revoke_certificate') {
            $reason = trim((string)($_POST['revocation_reason'] ?? ''));
            if ($reason === '') {
                flashSet('cert_view_err', 'Please provide a revocation reason.');
            } else {
                $ok = revokeCertificateByCode($certCode, $adminId, $reason);
                flashSet($ok ? 'cert_view_ok' : 'cert_view_err', $ok ? "Certificate {$certCode} has been revoked." : 'Unable to revoke certificate.');
            }
        }
    }
    header('Location: ' . $selfUrl);
    exit;
}

// Re-fetch fresh view data
$cert          = getCertificateDataForView($certCode, 0, $certDbId) ?: $cert;
$resolved      = resolveOfficialCertificateForRender($cert);
$renderData    = $resolved['render_data'];
$hasSignature = !empty($resolved['template_settings']['signature_enabled'])
    && !empty($resolved['template_settings']['signature_asset'])
    && resolveCertificateAssetDataUri((string)$resolved['template_settings']['signature_asset'], 'signature') !== '';
$artworkHtml   = renderCertificateArtworkHtml($resolved['template_settings'], $renderData, [
    'include_signature' => $hasSignature,
]);
$iframeDocHtml = renderIsolatedCertificateDocument($artworkHtml, [
    'title'            => 'Preview — ' . $certCode,
    'auto_print'       => false,
    'for_print'        => true,
    'embed_font'       => true,
    'no_stage_padding' => false,
]);

$isValid        = strtolower((string)($cert['status'] ?? '')) === 'valid';
$isReviewed     = (int)($cert['preview_reviewed'] ?? 0) === 1;
$isShared       = (int)($cert['shared_with_institute'] ?? 0) === 1;
$centreId       = (int)($cert['resolved_centre_id'] ?? 0);
$hasInstitute   = ($centreId > 0 && !empty($cert['centre_name']));
$sharingHistory = getCertificateSharingHistory($certDbId);

$payLabel = !empty($cert['fee_waived'])
    ? 'Fee Waived'
    : (!empty($cert['req_payment_status']) ? ucwords(str_replace('_', ' ', (string)$cert['req_payment_status'])) : 'Direct / Settled');

$flashOk  = flashGet('cert_view_ok');
$flashErr = flashGet('cert_view_err');
$csrf     = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Certificate Preview <?= e($certCode) ?> — ACESD Admin</title>
    <style>
        .cv-iframe { width:100%; height:820px; border:0; border-radius:14px; background:#e5e5e5; display:block; }
        @media (max-width: 991.98px) { .cv-iframe { height: clamp(420px, 134vw, 760px); } }
    </style>
</head>
<body>
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="overlay" id="overlay"></div>

<div class="main-content" id="mainContent">
    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <div class="bookings-page-view">
        <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><i class="fas fa-check-circle mr-1"></i> <?= e($flashOk) ?></div><?php endif; ?>
        <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><i class="fas fa-exclamation-triangle mr-1"></i> <?= e($flashErr) ?></div><?php endif; ?>

        <div class="vapp-pms-wrap">
            <!-- Compact Header Banner -->
            <div class="client-header">
                <div class="header-content">
                    <div class="header-with-actions">
                        <div class="header-title-section">
                            <div class="client-title-row">
                                <h1 class="client-title"><?= e($renderData['student_name'] ?: $cert['full_name']) ?></h1>
                                <span class="header-status-pill <?= $isValid ? 'is-success' : 'is-danger' ?>"><?= $isValid ? 'Valid Certificate' : 'Revoked' ?></span>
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
                            <?php if ($isValid): ?>
                                <a href="print.php?id=<?= urlencode($certCode) ?>&amp;sig=<?= $hasSignature ? '1' : '0' ?>" data-sig-print-link target="_blank" class="vapp-btn-action is-approve">
                                    <i class="fa-solid fa-print"></i>
                                    <span>Print A4</span>
                                </a>
                            <?php endif; ?>
                            <?php
                            $viewVerifyTok = (string)($renderData['verification_token'] ?? $cert['verification_token'] ?? '');
                            $viewVerifyHref = ($viewVerifyTok !== '' && isValidVerificationTokenFormat($viewVerifyTok))
                                ? buildCertificateVerificationUrl($viewVerifyTok, true)
                                : appUrl('verify-certificate.php?id=' . urlencode($certCode));
                            ?>
                            <a href="<?= e($viewVerifyHref) ?>" target="_blank" class="vapp-btn-action">
                                <i class="fa-solid fa-shield-halved"></i>
                                <span>Public Verification</span>
                            </a>
                            <a href="<?= ($isReviewed || ($_GET['from'] ?? '') === 'index') ? 'index.php' : 'requests.php' ?>" class="vapp-btn-action">
                                <i class="fa-solid fa-arrow-left"></i>
                                <span>Back</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

        <?php if (!$isValid): ?>
            <div class="rounded-2xl border border-rose-300 bg-rose-50 px-4 py-3 mb-4 text-xs text-rose-900 font-semibold">
                <i class="fas fa-ban mr-1.5"></i>
                <strong>REVOKED CERTIFICATE:</strong> This certificate was revoked<?= !empty($cert['revoked_at']) ? ' on ' . e((string)$cert['revoked_at']) : '' ?><?= !empty($cert['revocation_reason']) ? ' (' . e((string)$cert['revocation_reason']) . ')' : '' ?>. Official printing and institute access are blocked.
            </div>
        <?php endif; ?>

        <?= function_exists('renderLocalQrHostWarningBanner') ? renderLocalQrHostWarningBanner() : '' ?>

        <?php if (!empty($resolved['is_legacy_fallback'])): ?>
            <div class="rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 mb-4 text-xs text-amber-900">
                <i class="fas fa-info-circle mr-1.5"></i>
                <strong>Legacy Historical Certificate:</strong> Issued prior to immutable template snapshots; rendered safely using the original preserved ACESD design without altering database records.
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
            <!-- Left Summary & Actions Panel -->
            <div class="xl:col-span-4 space-y-4">
                <div class="info-card">
                    <div class="card-header-modern">
                        <div class="card-title-section">
                            <div class="card-icon-modern client"><i class="fa-solid fa-certificate"></i></div>
                            <h3 class="card-title-modern">Credential Summary</h3>
                        </div>
                        <div class="card-badge"><?= $isValid ? 'Valid' : 'Revoked' ?></div>
                    </div>
                    <div class="card-body-modern space-y-3">
                    <dl class="text-xs space-y-2 mb-0">
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><dt class="text-slate-500">Certificate ID</dt><dd class="font-mono font-bold text-slate-900 mb-0"><?= e($certCode) ?></dd></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><dt class="text-slate-500">Student Name</dt><dd class="font-semibold text-slate-900 text-right mb-0"><?= e($renderData['student_name']) ?></dd></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><dt class="text-slate-500">Institute</dt><dd class="font-semibold text-slate-800 text-right mb-0"><?= $hasInstitute ? e((string)$cert['centre_name']) : '<span class="text-slate-400">Direct / Self-Registered</span>' ?></dd></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><dt class="text-slate-500">Course Name</dt><dd class="font-semibold text-slate-900 text-right mb-0"><?= e($renderData['course_name']) ?></dd></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><dt class="text-slate-500">Registration No.</dt><dd class="font-mono font-bold text-slate-900 mb-0"><?= e($renderData['registration_no'] ?: '—') ?></dd></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><dt class="text-slate-500">Enrollment No.</dt><dd class="font-mono font-bold text-slate-900 mb-0"><?= e($renderData['enrollment_no'] ?: '—') ?></dd></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><dt class="text-slate-500">Approved Grade</dt><dd class="font-bold text-slate-900 mb-0"><?= e($renderData['grade'] ?: '—') ?></dd></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><dt class="text-slate-500">Issue Date</dt><dd class="font-semibold text-slate-900 mb-0"><?= e($renderData['issue_date'] ? date('d M Y', strtotime((string)$renderData['issue_date'])) : '—') ?></dd></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><dt class="text-slate-500">Payment Status</dt><dd class="font-semibold text-emerald-700 mb-0"><?= e($payLabel) ?></dd></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5"><dt class="text-slate-500">Template Snapshot</dt><dd class="font-mono text-slate-700 mb-0">v<?= (int)($resolved['version_no'] ?? 1) ?><?= !empty($resolved['is_snapshot']) ? ' (Locked)' : '' ?></dd></div>
                        <div class="flex justify-between gap-2 border-b border-dashed border-slate-200 pb-1.5">
                            <dt class="text-slate-500">Preview Review</dt>
                            <dd class="mb-0">
                                <?php if ($isReviewed): ?>
                                    <span class="badge bg-emerald-100 text-emerald-800"><i class="fas fa-check mr-1"></i>Reviewed</span>
                                <?php else: ?>
                                    <span class="badge bg-amber-100 text-amber-800">Pending Review</span>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-slate-500">Institute Sharing</dt>
                            <dd class="mb-0">
                                <?php if (!$hasInstitute): ?>
                                    <span class="text-slate-400">N/A (Self Student)</span>
                                <?php elseif ($isShared): ?>
                                    <span class="badge bg-emerald-100 text-emerald-800"><i class="fas fa-paper-plane mr-1"></i>Shared</span>
                                <?php else: ?>
                                    <span class="badge bg-slate-100 text-slate-700">Not Shared Yet</span>
                                <?php endif; ?>
                            </dd>
                        </div>
                    </dl>

                    <!-- Workflow Action Controls -->
                    <?php if ($canManage): ?>
                    <div class="pt-3 border-t border-slate-100 space-y-2">
                        <?php if ($isValid && !$isReviewed): ?>
                            <form method="POST" class="m-0">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                <input type="hidden" name="action" value="confirm_preview_review">
                                <input type="hidden" name="cert_db_id" value="<?= $certDbId ?>">
                                <button type="submit" class="btn btn-sm btn-primary w-full font-semibold" style="background:#002d54;border-color:#002d54;">
                                    <i class="fas fa-clipboard-check mr-1.5"></i> Confirm Preview Review
                                </button>
                            </form>
                            <p class="text-[11px] text-slate-500 mb-0">Inspect the A4 certificate artwork carefully, then confirm preview review before sending digitally to the institute.</p>
                        <?php endif; ?>

                        <?php if ($isValid && $hasInstitute): ?>
                            <?php if ($isReviewed && !$isShared): ?>
                                <button type="button" class="btn btn-sm btn-success w-full font-semibold" data-bs-toggle="modal" data-bs-target="#confirmShareViewModal">
                                    <i class="fas fa-paper-plane mr-1.5"></i> Send Certificate to Institute
                                </button>
                            <?php elseif (!$isReviewed): ?>
                                <button type="button" disabled class="btn btn-sm btn-outline-secondary w-full opacity-60 cursor-not-allowed">
                                    <i class="fas fa-paper-plane mr-1.5"></i> Send to Institute (Confirm Review First)
                                </button>
                            <?php elseif ($isShared): ?>
                                <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-2.5 text-[11px] text-emerald-900">
                                    <i class="fas fa-check-circle mr-1"></i> Shared with <strong><?= e((string)$cert['centre_name']) ?></strong><?= !empty($cert['shared_at']) ? ' on ' . e(date('d M Y, h:i A', strtotime((string)$cert['shared_at']))) : '' ?>.
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if ($isValid): ?>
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
                                            ? 'Applies only to this print. Uncheck to print with a blank line for manual signing.'
                                            : 'No director signature is configured for this certificate template.' ?>
                                    </span>
                                </span>
                            </label>
                            <a href="print.php?id=<?= urlencode($certCode) ?>&amp;sig=<?= $hasSignature ? '1' : '0' ?>" data-sig-print-link target="_blank" class="btn btn-sm btn-outline-primary w-full font-semibold">
                                <i class="fas fa-print mr-1.5"></i> Print Official A4 Certificate
                            </a>
                            <button type="button" class="btn btn-sm btn-outline-danger w-full" data-bs-toggle="modal" data-bs-target="#revokeCertViewModal">
                                <i class="fas fa-ban mr-1.5"></i> Revoke Certificate
                            </button>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    </div>
                </div>

                <!-- Sharing & Review History Card -->
                <div class="info-card">
                    <div class="card-header-modern">
                        <div class="card-title-section">
                            <div class="card-icon-modern projects"><i class="fa-solid fa-clock-rotate-left"></i></div>
                            <h3 class="card-title-modern">Review &amp; Sharing History</h3>
                        </div>
                        <div class="card-badge"><?= count($sharingHistory) ?></div>
                    </div>
                    <div class="card-body-modern">
                    <?php if (empty($sharingHistory)): ?>
                        <div class="text-xs text-slate-500 py-2">No review or digital sharing actions recorded yet.</div>
                    <?php else: ?>
                        <div class="space-y-2 max-h-60 overflow-y-auto text-xs">
                            <?php foreach ($sharingHistory as $sh): ?>
                                <div class="rounded-xl border border-slate-200 bg-slate-50 p-2.5">
                                    <div class="flex justify-between font-bold text-slate-800">
                                        <span><?= e(ucwords(str_replace('_', ' ', (string)$sh['action']))) ?></span>
                                        <span class="text-[11px] font-normal text-slate-500"><?= e((string)$sh['created_at']) ?></span>
                                    </div>
                                    <div class="text-slate-600 mt-0.5"><?= e((string)$sh['notes']) ?></div>
                                    <div class="text-[11px] text-slate-400 mt-0.5">By <?= e((string)($sh['admin_name'] ?: 'System')) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Isolated Official A4 Certificate Preview -->
            <div class="xl:col-span-8 info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern creds"><i class="fa-solid fa-award"></i></div>
                        <h3 class="card-title-modern">Approved A4 Certificate Preview (Isolated Canvas)</h3>
                    </div>
                    <div class="card-badge">210 mm &times; 297 mm Portrait</div>
                </div>
                <div class="card-body-modern p-3">
                    <iframe id="certPreviewIframe" class="cv-iframe" srcdoc="<?= e($iframeDocHtml) ?>" title="Official Certificate <?= e($certCode) ?>"></iframe>
                    <p class="text-[11px] text-slate-500 mt-2 mb-0">
                        <i class="fas fa-info-circle mr-1"></i>
                        For exact 2mm margins on A4 output in your browser print dialog, set Paper: <strong>A4 (not Letter)</strong>, Orientation: <strong>Portrait</strong>, Margins: <strong>None</strong>, Scale: <strong>100%</strong>, disable <strong>Headers and footers</strong>, and enable <strong>Background graphics</strong>. Standard office printers may impose tiny non-printable physical margins.
                    </p>
                </div>
            </div>
        </div>
        </div><!-- /.vapp-pms-wrap -->
    </div>

    <?php if ($canManage && $isValid && $hasInstitute && $isReviewed && !$isShared): ?>
    <!-- Send to Institute Confirmation Modal -->
    <div class="modal fade" id="confirmShareViewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content rounded-4 border-0 shadow-lg">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="share_with_institute">
                <input type="hidden" name="cert_db_id" value="<?= $certDbId ?>">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-slate-900"><i class="fas fa-paper-plane text-sky-700 mr-2"></i>Send Certificate to Institute</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-2.5 text-xs">
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 space-y-1.5">
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Student Name</span><strong><?= e($renderData['student_name']) ?></strong></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Institute Name</span><strong><?= e((string)$cert['centre_name']) ?></strong></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Course Name</span><strong><?= e($renderData['course_name']) ?></strong></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Certificate ID</span><strong class="font-mono text-emerald-700"><?= e($certCode) ?></strong></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Registration No.</span><strong class="font-mono"><?= e($renderData['registration_no'] ?: '—') ?></strong></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Enrollment No.</span><strong class="font-mono"><?= e($renderData['enrollment_no'] ?: '—') ?></strong></div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-sky-50 border border-sky-200 text-sky-900">
                        This will securely share the digital certificate only with <strong><?= e((string)$cert['centre_name']) ?></strong> and notify their portal.
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary font-semibold" style="background:#0B1F3A;border-color:#0B1F3A;">
                        <i class="fas fa-paper-plane mr-1"></i> Confirm &amp; Send
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($canManage && $isValid): ?>
    <!-- Revoke Certificate Modal -->
    <div class="modal fade" id="revokeCertViewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content rounded-4 border-0 shadow-lg">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="revoke_certificate">
                <input type="hidden" name="certificate_code" value="<?= e($certCode) ?>">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-rose-800"><i class="fas fa-ban mr-2"></i>Revoke Certificate (<?= e($certCode) ?>)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-2.5 text-xs">
                    <p class="text-slate-600 mb-0">Revoking blocks future official printing and institute access immediately and marks public QR verification as <strong>Revoked</strong>.</p>
                    <div>
                        <label class="form-label font-bold text-slate-700">Revocation Reason *</label>
                        <textarea name="revocation_reason" rows="3" required maxlength="500" class="form-control form-control-sm" placeholder="Enter reason for revocation..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-danger font-semibold">Confirm Revocation</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <script>
    (function() {
        const cb = document.getElementById('printWithSigToggle');
        const iframe = document.getElementById('certPreviewIframe');
        const links = document.querySelectorAll('[data-sig-print-link]');
        const basePrint = <?= json_encode('print.php?id=' . urlencode($certCode)) ?>;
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
</div>
</body>
</html>
