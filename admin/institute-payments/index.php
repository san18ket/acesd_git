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

$page     = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 20);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$search   = trim((string)($_GET['search'] ?? ''));
$centreId = (int)($_GET['centre_id'] ?? 0);
$status   = trim((string)($_GET['status'] ?? 'all'));
$sortBy   = trim((string)($_GET['sort'] ?? 'received_desc'));
$showZero = !empty($_GET['show_zero']);

$list = listInstitutePaymentSummaries([
    'search'       => $search,
    'centre_id'    => $centreId,
    'status'       => $status,
    'sort'         => $sortBy,
    'show_zero'    => $showZero,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$centresList = getPdo()->query("SELECT `id`, `centre_name`, `centre_code` FROM `centres` WHERE `centre_type` = 'authorised_centre' AND `status` = 1 AND `auth_status` = 'active' ORDER BY `centre_name` ASC")->fetchAll();

// Overall stats for summary cards - use the same calculation logic as listInstitutePaymentSummaries
$overallStats = listInstitutePaymentSummaries([
    'search'       => $search,
    'centre_id'    => $centreId,
    'status'       => $status,
    'sort'         => $sortBy,
    'show_zero'    => $showZero,
], 1, $total); // Get all rows for totals
$allRows = $overallStats['rows'];

$totalInstitutes = count($allRows);
$totalReceived = array_sum(array_column($allRows, 'total_received_raw'));
$totalPending = array_sum(array_column($allRows, 'pending_amount_raw'));
$totalPendingVerification = array_sum(array_column($allRows, 'pending_verification_raw'));

$ipKpiCards = [
    [
        'kpi_key'    => 'institutes',
        'label'      => 'Total Institutes',
        'value'      => number_format($totalInstitutes),
        'sub'        => 'Authorized training partners',
        'icon'       => 'fa-solid fa-building',
        'icon_class' => 'icon-navy',
        'tone'       => 'navy',
    ],
    [
        'kpi_key'    => 'received',
        'label'      => 'Received Amount',
        'value'      => '₹' . number_format((float)$totalReceived, 2),
        'sub'        => 'Verified certification payments',
        'icon'       => 'fa-solid fa-indian-rupee-sign',
        'icon_class' => 'icon-emerald',
        'tone'       => 'emerald',
    ],
    [
        'kpi_key'    => 'pending_amount',
        'label'      => 'Pending Amount',
        'value'      => '₹' . number_format((float)$totalPending, 2),
        'sub'        => 'Unpaid certification fees',
        'icon'       => 'fa-solid fa-file-invoice-dollar',
        'icon_class' => 'icon-rose',
        'tone'       => 'rose',
    ],
    [
        'kpi_key'    => 'pending_verification',
        'label'      => 'Pending Verification',
        'value'      => '₹' . number_format((float)$totalPendingVerification, 2),
        'sub'        => 'Submitted payments awaiting review',
        'icon'       => 'fa-solid fa-hourglass-half',
        'icon_class' => 'icon-amber',
        'tone'       => 'amber',
    ],
];

$sortOptions = [
    'received_desc' => 'Received Amount (High to Low)',
    'received_asc'  => 'Received Amount (Low to High)',
    'pending_desc'  => 'Pending Amount (High to Low)',
    'pending_asc'   => 'Pending Amount (Low to High)',
    'name_asc'      => 'Institute Name (A-Z)',
    'name_desc'     => 'Institute Name (Z-A)',
];

$statusOptions = [
    'all'              => 'All Institutes',
    'fully_paid'       => 'Fully Paid',
    'payment_pending'  => 'Payment Pending',
    'pending_verification' => 'Pending Verification',
    'no_payments'      => 'No Payments',
];

$activeFilterCount = ($search !== '' ? 1 : 0) + ($centreId > 0 ? 1 : 0) + ($status !== 'all' ? 1 : 0) + ($sortBy !== 'received_desc' ? 1 : 0);
$ipQueryParams = ['status' => $status, 'centre_id' => $centreId, 'search' => $search, 'sort' => $sortBy, 'limit' => $limit];

$flashOk  = flashGet('inst_pay_ok');
$flashErr = flashGet('inst_pay_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Institute Certification Payments — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(adminUrl('institute-payments/index.php')) ?>"
         data-reset-url="<?= e(adminUrl('institute-payments/index.php')) ?>"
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
                <label>Status</label>
                <select id="mvFilterStatus">
                    <option value="all"' . ($status === 'all' ? ' selected' : '') . '>All</option>
                    <option value="fully_paid"' . ($status === 'fully_paid' ? ' selected' : '') . '>Fully Paid</option>
                    <option value="payment_pending"' . ($status === 'payment_pending' ? ' selected' : '') . '>Payment Pending</option>
                    <option value="pending_verification"' . ($status === 'pending_verification' ? ' selected' : '') . '>Pending Verification</option>
                    <option value="no_payments"' . ($status === 'no_payments' ? ' selected' : '') . '>No Payments</option>
                </select>
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => 'Institute Certification Payments',
        'back_url'            => adminUrl('index.php'),
        'action_html'         => '',
        'form_action'         => 'index.php',
        'search'              => $search,
        'search_placeholder'  => 'Search institute name or code…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => [],
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Institute Certification Payments',
        'description' => 'Manage and monitor institute-wise certification payments.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Finance & Payments'],
            ['label' => 'Institute Payments'],
        ],
        'actions'     => '<a href="' . e(adminUrl('certificates/requests.php')) . '" class="btn btn-primary"><i class="fa-solid fa-certificate"></i><span>Certificate Requests</span></a>',
    ]) ?>

    <?php if ($flashOk): ?>
    <script>
      document.addEventListener('DOMContentLoaded', function() {
        if (window.AcesdToast) {
          AcesdToast.success('Success', <?= json_encode($flashOk, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
        }
      });
    </script>
    <?php endif; ?>
    <?php if ($flashErr): ?>
    <script>
      document.addEventListener('DOMContentLoaded', function() {
        if (window.AcesdToast) {
          AcesdToast.error('Error', <?= json_encode($flashErr, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
        }
      });
    </script>
    <?php endif; ?>

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($ipKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="index.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search institute name or code…" autocomplete="off">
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

        <select name="status" class="fbc-select" title="Payment Status">
            <?php foreach ($statusOptions as $val => $label): ?>
            <option value="<?= e($val) ?>" <?= $status === $val ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>

        <select name="sort" class="fbc-select" title="Sort By">
            <?php foreach ($sortOptions as $val => $label): ?>
            <option value="<?= e($val) ?>" <?= $sortBy === $val ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>

        <select name="limit" class="fbc-select fbc-select--limit" data-default="20" title="Records per page">
            <?= renderListingPerPageOptions($limit, [10, 15, 20, 25, 50, 100]) ?>
        </select>

        <div class="fbc-actions">
            <button type="button" id="refreshBtn" class="fbc-btn" title="Refresh Listing">
                <i class="fa-solid fa-rotate-right"></i>
            </button>
            <label class="fbc-checkbox" style="margin-left: auto;">
                <input type="checkbox" name="show_zero" value="1" <?= $showZero ? 'checked' : '' ?> data-preserve="1" />
                <span class="fbc-checkbox-label">Show zero-payment institutes</span>
            </label>
            <div id="fbcClearWrapper" style="<?= $activeFilterCount > 0 ? '' : 'display:none;' ?>">
                <button type="button" id="filterClearBtn" class="fbc-btn fbc-btn--clear" title="Clear All Filters">
                    <i class="fa-solid fa-filter-circle-xmark"></i>
                    <span>Clear (<?= $activeFilterCount ?>)</span>
                </button>
            </div>
        </div>
    </form>

    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader('Institute Certification Payments', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Institutes Match Criteria',
                'No authorized training institutes match your current search or filter criteria.',
                $activeFilterCount > 0
                    ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>'
                    : '',
                'fas fa-building'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <th>Institute Name</th>
                            <th class="col-priority-2">Paid Students</th>
                            <th class="col-priority-2">Total Fees</th>
                            <th class="col-priority-2 text-right">Received Amount</th>
                            <th class="col-priority-2 text-right">Pending Amount</th>
                            <th class="col-priority-3">First Payment Date</th>
                            <th class="col-priority-3">Last Payment Date</th>
                            <th class="table-col-actions text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $idx => $r):
                            $srNo = (($page - 1) * $limit) + $idx + 1;
                        ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                            <td title="<?= e($r['centre_name'] . ' (' . ($r['centre_code'] ?? '') . ')') ?>">
                                <a href="<?= e(adminUrl('institute-payments/view.php?centre_id=' . (int)$r['centre_id'])) ?>" class="font-semibold text-[#082038] no-underline hover:text-sky-700"><?= e($r['centre_name']) ?></a>
                                <div class="text-xs text-slate-500 font-mono"><?= e($r['centre_code']) ?></div>
                            </td>
                            <td class="col-priority-2">
                                <div class="text-xs font-bold text-emerald-700"><?= (int)($r['paid_students'] ?? 0) ?> / <?= (int)($r['total_students'] ?? 0) ?></div>
                                <div class="text-[10px] text-slate-500">
                                    <?= (int)($r['partial_students'] ?? 0) ?> partial
                                    <?php if (($r['waived_students'] ?? 0) > 0): ?> · <?= (int)$r['waived_students'] ?> waived<?php endif; ?>
                                    <?php if (($r['settled_waiver_students'] ?? 0) > 0): ?> · <?= (int)$r['settled_waiver_students'] ?> settled<?php endif; ?>
                                </div>
                            </td>
                            <td class="col-priority-2 font-mono text-xs">&#8377;<?= e($r['total_fees'] ?? '0.00') ?></td>
                            <td class="col-priority-2 text-right font-mono text-xs text-emerald-700">&#8377;<?= e($r['total_received'] ?? '0.00') ?></td>
                            <td class="col-priority-2 text-right font-mono text-xs text-rose-700">&#8377;<?= e($r['pending_amount'] ?? '0.00') ?></td>
                            <td class="col-priority-3 text-xs text-slate-600"><?= !empty($r['first_payment_date']) ? e(date('d M Y', strtotime((string)$r['first_payment_date']))) : '—' ?></td>
                            <td class="col-priority-3 text-xs text-slate-600"><?= !empty($r['last_payment_date']) ? e(date('d M Y', strtotime((string)$r['last_payment_date']))) : '—' ?></td>
                            <td class="table-col-actions text-right">
                                <a href="<?= e(adminUrl('institute-payments/view.php?centre_id=' . (int)$r['centre_id'])) ?>" class="btn btn-xs btn-outline-primary"><i class="fas fa-eye mr-1"></i> View</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $idx => $r):
                    $srNo = (($page - 1) * $limit) + $idx + 1;
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                    <a href="<?= e(adminUrl('institute-payments/view.php?centre_id=' . (int)$r['centre_id'])) ?>" class="mv-card-title truncate no-underline block"><?= e($r['centre_name']) ?></a>
                                </div>
                                <div class="mv-card-sub font-mono text-xs"><?= e($r['centre_code']) ?></div>
                            </div>
                            <span class="cust-toggle-pill is-info">
                                <?= number_format((float)($r['total_received'] ?? 0), 2) ?> Received
                            </span>
                        </div>

                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Total Fees</span>
                                <span class="mv-meta-val font-mono">&#8377;<?= e($r['total_fees'] ?? '0.00') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Received</span>
                                <span class="mv-meta-val font-mono text-emerald-700">&#8377;<?= e($r['total_received'] ?? '0.00') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Pending</span>
                                <span class="mv-meta-val font-mono text-rose-700">&#8377;<?= e($r['pending_amount'] ?? '0.00') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Paid Students</span>
                                <span class="mv-meta-val"><?= (int)($r['paid_students'] ?? 0) ?> / <?= (int)($r['total_students'] ?? 0) ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions justify-end">
                            <a href="<?= e(adminUrl('institute-payments/view.php?centre_id=' . (int)$r['centre_id'])) ?>" class="btn btn-xs btn-primary"><i class="fas fa-eye mr-1"></i> View</a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('index.php', $ipQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'institute(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>