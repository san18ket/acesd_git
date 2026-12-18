<?php
declare(strict_types=1);

$requiredPermission = 'institute_payments_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$reqId      = max(0, (int)($_GET['request_id'] ?? $_GET['id'] ?? $_POST['request_id'] ?? 0));
$selectedId = max(0, (int)($_GET['payment_id'] ?? $_POST['payment_id'] ?? 0));
$adminId    = (int)($_SESSION['admin_id'] ?? 0);

$row = $reqId > 0 ? getCertificateRequestById($reqId, null) : null;
if (!$row) {
    flashSet('cert_req_err', 'Certificate request not found.');
    header('Location: requests.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('cert_vpay_err', 'Security token invalid or expired.');
    } else {
        $action = trim((string)($_POST['action'] ?? ''));
        $payId  = (int)($_POST['payment_id'] ?? 0);
        $pdo    = getPdo();
        $chk    = $pdo->prepare("
            SELECT ip.`id`, ip.`status`
            FROM `institute_payments` ip
            INNER JOIN `institute_payment_allocations` ipa ON ipa.`payment_id` = ip.`id`
            WHERE ip.`id` = :pid AND ipa.`certificate_request_id` = :rid
            LIMIT 1
        ");
        $chk->execute([':pid' => $payId, ':rid' => $reqId]);
        $payRow = $chk->fetch(PDO::FETCH_ASSOC);

        if (!$payRow) {
            flashSet('cert_vpay_err', 'Selected payment submission was not found for this certificate request.');
        } elseif ($action === 'verify_payment') {
            if ((string)$payRow['status'] !== 'pending_verification') {
                flashSet('cert_vpay_err', 'This payment submission is no longer pending verification.');
            } else {
                $remarks = trim((string)($_POST['remarks'] ?? ''));
                $res = verifyInstitutePayment($payId, $adminId, $remarks);
                flashSet(!empty($res['success']) ? 'cert_vpay_ok' : 'cert_vpay_err', (string)($res['message'] ?? 'Payment verification completed.'));
            }
        } elseif ($action === 'reject_payment') {
            if ((string)$payRow['status'] !== 'pending_verification') {
                flashSet('cert_vpay_err', 'Only pending payments can be rejected.');
            } else {
                $reason = trim((string)($_POST['reason'] ?? ''));
                $res = rejectInstitutePayment($payId, $adminId, $reason);
                flashSet(!empty($res['success']) ? 'cert_vpay_ok' : 'cert_vpay_err', (string)($res['message'] ?? 'Payment rejected.'));
            }
        } else {
            flashSet('cert_vpay_err', 'Unsupported action.');
        }
        $selectedId = $payId;
    }
    header('Location: verify_payment.php?request_id=' . $reqId . ($selectedId > 0 ? '&payment_id=' . $selectedId : ''));
    exit;
}

// Re-fetch authoritative records
$row      = getCertificateRequestById($reqId, null);
$elig     = $row['eligibility'] ?? evaluateCertificateRequestEligibility($reqId);
$summary  = getCertificateRequestPaymentSummary($reqId);
$payments = getCertificateRequestPaymentHistory($reqId);
$payMeta  = getCertificatePaymentStatusMeta((string)$elig['effective_payment_status']);
$csrf     = ensureCsrfToken();

// Pick active payment submission (prefer requested payment_id, else first pending_verification, else latest)
$activeAlloc = null;
if ($selectedId > 0) {
    foreach ($payments as $p) {
        if ((int)$p['payment_id'] === $selectedId) {
            $activeAlloc = $p;
            break;
        }
    }
}
if (!$activeAlloc) {
    foreach ($payments as $p) {
        if ((string)$p['status'] === 'pending_verification') {
            $activeAlloc = $p;
            break;
        }
    }
}
if (!$activeAlloc && !empty($payments)) {
    $activeAlloc = $payments[0];
}

$activePay = $activeAlloc ? getInstitutePaymentById((int)$activeAlloc['payment_id'], null) : null;
$activePid = $activePay ? (int)$activePay['id'] : 0;
$activeSt  = $activePay ? (string)$activePay['status'] : '';

$proofExt   = $activePay && !empty($activePay['proof_path']) ? strtolower(pathinfo((string)$activePay['proof_path'], PATHINFO_EXTENSION)) : '';
$proofUrl   = $activePay && !empty($activePay['proof_path']) ? ('../institute-payments/proof.php?id=' . $activePid) : '';
$receiptUrl = $activePay && $activeSt === 'verified' ? ('../institute-payments/receipt.php?id=' . $activePid) : '';
$isProofImg = in_array($proofExt, ['jpg', 'jpeg', 'png', 'webp'], true);
$isProofPdf = ($proofExt === 'pdf');

$feeStr         = minorUnitsToDecimal((int)$summary['fee_minor']);
$verifiedStr    = minorUnitsToDecimal((int)$summary['verified_paid_minor']);
$pendingStr     = minorUnitsToDecimal((int)$summary['pending_allocated_minor']);
$outstandingStr = minorUnitsToDecimal((int)$summary['outstanding_minor']);
$waivedStr      = minorUnitsToDecimal((int)$summary['waived_minor']);

$heroPillCls = match ($activeSt) {
    'verified'             => 'is-success',
    'rejected', 'reversed' => 'is-danger',
    default                => 'is-warning',
};
$heroPillTxt = match ($activeSt) {
    'verified'             => 'Verified',
    'pending_verification' => 'Pending Verification',
    'rejected'             => 'Rejected',
    'reversed'             => 'Reversed',
    default                => $payMeta['label'],
};

$photo    = !empty($row['student_photo']) ? resolveUploadUrl('students', (string)$row['student_photo']) : '';
$initials = strtoupper(mb_substr((string)($row['student_name'] ?? 'S'), 0, 1));

$flashOk  = flashGet('cert_vpay_ok');
$flashErr = flashGet('cert_vpay_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Verify Payment <?= e($row['request_no']) ?> — ACESD Admin</title>
    <style>
        .vp-kpi-strip {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }
        @media (max-width: 991px) {
            .vp-kpi-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        }
        @media (max-width: 360px) {
            .vp-kpi-strip { grid-template-columns: 1fr; }
        }
        .vp-kpi-tile {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 16px 18px;
            box-shadow: 0 2px 10px -2px rgba(0, 45, 84, 0.06);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .vp-kpi-tile.is-navy { border-left: 4px solid #002d54; }
        .vp-kpi-tile.is-emerald { border-left: 4px solid #059669; }
        .vp-kpi-tile.is-amber { border-left: 4px solid #d97706; }
        .vp-kpi-tile.is-rose { border-left: 4px solid #dc2626; }
        .vp-kpi-ico {
            width: 40px;
            height: 40px;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
        }
        .vp-kpi-tile.is-navy .vp-kpi-ico { background: #f0f5fa; color: #002d54; }
        .vp-kpi-tile.is-emerald .vp-kpi-ico { background: #ecfdf5; color: #059669; }
        .vp-kpi-tile.is-amber .vp-kpi-ico { background: #fffbeb; color: #d97706; }
        .vp-kpi-tile.is-rose .vp-kpi-ico { background: #fef2f2; color: #dc2626; }

        .vapp-pms-wrap.vp-wrap .info-card {
            opacity: 1 !important;
            animation: none !important;
        }
        .vp-proof-stage {
            background: #f1f5f9;
            background-image: radial-gradient(#cbd5e1 1px, transparent 1px);
            background-size: 16px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            min-height: 380px;
            max-height: 560px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: auto;
            padding: 16px;
            position: relative;
        }
        .vp-proof-img {
            max-width: 100%;
            max-height: 510px;
            border-radius: 10px;
            box-shadow: 0 10px 30px -6px rgba(15, 23, 42, 0.25);
            object-fit: contain;
            background: #ffffff;
            cursor: zoom-in;
            transition: transform 0.2s ease;
        }
        .vp-proof-img.is-zoomed {
            max-width: none;
            max-height: none;
            width: 150%;
            cursor: zoom-out;
        }
        .vp-proof-pdf {
            width: 100%;
            height: 480px;
            border: 0;
            border-radius: 10px;
            background: #ffffff;
        }
        .vp-kv-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.84rem;
        }
        .vp-kv-row:last-child { border-bottom: 0; }
        .vp-verify-btn {
            width: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            padding: 13px 20px;
            border-radius: 12px;
            border: 0;
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            color: #ffffff;
            font-size: 0.92rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 8px 18px -4px rgba(5, 150, 105, 0.36);
            transition: transform 0.16s ease, box-shadow 0.16s ease;
        }
        .vp-verify-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 24px -4px rgba(5, 150, 105, 0.44);
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <div class="vapp-pms-wrap vp-wrap">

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

            <!-- Compact Gradient Hero Banner -->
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
                                        <h1 class="client-title">Verify Payment</h1>
                                        <span class="header-status-pill <?= e($heroPillCls) ?>"><?= e($heroPillTxt) ?></span>
                                        <span class="header-status-pill font-mono"><?= e($row['request_no']) ?></span>
                                    </div>
                                    <div class="client-meta">
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-user-graduate"></i>
                                            <span><?= e($row['student_name']) ?> (<span class="font-mono"><?= e($row['student_code']) ?></span>)</span>
                                        </span>
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-building-columns"></i>
                                            <span><?= e($row['centre_name']) ?> (<?= e($row['centre_code']) ?>)</span>
                                        </span>
                                        <span class="client-meta-item">
                                            <i class="fa-solid fa-book-open"></i>
                                            <span><?= e($row['course_name']) ?></span>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="action-buttons">
                            <a href="request_view.php?id=<?= $reqId ?>" class="vapp-btn-action is-approve">
                                <i class="fa-solid fa-file-lines"></i>
                                <span>Request Details</span>
                            </a>
                            <a href="../institute-payments/index.php?status=pending" class="vapp-btn-action">
                                <i class="fa-solid fa-money-check-dollar"></i>
                                <span>Payments Console</span>
                            </a>
                            <a href="requests.php" class="vapp-btn-action">
                                <i class="fa-solid fa-arrow-left"></i>
                                <span>Back to Requests</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Financial Summary Strip -->
            <div class="vp-kpi-strip">
                <div class="vp-kpi-tile is-navy">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Certification Fee</div>
                        <div class="mt-1 font-mono text-xl font-extrabold text-[#002d54]">&#8377;<?= number_format((float)$feeStr, 2) ?></div>
                        <div class="text-[11px] text-slate-400 mt-0.5">Request total charge</div>
                    </div>
                    <div class="vp-kpi-ico"><i class="fa-solid fa-file-invoice-dollar"></i></div>
                </div>

                <div class="vp-kpi-tile is-emerald">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Verified Paid</div>
                        <div class="mt-1 font-mono text-xl font-extrabold text-emerald-700">&#8377;<?= number_format((float)$verifiedStr, 2) ?></div>
                        <div class="text-[11px] text-slate-400 mt-0.5"><?= (float)$waivedStr > 0 ? '+ &#8377;' . number_format((float)$waivedStr, 2) . ' waived' : 'Confirmed revenue' ?></div>
                    </div>
                    <div class="vp-kpi-ico"><i class="fa-solid fa-circle-check"></i></div>
                </div>

                <div class="vp-kpi-tile is-amber">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Pending Verif.</div>
                        <div class="mt-1 font-mono text-xl font-extrabold text-amber-700">&#8377;<?= number_format((float)$pendingStr, 2) ?></div>
                        <div class="text-[11px] text-slate-400 mt-0.5">Awaiting finance approval</div>
                    </div>
                    <div class="vp-kpi-ico"><i class="fa-solid fa-hourglass-half"></i></div>
                </div>

                <div class="vp-kpi-tile <?= (float)$outstandingStr > 0 ? 'is-rose' : 'is-emerald' ?>">
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider <?= (float)$outstandingStr > 0 ? 'text-rose-700' : 'text-emerald-700' ?>">Remaining Due</div>
                        <div class="mt-1 font-mono text-xl font-extrabold <?= (float)$outstandingStr > 0 ? 'text-rose-700' : 'text-emerald-700' ?>">&#8377;<?= number_format((float)$outstandingStr, 2) ?></div>
                        <div class="text-[11px] text-slate-400 mt-0.5"><?= (float)$outstandingStr > 0 ? 'After verified payments' : 'Fully settled' ?></div>
                    </div>
                    <div class="vp-kpi-ico"><i class="fa-solid <?= (float)$outstandingStr > 0 ? 'fa-scale-unbalanced' : 'fa-shield-check' ?>"></i></div>
                </div>
            </div>

            <?php if (!$activePay): ?>
                <div class="info-card">
                    <div class="card-body-modern">
                        <div class="empty-state">
                            <i class="fa-solid fa-receipt"></i>
                            <h4>No Payment Submissions Found</h4>
                            <p>No institute payment submission is linked to certificate request <span class="font-mono font-bold"><?= e($row['request_no']) ?></span> yet.</p>
                            <div class="empty-actions">
                                <a href="request_view.php?id=<?= $reqId ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">Open Request Details</a>
                                <a href="requests.php" class="btn btn-sm btn-outline-secondary">Back to Requests</a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>

                <!-- Submission Switcher if Multiple Submissions Exist -->
                <?php if (count($payments) > 1): ?>
                    <div class="vapp-tabs mb-5">
                        <?php foreach ($payments as $pTab):
                            $pTabId = (int)$pTab['payment_id'];
                            $pIsAct = ($pTabId === $activePid);
                            $pStTag = match ((string)$pTab['status']) {
                                'verified'             => 'Verified',
                                'pending_verification' => 'Pending',
                                'rejected'             => 'Rejected',
                                default                => ucfirst((string)$pTab['status']),
                            };
                        ?>
                            <a href="verify_payment.php?request_id=<?= $reqId ?>&payment_id=<?= $pTabId ?>" class="vapp-tab-link <?= $pIsAct ? 'active' : '' ?>">
                                <i class="fa-solid fa-receipt"></i>
                                <span class="font-mono"><?= e($pTab['payment_no']) ?></span>
                                <span class="vapp-tab-badge"><?= e($pStTag) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- 2-Column Finance Verification Workbench -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start mb-6">

                    <!-- Left: Proof Preview Card -->
                    <div class="lg:col-span-7">
                        <div class="info-card !mb-0">
                            <div class="card-header-modern !flex-nowrap">
                                <div class="card-title-section min-w-0">
                                    <div class="card-icon-modern client"><i class="fa-solid fa-file-shield"></i></div>
                                    <div class="min-w-0">
                                        <h3 class="card-title-modern">Uploaded Payment Proof</h3>
                                        <p class="text-xs text-slate-500 mt-0.5 mb-0 truncate">Inspect screenshot or bank receipt</p>
                                    </div>
                                </div>
                                <?php if ($proofUrl !== ''): ?>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <?php if ($isProofImg): ?>
                                            <button type="button" id="vpZoomBtn" class="btn btn-xs btn-outline-secondary whitespace-nowrap">
                                                <i class="fa-solid fa-magnifying-glass-plus mr-1"></i> Zoom
                                            </button>
                                        <?php endif; ?>
                                        <a href="<?= e($proofUrl) ?>" target="_blank" class="btn btn-xs btn-outline-primary whitespace-nowrap">
                                            <i class="fa-solid fa-up-right-from-square mr-1"></i> Open
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="card-body-modern">
                                <?php if ($proofUrl === ''): ?>
                                    <div class="vp-proof-stage">
                                        <div class="text-center max-w-xs space-y-2 p-4">
                                            <div class="mx-auto size-12 rounded-2xl bg-white border border-slate-200 flex items-center justify-center text-slate-400 text-xl">
                                                <i class="fa-solid fa-file-circle-question"></i>
                                            </div>
                                            <div class="text-sm font-bold text-slate-800">No Proof File Attached</div>
                                            <p class="text-xs text-slate-500 mb-0">This submission was recorded without an uploaded payment screenshot or PDF receipt.</p>
                                        </div>
                                    </div>
                                <?php elseif ($isProofImg): ?>
                                    <div class="vp-proof-stage">
                                        <img src="<?= e($proofUrl) ?>" alt="Payment Proof <?= e($activePay['payment_no']) ?>" id="vpProofImg" class="vp-proof-img" />
                                    </div>
                                <?php elseif ($isProofPdf): ?>
                                    <div class="vp-proof-stage !p-2">
                                        <iframe src="<?= e($proofUrl) ?>" class="vp-proof-pdf" title="Payment Proof PDF"></iframe>
                                    </div>
                                <?php else: ?>
                                    <div class="vp-proof-stage">
                                        <div class="text-center space-y-3">
                                            <i class="fa-solid fa-file-invoice text-4xl text-[#002d54]"></i>
                                            <div class="text-sm font-bold text-slate-800">Attachment Ready (<?= e(strtoupper($proofExt ?: 'FILE')) ?>)</div>
                                            <a href="<?= e($proofUrl) ?>" target="_blank" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">
                                                <i class="fa-solid fa-download mr-1"></i> Open Payment Proof
                                            </a>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Right: Submission Audit & Decision Card -->
                    <div class="lg:col-span-5">
                        <div class="info-card !mb-0">
                            <div class="card-header-modern">
                                <div class="card-title-section">
                                    <div class="card-icon-modern creds"><i class="fa-solid fa-clipboard-check"></i></div>
                                    <h3 class="card-title-modern">Payment Audit &amp; Decision</h3>
                                </div>
                                <span class="card-badge font-mono"><?= e($activePay['payment_no']) ?></span>
                            </div>

                            <div class="card-body-modern space-y-5">
                                <!-- Submission Metadata -->
                                <div>
                                    <div class="vp-kv-row">
                                        <span class="text-slate-500 font-medium">Payment Reference</span>
                                        <span class="font-mono font-bold text-[#002d54]"><?= e($activePay['payment_no']) ?></span>
                                    </div>
                                    <div class="vp-kv-row">
                                        <span class="text-slate-500 font-medium">Payment Date</span>
                                        <span class="font-semibold text-slate-900"><?= e(date('d M Y', strtotime((string)$activePay['payment_date']))) ?></span>
                                    </div>
                                    <div class="vp-kv-row">
                                        <span class="text-slate-500 font-medium">Payment Method</span>
                                        <span class="font-semibold text-slate-900"><?= e(VALID_INSTITUTE_PAYMENT_METHODS[$activePay['payment_method']] ?? ucwords(str_replace('_', ' ', (string)$activePay['payment_method']))) ?></span>
                                    </div>
                                    <?php if (!empty($activePay['transaction_reference'])): ?>
                                    <div class="vp-kv-row">
                                        <span class="text-slate-500 font-medium">Transaction / UTR</span>
                                        <span class="font-mono text-slate-800"><?= e($activePay['transaction_reference']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (!empty($activePay['submitted_by_username'])): ?>
                                    <div class="vp-kv-row">
                                        <span class="text-slate-500 font-medium">Submitted By</span>
                                        <span class="text-slate-800"><?= e($activePay['submitted_by_username']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <div class="vp-kv-row">
                                        <span class="text-slate-500 font-medium">Allocated to <?= e($row['request_no']) ?></span>
                                        <span class="font-mono text-lg font-extrabold text-emerald-700">&#8377;<?= e(number_format((float)$activeAlloc['allocated_amount'], 2)) ?></span>
                                    </div>
                                    <?php if ((float)$activePay['amount'] !== (float)$activeAlloc['allocated_amount']): ?>
                                    <div class="vp-kv-row">
                                        <span class="text-slate-500 font-medium">Total Batch Payment</span>
                                        <span class="font-mono font-bold text-slate-900">&#8377;<?= e(number_format((float)$activePay['amount'], 2)) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($activePay['remarks'])): ?>
                                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 text-xs text-slate-700">
                                        <div class="text-[11px] font-bold uppercase text-slate-500 mb-1">Institute Remarks</div>
                                        <div><?= e($activePay['remarks']) ?></div>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($activePay['allocations']) && count($activePay['allocations']) > 1): ?>
                                    <div class="rounded-xl bg-sky-50 border border-sky-200 p-3 text-xs">
                                        <div class="font-bold text-sky-900 mb-1.5">
                                            <i class="fa-solid fa-layer-group mr-1"></i> Combined Batch Allocation (<?= count($activePay['allocations']) ?> Requests)
                                        </div>
                                        <div class="space-y-1">
                                            <?php foreach ($activePay['allocations'] as $al): ?>
                                                <div class="flex justify-between gap-2 text-sky-950">
                                                    <span class="truncate"><span class="font-mono font-semibold"><?= e($al['request_no']) ?></span> &bull; <?= e($al['student_name']) ?></span>
                                                    <span class="font-mono font-bold shrink-0">&#8377;<?= e(number_format((float)$al['allocated_amount'], 2)) ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <?php if ($activeSt === 'pending_verification'): ?>
                                    <!-- Approve Form -->
                                    <form method="POST" id="vpApproveForm" class="space-y-3.5 pt-2 border-t border-slate-100">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                        <input type="hidden" name="request_id" value="<?= $reqId ?>" />
                                        <input type="hidden" name="payment_id" value="<?= $activePid ?>" />
                                        <input type="hidden" name="action" value="verify_payment" />

                                        <div>
                                            <label for="vpRemarksInput" class="form-label text-xs font-bold text-slate-700 mb-1.5">Verification Remarks <span class="text-slate-400 font-normal">(Optional)</span></label>
                                            <input type="text" name="remarks" id="vpRemarksInput" maxlength="500" class="form-control rounded-xl" placeholder="e.g., Matched with bank/UPI statement..." />
                                        </div>

                                        <div class="rounded-xl bg-sky-50 border border-sky-200 p-3 text-xs text-sky-900">
                                            <i class="fa-solid fa-circle-info mr-1"></i>
                                            Verifying credits <strong>&#8377;<?= e(number_format((float)$activeAlloc['allocated_amount'], 2)) ?></strong> toward <strong><?= e($row['request_no']) ?></strong><?= ((float)$outstandingStr - (float)$activeAlloc['allocated_amount']) <= 0 ? ' and unlocks Student Verification.' : '.' ?>
                                        </div>

                                        <button type="submit" id="vpConfirmVerifyBtn" class="vp-verify-btn">
                                            <i class="fa-solid fa-circle-check"></i>
                                            <span>Confirm &amp; Verify Payment</span>
                                        </button>
                                    </form>

                                    <!-- Reject Payment Accordion -->
                                    <div class="pt-3 border-t border-slate-100">
                                        <button type="button" id="vpToggleRejectBtn" class="btn btn-sm btn-outline-danger w-full font-semibold">
                                            <i class="fa-solid fa-times-circle mr-1.5"></i> Reject This Payment Submission
                                        </button>
                                        <form method="POST" id="vpRejectForm" class="hidden mt-3 rounded-xl border border-rose-200 bg-rose-50/70 p-3.5 space-y-2.5">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                            <input type="hidden" name="request_id" value="<?= $reqId ?>" />
                                            <input type="hidden" name="payment_id" value="<?= $activePid ?>" />
                                            <input type="hidden" name="action" value="reject_payment" />
                                            <label for="vpRejectReason" class="form-label text-xs font-bold text-rose-900 mb-0">Rejection Reason <span class="text-rose-600">*</span></label>
                                            <textarea name="reason" id="vpRejectReason" rows="2" required minlength="3" maxlength="500" class="form-control form-control-sm" placeholder="State clearly why the payment proof or entry is rejected..."></textarea>
                                            <div class="flex justify-end gap-2">
                                                <button type="button" id="vpCancelRejectBtn" class="btn btn-xs btn-outline-secondary">Cancel</button>
                                                <button type="submit" class="btn btn-xs btn-danger font-semibold">Confirm Rejection</button>
                                            </div>
                                        </form>
                                    </div>

                                <?php elseif ($activeSt === 'verified'): ?>
                                    <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 space-y-3">
                                        <div class="flex items-center gap-2.5 text-emerald-900 font-bold text-sm">
                                            <i class="fa-solid fa-circle-check text-emerald-600 text-lg"></i>
                                            <span>Payment Verified &amp; Settled</span>
                                        </div>
                                        <div class="text-xs text-emerald-900 space-y-1">
                                            <?php if (!empty($activePay['receipt_no'])): ?>
                                                <div>Receipt No.: <strong class="font-mono"><?= e($activePay['receipt_no']) ?></strong></div>
                                            <?php endif; ?>
                                            <?php if (!empty($activePay['verifier_name'])): ?>
                                                <div>Verified By: <strong><?= e($activePay['verifier_name']) ?></strong></div>
                                            <?php endif; ?>
                                            <?php if (!empty($activePay['verified_at'])): ?>
                                                <div>Verified At: <span><?= e(date('d M Y, h:i A', strtotime((string)$activePay['verified_at']))) ?></span></div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex flex-wrap gap-2 pt-1">
                                            <?php if ($receiptUrl !== ''): ?>
                                                <a href="<?= e($receiptUrl) ?>" target="_blank" class="btn btn-sm btn-outline-success">
                                                    <i class="fa-solid fa-receipt mr-1"></i> Official Receipt
                                                </a>
                                            <?php endif; ?>
                                            <a href="request_view.php?id=<?= $reqId ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">
                                                <i class="fa-solid fa-arrow-right mr-1"></i> Continue Request Workflow
                                            </a>
                                        </div>
                                    </div>

                                <?php else: ?>
                                    <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 space-y-2 text-xs text-rose-900">
                                        <div class="font-bold text-sm flex items-center gap-2">
                                            <i class="fa-solid fa-circle-xmark text-rose-600"></i>
                                            <span>Status: <?= e(ucwords(str_replace('_', ' ', $activeSt))) ?></span>
                                        </div>
                                        <?php if (!empty($activePay['rejection_reason'])): ?>
                                            <div>Reason: <strong><?= e($activePay['rejection_reason']) ?></strong></div>
                                        <?php endif; ?>
                                        <div class="pt-1">
                                            <a href="request_view.php?id=<?= $reqId ?>" class="btn btn-sm btn-outline-secondary">Open Request Details</a>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    (function () {
        const zoomBtn = document.getElementById('vpZoomBtn');
        const proofImg = document.getElementById('vpProofImg');
        function toggleZoom() {
            if (!proofImg) return;
            const zoomed = proofImg.classList.toggle('is-zoomed');
            if (zoomBtn) {
                zoomBtn.innerHTML = zoomed
                    ? '<i class="fa-solid fa-magnifying-glass-minus mr-1"></i> Fit'
                    : '<i class="fa-solid fa-magnifying-glass-plus mr-1"></i> Zoom';
            }
        }
        zoomBtn?.addEventListener('click', toggleZoom);
        proofImg?.addEventListener('click', toggleZoom);

        const togRej = document.getElementById('vpToggleRejectBtn');
        const rejForm = document.getElementById('vpRejectForm');
        const canRej = document.getElementById('vpCancelRejectBtn');
        togRej?.addEventListener('click', () => {
            if (!rejForm) return;
            rejForm.classList.toggle('hidden');
            if (!rejForm.classList.contains('hidden')) {
                document.getElementById('vpRejectReason')?.focus();
            }
        });
        canRej?.addEventListener('click', () => rejForm?.classList.add('hidden'));
    })();
    </script>
</body>
</html>
