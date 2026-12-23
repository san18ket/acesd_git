<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('certificates/requests.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_creqs_err', 'Security token invalid or expired.');
    } else {
        $postAction = (string)($_POST['action'] ?? '');
        $reqId      = (int)($_POST['request_id'] ?? 0);
        if ($postAction === 'resubmit' && $reqId > 0) {
            $res = resubmitCorrectedCertificateRequest(
                $reqId,
                INSTITUTE_CENTRE_ID,
                $_POST,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
            );
            flashSet(!empty($res['success']) ? 'inst_creqs_ok' : 'inst_creqs_err', (string)($res['message'] ?? 'Updated.'));
        } elseif ($postAction === 'submit_payment' && $reqId > 0) {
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
                    flashSet('inst_creqs_ok', 'Payment ' . $res['payment_no'] . ' submitted successfully for ACESD verification.');
                } else {
                    if ($proofFile !== null) {
                        safeUnlinkUpload('payment_proofs', $proofFile);
                    }
                    flashSet('inst_creqs_err', (string)($res['message'] ?? 'Unable to submit payment.'));
                }
            } catch (Throwable $e) {
                if ($proofFile !== null) {
                    safeUnlinkUpload('payment_proofs', $proofFile);
                }
                flashSet('inst_creqs_err', $e->getMessage());
            }
        }
    }
    header('Location: ' . instituteUrl('certificates/requests.php'));
    exit;
}

$page     = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 20);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$status   = trim((string)($_GET['status'] ?? 'all'));
$search   = trim((string)($_GET['search'] ?? ''));

$isIssuedView = ($status === 'issued');

