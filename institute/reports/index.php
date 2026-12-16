<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$allowedTypes = getInstituteAllowedReportTypes();
$reportType   = trim((string)($_GET['type'] ?? 'institute_students'));
if (!isset($allowedTypes[$reportType])) {
    $reportType = 'institute_students';
}

// Strictly lock centre_id to the authenticated institute's own ID (multi-tenant isolation)
$filters = [
    'search'    => trim((string)($_GET['search'] ?? '')),
    'status'    => trim((string)($_GET['status'] ?? 'all')),
    'course_id' => (int)($_GET['course_id'] ?? 0),
    'centre_id' => INSTITUTE_CENTRE_ID,
    'date_from' => trim((string)($_GET['date_from'] ?? '')),
    'date_to'   => trim((string)($_GET['date_to'] ?? '')),
];

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    streamReportCsv($reportType, $filters);
}

$page       = max(1, (int)($_GET['page'] ?? 1));
$limitRaw   = (int)($_GET['limit'] ?? 25);
$limit      = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 25;
$dataset    = getReportDataset($reportType, $filters, $page, $limit, false);
$total      = $dataset['total'];
$totalPages = max(1, (int)ceil($total / $limit));
$authCourses = getInstituteAuthorizedCourses(INSTITUTE_CENTRE_ID, false);

$ctxHidden = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? '<input type="hidden" name="ctx" value="' . e(INSTITUTE_ACTIVE_CONTEXT) . '" data-preserve="1" />'
    : '';
$ctxParam = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? ['ctx' => INSTITUTE_ACTIVE_CONTEXT]
    : [];
$activeFilterCount = ($filters['search'] !== '' ? 1 : 0) + ((int)$filters['course_id'] > 0 ? 1 : 0) + (($filters['date_from'] !== '' || $filters['date_to'] !== '') ? 1 : 0);
$repQueryParams = array_merge($ctxParam, ['type' => $reportType, 'search' => $filters['search'], 'status' => $filters['status'], 'course_id' => $filters['course_id'], 'date_from' => $filters['date_from'], 'date_to' => $filters['date_to'], 'limit' => $limit]);

