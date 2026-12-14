<?php
declare(strict_types=1);

$requiredPermission = 'institute_payments_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$adminId = (int)($_SESSION['admin_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_pay_err', 'Security token invalid or expired.');
    } else {
        $act   = (string)($_POST['action'] ?? '');
        $payId = (int)($_POST['payment_id'] ?? 0);
        if ($act === 'verify' && $payId > 0) {
            $res = verifyInstitutePayment($payId, $adminId, trim((string)($_POST['remarks'] ?? '')));
            flashSet(!empty($res['success']) ? 'inst_pay_ok' : 'inst_pay_err', (string)($res['message'] ?? 'Payment verified.'));
        } elseif ($act === 'reject' && $payId > 0) {
            $res = rejectInstitutePayment($payId, $adminId, trim((string)($_POST['rejection_reason'] ?? '')));
            flashSet(!empty($res['success']) ? 'inst_pay_ok' : 'inst_pay_err', (string)($res['message'] ?? 'Payment rejected.'));
        } elseif ($act === 'reverse' && $payId > 0) {
            $res = reverseInstitutePayment($payId, $adminId, trim((string)($_POST['reversal_reason'] ?? '')));
            flashSet(!empty($res['success']) ? 'inst_pay_ok' : 'inst_pay_err', (string)($res['message'] ?? 'Payment reversed.'));
        }
    }
    header('Location: index.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
    exit;
}

$view     = trim((string)($_GET['view'] ?? 'payments'));
$status   = trim((string)($_GET['status'] ?? ($view === 'receipts' ? 'verified' : 'all')));
$centreId = (int)($_GET['centre_id'] ?? 0);
$search   = trim((string)($_GET['search'] ?? ''));
$page     = max(1, (int)($_GET['page'] ?? 1));
$limit    = 20;

$stats = getInstitutePaymentStats(null);
$centresList = getPdo()->query("SELECT `id`, `centre_name`, `centre_code` FROM `centres` WHERE `centre_type` = 'authorised_centre' ORDER BY `centre_name` ASC")->fetchAll();

$outstandingRows = [];
$outTotalPages   = 1;
if ($view === 'outstanding') {
    $outRes = listCertificateRequests([
        'payment_pending' => true,
        'centre_id'       => $centreId,
        'search'          => $search,
    ], $page, $limit);
    $outstandingRows = $outRes['rows'];
    $outTotalPages   = max(1, (int)ceil($outRes['total'] / $limit));
}

