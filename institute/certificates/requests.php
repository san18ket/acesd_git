<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('certificates/requests.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_creqs_err', 'Security token invalid or expired.');
    } else {
        $reqId = (int)($_POST['request_id'] ?? 0);
        if ((string)($_POST['action'] ?? '') === 'resubmit' && $reqId > 0) {
            $res = resubmitCorrectedCertificateRequest(
                $reqId,
                INSTITUTE_CENTRE_ID,
                $_POST,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
            );
            flashSet(!empty($res['success']) ? 'inst_creqs_ok' : 'inst_creqs_err', (string)($res['message'] ?? 'Updated.'));
        }
    }
    header('Location: ' . instituteUrl('certificates/requests.php'));
    exit;
}

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 20;
$status = trim((string)($_GET['status'] ?? 'all'));
$search = trim((string)($_GET['search'] ?? ''));

$list = listCertificateRequests([
    'centre_id' => INSTITUTE_CENTRE_ID,
    'status'    => $status,
    'search'    => $search,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$flashOk  = flashGet('inst_creqs_ok') ?: flashGet('inst_creq_ok');
$flashErr = flashGet('inst_creqs_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Certificate Requests — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap justify-between items-center gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Certificate Management</div>
            <h1 class="page-title">Certificate Requests (<?= (int)$total ?>)</h1>
        </div>
        <div class="flex gap-2">
            <a href="<?= e(instituteUrl('certificates/request.php')) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">+ Request Certificate</a>
            <a href="<?= e(instituteUrl('payments/submit.php')) ?>" class="btn btn-sm btn-outline-success">Submit Fee Payment</a>
        </div>
    </div>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="glass-card">
        <?php if (empty($rows)): ?>
            <div class="py-10 text-center text-slate-500">No certificate requests found.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle text-xs">
                    <thead><tr><th>Request No.</th><th>Student &amp; Course</th><th>Completion</th><th>Fee / Paid / Outst</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $elig       = $r['eligibility'] ?? evaluateCertificateRequestEligibility($r);
                            $feeStr     = (string)$elig['certification_fee'];
                            $paidStr    = (string)$elig['verified_paid_amount'];
                            $waivedStr  = (string)$elig['waived_amount'];
                            $outstStr   = (string)$elig['outstanding_amount'];
                            $waived     = (bool)$elig['is_waived'];
                            $outstMinor = (int)$elig['outstanding_minor'];
                            $st         = (string)$r['status'];
                            $stMeta     = getCertificateRequestStatusMeta($st);
                            $payMeta    = getCertificatePaymentStatusMeta((string)$elig['effective_payment_status']);
                        ?>
                        <tr>
                            <td>
                                <div class="font-mono font-bold"><?= e($r['request_no']) ?></div>
                                <div class="text-slate-500"><?= e(date('d M Y', strtotime((string)$r['created_at']))) ?></div>
                            </td>
                            <td>
                                <div class="font-bold"><?= e($r['student_name']) ?> (<?= e($r['student_code']) ?>)</div>
                                <div><?= e($r['course_title']) ?></div>
                            </td>
                            <td><?= e($r['completion_date']) ?> (<?= e($r['grade'] ?: '—') ?>)</td>
                            <td class="font-mono">
                                <div>Fee: &#8377;<?= e($feeStr) ?></div>
                                <div class="text-emerald-700">Paid: &#8377;<?= e($paidStr) ?></div>
                                <?php if ($waived): ?>
                                    <div class="text-purple-700">Waived: &#8377;<?= e($waivedStr) ?></div>
                                <?php endif; ?>
                                <?php if ($outstMinor > 0): ?>
                                    <div class="text-rose-700 font-bold">Due: &#8377;<?= e($outstStr) ?></div>
                                <?php else: ?>
                                    <div class="text-slate-400">Due: &#8377;0.00</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="flex flex-col gap-1 items-start">
                                    <span class="badge <?= e($stMeta['badge']) ?>"><?= e($stMeta['label']) ?></span>
                                    <span class="badge <?= e($payMeta['badge']) ?>"><?= e($payMeta['label']) ?></span>
                                </div>
                                <?php if ($waived && !empty($r['fee_waiver_reason'])): ?>
                                    <div class="text-purple-700 mt-1">Waiver: <?= e($r['fee_waiver_reason']) ?></div>
                                <?php endif; ?>
                                <?php if ($st === 'correction_required' && !empty($r['correction_notes'])): ?>
                                    <div class="text-orange-700 mt-1">Note: <?= e($r['correction_notes']) ?></div>
                                <?php elseif ($st === 'rejected' && !empty($r['rejection_reason'])): ?>
                                    <div class="text-rose-700 mt-1">Reason: <?= e($r['rejection_reason']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($st === 'issued' && !empty($r['certificate_id'])): ?>
                                    <a href="<?= e(instituteUrl('certificates/view.php?id=' . (int)$r['certificate_id'])) ?>" target="_blank" class="btn btn-sm btn-success">
                                        <i class="fas fa-award mr-1"></i> View / Download
                                    </a>
                                <?php elseif ($st === 'correction_required' && !instituteIsReadOnly()): ?>
                                    <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#resubmitModal"
                                        data-id="<?= (int)$r['id'] ?>" data-date="<?= e($r['completion_date']) ?>" data-grade="<?= e($r['grade']) ?>" data-remarks="<?= e($r['remarks']) ?>">
                                        Fix &amp; Resubmit
                                    </button>
                                <?php elseif ($outstMinor > 0 && in_array($st, ['pending', 'under_review'], true) && !instituteIsReadOnly()): ?>
                                    <a href="<?= e(instituteUrl('payments/submit.php')) ?>" class="btn btn-sm btn-outline-primary">Pay Fee</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= renderInstitutePagination('certificates/requests.php', ['status' => $status, 'search' => $search], $page, $totalPages) ?>
        <?php endif; ?>
    </div>

    <!-- Correction Resubmit Modal -->
    <div class="modal fade" id="resubmitModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog"><form method="POST" class="modal-content">
            <?= instituteCsrfField() ?>
            <input type="hidden" name="action" value="resubmit" />
            <input type="hidden" name="request_id" id="resubReqId" />
            <div class="modal-header"><h5 class="modal-title">Correct &amp; Resubmit Request</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body space-y-3">
                <div><label class="form-label text-xs font-bold">Completion Date</label><input type="date" name="completion_date" id="resubDate" required class="form-control" /></div>
                <div><label class="form-label text-xs font-bold">Grade / Result</label><input type="text" name="grade" id="resubGrade" class="form-control" /></div>
                <div><label class="form-label text-xs font-bold">Updated Remarks</label><textarea name="remarks" id="resubRemarks" rows="2" class="form-control"></textarea></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Resubmit for Review</button></div>
        </form></div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    document.getElementById('resubmitModal')?.addEventListener('show.bs.modal', ev => {
        const b = ev.relatedTarget;
        document.getElementById('resubReqId').value = b.getAttribute('data-id') || '';
        document.getElementById('resubDate').value = b.getAttribute('data-date') || '';
        document.getElementById('resubGrade').value = b.getAttribute('data-grade') || '';
        document.getElementById('resubRemarks').value = b.getAttribute('data-remarks') || '';
    });
    </script>
</body>
</html>