$repBase = instituteUrl('reports/index.php');
$sep = str_contains($repBase, '?') ? '&' : '?';
$csvUrl = $repBase . $sep . http_build_query([
    'type'      => $reportType,
    'search'    => $filters['search'],
    'status'    => $filters['status'],
    'course_id' => $filters['course_id'],
    'date_from' => $filters['date_from'],
    'date_to'   => $filters['date_to'],
    'export'    => 'csv',
]);
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Reports — <?= e($__instCentre['centre_name'] ?? 'Institute Portal') ?></title>
    <style>@media print { .no-print, .sidebar, .luxury-navbar, .mv-dash-topbar, .mv-bottom-nav, .mv-bookings-header { display: none !important; } .main-content { margin-left: 0 !important; padding: 0 !important; } }</style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(appUrl('institute/reports/index.php')) ?>"
         data-reset-url="<?= e(instituteUrl('reports/index.php?type=' . urlencode($reportType))) ?>"
         data-default-status="all"
         data-default-limit="25">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $repOptsHtml = '';
    foreach ($allowedTypes as $k => $lbl) {
        $repOptsHtml .= '<option value="' . e($k) . '"' . ($reportType === $k ? ' selected' : '') . '>' . e($lbl) . '</option>';
    }
    $courseOptsHtml = '<option value="0">All Courses</option>';
    foreach ($authCourses as $ac) {
        $courseOptsHtml .= '<option value="' . (int)$ac['id'] . '"' . ((int)$filters['course_id'] === (int)$ac['id'] ? ' selected' : '') . '>' . e($ac['title']) . '</option>';
    }
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Report Type</label>
                <select onchange="if(this.value) { const f=document.getElementById(\'listingFilterForm\'); if(f) { f.querySelector(\'[name=type]\').value=this.value; f.submit(); } }">' . $repOptsHtml . '</select>
            </div>
            <div class="mv-filter-field">
                <label>Course</label>
                <select id="mvFilterCourse">' . $courseOptsHtml . '</select>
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
        'back_url'            => instituteUrl('dashboard.php'),
        'action_html'         => '<a href="' . e($csvUrl) . '" class="mv-add-btn"><i class="fa-solid fa-file-csv"></i><span>CSV</span></a>',
        'form_action'         => appUrl('institute/reports/index.php'),
        'hidden_inputs'       => $ctxHidden,
        'search'              => $filters['search'],
        'search_placeholder'  => 'Search report rows…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
    ]);
    ?>

    <?= renderListingPageHeader([
        'title'       => e($dataset['title']),
        'description' => 'Generate institute-scoped student, enrollment, certificate, and payment reports.',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('dashboard.php')],
            ['label' => 'Reports'],
            ['label' => e($dataset['title'])],
        ],
        'actions'     => '<button type="button" onclick="window.print()" class="btn btn-outline no-print"><i class="fas fa-print"></i><span>Print</span></button><a href="' . e($csvUrl) . '" class="btn btn-primary no-print"><i class="fas fa-file-csv"></i><span>Export CSV</span></a>',
    ]) ?>

    <?= renderListingKpiGrid([
        ['kpi_key' => 'total', 'label' => 'Matching Records', 'value' => (int)$total, 'sub' => e($dataset['title']), 'icon' => 'fa-solid fa-chart-bar', 'icon_class' => 'icon-navy', 'tone' => 'navy'],
        ['kpi_key' => 'types', 'label' => 'Report Categories', 'value' => count($allowedTypes), 'sub' => 'Available datasets', 'icon' => 'fa-solid fa-folder-open', 'icon_class' => 'icon-sky', 'tone' => 'sky'],
        ['kpi_key' => 'page', 'label' => 'Current Page', 'value' => $page . ' / ' . $totalPages, 'sub' => $limit . ' rows per page', 'icon' => 'fa-solid fa-list', 'icon_class' => 'icon-teal', 'tone' => 'teal'],
    ], 'listingKpiGrid', 'booking-kpi-grid--3') ?>

    <!-- Compact Filter Bar + Collapsible Secondary Advanced Filters -->
    <form method="GET" action="<?= e(appUrl('institute/reports/index.php')) ?>" id="listingFilterForm" class="filter-bar-compact no-print">
        <?= $ctxHidden ?>
        <select name="type" class="fbc-select" onchange="this.form.submit()" title="Report Type">
            <?php foreach ($allowedTypes as $k => $lbl): ?>
            <option value="<?= e($k) ?>" <?= $reportType === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
            <?php endforeach; ?>
        </select>

        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($filters['search']) ?>" placeholder="Filter report rows…" autocomplete="off" />
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $filters['search'] === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="limit" class="fbc-select fbc-select--limit" data-default="25" title="Records per page">
            <?= renderListingPerPageOptions($limit, [10, 15, 20, 25, 50, 100]) ?>
        </select>

        <div class="fbc-actions">
            <button type="button" class="fbc-btn fbc-adv-toggle" id="advFilterToggleBtn" aria-expanded="false" aria-controls="advFilterPanel" title="Date &amp; Course Filters">
                <i class="fa-solid fa-sliders"></i> <span>Filters</span>
            </button>
            <button type="button" id="refreshBtn" class="fbc-btn" title="Refresh Report">
                <i class="fa-solid fa-rotate-right"></i>
            </button>
            <div id="fbcClearWrapper" style="<?= $activeFilterCount > 0 ? '' : 'display:none;' ?>">
                <button type="button" id="filterClearBtn" class="fbc-btn fbc-btn--clear" title="Clear Filters">
                    <i class="fa-solid fa-filter-circle-xmark"></i>
                    <span>Clear (<?= $activeFilterCount ?>)</span>
                </button>
            </div>
        </div>

        <div class="fbc-adv-panel" id="advFilterPanel">
            <select name="course_id" class="fbc-select" data-mobile-sync="mvFilterCourse" title="Course">
                <option value="0">All Courses</option>
                <?php foreach ($authCourses as $ac): ?>
                <option value="<?= (int)$ac['id'] ?>" <?= (int)$filters['course_id'] === (int)$ac['id'] ? 'selected' : '' ?>><?= e($ac['title']) ?></option>
                <?php endforeach; ?>
            </select>

            <input type="date" name="date_from" class="fbc-date" data-mobile-sync="mvFilterFrom" value="<?= e($filters['date_from']) ?>" title="From Date" />
            <input type="date" name="date_to" class="fbc-date" data-mobile-sync="mvFilterTo" value="<?= e($filters['date_to']) ?>" title="To Date" />
        </div>
    </form>

    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader(e($dataset['title']), (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($dataset['rows'])): ?>
            <?= renderListingEmptyState('No Records Found', 'No report records found for your institute matching the active filters.', $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '', 'fas fa-chart-bar') ?>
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
                            <?php foreach ($visibleColumns as $col): ?>
                            <th><?= e($col) ?></th>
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
                                $val = $vals[$ci] ?? '—';
                            ?>
                            <td class="text-xs" title="<?= e((string)($val ?? '—')) ?>"><?= e((string)($val ?? '—')) ?></td>
                            <?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="cards-grid">
                <?php foreach ($dataset['rows'] as $idx => $row):
                    $srNo = (($page - 1) * $limit) + $idx + 1;
                    $rawVals = array_values($row);
                    $vals = array_map(static fn($ci) => $rawVals[$ci] ?? '—', $visibleColIndices);
                    $cols = $visibleColumns;
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                    <div class="mv-card-title truncate"><?= e((string)($vals[0] ?? '—')) ?></div>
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
                                <span class="mv-meta-val truncate"><?= e((string)($vals[$ci] ?? '—')) ?></span>
                            </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <?= renderListingPagination(appUrl('institute/reports/index.php'), $repQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'record(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
