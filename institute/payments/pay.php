<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$reqId = max(0, (int)($_GET['request_id'] ?? $_POST['request_id'] ?? 0));
if ($reqId <= 0) {
    flashSet('inst_creqs_err', 'Select a certificate request to submit or view payment.');
    header('Location: ' . instituteUrl('certificates/requests.php'));
    exit;
}

$req = getCertificateRequestById($reqId, INSTITUTE_CENTRE_ID);
if (!$req) {
    http_response_code(403);
    exit('Certificate request not found under your Authorized Training Institute.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('payments/pay.php?request_id=' . $reqId));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_pay_page_err', 'Security token invalid or expired.');
    } else {
        $proofFile = null;
        try {
            $proofFile = uploadInstitutePaymentProof('payment_proof');
            $payAmt    = (string)($_POST['amount'] ?? '0');
            $res = submitInstitutePayment(
                INSTITUTE_CENTRE_ID,
                [
                    'amount'                => $payAmt,
                    'payment_date'          => (string)($_POST['payment_date'] ?? date('Y-m-d')),
                    'payment_method'        => (string)($_POST['payment_method'] ?? 'upi'),
                    'transaction_reference' => (string)($_POST['transaction_reference'] ?? ''),
                    'remarks'               => (string)($_POST['remarks'] ?? ''),
                    'allocations'           => [$reqId => $payAmt],
                ],
                $proofFile,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
            );
            if (!empty($res['success'])) {
                flashSet('inst_pay_page_ok', 'Payment ' . $res['payment_no'] . ' submitted successfully for ACESD verification.');
            } else {
                if ($proofFile !== null) {
                    safeUnlinkUpload('payment_proofs', $proofFile);
                }
                flashSet('inst_pay_page_err', (string)($res['message'] ?? 'Unable to submit payment.'));
            }
        } catch (Throwable $e) {
            if ($proofFile !== null) {
                safeUnlinkUpload('payment_proofs', $proofFile);
            }
            flashSet('inst_pay_page_err', $e->getMessage());
        }
    }
    header('Location: ' . instituteUrl('payments/pay.php?request_id=' . $reqId));
    exit;
}

// Re-fetch authoritative DB figures
$req          = getCertificateRequestById($reqId, INSTITUTE_CENTRE_ID);
$elig         = $req['eligibility'] ?? evaluateCertificateRequestEligibility($req);
$summary      = getCertificateRequestPaymentSummary($reqId);
$payments     = getCertificateRequestPaymentHistory($reqId);
$instructions = getOfficialAcesdPaymentInstructions();
$payMeta      = getCertificatePaymentStatusMeta((string)$elig['effective_payment_status']);

$feeMinor         = (int)$summary['fee_minor'];
$verifiedMinor    = (int)$summary['verified_paid_minor'];
$pendingMinor     = (int)$summary['pending_allocated_minor'];
$waivedMinor      = (int)$summary['waived_minor'];
$outstandingMinor = (int)$summary['outstanding_minor'];
$allocatableMinor = (int)$summary['allocatable_minor'];

$feeStr         = minorUnitsToDecimal($feeMinor);
$verifiedStr    = minorUnitsToDecimal($verifiedMinor);
$pendingStr     = minorUnitsToDecimal($pendingMinor);
$waivedStr      = minorUnitsToDecimal($waivedMinor);
$outstandingStr = minorUnitsToDecimal($outstandingMinor);
$allocatableStr = minorUnitsToDecimal($allocatableMinor);

$canSubmitPay = ($allocatableMinor > 0 && (string)$req['status'] !== 'rejected' && (string)$req['status'] !== 'issued' && empty($elig['is_payment_settled']) && !instituteIsReadOnly());
$stuPhotoUrl  = !empty($req['student_photo']) ? instituteUrl('students/photo.php?id=' . (int)$req['student_id']) : '';

