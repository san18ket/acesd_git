<?php
$requiredPermission = 'content_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$page     = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 25);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 25;
$search = trim((string)($_GET['search'] ?? ''));
$status = trim((string)($_GET['status'] ?? 'all'));

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    if (!userCanAccess('reports_export') && !userCanAccess('content_manage')) {
        http_response_code(403);
        exit('Export permission denied.');
    }
    $all = listNewsletterSubscribers(['search' => $search, 'status' => $status], 1, 200)['rows'];
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="acesd_newsletter_' . date('Ymd_His') . '.csv"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Email', 'Status', 'Consent Given', 'Source', 'Subscribed At', 'Unsubscribed At']);
    foreach ($all as $r) {
        fputcsv($out, [
            (int)$r['id'],
            sanitizeCsvCell((string)$r['email']),
            sanitizeCsvCell((string)$r['status']),
            (int)$r['consent_given'] === 1 ? 'Yes' : 'No',
            sanitizeCsvCell((string)$r['consent_source']),
            sanitizeCsvCell((string)($r['subscribed_at'] ?? '')),
            sanitizeCsvCell((string)($r['unsubscribed_at'] ?? '')),
        ]);
    }
    fclose($out);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        flashSet('nl_error', 'Security token expired. Please refresh and try again.');
        redirect('index.php');
    }
    $sid       = (int)($_POST['subscriber_id'] ?? 0);
    $newStatus = trim((string)($_POST['new_status'] ?? ''));
    if (toggleNewsletterSubscriberStatus($sid, $newStatus)) {
        flashSet('nl_success', 'Subscriber status updated.');
    } else {
        flashSet('nl_error', 'Unable to update subscriber status.');
    }
    redirect('index.php?search=' . urlencode($search) . '&status=' . urlencode($status) . '&page=' . $page);
}

$list       = listNewsletterSubscribers(['search' => $search, 'status' => $status], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$nlStats = getPdo()->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN `status` = 'subscribed' THEN 1 ELSE 0 END) AS active_cnt,
        SUM(CASE WHEN `status` = 'unsubscribed' THEN 1 ELSE 0 END) AS unsub_cnt
    FROM `newsletter_subscribers`
")->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'active_cnt' => 0, 'unsub_cnt' => 0];

