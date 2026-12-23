<?php
declare(strict_types=1);

$requiredPermission = 'certificate_requests_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$reqId   = max(0, (int)($_GET['id'] ?? $_POST['request_id'] ?? 0));
$adminId = (int)($_SESSION['admin_id'] ?? 0);
$tab     = trim((string)($_GET['tab'] ?? $_POST['tab'] ?? 'overview'));
if (!in_array($tab, ['overview', 'payments', 'activity'], true)) {
    $tab = 'overview';
}

$row = $reqId > 0 ? getCertificateRequestById($reqId, null) : null;
if (!$row) {
    flashSet('cert_req_err', 'Certificate request not found.');
    header('Location: requests.php');
    exit;
}

$canPayMgr = userCanAccess('institute_payments_manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('cert_req_view_err', 'Security token invalid or expired.');
    } else {
        $action = trim((string)($_POST['action'] ?? ''));
        if ($action === 'verify_payment') {
            if (!$canPayMgr) {
                flashSet('cert_req_view_err', 'You do not have permission to verify institute payments.');
            } else {
                $payId   = (int)($_POST['payment_id'] ?? 0);
                $remarks = trim((string)($_POST['remarks'] ?? ''));
                $pdo     = getPdo();
                $chk     = $pdo->prepare("
                    SELECT ip.`id`
                    FROM `institute_payments` ip
                    INNER JOIN `institute_payment_allocations` ipa ON ipa.`payment_id` = ip.`id`
                    WHERE ip.`id` = :pid AND ipa.`certificate_request_id` = :rid AND ip.`status` = 'pending_verification'
                    LIMIT 1
                ");
                $chk->execute([':pid' => $payId, ':rid' => $reqId]);
                if (!$chk->fetchColumn()) {
                    flashSet('cert_req_view_err', 'Selected pending payment submission was not found for this request.');
                } else {
                    $res = verifyInstitutePayment($payId, $adminId, $remarks);
                    flashSet(!empty($res['success']) ? 'cert_req_view_ok' : 'cert_req_view_err', (string)($res['message'] ?? 'Updated.'));
                }
            }
            $tab = 'payments';
        } elseif ($action === 'confirm_preview_review') {
            $certDbId = (int)($row['official_cert_db_id'] ?? $row['certificate_id'] ?? 0);
            $res = confirmCertificatePreviewReview($certDbId, $adminId, trim((string)($_POST['notes'] ?? '')));
            flashSet(!empty($res['success']) ? 'cert_req_view_ok' : 'cert_req_view_err', (string)($res['message'] ?? 'Updated.'));
        } elseif ($action === 'share_with_institute') {
            $certDbId = (int)($row['official_cert_db_id'] ?? $row['certificate_id'] ?? 0);
            $res = shareCertificateWithInstitute($certDbId, $adminId, trim((string)($_POST['notes'] ?? '')));
            flashSet(!empty($res['success']) ? 'cert_req_view_ok' : 'cert_req_view_err', (string)($res['message'] ?? 'Updated.'));
        } elseif (in_array($action, ['verify_student', 'generate_numbers', 'issue', 'correction_required', 'reject'], true)) {
            $res = reviewCertificateRequest($reqId, $action, $adminId, $_POST);
            flashSet(!empty($res['success']) ? 'cert_req_view_ok' : 'cert_req_view_err', (string)($res['message'] ?? 'Updated.'));
        } else {
            flashSet('cert_req_view_err', 'Unsupported action.');
        }
    }
    header('Location: request_view.php?id=' . $reqId . ($tab !== 'overview' ? '&tab=' . urlencode($tab) : ''));
    exit;
}

// Re-fetch authoritative record
$row        = getCertificateRequestById($reqId, null);
$elig       = $row['eligibility'] ?? evaluateCertificateRequestEligibility($reqId);
$st         = (string)$row['status'];
$stMeta     = getCertificateRequestStatusMeta($st);
$effPay     = (string)$elig['effective_payment_status'];
$payMeta    = getCertificatePaymentStatusMeta($effPay);
$payments   = getCertificateRequestPaymentHistory($reqId);
$activities = getCertificateRequestActivityHistory($reqId, (string)$row['request_no']);
$csrf       = ensureCsrfToken();

