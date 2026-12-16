<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$view   = trim((string)($_GET['view'] ?? 'overview'));
$status = trim((string)($_GET['status'] ?? ($view === 'receipts' ? 'verified' : 'all')));
$page   = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 20);
$limit  = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;

$stats       = getInstitutePaymentStats(INSTITUTE_CENTRE_ID);
$outstanding = getInstituteOutstandingRequests(INSTITUTE_CENTRE_ID);
$payments    = listInstitutePayments(['centre_id' => INSTITUTE_CENTRE_ID, 'status' => $status], $page, $limit);
$rows        = $payments['rows'];
$total       = (int)$payments['total'];
$totalPages  = max(1, (int)ceil($total / $limit));

$ipKpiCards = [
    ['kpi_key' => 'all', 'label' => 'Total Submissions', 'value' => (int)$stats['total_count'], 'sub' => 'Payment records', 'icon' => 'fa-solid fa-money-check-dollar', 'icon_class' => 'icon-navy', 'tone' => 'navy', 'selected' => ($view !== 'outstanding' && $status === 'all'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'all'],
    ['kpi_key' => 'pending', 'label' => 'Pending Verification', 'value' => (int)$stats['pending_count'], 'sub' => '₹' . number_format((float)$stats['pending_amount'], 0) . ' under review', 'icon' => 'fa-solid fa-hourglass-half', 'icon_class' => 'icon-amber', 'tone' => 'amber', 'selected' => ($view !== 'outstanding' && $status === 'pending'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'pending'],
    ['kpi_key' => 'verified', 'label' => 'Verified Payments', 'value' => '₹' . number_format((float)$stats['verified_amount'], 2), 'sub' => 'Confirmed settlements', 'icon' => 'fa-solid fa-circle-check', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => ($view !== 'outstanding' && $status === 'verified'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'verified'],
    ['kpi_key' => 'outstanding', 'label' => 'Outstanding Fees', 'value' => '₹' . number_format((float)$stats['outstanding_amount'], 2), 'sub' => count($outstanding) . ' pending requests →', 'icon' => 'fa-solid fa-file-invoice-dollar', 'icon_class' => 'icon-rose', 'tone' => 'rose', 'selected' => ($view === 'outstanding'), 'clickable' => true, 'href' => instituteUrl('payments/index.php?view=outstanding')],
];

$ipPills = [
    ['label' => 'All', 'count' => (int)$stats['total_count'], 'active' => ($view !== 'outstanding' && $status === 'all'), 'href' => instituteUrl('payments/index.php')],
    ['label' => 'Pending', 'count' => (int)$stats['pending_count'], 'active' => ($view !== 'outstanding' && $status === 'pending'), 'filter_key' => 'status', 'filter_val' => 'pending'],
    ['label' => 'Verified', 'count' => (int)($stats['verified_count'] ?? 0), 'active' => ($view !== 'outstanding' && $status === 'verified'), 'filter_key' => 'status', 'filter_val' => 'verified'],
    ['label' => 'Outstanding', 'count' => count($outstanding), 'active' => ($view === 'outstanding'), 'href' => instituteUrl('payments/index.php?view=outstanding')],
];

$ctxHidden = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? '<input type="hidden" name="ctx" value="' . e(INSTITUTE_ACTIVE_CONTEXT) . '" data-preserve="1" />'
    : '';
$ctxParam = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? ['ctx' => INSTITUTE_ACTIVE_CONTEXT]
    : [];
$activeFilterCount = ($view !== 'outstanding' && $status !== 'all') ? 1 : 0;
$ipQueryParams = array_merge($ctxParam, ['view' => $view, 'status' => $status, 'limit' => $limit]);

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

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(appUrl('institute/payments/index.php')) ?>"
         data-reset-url="<?= e(instituteUrl('payments/index.php')) ?>"
         data-default-status="all"
         data-default-limit="20">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?= renderListingMobileHeader([
        'title'               => $view === 'outstanding' ? 'Outstanding Fees' : ($view === 'receipts' ? 'Payment Receipts' : 'Payments'),
        'back_url'            => instituteUrl('dashboard.php'),
        'action_html'         => !instituteIsReadOnly() ? '<a href="' . e(instituteUrl('certificates/requests.php?filter=payment_pending')) . '" class="mv-add-btn"><i class="fa-solid fa-indian-rupee-sign"></i><span>Pay</span></a>' : '',
        'form_action'         => appUrl('institute/payments/index.php'),
        'hidden_inputs'       => $ctxHidden,
        'show_search'         => false,
        'pills'               => $ipPills,
    ]) ?>

    <?php
    $hdrActions = $view === 'outstanding'
        ? '<a href="' . e(instituteUrl('payments/index.php')) . '" class="btn btn-outline"><i class="fas fa-history"></i><span>Payment History</span></a>'
        : '<a href="' . e(instituteUrl('payments/index.php?view=outstanding')) . '" class="btn btn-outline"><i class="fas fa-file-invoice-dollar"></i><span>Outstanding Dues</span></a>';
    if (!instituteIsReadOnly()) {
        $hdrActions .= '<a href="' . e(instituteUrl('certificates/requests.php?filter=payment_pending')) . '" class="btn btn-primary"><i class="fas fa-indian-rupee-sign"></i><span>Pay Request Fee</span></a>';
    }
    echo renderListingPageHeader([
        'title'       => 'Institute Certification Payments',
        'description' => 'Review submitted fee payments, download verified receipts, and monitor outstanding certification request fees.',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('dashboard.php')],
            ['label' => 'Finance'],
            ['label' => $view === 'outstanding' ? 'Outstanding Dues' : 'Payments'],
        ],
        'actions'     => $hdrActions,
    ]);
    ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <?= renderListingKpiGrid($ipKpiCards, 'listingKpiGrid') ?>

    <?php if ($view !== 'outstanding'): ?>
    <form method="GET" action="<?= e(appUrl('institute/payments/index.php')) ?>" id="listingFilterForm" class="filter-bar-compact">
        <?= $ctxHidden ?>
        <input type="hidden" name="view" value="<?= e($view) ?>" data-preserve="1" />
        <select name="status" class="fbc-select" title="Payment Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Payment Statuses</option>
            <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending Verification</option>
            <option value="verified" <?= $status === 'verified' ? 'selected' : '' ?>>Verified</option>
            <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option>
        </select>

        <select name="limit" class="fbc-select fbc-select--limit" data-default="20" title="Records per page">
            <?= renderListingPerPageOptions($limit, [10, 15, 20, 25, 50, 100]) ?>
        </select>

        <div class="fbc-actions">
            <button type="button" id="refreshBtn" class="fbc-btn" title="Refresh Listing">
                <i class="fa-solid fa-rotate-right"></i>
            </button>
            <div id="fbcClearWrapper" style="<?= $activeFilterCount > 0 ? '' : 'display:none;' ?>">
                <button type="button" id="filterClearBtn" class="fbc-btn fbc-btn--clear" title="Clear Filters">
                    <i class="fa-solid fa-filter-circle-xmark"></i>
                    <span>Clear (<?= $activeFilterCount ?>)</span>
                </button>
            </div>
        </div>
    </form>
    <?php endif; ?>

    <section id="listingSection" class="table-card">
    <?php if ($view === 'outstanding'): ?>
        <?= renderListingSectionHeader('Outstanding Certificate Request Fees', count($outstanding), 'totalRecordsPill') ?>
        <?php if (empty($outstanding)): ?>
            <?= renderListingEmptyState('No Outstanding Certification Fees', 'All submitted certificate request fees are fully verified or waived.', '<a href="' . e(instituteUrl('payments/index.php')) . '" class="btn btn-primary">Payment History</a>', 'fas fa-circle-check') ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead><tr><th class="col-priority-1" style="width:68px;">Sr. No.</th><th>Student</th><th class="col-priority-2">Course</th><th class="col-priority-2 text-right">Fee</th><th class="col-priority-3 text-right">Verified</th><th class="col-priority-3 text-right">Pending</th><th class="text-right">Outstanding</th></tr></thead>
                    <tbody>
                        <?php foreach ($outstanding as $idx => $o):
                            $srNo = $idx + 1;
                        ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]" title="<?= e($o['request_no']) ?>"><?= $srNo ?></td>
                            <td class="font-semibold text-[#082038]" title="<?= e($o['student_name'] . ' (' . $o['student_code'] . ')') ?>"><?= e($o['student_name']) ?></td>
                            <td class="col-priority-2 text-xs text-slate-700" title="<?= e($o['course_title']) ?>"><?= e($o['course_title']) ?></td>
                            <td class="col-priority-2 text-right font-mono text-xs">&#8377;<?= number_format((float)$o['certification_fee'], 2) ?></td>
                            <td class="col-priority-3 text-right font-mono text-xs text-emerald-700">&#8377;<?= number_format((float)$o['verified_paid'], 2) ?></td>
                            <td class="col-priority-3 text-right font-mono text-xs text-sky-700">&#8377;<?= number_format((float)$o['submitted_pending'], 2) ?></td>
                            <td class="text-right font-mono font-bold text-rose-700">&#8377;<?= number_format((float)$o['outstanding_amount'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="cards-grid">
                <?php foreach ($outstanding as $idx => $o):
                    $srNo = $idx + 1;
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                    <div class="mv-card-title truncate"><?= e($o['student_name']) ?></div>
                                </div>
                                <div class="mv-card-sub"><?= e($o['course_title']) ?></div>
                            </div>
                            <span class="cust-toggle-pill is-inactive">&#8377;<?= number_format((float)$o['outstanding_amount'], 2) ?> Due</span>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <?= renderListingSectionHeader($view === 'receipts' ? 'Verified Payment Receipts' : 'Payment History', $total, 'totalRecordsPill') ?>
        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState('No Payments Submitted Yet', 'Submit certification fee payments from Certificate Requests.', !instituteIsReadOnly() ? '<a href="' . e(instituteUrl('certificates/requests.php?filter=payment_pending')) . '" class="btn btn-primary">View Payable Requests</a>' : '', 'fas fa-receipt') ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead><tr><th class="col-priority-1" style="width:68px;">Sr. No.</th><th>Amount</th><th class="col-priority-2">Method</th><th class="col-priority-3">Date</th><th>Status</th><th class="table-col-actions text-right">Actions</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $idx => $r):
                            $srNo = (($page - 1) * $limit) + $idx + 1;
                            $pid = (int)$r['id'];
                            $st  = (string)$r['status'];
                            $pillCls = $st === 'verified' ? 'is-active' : ($st === 'pending_verification' ? 'is-warning' : 'is-inactive');
                            $shortSt = $st === 'pending_verification' ? 'Unverified' : ucfirst($st);
                        ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]" title="<?= e($r['payment_no'] . (!empty($r['receipt_no']) ? ' | Receipt: ' . $r['receipt_no'] : '')) ?>"><?= $srNo ?></td>
                            <td class="font-bold font-mono text-xs">&#8377;<?= number_format((float)$r['amount'], 2) ?></td>
                            <td class="col-priority-2 text-xs text-slate-600" title="Ref: <?= e($r['transaction_reference'] ?: '—') ?>"><?= e(ucwords(str_replace('_', ' ', (string)$r['payment_method']))) ?></td>
                            <td class="col-priority-3 text-xs text-slate-600"><?= e(date('d M Y', strtotime((string)$r['payment_date']))) ?></td>
                            <td title="<?= !empty($r['rejection_reason']) ? e($r['rejection_reason']) : '' ?>">
                                <span class="cust-toggle-pill <?= $pillCls ?>"><?= e($shortSt) ?></span>
                            </td>
                            <td class="table-col-actions text-right">
                                <?php ob_start(); ?>
                                <?php if ($st === 'verified' && !empty($r['receipt_no'])): ?>
                                    <a href="<?= e(instituteUrl('payments/receipt.php?id=' . $pid)) ?>" target="_blank" class="action-dropdown-item success"><i class="fas fa-receipt"></i> <span>Receipt (<?= e($r['receipt_no']) ?>)</span></a>
                                <?php endif; ?>
                                <?php if (!empty($r['proof_path'])): ?>
                                    <a href="<?= e(instituteUrl('payments/proof.php?id=' . $pid)) ?>" target="_blank" class="action-dropdown-item view"><i class="fas fa-paperclip"></i> <span>View Payment Proof</span></a>
                                <?php endif; ?>
                                <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="cards-grid">
                <?php foreach ($rows as $idx => $r):
                    $srNo = (($page - 1) * $limit) + $idx + 1;
                    $pid = (int)$r['id'];
                    $st  = (string)$r['status'];
                    $pillCls = $st === 'verified' ? 'is-active' : ($st === 'pending_verification' ? 'is-warning' : 'is-inactive');
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                    <div class="mv-card-title font-mono">&#8377;<?= number_format((float)$r['amount'], 2) ?></div>
                                </div>
                                <div class="mv-card-sub"><?= e($r['payment_date']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucwords(str_replace('_', ' ', $st))) ?></span>
                        </div>
                        <div class="mv-card-actions justify-end">
                            <?php ob_start(); ?>
                            <?php if ($st === 'verified' && !empty($r['receipt_no'])): ?>
                                <a href="<?= e(instituteUrl('payments/receipt.php?id=' . $pid)) ?>" target="_blank" class="action-dropdown-item success"><i class="fas fa-receipt"></i> <span>Receipt (<?= e($r['receipt_no']) ?>)</span></a>
                            <?php endif; ?>
                            <?php if (!empty($r['proof_path'])): ?>
                                <a href="<?= e(instituteUrl('payments/proof.php?id=' . $pid)) ?>" target="_blank" class="action-dropdown-item view"><i class="fas fa-paperclip"></i> <span>View Proof</span></a>
                            <?php endif; ?>
                            <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    </section>

    <?php if ($view !== 'outstanding'): ?>
        <?= renderListingPagination(appUrl('institute/payments/index.php'), $ipQueryParams, $page, $totalPages, $total, $limit, 'listingPaginationWrapper', 'payment(s)') ?>
    <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
