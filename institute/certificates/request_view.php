<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$reqId = (int)($_GET['id'] ?? $_POST['request_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('certificates/request_view.php?id=' . $reqId));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_creq_view_err', 'Security token invalid or expired.');
    } else {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'resubmit' && $reqId > 0) {
            $res = resubmitCorrectedCertificateRequest(
                $reqId,
                INSTITUTE_CENTRE_ID,
                $_POST,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
            );
            flashSet(!empty($res['success']) ? 'inst_creq_view_ok' : 'inst_creq_view_err', (string)($res['message'] ?? 'Updated.'));
        }
    }
    header('Location: ' . instituteUrl('certificates/request_view.php?id=' . $reqId));
    exit;
}

$row = $reqId > 0 ? getCertificateRequestById($reqId, INSTITUTE_CENTRE_ID) : null;
if (!$row) {
    http_response_code(403);
    exit('Certificate request not found under your Authorized Training Institute.');
}

$elig       = $row['eligibility'] ?? evaluateCertificateRequestEligibility($row);
$st         = (string)$row['status'];
$effPay     = (string)$elig['effective_payment_status'];
$payMeta    = getCertificatePaymentStatusMeta($effPay);
$outstMinor = (int)($elig['outstanding_minor'] ?? 0);
$payments   = getCertificateRequestPaymentHistory($reqId);

if ($st === 'issued') {
    $statusBadgeText  = 'Issued';
    $statusBadgeTone  = 'success';
    $statusFullLabel  = 'Certificate Issued';
} elseif ($st === 'rejected') {
    $statusBadgeText  = 'Rejected';
    $statusBadgeTone  = 'danger';
    $statusFullLabel  = 'Rejected';
} elseif ($st === 'correction_required') {
    $statusBadgeText  = 'Correction Required';
    $statusBadgeTone  = 'warning';
    $statusFullLabel  = 'Correction Required';
} elseif (!empty($elig['is_payment_settled'])) {
    $statusBadgeText  = 'Awaiting Certificate';
    $statusBadgeTone  = 'info';
    $statusFullLabel  = 'Awaiting Certificate';
} elseif (($elig['primary_action_key'] ?? '') === 'verify_payment') {
    $statusBadgeText  = 'Awaiting Verif.';
    $statusBadgeTone  = 'warning';
    $statusFullLabel  = 'Awaiting Payment Verification';
} else {
    $statusBadgeText  = 'Payment Due';
    $statusBadgeTone  = 'danger';
    $statusFullLabel  = 'Payment Pending';
}

$payBadge = match ($effPay) {
    'verified_paid'     => renderListingStatusPill('Paid', 'success'),
    'payment_submitted' => renderListingStatusPill('Unverified', 'warning'),
    'partially_paid'    => renderListingStatusPill('Partial', 'warning'),
    'fee_waived'        => renderListingStatusPill('Waived', 'purple'),
    'rejected_payment'  => renderListingStatusPill('Rejected', 'danger'),
    default             => renderListingStatusPill('Unpaid', 'danger'),
};

$certTok = trim((string)($row['official_verification_token'] ?? ''));
$certVerifyUrl = ($st === 'issued' && !empty($row['official_cert_code']))
    ? (($certTok !== '' && isValidVerificationTokenFormat($certTok))
        ? buildCertificateVerificationUrl($certTok, true)
        : appUrl('verify-certificate.php?id=' . urlencode((string)$row['official_cert_code'])))
    : '';
$payPageUrl    = instituteUrl('payments/pay.php?request_id=' . $reqId);

$canMakePayment = ($outstMinor > 0 && $st !== 'rejected' && $st !== 'issued' && empty($elig['is_payment_settled']) && ($elig['primary_action_key'] ?? '') !== 'verify_payment' && !instituteIsReadOnly());

$hdrActions = '<a href="' . e(instituteUrl('certificates/requests.php')) . '" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back to Requests</span></a>';
if ($certVerifyUrl !== '') {
    $hdrActions .= '<a href="' . e($certVerifyUrl) . '" target="_blank" class="btn btn-primary"><i class="fas fa-shield-check"></i><span>Public Verification</span></a>';
} elseif ($st !== 'rejected') {
    $hdrActions .= '<a href="' . e($payPageUrl) . '" class="btn btn-primary"><i class="fas fa-indian-rupee-sign"></i><span>Payment Details</span></a>';
}

