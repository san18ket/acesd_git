<?php
$requiredPermission = 'reports_view';
require_once __DIR__ . '/../includes/auth_check.php';

$allowedTypes = getAllowedReportTypes();
$reportType   = trim((string)($_GET['type'] ?? 'students'));
if (!isset($allowedTypes[$reportType])) {
    $reportType = 'students';
}

$filters = [
    'search'        => trim((string)($_GET['search'] ?? '')),
    'status'        => trim((string)($_GET['status'] ?? 'all')),
    'course_id'     => (int)($_GET['course_id'] ?? 0),
    'centre_id'     => (int)($_GET['centre_id'] ?? 0),
    'payment_scope' => trim((string)($_GET['payment_scope'] ?? 'all')),
    'date_from'     => trim((string)($_GET['date_from'] ?? '')),
    'date_to'       => trim((string)($_GET['date_to'] ?? '')),
];

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    if (!userCanAccess('reports_export')) {
        http_response_code(403);
        exit('CSV export permission denied.');
    }
    streamReportCsv($reportType, $filters);
}

$page        = max(1, (int)($_GET['page'] ?? 1));
$limitRaw    = (int)($_GET['limit'] ?? 25);
$limit       = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 25;
$dataset     = getReportDataset($reportType, $filters, $page, $limit, false);
$total       = $dataset['total'];
$totalPages  = max(1, (int)ceil($total / $limit));
$courses     = getAllCourses();
$centresList = getPdo()->query("SELECT `id`, `centre_name`, `centre_code` FROM `centres` WHERE `centre_type` = 'authorised_centre' ORDER BY `centre_name` ASC")->fetchAll();

$activeFilterCount = 0;
if ($filters['search'] !== '') $activeFilterCount++;
if ($filters['status'] !== 'all' && $filters['status'] !== '') $activeFilterCount++;
if ($filters['course_id'] > 0) $activeFilterCount++;
if ($filters['centre_id'] > 0) $activeFilterCount++;
if ($filters['payment_scope'] !== 'all') $activeFilterCount++;
if ($filters['date_from'] !== '' || $filters['date_to'] !== '') $activeFilterCount++;

