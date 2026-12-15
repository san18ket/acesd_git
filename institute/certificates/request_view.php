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

$certViewUrl = ($st === 'issued' && !empty($row['certificate_id']))
    ? instituteUrl('certificates/view.php?id=' . (int)$row['certificate_id'])
    : '';
$certDlUrl   = $certViewUrl !== '' ? $certViewUrl . '&download=1' : '';

$canMakePayment = ($outstMinor > 0 && $st !== 'rejected' && $st !== 'issued' && empty($elig['is_payment_settled']) && ($elig['primary_action_key'] ?? '') !== 'verify_payment' && !instituteIsReadOnly());

$hdrActions = '<a href="' . e(instituteUrl('certificates/requests.php')) . '" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back to Requests</span></a>';
if ($certViewUrl !== '') {
    $hdrActions .= '<a href="' . e($certViewUrl) . '" target="_blank" class="btn btn-outline"><i class="fas fa-award text-emerald-600"></i><span>View Certificate</span></a>'
                 . '<a href="' . e($certDlUrl) . '" target="_blank" class="btn btn-primary"><i class="fas fa-download"></i><span>Download Certificate</span></a>';
} elseif ($canMakePayment) {
    $hdrActions .= '<a href="' . e(instituteUrl('payments/submit.php')) . '" class="btn btn-primary"><i class="fas fa-indian-rupee-sign"></i><span>Make Payment</span></a>';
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

    <?= renderListingMobileHeader([
        'title'       => (string)$row['request_no'],
        'back_url'    => instituteUrl('certificates/requests.php'),
        'show_search' => false,
        'action_html' => $certDlUrl !== ''
            ? '<a href="' . e($certDlUrl) . '" target="_blank" class="mv-add-btn"><i class="fas fa-download"></i><span>Certificate</span></a>'
            : ($canMakePayment ? '<a href="' . e(instituteUrl('payments/submit.php')) . '" class="mv-add-btn"><i class="fas fa-rupee-sign"></i><span>Pay Fee</span></a>' : ''),
    ]) ?>

    <?= renderListingPageHeader([
        'title'       => 'Certificate Request ' . (string)$row['request_no'],
        'description' => (string)$row['student_name'] . ' (' . (string)$row['student_code'] . ') • ' . (string)$row['course_name'],
        'icon'        => 'fas fa-file-signature',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('dashboard.php')],
            ['label' => 'Certificates'],
            ['label' => 'Requests', 'url' => instituteUrl('certificates/requests.php')],
            ['label' => (string)$row['request_no']],
        ],
        'actions'     => $hdrActions,
    ]) ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><i class="fas fa-check-circle mr-1"></i> <?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><i class="fas fa-exclamation-triangle mr-1"></i> <?= e($flashErr) ?></div><?php endif; ?>

    <div class="vd-grid mb-4">
        <div class="vd-card">
            <div class="vd-card-title"><i class="fas fa-user-graduate text-sky-600"></i> Basic Information</div>
            <div class="vd-kv"><span class="vd-k">Request ID</span><span class="vd-v font-mono font-bold text-slate-900"><?= e($row['request_no']) ?></span></div>
            <div class="vd-kv">
                <span class="vd-k">Student</span>
                <span class="vd-v">
                    <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$row['student_id'])) ?>" class="text-sky-700 font-semibold hover:underline">
                        <?= e($row['student_name']) ?>
                    </a>
                </span>
            </div>
            <div class="vd-kv"><span class="vd-k">Student Code</span><span class="vd-v font-mono text-sky-700"><?= e($row['student_code']) ?></span></div>
            <div class="vd-kv"><span class="vd-k">Reg. / Enroll No.</span><span class="vd-v font-mono"><?= e(($row['sc_reg_no'] ?: $row['stu_reg_no'] ?: '—') . ' / ' . ($row['sc_enr_no'] ?: $row['stu_enr_no'] ?: '—')) ?></span></div>
            <div class="vd-kv"><span class="vd-k">Submitted On</span><span class="vd-v"><?= e(date('d M Y, h:i A', strtotime((string)$row['created_at']))) ?></span></div>
            <?php if (!empty($row['requested_by_username'])): ?>
            <div class="vd-kv"><span class="vd-k">Requested By</span><span class="vd-v"><?= e($row['requested_by_username']) ?></span></div>
            <?php endif; ?>
        </div>

        <div class="vd-card">
            <div class="vd-card-title"><i class="fas fa-book-open text-indigo-600"></i> Related Course &amp; Completion</div>
            <div class="vd-kv"><span class="vd-k">Course</span><span class="vd-v font-semibold"><?= e($row['course_name']) ?></span></div>
            <div class="vd-kv"><span class="vd-k">Course Code</span><span class="vd-v font-mono"><?= e($row['course_code'] ?: '—') ?></span></div>
            <div class="vd-kv"><span class="vd-k">Batch Code</span><span class="vd-v font-mono"><?= e($row['batch_code'] ?: '—') ?></span></div>
            <div class="vd-kv"><span class="vd-k">Completion Date</span><span class="vd-v"><?= e($row['completion_date'] ? date('d M Y', strtotime((string)$row['completion_date'])) : '—') ?></span></div>
            <div class="vd-kv"><span class="vd-k">Grade / Result</span><span class="vd-v font-semibold"><?= e($row['grade'] ?: '—') ?></span></div>
            <?php if (!empty($row['remarks'])): ?>
            <div class="vd-kv"><span class="vd-k">Institute Remarks</span><span class="vd-v text-slate-600"><?= e($row['remarks']) ?></span></div>
            <?php endif; ?>
        </div>

        <div class="vd-card">
            <div class="vd-card-title"><i class="fas fa-indian-rupee-sign text-emerald-600"></i> Financial Information</div>
            <div class="vd-kv"><span class="vd-k">Payment Status</span><span class="vd-v"><?= $payBadge ?></span></div>
            <div class="vd-kv"><span class="vd-k">Certification Fee</span><span class="vd-v font-mono font-bold">&#8377;<?= e((string)$elig['certification_fee']) ?></span></div>
            <div class="vd-kv"><span class="vd-k">Verified Paid</span><span class="vd-v font-mono font-bold text-emerald-700">&#8377;<?= e((string)$elig['verified_paid_amount']) ?></span></div>
            <div class="vd-kv"><span class="vd-k">Submitted (Unverified)</span><span class="vd-v font-mono text-amber-700">&#8377;<?= e((string)$elig['pending_alloc_amount']) ?></span></div>
            <div class="vd-kv"><span class="vd-k">Waived Amount</span><span class="vd-v font-mono text-purple-700">&#8377;<?= e((string)$elig['waived_amount']) ?></span></div>
            <div class="vd-kv"><span class="vd-k">Outstanding Balance</span><span class="vd-v font-mono font-bold <?= $outstMinor > 0 ? 'text-rose-700' : 'text-emerald-700' ?>">&#8377;<?= e((string)$elig['outstanding_amount']) ?></span></div>
            <?php if (!empty($elig['is_waived']) && !empty($row['fee_waiver_reason'])): ?>
            <div class="vd-kv"><span class="vd-k">Waiver Reason</span><span class="vd-v text-purple-800"><?= e($row['fee_waiver_reason']) ?></span></div>
            <?php endif; ?>
        </div>

        <div class="vd-card">
            <div class="vd-card-title"><i class="fas fa-certificate text-amber-600"></i> Status &amp; Documents</div>
            <div class="vd-kv"><span class="vd-k">Request Status</span><span class="vd-v"><?= renderListingStatusPill($statusBadgeText, $statusBadgeTone) ?></span></div>
            <div class="vd-kv"><span class="vd-k">Stage Summary</span><span class="vd-v"><?= e($statusFullLabel) ?></span></div>
            <?php if (!empty($row['official_cert_code'])): ?>
            <div class="vd-kv"><span class="vd-k">Certificate ID</span><span class="vd-v font-mono font-bold text-emerald-700"><?= e($row['official_cert_code']) ?></span></div>
            <?php endif; ?>
            <?php if (!empty($row['cert_issue_date'])): ?>
            <div class="vd-kv"><span class="vd-k">Issued Date</span><span class="vd-v"><?= e(date('d M Y', strtotime((string)$row['cert_issue_date']))) ?></span></div>
            <?php endif; ?>
            <?php if (!empty($row['correction_notes'])): ?>
            <div class="vd-kv"><span class="vd-k">Correction Notes</span><span class="vd-v text-orange-700 font-medium"><?= e($row['correction_notes']) ?></span></div>
            <?php endif; ?>
            <?php if (!empty($row['rejection_reason'])): ?>
            <div class="vd-kv"><span class="vd-k">Rejection Reason</span><span class="vd-v text-rose-700 font-medium"><?= e($row['rejection_reason']) ?></span></div>
            <?php endif; ?>
            <div class="mt-3 pt-2.5 border-t border-slate-100 flex flex-wrap gap-2">
                <?php if ($certViewUrl !== ''): ?>
                    <a href="<?= e($certViewUrl) ?>" target="_blank" class="btn btn-sm btn-outline-success"><i class="fas fa-award mr-1"></i> View Certificate</a>
                    <a href="<?= e($certDlUrl) ?>" target="_blank" class="btn btn-sm btn-success"><i class="fas fa-download mr-1"></i> Download Certificate</a>
                <?php elseif ($canMakePayment): ?>
                    <a href="<?= e(instituteUrl('payments/submit.php')) ?>" class="btn btn-sm btn-primary"><i class="fas fa-indian-rupee-sign mr-1"></i> Make Payment</a>
                <?php elseif ($st === 'correction_required' && !instituteIsReadOnly()): ?>
                    <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#resubmitModal"><i class="fas fa-edit mr-1"></i> Fix &amp; Resubmit</button>
                <?php endif; ?>
                <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$row['student_id'])) ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-user mr-1"></i> Student Profile</a>
            </div>
        </div>
    </div>

    <!-- Payment Submissions & Allocations for this Request -->
    <div class="glass-card mb-4">
        <div class="flex flex-wrap justify-between items-center gap-2 mb-3">
            <h5 class="font-bold text-sm text-slate-900 mb-0">
                <i class="fas fa-receipt text-sky-600 mr-1.5"></i>Payment Submissions &amp; Allocations
            </h5>
            <?php if ($canMakePayment): ?>
                <a href="<?= e(instituteUrl('payments/submit.php')) ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-plus mr-1"></i> Submit Payment</a>
            <?php endif; ?>
        </div>

        <?php if (empty($payments)): ?>
            <div class="py-5 text-center text-xs text-slate-500">
                <?= !empty($elig['is_waived'])
                    ? 'Certification fee has been authorized as a fee waiver (' . e($row['fee_waiver_reason'] ?: 'Waived') . ').'
                    : 'No payment submissions have been allocated to this certificate request yet.' ?>
            </div>
        <?php else: ?>
            <div class="modern-table-container !mb-0">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Payment No.</th>
                            <th>Method &amp; Ref</th>
                            <th>Payment Date</th>
                            <th>Allocated</th>
                            <th>Status</th>
                            <th class="table-col-actions text-right">Documents</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $p):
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