$flashOk  = flashGet('inst_creq_view_ok');
$flashErr = flashGet('inst_creq_view_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Request <?= e($row['request_no']) ?> — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><i class="fas fa-check-circle mr-1"></i> <?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><i class="fas fa-exclamation-triangle mr-1"></i> <?= e($flashErr) ?></div><?php endif; ?>

    <div class="vapp-pms-wrap">
        <!-- Compact Header Banner -->
        <div class="client-header">
            <div class="header-content">
                <div class="header-with-actions">
                    <div class="header-title-section">
                        <div class="client-title-row">
                            <h1 class="client-title">Certificate Request <?= e($row['request_no']) ?></h1>
                            <span class="header-status-pill <?= $statusBadgeTone === 'success' ? 'is-success' : ($statusBadgeTone === 'danger' ? 'is-danger' : 'is-warning') ?>"><?= e($statusBadgeText) ?></span>
                        </div>
                        <div class="client-meta">
                            <span class="client-meta-item">
                                <i class="fa-solid fa-user-graduate"></i>
                                <span><?= e($row['student_name']) ?> (<?= e($row['student_code']) ?>)</span>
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
                    <div class="action-buttons">
                        <?php if ($certVerifyUrl !== ''): ?>
                            <a href="<?= e($certVerifyUrl) ?>" target="_blank" class="vapp-btn-action is-approve">
                                <i class="fa-solid fa-shield-halved"></i>
                                <span>Public Verification</span>
                            </a>
                        <?php elseif ($st !== 'rejected'): ?>
                            <a href="<?= e($payPageUrl) ?>" class="vapp-btn-action is-approve">
                                <i class="fa-solid fa-indian-rupee-sign"></i>
                                <span>Payment Details</span>
                            </a>
                        <?php endif; ?>
                        <a href="<?= e(instituteUrl('certificates/requests.php')) ?>" class="vapp-btn-action">
                            <i class="fa-solid fa-arrow-left"></i>
                            <span>Back to Requests</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 1: Basic Information -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern client"><i class="fa-solid fa-user-graduate"></i></div>
                    <h3 class="card-title-modern">Basic Information</h3>
                </div>
                <div class="card-badge"><?= e($row['request_no']) ?></div>
            </div>
            <div class="card-body-modern">
                <div class="info-grid">
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-hashtag"></i>Request ID</span>
                        <span class="info-value-modern mono"><?= e($row['request_no']) ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-user"></i>Student</span>
                        <span class="info-value-modern">
                            <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$row['student_id'])) ?>"><?= e($row['student_name']) ?></a>
                        </span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-id-card"></i>Student Code</span>
                        <span class="info-value-modern mono"><?= e($row['student_code']) ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-id-badge"></i>Reg. / Enroll No.</span>
                        <span class="info-value-modern mono"><?= e(($row['sc_reg_no'] ?: $row['stu_reg_no'] ?: '—') . ' / ' . ($row['sc_enr_no'] ?: $row['stu_enr_no'] ?: '—')) ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-calendar-plus"></i>Submitted On</span>
                        <span class="info-value-modern"><?= e(date('d M Y, h:i A', strtotime((string)$row['created_at']))) ?></span>
                    </div>
                    <?php if (!empty($row['requested_by_username'])): ?>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-user-check"></i>Requested By</span>
                        <span class="info-value-modern"><?= e($row['requested_by_username']) ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Card 2: Course & Completion -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern contact"><i class="fa-solid fa-book-open"></i></div>
                    <h3 class="card-title-modern">Related Course &amp; Completion</h3>
                </div>
            </div>
            <div class="card-body-modern">
                <div class="info-grid">
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-book"></i>Course</span>
                        <span class="info-value-modern"><?= e($row['course_name']) ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-barcode"></i>Course Code</span>
                        <span class="info-value-modern mono"><?= e($row['course_code'] ?: '—') ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-layer-group"></i>Batch Code</span>
                        <span class="info-value-modern mono"><?= e($row['batch_code'] ?: '—') ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-calendar-check"></i>Completion Date</span>
                        <span class="info-value-modern"><?= e($row['completion_date'] ? date('d M Y', strtotime((string)$row['completion_date'])) : '—') ?></span>
                    </div>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-award"></i>Grade / Result</span>
                        <span class="info-value-modern"><?= e($row['grade'] ?: '—') ?></span>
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
                <div><?= $payBadge ?></div>
            </div>
            <div class="card-body-modern">
                <div class="info-grid">
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-receipt"></i>Certification Fee</span>
                        <span class="info-value-modern mono">&#8377;<?= e((string)$elig['certification_fee']) ?></span>
                    </div>
                    <div class="info-item-modern" style="border-left-color:#059669;">
                        <span class="info-label-modern"><i class="fa-solid fa-circle-check" style="color:#059669;"></i>Verified Paid</span>
                        <span class="info-value-modern mono text-emerald-700">&#8377;<?= e((string)$elig['verified_paid_amount']) ?></span>
                    </div>
                    <div class="info-item-modern" style="border-left-color:#d97706;">
                        <span class="info-label-modern"><i class="fa-solid fa-hourglass-half" style="color:#d97706;"></i>Submitted (Unverified)</span>
                        <span class="info-value-modern mono text-amber-700">&#8377;<?= e((string)$elig['pending_alloc_amount']) ?></span>
                    </div>
                    <div class="info-item-modern" style="border-left-color:#7c3aed;">
                        <span class="info-label-modern"><i class="fa-solid fa-hand-holding-heart" style="color:#7c3aed;"></i>Waived Amount</span>
                        <span class="info-value-modern mono text-purple-700">&#8377;<?= e((string)$elig['waived_amount']) ?></span>
                    </div>
                    <div class="info-item-modern" style="border-left-color:<?= $outstMinor > 0 ? '#dc2626' : '#059669' ?>;">
                        <span class="info-label-modern"><i class="fa-solid fa-scale-balanced"></i>Outstanding Balance</span>
                        <span class="info-value-modern mono <?= $outstMinor > 0 ? 'text-rose-700' : 'text-emerald-700' ?>">&#8377;<?= e((string)$elig['outstanding_amount']) ?></span>
                    </div>
                </div>
                <?php if (!empty($elig['is_waived']) && !empty($row['fee_waiver_reason'])): ?>
                <div class="address-box mt-4" style="border-left-color:#7c3aed;">
                    <div class="address-content">
                        <div class="box-subtitle">Waiver Reason</div>
                        <?= e($row['fee_waiver_reason']) ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Card 4: Status & Actions -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern projects"><i class="fa-solid fa-certificate"></i></div>
                    <h3 class="card-title-modern">Status &amp; Documents</h3>
                </div>
                <div><?= renderListingStatusPill($statusBadgeText, $statusBadgeTone) ?></div>
            </div>
            <div class="card-body-modern">
                <div class="info-grid">
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-clipboard-check"></i>Stage Summary</span>
                        <span class="info-value-modern"><?= e($statusFullLabel) ?></span>
                    </div>
                    <?php if (!empty($row['official_cert_code'])): ?>
                    <div class="info-item-modern" style="border-left-color:#059669;">
                        <span class="info-label-modern"><i class="fa-solid fa-certificate" style="color:#059669;"></i>Certificate ID</span>
                        <span class="info-value-modern mono text-emerald-700"><?= e($row['official_cert_code']) ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($row['cert_issue_date'])): ?>
                    <div class="info-item-modern">
                        <span class="info-label-modern"><i class="fa-solid fa-calendar-day"></i>Issued Date</span>
                        <span class="info-value-modern"><?= e(date('d M Y', strtotime((string)$row['cert_issue_date']))) ?></span>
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

                <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap gap-2">
                    <?php if ($st === 'issued' && !empty($row['official_cert_code']) && (int)($row['cert_shared_with_institute'] ?? 0) === 1 && (int)($row['cert_shared_centre_id'] ?? 0) === INSTITUTE_CENTRE_ID && strtolower((string)($row['cert_status'] ?? 'valid')) === 'valid'): ?>
                        <a href="<?= e(instituteUrl('certificates/view.php?id=' . urlencode((string)$row['official_cert_code']))) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;"><i class="fas fa-eye mr-1"></i> Preview Certificate</a>
                        <a href="<?= e(instituteUrl('certificates/print.php?id=' . urlencode((string)$row['official_cert_code']))) ?>" target="_blank" class="btn btn-sm btn-outline-success"><i class="fas fa-print mr-1"></i> Print Certificate</a>
                    <?php endif; ?>
                    <?php if ($certVerifyUrl !== ''): ?>
                        <a href="<?= e($certVerifyUrl) ?>" target="_blank" class="btn btn-sm btn-outline-success"><i class="fas fa-shield-check mr-1"></i> Public Verification</a>
                    <?php elseif ($st !== 'rejected' && $canMakePayment): ?>
                        <a href="<?= e($payPageUrl) ?>" class="btn btn-sm btn-primary"><i class="fas fa-indian-rupee-sign mr-1"></i> Payment Details</a>
                    <?php endif; ?>
                    <?php if ($st === 'correction_required' && !instituteIsReadOnly()): ?>
                        <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#resubmitModal"><i class="fas fa-edit mr-1"></i> Fix &amp; Resubmit</button>
                    <?php endif; ?>
                    <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$row['student_id'])) ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-user mr-1"></i> Student Profile</a>
                </div>
            </div>
        </div>

        <!-- Card 5: Payment Submissions & Allocations -->
        <div class="info-card">
            <div class="card-header-modern">
                <div class="card-title-section">
                    <div class="card-icon-modern creds"><i class="fa-solid fa-receipt"></i></div>
                    <h3 class="card-title-modern">Payment Submissions &amp; Allocations</h3>
                </div>
                <?php if ($canMakePayment): ?>
                    <a href="<?= e($payPageUrl) ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-plus mr-1"></i> Submit Payment</a>
                <?php endif; ?>
            </div>
            <div class="card-body-modern">
        <?php if (empty($payments)): ?>
            <div class="empty-state">
                <i class="fa-solid fa-receipt"></i>
                <h4>No Payments Allocated</h4>
                <p><?= !empty($elig['is_waived'])
                    ? 'Certification fee has been authorized as a fee waiver (' . e($row['fee_waiver_reason'] ?: 'Waived') . ').'
                    : 'No payment submissions have been allocated to this certificate request yet.' ?></p>
            </div>
        <?php else: ?>
            <div class="modern-table-container !mb-0">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <th>Payment No.</th>
                            <th>Method &amp; Ref</th>
                            <th>Payment Date</th>
                            <th>Allocated</th>
                            <th>Status</th>
                            <th class="table-col-actions text-right">Documents</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $idx => $p):
                            $srNo = $idx + 1;
                            $pst = (string)($p['status'] ?? '');
                            $pstPill = match ($pst) {
                                'verified'             => renderListingStatusPill('Verified', 'success'),
                                'pending_verification' => renderListingStatusPill('Pending Verif.', 'warning'),
                                'rejected'             => renderListingStatusPill('Rejected', 'danger'),
                                'reversed'             => renderListingStatusPill('Reversed', 'danger'),
                                default                => renderListingStatusPill(ucfirst($pst), 'muted'),
                            };
                        ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                            <td class="font-mono font-bold text-xs text-slate-900"><?= e($p['payment_no']) ?></td>
                            <td class="text-xs text-slate-700" title="Ref: <?= e($p['transaction_reference'] ?: 'N/A') ?>">
                                <?= e(strtoupper(str_replace('_', ' ', (string)$p['payment_method']))) ?> &bull; <span class="font-mono"><?= e($p['transaction_reference'] ?: 'N/A') ?></span>
                            </td>
                            <td class="text-xs text-slate-600"><?= e(date('d M Y', strtotime((string)$p['payment_date']))) ?></td>
                            <td class="font-mono font-bold text-xs text-slate-900">&#8377;<?= e(number_format((float)$p['allocated_amount'], 2)) ?></td>
                            <td><?= $pstPill ?></td>
                            <td class="table-col-actions text-right">
                                <div class="inline-flex items-center gap-1.5 justify-end">
                                    <?php if (!empty($p['proof_path'])): ?>
                                        <a href="<?= e(instituteUrl('payments/proof.php?id=' . (int)$p['payment_id'])) ?>" target="_blank" class="btn btn-xs btn-outline-secondary" title="View Payment Proof">
                                            <i class="fas fa-paperclip"></i> <span>Proof</span>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($pst === 'verified'): ?>
                                        <a href="<?= e(instituteUrl('payments/receipt.php?id=' . (int)$p['payment_id'])) ?>" target="_blank" class="btn btn-xs btn-outline-success" title="View Official Receipt">
                                            <i class="fas fa-receipt"></i> <span>Receipt</span>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($st === 'correction_required' && !instituteIsReadOnly()): ?>
    <div class="modal fade" id="resubmitModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog"><form method="POST" class="modal-content">
            <?= instituteCsrfField() ?>
            <input type="hidden" name="action" value="resubmit" />
            <input type="hidden" name="request_id" value="<?= (int)$row['id'] ?>" />
            <div class="modal-header"><h5 class="modal-title">Correct &amp; Resubmit Request</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body space-y-3">
                <div><label class="form-label text-xs font-bold">Completion Date</label><input type="date" name="completion_date" value="<?= e((string)$row['completion_date']) ?>" required class="form-control" /></div>
                <div><label class="form-label text-xs font-bold">Grade / Result</label><input type="text" name="grade" value="<?= e((string)($row['grade'] ?? '')) ?>" class="form-control" /></div>
                <div><label class="form-label text-xs font-bold">Updated Remarks</label><textarea name="remarks" rows="2" class="form-control"><?= e((string)($row['remarks'] ?? '')) ?></textarea></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Resubmit for Review</button></div>
        </form></div>
    </div>
    <?php endif; ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