$flashOk  = flashGet('inst_pay_page_ok');
$flashErr = flashGet('inst_pay_page_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Certificate Payment <?= e($req['request_no']) ?> — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <?= renderListingMobileHeader([
            'title'       => 'Certificate Payment',
            'back_url'    => instituteUrl('certificates/requests.php'),
            'show_search' => false,
            'action_html' => '<a href="' . e(instituteUrl('certificates/requests.php')) . '" class="mv-add-btn"><i class="fas fa-arrow-left"></i><span>Back</span></a>',
        ]) ?>

        <?= renderListingPageHeader([
            'title'       => 'Certificate Payment Details',
            'description' => 'Review assigned certification charge, submit payment proof, and track verification status for ' . (string)$req['request_no'] . '.',
            'icon'        => 'fas fa-indian-rupee-sign',
            'breadcrumbs' => [
                ['label' => 'Institute Portal', 'url' => instituteUrl('index.php')],
                ['label' => 'Certificate Requests', 'url' => instituteUrl('certificates/requests.php')],
                ['label' => (string)$req['request_no']],
            ],
            'actions'     => '<a href="' . e(instituteUrl('certificates/requests.php')) . '" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back to Requests</span></a>'
                           . '<a href="' . e(instituteUrl('payments/index.php')) . '" class="btn btn-outline"><i class="fas fa-receipt"></i><span>All Payments</span></a>',
        ]) ?>

        <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-4"><i class="fas fa-check-circle mr-1.5"></i><?= e($flashOk) ?></div><?php endif; ?>
        <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-4"><i class="fas fa-exclamation-triangle mr-1.5"></i><?= e($flashErr) ?></div><?php endif; ?>

        <!-- Step 1: Student and Certification Details -->
        <div class="glass-card mb-4">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3 mb-4">
                <div class="flex items-center gap-2">
                    <span class="inline-flex size-6 items-center justify-center rounded-full bg-[#002d54] text-[11px] font-bold text-white">1</span>
                    <h5 class="font-bold text-sm text-[#002d54] mb-0">Student &amp; Certification Details</h5>
                </div>
                <span class="font-mono text-xs font-bold text-sky-800 bg-sky-50 border border-sky-200 px-2.5 py-1 rounded-full"><?= e($req['request_no']) ?></span>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-center">
                <div class="lg:col-span-6 flex items-center gap-4">
                    <div class="size-16 shrink-0 overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 flex items-center justify-center">
                        <?php if ($stuPhotoUrl !== ''): ?>
                            <img src="<?= e($stuPhotoUrl) ?>" alt="<?= e($req['student_name']) ?>" class="size-full object-cover" />
                        <?php else: ?>
                            <span class="text-lg font-extrabold text-[#002d54]"><?= e(strtoupper(substr((string)$req['student_name'], 0, 1))) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="min-w-0 space-y-1">
                        <div class="text-base font-extrabold text-slate-900 truncate"><?= e($req['student_name']) ?></div>
                        <div class="text-xs text-slate-600">Student ID: <strong class="font-mono text-[#002d54]"><?= e($req['student_code']) ?></strong></div>
                        <div class="text-xs text-slate-600 truncate">Institute: <strong><?= e($req['centre_name']) ?></strong> (<span class="font-mono"><?= e($req['centre_code']) ?></span>)</div>
                        <div class="text-xs text-slate-600 truncate">Course: <strong><?= e($req['course_name']) ?></strong></div>
                    </div>
                </div>

                <div class="lg:col-span-6 grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <div class="text-[11px] font-semibold text-slate-500 uppercase">Assigned Charge</div>
                        <div class="mt-1 font-mono text-base font-extrabold text-[#002d54]">&#8377;<?= number_format((float)$feeStr, 2) ?></div>
                    </div>
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3">
                        <div class="text-[11px] font-semibold text-emerald-700 uppercase">Verified Paid</div>
                        <div class="mt-1 font-mono text-base font-extrabold text-emerald-700">&#8377;<?= number_format((float)$verifiedStr, 2) ?></div>
                    </div>
                    <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-3">
                        <div class="text-[11px] font-semibold text-amber-700 uppercase">Pending Verif.</div>
                        <div class="mt-1 font-mono text-base font-extrabold text-amber-700">&#8377;<?= number_format((float)$pendingStr, 2) ?></div>
                    </div>
                    <div class="rounded-xl border border-rose-200 bg-rose-50/70 p-3">
                        <div class="text-[11px] font-semibold text-rose-700 uppercase">Remaining Payable</div>
                        <div class="mt-1 font-mono text-base font-extrabold text-rose-700">&#8377;<?= number_format((float)$outstandingStr, 2) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Step 2: Payment Instructions and Proof Submission -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 mb-4 items-start">
            <div class="lg:col-span-5">
                <div class="glass-card h-full space-y-3">
                    <div class="flex items-center gap-2 border-b border-slate-100 pb-3">
                        <span class="inline-flex size-6 items-center justify-center rounded-full bg-[#002d54] text-[11px] font-bold text-white">2</span>
                        <h5 class="font-bold text-sm text-[#002d54] mb-0">Official ACESD Payment Instructions</h5>
                    </div>

                    <div class="rounded-xl bg-sky-50/70 border border-sky-200 p-3 text-xs text-sky-950 space-y-1.5">
                        <div><strong>Payee:</strong> <?= e($instructions['payee_name']) ?></div>
                        <?php if ($instructions['support_mobile'] !== '' || $instructions['support_email'] !== ''): ?>
                        <div class="text-slate-600">
                            Support: <?= e($instructions['support_mobile']) ?><?= $instructions['support_email'] !== '' ? ' &bull; ' . e($instructions['support_email']) : '' ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <ul class="space-y-2 text-xs text-slate-600 pl-4 mb-0">
                        <?php foreach ($instructions['instructions'] as $line): ?>
                            <li><?= e($line) ?></li>
                        <?php endforeach; ?>
                    </ul>

                    <div class="pt-2 border-t border-slate-100">
                        <div class="text-[11px] font-bold uppercase text-slate-500 mb-1.5">Available Payment Methods</div>
                        <div class="flex flex-wrap gap-1.5">
                            <?php foreach ($instructions['methods'] as $mLbl): ?>
                                <span class="badge bg-slate-100 text-slate-700 border border-slate-200"><?= e($mLbl) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-7">
                <div class="glass-card">
                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3 mb-4">
                        <h5 class="font-bold text-sm text-[#002d54] mb-0">Submit Payment &amp; Proof</h5>
                        <span class="text-xs font-mono text-slate-600">Allocatable Now: <strong class="text-emerald-700">&#8377;<?= number_format((float)$allocatableStr, 2) ?></strong></span>
                    </div>

                    <?php if (instituteIsReadOnly()): ?>
                        <div class="alert alert-warning text-xs rounded-xl mb-0">Read-Only View Mode is active. Enable Manage Mode to submit payments.</div>
                    <?php elseif (!$canSubmitPay): ?>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-700">
                            <?php if (!empty($elig['is_waived'])): ?>
                                This certificate request has an authorized fee waiver (&#8377;<?= e($waivedStr) ?> waived). No further payment is required.
                            <?php elseif (!empty($elig['is_fully_paid'])): ?>
                                The full certification charge (&#8377;<?= e($feeStr) ?>) is verified and settled.
                            <?php elseif ($pendingMinor > 0 && $allocatableMinor === 0): ?>
                                A payment submission of <strong>&#8377;<?= e($pendingStr) ?></strong> is currently awaiting ACESD Finance verification.
                            <?php else: ?>
                                No payable balance is open for submission on this request.
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <form method="POST" enctype="multipart/form-data" class="space-y-4">
                            <?= instituteCsrfField() ?>
                            <input type="hidden" name="request_id" value="<?= $reqId ?>" />

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="form-label text-xs font-bold">Payable Amount (&#8377;) <span class="text-rose-600">*</span></label>
                                    <input
                                        type="number"
                                        name="amount"
                                        step="0.01"
                                        min="0.01"
                                        max="<?= e($allocatableStr) ?>"
                                        value="<?= e($allocatableStr) ?>"
                                        required
                                        class="form-control font-mono font-bold text-[#002d54]"
                                    />
                                    <p class="text-[11px] text-slate-500 mt-1 mb-0">Full or partial payment up to &#8377;<?= e($allocatableStr) ?>.</p>
                                </div>

                                <div>
                                    <label class="form-label text-xs font-bold">Payment Date <span class="text-rose-600">*</span></label>
                                    <input type="date" name="payment_date" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required class="form-control" />
                                </div>

                                <div>
                                    <label class="form-label text-xs font-bold">Payment Method <span class="text-rose-600">*</span></label>
                                    <select name="payment_method" id="payMethodSel" required class="form-select">
                                        <?php foreach (VALID_INSTITUTE_PAYMENT_METHODS as $mKey => $mLbl): ?>
                                            <option value="<?= e($mKey) ?>"><?= e($mLbl) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div>
                                    <label class="form-label text-xs font-bold">Transaction / UTR Reference <span id="txnReqMark" class="text-rose-600">*</span></label>
                                    <input type="text" name="transaction_reference" id="txnRefInput" maxlength="120" required class="form-control font-mono" placeholder="UTR / UPI Ref / Receipt No." />
                                </div>

                                <div class="sm:col-span-2">
                                    <label class="form-label text-xs font-bold">Payment Proof Upload (JPG, PNG, WEBP, PDF)</label>
                                    <input type="file" name="payment_proof" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control" />
                                </div>

                                <div class="sm:col-span-2">
                                    <label class="form-label text-xs font-bold">Remarks (Optional)</label>
                                    <input type="text" name="remarks" maxlength="500" class="form-control" placeholder="Bank name, sender note..." />
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary" style="background:#002d54;border-color:#002d54;">
                                <i class="fas fa-paper-plane mr-1.5"></i> Submit Payment for Verification
                            </button>
                        </form>
                        <script>
                        document.getElementById('payMethodSel')?.addEventListener('change', function() {
                            const req = (this.value === 'upi' || this.value === 'bank_transfer');
                            const inp = document.getElementById('txnRefInput');
                            const mk  = document.getElementById('txnReqMark');
                            if (inp) inp.required = req;
                            if (mk) mk.style.display = req ? '' : 'none';
                        });
                        </script>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Step 3: Payment Verification Status -->
        <div class="glass-card">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3 mb-4">
                <div class="flex items-center gap-2">
                    <span class="inline-flex size-6 items-center justify-center rounded-full bg-[#002d54] text-[11px] font-bold text-white">3</span>
                    <h5 class="font-bold text-sm text-[#002d54] mb-0">Payment Verification Status</h5>
                </div>
                <span class="badge <?= e($payMeta['badge']) ?>"><?= e($payMeta['label']) ?></span>
            </div>

            <?php if (empty($payments)): ?>
                <p class="text-xs text-slate-500 mb-0">No payment submissions recorded for this certificate request yet.</p>
            <?php else: ?>
                <div class="modern-table-container">
                    <table class="modern-table">
                        <thead>
                            <tr>
                                <th>Payment No.</th>
                                <th>Date</th>
                                <th>Method &amp; Reference</th>
                                <th class="text-right">Allocated</th>
                                <th>Status</th>
                                <th class="text-right">Proof / Receipt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $p):
                                $pst = (string)$p['status'];
                                $pBadge = match ($pst) {
                                    'verified'             => renderListingStatusPill('Verified', 'success'),
                                    'pending_verification' => renderListingStatusPill('Pending', 'warning'),
                                    'rejected'             => renderListingStatusPill('Rejected', 'danger'),
                                    default                => renderListingStatusPill(ucfirst($pst), 'neutral'),
                                };
                            ?>
                            <tr>
                                <td class="font-mono font-bold text-xs"><?= e($p['payment_no']) ?><?= !empty($p['receipt_no']) ? ' &bull; ' . e($p['receipt_no']) : '' ?></td>
                                <td class="text-xs"><?= e($p['payment_date']) ?></td>
                                <td class="text-xs"><?= e(VALID_INSTITUTE_PAYMENT_METHODS[$p['payment_method']] ?? $p['payment_method']) ?> &bull; <span class="font-mono"><?= e($p['transaction_reference'] ?: 'N/A') ?></span></td>
                                <td class="text-right font-mono font-bold text-xs">&#8377;<?= number_format((float)$p['allocated_amount'], 2) ?></td>
                                <td><?= $pBadge ?></td>
                                <td class="text-right text-xs">
                                    <?php if (!empty($p['proof_path'])): ?>
                                        <a href="<?= e(instituteUrl('payments/proof.php?id=' . (int)$p['payment_id'])) ?>" target="_blank" class="text-sky-700 font-semibold mr-2">Proof</a>
                                    <?php endif; ?>
                                    <?php if ($pst === 'verified'): ?>
                                        <a href="<?= e(instituteUrl('payments/receipt.php?id=' . (int)$p['payment_id'])) ?>" target="_blank" class="text-emerald-700 font-semibold">Receipt</a>
                                    <?php elseif (!empty($p['rejection_reason'])): ?>
                                        <span class="text-rose-600" title="<?= e($p['rejection_reason']) ?>">Reason</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