$repQueryParams = array_merge($filters, ['type' => $reportType, 'limit' => $limit]);
$csvUrl = '?' . http_build_query(array_merge($filters, ['type' => $reportType, 'export' => 'csv']));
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
         data-base-url="<?= e(adminUrl('reports/index.php')) ?>"
         data-reset-url="<?= e(adminUrl('reports/index.php?type=' . urlencode($reportType))) ?>"
         data-default-status="all"
         data-default-limit="25">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Report Dataset</label>
                <select onchange="if(this.value) window.location.href=\'index.php?type=\'+encodeURIComponent(this.value)">';
    foreach ($allowedTypes as $k => $label) {
        $mobFilterHtml .= '<option value="' . e($k) . '"' . ($reportType === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $mobFilterHtml .= '
                </select>
            </div>
            <div class="mv-filter-field">
                <label>From Date</label>
                <input type="date" id="mvFilterFrom" value="' . e($filters['date_from']) . '">
            </div>
            <div class="mv-filter-field">
                <label>To Date</label>
                <input type="date" id="mvFilterTo" value="' . e($filters['date_to']) . '">
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => e($dataset['title']),
        'back_url'            => adminUrl('index.php'),
        'action_html'         => userCanAccess('reports_export') ? '<a href="' . e($csvUrl) . '" class="mv-add-btn"><i class="fa-solid fa-file-csv"></i><span>CSV</span></a>' : '',
        'form_action'         => 'index.php',
        'search'              => $filters['search'],
        'search_placeholder'  => 'Filter rows…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
    ]);
    ?>

    <?php
    $hdrActions = '<button type="button" onclick="window.print()" class="btn btn-outline"><i class="fas fa-print"></i><span>Print Report</span></button>';
    if (userCanAccess('reports_export')) {
        $hdrActions .= '<a href="' . e($csvUrl) . '" class="btn btn-primary"><i class="fas fa-file-csv"></i><span>Export Formula-Safe CSV</span></a>';
    }
    echo renderListingPageHeader([
        'title'       => e($dataset['title']),
        'description' => 'Generate filtered administrative reports with formula-safe CSV export and print layout.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Reports & Analytics'],
            ['label' => e($dataset['title'])],
        ],
        'actions'     => $hdrActions,
    ]);
    ?>

    <?php if (!empty($dataset['summary'])):
        $repKpiCards = [
            ['kpi_key' => 'rows', 'label' => 'Matching Records', 'value' => (int)$total, 'sub' => e($dataset['title']), 'icon' => 'fa-solid fa-chart-column', 'icon_class' => 'icon-navy', 'tone' => 'navy'],
            ['kpi_key' => 'live_rev', 'label' => 'Live Verified Revenue', 'value' => '₹' . e($dataset['summary']['real_paid_total']), 'sub' => 'Real providers only', 'icon' => 'fa-solid fa-indian-rupee-sign', 'icon_class' => 'icon-emerald', 'tone' => 'emerald'],
            ['kpi_key' => 'sbx_rev', 'label' => 'Sandbox Settled (TEST)', 'value' => '₹' . e($dataset['summary']['sandbox_paid_total']), 'sub' => (int)($dataset['summary']['sandbox_ok_count'] ?? 0) . ' OK • ' . (int)($dataset['summary']['sandbox_failed_count'] ?? 0) . ' Failed', 'icon' => 'fa-solid fa-flask', 'icon_class' => 'icon-amber', 'tone' => 'amber'],
        ];
        echo renderListingKpiGrid($repKpiCards, 'listingKpiGrid', 'booking-kpi-grid--3');
    else:
        $repKpiCards = [
            ['kpi_key' => 'rows', 'label' => 'Matching Records', 'value' => (int)$total, 'sub' => e($dataset['title']), 'icon' => 'fa-solid fa-table', 'icon_class' => 'icon-navy', 'tone' => 'navy'],
            ['kpi_key' => 'types', 'label' => 'Available Reports', 'value' => count($allowedTypes), 'sub' => 'Datasets enabled', 'icon' => 'fa-solid fa-chart-pie', 'icon_class' => 'icon-sky', 'tone' => 'sky'],
            ['kpi_key' => 'page', 'label' => 'Page View', 'value' => $page . ' / ' . $totalPages, 'sub' => $limit . ' rows per page', 'icon' => 'fa-solid fa-list', 'icon_class' => 'icon-teal', 'tone' => 'teal'],
        ];
        echo renderListingKpiGrid($repKpiCards, 'listingKpiGrid', 'booking-kpi-grid--3');
    endif; ?>

    <!-- Compact Filter Bar + Collapsible Secondary Advanced Filters -->
    <form method="GET" action="index.php" id="listingFilterForm" class="filter-bar-compact no-print">
        <select name="type" class="fbc-select" onchange="this.form.submit()" title="Report Dataset">
            <?php foreach ($allowedTypes as $k => $label): ?>
                <option value="<?= e($k) ?>" <?= $reportType === $k ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>

        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($filters['search']) ?>" placeholder="Filter rows…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $filters['search'] === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="limit" class="fbc-select fbc-select--limit" data-default="25" title="Records per page">
            <?= renderListingPerPageOptions($limit, [10, 15, 20, 25, 50, 100]) ?>
        </select>

        <div class="fbc-actions">
            <button type="button" class="fbc-btn fbc-adv-toggle" id="advFilterToggleBtn" aria-expanded="false" aria-controls="advFilterPanel" title="Dataset Filters">
                <i class="fa-solid fa-sliders"></i> <span>Filters</span>
            </button>
            <button type="button" id="refreshBtn" class="fbc-btn" title="Refresh Report">
                <i class="fa-solid fa-rotate-right"></i>
            </button>
            <div id="fbcClearWrapper" style="<?= $activeFilterCount > 0 ? '' : 'display:none;' ?>">
                <button type="button" id="filterClearBtn" class="fbc-btn fbc-btn--clear" title="Clear All Filters">
                    <i class="fa-solid fa-filter-circle-xmark"></i>
                    <span>Clear (<?= $activeFilterCount ?>)</span>
                </button>
            </div>
        </div>

        <div class="fbc-adv-panel" id="advFilterPanel">
            <select name="course_id" class="fbc-select" title="Course">
                <option value="0">All Courses</option>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= (int)$filters['course_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['course_code']) ?></option>
                <?php endforeach; ?>
            </select>

            <select name="centre_id" class="fbc-select" title="Authorized Institute">
                <option value="0">All Institutes</option>
                <?php foreach ($centresList as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>" <?= (int)$filters['centre_id'] === (int)$cl['id'] ? 'selected' : '' ?>><?= e($cl['centre_name']) ?> (<?= e($cl['centre_code'] ?? '') ?>)</option>
                <?php endforeach; ?>
            </select>

            <select name="payment_scope" class="fbc-select" title="Scope / Mode">
                <option value="all" <?= $filters['payment_scope'] === 'all' ? 'selected' : '' ?>>All Modes</option>
                <option value="sandbox" <?= $filters['payment_scope'] === 'sandbox' ? 'selected' : '' ?>>Sandbox (TEST)</option>
                <option value="real" <?= $filters['payment_scope'] === 'real' ? 'selected' : '' ?>>Live Only</option>
            </select>

            <input type="text" name="status" class="fbc-text-input" value="<?= $filters['status'] === 'all' ? '' : e($filters['status']) ?>" placeholder="Status (e.g. active, paid)" />
            <input type="date" name="date_from" class="fbc-date" data-mobile-sync="mvFilterFrom" value="<?= e($filters['date_from']) ?>" title="From Date" />
            <input type="date" name="date_to" class="fbc-date" data-mobile-sync="mvFilterTo" value="<?= e($filters['date_to']) ?>" title="To Date" />
        </div>
    </form>

    <!-- Report Results Section -->
    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader(e($dataset['title']), (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($dataset['rows'])): ?>
            <?= renderListingEmptyState(
                'No Report Records Found',
                'No records match your selected dataset filters.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-chart-bar'
            ) ?>
        <?php else:
            $visibleColIndices = [];
            $visibleColumns    = [];
            foreach (array_values($dataset['columns']) as $ci => $colHead) {
                if (preg_match('/(^|\s)ID$/i', trim((string)$colHead))) {
                    continue;
                }
                $visibleColIndices[] = $ci;
                $visibleColumns[]    = $colHead;
            }
        ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <?php foreach ($visibleColumns as $colHead): ?>
                                <th><?= e($colHead) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                                <?php foreach ($dataset['rows'] as $idx => $row):
                                    $srNo = (($page - 1) * $limit) + $idx + 1;
                                    $vals = array_values($row);
                                ?>
                                    <tr>
                                        <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                                        <?php foreach ($visibleColIndices as $ci):
                                            $val = $vals[$ci] ?? '-';
                                        ?>
                                            <td class="text-xs" title="<?= e((string)($val ?? '-')) ?>"><?= e((string)($val ?? '-')) ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Report Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($dataset['rows'] as $idx => $row):
                    $srNo = (($page - 1) * $limit) + $idx + 1;
                    $rawVals = array_values($row);
                    $vals = array_map(static fn($ci) => $rawVals[$ci] ?? '-', $visibleColIndices);
                    $cols = $visibleColumns;
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                    <div class="mv-card-title truncate"><?= e((string)($vals[0] ?? '-')) ?></div>
                                </div>
                                <?php if (isset($vals[1])): ?>
                                    <div class="mv-card-sub truncate"><?= e((string)($cols[1] ?? '')) ?>: <?= e((string)$vals[1]) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="mv-card-meta-grid">
                            <?php for ($ci = 2; $ci < count($cols); $ci++): ?>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label"><?= e((string)$cols[$ci]) ?></span>
                                <span class="mv-meta-val truncate"><?= e((string)($vals[$ci] ?? '-')) ?></span>
                            </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('index.php', $repQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'record(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
