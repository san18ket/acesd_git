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
$limitRaw = (int)($_GET['limit'] ?? 20);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;

$stats = getInstitutePaymentStats(null);
$centresList = getPdo()->query("SELECT `id`, `centre_name`, `centre_code` FROM `centres` WHERE `centre_type` = 'authorised_centre' ORDER BY `centre_name` ASC")->fetchAll();

$outstandingRows = [];
$outTotal        = 0;
$outTotalPages   = 1;
if ($view === 'outstanding') {
    $outRes = listCertificateRequests([
        'payment_pending' => true,
        'centre_id'       => $centreId,
        'search'          => $search,
    ], $page, $limit);
    $outstandingRows = $outRes['rows'];
    $outTotal        = (int)$outRes['total'];
    $outTotalPages   = max(1, (int)ceil($outTotal / $limit));
}

$list = listInstitutePayments([
    'status'    => $status,
    'centre_id' => $centreId,
    'search'    => $search,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$ipKpiCards = [
    [
        'kpi_key'    => 'all',
        'label'      => 'Total Received',
        'value'      => '₹' . number_format((float)$stats['verified_amount'], 2),
        'sub'        => (int)$stats['total_count'] . ' total submissions',
        'icon'       => 'fa-solid fa-indian-rupee-sign',
        'icon_class' => 'icon-emerald',
        'tone'       => 'emerald',
        'selected'   => ($view !== 'outstanding' && $status === 'verified'),
        'clickable'  => true,
        'href'       => 'index.php?status=verified',
    ],
    [
        'kpi_key'    => 'pending',
        'label'      => 'Pending Verification',
        'value'      => (int)$stats['pending_count'],
        'sub'        => '₹' . number_format((float)$stats['pending_amount'], 0) . ' awaiting review',
        'icon'       => 'fa-solid fa-hourglass-half',
        'icon_class' => 'icon-amber',
        'tone'       => 'amber',
        'pulse'      => ((int)$stats['pending_count'] > 0),
        'selected'   => ($view !== 'outstanding' && $status === 'pending'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'pending',
    ],
    [
        'kpi_key'    => 'rejected',
        'label'      => 'Rejected Payments',
        'value'      => (int)$stats['rejected_count'],
        'sub'        => 'Declined / invalid proof',
        'icon'       => 'fa-solid fa-circle-xmark',
        'icon_class' => 'icon-rose',
        'tone'       => 'rose',
        'selected'   => ($view !== 'outstanding' && $status === 'rejected'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'rejected',
    ],
    [
        'kpi_key'    => 'outstanding',
        'label'      => 'Outstanding Amount',
        'value'      => '₹' . number_format((float)$stats['outstanding_amount'], 2),
        'sub'        => 'Unpaid / partial requests →',
        'icon'       => 'fa-solid fa-file-invoice-dollar',
        'icon_class' => 'icon-orange',
        'tone'       => 'amber',
        'selected'   => ($view === 'outstanding'),
        'clickable'  => true,
        'href'       => 'index.php?view=outstanding',
    ],
];

$ipMvPills = [
    ['label' => 'All', 'count' => (int)$stats['total_count'], 'active' => ($view !== 'outstanding' && $status === 'all'), 'href' => 'index.php'],
    ['label' => 'Pending', 'count' => (int)$stats['pending_count'], 'active' => ($view !== 'outstanding' && $status === 'pending'), 'filter_key' => 'status', 'filter_val' => 'pending'],
    ['label' => 'Verified', 'count' => (int)($stats['verified_count'] ?? 0), 'active' => ($view !== 'outstanding' && $status === 'verified'), 'filter_key' => 'status', 'filter_val' => 'verified'],
    ['label' => 'Outstanding', 'count' => null, 'active' => ($view === 'outstanding'), 'href' => 'index.php?view=outstanding'],
];

$activeFilterCount = ($search !== '' ? 1 : 0) + ($centreId > 0 ? 1 : 0) + ($view !== 'outstanding' && $status !== 'all' ? 1 : 0);
$ipQueryParams = ['view' => $view, 'status' => $status, 'centre_id' => $centreId, 'search' => $search, 'limit' => $limit];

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

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(adminUrl('institute-payments/index.php')) ?>"
         data-reset-url="<?= e(adminUrl('institute-payments/index.php' . ($view === 'outstanding' ? '?view=outstanding' : ''))) ?>"
         data-default-status="all"
         data-default-limit="20">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $centreOpts = '<option value="0">All Institutes</option>';
    foreach ($centresList as $cl) {
        $sel = $centreId === (int)$cl['id'] ? ' selected' : '';
        $centreOpts .= '<option value="' . (int)$cl['id'] . '"' . $sel . '>' . e($cl['centre_name']) . '</option>';
    }
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Institute</label>
                <select id="mvFilterCentre">' . $centreOpts . '</select>
            </div>
            <div class="mv-filter-field">
                <label>Payment Status</label>
                <select id="mvFilterStatus">
                    <option value="all"' . ($status === 'all' ? ' selected' : '') . '>All Statuses</option>
                    <option value="pending"' . ($status === 'pending' ? ' selected' : '') . '>Pending Verification</option>
                    <option value="verified"' . ($status === 'verified' ? ' selected' : '') . '>Verified</option>
                    <option value="rejected"' . ($status === 'rejected' ? ' selected' : '') . '>Rejected</option>
                    <option value="reversed"' . ($status === 'reversed' ? ' selected' : '') . '>Reversed</option>
                </select>
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => $view === 'outstanding' ? 'Outstanding Fees' : 'Institute Payments',
        'back_url'            => adminUrl('index.php'),
        'action_html'         => '<a href="' . e(adminUrl('certificates/requests.php')) . '" class="mv-add-btn"><i class="fa-solid fa-certificate"></i><span>Requests</span></a>',
        'form_action'         => 'index.php',
        'search'              => $search,
        'search_placeholder'  => 'Search payment no, receipt, txn ref…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $ipMvPills,
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'External Institute Certification Payments',
        'description' => 'Verify institute payment submissions, inspect proof allocations, issue receipts, and track outstanding certification dues.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Finance & Payments'],
            ['label' => $view === 'outstanding' ? 'Outstanding Fees' : 'Institute Payments'],
        ],
        'actions'     => ($view === 'outstanding'
            ? '<a href="index.php" class="btn btn-outline"><i class="fa-solid fa-money-check-dollar"></i><span>Payment Submissions</span></a>'
            : '<a href="index.php?view=outstanding" class="btn btn-outline"><i class="fa-solid fa-file-invoice-dollar"></i><span>Outstanding Dues</span></a>')
            . '<a href="' . e(adminUrl('certificates/requests.php')) . '" class="btn btn-primary"><i class="fa-solid fa-certificate"></i><span>Certificate Requests</span></a>',
    ]) ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($ipKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="index.php" id="listingFilterForm" class="filter-bar-compact">
        <input type="hidden" name="view" value="<?= e($view) ?>" data-preserve="1" />
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Payment No, Receipt No, Txn Ref, institute…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="centre_id" class="fbc-select" data-mobile-sync="mvFilterCentre" title="Institute">
            <option value="0">All Institutes</option>
            <?php foreach ($centresList as $cl): ?>
            <option value="<?= (int)$cl['id'] ?>" <?= $centreId === (int)$cl['id'] ? 'selected' : '' ?>><?= e($cl['centre_name']) ?> (<?= e($cl['centre_code'] ?? '') ?>)</option>
            <?php endforeach; ?>
        </select>

        <?php if ($view !== 'outstanding'): ?>
        <select name="status" class="fbc-select" data-mobile-sync="mvFilterStatus" title="Payment Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Payment Statuses</option>
            <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending Verification</option>
            <option value="verified" <?= $status === 'verified' ? 'selected' : '' ?>>Verified</option>
            <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option>
            <option value="reversed" <?= $status === 'reversed' ? 'selected' : '' ?>>Reversed</option>
        </select>
        <?php endif; ?>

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
    <?php if ($view === 'outstanding'): ?>
        <?= renderListingSectionHeader('Outstanding Certificate Request Fees', $outTotal, 'totalRecordsPill') ?>
        <?php if (empty($outstandingRows)): ?>
            <?= renderListingEmptyState('No Outstanding Certification Fees', 'All submitted certificate requests are settled or covered by fee waivers.', '<a href="index.php" class="btn btn-primary">View All Payments</a>', 'fas fa-circle-check') ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead><tr><th>Request</th><th>Institute</th><th>Student &amp; Course</th><th class="col-priority-2 text-right">Fee</th><th class="col-priority-2 text-right">Verified</th><th class="text-right">Outstanding</th></tr></thead>
                    <tbody>
                        <?php foreach ($outstandingRows as $or):
                            $outstStr = (string)($or['outstanding_amount'] ?? minorUnitsToDecimal(max(0, moneyToMinorUnits((string)$or['certification_fee']) - moneyToMinorUnits((string)$or['verified_paid']))));
                        ?>
                        <tr>
                            <td><code class="tbl-code-pill font-bold"><?= e($or['request_no']) ?></code></td>
                            <td>
                                <div class="tbl-primary-text"><?= e($or['centre_name']) ?></div>
                                <div class="tbl-sub-text font-mono"><?= e($or['centre_code'] ?? '') ?></div>
                            </td>
                            <td>
                                <div class="font-semibold text-xs text-slate-800"><?= e($or['student_name']) ?></div>
                                <div class="tbl-sub-text"><?= e($or['course_title']) ?></div>
                            </td>
                            <td class="col-priority-2 text-right font-mono text-xs">&#8377;<?= number_format((float)$or['certification_fee'], 2) ?></td>
                            <td class="col-priority-2 text-right font-mono text-xs text-emerald-700">&#8377;<?= number_format((float)$or['verified_paid'], 2) ?></td>
                            <td class="text-right font-mono font-bold text-rose-700">&#8377;<?= e($outstStr) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards -->
            <div class="cards-grid">
                <?php foreach ($outstandingRows as $or):
                    $outstStr = (string)($or['outstanding_amount'] ?? minorUnitsToDecimal(max(0, moneyToMinorUnits((string)$or['certification_fee']) - moneyToMinorUnits((string)$or['verified_paid']))));
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($or['student_name']) ?></div>
                                <div class="mv-card-sub"><?= e($or['request_no']) ?> &bull; <?= e($or['centre_name']) ?></div>
                            </div>
                            <span class="cust-toggle-pill is-inactive">&#8377;<?= e($outstStr) ?> Due</span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Course</span>
                                <span class="mv-meta-val truncate"><?= e($or['course_title']) ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Fee / Paid</span>
                                <span class="mv-meta-val font-mono">&#8377;<?= number_format((float)$or['certification_fee'], 0) ?> / &#8377;<?= number_format((float)$or['verified_paid'], 0) ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <?= renderListingSectionHeader('Institute Payment Submissions', (int)$total, 'totalRecordsPill') ?>
        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Institute Payments Found',
                'No payment submissions match your current filter criteria.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-money-check-dollar'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Payment / Receipt</th>
                            <th class="col-priority-2">Institute</th>
                            <th>Amount &amp; Method</th>
                            <th class="col-priority-3">Allocations &amp; Proof</th>
                            <th>Status</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $p):
                            $pid = (int)$p['id'];
                            $st  = (string)$p['status'];
                            $fullPay = getInstitutePaymentById($pid, null);
                            $allocs  = $fullPay ? $fullPay['allocations'] : [];
                            $pillCls = $st === 'verified' ? 'is-active' : ($st === 'pending_verification' ? 'is-warning' : 'is-inactive');
                        ?>
                        <tr>
                            <td>
                                <div class="font-mono font-bold text-xs text-slate-900"><?= e($p['payment_no']) ?></div>
                                <?php if (!empty($p['receipt_no'])): ?>
                                    <div class="font-mono text-xs text-emerald-700"><?= e($p['receipt_no']) ?></div>
                                <?php endif; ?>
                                <div class="tbl-sub-text">Paid: <?= e($p['payment_date']) ?></div>
                            </td>
                            <td class="col-priority-2">
                                <a href="../centres/details.php?id=<?= (int)$p['centre_id'] ?>" class="tbl-primary-text text-slate-900 no-underline hover:underline"><?= e($p['centre_name']) ?></a>
                                <div class="font-mono text-xs text-sky-700"><?= e($p['centre_code'] ?? '') ?></div>
                            </td>
                            <td>
                                <div class="text-sm font-bold font-mono">&#8377;<?= number_format((float)$p['amount'], 2) ?></div>
                                <div class="tbl-sub-text"><?= e($p['payment_method']) ?> &bull; Ref: <span class="font-mono"><?= e($p['transaction_reference'] ?: 'N/A') ?></span></div>
                            </td>
                            <td class="col-priority-3 text-xs">
                                <?php foreach ($allocs as $al): ?>
                                    <div><span class="font-mono font-semibold"><?= e($al['request_no']) ?></span> (<?= e($al['student_name']) ?>): &#8377;<?= number_format((float)$al['allocated_amount'], 2) ?></div>
                                <?php endforeach; ?>
                                <?php if (!empty($p['proof_path'])): ?>
                                    <a href="proof.php?id=<?= $pid ?>" target="_blank" class="text-sky-700 underline mt-1 inline-block"><i class="fas fa-paperclip mr-1"></i> View Proof</a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="cust-toggle-pill <?= $pillCls ?>">
                                    <?= e(ucwords(str_replace('_', ' ', $st))) ?>
                                </span>
                                <?php if (!empty($p['rejection_reason'])): ?>
                                    <div class="text-xs text-rose-700 mt-1"><?= e($p['rejection_reason']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="table-col-actions text-right">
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

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $p):
                    $pid = (int)$p['id'];
                    $st  = (string)$p['status'];
                    $pillCls = $st === 'verified' ? 'is-active' : ($st === 'pending_verification' ? 'is-warning' : 'is-inactive');
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title font-mono">&#8377;<?= number_format((float)$p['amount'], 2) ?></div>
                                <div class="mv-card-sub truncate"><?= e($p['payment_no']) ?> &bull; <?= e($p['centre_name']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucwords(str_replace('_', ' ', $st))) ?></span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Method / Ref</span>
                                <span class="mv-meta-val truncate"><?= e($p['payment_method']) ?> &bull; <?= e($p['transaction_reference'] ?: 'N/A') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Paid Date</span>
                                <span class="mv-meta-val"><?= e($p['payment_date']) ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions">
                            <?php if (!empty($p['proof_path'])): ?>
                                <a href="proof.php?id=<?= $pid ?>" target="_blank" class="mv-card-btn"><i class="fas fa-paperclip"></i> Proof</a>
                            <?php endif; ?>
                            <?php if ($st === 'pending_verification'): ?>
                                <form method="POST" class="inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="verify" />
                                    <input type="hidden" name="payment_id" value="<?= $pid ?>" />
                                    <button type="submit" class="mv-card-btn mv-card-btn--success">Verify</button>
                                </form>
                                <button type="button" class="mv-card-btn mv-card-btn--danger" data-bs-toggle="modal" data-bs-target="#rejectPayModal" data-id="<?= $pid ?>" data-no="<?= e($p['payment_no']) ?>">Reject</button>
                            <?php elseif ($st === 'verified'): ?>
                                <a href="receipt.php?id=<?= $pid ?>" target="_blank" class="mv-card-btn mv-card-btn--primary"><i class="fas fa-receipt"></i> Receipt</a>
                                <button type="button" class="mv-card-btn" data-bs-toggle="modal" data-bs-target="#reversePayModal" data-id="<?= $pid ?>" data-no="<?= e($p['payment_no']) ?>">Reverse</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= $view === 'outstanding'
        ? renderListingPagination('index.php', $ipQueryParams, $page, $outTotalPages, $outTotal, $limit, 'listingPaginationWrapper', 'outstanding request(s)')
        : renderListingPagination('index.php', $ipQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'payment(s)') ?>
    </div>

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