$list = listInstitutePayments([
    'status'    => $status,
    'centre_id' => $centreId,
    'search'    => $search,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$flashOk  = flashGet('inst_pay_ok');
$flashErr = flashGet('inst_pay_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Institute Payments — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase" style="letter-spacing:.08em;">Finance &amp; Certification Revenue</div>
            <h1 class="page-title">External Institute Certification Payments</h1>
        </div>
    </div>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl"><?= e($flashErr) ?></div><?php endif; ?>

    <!-- Stats Row -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-4 text-xs">
        <a href="index.php" class="glass-card p-3 block no-underline"><div class="text-slate-500">Total Submissions</div><div class="text-xl font-bold"><?= (int)$stats['total_count'] ?></div></a>
        <a href="index.php?status=pending" class="glass-card p-3 block no-underline"><div class="text-amber-600">Pending Verification</div><div class="text-xl font-bold"><?= (int)$stats['pending_count'] ?> (&#8377;<?= number_format((float)$stats['pending_amount'], 0) ?>)</div></a>
        <a href="index.php?status=verified" class="glass-card p-3 block no-underline"><div class="text-emerald-600">Verified Revenue</div><div class="text-xl font-bold text-emerald-700">&#8377;<?= number_format((float)$stats['verified_amount'], 2) ?></div></a>
        <a href="index.php?status=rejected" class="glass-card p-3 block no-underline"><div class="text-rose-600">Rejected</div><div class="text-xl font-bold"><?= (int)$stats['rejected_count'] ?></div></a>
        <a href="index.php?view=outstanding" class="glass-card p-3 block no-underline"><div class="text-orange-600">Outstanding Fees</div><div class="text-xl font-bold text-orange-700">&#8377;<?= number_format((float)$stats['outstanding_amount'], 2) ?></div></a>
    </div>

    <!-- Filters -->
    <div class="glass-card mb-4">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <input type="hidden" name="view" value="<?= e($view) ?>" />
            <div class="md:col-span-4"><input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Payment No., Receipt No., Txn Ref, institute..." /></div>
            <div class="md:col-span-3">
                <select name="centre_id" class="form-select">
                    <option value="0">All Institutes</option>
                    <?php foreach ($centresList as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>" <?= $centreId === (int)$cl['id'] ? 'selected' : '' ?>><?= e($cl['centre_name']) ?> (<?= e($cl['centre_code'] ?? '') ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-3">
                <select name="status" class="form-select">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Payment Statuses</option>
                    <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending Verification</option>
                    <option value="verified" <?= $status === 'verified' ? 'selected' : '' ?>>Verified</option>
                    <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                    <option value="reversed" <?= $status === 'reversed' ? 'selected' : '' ?>>Reversed</option>
                </select>
            </div>
            <div class="md:col-span-2 flex gap-2">
                <button type="submit" class="btn btn-primary flex-1" style="background:#002d54;border-color:#002d54;">Filter</button>
                <a href="index.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <?php if ($view === 'outstanding'): ?>
    <div class="glass-card">
        <h5 class="font-bold mb-3">Outstanding Certificate Request Fees</h5>
        <?php if (empty($outstandingRows)): ?>
            <p class="text-slate-500 text-sm">No unpaid or partially paid certificate requests.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle text-xs">
                    <thead><tr><th>Request</th><th>Institute</th><th>Student &amp; Course</th><th>Fee</th><th>Verified</th><th>Outstanding</th></tr></thead>
                    <tbody>
                        <?php foreach ($outstandingRows as $or):
                            $outstStr = (string)($or['outstanding_amount'] ?? minorUnitsToDecimal(max(0, moneyToMinorUnits((string)$or['certification_fee']) - moneyToMinorUnits((string)$or['verified_paid']))));
                        ?>
                        <tr>
                            <td class="font-mono font-bold"><?= e($or['request_no']) ?></td>
                            <td><?= e($or['centre_name']) ?> (<?= e($or['centre_code'] ?? '') ?>)</td>
                            <td><?= e($or['student_name']) ?> — <?= e($or['course_title']) ?></td>
                            <td>&#8377;<?= number_format((float)$or['certification_fee'], 2) ?></td>
                            <td class="text-emerald-700">&#8377;<?= number_format((float)$or['verified_paid'], 2) ?></td>
                            <td class="font-bold text-rose-700">&#8377;<?= e($outstStr) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($outTotalPages > 1): ?>
            <nav class="mt-4 flex justify-center gap-1">
                <?php for ($p = 1; $p <= $outTotalPages; $p++): ?>
                <a href="index.php?<?= e(http_build_query(['view' => $view, 'status' => $status, 'centre_id' => $centreId, 'search' => $search, 'page' => $p])) ?>" class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-outline-secondary' ?>"><?= $p ?></a>
                <?php endfor; ?>
            </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="glass-card">
        <?php if (empty($rows)): ?>
            <div class="py-10 text-center text-slate-500">No institute payments found.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle text-xs">
                    <thead>
                        <tr>
                            <th>Payment / Receipt</th>
                            <th>Institute</th>
                            <th>Amount &amp; Method</th>
                            <th>Allocations &amp; Proof</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $p):
                            $pid = (int)$p['id'];
                            $st  = (string)$p['status'];
                            $fullPay = getInstitutePaymentById($pid, null);
                            $allocs  = $fullPay ? $fullPay['allocations'] : [];
                        ?>
                        <tr>
                            <td>
                                <div class="font-mono font-bold"><?= e($p['payment_no']) ?></div>
                                <?php if (!empty($p['receipt_no'])): ?>
                                    <div class="font-mono text-emerald-700"><?= e($p['receipt_no']) ?></div>
                                <?php endif; ?>
                                <div class="text-slate-500">Paid: <?= e($p['payment_date']) ?></div>
                            </td>
                            <td>
                                <a href="../centres/details.php?id=<?= (int)$p['centre_id'] ?>" class="font-semibold text-slate-900 no-underline"><?= e($p['centre_name']) ?></a>
                                <div class="font-mono text-sky-700"><?= e($p['centre_code'] ?? '') ?></div>
                            </td>
                            <td>
                                <div class="text-sm font-bold">&#8377;<?= number_format((float)$p['amount'], 2) ?></div>
                                <div><?= e($p['payment_method']) ?> • Ref: <span class="font-mono"><?= e($p['transaction_reference'] ?: 'N/A') ?></span></div>
                            </td>
                            <td>
                                <?php foreach ($allocs as $al): ?>
                                    <div><span class="font-mono"><?= e($al['request_no']) ?></span> (<?= e($al['student_name']) ?>): &#8377;<?= number_format((float)$al['allocated_amount'], 2) ?></div>
                                <?php endforeach; ?>
                                <?php if (!empty($p['proof_path'])): ?>
                                    <a href="proof.php?id=<?= $pid ?>" target="_blank" class="text-sky-700 underline mt-1 inline-block"><i class="fas fa-paperclip mr-1"></i> View Payment Proof</a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $st === 'verified' ? 'bg-emerald-100 text-emerald-800' : ($st === 'pending_verification' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') ?>">
                                    <?= e(ucwords(str_replace('_', ' ', $st))) ?>
                                </span>
                                <?php if (!empty($p['rejection_reason'])): ?>
                                    <div class="text-rose-700 mt-1"><?= e($p['rejection_reason']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="inline-flex flex-wrap gap-1 justify-end">
                                    <?php if ($st === 'pending_verification'): ?>
                                        <form method="POST" class="inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="verify" />
                                            <input type="hidden" name="payment_id" value="<?= $pid ?>" />
                                            <button type="submit" class="btn btn-sm btn-success">Verify</button>
                                        </form>
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rejectPayModal" data-id="<?= $pid ?>" data-no="<?= e($p['payment_no']) ?>">Reject</button>
                                    <?php elseif ($st === 'verified'): ?>
                                        <a href="receipt.php?id=<?= $pid ?>" target="_blank" class="btn btn-sm btn-outline-primary"><i class="fas fa-receipt mr-1"></i> Receipt</a>
                                        <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#reversePayModal" data-id="<?= $pid ?>" data-no="<?= e($p['payment_no']) ?>">Reverse</button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($totalPages > 1): ?>
            <nav class="mt-4 flex justify-center gap-1">
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <a href="index.php?<?= e(http_build_query(['view' => $view, 'status' => $status, 'centre_id' => $centreId, 'search' => $search, 'page' => $p])) ?>" class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-outline-secondary' ?>"><?= $p ?></a>
                <?php endfor; ?>
            </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Reject Modal -->
    <div class="modal fade" id="rejectPayModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog"><form method="POST" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="reject" />
            <input type="hidden" name="payment_id" id="rejPayId" />
            <div class="modal-header"><h5 class="modal-title">Reject Payment (<span id="rejPayNo"></span>)</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body"><textarea name="rejection_reason" rows="3" required class="form-control" placeholder="Reason for rejecting this submitted payment..."></textarea></div>
            <div class="modal-footer"><button type="submit" class="btn btn-danger">Confirm Rejection</button></div>
        </form></div>
    </div>

    <!-- Reverse Modal -->
    <div class="modal fade" id="reversePayModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog"><form method="POST" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="reverse" />
            <input type="hidden" name="payment_id" id="revPayId" />
            <div class="modal-header"><h5 class="modal-title">Reverse Verified Payment (<span id="revPayNo"></span>)</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body"><textarea name="reversal_reason" rows="3" required class="form-control" placeholder="Documented reversal reason for financial audit log..."></textarea></div>
            <div class="modal-footer"><button type="submit" class="btn btn-warning">Record Reversal</button></div>
        </form></div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    ['rejectPayModal:rejPayId:rejPayNo', 'reversePayModal:revPayId:revPayNo'].forEach(spec => {
        const [mid, idEl, noEl] = spec.split(':');
        document.getElementById(mid)?.addEventListener('show.bs.modal', ev => {
            document.getElementById(idEl).value = ev.relatedTarget.getAttribute('data-id') || '';
            document.getElementById(noEl).textContent = ev.relatedTarget.getAttribute('data-no') || '';
        });
    });
    </script>
</body>
</html>
