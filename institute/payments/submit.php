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

    <div class="bookings-page-view">
    <?php
    echo renderListingPageHeader([
        'title'       => 'Submit Certification Fee Payment',
        'description' => 'Allocate full or partial payments against outstanding certificate requests for ACESD verification.',
        'icon'        => 'fas fa-indian-rupee-sign',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('index.php')],
            ['label' => 'Payments', 'url' => instituteUrl('payments/index.php')],
            ['label' => 'Submit Payment'],
        ],
        'actions'     => '<a href="' . e(instituteUrl('payments/index.php')) . '" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Payment History</span></a>',
    ]);
    echo renderListingMobileHeader([
        'title'       => 'Submit Payment',
        'back_url'    => instituteUrl('payments/index.php'),
        'show_search' => false,
        'action_html' => '<a href="' . e(instituteUrl('payments/index.php')) . '" class="mv-add-btn"><i class="fas fa-receipt"></i><span>History</span></a>',
    ]);
    ?>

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

                <div class="table-card mb-4">
                    <div class="modern-table-container">
                        <table class="modern-table">
                            <thead>
                                <tr>
                                    <th>Request No.</th>
                                    <th>Student &amp; Course</th>
                                    <th style="text-align:right;">Total Fee</th>
                                    <th class="col-priority-2" style="text-align:right;">Verified / Pending</th>
                                    <th style="text-align:right;">Max Allocatable</th>
                                    <th style="width:170px;">Allocate (&#8377;)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($outstanding as $o):
                                    $reqId = (int)$o['id'];
                                    $maxAllocStr = (string)($o['allocatable_amount'] ?? '0.00');
                                ?>
                                <tr>
                                    <td class="font-mono font-bold text-slate-900"><?= e($o['request_no']) ?></td>
                                    <td>
                                        <div class="font-semibold text-slate-900 text-xs"><?= e($o['student_name']) ?></div>
                                        <div class="text-[11px] text-slate-500"><?= e($o['course_title']) ?></div>
                                    </td>
                                    <td class="font-mono text-xs" style="text-align:right;">&#8377;<?= number_format((float)$o['certification_fee'], 2) ?></td>
                                    <td class="col-priority-2 font-mono text-xs text-slate-600" style="text-align:right;">&#8377;<?= number_format((float)$o['verified_paid'], 2) ?> / &#8377;<?= number_format((float)$o['submitted_pending'], 2) ?></td>
                                    <td class="font-mono font-bold text-rose-700 text-xs" style="text-align:right;">&#8377;<?= e($maxAllocStr) ?></td>
                                    <td>
                                        <input type="number" name="allocations[<?= $reqId ?>]" data-alloc-id="<?= $reqId ?>" data-alloc-view="desktop" step="0.01" min="0" max="<?= e($maxAllocStr) ?>" value="0.00" class="form-control form-control-sm font-mono alloc-input" oninput="syncAllocInput(this)" onchange="syncAllocInput(this)" />
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="cards-grid">
                        <?php foreach ($outstanding as $o):
                            $reqId = (int)$o['id'];
                            $maxAllocStr = (string)($o['allocatable_amount'] ?? '0.00');
                        ?>
                        <div class="mobile-card">
                            <div class="card-header">
                                <div>
                                    <div class="font-mono font-bold text-xs text-[#002d54]"><?= e($o['request_no']) ?></div>
                                    <div class="font-semibold text-slate-900 text-xs mt-0.5"><?= e($o['student_name']) ?></div>
                                    <div class="text-[11px] text-slate-500"><?= e($o['course_title']) ?></div>
                                </div>
                                <span class="badge-pill badge-pending font-mono">Max &#8377;<?= e($maxAllocStr) ?></span>
                            </div>
                            <div class="card-row">
                                <span class="row-label">Total Fee</span>
                                <span class="row-value font-mono">&#8377;<?= number_format((float)$o['certification_fee'], 2) ?></span>
                            </div>
                            <div class="card-row">
                                <span class="row-label">Verified / Pending</span>
                                <span class="row-value font-mono">&#8377;<?= number_format((float)$o['verified_paid'], 2) ?> / &#8377;<?= number_format((float)$o['submitted_pending'], 2) ?></span>
                            </div>
                            <div class="mt-2 pt-2 border-t border-slate-100">
                                <label class="text-[11px] font-bold text-slate-700 block mb-1">Allocate Amount (&#8377;)</label>
                                <input type="number" name="allocations[<?= $reqId ?>]" data-alloc-id="<?= $reqId ?>" data-alloc-view="mobile" step="0.01" min="0" max="<?= e($maxAllocStr) ?>" value="0.00" class="form-control form-control-sm font-mono alloc-input-mob" oninput="syncAllocInput(this)" onchange="syncAllocInput(this)" />
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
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
    function syncAllocStates() {
        const isMobile = window.matchMedia('(max-width: 768px)').matches;
        document.querySelectorAll('.alloc-input').forEach(inp => { inp.disabled = isMobile; });
        document.querySelectorAll('.alloc-input-mob').forEach(inp => { inp.disabled = !isMobile; });
    }
    function syncAllocInput(src) {
        const id = src.getAttribute('data-alloc-id');
        document.querySelectorAll('[data-alloc-id="' + id + '"]').forEach(el => {
            if (el !== src) el.value = src.value;
        });
        recalcPayTotal();
    }
    function recalcPayTotal() {
        let minorSum = 0;
        const activeSelector = window.matchMedia('(max-width: 768px)').matches ? '.alloc-input-mob' : '.alloc-input';
        document.querySelectorAll(activeSelector).forEach(inp => {
            const v = Number.parseFloat(inp.value || '0');
            if (!Number.isNaN(v) && v > 0) {
                minorSum += Math.round(v * 100);
            }
        });
        const totalEl = document.getElementById('payTotalAmount');
        if (totalEl) totalEl.value = (minorSum / 100).toFixed(2);
    }
    window.addEventListener('resize', syncAllocStates);
    document.addEventListener('DOMContentLoaded', syncAllocStates);
    </script>
</body>
</html>