$regNo   = trim((string)($row['generated_registration_no'] ?? $row['sc_reg_no'] ?? $row['stu_reg_no'] ?? ''));
$enrNo   = trim((string)($row['generated_enrollment_no'] ?? $row['sc_enr_no'] ?? $row['stu_enr_no'] ?? ''));
$certCode   = trim((string)($row['official_cert_code'] ?? ''));
$certValid  = strtolower((string)($row['cert_status'] ?? 'valid')) === 'valid';
$certRev    = (int)($row['cert_preview_reviewed'] ?? 0) === 1;
$certShared = (int)($row['cert_shared_with_institute'] ?? 0) === 1;
$hasCentre  = (int)($row['centre_id'] ?? 0) > 0;

$heroStatusCls = match (true) {
    $st === 'issued' && !$certValid       => 'is-danger',
    $st === 'issued'                      => 'is-success',
    $st === 'rejected'                    => 'is-danger',
    default                               => 'is-warning',
};

$payTone = match ($effPay) {
    'verified_paid'     => 'success',
    'payment_submitted' => 'warning',
    'partially_paid'    => 'warning',
    'fee_waived'        => 'purple',
    'rejected_payment'  => 'danger',
    default             => 'danger',
};

$certTok = trim((string)($row['official_verification_token'] ?? ''));
$verifyUrl = ($certTok !== '' && isValidVerificationTokenFormat($certTok))
    ? buildCertificateVerificationUrl($certTok, true)
    : ($certCode !== '' ? appUrl('verify-certificate.php?id=' . rawurlencode($certCode)) : '');

$photo    = !empty($row['student_photo']) ? resolveUploadUrl('students', (string)$row['student_photo']) : '';
$initials = strtoupper(mb_substr((string)($row['student_name'] ?? 'S'), 0, 1));

