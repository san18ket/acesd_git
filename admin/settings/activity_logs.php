<?php
$requiredPermission = 'logs_view';
require_once __DIR__ . '/../includes/auth_check.php';

$page     = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 30);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 30, 50, 100], true) ? $limitRaw : 30;
$action = trim((string)($_GET['action_filter'] ?? ''));
$search = trim((string)($_GET['search'] ?? ''));

$list       = listAdminActivityLogs(['action' => $action, 'search' => $search], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));
$actions    = getDistinctLogActions();

$logStats = getPdo()->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN DATE(`created_at`) = CURDATE() THEN 1 ELSE 0 END) AS today_cnt
    FROM `admin_activity_logs`
")->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'today_cnt' => 0];

$logKpiCards = [
    ['kpi_key' => 'total', 'label' => 'Total Audit Events', 'value' => (int)($logStats['total'] ?? 0), 'sub' => 'Recorded activity history', 'icon' => 'fa-solid fa-clipboard-list', 'icon_class' => 'icon-navy', 'tone' => 'navy', 'selected' => ($action === ''), 'clickable' => true, 'filter_key' => 'action_filter', 'filter_val' => ''],
    ['kpi_key' => 'today', 'label' => 'Today\'s Events', 'value' => (int)($logStats['today_cnt'] ?? 0), 'sub' => date('d M Y'), 'icon' => 'fa-solid fa-calendar-day', 'icon_class' => 'icon-sky', 'tone' => 'sky'],
    ['kpi_key' => 'types', 'label' => 'Distinct Action Types', 'value' => count($actions), 'sub' => 'Tracked administrative events', 'icon' => 'fa-solid fa-tags', 'icon_class' => 'icon-teal', 'tone' => 'teal'],
];

$activeFilterCount = ($search !== '' ? 1 : 0) + ($action !== '' ? 1 : 0);
$logQueryParams = ['search' => $search, 'action_filter' => $action, 'limit' => $limit];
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
         data-base-url="<?= e(adminUrl('settings/activity_logs.php')) ?>"
         data-reset-url="<?= e(adminUrl('settings/activity_logs.php')) ?>"
         data-default-status=""
         data-default-limit="30">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $actOptsHtml = '<option value="">All Recorded Events</option>';
    foreach ($actions as $act) {
        $actOptsHtml .= '<option value="' . e($act) . '"' . ($action === $act ? ' selected' : '') . '>' . e($act) . '</option>';
    }
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Action Event</label>
                <select id="mvFilterAction">' . $actOptsHtml . '</select>
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => 'Activity Logs',
        'back_url'            => adminUrl('index.php'),
        'action_html'         => '<a href="index.php" class="mv-add-btn"><i class="fa-solid fa-sliders"></i><span>Settings</span></a>',
        'form_action'         => 'activity_logs.php',
        'search'              => $search,
        'search_placeholder'  => 'Search admin, summary, entity…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Administrator Activity Logs',
        'description' => 'Audit trail of administrative modifications, approvals, credential resets, and system changes.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'System & Settings', 'url' => adminUrl('settings/index.php')],
            ['label' => 'Activity Logs'],
        ],
        'actions'     => '<a href="index.php" class="btn btn-outline"><i class="fa-solid fa-sliders"></i><span>Runtime Settings</span></a>',
    ]) ?>

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($logKpiCards, 'listingKpiGrid', 'booking-kpi-grid--3') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="activity_logs.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Admin name, action summary, entity…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="action_filter" class="fbc-select" data-mobile-sync="mvFilterAction" title="Action Event">
            <option value="">All Recorded Events</option>
            <?php foreach ($actions as $act): ?>
                <option value="<?= e($act) ?>" <?= $action === $act ? 'selected' : '' ?>><?= e($act) ?></option>
            <?php endforeach; ?>
        </select>

        <select name="limit" class="fbc-select fbc-select--limit" data-default="30" title="Records per page">
            <?= renderListingPerPageOptions($limit, [10, 15, 20, 25, 30, 50, 100]) ?>
        </select>

        <div class="fbc-actions">
            <button type="button" id="refreshBtn" class="fbc-btn" title="Refresh Logs">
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
        <?= renderListingSectionHeader('Audit Events', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Audit Events Recorded',
                'No activity logs match your current filter criteria.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-clipboard-list'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <th>Timestamp</th>
                            <th>Administrator</th>
                            <th>Event</th>
                            <th class="col-priority-2">Entity</th>
                            <th>Summary</th>
                            <th class="col-priority-3">IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $idx => $row):
                            $srNo = (($page - 1) * $limit) + $idx + 1;
                        ?>
                            <tr>
                                <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                                <td class="text-slate-500 whitespace-nowrap text-xs"><?= e($row['created_at']) ?></td>
                                <td class="tbl-primary-text text-xs"><?= e($row['admin_name'] ?: 'System') ?></td>
                                <td><code class="tbl-code-pill font-mono"><?= e($row['action']) ?></code></td>
                                <td class="col-priority-2 font-mono text-xs text-slate-600"><?= e($row['entity_type']) ?><?= !empty($row['entity_id']) ? (' #' . (int)$row['entity_id']) : '' ?></td>
                                <td class="text-xs text-slate-700" title="<?= e($row['summary']) ?>"><?= e($row['summary']) ?></td>
                                <td class="col-priority-3 font-mono text-xs text-slate-400"><?= e($row['ip_address'] ?: '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $idx => $row):
                    $srNo = (($page - 1) * $limit) + $idx + 1;
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                    <div class="mv-card-title font-mono text-xs truncate"><?= e($row['action']) ?></div>
                                </div>
                                <div class="mv-card-sub"><?= e($row['admin_name'] ?: 'System') ?> &bull; <?= e($row['created_at']) ?></div>
                            </div>
                        </div>
                        <div class="text-xs text-slate-700 mt-1"><?= e($row['summary']) ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('activity_logs.php', $logQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'log event(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
