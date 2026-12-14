<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

instituteAssertWritable(instituteUrl('payments/index.php'));

$outstanding = getInstituteOutstandingRequests(INSTITUTE_CENTRE_ID);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Security token invalid or expired.';
    } else {
        $proofFile = null;
        try {
            $proofFile = uploadInstitutePaymentProof('payment_proof');
            $allocInput = (array)($_POST['allocations'] ?? []);
            $res = submitInstitutePayment(
                INSTITUTE_CENTRE_ID,
                [
                    'amount'                => (string)($_POST['amount'] ?? '0'),
                    'payment_date'          => (string)($_POST['payment_date'] ?? date('Y-m-d')),
                    'payment_method'        => (string)($_POST['payment_method'] ?? 'UPI'),
                    'transaction_reference' => (string)($_POST['transaction_reference'] ?? ''),
                    'remarks'               => (string)($_POST['remarks'] ?? ''),
                    'allocations'           => $allocInput,
                ],
                $proofFile,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
            );
            if (!empty($res['success'])) {
                flashSet('inst_pay_ok', 'Payment ' . $res['payment_no'] . ' submitted successfully for ACESD verification.');
                header('Location: ' . instituteUrl('payments/index.php'));
                exit;
            }
            $error = (string)($res['message'] ?? 'Unable to submit payment.');
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Submit Certification Payment — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex justify-between items-center gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Payments</div>
            <h1 class="page-title">Submit Certification Fee Payment</h1>
        </div>
        <a href="<?= e(instituteUrl('payments/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Payment History</a>
    </div>

    <?php if ($error !== ''): ?><div class="alert alert-danger rounded-2xl"><?= e($error) ?></div><?php endif; ?>

    <div class="glass-card">
        <?php if (empty($outstanding)): ?>
            <div class="py-10 text-center text-slate-500">
                No outstanding certificate requests require payment right now.
                <div class="mt-2"><a href="<?= e(instituteUrl('certificates/request.php')) ?>" class="btn btn-sm btn-outline-primary">Submit Certificate Request</a></div>
            </div>
        <?php else: ?>
            <p class="text-xs text-slate-600 mb-4">
                Allocate full or partial amounts against one or more of your certificate requests below. Total payment amount must equal the sum of your entered allocations, and is subject to manual verification by ACESD Administration.
            </p>
            <form method="POST" enctype="multipart/form-data" class="space-y-4">
                <?= instituteCsrfField() ?>

                <div class="table-responsive">
                    <table class="table align-middle text-xs">
                        <thead>
                            <tr>
                                <th>Request No.</th>
                                <th>Student &amp; Course</th>
                                <th>Total Fee</th>
                                <th>Already Verified / Pending</th>
                                <th>Max Allocatable</th>
                                <th style="width:160px;">Allocate Amount (&#8377;)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($outstanding as $o):
                                $maxAllocStr = (string)($o['allocatable_amount'] ?? '0.00');
                            ?>
                            <tr>
                                <td class="font-mono font-bold"><?= e($o['request_no']) ?></td>
                                <td><?= e($o['student_name']) ?> (<?= e($o['course_title']) ?>)</td>
                                <td>&#8377;<?= number_format((float)$o['certification_fee'], 2) ?></td>
                                <td>&#8377;<?= number_format((float)$o['verified_paid'], 2) ?> / &#8377;<?= number_format((float)$o['submitted_pending'], 2) ?></td>
                                <td class="font-bold text-rose-700">&#8377;<?= e($maxAllocStr) ?></td>
                                <td>
                                    <input type="number" name="allocations[<?= (int)$o['id'] ?>]" step="0.01" min="0" max="<?= e($maxAllocStr) ?>" value="0.00" class="form-control form-control-sm font-mono alloc-input" onchange="recalcPayTotal()" onkeyup="recalcPayTotal()" />
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-3 bg-slate-50 p-4 rounded-xl border border-slate-200">
                    <div>
                        <label class="form-label text-xs font-bold">Total Payment Amount (&#8377;) *</label>
                        <input type="number" name="amount" id="payTotalAmount" step="0.01" min="0.01" required readonly class="form-control font-mono font-bold text-sky-800" value="0.00" />
                    </div>
                    <div>
                        <label class="form-label text-xs font-bold">Payment Date *</label>
                        <input type="date" name="payment_date" value="<?= e(date('Y-m-d')) ?>" required class="form-control" />
                    </div>
                    <div>
                        <label class="form-label text-xs font-bold">Payment Method *</label>
                        <select name="payment_method" required class="form-select">
                            <?php foreach (VALID_INSTITUTE_PAYMENT_METHODS as $mKey => $mLbl): ?>
                                <option value="<?= e($mKey) ?>"><?= e($mLbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label text-xs font-bold">Transaction / UTR Reference</label>
                        <input type="text" name="transaction_reference" maxlength="120" class="form-control font-mono" placeholder="UTR / Ref No." />
                    </div>
                    <div class="md:col-span-2">
                        <label class="form-label text-xs font-bold">Payment Proof (JPG/PNG/PDF, private storage)</label>
                        <input type="file" name="payment_proof" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control" />
                    </div>
                    <div class="md:col-span-2">
                        <label class="form-label text-xs font-bold">Remarks</label>
                        <input type="text" name="remarks" maxlength="500" class="form-control" placeholder="Bank name or notes..." />
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="background:#002d54;border-color:#002d54;">
                    <i class="fas fa-paper-plane mr-1"></i> Submit Payment for Verification
                </button>
            </form>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    function recalcPayTotal() {
        let minorSum = 0;
        document.querySelectorAll('.alloc-input').forEach(inp => {
            const v = Number.parseFloat(inp.value || '0');
            if (!Number.isNaN(v) && v > 0) {
                minorSum += Math.round(v * 100);
            }
        });
        const totalEl = document.getElementById('payTotalAmount');
        if (totalEl) totalEl.value = (minorSum / 100).toFixed(2);
    }
    </script>
</body>
</html>
