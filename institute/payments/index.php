<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$view   = trim((string)($_GET['view'] ?? 'overview'));
$status = trim((string)($_GET['status'] ?? ($view === 'receipts' ? 'verified' : 'all')));
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 20;

$stats       = getInstitutePaymentStats(INSTITUTE_CENTRE_ID);
$outstanding = getInstituteOutstandingRequests(INSTITUTE_CENTRE_ID);
$payments    = listInstitutePayments(['centre_id' => INSTITUTE_CENTRE_ID, 'status' => $status], $page, $limit);
$rows        = $payments['rows'];

$flashOk  = flashGet('inst_pay_ok');
$flashErr = flashGet('inst_pay_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Payments — <?= e($__instCentre['centre_name'] ?? 'Institute Portal') ?></title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap justify-between items-center gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Certification Fees &amp; Finance</div>
            <h1 class="page-title">Institute Certification Payments</h1>
        </div>
        <?php if (!instituteIsReadOnly()): ?>
        <a href="<?= e(instituteUrl('payments/submit.php')) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">
            <i class="fas fa-plus mr-1"></i> Submit Payment
        </a>
        <?php endif; ?>
    </div>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4 text-xs">
        <div class="glass-card p-3"><div class="text-slate-500">Total Submissions</div><div class="text-xl font-bold"><?= (int)$stats['total_count'] ?></div></div>
        <div class="glass-card p-3"><div class="text-amber-600">Pending Verification</div><div class="text-xl font-bold"><?= (int)$stats['pending_count'] ?> (&#8377;<?= number_format((float)$stats['pending_amount'], 0) ?>)</div></div>
        <div class="glass-card p-3"><div class="text-emerald-600">Verified Payments</div><div class="text-xl font-bold text-emerald-700">&#8377;<?= number_format((float)$stats['verified_amount'], 2) ?></div></div>
        <div class="glass-card p-3"><div class="text-rose-600">Outstanding Fees</div><div class="text-xl font-bold text-rose-700">&#8377;<?= number_format((float)$stats['outstanding_amount'], 2) ?></div></div>
    </div>

    <?php if ($view === 'outstanding'): ?>
    <div class="glass-card">
        <h5 class="font-bold text-sm mb-3">Outstanding Certificate Request Fees</h5>
        <?php if (empty($outstanding)): ?>
            <p class="text-slate-500 text-xs">All submitted certificate request fees are fully verified or waived.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle text-xs">
                    <thead><tr><th>Request</th><th>Student</th><th>Course</th><th>Total Fee</th><th>Verified</th><th>Pending Submitted</th><th>Outstanding Due</th></tr></thead>
                    <tbody>
                        <?php foreach ($outstanding as $o): ?>
                        <tr>
                            <td class="font-mono font-bold"><?= e($o['request_no']) ?></td>
                            <td><?= e($o['student_name']) ?> (<?= e($o['student_code']) ?>)</td>
                            <td><?= e($o['course_title']) ?></td>
                            <td>&#8377;<?= number_format((float)$o['certification_fee'], 2) ?></td>
                            <td class="text-emerald-700">&#8377;<?= number_format((float)$o['verified_paid'], 2) ?></td>
                            <td class="text-sky-700">&#8377;<?= number_format((float)$o['submitted_pending'], 2) ?></td>
                            <td class="font-bold text-rose-700">&#8377;<?= number_format((float)$o['outstanding_amount'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="glass-card">
        <h5 class="font-bold text-sm mb-3"><?= $view === 'receipts' ? 'Verified Payment Receipts' : 'Payment History' ?></h5>
        <?php if (empty($rows)): ?>
            <div class="py-10 text-center text-slate-500">No payments submitted yet.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle text-xs">
                    <thead><tr><th>Payment No.</th><th>Amount</th><th>Method &amp; Ref</th><th>Date</th><th>Status</th><th class="text-end">Receipt / Proof</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $pid = (int)$r['id'];
                            $st  = (string)$r['status'];
                        ?>
                        <tr>
                            <td class="font-mono font-bold"><?= e($r['payment_no']) ?></td>
                            <td class="font-bold">&#8377;<?= number_format((float)$r['amount'], 2) ?></td>
                            <td><?= e($r['payment_method']) ?> • <span class="font-mono"><?= e($r['transaction_reference'] ?: '—') ?></span></td>
                            <td><?= e($r['payment_date']) ?></td>
                            <td>
                                <span class="badge <?= $st === 'verified' ? 'bg-emerald-100 text-emerald-800' : ($st === 'pending_verification' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') ?>">
                                    <?= e(ucwords(str_replace('_', ' ', $st))) ?>
                                </span>
                                <?php if (!empty($r['rejection_reason'])): ?>
                                    <div class="text-rose-700 mt-1"><?= e($r['rejection_reason']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($st === 'verified' && !empty($r['receipt_no'])): ?>
                                    <a href="<?= e(instituteUrl('payments/receipt.php?id=' . $pid)) ?>" target="_blank" class="btn btn-sm btn-outline-success"><i class="fas fa-receipt mr-1"></i> <?= e($r['receipt_no']) ?></a>
                                <?php endif; ?>
                                <?php if (!empty($r['proof_path'])): ?>
                                    <a href="<?= e(instituteUrl('payments/proof.php?id=' . $pid)) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">Proof</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
