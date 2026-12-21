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
            if ($proofFile === null || $proofFile === '') {
                flashSet('inst_pay_page_err', 'Payment proof / screenshot (JPG, PNG, WEBP, or PDF) is required.');
            } else {
                $payAmt = (string)($_POST['amount'] ?? '0');
                $res = submitInstitutePayment(
                    INSTITUTE_CENTRE_ID,
                    [
                        'amount'                => $payAmt,
                        'payment_date'          => (string)($_POST['payment_date'] ?? date('Y-m-d')),
                        'payment_method'        => (string)($_POST['payment_method'] ?? 'upi'),
                        'transaction_reference' => '',
                        'allow_empty_txn_ref'   => true,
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
                    safeUnlinkUpload('payment_proofs', $proofFile);
                    flashSet('inst_pay_page_err', (string)($res['message'] ?? 'Unable to submit payment.'));
                }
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
$req      = getCertificateRequestById($reqId, INSTITUTE_CENTRE_ID);
$elig     = $req['eligibility'] ?? evaluateCertificateRequestEligibility($req);
$summary  = getCertificateRequestPaymentSummary($reqId);
$payments = getCertificateRequestPaymentHistory($reqId);
$payMeta  = getCertificatePaymentStatusMeta((string)$elig['effective_payment_status']);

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

// Hero status pill tone
$effStatus = (string)($elig['effective_payment_status'] ?? 'unpaid');
$heroPillCls = match ($effStatus) {
    'paid', 'waived', 'settled_with_waiver' => 'is-success',
    'rejected', 'unpaid'                    => ($effStatus === 'rejected' ? 'is-danger' : 'is-warning'),
    default                                 => 'is-warning',
};

$flashOk  = flashGet('inst_pay_page_ok');
$flashErr = flashGet('inst_pay_page_err');

$methodIcons = [
    'upi'           => ['icon' => 'fa-qrcode',           'sub' => 'Instant QR / VPA'],
    'bank_transfer' => ['icon' => 'fa-building-columns', 'sub' => 'NEFT / IMPS / RTGS'],
    'cash'          => ['icon' => 'fa-money-bill-wave',  'sub' => 'Authorized Deposit'],
    'other'         => ['icon' => 'fa-wallet',           'sub' => 'Approved Channel'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Certificate Payment <?= e($req['request_no']) ?> — Institute Portal</title>
    <style>
        .ip-kpi-strip {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }
        @media (max-width: 991px) {
            .ip-kpi-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        }
        @media (max-width: 350px) {
            .ip-kpi-strip { grid-template-columns: 1fr; }
        }
        .vapp-pms-wrap.ip-checkout-wrap .info-card {
            opacity: 1 !important;
            animation: none !important;
        }
        .ip-kpi-tile {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 16px 18px;
            box-shadow: 0 2px 10px -2px rgba(0, 45, 84, 0.06);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .ip-kpi-tile:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 22px -6px rgba(0, 45, 84, 0.12);
        }
        .ip-kpi-tile.is-navy { border-left: 4px solid #002d54; }
        .ip-kpi-tile.is-emerald { border-left: 4px solid #059669; }
        .ip-kpi-tile.is-amber { border-left: 4px solid #d97706; }
        .ip-kpi-tile.is-rose { border-left: 4px solid #dc2626; }
        .ip-kpi-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            flex-shrink: 0;
        }
        .ip-kpi-tile.is-navy .ip-kpi-icon { background: #f0f5fa; color: #002d54; }
        .ip-kpi-tile.is-emerald .ip-kpi-icon { background: #ecfdf5; color: #059669; }
        .ip-kpi-tile.is-amber .ip-kpi-icon { background: #fffbeb; color: #d97706; }
        .ip-kpi-tile.is-rose .ip-kpi-icon { background: #fef2f2; color: #dc2626; }

        /* Amount input box */
        .ip-amount-box {
            display: flex;
            align-items: center;
            height: 50px;
            border: 2px solid #cbd5e1;
            border-radius: 12px;
            background: #ffffff;
            overflow: hidden;
            transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
        }
        .ip-amount-box:not(.is-readonly):focus-within {
            border-color: #0284c7;
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(2, 132, 199, 0.12);
        }
        .ip-amount-box.is-readonly {
            background: #f1f5f9;
            border-color: #cbd5e1;
        }
        .ip-amount-box.is-readonly .ip-amount-input {
            color: #475569 !important;
            cursor: not-allowed;
        }
        .ip-amount-lock {
            padding: 0 14px;
            color: #64748b;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            flex-shrink: 0;
        }
        .ip-amount-box:not(.is-readonly) .ip-amount-lock {
            display: none;
        }
        .ip-amount-currency {
            padding: 0 15px;
            height: 100%;
            display: inline-flex;
            align-items: center;
            background: #f0f5fa;
            color: #002d54;
            font-weight: 800;
            font-size: 1.15rem;
            border-right: 1px solid #e2e8f0;
            user-select: none;
        }
        .ip-amount-input {
            width: 100%;
            height: 100%;
            border: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
            padding: 0 14px !important;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 1.2rem !important;
            font-weight: 800 !important;
            color: #002d54 !important;
            outline: none;
        }

        /* Quick amount mode pills */
        .ip-mode-pills {
            display: inline-flex;
            align-items: center;
            background: #f1f5f9;
            padding: 3px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            gap: 3px;
            flex-shrink: 0;
        }
        .ip-mode-pill {
            border: 0;
            background: transparent;
            color: #475569;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 7px;
            cursor: pointer;
            white-space: nowrap;
            transition: all 0.18s ease;
        }
        .ip-mode-pill.is-active {
            background: #002d54;
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(0, 45, 84, 0.2);
        }

        /* Method selector cards */
        .ip-method-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
        }
        @media (max-width: 1024px) {
            .ip-method-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 540px) {
            .ip-method-grid { grid-template-columns: 1fr; }
        }
        .ip-method-card {
            position: relative;
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 13px 14px;
            border-radius: 12px;
            border: 1.5px solid #e2e8f0;
            background: #ffffff;
            cursor: pointer;
            transition: all 0.2s ease;
            margin: 0;
        }
        .ip-method-card:hover {
            border-color: #93c5fd;
            background: #f8fbff;
        }
        .ip-method-card.is-selected {
            border-color: #0284c7;
            background: linear-gradient(135deg, #f0f9ff 0%, #f0f5fa 100%);
            box-shadow: 0 4px 12px -2px rgba(2, 132, 199, 0.16);
        }
        .ip-method-radio {
            position: absolute;
            opacity: 0;
            width: 1px;
            height: 1px;
            pointer-events: none;
        }
        .ip-method-card:focus-within {
            outline: 2px solid #0284c7;
            outline-offset: 2px;
        }
        .ip-method-ico {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: #f1f5f9;
            color: #002d54;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
            transition: all 0.2s ease;
        }
        .ip-method-card.is-selected .ip-method-ico {
            background: #002d54;
            color: #ffffff;
        }
        .ip-method-check {
            margin-left: auto;
            width: 20px;
            height: 20px;
            border-radius: 999px;
            border: 2px solid #cbd5e1;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.65rem;
            color: transparent;
            flex-shrink: 0;
            transition: all 0.2s ease;
        }
        .ip-method-card.is-selected .ip-method-check {
            background: #0284c7;
            border-color: #0284c7;
            color: #ffffff;
        }

        /* Proof Dropzone */
        .ip-dropzone {
            border: 2px dashed #cbd5e1;
            border-radius: 14px;
            background: #f8fafc;
            padding: 18px 16px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s ease;
            position: relative;
        }
        .ip-dropzone:hover, .ip-dropzone.is-dragover {
            border-color: #0284c7;
            background: #f0f9ff;
        }
        .ip-dropzone.has-file {
            border-style: solid;
            border-color: #10b981;
            background: #f0fdf4;
            text-align: left;
        }
        .ip-dropzone.is-invalid {
            border-color: #dc2626;
            background: #fef2f2;
            box-shadow: 0 0 0 4px rgba(220, 38, 38, 0.1);
        }

        .ip-submit-btn {
            width: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 13px 22px;
            border-radius: 12px;
            border: 0;
            background: linear-gradient(135deg, #002d54 0%, #0284c7 100%);
            color: #ffffff;
            font-size: 0.94rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 8px 20px -4px rgba(0, 45, 84, 0.35);
            transition: transform 0.18s ease, box-shadow 0.18s ease, opacity 0.18s ease;
        }
        .ip-submit-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 24px -4px rgba(2, 132, 199, 0.42);
        }
        .ip-submit-btn:disabled {
            opacity: 0.65;
            cursor: not-allowed;
            transform: none;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <div class="vapp-pms-wrap ip-checkout-wrap">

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

            <!-- Compact Gradient Hero Header -->
            <div class="client-header">
                <div class="header-content">
                    <div class="header-with-actions">
                        <div class="header-title-section">
                            <div class="flex items-center gap-4">
                                <?php if ($stuPhotoUrl !== ''): ?>
                                    <img src="<?= e($stuPhotoUrl) ?>" alt="<?= e($req['student_name']) ?>" class="header-avatar" />
                                <?php else: ?>
                                    <div class="header-avatar"><?= e(strtoupper(mb_substr((string)$req['student_name'], 0, 1))) ?></div>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <div class="client-title-row">
                                        <h1 class="client-title">Certificate Payment</h1>
                                        <span class="header-status-pill <?= e($heroPillCls) ?>">
                                            <i class="fa-solid fa-circle-dot text-[9px]"></i>
                                            <?= e($payMeta['label']) ?>
                                        </span>
                                        <span class="header-status-pill font-mono"><?= e($req['request_no']) ?></span>
                                    </div>
                                    <div class="client-meta">
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-user-graduate"></i>
                                            <span><?= e($req['student_name']) ?> (<span class="font-mono"><?= e($req['student_code']) ?></span>)</span>
                                        </span>
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-book-open"></i>
                                            <span><?= e($req['course_name']) ?></span>
                                        </span>
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-building-columns"></i>
                                            <span><?= e($req['centre_name']) ?></span>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="action-buttons">
                            <a href="<?= e(instituteUrl('certificates/request_view.php?id=' . $reqId)) ?>" class="vapp-btn-action">
                                <i class="fa-solid fa-file-lines"></i>
                                <span>Request Details</span>
                            </a>
                            <a href="<?= e(instituteUrl('payments/index.php')) ?>" class="vapp-btn-action">
                                <i class="fa-solid fa-receipt"></i>
                                <span>All Payments</span>
                            </a>
                            <a href="<?= e(instituteUrl('certificates/requests.php')) ?>" class="vapp-btn-action">
                                <i class="fa-solid fa-arrow-left"></i>
                                <span>Back to Requests</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Financial Summary Strip -->
            <div class="ip-kpi-strip">
                <div class="ip-kpi-tile is-navy">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Certification Fee</div>
                        <div class="mt-1 font-mono text-xl font-extrabold text-[#002d54]">&#8377;<?= number_format((float)$feeStr, 2) ?></div>
                        <div class="text-[11px] text-slate-400 mt-0.5">Total assigned charge</div>
                    </div>
                    <div class="ip-kpi-icon"><i class="fa-solid fa-file-invoice-dollar"></i></div>
                </div>

                <div class="ip-kpi-tile is-emerald">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Verified Paid</div>
                        <div class="mt-1 font-mono text-xl font-extrabold text-emerald-700">&#8377;<?= number_format((float)$verifiedStr, 2) ?></div>
                        <div class="text-[11px] text-slate-400 mt-0.5"><?= $waivedMinor > 0 ? '+ &#8377;' . number_format((float)$waivedStr, 2) . ' waived' : 'Cleared by ACESD' ?></div>
                    </div>
                    <div class="ip-kpi-icon"><i class="fa-solid fa-circle-check"></i></div>
                </div>

                <div class="ip-kpi-tile is-amber">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Pending Verif.</div>
                        <div class="mt-1 font-mono text-xl font-extrabold text-amber-700">&#8377;<?= number_format((float)$pendingStr, 2) ?></div>
                        <div class="text-[11px] text-slate-400 mt-0.5">Awaiting finance review</div>
                    </div>
                    <div class="ip-kpi-icon"><i class="fa-solid fa-hourglass-half"></i></div>
                </div>

                <div class="ip-kpi-tile <?= $outstandingMinor > 0 ? 'is-rose' : 'is-emerald' ?>">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider <?= $outstandingMinor > 0 ? 'text-rose-700' : 'text-emerald-700' ?>">Remaining Balance</div>
                        <div class="mt-1 font-mono text-xl font-extrabold <?= $outstandingMinor > 0 ? 'text-rose-700' : 'text-emerald-700' ?>">&#8377;<?= number_format((float)$outstandingStr, 2) ?></div>
                        <div class="text-[11px] text-slate-400 mt-0.5"><?= $outstandingMinor > 0 ? 'Allocatable now: &#8377;' . number_format((float)$allocatableStr, 2) : 'No balance due' ?></div>
                    </div>
                    <div class="ip-kpi-icon"><i class="fa-solid <?= $outstandingMinor > 0 ? 'fa-scale-unbalanced' : 'fa-shield-check' ?>"></i></div>
                </div>
            </div>

            <!-- Full-Width Payment Submission Card -->
            <div class="info-card mb-6">
                <div class="card-header-modern">
                            <div class="card-title-section">
                                <div class="card-icon-modern client"><i class="fa-solid fa-credit-card"></i></div>
                                <div>
                                    <h3 class="card-title-modern">Submit Certification Payment</h3>
                                    <p class="text-xs text-slate-500 mt-0.5 mb-0">Enter payment amount, choose channel, and attach receipt or screenshot</p>
                                </div>
                            </div>
                            <span class="card-badge font-mono">
                                Payable Now: <strong class="<?= $allocatableMinor > 0 ? 'text-emerald-700' : 'text-slate-600' ?>">&#8377;<?= number_format((float)$allocatableStr, 2) ?></strong>
                            </span>
                        </div>

                        <div class="card-body-modern">
                            <?php if (instituteIsReadOnly()): ?>
                                <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 flex items-start gap-3.5">
                                    <div class="size-10 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                                        <i class="fa-solid fa-lock"></i>
                                    </div>
                                    <div>
                                        <div class="text-sm font-bold text-amber-900">Read-Only View Mode Active</div>
                                        <p class="text-xs text-amber-800 mt-1 mb-0">Switch to Manage Mode in the portal header to record and submit certification payments.</p>
                                    </div>
                                </div>

                            <?php elseif (!$canSubmitPay): ?>
                                <div class="rounded-2xl border <?= !empty($elig['is_fully_paid']) || !empty($elig['is_waived']) ? 'border-emerald-200 bg-emerald-50/70' : 'border-slate-200 bg-slate-50' ?> p-6 text-center">
                                    <div class="mx-auto mb-3 size-14 rounded-2xl <?= !empty($elig['is_fully_paid']) || !empty($elig['is_waived']) ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' ?> flex items-center justify-center text-2xl">
                                        <i class="fa-solid <?= !empty($elig['is_fully_paid']) || !empty($elig['is_waived']) ? 'fa-circle-check' : 'fa-hourglass-half' ?>"></i>
                                    </div>
                                    <?php if (!empty($elig['is_waived'])): ?>
                                        <h4 class="text-base font-extrabold text-emerald-950 mb-1">Certification Fee Waived</h4>
                                        <p class="text-xs text-emerald-800 max-w-md mx-auto mb-4">
                                            An authorized fee waiver of <strong>&#8377;<?= number_format((float)$waivedStr, 2) ?></strong> has been approved for this request. No further payment is required.
                                        </p>
                                    <?php elseif (!empty($elig['is_fully_paid'])): ?>
                                        <h4 class="text-base font-extrabold text-emerald-950 mb-1">Payment Settled &amp; Verified</h4>
                                        <p class="text-xs text-emerald-800 max-w-md mx-auto mb-4">
                                            The full certification charge of <strong>&#8377;<?= number_format((float)$feeStr, 2) ?></strong> has been verified by ACESD Finance.
                                        </p>
                                    <?php elseif ($pendingMinor > 0 && $allocatableMinor === 0): ?>
                                        <h4 class="text-base font-extrabold text-slate-900 mb-1">Submission Under Review</h4>
                                        <p class="text-xs text-slate-600 max-w-md mx-auto mb-4">
                                            A payment submission covering <strong>&#8377;<?= number_format((float)$pendingStr, 2) ?></strong> is currently queued for ACESD Finance verification.
                                        </p>
                                    <?php else: ?>
                                        <h4 class="text-base font-extrabold text-slate-900 mb-1">No Open Payable Balance</h4>
                                        <p class="text-xs text-slate-600 max-w-md mx-auto mb-4">
                                            This certificate request is currently closed or has no remaining payable amount.
                                        </p>
                                    <?php endif; ?>
                                    <div class="flex flex-wrap justify-center gap-2">
                                        <a href="<?= e(instituteUrl('certificates/request_view.php?id=' . $reqId)) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">
                                            <i class="fa-solid fa-file-lines mr-1"></i> View Request Status
                                        </a>
                                        <a href="<?= e(instituteUrl('certificates/requests.php')) ?>" class="btn btn-sm btn-outline-secondary">
                                            <i class="fa-solid fa-arrow-left mr-1"></i> Back to Requests
                                        </a>
                                    </div>
                                </div>

                            <?php else: ?>
                                <form method="POST" enctype="multipart/form-data" id="instPayCheckoutForm" data-no-loading-guard="1" class="space-y-5">
                                    <?= instituteCsrfField() ?>
                                    <input type="hidden" name="request_id" value="<?= $reqId ?>" />

                                    <!-- Amount & Payment Date -->
                                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start">
                                        <div class="md:col-span-7">
                                            <div class="flex items-center justify-between gap-2 mb-2">
                                                <label for="payAmountInput" class="form-label text-xs font-bold text-slate-700 mb-0 whitespace-nowrap">
                                                    Payable Amount (&#8377;) <span class="text-rose-600">*</span>
                                                </label>
                                                <div class="ip-mode-pills" role="group" aria-label="Amount quick selection">
                                                    <button type="button" class="ip-mode-pill is-active" id="modeFullBtn">Full</button>
                                                    <button type="button" class="ip-mode-pill" id="modePartialBtn">Partial</button>
                                                </div>
                                            </div>
                                            <div class="ip-amount-box is-readonly" id="payAmountBox">
                                                <span class="ip-amount-currency">&#8377;</span>
                                                <input
                                                    type="number"
                                                    name="amount"
                                                    id="payAmountInput"
                                                    step="0.01"
                                                    min="0.01"
                                                    max="<?= e($allocatableStr) ?>"
                                                    value="<?= e($allocatableStr) ?>"
                                                    readonly
                                                    required
                                                    class="ip-amount-input"
                                                />
                                                <span class="ip-amount-lock" id="payAmountLockBadge" title="Read-only in Full payment mode">
                                                    <i class="fa-solid fa-lock"></i>
                                                    <span class="text-[11px] font-semibold">Fixed</span>
                                                </span>
                                            </div>
                                            <div class="flex items-center justify-between text-[11px] text-slate-500 mt-1.5">
                                                <span id="amountModeHelp">Full balance locked — choose Partial to edit</span>
                                                <span id="remainingAfterHint" class="font-semibold text-[#002d54]">After submission: &#8377;0.00 left</span>
                                            </div>
                                        </div>

                                        <div class="md:col-span-5">
                                            <label for="payDateInput" class="form-label text-xs font-bold text-slate-700 mb-2">
                                                Payment Date <span class="text-rose-600">*</span>
                                            </label>
                                            <input
                                                type="date"
                                                name="payment_date"
                                                id="payDateInput"
                                                value="<?= e(date('Y-m-d')) ?>"
                                                max="<?= e(date('Y-m-d')) ?>"
                                                required
                                                class="form-control !h-[50px] font-semibold text-slate-800 rounded-xl"
                                            />
                                            <p class="text-[11px] text-slate-500 mt-1.5 mb-0">Date on transaction receipt</p>
                                        </div>
                                    </div>

                                    <!-- Payment Method Cards -->
                                    <div>
                                        <label class="form-label text-xs font-bold text-slate-700 mb-2">
                                            Payment Method <span class="text-rose-600">*</span>
                                        </label>
                                        <div class="ip-method-grid" id="payMethodGrid">
                                            <?php $firstMethod = true; foreach (VALID_INSTITUTE_PAYMENT_METHODS as $mKey => $mLbl):
                                                $meta = $methodIcons[$mKey] ?? ['icon' => 'fa-credit-card', 'sub' => 'Approved Payment'];
                                            ?>
                                                <label class="ip-method-card <?= $firstMethod ? 'is-selected' : '' ?>">
                                                    <input
                                                        type="radio"
                                                        name="payment_method"
                                                        value="<?= e($mKey) ?>"
                                                        class="ip-method-radio"
                                                        <?= $firstMethod ? 'checked' : '' ?>
                                                        required
                                                    />
                                                    <span class="ip-method-ico"><i class="fa-solid <?= e($meta['icon']) ?>"></i></span>
                                                    <span class="min-w-0">
                                                        <span class="block text-xs font-bold text-slate-900 leading-tight"><?= e($mLbl) ?></span>
                                                        <span class="block text-[11px] text-slate-500 mt-0.5"><?= e($meta['sub']) ?></span>
                                                    </span>
                                                    <span class="ip-method-check"><i class="fa-solid fa-check"></i></span>
                                                </label>
                                            <?php $firstMethod = false; endforeach; ?>
                                        </div>
                                    </div>

                                    <!-- Proof Upload Dropzone -->
                                    <div>
                                        <label for="paymentProofInput" class="form-label text-xs font-bold text-slate-700 mb-2">
                                            Payment Proof / Screenshot <span class="text-rose-600">*</span>
                                        </label>
                                        <input
                                            type="file"
                                            name="payment_proof"
                                            id="paymentProofInput"
                                            accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
                                            aria-required="true"
                                            class="sr-only"
                                            tabindex="-1"
                                        />
                                        <div class="acesd-dz" id="proofDropzone" tabindex="0" role="button" aria-label="Drag and drop payment proof screenshot or PDF here, or press Enter to browse">
                                            <div id="proofEmptyState">
                                                <div class="acesd-dz-icon">
                                                    <i class="fa-solid fa-cloud-arrow-up"></i>
                                                </div>
                                                <p id="proofDropTitle" class="acesd-dz-title">Drag &amp; drop payment proof here</p>
                                                <p class="acesd-dz-sub">or <span class="acesd-dz-browse">browse from your device</span></p>
                                                <div class="acesd-dz-chips">
                                                    <span class="acesd-dz-chip acesd-dz-chip--rec">PNG</span>
                                                    <span class="acesd-dz-chip">JPG</span>
                                                    <span class="acesd-dz-chip">WEBP</span>
                                                    <span class="acesd-dz-chip">PDF</span>
                                                </div>
                                            </div>
                                            <div id="proofSelectedState" class="hidden">
                                                <div id="proofThumbWrap" class="acesd-dz-stage">
                                                    <i class="fa-solid fa-file-invoice text-3xl text-slate-400"></i>
                                                </div>
                                                <div class="acesd-dz-meta">
                                                    <div class="min-w-0 flex-1">
                                                        <div id="proofFileName" class="acesd-dz-filename"></div>
                                                        <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                                            <span id="proofBadge" class="acesd-dz-badge acesd-dz-badge--ready">Ready to upload</span>
                                                            <span id="proofFileMeta" class="acesd-dz-fileinfo"></span>
                                                        </div>
                                                    </div>
                                                    <div class="acesd-dz-actions">
                                                        <button type="button" id="proofChangeBtn" class="acesd-dz-act">
                                                            <i class="fa-solid fa-rotate"></i>
                                                            <span>Change</span>
                                                        </button>
                                                        <button type="button" id="proofClearBtn" class="acesd-dz-act acesd-dz-act--remove">
                                                            <i class="fa-solid fa-xmark"></i>
                                                            <span>Remove</span>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <p id="proofErrorMsg" class="hidden mt-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 mb-0" role="alert">
                                            <i class="fa-solid fa-circle-exclamation mr-1"></i>Please upload a payment proof screenshot or PDF receipt before submitting.
                                        </p>
                                    </div>

                                    <!-- Remarks -->
                                    <div>
                                        <label for="payRemarksInput" class="form-label text-xs font-bold text-slate-700 mb-2">
                                            Remarks <span class="text-slate-400 font-normal">(Optional)</span>
                                        </label>
                                        <input
                                            type="text"
                                            name="remarks"
                                            id="payRemarksInput"
                                            maxlength="500"
                                            class="form-control rounded-xl"
                                            placeholder="Optional note for finance verification (e.g., sender account holder or batch note)..."
                                        />
                                    </div>

                                    <!-- Submit Bar -->
                                    <div class="pt-1">
                                        <button type="submit" id="paySubmitBtn" class="ip-submit-btn">
                                            <i class="fa-solid fa-lock"></i>
                                            <span id="paySubmitLabel">Submit &#8377;<?= number_format((float)$allocatableStr, 2) ?> Payment for Verification</span>
                                        </button>
                                        <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-[11px] text-slate-500 mt-2.5">
                                            <span><i class="fa-solid fa-shield-halved text-emerald-600 mr-1"></i> CSRF &amp; Server Validated</span>
                                            <span><i class="fa-solid fa-clock-rotate-left text-sky-600 mr-1"></i> Direct Finance Queue</span>
                                        </div>
                                    </div>
                                </form>
                            <?php endif; ?>
                </div>
            </div>

            <!-- Payment Submissions & Verification History -->
            <div class="info-card">
                <div class="card-header-modern">
                    <div class="card-title-section">
                        <div class="card-icon-modern creds"><i class="fa-solid fa-clock-rotate-left"></i></div>
                        <div>
                            <h3 class="card-title-modern">Payment Verification Status &amp; History</h3>
                            <p class="text-xs text-slate-500 mt-0.5 mb-0">Track submitted payments, uploaded proofs, and verified ACESD receipts</p>
                        </div>
                    </div>
                    <span class="badge <?= e($payMeta['badge']) ?>"><?= e($payMeta['label']) ?></span>
                </div>

                <div class="card-body-modern">
                    <?php if (empty($payments)): ?>
                        <div class="empty-state">
                            <i class="fa-solid fa-receipt"></i>
                            <h4>No Payments Submitted Yet</h4>
                            <p><?= !empty($elig['is_waived'])
                                ? 'An authorized waiver covers this certification request. No payment submission is needed.'
                                : 'Once you submit a payment above, its verification progress and official receipt will appear here.' ?></p>
                        </div>
                    <?php else: ?>
                        <div class="modern-table-container !mb-0">
                            <table class="modern-table">
                                <thead>
                                    <tr>
                                        <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                                        <th>Payment / Receipt No.</th>
                                        <th>Date</th>
                                        <th>Payment Method</th>
                                        <th class="text-right">Allocated</th>
                                        <th>Status</th>
                                        <th class="table-col-actions text-right">Proof / Receipt</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($payments as $idx => $p):
                                        $pst = (string)$p['status'];
                                        $pBadge = match ($pst) {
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
                                                <div class="text-[11px] font-medium text-emerald-700 mt-0.5">Receipt: <?= e($p['receipt_no']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-xs text-slate-700"><?= e(date('d M Y', strtotime((string)$p['payment_date']))) ?></td>
                                        <td class="text-xs text-slate-700">
                                            <span class="font-semibold"><?= e($mLabel) ?></span>
                                            <?php if (!empty($p['transaction_reference'])): ?>
                                                <div class="text-[11px] text-slate-500 font-mono mt-0.5">Ref: <?= e($p['transaction_reference']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-right font-mono font-bold text-xs text-slate-900">&#8377;<?= number_format((float)$p['allocated_amount'], 2) ?></td>
                                        <td><?= $pBadge ?></td>
                                        <td class="table-col-actions text-right">
                                            <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                                <?php if (!empty($p['proof_path'])): ?>
                                                    <a href="<?= e(instituteUrl('payments/proof.php?id=' . (int)$p['payment_id'])) ?>" target="_blank" class="btn btn-xs btn-outline-secondary">
                                                        <i class="fas fa-paperclip"></i> <span>Proof</span>
                                                    </a>
                                                <?php endif; ?>
                                                <?php if ($pst === 'verified'): ?>
                                                    <a href="<?= e(instituteUrl('payments/receipt.php?id=' . (int)$p['payment_id'])) ?>" target="_blank" class="btn btn-xs btn-outline-success">
                                                        <i class="fas fa-receipt"></i> <span>Receipt</span>
                                                    </a>
                                                <?php elseif (!empty($p['rejection_reason'])): ?>
                                                    <span class="text-xs text-rose-600 font-medium" title="<?= e($p['rejection_reason']) ?>">
                                                        <i class="fas fa-circle-info mr-1"></i><?= e($p['rejection_reason']) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Mobile App Cards (<= 768px) -->
                        <div class="cards-grid">
                            <?php foreach ($payments as $idx => $p):
                                $pst = (string)$p['status'];
                                $pBadge = match ($pst) {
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
                                        <?= $pBadge ?>
                                    </div>
                                    <div class="mv-card-meta-grid">
                                        <div class="mv-meta-item">
                                            <span class="mv-meta-label">Allocated</span>
                                            <span class="mv-meta-val font-mono font-bold">&#8377;<?= number_format((float)$p['allocated_amount'], 2) ?></span>
                                        </div>
                                        <?php if (!empty($p['receipt_no'])): ?>
                                        <div class="mv-meta-item">
                                            <span class="mv-meta-label">Receipt No.</span>
                                            <span class="mv-meta-val font-mono text-emerald-700"><?= e($p['receipt_no']) ?></span>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($p['rejection_reason'])): ?>
                                        <div class="mv-meta-item" style="grid-column:1 / -1;">
                                            <span class="mv-meta-label">Rejection Note</span>
                                            <span class="mv-meta-val text-rose-600"><?= e($p['rejection_reason']) ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($p['proof_path']) || $pst === 'verified'): ?>
                                    <div class="mv-card-actions justify-end gap-2">
                                        <?php if (!empty($p['proof_path'])): ?>
                                            <a href="<?= e(instituteUrl('payments/proof.php?id=' . (int)$p['payment_id'])) ?>" target="_blank" class="btn btn-xs btn-outline-secondary">
                                                <i class="fas fa-paperclip mr-1"></i>Proof
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($pst === 'verified'): ?>
                                            <a href="<?= e(instituteUrl('payments/receipt.php?id=' . (int)$p['payment_id'])) ?>" target="_blank" class="btn btn-xs btn-outline-success">
                                                <i class="fas fa-receipt mr-1"></i>Receipt
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <?php if ($canSubmitPay): ?>
    <script>
    (function () {
        const maxAmount = <?= json_encode((float)$allocatableStr) ?>;
        const maxFormatted = maxAmount.toFixed(2);
        const amtBox = document.getElementById('payAmountBox');
        const amtInput = document.getElementById('payAmountInput');
        const modeFullBtn = document.getElementById('modeFullBtn');
        const modePartialBtn = document.getElementById('modePartialBtn');
        const modeHelp = document.getElementById('amountModeHelp');
        const remainingHint = document.getElementById('remainingAfterHint');
        const submitLabel = document.getElementById('paySubmitLabel');
        const methodGrid = document.getElementById('payMethodGrid');
        const dropzone = document.getElementById('proofDropzone');
        const fileInput = document.getElementById('paymentProofInput');
        const emptyState = document.getElementById('proofEmptyState');
        const dropTitle = document.getElementById('proofDropTitle');
        const selectedState = document.getElementById('proofSelectedState');
        const thumbWrap = document.getElementById('proofThumbWrap');
        const fileNameEl = document.getElementById('proofFileName');
        const fileMetaEl = document.getElementById('proofFileMeta');
        const proofBadge = document.getElementById('proofBadge');
        const changeBtn = document.getElementById('proofChangeBtn');
        const clearBtn = document.getElementById('proofClearBtn');
        const proofErrMsg = document.getElementById('proofErrorMsg');
        let proofObjUrl = null;
        let proofDragDepth = 0;
        const proofIdleTitle = 'Drag & drop payment proof here';
        const checkoutForm = document.getElementById('instPayCheckoutForm');
        const submitBtn = document.getElementById('paySubmitBtn');
        let isPartialMode = false;

        function formatInr(n) {
            return Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function syncAmountUI() {
            if (!amtInput) return;
            const val = parseFloat(amtInput.value || '0');
            const safeVal = Number.isFinite(val) ? Math.max(0, Math.min(val, maxAmount)) : 0;
            const rem = Math.max(0, maxAmount - safeVal);
            if (remainingHint) {
                remainingHint.textContent = 'After submission: \u20B9' + formatInr(rem) + ' left';
            }
            if (submitLabel) {
                submitLabel.textContent = 'Submit \u20B9' + formatInr(safeVal) + ' Payment for Verification';
            }
        }

        function setAmountMode(partial) {
            if (!amtInput) return;
            isPartialMode = Boolean(partial);
            modeFullBtn?.classList.toggle('is-active', !isPartialMode);
            modePartialBtn?.classList.toggle('is-active', isPartialMode);
            amtInput.readOnly = !isPartialMode;
            amtBox?.classList.toggle('is-readonly', !isPartialMode);

            if (!isPartialMode) {
                amtInput.value = maxFormatted;
                if (modeHelp) modeHelp.textContent = 'Full balance locked — choose Partial to edit';
            } else {
                if (modeHelp) modeHelp.textContent = 'Allowed range: \u20B90.01 \u2013 \u20B9' + formatInr(maxAmount);
                amtInput.focus();
                amtInput.select();
            }
            syncAmountUI();
        }

        modeFullBtn?.addEventListener('click', () => setAmountMode(false));
        modePartialBtn?.addEventListener('click', () => setAmountMode(true));
        amtInput?.addEventListener('input', syncAmountUI);
        setAmountMode(false);

        if (methodGrid) {
            methodGrid.querySelectorAll('.ip-method-radio').forEach((radio) => {
                radio.addEventListener('change', () => {
                    methodGrid.querySelectorAll('.ip-method-card').forEach((card) => {
                        const r = card.querySelector('.ip-method-radio');
                        card.classList.toggle('is-selected', Boolean(r && r.checked));
                    });
                });
            });
        }

        function fmtProofBytes(bytes) {
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
            return (bytes / 1048576).toFixed(2) + ' MB';
        }

        function showProofError(msg) {
            if (proofErrMsg) {
                proofErrMsg.innerHTML = '<i class="fa-solid fa-circle-exclamation mr-1"></i>' + msg;
                proofErrMsg.classList.remove('hidden');
            }
            dropzone?.classList.add('is-invalid');
        }

        function clearProofError() {
            dropzone?.classList.remove('is-invalid');
            proofErrMsg?.classList.add('hidden');
        }

        function renderSelectedFile(file, assignToInput) {
            if (!dropzone) return;
            if (!file) {
                if (proofObjUrl) { URL.revokeObjectURL(proofObjUrl); proofObjUrl = null; }
                if (fileInput) fileInput.value = '';
                dropzone.classList.remove('has-file', 'is-dragover');
                if (dropTitle) dropTitle.textContent = proofIdleTitle;
                emptyState?.classList.remove('hidden');
                selectedState?.classList.add('hidden');
                if (thumbWrap) thumbWrap.innerHTML = '<i class="fa-solid fa-file-invoice text-3xl text-slate-400"></i>';
                return;
            }
            const okTypes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
            const extOk = /\.(jpe?g|png|webp|pdf)$/i.test(file.name || '');
            const t = (file.type || '').toLowerCase();
            if (!okTypes.includes(t) && !(t === '' && extOk)) {
                renderSelectedFile(null, false);
                showProofError('Please upload a valid JPG, PNG, WEBP image or PDF receipt.');
                return;
            }
            if (assignToInput && fileInput) {
                try {
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    fileInput.files = dt.files;
                } catch {}
            }
            clearProofError();
            if (proofObjUrl) { URL.revokeObjectURL(proofObjUrl); proofObjUrl = null; }
            dropzone.classList.add('has-file');
            emptyState?.classList.add('hidden');
            selectedState?.classList.remove('hidden');
            if (fileNameEl) fileNameEl.textContent = file.name || 'payment-proof';
            if (fileMetaEl) fileMetaEl.textContent = fmtProofBytes(file.size);
            const isImg = t.startsWith('image/') || /\.(jpe?g|png|webp)$/i.test(file.name || '');
            if (proofBadge) {
                proofBadge.textContent = isImg ? 'Ready to upload' : 'PDF receipt ready';
                proofBadge.className = 'acesd-dz-badge ' + (isImg ? 'acesd-dz-badge--ready' : 'acesd-dz-badge--pdf');
            }
            if (thumbWrap) {
                if (isImg) {
                    proofObjUrl = URL.createObjectURL(file);
                    thumbWrap.innerHTML = '';
                    const img = document.createElement('img');
                    img.alt = 'Payment proof preview';
                    img.onload = () => {
                        if (fileMetaEl && img.naturalWidth && img.naturalHeight) {
                            fileMetaEl.textContent = `${fmtProofBytes(file.size)} · ${img.naturalWidth} × ${img.naturalHeight} px`;
                        }
                    };
                    img.src = proofObjUrl;
                    thumbWrap.appendChild(img);
                } else {
                    thumbWrap.innerHTML = '<div class="text-center py-3"><i class="fa-solid fa-file-pdf text-4xl text-rose-600 mb-2 block"></i><span class="text-xs font-bold text-slate-700">PDF Document Attached</span></div>';
                }
            }
        }

        if (dropzone && fileInput) {
            dropzone.addEventListener('click', (e) => {
                if (e.target.closest('#proofChangeBtn') || e.target.closest('#proofClearBtn')) return;
                if (!dropzone.classList.contains('has-file')) fileInput.click();
            });
            dropzone.addEventListener('keydown', (e) => {
                if ((e.key === 'Enter' || e.key === ' ') && !dropzone.classList.contains('has-file')) {
                    e.preventDefault();
                    fileInput.click();
                }
            });
            changeBtn?.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                fileInput.click();
            });
            fileInput.addEventListener('change', () => {
                renderSelectedFile(fileInput.files && fileInput.files[0] ? fileInput.files[0] : null, false);
            });
            ['dragenter', 'dragover'].forEach((evt) => {
                dropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    if (evt === 'dragenter') proofDragDepth++;
                    dropzone.classList.add('is-dragover');
                    if (dropTitle && !dropzone.classList.contains('has-file')) dropTitle.textContent = 'Drop payment proof here';
                });
            });
            ['dragleave', 'dragend'].forEach((evt) => {
                dropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    if (evt === 'dragleave') proofDragDepth = Math.max(0, proofDragDepth - 1);
                    if (proofDragDepth === 0 || evt === 'dragend') {
                        dropzone.classList.remove('is-dragover');
                        if (dropTitle && !dropzone.classList.contains('has-file')) dropTitle.textContent = proofIdleTitle;
                    }
                });
            });
            dropzone.addEventListener('drop', (e) => {
                e.preventDefault();
                e.stopPropagation();
                proofDragDepth = 0;
                dropzone.classList.remove('is-dragover');
                if (dropTitle && !dropzone.classList.contains('has-file')) dropTitle.textContent = proofIdleTitle;
                const files = e.dataTransfer?.files;
                if (files && files.length > 0) {
                    renderSelectedFile(files[0], true);
                }
            });
            ['dragover', 'drop'].forEach((evt) => {
                window.addEventListener(evt, (e) => {
                    if (e.target !== dropzone && !dropzone.contains(e.target)) e.preventDefault();
                });
            });
        }

        clearBtn?.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            clearProofError();
            renderSelectedFile(null, false);
        });

        checkoutForm?.addEventListener('submit', function (e) {
            const hasProof = Boolean(fileInput && fileInput.files && fileInput.files.length > 0);
            if (!hasProof) {
                e.preventDefault();
                dropzone?.classList.add('is-invalid');
                proofErrMsg?.classList.remove('hidden');
                dropzone?.focus();
                dropzone?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
            clearProofError();
            if (submitBtn && checkoutForm.checkValidity()) {
                submitBtn.disabled = true;
                if (submitLabel) submitLabel.textContent = 'Submitting Payment...';
            }
        });
    })();
    </script>
    <?php endif; ?>
</body>
</html>