$list = listCertificateRequests([
    'centre_id'     => INSTITUTE_CENTRE_ID,
    'status'        => $isIssuedView ? 'issued' : $status,
    'search'        => $search,
    'exclude_issued'=> !$isIssuedView,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

// Authoritative institute-isolated stats
$crStats = getCertificateRequestStats(INSTITUTE_CENTRE_ID);

$isDefaultView = !$isIssuedView && $status === 'all';

$icrKpiCards = [
    ['kpi_key' => 'all', 'label' => $isDefaultView ? 'Active Requests' : 'All Requests', 'value' => (int)($isDefaultView ? ($crStats['open_total'] ?? 0) : ($crStats['total'] ?? 0)), 'icon' => 'fa-solid fa-file-signature', 'icon_class' => 'icon-navy', 'tone' => 'navy', 'selected' => $isDefaultView, 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'all'],
    ['kpi_key' => 'payment_pending', 'label' => 'Payment Pending', 'value' => (int)($crStats['payment_pending'] ?? 0), 'icon' => 'fa-solid fa-hourglass-half', 'icon_class' => 'icon-rose', 'tone' => 'rose', 'selected' => ($status === 'payment_pending'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'payment_pending'],
    ['kpi_key' => 'awaiting_certificate', 'label' => 'Awaiting Certificate', 'value' => (int)($crStats['ready_to_issue'] ?? 0), 'icon' => 'fa-solid fa-clock', 'icon_class' => 'icon-sky', 'tone' => 'sky', 'selected' => ($status === 'awaiting_certificate'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'awaiting_certificate'],
    ['kpi_key' => 'issued', 'label' => 'Issued Certificates', 'value' => (int)($crStats['issued'] ?? 0), 'icon' => 'fa-solid fa-certificate', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => $isIssuedView, 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'issued', 'href' => instituteUrl('certificates/requests.php?status=issued')],
];

$icrPills = [
    ['label' => 'All Requests', 'count' => (int)($crStats['open_total'] ?? 0), 'active' => $isDefaultView, 'filter_key' => 'status', 'filter_val' => 'all'],
    ['label' => 'Pay Pending', 'count' => (int)($crStats['payment_pending'] ?? 0), 'active' => ($status === 'payment_pending'), 'filter_key' => 'status', 'filter_val' => 'payment_pending'],
    ['label' => 'Awaiting Cert', 'count' => (int)($crStats['ready_to_issue'] ?? 0), 'active' => ($status === 'awaiting_certificate'), 'filter_key' => 'status', 'filter_val' => 'awaiting_certificate'],
    ['label' => 'Issued', 'count' => (int)($crStats['issued'] ?? 0), 'active' => $isIssuedView, 'filter_key' => 'status', 'filter_val' => 'issued', 'href' => instituteUrl('certificates/requests.php?status=issued')],
];

$ctxHidden = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? '<input type="hidden" name="ctx" value="' . e(INSTITUTE_ACTIVE_CONTEXT) . '" data-preserve="1" />'
    : '';
$ctxParam = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? ['ctx' => INSTITUTE_ACTIVE_CONTEXT]
    : [];
$activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== 'all' && !$isIssuedView ? 1 : 0) + ($isIssuedView ? 1 : 0);
$icrQueryParams = array_merge($ctxParam, ['status' => $status, 'search' => $search, 'limit' => $limit]);

$flashOk  = flashGet('inst_creqs_ok') ?: flashGet('inst_creq_ok');
$flashErr = flashGet('inst_creqs_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title><?= $isIssuedView ? 'Issued Certificates' : 'Certificate Requests' ?> — Institute Portal</title>
    <style>
        .cert-col-row { display:inline-flex; flex-wrap:nowrap; align-items:center; gap:7px; white-space:nowrap; }
        .cert-col-btn { display:inline-flex; align-items:center; justify-content:center; gap:5px; padding:5px 11px; font-size:0.75rem; font-weight:600; line-height:1.25; border-radius:8px; border:1px solid transparent; text-decoration:none !important; cursor:pointer; white-space:nowrap; transition:all .15s ease; }
        .cert-col-btn--preview { color:#002d54; background:#f8fbff; border-color:#cbd5e1; }
        .cert-col-btn--preview:hover { color:#002d54; background:#eff6ff; border-color:#0284c7; }
        .cert-col-btn--print { color:#ffffff; background:#059669; border-color:#059669; box-shadow:0 2px 6px rgba(5,150,105,.18); }
        .cert-col-btn--print:hover { color:#ffffff; background:#047857; border-color:#047857; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(appUrl('institute/certificates/requests.php')) ?>"
         data-reset-url="<?= e(instituteUrl('certificates/requests.php')) ?>"
         data-default-status="<?= $isIssuedView ? 'issued' : 'all' ?>"
         data-default-limit="20">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?= renderListingMobileHeader([
        'title'               => $isIssuedView ? 'Issued Certificates' : 'Certificate Requests',
        'back_url'            => instituteUrl('index.php'),
        'action_html'         => (!$isIssuedView && !instituteIsReadOnly()) ? '<a href="' . e(instituteUrl('certificates/request.php')) . '" class="mv-add-btn"><i class="fa-solid fa-plus"></i><span>Request</span></a>' : '',
        'form_action'         => appUrl('institute/certificates/requests.php'),
        'hidden_inputs'       => $ctxHidden,
        'search'              => $search,
        'search_placeholder'  => 'Search req no, student, course…',
        'active_filter_count' => $activeFilterCount,
        'pills'               => $icrPills,
    ]) ?>

    <?php
    $hdrActions = (!$isIssuedView && !instituteIsReadOnly())
        ? '<a href="' . e(instituteUrl('payments/index.php')) . '" class="btn btn-outline"><i class="fas fa-indian-rupee-sign text-emerald-600"></i><span>Certificate Payments</span></a>'
          . '<a href="' . e(instituteUrl('certificates/request.php')) . '" class="btn btn-primary"><i class="fas fa-plus"></i><span>Request Certificate</span></a>'
        : '<a href="' . e(instituteUrl('payments/index.php')) . '" class="btn btn-outline"><i class="fas fa-receipt"></i><span>Payment History</span></a>';

    echo renderListingPageHeader([
        'title'       => $isIssuedView ? 'Issued Certificates' : 'Certificate Requests',
        'description' => $isIssuedView ? 'View and manage issued and delivered physical ACESD certificates.' : 'Track certification charge payment status and physical ACESD certificate issuance.',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('index.php')],
            ['label' => 'Certificates'],
            ['label' => $isIssuedView ? 'Issued Certificates' : 'Requests'],
        ],
        'actions'     => $hdrActions,
    ]);
    ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <?= renderListingKpiGrid($icrKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="<?= e(appUrl('institute/certificates/requests.php')) ?>" id="listingFilterForm" class="filter-bar-compact">
        <?= $ctxHidden ?>
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search request no, student name, ID, course…" autocomplete="off" />
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="status" class="fbc-select" title="Request Status">
            <?php if ($isIssuedView): ?>
                <option value="issued" selected>Issued</option>
                <option value="delivered">Delivered</option>
                <option value="all">All Issued</option>
            <?php else: ?>
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Requests</option>
                <option value="payment_pending" <?= $status === 'payment_pending' ? 'selected' : '' ?>>Payment Pending</option>
                <option value="awaiting_certificate" <?= $status === 'awaiting_certificate' ? 'selected' : '' ?>>Awaiting Certificate</option>
                <option value="issued" <?= $status === 'issued' ? 'selected' : '' ?>>Issued</option>
                <option value="correction_required" <?= $status === 'correction_required' ? 'selected' : '' ?>>Correction Required</option>
                <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option>
            <?php endif; ?>
        </select>

        <select name="limit" class="fbc-select fbc-select--limit" data-default="20" title="Records per page">
            <?= renderListingPerPageOptions($limit, [10, 15, 20, 25, 50, 100]) ?>
        </select>

        <div class="fbc-actions">
            <button type="button" id="refreshBtn" class="fbc-btn" title="Refresh Listing">
                <i class="fa-solid fa-rotate-right"></i>
            </button>
            <div id="fbcClearWrapper" style="<?= $activeFilterCount > 0 ? '' : 'display:none;' ?>">
                <button type="button" id="filterClearBtn" class="fbc-btn fbc-btn--clear" title="Clear All Filters">
                    <i class="fa-solid fa-filter-circle-xmark"></i>
                    <span>Clear (<?= $activeFilterCount ?>)</span>
                </button>
            </div>
        </div>
    </form>

    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader($isIssuedView ? 'Issued Certificates' : 'Certificate Requests', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?php if ($isIssuedView): ?>
                <?= renderListingEmptyState('No Issued Certificates Found', 'No issued or delivered certificates match your selected filters.', '', 'fas fa-certificate') ?>
            <?php else: ?>
                <?= renderListingEmptyState('No Certificate Requests Found', 'No certificate requests match your selected filters.', !instituteIsReadOnly() ? '<a href="' . e(instituteUrl('certificates/request.php')) . '" class="btn btn-primary">+ Request Certificate</a>' : '', 'fas fa-file-signature') ?>
            <?php endif; ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <?php if ($isIssuedView): ?>
                                <th style="width:68px;">Sr. No.</th>
                                <th>Student</th>
                                <th class="col-priority-2">Course</th>
                                <th class="col-priority-2">Certificate Number</th>
                                <th class="col-priority-3">Issue Date</th>
                                <th class="col-priority-2">Certificate</th>
                                <th class="table-col-actions text-right">Actions</th>
                            <?php else: ?>
                                <th style="width:68px;">Sr. No.</th>
                                <th>Student</th>
                                <th class="col-priority-2">Course</th>
                                <th>Payment</th>
                                <th>Status</th>
                                <th class="text-center" style="min-width:145px;">Make Payment</th>
                                <th class="table-col-actions text-right">Actions</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $instSimpleState = static function (array $r, array $elig): array {
                            $st = (string)$r['status'];
                            if ($st === 'issued') {
                                $deliv = (($r['cert_delivery_status'] ?? 'issued') === 'delivered');
                                return [$deliv ? 'Delivered' : 'Issued', $deliv ? 'info' : 'success', $deliv ? 'Physical Certificate Delivered' : 'Physical Certificate Issued'];
                            }
                            if ($st === 'rejected') {
                                return ['Rejected', 'danger', 'Rejected'];
                            }
                            if ($st === 'correction_required') {
                                return ['Correction', 'warning', 'Correction Required'];
                            }
                            if (!empty($elig['is_payment_settled'])) {
                                return ['Awaiting Cert', 'info', 'Awaiting Certificate'];
                            }
                            if (($elig['primary_action_key'] ?? '') === 'verify_payment') {
                                return ['Awaiting Verif.', 'warning', 'Awaiting Payment Verification'];
                            }
                            return ['Payment Due', 'danger', 'Make Payment'];
                        };
                        foreach ($rows as $idx => $r):
                            $serialNo         = (($page - 1) * $limit) + $idx + 1;
                            $elig             = $r['eligibility'] ?? evaluateCertificateRequestEligibility($r);
                            $feeStr           = (string)$elig['certification_fee'];
                            $paidStr          = (string)$elig['verified_paid_amount'];
                            $waivedStr        = (string)$elig['waived_amount'];
                            $pendingStr       = (string)($elig['pending_alloc_amount'] ?? '0.00');
                            $outstStr         = (string)$elig['outstanding_amount'];
                            $outstMinor       = (int)$elig['outstanding_minor'];
                            $allocatableMinor = !empty($elig['is_waived'])
                                ? 0
                                : max(0, (int)($elig['fee_minor'] ?? 0) - (int)($elig['verified_paid_minor'] ?? 0) - (int)($elig['waived_minor'] ?? 0) - (int)($elig['pending_alloc_minor'] ?? 0));
                            $allocatableStr   = minorUnitsToDecimal($allocatableMinor);
                            $st               = (string)$r['status'];
                            $effPay           = (string)$elig['effective_payment_status'];
                            $payPill          = match ($effPay) {
                                'verified_paid'     => renderListingStatusPill('Paid', 'success'),
                                'payment_submitted' => renderListingStatusPill('Unverified', 'warning'),
                                'partially_paid'    => renderListingStatusPill('Partial', 'warning'),
                                'fee_waived'        => renderListingStatusPill('Waived', 'purple'),
                                'rejected_payment'  => renderListingStatusPill('Rejected', 'danger'),
                                default             => renderListingStatusPill('Unpaid', 'danger'),
                            };
                            [$simpleBadgeText, $simpleBadgeTone, $simpleStatusLabel] = $instSimpleState($r, $elig);
                            $stPill         = renderListingStatusPill($simpleBadgeText, $simpleBadgeTone);
                            $reqViewUrl     = instituteUrl('certificates/request_view.php?id=' . (int)$r['id']);
                            $payPageUrl     = instituteUrl('payments/pay.php?request_id=' . (int)$r['id']);
                            $needsPayment   = ($allocatableMinor > 0 && $st !== 'rejected' && $st !== 'issued' && empty($elig['is_payment_settled']) && ($elig['primary_action_key'] ?? '') !== 'verify_payment');
                            $canMakePayment = ($needsPayment && !instituteIsReadOnly());
                        ?>
                        <tr>
                            <td class="font-mono font-bold text-xs text-[#082038]" style="width:68px;" title="Request ID: <?= e($r['request_no']) ?> | Submitted: <?= e(date('d M Y', strtotime((string)$r['created_at']))) ?>"><?= $serialNo ?></td>
                            <td class="font-semibold text-[#082038]" title="<?= e($r['student_name'] . ' (' . $r['student_code'] . ')') ?>"><?= e($r['student_name']) ?></td>
                            <td class="col-priority-2 text-slate-700" title="<?= e($r['course_title'] . ' | Comp: ' . $r['completion_date'] . ($r['grade'] ? ' | Grade: ' . $r['grade'] : '')) ?>"><?= e($r['course_title']) ?></td>
                            <?php if ($isIssuedView): ?>
                                <td class="col-priority-2 font-mono text-xs"><?= e($r['official_cert_code'] ?? '—') ?></td>
                                <td class="col-priority-3 text-xs text-slate-600"><?= !empty($r['cert_issue_date']) ? e(date('d M Y', strtotime((string)$r['cert_issue_date']))) : '—' ?></td>
                                <td class="col-priority-2 text-xs no-truncate" style="max-width:none;">
                                    <?php
                                    $instCanDigital = ((int)($r['cert_shared_with_institute'] ?? 0) === 1 && (int)($r['cert_shared_centre_id'] ?? 0) === INSTITUTE_CENTRE_ID && !empty($r['official_certificate_id']));
                                    $instCertValid  = strtolower((string)($r['cert_status'] ?? 'valid')) === 'valid';
                                    if ($instCanDigital && $instCertValid):
                                    ?>
                                        <div class="cert-col-row">
                                            <a href="<?= e(instituteUrl('certificates/view.php?id=' . urlencode((string)$r['official_certificate_id']))) ?>" class="cert-col-btn cert-col-btn--preview"><i class="fas fa-eye"></i><span>Preview</span></a>
                                            <a href="<?= e(instituteUrl('certificates/print.php?id=' . urlencode((string)$r['official_certificate_id']))) ?>" target="_blank" class="cert-col-btn cert-col-btn--print"><i class="fas fa-print"></i><span>Print</span></a>
                                        </div>
                                    <?php elseif (!$instCertValid): ?>
                                        <?= renderListingStatusPill('Revoked', 'danger') ?>
                                    <?php else: ?>
                                        <?= renderListingStatusPill('Pending Share', 'warning') ?>
                                    <?php endif; ?>
                                </td>
                            <?php else: ?>
                                <td title="Fee: &#8377;<?= e($feeStr) ?> | Paid: &#8377;<?= e($paidStr) ?> | Outst: &#8377;<?= e($outstStr) ?>"><?= $payPill ?></td>
                                <td><?= $stPill ?></td>
                                <td class="text-center no-truncate" style="max-width:none;">
                                    <?php if ($canMakePayment): ?>
                                        <a
                                            href="<?= e($payPageUrl) ?>"
                                            class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-3.5 py-1.5 text-xs font-bold !text-white shadow-sm shadow-emerald-600/20 transition duration-150 hover:from-emerald-700 hover:to-teal-700 whitespace-nowrap !no-underline"
                                            title="Open Payment Details (Payable: &#8377;<?= e($allocatableStr) ?>)"
                                        >
                                            <i class="fas fa-credit-card text-[11px]"></i>
                                            <span>Payment</span>
                                        </a>
                                        <?php elseif ($needsPayment && instituteIsReadOnly()): ?>
                                            <a
                                                href="<?= e($payPageUrl) ?>"
                                                class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-1.5 text-xs font-bold !text-amber-800 transition hover:bg-amber-100 whitespace-nowrap !no-underline"
                                                title="View payment details (Read-only View Mode active)"
                                            >
                                                <i class="fas fa-credit-card text-[11px]"></i>
                                                <span>Payment</span>
                                            </a>
                                        <?php elseif (($elig['primary_action_key'] ?? '') === 'verify_payment'): ?>
                                            <a
                                                href="<?= e($payPageUrl) ?>"
                                                class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-semibold !text-amber-800 transition hover:bg-amber-100 whitespace-nowrap !no-underline"
                                                title="Payment submitted — awaiting ACESD verification"
                                            >
                                                <i class="fas fa-clock text-[11px]"></i>
                                                <span>Submitted</span>
                                            </a>
                                        <?php elseif (!empty($elig['is_payment_settled']) || $st === 'issued'): ?>
                                            <a
                                                href="<?= e($payPageUrl) ?>"
                                                class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold !text-emerald-700 transition hover:bg-emerald-100 whitespace-nowrap !no-underline"
                                                title="View payment details"
                                            >
                                                <i class="fas fa-check-circle text-[11px]"></i>
                                                <span><?= !empty($elig['is_waived']) ? 'Waived' : ((int)($elig['fee_minor'] ?? 0) === 0 ? 'Zero Charge' : 'Paid') ?></span>
                                            </a>
                                        <?php elseif ($st !== 'rejected'): ?>
                                            <a
                                                href="<?= e($payPageUrl) ?>"
                                                class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold !text-slate-700 transition hover:bg-slate-100 whitespace-nowrap !no-underline"
                                                title="View payment details"
                                            >
                                                <i class="fas fa-credit-card text-[11px]"></i>
                                                <span>Payment</span>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-xs text-slate-400">&mdash;</span>
                                        <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td class="table-col-actions text-right">
                                <?php ob_start(); ?>
                                <?php if ($isIssuedView && !empty($r['official_certificate_id'])): ?>
                                    <?php if ((int)($r['cert_shared_with_institute'] ?? 0) === 1 && (int)($r['cert_shared_centre_id'] ?? 0) === INSTITUTE_CENTRE_ID && strtolower((string)($r['cert_status'] ?? 'valid')) === 'valid'): ?>
                                        <a href="<?= e(instituteUrl('certificates/view.php?id=' . urlencode((string)$r['official_certificate_id']))) ?>" class="action-dropdown-item success">
                                            <i class="fas fa-eye"></i> <span>Preview Certificate</span>
                                        </a>
                                        <a href="<?= e(instituteUrl('certificates/print.php?id=' . urlencode((string)$r['official_certificate_id']))) ?>" target="_blank" class="action-dropdown-item view">
                                            <i class="fas fa-print"></i> <span>Print Certificate</span>
                                        </a>
                                    <?php endif; ?>
                                    <?php
                                    $rTok = trim((string)($r['official_verification_token'] ?? ''));
                                    $rVerifyHref = ($rTok !== '' && isValidVerificationTokenFormat($rTok))
                                        ? buildCertificateVerificationUrl($rTok, true)
                                        : appUrl('verify-certificate.php?id=' . urlencode((string)$r['official_certificate_id']));
                                    ?>
                                    <a href="<?= e($rVerifyHref) ?>" target="_blank" class="action-dropdown-item success">
                                        <i class="fas fa-shield-check"></i> <span>Public Verification</span>
                                    </a>
                                    <div class="action-dropdown-divider"></div>
                                <?php elseif (!$isIssuedView && $st === 'correction_required' && !instituteIsReadOnly()): ?>
                                    <button type="button" class="action-dropdown-item warning" data-bs-toggle="modal" data-bs-target="#resubmitModal"
                                        data-id="<?= (int)$r['id'] ?>" data-date="<?= e($r['completion_date']) ?>" data-grade="<?= e($r['grade']) ?>" data-remarks="<?= e($r['remarks']) ?>">
                                        <i class="fas fa-edit"></i> <span>Fix &amp; Resubmit</span>
                                    </button>
                                    <div class="action-dropdown-divider"></div>
                                <?php endif; ?>
                                <?php if (!$isIssuedView && $st !== 'rejected'): ?>
                                    <a href="<?= e($payPageUrl) ?>" class="action-dropdown-item pay">
                                        <i class="fas fa-credit-card"></i> <span>Payment Details</span>
                                    </a>
                                    <div class="action-dropdown-divider"></div>
                                <?php endif; ?>
                                <?php if ($isIssuedView): ?>
                                    <a href="<?= e($reqViewUrl) ?>" class="action-dropdown-item view" target="_blank"><i class="fas fa-file-alt"></i> <span>View Details</span></a>
                                <?php else: ?>
                                    <a href="<?= e($reqViewUrl) ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Details</span></a>
                                <?php endif; ?>
                                <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php
                foreach ($rows as $idx => $r):
                    $serialNo         = (($page - 1) * $limit) + $idx + 1;
                    $elig             = $r['eligibility'] ?? evaluateCertificateRequestEligibility($r);
                    $feeStr           = (string)$elig['certification_fee'];
                    $paidStr          = (string)$elig['verified_paid_amount'];
                    $waivedStr        = (string)$elig['waived_amount'];
                    $pendingStr       = (string)($elig['pending_alloc_amount'] ?? '0.00');
                    $outstStr         = (string)$elig['outstanding_amount'];
                    $outstMinor       = (int)$elig['outstanding_minor'];
                    $allocatableMinor = !empty($elig['is_waived'])
                        ? 0
                        : max(0, (int)($elig['fee_minor'] ?? 0) - (int)($elig['verified_paid_minor'] ?? 0) - (int)($elig['waived_minor'] ?? 0) - (int)($elig['pending_alloc_minor'] ?? 0));
                    $allocatableStr   = minorUnitsToDecimal($allocatableMinor);
                    $st               = (string)$r['status'];
                    $effPay           = (string)$elig['effective_payment_status'];
                    $payMeta          = getCertificatePaymentStatusMeta($effPay);
                    [$simpleBadgeText, $simpleBadgeTone, $simpleStatusLabel] = $instSimpleState($r, $elig);
                    $stPill         = renderListingStatusPill($simpleBadgeText, $simpleBadgeTone);
                    $reqViewUrl     = instituteUrl('certificates/request_view.php?id=' . (int)$r['id']);
                    $payPageUrl     = instituteUrl('payments/pay.php?request_id=' . (int)$r['id']);
                    $needsPayment   = ($allocatableMinor > 0 && $st !== 'rejected' && $st !== 'issued' && empty($elig['is_payment_settled']) && ($elig['primary_action_key'] ?? '') !== 'verify_payment');
                    $canMakePayment = ($needsPayment && !instituteIsReadOnly());
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $serialNo ?></span>
                                    <div class="mv-card-title truncate"><?= e($r['student_name']) ?></div>
                                </div>
                                <div class="mv-card-sub truncate"><?= e($r['course_title']) ?></div>
                            </div>
                            <?php if ($isIssuedView): ?>
                                <span class="cust-toggle-pill <?= (($r['cert_delivery_status'] ?? 'issued') === 'delivered') ? 'is-info' : 'is-success' ?>">
                                    <?= (($r['cert_delivery_status'] ?? 'issued') === 'delivered') ? 'Delivered' : 'Issued' ?>
                                </span>
                            <?php else: ?>
                                <?= $stPill ?>
                            <?php endif; ?>
                        </div>
                        <div class="mv-card-meta-grid">
                            <?php if ($isIssuedView): ?>
                                <div class="mv-meta-item">
                                    <span class="mv-meta-label">Certificate No.</span>
                                    <span class="mv-meta-val font-mono"><?= e($r['official_cert_code'] ?? '—') ?></span>
                                </div>
                                <div class="mv-meta-item">
                                    <span class="mv-meta-label">Issue Date</span>
                                    <span class="mv-meta-val"><?= !empty($r['cert_issue_date']) ? e(date('d M Y', strtotime((string)$r['cert_issue_date']))) : '—' ?></span>
                                </div>
                                <div class="mv-meta-item" style="grid-column:1 / -1;">
                                    <span class="mv-meta-label">Certificate</span>
                                    <span class="mv-meta-val">
                                        <?php
                                        $mInstCanDigital = ((int)($r['cert_shared_with_institute'] ?? 0) === 1 && (int)($r['cert_shared_centre_id'] ?? 0) === INSTITUTE_CENTRE_ID && !empty($r['official_certificate_id']));
                                        $mInstCertValid  = strtolower((string)($r['cert_status'] ?? 'valid')) === 'valid';
                                        if ($mInstCanDigital && $mInstCertValid):
                                        ?>
                                            <div class="cert-col-row">
                                                <a href="<?= e(instituteUrl('certificates/view.php?id=' . urlencode((string)$r['official_certificate_id']))) ?>" class="cert-col-btn cert-col-btn--preview"><i class="fas fa-eye"></i><span>Preview</span></a>
                                                <a href="<?= e(instituteUrl('certificates/print.php?id=' . urlencode((string)$r['official_certificate_id']))) ?>" target="_blank" class="cert-col-btn cert-col-btn--print"><i class="fas fa-print"></i><span>Print</span></a>
                                            </div>
                                        <?php elseif (!$mInstCertValid): ?>
                                            <?= renderListingStatusPill('Revoked', 'danger') ?>
                                        <?php else: ?>
                                            <?= renderListingStatusPill('Pending Share', 'warning') ?>
                                        <?php endif; ?>
                                    </span>
                                </div>
                            <?php else: ?>
                                <div class="mv-meta-item">
                                    <span class="mv-meta-label">Fee / Paid</span>
                                    <span class="mv-meta-val font-mono">&#8377;<?= e($feeStr) ?> / &#8377;<?= e($paidStr) ?></span>
                                </div>
                                <div class="mv-meta-item">
                                    <span class="mv-meta-label">Outstanding</span>
                                    <span class="mv-meta-val font-mono <?= $outstMinor > 0 ? 'text-rose-700' : 'text-emerald-700' ?>">&#8377;<?= e($outstStr) ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="mv-card-actions justify-end gap-2">
                            <?php if (!$isIssuedView): ?>
                                <span class="badge <?= e($payMeta['badge']) ?> mr-auto"><?= e($payMeta['label']) ?></span>
                            <?php endif; ?>
                            <div class="inline-flex items-center gap-2">
                                <?php if (!$isIssuedView && $st !== 'rejected'): ?>
                                    <a
                                        href="<?= e($payPageUrl) ?>"
                                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl <?= $canMakePayment ? 'bg-gradient-to-r from-emerald-600 to-teal-600 !text-white shadow-sm shadow-emerald-600/20' : 'border border-slate-200 bg-slate-50 !text-slate-700' ?> px-3 py-1.5 text-xs font-bold whitespace-nowrap !no-underline"
                                    >
                                        <i class="fas fa-credit-card text-[11px]"></i>
                                        <span>Payment</span>
                                    </a>
                                <?php endif; ?>
                                <?php ob_start(); ?>
                                <?php if ($isIssuedView && !empty($r['official_certificate_id'])): ?>
                                    <?php if ((int)($r['cert_shared_with_institute'] ?? 0) === 1 && (int)($r['cert_shared_centre_id'] ?? 0) === INSTITUTE_CENTRE_ID && strtolower((string)($r['cert_status'] ?? 'valid')) === 'valid'): ?>
                                        <a href="<?= e(instituteUrl('certificates/view.php?id=' . urlencode((string)$r['official_certificate_id']))) ?>" class="action-dropdown-item success">
                                            <i class="fas fa-eye"></i> <span>Preview Certificate</span>
                                        </a>
                                        <a href="<?= e(instituteUrl('certificates/print.php?id=' . urlencode((string)$r['official_certificate_id']))) ?>" target="_blank" class="action-dropdown-item view">
                                            <i class="fas fa-print"></i> <span>Print Certificate</span>
                                        </a>
                                    <?php endif; ?>
                                    <?php
                                    $rTok = trim((string)($r['official_verification_token'] ?? ''));
                                    $rVerifyHref = ($rTok !== '' && isValidVerificationTokenFormat($rTok))
                                        ? buildCertificateVerificationUrl($rTok, true)
                                        : appUrl('verify-certificate.php?id=' . urlencode((string)$r['official_certificate_id']));
                                    ?>
                                    <a href="<?= e($rVerifyHref) ?>" target="_blank" class="action-dropdown-item success">
                                        <i class="fas fa-shield-check"></i> <span>Public Verification</span>
                                    </a>
                                    <div class="action-dropdown-divider"></div>
                                <?php elseif (!$isIssuedView && $st === 'correction_required' && !instituteIsReadOnly()): ?>
                                    <button type="button" class="action-dropdown-item warning" data-bs-toggle="modal" data-bs-target="#resubmitModal"
                                        data-id="<?= (int)$r['id'] ?>" data-date="<?= e($r['completion_date']) ?>" data-grade="<?= e($r['grade']) ?>" data-remarks="<?= e($r['remarks']) ?>">
                                        <i class="fas fa-edit"></i> <span>Fix &amp; Resubmit</span>
                                    </button>
                                    <div class="action-dropdown-divider"></div>
                                <?php endif; ?>
                                <?php if (!$isIssuedView && $st !== 'rejected'): ?>
                                    <a href="<?= e($payPageUrl) ?>" class="action-dropdown-item pay">
                                        <i class="fas fa-credit-card"></i> <span>Payment Details</span>
                                    </a>
                                    <div class="action-dropdown-divider"></div>
                                <?php endif; ?>
                                <a href="<?= e($reqViewUrl) ?>" class="action-dropdown-item view"<?= $isIssuedView ? ' target="_blank"' : '' ?>><i class="fas fa-eye"></i> <span>View Details</span></a>
                                <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <?= renderListingPagination(appUrl('institute/certificates/requests.php'), $icrQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'request(s)') ?>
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
            <div class="modal-footer"><button type="submit" class="btn btn-primary">Resubmit Request</button></div>
        </form></div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    document.getElementById('resubmitModal')?.addEventListener('show.bs.modal', ev => {
        const b = ev.detail?.relatedTarget ?? ev.relatedTarget;
        if (!b) return;
        document.getElementById('resubReqId').value = b.getAttribute('data-id') || '';
        document.getElementById('resubDate').value = b.getAttribute('data-date') || '';
        document.getElementById('resubGrade').value = b.getAttribute('data-grade') || '';
        document.getElementById('resubRemarks').value = b.getAttribute('data-remarks') || '';
    });
    </script>
</body>
</html>
