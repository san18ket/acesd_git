<?php
declare(strict_types=1);

$requiredPermission = 'certificate_requests_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$reqId   = max(0, (int)($_GET['request_id'] ?? $_GET['id'] ?? $_POST['request_id'] ?? 0));
$adminId = (int)($_SESSION['admin_id'] ?? 0);

$row = $reqId > 0 ? getCertificateRequestById($reqId, null) : null;
if (!$row) {
    flashSet('cert_req_err', 'Certificate request not found.');
    header('Location: requests.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('cert_gen_err', 'Security token invalid or expired.');
    } else {
        $action = trim((string)($_POST['action'] ?? ''));
        if ($action === 'issue' || $action === 'generate_numbers') {
            $res = reviewCertificateRequest($reqId, $action, $adminId, $_POST);
            flashSet(!empty($res['success']) ? 'cert_gen_ok' : 'cert_gen_err', (string)($res['message'] ?? 'Updated.'));
        } else {
            flashSet('cert_gen_err', 'Unsupported action.');
        }
    }
    header('Location: generate.php?request_id=' . $reqId);
    exit;
}

// Re-fetch authoritative records
$row     = getCertificateRequestById($reqId, null);
$elig    = $row['eligibility'] ?? evaluateCertificateRequestEligibility($reqId);
$st      = (string)$row['status'];
$stMeta  = getCertificateRequestStatusMeta($st);
$payMeta = getCertificatePaymentStatusMeta((string)$elig['effective_payment_status']);
$csrf    = ensureCsrfToken();

$canIssue  = !empty($elig['can_issue']);
$isIssued  = ($st === 'issued' && !empty($row['official_cert_code']));
$certCode  = trim((string)($row['official_cert_code'] ?? ''));
$certDbId  = (int)($row['official_cert_db_id'] ?? $row['certificate_id'] ?? 0);
$regNo     = trim((string)($row['generated_registration_no'] ?? $row['sc_reg_no'] ?? $row['stu_reg_no'] ?? ''));
$enrNo     = trim((string)($row['generated_enrollment_no'] ?? $row['sc_enr_no'] ?? $row['stu_enr_no'] ?? ''));

$pubTpl    = getPublishedCertificateTemplate();
$tplVer    = (int)($pubTpl['version_number'] ?? 1);
$tplLabel  = trim((string)($pubTpl['version_label'] ?? ('v' . $tplVer)));
$tplSettings = is_array($pubTpl['settings'] ?? null) ? $pubTpl['settings'] : ($pubTpl['settings_json'] ?? []);
if (is_string($tplSettings)) {
    $tplSettings = json_decode($tplSettings, true) ?: [];
}

// Build isolated live certificate preview (official snapshot if already issued, else pre-issuance published template preview)
if ($isIssued && $certDbId > 0) {
    $certFull      = getCertificateDataForView($certCode, 0, $certDbId) ?: [];
    $resolved      = resolveOfficialCertificateForRender($certFull);
    $renderData    = $resolved['render_data'];
    $hasSignature  = !empty($resolved['template_settings']['signature_enabled'])
        && !empty($resolved['template_settings']['signature_asset'])
        && resolveCertificateAssetDataUri((string)$resolved['template_settings']['signature_asset'], 'signature') !== '';
    $artworkHtml   = renderCertificateArtworkHtml($resolved['template_settings'], $renderData, ['include_signature' => $hasSignature]);
    $tplVerDisplay = 'v' . (int)($resolved['version_no'] ?? $tplVer) . (!empty($resolved['is_snapshot']) ? ' (Snapshot Locked)' : '');
} else {
    $previewSource = [
        'certificate_id'  => 'PREVIEW-' . (string)$row['request_no'],
        'student_name'    => (string)$row['student_name'],
        'registration_no' => $regNo !== '' ? $regNo : 'PENDING',
        'enrollment_no'   => $enrNo !== '' ? $enrNo : 'PENDING',
        'course_name'     => (string)$row['course_name'],
        'course_code'     => (string)($row['course_code'] ?? ''),
        'grade'           => (string)($row['grade'] ?? ''),
        'issue_date'      => date('Y-m-d'),
        'centre_name'     => (string)$row['centre_name'],
    ];
    $hasSignature  = !empty($tplSettings['signature_enabled'])
        && !empty($tplSettings['signature_asset'])
        && resolveCertificateAssetDataUri((string)$tplSettings['signature_asset'], 'signature') !== '';
    $renderData    = buildCertificateRenderData($previewSource, $tplSettings);
    $artworkHtml   = renderCertificateArtworkHtml($tplSettings, $renderData, ['include_signature' => $hasSignature]);
    $tplVerDisplay = 'v' . $tplVer . ' (' . ($tplLabel !== '' ? $tplLabel : 'Published') . ')';
}