$flashOk  = flashGet('cert_req_view_ok');
$flashErr = flashGet('cert_req_view_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Request <?= e($row['request_no']) ?> — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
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

        <div class="vapp-pms-wrap">
            <!-- Compact Hero Header Banner -->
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
                                        <h1 class="client-title">Certificate Request <?= e($row['request_no']) ?></h1>
                                        <span class="header-status-pill <?= e($heroStatusCls) ?>">
                                            <?= e($st === 'issued' && !$certValid ? 'Revoked' : $stMeta['label']) ?>
                                        </span>
                                        <span class="header-status-pill"><?= e($payMeta['label']) ?></span>
                                    </div>
                                    <div class="client-meta">
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-user-graduate"></i>
                                            <span><?= e($row['student_name']) ?> (<span class="font-mono"><?= e($row['student_code']) ?></span>)</span>
                                        </span>
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-building-columns"></i>
                                            <span><?= e($row['centre_name']) ?></span>
                                        </span>
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-book-open"></i>
                                            <span><?= e($row['course_name']) ?></span>
                                        </span>
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-calendar-days"></i>
                                            <span><?= e(date('d M Y, h:i A', strtotime((string)$row['created_at']))) ?></span>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="action-buttons">
                            <?php if ($st === 'issued' && $certCode !== ''): ?>
                                <a href="<?= e('view.php?id=' . urlencode($certCode)) ?>" class="vapp-btn-action is-approve">
                                    <i class="fa-solid fa-eye"></i>
                                    <span>Preview Certificate</span>
                                </a>
                                <?php if ($certValid): ?>
                                    <a href="<?= e('print.php?id=' . urlencode($certCode)) ?>" target="_blank" class="vapp-btn-action">
                                        <i class="fa-solid fa-print"></i>
                                        <span>Print</span>
                                    </a>
                                <?php endif; ?>
                            <?php elseif (!empty($elig['can_generate_numbers'])): ?>
                                <form method="POST" class="inline">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                    <input type="hidden" name="request_id" value="<?= $reqId ?>" />
                                    <input type="hidden" name="action" value="generate_numbers" />
                                    <button type="submit" class="vapp-btn-action is-approve">
                                        <i class="fa-solid fa-hashtag"></i>
                                        <span>Generate Numbers</span>
                                    </button>
                                </form>
                            <?php elseif (!empty($elig['can_issue'])): ?>
                                <a href="generate.php?request_id=<?= $reqId ?>" class="vapp-btn-action is-approve">
                                    <i class="fa-solid fa-award"></i>
                                    <span>Generate Certificate</span>
                                </a>
                            <?php endif; ?>
                            <a href="requests.php" class="vapp-btn-action">
                                <i class="fa-solid fa-arrow-left"></i>
                                <span>Back to Requests</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Navigation Tabs -->
            <div class="vapp-tabs" role="tablist">
                <a href="request_view.php?id=<?= $reqId ?>&tab=overview" class="vapp-tab-link <?= $tab === 'overview' ? 'active' : '' ?>">
                    <i class="fa-solid fa-circle-info"></i>
                    <span>Overview</span>
                </a>
                <a href="request_view.php?id=<?= $reqId ?>&tab=payments" class="vapp-tab-link <?= $tab === 'payments' ? 'active' : '' ?>">
                    <i class="fa-solid fa-indian-rupee-sign"></i>
                    <span>Payment Details</span>
                    <span class="vapp-tab-badge"><?= count($payments) ?></span>
                </a>
                <a href="request_view.php?id=<?= $reqId ?>&tab=activity" class="vapp-tab-link <?= $tab === 'activity' ? 'active' : '' ?>">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>Activity History</span>
                    <span class="vapp-tab-badge"><?= count($activities) ?></span>
                </a>
            </div>

            <?php if ($tab === 'overview'): ?>
                <!-- Card 1: Basic Information -->
                <div class="info-card">
                    <div class="card-header-modern">
                        <div class="card-title-section">
                            <div class="card-icon-modern client"><i class="fa-solid fa-id-card"></i></div>
                            <h3 class="card-title-modern">Basic Information</h3>
                        </div>
                        <div class="card-badge font-mono"><?= e($row['request_no']) ?></div>
                    </div>
                    <div class="card-body-modern">
                        <div class="info-grid">
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-hashtag"></i>Request ID</span>
                                <span class="info-value-modern mono"><?= e($row['request_no']) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-user-graduate"></i>Student Name</span>
                                <span class="info-value-modern">
                                    <a href="../students/view.php?id=<?= (int)$row['student_id'] ?>"><?= e($row['student_name']) ?></a>
                                </span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-id-badge"></i>Student Code</span>
                                <span class="info-value-modern mono"><?= e($row['student_code']) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-certificate"></i>Registration No.</span>
                                <span class="info-value-modern mono"><?= e($regNo !== '' ? $regNo : '—') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-barcode"></i>Enrollment No.</span>
                                <span class="info-value-modern mono"><?= e($enrNo !== '' ? $enrNo : '—') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-phone"></i>Mobile</span>
                                <span class="info-value-modern mono"><?= e($row['student_mobile'] ?: '—') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-envelope"></i>Email</span>
                                <span class="info-value-modern"><?= e($row['student_email'] ?: '—') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-layer-group"></i>Batch / Source</span>
                                <span class="info-value-modern"><?= e(($row['batch_code'] ?: '—') . ' / ' . ucfirst((string)($row['registration_source'] ?? 'institute'))) ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Card 2: Related Institute & Course -->
                <div class="info-card">
                    <div class="card-header-modern">
                        <div class="card-title-section">
                            <div class="card-icon-modern contact"><i class="fa-solid fa-building-columns"></i></div>
                            <h3 class="card-title-modern">Related Institute &amp; Course</h3>
                        </div>
                        <div class="card-badge font-mono"><?= e($row['centre_code'] ?: 'CENTRE') ?></div>
                    </div>
                    <div class="card-body-modern">
                        <div class="info-grid">
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-building"></i>Institute</span>
                                <span class="info-value-modern">
                                    <a href="../centres/details.php?id=<?= (int)$row['centre_id'] ?>"><?= e($row['centre_name']) ?></a>
                                </span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-code"></i>Centre Code</span>
                                <span class="info-value-modern mono"><?= e($row['centre_code'] ?: '—') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-location-dot"></i>Location</span>
                                <span class="info-value-modern"><?= e(trim(($row['city'] ?? '') . (!empty($row['state']) ? ', ' . $row['state'] : ''), ', ') ?: '—') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-book"></i>Course</span>
                                <span class="info-value-modern"><?= e($row['course_name']) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-tag"></i>Course Code</span>
                                <span class="info-value-modern mono"><?= e($row['course_code'] ?: '—') ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-calendar-check"></i>Completion &amp; Grade</span>
                                <span class="info-value-modern">
                                    <?= e(!empty($row['completion_date']) ? date('d M Y', strtotime((string)$row['completion_date'])) : '—') ?>
                                    &bull; Grade <?= e($row['grade'] ?: '—') ?>
                                </span>
                            </div>
                        </div>
                        <?php if (!empty($row['remarks'])): ?>
                            <div class="address-box mt-4">
                                <div class="address-content">
                                    <div class="box-subtitle">Institute Remarks</div>
                                    <div style="white-space: pre-wrap;"><?= e($row['remarks']) ?></div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Card 3: Financial Information -->
                <div class="info-card">
                    <div class="card-header-modern">
                        <div class="card-title-section">
                            <div class="card-icon-modern address"><i class="fa-solid fa-indian-rupee-sign"></i></div>
                            <h3 class="card-title-modern">Financial Information</h3>
                        </div>
                        <div><?= renderListingStatusPill($payMeta['label'], $payTone) ?></div>
                    </div>
                    <div class="card-body-modern">
                        <div class="info-grid">
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-receipt"></i>Certification Fee</span>
                                <span class="info-value-modern mono">&#8377;<?= e((string)($elig['certification_fee'] ?? $row['certification_fee'] ?? '0.00')) ?></span>
                            </div>
                            <div class="info-item-modern" style="border-left-color:#059669;">
                                <span class="info-label-modern"><i class="fa-solid fa-circle-check" style="color:#059669;"></i>Verified Paid</span>
                                <span class="info-value-modern mono text-emerald-700">&#8377;<?= e((string)($elig['verified_paid_amount'] ?? '0.00')) ?></span>
                            </div>
                            <div class="info-item-modern" style="border-left-color:#d97706;">
                                <span class="info-label-modern"><i class="fa-solid fa-hourglass-half" style="color:#d97706;"></i>Pending Verif.</span>
                                <span class="info-value-modern mono text-amber-700">&#8377;<?= e((string)($elig['pending_alloc_amount'] ?? '0.00')) ?></span>
                            </div>
                            <div class="info-item-modern" style="border-left-color:#7c3aed;">
                                <span class="info-label-modern"><i class="fa-solid fa-hand-holding-heart" style="color:#7c3aed;"></i>Waived Amount</span>
                                <span class="info-value-modern mono text-purple-700">&#8377;<?= e((string)($elig['waived_amount'] ?? '0.00')) ?></span>
                            </div>
                            <div class="info-item-modern" style="border-left-color:<?= ((float)($elig['outstanding_amount'] ?? 0) > 0) ? '#dc2626' : '#059669' ?>;">
                                <span class="info-label-modern"><i class="fa-solid fa-scale-balanced"></i>Outstanding Balance</span>
                                <span class="info-value-modern mono <?= ((float)($elig['outstanding_amount'] ?? 0) > 0) ? 'text-rose-700' : 'text-emerald-700' ?>">&#8377;<?= e((string)($elig['outstanding_amount'] ?? '0.00')) ?></span>
                            </div>
                        </div>
                        <?php if (!empty($elig['is_waived']) && !empty($row['fee_waiver_reason'])): ?>
                            <div class="address-box mt-4" style="border-left-color:#7c3aed;">
                                <div class="address-content">
                                    <div class="box-subtitle" style="color:#6d28d9;">Waiver Reason<?= !empty($row['fee_waived_by_name']) ? ' (By ' . e($row['fee_waived_by_name']) . ')' : '' ?></div>
                                    <?= e($row['fee_waiver_reason']) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Card 4: Status, Credentials & Actions -->
                <div class="info-card">
                    <div class="card-header-modern">
                        <div class="card-title-section">
                            <div class="card-icon-modern projects"><i class="fa-solid fa-certificate"></i></div>
                            <h3 class="card-title-modern">Status &amp; Credentials</h3>
                        </div>
                        <div class="card-badge"><?= e($st === 'issued' && !$certValid ? 'Revoked' : $stMeta['label']) ?></div>
                    </div>
                    <div class="card-body-modern">
                        <div class="info-grid">
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-clipboard-check"></i>Request Status</span>
                                <span class="info-value-modern"><?= e($stMeta['label']) ?></span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-calendar-plus"></i>Submitted On</span>
                                <span class="info-value-modern"><?= e(date('d M Y, h:i A', strtotime((string)$row['created_at']))) ?></span>
                            </div>
                            <?php if (!empty($row['requested_by_username'])): ?>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-user"></i>Requested By</span>
                                <span class="info-value-modern"><?= e($row['requested_by_username']) ?></span>
                            </div>
                            <?php endif; ?>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-user-check"></i>Student Verification</span>
                                <span class="info-value-modern">
                                    <?php if (!empty($elig['student_verified'])): ?>
                                        <span class="text-emerald-700">Verified</span>
                                        <?= !empty($row['verified_by_name']) ? ' (' . e($row['verified_by_name']) . ')' : '' ?>
                                    <?php else: ?>
                                        <span class="text-amber-700">Pending</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-hashtag"></i>Number Allocation</span>
                                <span class="info-value-modern">
                                    <?php if (!empty($elig['numbers_generated'])): ?>
                                        <span class="text-emerald-700">Allocated</span>
                                        <?= !empty($row['numbers_generated_by_name']) ? ' (' . e($row['numbers_generated_by_name']) . ')' : '' ?>
                                    <?php else: ?>
                                        <span class="text-slate-500">Not Generated</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <?php if ($certCode !== ''): ?>
                            <div class="info-item-modern" style="border-left-color:<?= $certValid ? '#059669' : '#dc2626' ?>;">
                                <span class="info-label-modern"><i class="fa-solid fa-award"></i>Certificate ID</span>
                                <span class="info-value-modern mono <?= $certValid ? 'text-emerald-700' : 'text-rose-700' ?>"><?= e($certCode) ?></span>
                            </div>
                            <?php if (!empty($row['cert_issue_date'])): ?>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-calendar-day"></i>Issued Date</span>
                                <span class="info-value-modern"><?= e(date('d M Y', strtotime((string)$row['cert_issue_date']))) ?></span>
                            </div>
                            <?php endif; ?>
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-share-nodes"></i>Institute Sharing</span>
                                <span class="info-value-modern">
                                    <?php if ($certShared): ?>
                                        <span class="text-emerald-700">Shared<?= !empty($row['cert_shared_at']) ? ' on ' . e(date('d M Y', strtotime((string)$row['cert_shared_at']))) : '' ?></span>
                                    <?php elseif ($certRev): ?>
                                        <span class="text-sky-700">Preview Reviewed (Ready to Send)</span>
                                    <?php else: ?>
                                        <span class="text-amber-700">Awaiting Preview Review</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($row['correction_notes'])): ?>
                            <div class="address-box mt-4" style="border-left-color:#d97706;">
                                <div class="address-content">
                                    <div class="box-subtitle" style="color:#b45309;">Correction Notes</div>
                                    <div style="white-space: pre-wrap;"><?= e($row['correction_notes']) ?></div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($row['rejection_reason'])): ?>
                            <div class="address-box is-danger mt-4">
                                <div class="address-content">
                                    <div class="box-subtitle" style="color:#991B1B;">Rejection Reason</div>
                                    <div style="white-space: pre-wrap;"><?= e($row['rejection_reason']) ?></div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap justify-between items-center gap-2">
                            <div class="flex flex-wrap gap-2">
                                <a href="../students/view.php?id=<?= (int)$row['student_id'] ?>" class="btn btn-sm btn-outline-secondary">
                                    <i class="fas fa-user mr-1"></i> Student Profile
                                </a>
                                <a href="../centres/details.php?id=<?= (int)$row['centre_id'] ?>" class="btn btn-sm btn-outline-secondary">
                                    <i class="fas fa-building mr-1"></i> Institute Details
                                </a>
                                <?php if ($certCode !== ''): ?>
                                    <a href="<?= e('view.php?id=' . urlencode($certCode)) ?>" class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-eye mr-1"></i> Preview Certificate
                                    </a>
                                    <?php if ($verifyUrl !== ''): ?>
                                        <a href="<?= e($verifyUrl) ?>" target="_blank" class="btn btn-sm btn-outline-success">
                                            <i class="fas fa-shield-check mr-1"></i> Public Verification
                                        </a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <?php if (!empty($elig['can_verify_student'])): ?>
                                    <a href="verify_student.php?request_id=<?= $reqId ?>" class="btn btn-sm btn-primary" style="background:#0B1F3A;border-color:#0B1F3A;">
                                        <i class="fas fa-user-check mr-1"></i> Verify Student Details
                                    </a>
                                <?php endif; ?>
                                <?php if (!empty($elig['can_generate_numbers'])): ?>
                                    <form method="POST" class="inline m-0">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                        <input type="hidden" name="request_id" value="<?= $reqId ?>" />
                                        <input type="hidden" name="action" value="generate_numbers" />
                                        <button type="submit" class="btn btn-sm btn-success">
                                            <i class="fas fa-hashtag mr-1"></i> Generate Reg. &amp; Enroll. No.
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <?php if (!empty($elig['can_issue'])): ?>
                                    <a href="generate.php?request_id=<?= $reqId ?>" class="btn btn-sm btn-success">
                                        <i class="fas fa-award mr-1"></i> Generate Certificate
                                    </a>
                                <?php endif; ?>
                                <?php if ($st === 'issued' && $certValid && $hasCentre && !$certShared): ?>
                                    <?php if ($certRev): ?>
                                        <form method="POST" class="inline m-0" onsubmit="return confirm('Send this certificate to <?= e(addslashes((string)$row['centre_name'])) ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                            <input type="hidden" name="request_id" value="<?= $reqId ?>" />
                                            <input type="hidden" name="action" value="share_with_institute" />
                                            <button type="submit" class="btn btn-sm btn-primary" style="background:#0B1F3A;border-color:#0B1F3A;">
                                                <i class="fas fa-paper-plane mr-1"></i> Send to Institute
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <a href="<?= e('view.php?id=' . urlencode($certCode)) ?>" class="btn btn-sm btn-warning">
                                            <i class="fas fa-clipboard-check mr-1"></i> Review Preview to Send
                                        </a>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if (!empty($elig['can_request_correction'])): ?>
                                    <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#rvCorrectionModal">
                                        <i class="fas fa-edit mr-1"></i> Request Correction
                                    </button>
                                <?php endif; ?>
                                <?php if (!empty($elig['can_reject'])): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rvRejectModal">
                                        <i class="fas fa-times-circle mr-1"></i> Reject Request
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

            <?php elseif ($tab === 'payments'): ?>
                <div class="info-card">
                    <div class="card-header-modern">
                        <div class="card-title-section">
                            <div class="card-icon-modern creds"><i class="fa-solid fa-receipt"></i></div>
                            <h3 class="card-title-modern">Payment Submissions &amp; Allocations</h3>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <?= renderListingStatusPill($payMeta['label'], $payTone) ?>
                            <a href="../institute-payments/view.php?centre_id=<?= (int)$row['centre_id'] ?>" class="btn btn-xs btn-outline-secondary">
                                <i class="fas fa-building-columns mr-1"></i> Institute Ledger
                            </a>
                        </div>
                    </div>
                    <div class="card-body-modern">
                        <div class="info-grid mb-5">
                            <div class="info-item-modern">
                                <span class="info-label-modern"><i class="fa-solid fa-receipt"></i>Certification Fee</span>
                                <span class="info-value-modern mono">&#8377;<?= e((string)($elig['certification_fee'] ?? $row['certification_fee'] ?? '0.00')) ?></span>
                            </div>
                            <div class="info-item-modern" style="border-left-color:#059669;">
                                <span class="info-label-modern"><i class="fa-solid fa-circle-check" style="color:#059669;"></i>Verified Paid</span>
                                <span class="info-value-modern mono text-emerald-700">&#8377;<?= e((string)($elig['verified_paid_amount'] ?? '0.00')) ?></span>
                            </div>
                            <div class="info-item-modern" style="border-left-color:#d97706;">
                                <span class="info-label-modern"><i class="fa-solid fa-hourglass-half" style="color:#d97706;"></i>Pending Verification</span>
                                <span class="info-value-modern mono text-amber-700">&#8377;<?= e((string)($elig['pending_alloc_amount'] ?? '0.00')) ?></span>
                            </div>
                            <div class="info-item-modern" style="border-left-color:<?= ((float)($elig['outstanding_amount'] ?? 0) > 0) ? '#dc2626' : '#059669' ?>;">
                                <span class="info-label-modern"><i class="fa-solid fa-scale-balanced"></i>Outstanding Balance</span>
                                <span class="info-value-modern mono <?= ((float)($elig['outstanding_amount'] ?? 0) > 0) ? 'text-rose-700' : 'text-emerald-700' ?>">&#8377;<?= e((string)($elig['outstanding_amount'] ?? '0.00')) ?></span>
                            </div>
                        </div>

                        <?php if (empty($payments)): ?>
                            <div class="empty-state">
                                <i class="fa-solid fa-receipt"></i>
                                <h4>No Payment Submissions</h4>
                                <p><?= !empty($elig['is_waived'])
                                    ? 'Certification fee waiver authorized (' . e($row['fee_waiver_reason'] ?: 'Waived') . ').'
                                    : 'No payment allocations have been recorded for this request yet.' ?></p>
                            </div>
                        <?php else: ?>
                            <div class="modern-table-container !mb-0">
                                <table class="modern-table">
                                    <thead>
                                        <tr>
                                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                                            <th>Payment / Receipt No.</th>
                                            <th>Method &amp; Ref</th>
                                            <th>Date</th>
                                            <th class="text-right">Allocated</th>
                                            <th>Status</th>
                                            <th class="table-col-actions text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($payments as $idx => $p):
                                            $pst = (string)$p['status'];
                                            $pstPill = match ($pst) {
                                                'verified'             => renderListingStatusPill('Verified', 'success'),
                                                'pending_verification' => renderListingStatusPill('Pending Verif.', 'warning'),
                                                'rejected'             => renderListingStatusPill('Rejected', 'danger'),
                                                default                => renderListingStatusPill(ucfirst($pst), 'muted'),
                                            };
                                            $mLabel = VALID_INSTITUTE_PAYMENT_METHODS[$p['payment_method']] ?? ucwords(str_replace('_', ' ', (string)$p['payment_method']));
                                        ?>
                                        <tr>
                                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $idx + 1 ?></td>
                                            <td class="font-mono font-bold text-xs text-slate-900">
                                                <?= e($p['payment_no']) ?>
                                                <?php if (!empty($p['receipt_no'])): ?>
                                                    <div class="text-[11px] font-medium text-emerald-700 mt-0.5"><?= e($p['receipt_no']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-xs text-slate-700">
                                                <?= e($mLabel) ?>
                                                <?php if (!empty($p['transaction_reference'])): ?>
                                                    <div class="text-[11px] font-mono text-slate-500 mt-0.5">Ref: <?= e($p['transaction_reference']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-xs text-slate-600"><?= e(date('d M Y', strtotime((string)$p['payment_date']))) ?></td>
                                            <td class="text-right font-mono font-bold text-xs text-slate-900">&#8377;<?= e(number_format((float)$p['allocated_amount'], 2)) ?></td>
                                            <td><?= $pstPill ?></td>
                                            <td class="table-col-actions text-right">
                                                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                                    <?php if (!empty($p['proof_path'])): ?>
                                                        <a href="../institute-payments/proof.php?id=<?= (int)$p['payment_id'] ?>" target="_blank" class="btn btn-xs btn-outline-secondary">
                                                            <i class="fas fa-paperclip"></i> <span>Proof</span>
                                                        </a>
                                                    <?php endif; ?>
                                                    <?php if ($pst === 'verified'): ?>
                                                        <a href="../institute-payments/receipt.php?id=<?= (int)$p['payment_id'] ?>" target="_blank" class="btn btn-xs btn-outline-success">
                                                            <i class="fas fa-receipt"></i> <span>Receipt</span>
                                                        </a>
                                                    <?php elseif ($pst === 'pending_verification' && $canPayMgr): ?>
                                                        <a href="verify_payment.php?request_id=<?= $reqId ?>&payment_id=<?= (int)$p['payment_id'] ?>" class="btn btn-xs btn-success">
                                                            <i class="fas fa-receipt mr-1"></i>Verify Payment
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <div class="cards-grid">
                                <?php foreach ($payments as $idx => $p):
                                    $pst = (string)$p['status'];
                                    $pstPill = match ($pst) {
                                        'verified'             => renderListingStatusPill('Verified', 'success'),
                                        'pending_verification' => renderListingStatusPill('Pending Verif.', 'warning'),
                                        'rejected'             => renderListingStatusPill('Rejected', 'danger'),
                                        default                => renderListingStatusPill(ucfirst($pst), 'muted'),
                                    };
                                    $mLabel = VALID_INSTITUTE_PAYMENT_METHODS[$p['payment_method']] ?? ucwords(str_replace('_', ' ', (string)$p['payment_method']));
                                ?>
                                <div class="mv-booking-card-wrapper">
                                    <div class="mv-booking-card">
                                        <div class="mv-card-header">
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-2">
                                                    <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $idx + 1 ?></span>
                                                    <span class="mv-card-title font-mono truncate"><?= e($p['payment_no']) ?></span>
                                                </div>
                                                <div class="mv-card-sub"><?= e(date('d M Y', strtotime((string)$p['payment_date']))) ?> &bull; <?= e($mLabel) ?></div>
                                            </div>
                                            <?= $pstPill ?>
                                        </div>
                                        <div class="mv-card-meta-grid">
                                            <div class="mv-meta-item">
                                                <span class="mv-meta-label">Allocated</span>
                                                <span class="mv-meta-val font-mono font-bold">&#8377;<?= e(number_format((float)$p['allocated_amount'], 2)) ?></span>
                                            </div>
                                            <?php if (!empty($p['receipt_no'])): ?>
                                            <div class="mv-meta-item">
                                                <span class="mv-meta-label">Receipt</span>
                                                <span class="mv-meta-val font-mono text-emerald-700"><?= e($p['receipt_no']) ?></span>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="mv-card-actions justify-end gap-2">
                                            <?php if (!empty($p['proof_path'])): ?>
                                                <a href="../institute-payments/proof.php?id=<?= (int)$p['payment_id'] ?>" target="_blank" class="btn btn-xs btn-outline-secondary">Proof</a>
                                            <?php endif; ?>
                                            <?php if ($pst === 'verified'): ?>
                                                <a href="../institute-payments/receipt.php?id=<?= (int)$p['payment_id'] ?>" target="_blank" class="btn btn-xs btn-outline-success">Receipt</a>
                                            <?php elseif ($pst === 'pending_verification' && $canPayMgr): ?>
                                                <a href="verify_payment.php?request_id=<?= $reqId ?>&payment_id=<?= (int)$p['payment_id'] ?>" class="btn btn-xs btn-success">Verify Payment</a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            <?php else: ?>
                <!-- Tab: Activity History -->
                <div class="info-card">
                    <div class="card-header-modern">
                        <div class="card-title-section">
                            <div class="card-icon-modern amber"><i class="fa-solid fa-clock-rotate-left"></i></div>
                            <h3 class="card-title-modern">Activity &amp; Audit History</h3>
                        </div>
                        <div class="card-badge"><?= count($activities) ?> Event(s)</div>
                    </div>
                    <div class="card-body-modern">
                        <?php if (empty($activities)): ?>
                            <div class="empty-state">
                                <i class="fa-solid fa-clock-rotate-left"></i>
                                <h4>No Audit Activity Yet</h4>
                                <p>No administrative audit log entries have been recorded for this request yet.</p>
                            </div>
                        <?php else: ?>
                            <div class="project-list">
                                <?php foreach ($activities as $act): ?>
                                    <div class="project-item">
                                        <div class="min-w-0">
                                            <div class="project-name"><?= e(ucwords(str_replace('_', ' ', (string)$act['action']))) ?></div>
                                            <div class="project-meta-info"><?= e((string)$act['summary']) ?></div>
                                        </div>
                                        <div class="project-actions text-xs text-slate-500 flex-col items-end">
                                            <span class="font-semibold text-slate-700"><?= e((string)($act['admin_name'] ?: 'System')) ?></span>
                                            <span class="font-mono text-[11px]"><?= e(date('d M Y, h:i A', strtotime((string)$act['created_at']))) ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($elig['can_request_correction'])): ?>
    <div class="modal fade" id="rvCorrectionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content rounded-4 border-0 shadow-lg">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="request_id" value="<?= $reqId ?>" />
                <input type="hidden" name="action" value="correction_required" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-slate-900">Request Corrections</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-xs">
                    <label class="form-label font-semibold text-slate-700 mb-1">Correction Instructions <span class="text-rose-600">*</span></label>
                    <textarea name="correction_notes" rows="3" required class="form-control form-control-sm"><?= e((string)($row['correction_notes'] ?? '')) ?></textarea>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-warning">Return for Correction</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($elig['can_reject'])): ?>
    <div class="modal fade" id="rvRejectModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content rounded-4 border-0 shadow-lg">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="request_id" value="<?= $reqId ?>" />
                <input type="hidden" name="action" value="reject" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-slate-900">Reject Certificate Request</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-xs">
                    <label class="form-label font-semibold text-slate-700 mb-1">Rejection Reason <span class="text-rose-600">*</span></label>
                    <textarea name="reason" rows="3" required class="form-control form-control-sm"></textarea>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-danger">Confirm Rejection</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
