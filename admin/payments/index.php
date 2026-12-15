<?php
$requiredPermission = 'orders_view';
require_once __DIR__ . '/../includes/auth_check.php';

$page     = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 20);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$search = trim((string)($_GET['search'] ?? ''));
$status = trim((string)($_GET['status'] ?? 'all'));
$scope  = trim((string)($_GET['is_sandbox'] ?? 'all'));

$list = listPaymentsAdmin([
    'search'     => $search,
    'status'     => $status === 'all' ? '' : $status,
    'is_sandbox' => $scope === 'all' ? '' : $scope,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

// Real DB KPI statistics (sandbox excluded from live revenue)
$payStats = getPdo()->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN `status` = 'succeeded' THEN 1 ELSE 0 END) AS succeeded_cnt,
        SUM(CASE WHEN `is_sandbox` = 1 THEN 1 ELSE 0 END) AS sandbox_cnt,
        COALESCE(SUM(CASE WHEN `status` = 'succeeded' AND `is_sandbox` = 0 THEN `amount` ELSE 0 END), 0) AS live_amount
    FROM `payments`
")->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'succeeded_cnt' => 0, 'sandbox_cnt' => 0, 'live_amount' => 0];

$payKpiCards = [
    ['kpi_key' => 'all', 'label' => 'Total Attempts', 'value' => (int)($payStats['total'] ?? 0), 'sub' => 'All gateway logs', 'icon' => 'fa-solid fa-credit-card', 'icon_class' => 'icon-navy', 'tone' => 'navy', 'selected' => ($status === 'all' && $scope === 'all'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'all', 'clear_key' => 'is_sandbox'],
    ['kpi_key' => 'live', 'label' => 'Live Verified Revenue', 'value' => '₹' . number_format((float)($payStats['live_amount'] ?? 0), 2), 'sub' => 'Real providers only', 'icon' => 'fa-solid fa-indian-rupee-sign', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => ($status === 'succeeded' && $scope === '0'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'succeeded', 'secondary_key' => 'is_sandbox', 'secondary_val' => '0'],
    ['kpi_key' => 'succeeded', 'label' => 'Succeeded Txns', 'value' => (int)($payStats['succeeded_cnt'] ?? 0), 'sub' => 'Completed settlements', 'icon' => 'fa-solid fa-circle-check', 'icon_class' => 'icon-teal', 'tone' => 'teal', 'selected' => ($status === 'succeeded' && $scope === 'all'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'succeeded', 'clear_key' => 'is_sandbox'],
    ['kpi_key' => 'sandbox', 'label' => 'Sandbox Attempts', 'value' => (int)($payStats['sandbox_cnt'] ?? 0), 'sub' => 'TEST mode logs', 'icon' => 'fa-solid fa-flask', 'icon_class' => 'icon-sky', 'tone' => 'sky', 'selected' => ($scope === '1'), 'clickable' => true, 'filter_key' => 'is_sandbox', 'filter_val' => '1', 'clear_key' => 'status'],
];

$payMvPills = [
    ['label' => 'All', 'count' => (int)($payStats['total'] ?? 0), 'active' => ($status === 'all' && $scope === 'all'), 'filter_key' => 'status', 'filter_val' => 'all', 'clear_key' => 'is_sandbox'],
    ['label' => 'Succeeded', 'count' => (int)($payStats['succeeded_cnt'] ?? 0), 'active' => ($status === 'succeeded'), 'filter_key' => 'status', 'filter_val' => 'succeeded', 'clear_key' => 'is_sandbox'],
    ['label' => 'Sandbox', 'count' => (int)($payStats['sandbox_cnt'] ?? 0), 'active' => ($scope === '1'), 'filter_key' => 'is_sandbox', 'filter_val' => '1', 'clear_key' => 'status'],
];

$activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== 'all' ? 1 : 0) + ($scope !== 'all' ? 1 : 0);
$payQueryParams = ['search' => $search, 'status' => $status, 'is_sandbox' => $scope, 'limit' => $limit];
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(adminUrl('payments/index.php')) ?>"
         data-reset-url="<?= e(adminUrl('payments/index.php')) ?>"
         data-default-status="all"
         data-default-limit="20">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Scope</label>
                <select id="mvFilterScope">
                    <option value="all"' . ($scope === 'all' ? ' selected' : '') . '>All Transactions</option>
                    <option value="1"' . ($scope === '1' ? ' selected' : '') . '>Sandbox Only (TEST)</option>
                    <option value="0"' . ($scope === '0' ? ' selected' : '') . '>Live Only</option>
                </select>
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => 'Payment Transactions',
        'back_url'            => adminUrl('orders/index.php'),
        'action_html'         => '<a href="' . e(adminUrl('orders/index.php')) . '" class="mv-add-btn"><i class="fa-solid fa-bag-shopping"></i><span>Orders</span></a>',
        'form_action'         => 'index.php',
        'search'              => $search,
        'search_placeholder'  => 'Search txn ref, order ref, student…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $payMvPills,
    ]);
    ?>

    <?php
    $hdrActions = '<a href="' . e(adminUrl('orders/index.php')) . '" class="btn btn-outline"><i class="fas fa-bag-shopping"></i><span>Orders</span></a>';
    if (userCanAccess('sandbox_test')) {
        $hdrActions .= '<a href="sandbox.php" class="btn btn-primary"><i class="fas fa-flask"></i><span>Sandbox Tester</span></a>';
    }
    echo renderListingPageHeader([
        'title'       => 'Payment Transactions',
        'description' => 'Audit all LMS payment gateway attempts, live receipts, and isolated sandbox transactions.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Orders & Payments', 'url' => adminUrl('orders/index.php')],
            ['label' => 'Payment Transactions'],
        ],
        'actions'     => $hdrActions,
    ]);
    ?>

    <?= renderListingKpiGrid($payKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="index.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Transaction ref, order ref, student name…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="status" class="fbc-select" title="Transaction Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
            <?php foreach (['pending', 'succeeded', 'failed', 'cancelled', 'expired', 'refunded'] as $st): ?>
                <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
            <?php endforeach; ?>
        </select>

        <select name="is_sandbox" class="fbc-select" data-mobile-sync="mvFilterScope" title="Transaction Scope">
            <option value="all" <?= $scope === 'all' ? 'selected' : '' ?>>All Transactions</option>
            <option value="1" <?= $scope === '1' ? 'selected' : '' ?>>Sandbox Only (TEST)</option>
            <option value="0" <?= $scope === '0' ? 'selected' : '' ?>>Live Only</option>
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

    <!-- Listing Section -->
    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader('Payment Transactions', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Payment Attempts Logged',
                'No payment transactions match your current filter criteria.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-credit-card'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Txn Ref</th>
                            <th class="col-priority-2">Order Ref</th>
                            <th>Student</th>
                            <th class="col-priority-2">Mode</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th class="col-priority-3">Date</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row):
                            $st = (string)$row['status'];
                            $pillCls = match ($st) {
                                'succeeded' => 'is-active',
                                'failed', 'cancelled', 'expired' => 'is-inactive',
                                default => 'is-warning',
                            };
                        ?>
                            <tr>
                                <td class="font-mono text-xs font-bold text-[#082038]"><?= e($row['transaction_ref']) ?></td>
                                <td class="col-priority-2 font-mono text-xs"><a href="<?= e(adminUrl('orders/view.php?id=' . (int)$row['order_id'])) ?>" class="text-[#0284c7] hover:underline"><?= e($row['order_ref']) ?></a></td>
                                <td class="font-semibold text-slate-800" title="<?= e($row['account_name'] . ' | ' . $row['account_email']) ?>"><?= e($row['account_name']) ?></td>
                                <td class="col-priority-2">
                                    <span class="cust-toggle-pill <?= (int)$row['is_sandbox'] === 1 ? 'is-warning' : 'is-active' ?>">
                                        <?= (int)$row['is_sandbox'] === 1 ? 'SANDBOX' : strtoupper((string)$row['payment_mode']) ?>
                                    </span>
                                </td>
                                <td class="font-mono font-bold text-xs"><?= e($row['currency']) ?> <?= e($row['amount']) ?></td>
                                <td><span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($st)) ?></span></td>
                                <td class="col-priority-3 text-xs text-slate-500"><?= e(date('d M Y', strtotime((string)$row['created_at']))) ?></td>
                                <td class="table-col-actions text-right">
                                    <?= renderListingActionMenuWrap('<a href="' . e(adminUrl('orders/view.php?id=' . (int)$row['order_id'])) . '" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>Inspect Order</span></a>') ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $row):
                    $st = (string)$row['status'];
                    $pillCls = match ($st) {
                        'succeeded' => 'is-active',
                        'failed', 'cancelled', 'expired' => 'is-inactive',
                        default => 'is-warning',
                    };
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title font-mono"><?= e($row['currency']) ?> <?= e($row['amount']) ?></div>
                                <div class="mv-card-sub truncate"><?= e($row['transaction_ref']) ?> &bull; <?= e($row['account_name']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($st)) ?></span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Order</span>
                                <span class="mv-meta-val font-mono"><?= e($row['order_ref']) ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Mode</span>
                                <span class="mv-meta-val"><?= (int)$row['is_sandbox'] === 1 ? 'SANDBOX TEST' : strtoupper((string)$row['payment_mode']) ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions justify-end">
                            <?= renderListingActionMenuWrap('<a href="' . e(adminUrl('orders/view.php?id=' . (int)$row['order_id'])) . '" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>Inspect Order</span></a>') ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('index.php', $payQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'transaction(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