$iframeDocHtml = renderIsolatedCertificateDocument($artworkHtml, [
    'title'            => $isIssued ? ('Certificate ' . $certCode) : ('Draft Certificate — ' . $row['request_no']),
    'auto_print'       => false,
    'for_print'        => true,
    'embed_font'       => true,
    'no_stage_padding' => false,
]);

$certTok = trim((string)($renderData['verification_token'] ?? $row['official_verification_token'] ?? ''));
$verifyUrl = ($certTok !== '' && isValidVerificationTokenFormat($certTok))
    ? buildCertificateVerificationUrl($certTok, true)
    : ($certCode !== '' ? appUrl('verify-certificate.php?id=' . rawurlencode($certCode)) : '');

$photo    = !empty($row['student_photo']) ? resolveUploadUrl('students', (string)$row['student_photo']) : '';
$initials = strtoupper(mb_substr((string)($row['student_name'] ?? 'S'), 0, 1));

$heroPillCls = match (true) {
    $isIssued  => 'is-success',
    $canIssue  => 'is-success',
    default    => 'is-warning',
};
$heroPillTxt = match (true) {
    $isIssued  => 'Official Certificate Issued',
    $canIssue  => 'Ready to Generate',
    default    => $stMeta['label'],
};

$flashOk  = flashGet('cert_gen_ok');
$flashErr = flashGet('cert_gen_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Generate Certificate <?= e($row['request_no']) ?> — ACESD Admin</title>
    <style>
        .cg-kpi-strip {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }
        @media (max-width: 991px) {
            .cg-kpi-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        }
        @media (max-width: 360px) {
            .cg-kpi-strip { grid-template-columns: 1fr; }
        }
        .cg-kpi-tile {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 15px 17px;
            box-shadow: 0 2px 10px -2px rgba(0, 45, 84, 0.06);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .cg-kpi-tile.is-navy { border-left: 4px solid #002d54; }
        .cg-kpi-tile.is-emerald { border-left: 4px solid #059669; }
        .cg-kpi-tile.is-amber { border-left: 4px solid #d97706; }
        .cg-kpi-tile.is-sky { border-left: 4px solid #0284c7; }
        .cg-kpi-ico {
            width: 40px;
            height: 40px;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
        }
        .cg-kpi-tile.is-navy .cg-kpi-ico { background: #f0f5fa; color: #002d54; }
        .cg-kpi-tile.is-emerald .cg-kpi-ico { background: #ecfdf5; color: #059669; }
        .cg-kpi-tile.is-amber .cg-kpi-ico { background: #fffbeb; color: #d97706; }
        .cg-kpi-tile.is-sky .cg-kpi-ico { background: #f0f9ff; color: #0284c7; }

        .vapp-pms-wrap.cg-wrap .info-card {
            opacity: 1 !important;
            animation: none !important;
        }
        .cg-iframe {
            width: 100%;
            height: 780px;
            border: 0;
            border-radius: 12px;
            background: #e5e5e5;
        }
        @media (max-width: 768px) {
            .cg-iframe { height: 520px; }
        }
        .cg-issue-btn {
            width: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            padding: 13px 20px;
            border-radius: 12px;
            border: 0;
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            color: #ffffff;
            font-size: 0.94rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 8px 20px -4px rgba(5, 150, 105, 0.36);
            transition: transform 0.16s ease, box-shadow 0.16s ease;
        }
        .cg-issue-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 24px -4px rgba(5, 150, 105, 0.44);
        }
        .cg-kv {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 9px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.84rem;
        }
        .cg-kv:last-child { border-bottom: 0; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <div class="vapp-pms-wrap cg-wrap">

            <?php if ($flashOk): ?>
                <div class="alert alert-success flex items-center gap-2 rounded-2xl mb-4" role="alert">
                    <i class="fas fa-check-circle"></i>
                    <span><?= e($flashOk) ?></span>
                </div>
            <?php endif; ?>
            <?php if ($flashErr): ?>
                <div class="alert alert-danger flex items-center gap-2 rounded-2xl mb-4" role="alert">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span><?= e($flashErr) ?></span>
                </div>
            <?php endif; ?>

            <!-- Compact Gradient Hero Banner -->
            <div class="client-header">
                <div class="header-content">
                    <div class="header-with-actions">
                        <div class="header-title-section">
                            <div class="flex items-center gap-4">
                                <?php if ($photo !== ''): ?>
                                    <img src="<?= e($photo) ?>" alt="<?= e($row['student_name']) ?>" class="header-avatar" />
                                <?php else: ?>
                                    <div class="header-avatar"><?= e($initials) ?></div>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <div class="client-title-row">
                                        <h1 class="client-title">Generate Official Certificate</h1>
                                        <span class="header-status-pill <?= e($heroPillCls) ?>"><?= e($heroPillTxt) ?></span>
                                        <span class="header-status-pill font-mono"><?= e($row['request_no']) ?></span>
                                    </div>
                                    <div class="client-meta">
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-user-graduate"></i>
                                            <span><?= e($row['student_name']) ?> (<span class="font-mono"><?= e($row['student_code']) ?></span>)</span>
                                        </span>
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-building-columns"></i>
                                            <span><?= e($row['centre_name']) ?> (<?= e($row['centre_code']) ?>)</span>
                                        </span>
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-book-open"></i>
                                            <span><?= e($row['course_name']) ?></span>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="action-buttons">
                            <?php if ($isIssued): ?>
                                <a href="<?= e('view.php?id=' . urlencode($certCode)) ?>" class="vapp-btn-action is-approve">
                                    <i class="fa-solid fa-eye"></i>
                                    <span>Preview &amp; Send</span>
                                </a>
                            <?php endif; ?>
                            <a href="request_view.php?id=<?= $reqId ?>" class="vapp-btn-action">
                                <i class="fa-solid fa-file-lines"></i>
                                <span>Request Details</span>
                            </a>
                            <a href="requests.php" class="vapp-btn-action">
                                <i class="fa-solid fa-arrow-left"></i>
                                <span>Back to Requests</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <?= function_exists('renderLocalQrHostWarningBanner') ? renderLocalQrHostWarningBanner() : '' ?>

            <!-- 4-Step Issuance Readiness Strip -->
            <div class="cg-kpi-strip">
                <div class="cg-kpi-tile <?= !empty($elig['is_payment_settled']) ? 'is-emerald' : 'is-amber' ?>">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">1. Payment Settlement</div>
                        <div class="mt-1 text-base font-extrabold <?= !empty($elig['is_payment_settled']) ? 'text-emerald-700' : 'text-amber-700' ?>"><?= e($payMeta['label']) ?></div>
                        <div class="text-[11px] text-slate-500 mt-0.5">Fee: &#8377;<?= e((string)$elig['certification_fee']) ?></div>
                    </div>
                    <div class="cg-kpi-ico"><i class="fa-solid fa-indian-rupee-sign"></i></div>
                </div>

                <div class="cg-kpi-tile <?= !empty($elig['student_verified']) ? 'is-emerald' : 'is-amber' ?>">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">2. Student Verification</div>
                        <div class="mt-1 text-base font-extrabold <?= !empty($elig['student_verified']) ? 'text-emerald-700' : 'text-amber-700' ?>"><?= !empty($elig['student_verified']) ? 'Verified' : 'Pending' ?></div>
                        <div class="text-[11px] text-slate-500 mt-0.5"><?= !empty($row['verified_by_name']) ? 'By ' . e($row['verified_by_name']) : 'Identity & course' ?></div>
                    </div>
                    <div class="cg-kpi-ico"><i class="fa-solid fa-user-check"></i></div>
                </div>

                <div class="cg-kpi-tile <?= !empty($elig['numbers_generated']) ? 'is-sky' : 'is-amber' ?>">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">3. Reg. &amp; Enroll. Nos.</div>
                        <div class="mt-1 font-mono text-sm font-extrabold text-[#002d54] truncate"><?= e($regNo !== '' ? $regNo : 'Pending') ?></div>
                        <div class="text-[11px] font-mono text-slate-500 truncate mt-0.5"><?= e($enrNo !== '' ? $enrNo : 'Pending') ?></div>
                    </div>
                    <div class="cg-kpi-ico"><i class="fa-solid fa-hashtag"></i></div>
                </div>

                <div class="cg-kpi-tile is-navy">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">4. Certificate Template</div>
                        <div class="mt-1 font-mono text-base font-extrabold text-[#002d54] truncate"><?= e($tplVerDisplay) ?></div>
                        <div class="text-[11px] text-slate-500 mt-0.5">Immutable snapshot at issue</div>
                    </div>
                    <div class="cg-kpi-ico"><i class="fa-solid fa-palette"></i></div>
                </div>
            </div>

            <!-- 2-Column Generation Workbench & Isolated Preview -->
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">

                <!-- Left: Details & Issuance Action -->
                <div class="xl:col-span-5">
                    <div class="info-card !mb-0">
                        <div class="card-header-modern">
                            <div class="card-title-section">
                                <div class="card-icon-modern creds"><i class="fa-solid fa-award"></i></div>
                                <h3 class="card-title-modern">Certificate Credentials</h3>
                            </div>
                            <span class="card-badge font-mono"><?= e($isIssued ? $certCode : $row['request_no']) ?></span>
                        </div>

                        <div class="card-body-modern space-y-5">
                            <div>
                                <div class="cg-kv">
                                    <span class="text-slate-500 font-medium">Student Name</span>
                                    <span class="font-bold text-slate-900 text-right"><?= e($row['student_name']) ?></span>
                                </div>
                                <div class="cg-kv">
                                    <span class="text-slate-500 font-medium">Institute</span>
                                    <span class="font-semibold text-slate-800 text-right"><?= e($row['centre_name']) ?></span>
                                </div>
                                <div class="cg-kv">
                                    <span class="text-slate-500 font-medium">Course</span>
                                    <span class="font-semibold text-slate-800 text-right"><?= e($row['course_name']) ?></span>
                                </div>
                                <div class="cg-kv">
                                    <span class="text-slate-500 font-medium">Completion Date</span>
                                    <span class="font-semibold text-slate-900"><?= !empty($row['completion_date']) ? e(date('d M Y', strtotime((string)$row['completion_date']))) : '—' ?></span>
                                </div>
                                <div class="cg-kv">
                                    <span class="text-slate-500 font-medium">Payment Status</span>
                                    <span class="font-semibold text-emerald-700"><?= e($payMeta['label']) ?> (&#8377;<?= e((string)$elig['certification_fee']) ?>)</span>
                                </div>
                            </div>

                            <?php if ($isIssued): ?>
                                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 space-y-3">
                                    <div class="flex items-center gap-2 text-emerald-900 font-bold text-sm">
                                        <i class="fa-solid fa-circle-check text-emerald-600 text-lg"></i>
                                        <span>Official Certificate Generated</span>
                                    </div>
                                    <div class="text-xs text-emerald-950 space-y-1">
                                        <div>Certificate ID: <strong class="font-mono"><?= e($certCode) ?></strong></div>
                                        <div>Registration No.: <strong class="font-mono"><?= e($regNo) ?></strong></div>
                                        <div>Enrollment No.: <strong class="font-mono"><?= e($enrNo) ?></strong></div>
                                        <div>Approved Grade: <strong class="font-mono"><?= e((string)($row['grade'] ?? '—')) ?></strong></div>
                                    </div>
                                    <label class="flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-white/80 px-3 py-2 text-xs <?= $hasSignature ? 'cursor-pointer' : 'opacity-75' ?>">
                                        <input
                                            type="checkbox"
                                            id="printWithSigToggle"
                                            class="mt-0.5 size-4 rounded border-slate-300 accent-[#0B1F3A]"
                                            <?= $hasSignature ? 'checked' : 'disabled' ?>
                                        />
                                        <span class="min-w-0">
                                            <span class="block font-bold text-[#0B1F3A]">Print with Director Signature</span>
                                            <span class="block text-[11px] text-slate-600">
                                                <?= $hasSignature ? 'Applies only to this print.' : 'No director signature is configured.' ?>
                                            </span>
                                        </span>
                                    </label>
                                    <div class="flex flex-wrap gap-2 pt-1">
                                        <a href="<?= e('view.php?id=' . urlencode($certCode) . '&from=index') ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">
                                            <i class="fa-solid fa-eye mr-1"></i> Preview &amp; Send
                                        </a>
                                        <a href="<?= e('print.php?id=' . urlencode($certCode) . '&sig=' . ($hasSignature ? '1' : '0')) ?>" data-sig-print-link target="_blank" class="btn btn-sm btn-outline-success">
                                            <i class="fa-solid fa-print mr-1"></i> Print A4
                                        </a>
                                        <a href="index.php" class="btn btn-sm btn-outline-primary">
                                            <i class="fa-solid fa-certificate mr-1"></i> Issued Certificates
                                        </a>
                                        <?php if ($verifyUrl !== ''): ?>
                                            <a href="<?= e($verifyUrl) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">
                                                <i class="fa-solid fa-shield-check mr-1"></i> Public Verify
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>

                            <?php elseif (!$canIssue): ?>
                                <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 space-y-2.5 text-xs text-amber-950">
                                    <div class="font-bold text-sm flex items-center gap-2">
                                        <i class="fa-solid fa-triangle-exclamation text-amber-600"></i>
                                        <span>Certificate Generation Unavailable</span>
                                    </div>
                                    <ul class="pl-5 space-y-1 mb-0">
                                        <?php if (!empty($elig['approve_blockers'])): ?>
                                            <?php foreach ($elig['approve_blockers'] as $blk): ?>
                                                <li><?= e((string)$blk) ?></li>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <li>Complete payment verification, student verification, and number allocation before generating the certificate.</li>
                                        <?php endif; ?>
                                    </ul>
                                    <div class="flex flex-wrap gap-2 pt-1">
                                        <?php if (!empty($elig['can_generate_numbers'])): ?>
                                            <form method="POST" class="m-0">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                                <input type="hidden" name="request_id" value="<?= $reqId ?>" />
                                                <input type="hidden" name="action" value="generate_numbers" />
                                                <button type="submit" class="btn btn-sm btn-primary font-semibold" style="background:#0B1F3A;border-color:#0B1F3A;">
                                                    <i class="fa-solid fa-hashtag mr-1"></i> Generate Numbers
                                                </button>
                                            </form>
                                        <?php elseif (!empty($elig['can_verify_student'])): ?>
                                            <a href="verify_student.php?request_id=<?= $reqId ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">Verify Student Details</a>
                                        <?php elseif (($elig['primary_action_key'] ?? '') === 'verify_payment' && userCanAccess('institute_payments_manage')): ?>
                                            <a href="verify_payment.php?request_id=<?= $reqId ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">Verify Payment</a>
                                        <?php endif; ?>
                                        <a href="request_view.php?id=<?= $reqId ?>" class="btn btn-sm btn-outline-secondary">Request Details</a>
                                    </div>
                                </div>

                            <?php else: ?>
                                <form method="POST" id="cgIssueForm" class="space-y-4 pt-2 border-t border-slate-100">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                    <input type="hidden" name="request_id" value="<?= $reqId ?>" />
                                    <input type="hidden" name="action" value="issue" />

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label class="form-label text-xs font-bold text-slate-600 mb-1">Registration No.</label>
                                            <input type="text" name="registration_no" value="<?= e($regNo) ?>" readonly class="form-control font-mono font-bold bg-slate-100 text-slate-800 rounded-xl" />
                                        </div>
                                        <div>
                                            <label class="form-label text-xs font-bold text-slate-600 mb-1">Enrollment No.</label>
                                            <input type="text" name="enrollment_no" value="<?= e($enrNo) ?>" readonly class="form-control font-mono font-bold bg-slate-100 text-slate-800 rounded-xl" />
                                        </div>
                                    </div>

                                    <div>
                                        <label for="cgGradeInput" class="form-label text-xs font-bold text-slate-700 mb-1">
                                            Approved Grade <span class="text-slate-400 font-normal">(Printed on Certificate)</span>
                                        </label>
                                        <input type="text" name="grade" id="cgGradeInput" value="<?= e((string)($row['grade'] ?? '')) ?>" maxlength="10" class="form-control font-mono font-bold text-[#002d54] rounded-xl" placeholder="e.g., A+" />
                                    </div>

                                    <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-3 text-xs text-emerald-950">
                                        <i class="fa-solid fa-lock mr-1"></i>
                                        Generates the unique Certificate ID, embeds the secure token-based QR verification link, and saves an immutable template snapshot (<strong class="font-mono"><?= e($tplVerDisplay) ?></strong>).
                                    </div>

                                    <button type="submit" id="cgIssueSubmitBtn" class="cg-issue-btn">
                                        <i class="fa-solid fa-award"></i>
                                        <span>Generate Official Certificate</span>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Right: Isolated Live A4 Certificate Preview -->
                <div class="xl:col-span-7">
                    <div class="info-card !mb-0">
                        <div class="card-header-modern">
                            <div class="card-title-section">
                                <div class="card-icon-modern client"><i class="fa-solid fa-certificate"></i></div>
                                <div>
                                    <h3 class="card-title-modern"><?= $isIssued ? 'Official Issued Certificate Preview' : 'Pre-Issuance Certificate Preview' ?></h3>
                                    <p class="text-xs text-slate-500 mt-0.5 mb-0"><?= $isIssued ? 'Locked snapshot at issuance' : 'Live render using current published template' ?></p>
                                </div>
                            </div>
                            <span class="card-badge">210 mm &times; 297 mm A4</span>
                        </div>
                        <div class="card-body-modern p-3">
                            <iframe id="certPreviewIframe" class="cg-iframe" srcdoc="<?= e($iframeDocHtml) ?>" title="Certificate Preview"></iframe>
                        </div>
                    </div>
                </div>

            </div>

        </div>
    </div>

    <script>
    (function() {
        const cb = document.getElementById('printWithSigToggle');
        const iframe = document.getElementById('certPreviewIframe');
        const links = document.querySelectorAll('[data-sig-print-link]');
        const basePrint = <?= json_encode('print.php?id=' . urlencode($certCode)) ?>;
        const syncSig = () => {
            if (!cb) return;
            const on = !!(cb.checked && !cb.disabled);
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
