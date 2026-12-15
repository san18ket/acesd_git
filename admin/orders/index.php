<?php
$requiredPermission = 'orders_view';
require_once __DIR__ . '/../includes/auth_check.php';

$page       = max(1, (int)($_GET['page'] ?? 1));
$limitRaw   = (int)($_GET['limit'] ?? 20);
$limit      = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$search     = trim((string)($_GET['search'] ?? ''));
$status     = trim((string)($_GET['status'] ?? 'all'));
$scope      = trim((string)($_GET['is_sandbox'] ?? 'all'));

$filters = [
    'search'     => $search,
    'status'     => $status === 'all' ? '' : $status,
    'is_sandbox' => $scope === 'all' ? '' : $scope,
];
$list       = listOrdersAdmin($filters, $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

// Real DB KPI statistics (never counting sandbox orders as live revenue)
$ordStats = getPdo()->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN `status` = 'pending' THEN 1 ELSE 0 END) AS pending_cnt,
        SUM(CASE WHEN `is_sandbox` = 1 THEN 1 ELSE 0 END) AS sandbox_cnt,
        COALESCE(SUM(CASE WHEN `status` = 'paid' AND `is_sandbox` = 0 THEN `total_amount` ELSE 0 END), 0) AS live_revenue
    FROM `orders`
")->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'pending_cnt' => 0, 'sandbox_cnt' => 0, 'live_revenue' => 0];