$nlKpiCards = [
    ['kpi_key' => 'all', 'label' => 'Total Subscribers', 'value' => (int)($nlStats['total'] ?? 0), 'sub' => 'Mailing list records', 'icon' => 'fa-solid fa-envelope-open-text', 'icon_class' => 'icon-navy', 'tone' => 'navy', 'selected' => ($status === 'all'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'all'],
    ['kpi_key' => 'subscribed', 'label' => 'Active Subscribers', 'value' => (int)($nlStats['active_cnt'] ?? 0), 'sub' => 'Subscribed & opted in', 'icon' => 'fa-solid fa-circle-check', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => ($status === 'subscribed'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'subscribed'],
    ['kpi_key' => 'unsubscribed', 'label' => 'Unsubscribed', 'value' => (int)($nlStats['unsub_cnt'] ?? 0), 'sub' => 'Opted out', 'icon' => 'fa-solid fa-user-slash', 'icon_class' => 'icon-rose', 'tone' => 'rose', 'selected' => ($status === 'unsubscribed'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'unsubscribed'],
];

$nlMvPills = [
    ['label' => 'All', 'count' => (int)($nlStats['total'] ?? 0), 'active' => ($status === 'all'), 'filter_key' => 'status', 'filter_val' => 'all'],
    ['label' => 'Subscribed', 'count' => (int)($nlStats['active_cnt'] ?? 0), 'active' => ($status === 'subscribed'), 'filter_key' => 'status', 'filter_val' => 'subscribed'],
    ['label' => 'Unsubscribed', 'count' => (int)($nlStats['unsub_cnt'] ?? 0), 'active' => ($status === 'unsubscribed'), 'filter_key' => 'status', 'filter_val' => 'unsubscribed'],
];

$activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== 'all' ? 1 : 0);
$nlQueryParams = ['search' => $search, 'status' => $status, 'limit' => $limit];

$flashSuccess = flashGet('nl_success');
$flashError   = flashGet('nl_error');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Newsletter Subscribers — Admin Console</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(adminUrl('newsletter/index.php')) ?>"
         data-reset-url="<?= e(adminUrl('newsletter/index.php')) ?>"
         data-default-status="all"
         data-default-limit="25">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $exportUrl = '?search=' . urlencode($search) . '&status=' . urlencode($status) . '&export=csv';
    echo renderListingMobileHeader([
        'title'               => 'Newsletter Subscribers',
        'back_url'            => adminUrl('index.php'),
        'action_html'         => '<a href="' . e($exportUrl) . '" class="mv-add-btn"><i class="fa-solid fa-file-csv"></i><span>CSV</span></a>',
        'form_action'         => 'index.php',
        'search'              => $search,
        'search_placeholder'  => 'Search subscriber email…',
        'active_filter_count' => $activeFilterCount,
        'pills'               => $nlMvPills,
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Newsletter Subscribers',
        'description' => 'Manage mailing list consent, subscription statuses, and formula-safe CSV exports.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Website Content'],
            ['label' => 'Newsletter Subscribers'],
        ],
        'actions'     => '<a href="' . e($exportUrl) . '" class="btn btn-primary"><i class="fas fa-file-csv"></i><span>Export Formula-Safe CSV</span></a>',
    ]) ?>

    <?php if ($flashSuccess): ?>
        <div class="alert alert-success alert-dismissible rounded-2xl mb-3" role="alert">
            <i class="fas fa-check-circle mr-1"></i> <?= e($flashSuccess) ?>
            <button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert alert-danger alert-dismissible rounded-2xl mb-3" role="alert">
            <i class="fas fa-exclamation-circle mr-1"></i> <?= e($flashError) ?>
            <button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($nlKpiCards, 'listingKpiGrid', 'booking-kpi-grid--3') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="index.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search by email address…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="status" class="fbc-select" title="Subscription Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
            <option value="subscribed" <?= $status === 'subscribed' ? 'selected' : '' ?>>Subscribed</option>
            <option value="unsubscribed" <?= $status === 'unsubscribed' ? 'selected' : '' ?>>Unsubscribed</option>
        </select>

        <select name="limit" class="fbc-select fbc-select--limit" data-default="25" title="Records per page">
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
        <?= renderListingSectionHeader('Subscribers Directory', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Newsletter Subscribers Found',
                'No subscriber records match your current search or filter criteria.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-envelope-open-text'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <th>Email</th>
                            <th>Status</th>
                            <th class="col-priority-2">Consent</th>
                            <th class="col-priority-3">Source</th>
                            <th class="col-priority-3">Subscribed At</th>
                            <th class="table-col-actions text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $idx => $row):
                            $srNo = (($page - 1) * $limit) + $idx + 1;
                        ?>
                            <tr>
                                <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                                <td class="tbl-primary-text" title="<?= e((string)$row['email']) ?>"><?= e((string)$row['email']) ?></td>
                                <td>
                                    <span class="cust-toggle-pill <?= $row['status'] === 'subscribed' ? 'is-active' : 'is-muted' ?>">
                                        <?= ucfirst((string)$row['status']) ?>
                                    </span>
                                </td>
                                <td class="col-priority-2 text-xs font-medium"><?= (int)$row['consent_given'] === 1 ? 'Confirmed' : 'No' ?></td>
                                <td class="col-priority-3 text-xs text-slate-500" title="<?= e((string)$row['consent_source']) ?>"><?= e((string)($row['consent_source'] ?: 'Website')) ?></td>
                                <td class="col-priority-3 text-xs text-slate-600"><?= e((string)($row['subscribed_at'] ?: $row['created_at'])) ?></td>
                                <td class="table-col-actions text-right">
                                    <?php ob_start(); ?>
                                    <form method="POST">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="subscriber_id" value="<?= (int)$row['id'] ?>" />
                                        <input type="hidden" name="new_status" value="<?= $row['status'] === 'subscribed' ? 'unsubscribed' : 'subscribed' ?>" />
                                        <button type="submit" class="action-dropdown-item <?= $row['status'] === 'subscribed' ? 'danger' : 'success' ?>">
                                            <i class="fas <?= $row['status'] === 'subscribed' ? 'fa-user-slash' : 'fa-user-check' ?>"></i>
                                            <span><?= $row['status'] === 'subscribed' ? 'Unsubscribe' : 'Resubscribe' ?></span>
                                        </button>
                                    </form>
                                    <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                                </td>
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
                                    <div class="mv-card-title truncate"><?= e((string)$row['email']) ?></div>
                                </div>
                                <div class="mv-card-sub"><?= e((string)($row['consent_source'] ?: 'Website')) ?> &bull; <?= e((string)($row['subscribed_at'] ?: $row['created_at'])) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $row['status'] === 'subscribed' ? 'is-active' : 'is-muted' ?>">
                                <?= ucfirst((string)$row['status']) ?>
                            </span>
                        </div>
                        <div class="mv-card-actions justify-end">
                            <?php ob_start(); ?>
                            <form method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="subscriber_id" value="<?= (int)$row['id'] ?>" />
                                <input type="hidden" name="new_status" value="<?= $row['status'] === 'subscribed' ? 'unsubscribed' : 'subscribed' ?>" />
                                <button type="submit" class="action-dropdown-item <?= $row['status'] === 'subscribed' ? 'danger' : 'success' ?>">
                                    <i class="fas <?= $row['status'] === 'subscribed' ? 'fa-user-slash' : 'fa-user-check' ?>"></i>
                                    <span><?= $row['status'] === 'subscribed' ? 'Unsubscribe' : 'Resubscribe' ?></span>
                                </button>
                            </form>
                            <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('index.php', $nlQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'subscriber(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