$ordKpiCards = [
    ['kpi_key' => 'all', 'label' => 'Total Orders', 'value' => (int)($ordStats['total'] ?? 0), 'sub' => 'All purchase orders', 'icon' => 'fa-solid fa-bag-shopping', 'icon_class' => 'icon-navy', 'tone' => 'navy', 'selected' => ($status === 'all' && $scope === 'all'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'all', 'clear_key' => 'is_sandbox'],
    ['kpi_key' => 'live_rev', 'label' => 'Live Paid Revenue', 'value' => '₹' . number_format((float)($ordStats['live_revenue'] ?? 0), 2), 'sub' => 'Excludes sandbox tests', 'icon' => 'fa-solid fa-indian-rupee-sign', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => ($status === 'paid' && $scope === '0'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'paid', 'secondary_key' => 'is_sandbox', 'secondary_val' => '0'],
    ['kpi_key' => 'pending', 'label' => 'Pending Orders', 'value' => (int)($ordStats['pending_cnt'] ?? 0), 'sub' => 'Awaiting payment settlement', 'icon' => 'fa-solid fa-clock', 'icon_class' => 'icon-amber', 'tone' => 'amber', 'selected' => ($status === 'pending'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'pending', 'clear_key' => 'is_sandbox'],
    ['kpi_key' => 'sandbox', 'label' => 'Sandbox Test Orders', 'value' => (int)($ordStats['sandbox_cnt'] ?? 0), 'sub' => 'TEST mode only', 'icon' => 'fa-solid fa-flask', 'icon_class' => 'icon-sky', 'tone' => 'sky', 'selected' => ($scope === '1'), 'clickable' => true, 'filter_key' => 'is_sandbox', 'filter_val' => '1', 'clear_key' => 'status'],
];

$ordMvPills = [
    ['label' => 'All', 'count' => (int)($ordStats['total'] ?? 0), 'active' => ($status === 'all' && $scope === 'all'), 'filter_key' => 'status', 'filter_val' => 'all', 'clear_key' => 'is_sandbox'],
    ['label' => 'Paid', 'count' => null, 'active' => ($status === 'paid'), 'filter_key' => 'status', 'filter_val' => 'paid', 'clear_key' => 'is_sandbox'],
    ['label' => 'Pending', 'count' => (int)($ordStats['pending_cnt'] ?? 0), 'active' => ($status === 'pending'), 'filter_key' => 'status', 'filter_val' => 'pending', 'clear_key' => 'is_sandbox'],
    ['label' => 'Sandbox', 'count' => (int)($ordStats['sandbox_cnt'] ?? 0), 'active' => ($scope === '1'), 'filter_key' => 'is_sandbox', 'filter_val' => '1', 'clear_key' => 'status'],
];

$activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== 'all' ? 1 : 0) + ($scope !== 'all' ? 1 : 0);
$ordQueryParams = ['search' => $search, 'status' => $status, 'is_sandbox' => $scope, 'limit' => $limit];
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
         data-base-url="<?= e(adminUrl('orders/index.php')) ?>"
         data-reset-url="<?= e(adminUrl('orders/index.php')) ?>"
         data-default-status="all"
         data-default-limit="20">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Environment</label>
                <select id="mvFilterScope">
                    <option value="all"' . ($scope === 'all' ? ' selected' : '') . '>All Modes</option>
                    <option value="1"' . ($scope === '1' ? ' selected' : '') . '>Sandbox (TEST)</option>
                    <option value="0"' . ($scope === '0' ? ' selected' : '') . '>Live Orders</option>
                </select>
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => 'Purchase Orders',
        'back_url'            => adminUrl('index.php'),
        'action_html'         => '<a href="' . e(adminUrl('payments/index.php')) . '" class="mv-add-btn"><i class="fa-solid fa-credit-card"></i><span>Payments</span></a>',
        'form_action'         => 'index.php',
        'search'              => $search,
        'search_placeholder'  => 'Search order ref, student, email…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $ordMvPills,
    ]);
    ?>

    <?php
    $hdrActions = '<a href="' . e(adminUrl('payments/index.php')) . '" class="btn btn-outline"><i class="fas fa-credit-card"></i><span>Payments</span></a>';
    if (userCanAccess('sandbox_test')) {
        $hdrActions .= '<a href="' . e(adminUrl('payments/sandbox.php')) . '" class="btn btn-primary"><i class="fas fa-flask"></i><span>Sandbox Tester</span></a>';
    }
    echo renderListingPageHeader([
        'title'       => 'Purchase Orders',
        'description' => 'Track LMS course purchase orders, live payment settlement, and sandbox test orders.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Orders & Payments'],
            ['label' => 'Purchase Orders'],
        ],
        'actions'     => $hdrActions,
    ]);
    ?>

    <?= renderListingKpiGrid($ordKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="index.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Order ref, student name, email, account code…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="status" class="fbc-select" title="Order Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
            <?php foreach (['pending', 'paid', 'failed', 'cancelled', 'expired', 'refunded'] as $st): ?>
                <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
            <?php endforeach; ?>
        </select>

        <select name="is_sandbox" class="fbc-select" data-mobile-sync="mvFilterScope" title="Environment Mode">
            <option value="all" <?= $scope === 'all' ? 'selected' : '' ?>>All Modes</option>
            <option value="1" <?= $scope === '1' ? 'selected' : '' ?>>Sandbox (TEST)</option>
            <option value="0" <?= $scope === '0' ? 'selected' : '' ?>>Live Orders</option>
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
        <?= renderListingSectionHeader('Purchase Orders', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Purchase Orders Found',
                'No purchase orders match your current search or filter criteria.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-bag-shopping'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Order Ref</th>
                            <th>Student Account</th>
                            <th class="col-priority-2">Mode</th>
                            <th>Items / Total</th>
                            <th>Status</th>
                            <th class="col-priority-3">Fulfilled</th>
                            <th class="col-priority-3">Created</th>
                            <th class="table-col-actions text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row):
                            $st = (string)$row['status'];
                            $pillCls = match ($st) {
                                'paid' => 'is-active',
                                'failed', 'cancelled', 'expired' => 'is-inactive',
                                default => 'is-warning',
                            };
                        ?>
                            <tr>
                                <td><code class="tbl-code-pill font-bold text-[#082038]"><?= e($row['order_ref']) ?></code></td>
                                <td>
                                    <div class="tbl-primary-text"><?= e($row['account_name']) ?></div>
                                    <div class="tbl-sub-text"><?= e($row['account_code']) ?> &bull; <?= e($row['account_email']) ?></div>
                                </td>
                                <td class="col-priority-2">
                                    <span class="cust-toggle-pill <?= (int)$row['is_sandbox'] === 1 ? 'is-warning' : 'is-active' ?>">
                                        <?= (int)$row['is_sandbox'] === 1 ? 'SANDBOX TEST' : 'LIVE' ?>
                                    </span>
                                </td>
                                <td>
                                    <strong class="font-mono text-xs"><?= e($row['currency']) ?> <?= e($row['total_amount']) ?></strong>
                                    <div class="tbl-sub-text"><?= (int)$row['items_count'] ?> item(s) &bull; <?= (int)$row['payments_count'] ?> txn</div>
                                </td>
                                <td><span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($st)) ?></span></td>
                                <td class="col-priority-3 text-xs text-slate-600"><?= e($row['fulfilled_at'] ?: '-') ?></td>
                                <td class="col-priority-3 text-xs text-slate-500"><?= e($row['created_at']) ?></td>
                                <td class="table-col-actions text-right">
                                    <a href="view.php?id=<?= (int)$row['id'] ?>" class="btn btn-sm btn-outline-secondary">Inspect</a>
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
                        'paid' => 'is-active',
                        'failed', 'cancelled', 'expired' => 'is-inactive',
                        default => 'is-warning',
                    };
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($row['order_ref']) ?></div>
                                <div class="mv-card-sub truncate"><?= e($row['account_name']) ?> &bull; <?= (int)$row['items_count'] ?> item(s)</div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($st)) ?></span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Total</span>
                                <span class="mv-meta-val font-mono"><?= e($row['currency']) ?> <?= e($row['total_amount']) ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Mode</span>
                                <span class="mv-meta-val"><?= (int)$row['is_sandbox'] === 1 ? 'SANDBOX TEST' : 'LIVE' ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions">
                            <a href="view.php?id=<?= (int)$row['id'] ?>" class="mv-card-btn mv-card-btn--primary w-full justify-center">Inspect Order</a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('index.php', $ordQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'order(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
