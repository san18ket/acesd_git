<?php
declare(strict_types=1);

$requiredPermission = 'certificate_requests_manage';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/_request_row.php';

$adminId = (int)($_SESSION['admin_id'] ?? 0);

// Preserve current filter query string on non-AJAX POST fallback
$currentQuery = $_GET;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('cert_req_err', 'Security token invalid or expired.');
    } else {
        $reqId  = (int)($_POST['request_id'] ?? 0);
        $action = (string)($_POST['action'] ?? '');
        if ($reqId > 0 && in_array($action, ['correction_required', 'reject', 'authorize_and_issue', 'issue'], true)) {
            $res = reviewCertificateRequest($reqId, $action, $adminId, $_POST);
            flashSet(!empty($res['success']) ? 'cert_req_ok' : 'cert_req_err', (string)($res['message'] ?? 'Updated.'));
        }
    }
    $redir = 'requests.php' . (!empty($currentQuery) ? '?' . http_build_query($currentQuery) : '');
    header('Location: ' . $redir);
    exit;
}

$page          = max(1, (int)($_GET['page'] ?? 1));
$limitRaw      = (int)($_GET['limit'] ?? $_GET['per_page'] ?? 20);
$limit         = in_array($limitRaw, [5, 10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$status        = trim((string)($_GET['status'] ?? 'all'));
$filter        = trim((string)($_GET['filter'] ?? ''));
$centreId      = (int)($_GET['centre_id'] ?? 0);
$centreCode    = trim((string)($_GET['centre_code'] ?? ''));
$courseId      = (int)($_GET['course_id'] ?? 0);
$paymentStatus = trim((string)($_GET['payment_status'] ?? 'all'));
$search        = trim((string)($_GET['search'] ?? ''));
$dateFrom      = trim((string)($_GET['date_from'] ?? ''));
$dateTo        = trim((string)($_GET['date_to'] ?? ''));

if ($status === 'issued') {
    $redirQ = array_filter([
        'search'    => $search !== '' ? $search : null,
        'course_id' => $courseId > 0 ? $courseId : null,
    ], static fn($v) => $v !== null);
    header('Location: index.php' . (!empty($redirQ) ? '?' . http_build_query($redirQ) : ''));
    exit;
}

if (($filter === 'ready_to_issue' || $filter === 'ready_for_approval') && $status === 'all') {
    $status = 'ready_to_issue';
} elseif ($filter === 'payment_pending' && $status === 'all') {
    $status = 'payment_pending';
}

$filters = [
    'exclude_issued'  => true,
    'status'          => $status,
    'payment_pending' => ($filter === 'payment_pending' || $status === 'payment_pending'),
    'ready_only'      => in_array($status, ['ready_to_issue', 'ready_for_approval'], true) || in_array($filter, ['ready_to_issue', 'ready_for_approval'], true),
    'centre_id'       => $centreId,
    'centre_code'     => $centreCode,
    'course_id'       => $courseId,
    'payment_status'  => $paymentStatus,
    'search'          => $search,
    'date_from'       => $dateFrom,
    'date_to'         => $dateTo,
];

$stats      = getCertificateRequestStats(null);
$list       = listCertificateRequests($filters, $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$centresList = getPdo()->query("SELECT `id`, `centre_name`, `centre_code` FROM `centres` WHERE `centre_type` = 'authorised_centre' ORDER BY `centre_name` ASC")->fetchAll();
$coursesList = getPdo()->query("SELECT `id`, COALESCE(NULLIF(`title`, ''), `name`) AS `title`, `course_code` FROM `courses` ORDER BY `title` ASC")->fetchAll();

$flashOk  = flashGet('cert_req_ok');
$flashErr = flashGet('cert_req_err');
$csrf     = ensureCsrfToken();

$activeCard = 'all';
if ($filter === 'payment_pending' || $status === 'payment_pending') {
    $activeCard = 'payment_pending';
} elseif (in_array($status, ['ready_to_issue', 'ready_for_approval'], true) || in_array($filter, ['ready_to_issue', 'ready_for_approval'], true)) {
    $activeCard = 'ready_to_issue';
} elseif ($status === 'issued') {
    $activeCard = 'issued';
}

$kpiCards = [
    [
        'kpi_key' => 'open_total', 'label' => 'Total Requests', 'value' => number_format((int)($stats['open_total'] ?? 0)),
        'icon' => 'fas fa-inbox', 'icon_class' => 'icon-navy', 'tone' => 'navy',
        'selected' => $activeCard === 'all', 'filter_key' => 'status', 'filter_val' => 'all',
        'secondary_key' => 'filter', 'secondary_val' => '', 'href' => 'requests.php',
    ],
    [
        'kpi_key' => 'payment_pending', 'label' => 'Payment Pending', 'value' => number_format((int)($stats['payment_pending'] ?? 0)),
        'icon' => 'fas fa-hourglass-half', 'icon_class' => 'icon-rose', 'tone' => 'rose',
        'selected' => $activeCard === 'payment_pending', 'filter_key' => 'status', 'filter_val' => 'payment_pending',
        'secondary_key' => 'filter', 'secondary_val' => 'payment_pending', 'href' => 'requests.php?filter=payment_pending',
    ],
    [
        'kpi_key' => 'ready_to_issue', 'label' => 'Ready to Issue', 'value' => number_format((int)($stats['ready_to_issue'] ?? 0)),
        'icon' => 'fas fa-award', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'pulse' => ((int)($stats['ready_to_issue'] ?? 0) > 0),
        'selected' => $activeCard === 'ready_to_issue', 'filter_key' => 'status', 'filter_val' => 'ready_to_issue',
        'secondary_key' => 'filter', 'secondary_val' => '', 'href' => 'requests.php?status=ready_to_issue',
    ],
    [
        'kpi_key' => 'issued', 'label' => 'Issued Certificates', 'value' => number_format((int)($stats['issued'] ?? 0)),
        'icon' => 'fas fa-certificate', 'icon_class' => 'icon-sky', 'tone' => 'sky',
        'selected' => false, 'href' => 'index.php', 'title' => 'Open Issued Certificates listing',
    ],
];

$hasActiveFilters = ($search !== '' || $activeCard !== 'all' || ($status !== 'all' && $status !== '') || $centreId > 0 || $centreCode !== '' || $courseId > 0 || $paymentStatus !== 'all' || $dateFrom !== '' || $dateTo !== '');
$activeFilterCnt  = ($centreId > 0 ? 1 : 0) + ($centreCode !== '' ? 1 : 0) + ($courseId > 0 ? 1 : 0) + ($paymentStatus !== 'all' ? 1 : 0) + ($dateFrom !== '' ? 1 : 0) + ($dateTo !== '' ? 1 : 0);

$paginationBase = array_filter([
    'status'         => $status !== 'all' ? $status : null,
    'filter'         => $filter !== '' ? $filter : null,
    'centre_id'      => $centreId > 0 ? $centreId : null,
    'centre_code'    => $centreCode !== '' ? $centreCode : null,
    'course_id'      => $courseId > 0 ? $courseId : null,
    'payment_status' => $paymentStatus !== 'all' ? $paymentStatus : null,
    'search'         => $search !== '' ? $search : null,
    'date_from'      => $dateFrom !== '' ? $dateFrom : null,
    'date_to'        => $dateTo !== '' ? $dateTo : null,
    'limit'          => $limit !== 20 ? $limit : null,
], static fn($v) => $v !== null);
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Certificate Requests — ACESD Admin</title>
    <style>
        .creq-kpi-card { transition: all .18s ease; border: 2px solid transparent; }
        .creq-kpi-card:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(0,45,84,.08); }
        .creq-kpi-active { background: #f8fbff !important; box-shadow: 0 6px 18px rgba(0,45,84,.10); }
        .creq-dots-btn::after { display: none !important; }
        #creqActionPortal {
            position: fixed;
            z-index: 99999;
            min-width: 220px;
            max-width: min(260px, calc(100vw - 16px));
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 6px;
            box-shadow: 0 14px 38px rgba(0, 45, 84, .18), 0 4px 12px rgba(2, 132, 199, .08);
            display: none;
        }
        #creqActionPortal.show { display: block; }
        #creqActionPortalList { list-style: none; margin: 0; padding: 0; }
        #creqActionPortalList .dropdown-item {
            display: flex;
            align-items: center;
            width: 100%;
            text-align: left;
            background: transparent;
            border: none;
            border-radius: 8px;
            padding: 8px 10px;
            font-size: 0.78rem;
            font-weight: 600;
            color: #1e293b;
            cursor: pointer;
            transition: background .15s;
        }
        #creqActionPortalList .dropdown-item:hover { background: #f1f5f9; }
        #creqActionPortalList .dropdown-item.text-danger { color: #dc2626; }
        #creqActionPortalList .dropdown-item.text-danger:hover { background: #fef2f2; }
        #creqActionPortalList .dropdown-divider { margin: 5px 0; border-top: 1px solid #e2e8f0; }
        .creq-kv-row { display: flex; justify-content: space-between; gap: 12px; padding: 6px 0; border-bottom: 1px dashed #e2e8f0; font-size: 0.82rem; }
        .creq-kv-row:last-child { border-bottom: 0; }
        .creq-modal-tabs { display: flex; flex-wrap: wrap; gap: 6px; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px; margin-bottom: 14px; }
        .creq-modal-tab { border: 1px solid #e2e8f0; background: #f8fafc; color: #475569; border-radius: 10px; padding: 7px 14px; font-weight: 600; font-size: 0.78rem; cursor: pointer; transition: all .15s; }
        .creq-modal-tab.active { background: #002d54; border-color: #002d54; color: #fff; }
        .creq-tab-pane { display: none; }
        .creq-tab-pane.active { display: block; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view" data-listing-ajax="true" data-base-url="requests.php" data-reset-url="requests.php" data-default-status="all" data-default-limit="20">
        <?= renderListingPageHeader([
            'title'       => 'Certificate Requests',
            'description' => 'Verify certification payments and issue official ACESD certificates directly.',
            'badge'       => 'Direct Issuance',
            'icon'        => 'fas fa-award',
            'breadcrumbs' => [
                ['label' => 'Dashboard', 'url' => adminUrl('index.php')],
                ['label' => 'Certificates', 'url' => adminUrl('certificates/index.php')],
                ['label' => 'Certificate Requests', 'url' => ''],
            ],
            'actions' => '<a href="fees.php" class="btn btn-outline"><i class="fas fa-rupee-sign"></i><span>Certification Fees</span></a>'
                       . '<a href="../institute-payments/index.php?status=pending" class="btn btn-outline"><i class="fas fa-receipt"></i><span>Institute Payments</span></a>'
                       . '<a href="index.php" class="btn btn-primary"><i class="fas fa-certificate"></i><span>Issued Certificates</span></a>',
        ]) ?>

        <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><i class="fas fa-check-circle mr-1"></i> <?= e($flashOk) ?></div><?php endif; ?>
        <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><i class="fas fa-exclamation-triangle mr-1"></i> <?= e($flashErr) ?></div><?php endif; ?>
        <div id="creqAjaxAlert" class="hidden rounded-2xl mb-3" role="alert"></div>

        <!-- 4 Interactive Top KPI Summary Cards -->
        <?= renderListingKpiGrid($kpiCards, 'listingKpiGrid') ?>

        <!-- Compact Desktop Filter Bar + Collapsible Secondary Advanced Filters -->
        <form method="GET" action="requests.php" class="filter-bar-compact" id="listingFilterForm">
            <input type="hidden" name="filter" value="<?= e($filter) ?>" data-clearable="1" />
            <div class="fbc-search">
                <i class="fa-solid fa-magnifying-glass fbc-search-icon" id="fbcSearchIcon"></i>
                <input type="text" name="search" id="searchInput" value="<?= e($search) ?>" placeholder="Search req ID, student, course..." autocomplete="off" />
                <button type="button" class="fbc-search-clear" id="searchClearBtn" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search"><i class="fas fa-times"></i></button>
            </div>

            <select name="status" id="statusInput" title="Request Status / Eligibility">
                <option value="all" <?= $status === 'all' && $filter === '' ? 'selected' : '' ?>>All Statuses</option>
                <option value="payment_pending" <?= $status === 'payment_pending' || $filter === 'payment_pending' ? 'selected' : '' ?>>Payment Pending</option>
                <option value="ready_to_issue" <?= in_array($status, ['ready_to_issue', 'ready_for_approval'], true) ? 'selected' : '' ?>>Ready to Issue</option>
                <option value="correction_required" <?= $status === 'correction_required' ? 'selected' : '' ?>>Correction Required</option>
                <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option>
            </select>

            <select name="payment_status" id="paymentStatusInput" title="Payment Status">
                <option value="all" <?= $paymentStatus === 'all' ? 'selected' : '' ?>>All Payments</option>
                <option value="unpaid" <?= $paymentStatus === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
                <option value="payment_submitted" <?= $paymentStatus === 'payment_submitted' ? 'selected' : '' ?>>Unverified</option>
                <option value="partially_paid" <?= $paymentStatus === 'partially_paid' ? 'selected' : '' ?>>Partial</option>
                <option value="verified_paid" <?= $paymentStatus === 'verified_paid' ? 'selected' : '' ?>>Paid</option>
                <option value="fee_waived" <?= $paymentStatus === 'fee_waived' ? 'selected' : '' ?>>Waived</option>
                <option value="rejected_payment" <?= $paymentStatus === 'rejected_payment' ? 'selected' : '' ?>>Rejected</option>
            </select>

            <select name="limit" id="perPageInput" title="Records per page">
                <?= renderListingPerPageOptions($limit, [10, 15, 20, 25, 50, 100]) ?>
            </select>

            <div class="fbc-actions">
                <button type="button" class="fbc-btn fbc-adv-toggle" id="advFilterToggleBtn" aria-expanded="false" aria-controls="advFilterPanel" title="Toggle Advanced Filters">
                    <i class="fas fa-sliders-h"></i> <span>Filters</span>
                </button>
                <button type="button" class="fbc-btn" id="refreshBtn" title="Refresh"><i class="fas fa-rotate-right"></i></button>
            </div>

            <div class="fbc-actions-end" id="fbcClearWrapper">
                <?php if ($hasActiveFilters): ?>
                    <button type="button" class="fbc-btn fbc-btn-clear" id="filterClearBtn" title="Clear Filters">
                        <i class="fas fa-times"></i> <span>Clear</span>
                    </button>
                <?php endif; ?>
            </div>

            <div class="fbc-adv-panel" id="advFilterPanel">
                <select name="centre_id" id="centreIdInput" title="Authorised Institute">
                    <option value="0">All Institutes</option>
                    <?php foreach ($centresList as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>" <?= $centreId === (int)$cl['id'] ? 'selected' : '' ?>>
                        <?= e($cl['centre_name']) ?> (<?= e($cl['centre_code'] ?? '') ?>)
                    </option>
                    <?php endforeach; ?>
                </select>

                <input type="text" name="centre_code" class="fbc-text-input font-mono" value="<?= e($centreCode) ?>" placeholder="Centre Code" title="Centre Code" />

                <select name="course_id" id="courseIdInput" title="Course">
                    <option value="0">All Courses</option>
                    <?php foreach ($coursesList as $co): ?>
                    <option value="<?= (int)$co['id'] ?>" <?= $courseId === (int)$co['id'] ? 'selected' : '' ?>><?= e($co['title']) ?></option>
                    <?php endforeach; ?>
                </select>

                <input type="date" name="date_from" class="fbc-date-input" value="<?= e($dateFrom) ?>" title="From Date" />
                <input type="date" name="date_to" class="fbc-date-input" value="<?= e($dateTo) ?>" title="To Date" />
            </div>
        </form>

        <!-- Mobile App Header, Search, Collapsible Filter Drawer & Status Pills -->
        <?php
        ob_start();
        ?>
        <div class="mv-filter-row">
            <label for="mvCentreSelect">Institute</label>
            <select name="centre_id" id="mvCentreSelect">
                <option value="0">All Institutes</option>
                <?php foreach ($centresList as $cl): ?>
                <option value="<?= (int)$cl['id'] ?>" <?= $centreId === (int)$cl['id'] ? 'selected' : '' ?>><?= e($cl['centre_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="mv-filter-row">
            <label for="mvCourseSelect">Course</label>
            <select name="course_id" id="mvCourseSelect">
                <option value="0">All Courses</option>
                <?php foreach ($coursesList as $co): ?>
                <option value="<?= (int)$co['id'] ?>" <?= $courseId === (int)$co['id'] ? 'selected' : '' ?>><?= e($co['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="mv-filter-row">
            <label for="mvPayStatusSelect">Payment Status</label>
            <select name="payment_status" id="mvPayStatusSelect">
                <option value="all" <?= $paymentStatus === 'all' ? 'selected' : '' ?>>All Payment Statuses</option>
                <option value="unpaid" <?= $paymentStatus === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
                <option value="payment_submitted" <?= $paymentStatus === 'payment_submitted' ? 'selected' : '' ?>>Payment Submitted</option>
                <option value="partially_paid" <?= $paymentStatus === 'partially_paid' ? 'selected' : '' ?>>Partially Paid</option>
                <option value="verified_paid" <?= $paymentStatus === 'verified_paid' ? 'selected' : '' ?>>Fully Paid &amp; Verified</option>
                <option value="fee_waived" <?= $paymentStatus === 'fee_waived' ? 'selected' : '' ?>>Fee Waived</option>
                <option value="rejected_payment" <?= $paymentStatus === 'rejected_payment' ? 'selected' : '' ?>>Payment Rejected</option>
            </select>
        </div>
        <div class="mv-filter-row">
            <label for="mvPerPageSelect">Records Per Page</label>
            <select name="limit" id="mvPerPageSelect">
                <?= renderListingPerPageOptions($limit, [10, 15, 20, 25, 50, 100]) ?>
            </select>
        </div>
        <div class="flex gap-2 justify-end mt-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="mvFilterClearBtn">Reset</button>
        </div>
        <?php
        $mvFilterHtml = (string)ob_get_clean();

        $mvPills = [
            ['label' => 'All', 'count' => (int)($stats['open_total'] ?? 0), 'active' => $activeCard === 'all', 'filter_key' => 'status', 'filter_val' => 'all', 'secondary_key' => 'filter', 'secondary_val' => '', 'href' => 'requests.php'],
            ['label' => 'Pay Pending', 'count' => (int)($stats['payment_pending'] ?? 0), 'active' => $activeCard === 'payment_pending', 'filter_key' => 'status', 'filter_val' => 'payment_pending', 'secondary_key' => 'filter', 'secondary_val' => 'payment_pending', 'href' => 'requests.php?filter=payment_pending'],
            ['label' => 'Ready to Issue', 'count' => (int)($stats['ready_to_issue'] ?? 0), 'active' => $activeCard === 'ready_to_issue', 'filter_key' => 'status', 'filter_val' => 'ready_to_issue', 'secondary_key' => 'filter', 'secondary_val' => '', 'href' => 'requests.php?status=ready_to_issue'],
            ['label' => 'Issued', 'count' => (int)($stats['issued'] ?? 0), 'active' => false, 'href' => 'index.php'],
        ];
        echo renderListingMobileHeader([
            'title'               => 'Certificate Requests',
            'back_url'            => adminUrl('index.php'),
            'action_html'         => '<a href="../institute-payments/index.php?status=pending" class="mv-add-btn"><i class="fas fa-receipt"></i><span>Verify Pay</span></a>',
            'form_action'         => 'requests.php',
            'search'              => $search,
            'search_placeholder'  => 'Search req no., student, ID, course...',
            'filter_panel_html'   => $mvFilterHtml,
            'active_filter_count' => $activeFilterCnt,
            'pills'               => $mvPills,
        ]);
        ?>

        <!-- Requests Section: Modern Desktop Table + Mobile Touch Cards -->
        <section class="recent-bookings-section" id="listingSection">
            <?= renderListingSectionHeader('Certificate Request Queue', (int)$total) ?>

            <div class="modern-table-container">
                <table class="modern-table" id="creqTable">
                    <thead>
                        <tr>
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <th class="col-priority-1">Student</th>
                            <th class="col-priority-2" data-column-priority="secondary">Institute</th>
                            <th class="col-priority-3 col-optional" data-column-priority="optional">Course</th>
                            <th class="col-priority-1">Payment</th>
                            <th class="col-priority-1">Status</th>
                            <th class="col-priority-1 table-col-actions text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="creqTableBody">
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="7">
                                    <?= renderListingEmptyState(
                                        $hasActiveFilters ? 'No certificate requests match these filters' : 'No certificate requests submitted yet',
                                        $hasActiveFilters ? 'Try clearing or adjusting your active search and filter selections.' : 'Institute certificate requests will appear here once submitted.',
                                        $hasActiveFilters ? '<a href="requests.php" class="btn btn-sm btn-outline-primary">Clear Filters</a>' : '',
                                        'fas fa-inbox'
                                    ) ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $idx => $r): ?>
                                <?= renderCertRequestDesktopRow($r, (($page - 1) * $limit) + $idx + 1) ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="cards-grid" id="creqMobileCards">
                <?php if (empty($rows)): ?>
                    <?= renderListingEmptyState(
                        $hasActiveFilters ? 'No certificate requests match these filters' : 'No certificate requests submitted yet',
                        $hasActiveFilters ? 'Try clearing or adjusting your active search and filter selections.' : 'Institute certificate requests will appear here once submitted.',
                        $hasActiveFilters ? '<a href="requests.php" class="btn btn-sm btn-outline-primary">Clear Filters</a>' : '',
                        'fas fa-inbox'
                    ) ?>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <?= renderCertRequestMobileCard($r) ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <?= renderListingPagination('requests.php', $paginationBase, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'request(s)') ?>
    </div>

    <!-- 1. Verify Payment Confirmation Modal -->
    <div class="modal fade" id="verifyPayModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="verifyPayForm" method="POST" data-no-loading-guard="1" class="modal-content rounded-4 border-0 shadow-lg">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="verify_payment" />
                <input type="hidden" name="request_id" id="vpayReqId" />
                <input type="hidden" name="payment_id" id="vpayPayId" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-slate-900">
                        <i class="fas fa-receipt text-sky-600 mr-2"></i>Verify Payment (<span class="font-mono text-sky-700" id="vpayReqNo"></span>)
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-3 text-xs">
                    <div id="vpayLoadingBox" class="py-4 text-center text-slate-500">Loading submitted payment details...</div>
                    <div id="vpayContentBox" class="hidden space-y-3">
                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
                            <div class="creq-kv-row"><span class="text-slate-500">Student</span><strong id="vpayStu"></strong></div>
                            <div class="creq-kv-row"><span class="text-slate-500">Institute</span><strong id="vpayInst"></strong></div>
                            <div class="creq-kv-row"><span class="text-slate-500">Payment Reference</span><strong class="font-mono text-slate-900" id="vpayPayNo"></strong></div>
                            <div class="creq-kv-row"><span class="text-slate-500">Method / Txn Ref</span><strong class="font-mono" id="vpayMethodRef"></strong></div>
                            <div class="creq-kv-row"><span class="text-slate-500">Payment Date</span><strong id="vpayDate"></strong></div>
                            <div class="creq-kv-row"><span class="text-slate-500">Allocated Amount</span><strong class="font-mono text-emerald-700 text-sm" id="vpayAmount"></strong></div>
                            <div class="creq-kv-row" id="vpayProofRow"><span class="text-slate-500">Payment Proof</span><a href="#" target="_blank" id="vpayProofLink" class="text-sky-700 font-semibold underline"><i class="fas fa-paperclip mr-1"></i>View Uploaded Proof</a></div>
                        </div>
                        <div>
                            <label class="form-label font-semibold text-slate-700 mb-1">Verification Note (Optional)</label>
                            <input type="text" name="remarks" id="vpayRemarks" maxlength="500" class="form-control form-control-sm" placeholder="Optional verification remarks..." />
                        </div>
                        <div class="p-2.5 rounded-xl bg-sky-50 border border-sky-200 text-sky-900">
                            <i class="fas fa-info-circle mr-1"></i>
                            After verifying this payment, the request will immediately become <strong>Ready to Issue</strong>.
                        </div>
                    </div>
                    <div id="vpayModalErr" class="hidden alert alert-danger mb-0 py-2 text-xs"></div>
                </div>
                <div class="modal-footer border-top justify-between">
                    <a href="../institute-payments/index.php?status=pending" id="vpayManageLink" class="btn btn-sm btn-outline-secondary"><i class="fas fa-external-link-alt mr-1"></i> Open Payments Console</a>
                    <div class="flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" id="vpayConfirmBtn" class="btn btn-sm btn-success font-semibold px-3">
                            <i class="fas fa-check-circle mr-1"></i> Verify Payment
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- 2. Special Certificate Authorization (Two-Step Modal: Authorize & Issue) -->
    <div class="modal fade" id="authorizeIssueModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="authorizeIssueForm" method="POST" data-no-loading-guard="1" class="modal-content rounded-4 border-0 shadow-lg">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="authorize_and_issue" />
                <input type="hidden" name="request_id" id="authIssueReqId" />
                <input type="hidden" name="confirm_token" id="authIssueConfirmToken" value="" />
                <input type="hidden" name="confirm_step2" id="authIssueConfirmStep2" value="0" />
                <div class="modal-header border-bottom">
                    <div>
                        <h5 class="modal-title font-bold text-slate-900 mb-0">
                            <i class="fas fa-shield-halved text-purple-600 mr-2"></i>Special Certificate Authorization
                        </h5>
                        <div class="text-[11px] text-slate-500 mt-0.5" id="authIssueStepSubtitle">Step 1 of 2 — Fee Breakdown &amp; Authorization Reason</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-3 text-xs">
                    <!-- Step 1 -->
                    <div id="authIssueStep1" class="space-y-3">
                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
                            <div class="creq-kv-row"><span class="text-slate-500">Request / Student</span><strong id="authIssueStu"></strong></div>
                            <div class="creq-kv-row"><span class="text-slate-500">Course</span><strong id="authIssueCourse"></strong></div>
                            <div class="creq-kv-row"><span class="text-slate-500">Total Certification Charge</span><strong class="font-mono" id="authIssueTotalFee"></strong></div>
                            <div class="creq-kv-row"><span class="text-slate-500">Verified Payment Received</span><strong class="font-mono text-emerald-700" id="authIssueVerifiedPaid"></strong></div>
                            <div class="creq-kv-row"><span class="text-slate-500">Outstanding Amount to Waive</span><strong class="font-mono text-purple-700 text-sm" id="authIssueOutst"></strong></div>
                        </div>

                        <div>
                            <label class="form-label font-semibold text-slate-700 mb-1">Authorization Category (Optional Preset)</label>
                            <select id="authIssuePresetSelect" class="form-select form-select-sm mb-2">
                                <option value="">-- Select preset or enter custom reason below --</option>
                                <option value="Scholarship">Scholarship</option>
                                <option value="Complimentary Certification">Complimentary Certification</option>
                                <option value="Special Institute Agreement">Special Institute Agreement</option>
                                <option value="Promotional Certification">Promotional Certification</option>
                                <option value="Other Authorized Reason">Other Authorized Reason</option>
                            </select>
                            <label class="form-label font-semibold text-slate-700 mb-1">Authorization Reason <span class="text-rose-600">*</span></label>
                            <textarea name="reason" id="authIssueReasonInput" rows="2" required minlength="3" maxlength="255" class="form-control form-control-sm" placeholder="Enter mandatory authorization reason..."></textarea>
                        </div>
                    </div>

                    <!-- Step 2 -->
                    <div id="authIssueStep2" class="hidden space-y-3">
                        <div class="rounded-xl bg-purple-50 border border-purple-200 p-3 space-y-2">
                            <div class="creq-kv-row"><span class="text-purple-800">Waiver / Authorization Reason</span><strong class="text-purple-950" id="authIssueConfirmReason"></strong></div>
                            <div class="creq-kv-row"><span class="text-purple-800">Exact Amount to be Waived</span><strong class="font-mono text-purple-900 text-sm" id="authIssueConfirmWaive"></strong></div>
                            <div class="creq-kv-row"><span class="text-purple-800">Actual Revenue Recorded</span><strong class="font-mono text-emerald-700" id="authIssueConfirmRevenue"></strong></div>
                        </div>
                        <label class="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-950 cursor-pointer">
                            <input type="checkbox" id="authIssueConfirmCheck" class="mt-0.5" />
                            <span>I confirm special authorization to waive the remaining balance above and immediately issue the official physical certificate.</span>
                        </label>
                    </div>

                    <div id="authIssueModalErr" class="hidden alert alert-danger mb-0 py-2 text-xs"></div>
                </div>
                <div class="modal-footer border-top justify-between">
                    <button type="button" id="authIssueBackBtn" class="btn btn-sm btn-outline-secondary hidden">&larr; Back</button>
                    <div class="flex gap-2 ms-auto">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" id="authIssueNextBtn" class="btn btn-sm btn-primary font-semibold px-3" style="background:#6d28d9;border-color:#6d28d9;">
                            Review Confirmation &rarr;
                        </button>
                        <button type="submit" id="authIssueSubmitBtn" class="btn btn-sm btn-success font-semibold px-3 hidden">
                            <i class="fas fa-award mr-1"></i> Authorize &amp; Issue Certificate
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- 3. Verify & Issue Official Certificate Modal -->
    <div class="modal fade" id="issueCertModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="issueCertForm" method="POST" data-no-loading-guard="1" class="modal-content rounded-4 border-0 shadow-lg">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="issue" />
                <input type="hidden" name="request_id" id="issueReqId" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-slate-900">
                        <i class="fas fa-award text-emerald-600 mr-2"></i>Verify &amp; Issue Certificate
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-3 text-xs">
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
                        <div class="creq-kv-row"><span class="text-slate-500">Request ID</span><strong class="font-mono" id="issueReqNo"></strong></div>
                        <div class="creq-kv-row"><span class="text-slate-500">Student</span><strong id="issueStu"></strong></div>
                        <div class="creq-kv-row"><span class="text-slate-500">Institute</span><strong id="issueInst"></strong></div>
                        <div class="creq-kv-row"><span class="text-slate-500">Course</span><strong id="issueCourse"></strong></div>
                        <div class="creq-kv-row"><span class="text-slate-500">Verified Payment</span><strong class="text-emerald-700" id="issuePay"></strong></div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <div>
                            <label class="form-label font-semibold text-slate-600 mb-1">Registration No.</label>
                            <input type="text" name="registration_no" id="issueRegNo" class="form-control form-control-sm font-mono" />
                        </div>
                        <div>
                            <label class="form-label font-semibold text-slate-600 mb-1">Enrollment No.</label>
                            <input type="text" name="enrollment_no" id="issueEnrollNo" class="form-control form-control-sm font-mono" />
                        </div>
                        <div>
                            <label class="form-label font-semibold text-slate-600 mb-1">Grade</label>
                            <input type="text" name="grade" id="issueGrade" class="form-control form-control-sm font-mono" maxlength="10" />
                        </div>
                    </div>
                    <div id="issueModalErr" class="hidden alert alert-danger mb-0 py-2 text-xs"></div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="issueConfirmBtn" class="btn btn-sm btn-success font-semibold px-3">
                        <i class="fas fa-award mr-1"></i> Verify &amp; Issue Certificate
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- 4. Correction Modal -->
    <div class="modal fade" id="correctionReqModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="correctionReqForm" method="POST" data-no-loading-guard="1" class="modal-content rounded-4 border-0 shadow-lg">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="correction_required" />
                <input type="hidden" name="request_id" id="corrReqId" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-slate-900">Request Corrections (<span id="corrReqNo"></span>)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-2 text-xs">
                    <label class="form-label font-semibold text-slate-700">Correction Instructions <span class="text-rose-600">*</span></label>
                    <textarea name="correction_notes" id="corrNotesInput" rows="3" required class="form-control form-control-sm" placeholder="Describe clearly what the institute must correct..."></textarea>
                    <div id="corrModalErr" class="hidden alert alert-danger mb-0 py-2 text-xs"></div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="corrConfirmBtn" class="btn btn-sm btn-warning font-semibold">Return for Correction</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 5. Reject Modal -->
    <div class="modal fade" id="rejectReqModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="rejectReqForm" method="POST" data-no-loading-guard="1" class="modal-content rounded-4 border-0 shadow-lg">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="reject" />
                <input type="hidden" name="request_id" id="rejReqId" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-slate-900">Reject Certificate Request (<span id="rejReqNo"></span>)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-2 text-xs">
                    <label class="form-label font-semibold text-slate-700">Rejection Reason <span class="text-rose-600">*</span></label>
                    <textarea name="reason" id="rejReasonInput" rows="3" required class="form-control form-control-sm" placeholder="Enter reason for rejecting this certificate request..."></textarea>
                    <div id="rejModalErr" class="hidden alert alert-danger mb-0 py-2 text-xs"></div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="rejConfirmBtn" class="btn btn-sm btn-danger font-semibold">Confirm Rejection</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 6. Request Details / Payment Details / Activity History Modal -->
    <div class="modal fade" id="detailsReqModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content rounded-4 border-0 shadow-lg">
                <div class="modal-header border-bottom">
                    <div>
                        <h5 class="modal-title font-bold text-slate-900">Certificate Request <span class="font-mono text-sky-700" id="detReqNo"></span></h5>
                        <div class="text-xs text-slate-500" id="detSubtitle"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-xs">
                    <div class="creq-modal-tabs" role="tablist">
                        <button type="button" class="creq-modal-tab active js-det-tab" id="detTabBtnOverview" data-pane="#detPaneOverview">Overview</button>
                        <button type="button" class="creq-modal-tab js-det-tab" id="detTabBtnPayments" data-pane="#detPanePayments">Payment Details</button>
                        <button type="button" class="creq-modal-tab js-det-tab" id="detTabBtnActivity" data-pane="#detPaneActivity">Activity History</button>
                    </div>
                    <div>
                        <div class="creq-tab-pane active" id="detPaneOverview"><div id="detOverviewBody" class="py-4 text-center text-slate-500">Loading...</div></div>
                        <div class="creq-tab-pane" id="detPanePayments"><div id="detPaymentsBody" class="py-4 text-center text-slate-500">Loading...</div></div>
                        <div class="creq-tab-pane" id="detPaneActivity"><div id="detActivityBody" class="py-4 text-center text-slate-500">Loading...</div></div>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Floating Secondary Action Portal (mounted to document.body outside glass-card/table-responsive overflow) -->
    <div id="creqActionPortal" role="menu" aria-hidden="true">
        <ul id="creqActionPortalList"></ul>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    (() => {
        const CSRF_TOKEN = <?= json_encode($csrf) ?>;
        const ACTION_URL = 'request_actions.php';

        function openModalById(id) {
            const m = document.getElementById(id);
            if (!m) return;
            m.classList.add('show');
            m.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        }

        function closeModalById(id) {
            const m = document.getElementById(id);
            if (!m) return;
            m.classList.remove('show');
            m.setAttribute('aria-hidden', 'true');
            if (!document.querySelector('.modal.show')) {
                document.body.style.overflow = '';
            }
        }

        let _activeDotsBtn = null;
        const actionPortal = document.getElementById('creqActionPortal');
        const actionPortalList = document.getElementById('creqActionPortalList');
        if (actionPortal && actionPortal.parentElement !== document.body) {
            document.body.appendChild(actionPortal);
        }

        function positionPortalMenu(dotsBtn) {
            if (!dotsBtn || !actionPortal) return;
            const rect = dotsBtn.getBoundingClientRect();
            if (rect.width === 0 && rect.height === 0) {
                closeAllDropdowns();
                return;
            }
            const mw = Math.max(220, actionPortal.offsetWidth || 220);
            const mh = actionPortal.offsetHeight || 220;
            const leftPos = Math.max(8, Math.min(window.innerWidth - mw - 8, rect.right - mw));
            let topPos = rect.bottom + 6;
            if (topPos + mh > window.innerHeight - 8 && rect.top - mh - 6 >= 8) {
                topPos = rect.top - mh - 6;
            }
            topPos = Math.max(8, Math.min(window.innerHeight - mh - 8, topPos));
            actionPortal.style.left = leftPos + 'px';
            actionPortal.style.top = topPos + 'px';
        }

        function closeAllDropdowns() {
            if (typeof window.closeAllActionMenus === 'function') {
                window.closeAllActionMenus(false);
            }
            if (actionPortal) {
                actionPortal.classList.remove('show');
                actionPortal.setAttribute('aria-hidden', 'true');
            }
            if (_activeDotsBtn) {
                _activeDotsBtn.setAttribute('aria-expanded', 'false');
                _activeDotsBtn = null;
            }
        }

        function activateDetailsTab(btnId) {
            document.querySelectorAll('.js-det-tab').forEach(b => {
                const isTarget = b.id === btnId;
                b.classList.toggle('active', isTarget);
                const pane = document.querySelector(b.getAttribute('data-pane') || '');
                if (pane) {
                    pane.classList.toggle('active', isTarget);
                }
            });
        }

        function escHtml(v) {
            return String(v ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function showPageAlert(ok, msg, extraHtml = '') {
            const box = document.getElementById('creqAjaxAlert');
            if (!box) return;
            box.className = 'rounded-2xl mb-3 alert ' + (ok ? 'alert-success' : 'alert-danger');
            box.innerHTML = `<i class="fas ${ok ? 'fa-check-circle' : 'fa-exclamation-triangle'} mr-1"></i> ${escHtml(msg)}${extraHtml}`;
            box.classList.remove('hidden');
            box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        function updateKpiStats(stats) {
            if (!stats || typeof stats !== 'object') return;
            Object.entries(stats).forEach(([k, v]) => {
                const el = document.querySelector(`[data-kpi="${k}"]`);
                if (el) el.textContent = Number(v || 0).toLocaleString();
            });
            const pillMap = [
                ['open_total', 'all'],
                ['payment_pending', 'payment_pending'],
                ['ready_to_issue', 'ready_to_issue'],
            ];
            pillMap.forEach(([statKey, filterVal]) => {
                const pillCnt = document.querySelector(`#listingMvStatusScroll .mv-pill[data-filter-val="${filterVal}"] .mv-pill-cnt`);
                if (pillCnt && stats[statKey] !== undefined) {
                    pillCnt.textContent = Number(stats[statKey] || 0).toLocaleString();
                }
            });
            const issuedPillCnt = document.querySelector('#listingMvStatusScroll .mv-pill[href="index.php"] .mv-pill-cnt');
            if (issuedPillCnt && stats.issued !== undefined) {
                issuedPillCnt.textContent = Number(stats.issued || 0).toLocaleString();
            }
        }

        function swapUpdatedRow(res) {
            if (!res || !res.request) return;
            const rid = String(res.request.id);
            const isIssued = String(res.request.status || '').toLowerCase() === 'issued';
            if (isIssued) {
                const tr = document.querySelector(`#creqTableBody tr[data-req-id="${rid}"]`);
                if (tr) tr.remove();
                const card = document.querySelector(`#creqMobileCards .creq-mobile-card[data-req-id="${rid}"]`);
                if (card) card.remove();

                const curPage = Math.max(1, parseInt(new URLSearchParams(window.location.search).get('page') || '1', 10) || 1);
                const curLimit = Math.max(1, parseInt(document.getElementById('perPageInput')?.value || '20', 10) || 20);
                const remRows = document.querySelectorAll('#creqTableBody tr[data-req-id]');
                remRows.forEach((rowEl, idx) => {
                    const srCell = rowEl.querySelector('.col-sr-no');
                    if (srCell) srCell.textContent = String(((curPage - 1) * curLimit) + idx + 1);
                });

                const recPill = document.getElementById('totalRecordsPill');
                if (recPill) {
                    const currentTotal = parseInt(String(recPill.textContent || '0').replace(/[^\d]/g, ''), 10) || 0;
                    recPill.textContent = Math.max(0, currentTotal - 1).toLocaleString();
                }

                const tbody = document.getElementById('creqTableBody');
                if (tbody && remRows.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7"><div class="no-data-message"><div class="no-data-icon"><i class="fas fa-inbox" aria-hidden="true"></i></div><h4 class="font-bold text-slate-800 text-base mb-1.5">All displayed certificate requests processed</h4><p class="text-slate-500 text-xs sm:text-sm mb-0">Issued certificates have moved to the Issued Certificates directory.</p><div class="mt-3 flex justify-center gap-2 flex-wrap"><a href="index.php" class="btn btn-sm btn-outline-primary">View Issued Certificates</a></div></div></td></tr>';
                }
                const cardsGrid = document.getElementById('creqMobileCards');
                if (cardsGrid && !cardsGrid.querySelector('.creq-mobile-card[data-req-id]')) {
                    cardsGrid.innerHTML = '<div class="no-data-message"><div class="no-data-icon"><i class="fas fa-inbox" aria-hidden="true"></i></div><h4 class="font-bold text-slate-800 text-base mb-1.5">All displayed certificate requests processed</h4><p class="text-slate-500 text-xs sm:text-sm mb-0">Issued certificates have moved to the Issued Certificates directory.</p><div class="mt-3 flex justify-center gap-2 flex-wrap"><a href="index.php" class="btn btn-sm btn-outline-primary">View Issued Certificates</a></div></div>';
                }
                if (res.stats) updateKpiStats(res.stats);
                return;
            }
            if (res.row_html) {
                const tr = document.querySelector(`#creqTableBody tr[data-req-id="${rid}"]`);
                if (tr) {
                    const tmp = document.createElement('tbody');
                    tmp.innerHTML = res.row_html.trim();
                    const newTr = tmp.firstElementChild;
                    if (newTr) {
                        const oldSr = tr.querySelector('.col-sr-no');
                        const newSr = newTr.querySelector('.col-sr-no');
                        if (oldSr && newSr) newSr.textContent = oldSr.textContent;
                        tr.replaceWith(newTr);
                    }
                }
            }
            if (res.card_html) {
                const card = document.querySelector(`#creqMobileCards .creq-mobile-card[data-req-id="${rid}"]`);
                if (card) {
                    const tmp = document.createElement('div');
                    tmp.innerHTML = res.card_html.trim();
                    const newCard = tmp.firstElementChild;
                    if (newCard) card.replaceWith(newCard);
                }
            }
            if (res.stats) updateKpiStats(res.stats);
        }

        async function submitActionPost(formData, errEl, submitBtn, modalId) {
            const origHtml = submitBtn ? submitBtn.innerHTML : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Processing...';
            }
            if (errEl) errEl.classList.add('hidden');

            try {
                const resp = await fetch(ACTION_URL, {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: formData
                });
                const res = await resp.json();
                if (!resp.ok || !res.success) {
                    const m = res.message || 'Operation failed.';
                    if (errEl) {
                        errEl.textContent = m;
                        errEl.classList.remove('hidden');
                    } else {
                        showPageAlert(false, m);
                    }
                    return;
                }
                if (modalId) {
                    closeModalById(modalId);
                }
                if (res.redirect_url) {
                    showPageAlert(true, (res.message || 'Updated.') + ' Redirecting to Approved Requests...');
                    window.location.assign(res.redirect_url);
                    return;
                }
                swapUpdatedRow(res);
                let extraLink = '';
                if (res.request && String(res.request.status || '').toLowerCase() === 'issued') {
                    const certCode = String(res.request.official_cert_code || res.result?.certificate_id || '');
                    const href = certCode ? `index.php?search=${encodeURIComponent(certCode)}` : 'index.php';
                    extraLink = ` <a href="${escHtml(href)}" class="underline font-bold ml-2">View in Issued Certificates &rarr;</a>`;
                }
                showPageAlert(true, res.message || 'Updated.', extraLink);
            } catch (e) {
                const m = 'Network error while updating request.';
                if (errEl) {
                    errEl.textContent = m;
                    errEl.classList.remove('hidden');
                } else {
                    showPageAlert(false, m);
                }
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = origHtml;
                }
            }
        }

        // Parse data-req safely
        function parseReqAttr(btn) {
            try { return JSON.parse(btn.getAttribute('data-req') || '{}'); } catch { return {}; }
        }

        // Open modals, floating 3-dot action portal, tabs, and quick actions via event delegation
        document.addEventListener('click', ev => {
            const dotsBtn = ev.target.closest('.creq-dots-btn');
            if (dotsBtn) {
                ev.preventDefault();
                ev.stopPropagation();
                if (_activeDotsBtn === dotsBtn && actionPortal?.classList.contains('show')) {
                    closeAllDropdowns();
                    return;
                }
                const wrap = dotsBtn.closest('.creq-action-menu');
                const tpl = wrap?.querySelector('template.creq-menu-tpl');
                if (!tpl || !actionPortal || !actionPortalList) return;
                actionPortalList.innerHTML = tpl.innerHTML;
                closeAllDropdowns();
                _activeDotsBtn = dotsBtn;
                dotsBtn.setAttribute('aria-expanded', 'true');
                actionPortal.style.left = '-9999px';
                actionPortal.style.top = '-9999px';
                actionPortal.classList.add('show');
                actionPortal.setAttribute('aria-hidden', 'false');
                positionPortalMenu(dotsBtn);
                return;
            }

            if (!ev.target.closest('#creqActionPortal') && !ev.target.closest('.creq-dots-btn')) {
                closeAllDropdowns();
            }

            const tabBtn = ev.target.closest('.js-det-tab');
            if (tabBtn) {
                activateDetailsTab(tabBtn.id);
                return;
            }

            const vpayBtn = ev.target.closest('.js-open-verify-pay');
            if (vpayBtn) {
                closeAllDropdowns();
                const r = parseReqAttr(vpayBtn);
                openVerifyPayModal(r);
                return;
            }

            const authIssueBtn = ev.target.closest('.js-open-auth-issue');
            if (authIssueBtn) {
                closeAllDropdowns();
                closeModalById('detailsReqModal');
                const r = parseReqAttr(authIssueBtn);
                openAuthorizeIssueModalFromData(r);
                return;
            }

            const issueBtn = ev.target.closest('.js-open-issue');
            if (issueBtn) {
                closeAllDropdowns();
                closeModalById('detailsReqModal');
                const r = parseReqAttr(issueBtn);
                document.getElementById('issueReqId').value = r.id || '';
                document.getElementById('issueReqNo').textContent = r.request_no || '';
                document.getElementById('issueStu').textContent = `${r.student_name || ''}${r.student_code ? ' (' + r.student_code + ')' : ''}`;
                document.getElementById('issueInst').textContent = `${r.centre_name || ''}${r.centre_code ? ' (' + r.centre_code + ')' : ''}`;
                document.getElementById('issueCourse').textContent = r.course_name || '';
                document.getElementById('issuePay').textContent = `${r.payment_status_label || ''} (Fee ₹${r.certification_fee || '0.00'})`;
                document.getElementById('issueRegNo').value = r.effective_reg_no || '';
                document.getElementById('issueEnrollNo').value = r.effective_enroll_no || '';
                document.getElementById('issueGrade').value = r.grade || '';
                document.getElementById('issueModalErr').classList.add('hidden');
                openModalById('issueCertModal');
                return;
            }

            const corrBtn = ev.target.closest('.js-open-correction');
            if (corrBtn) {
                closeAllDropdowns();
                closeModalById('detailsReqModal');
                const r = parseReqAttr(corrBtn);
                document.getElementById('corrReqId').value = r.id || '';
                document.getElementById('corrReqNo').textContent = r.request_no || '';
                document.getElementById('corrNotesInput').value = r.correction_notes || '';
                document.getElementById('corrModalErr').classList.add('hidden');
                openModalById('correctionReqModal');
                return;
            }

            const rejBtn = ev.target.closest('.js-open-reject');
            if (rejBtn) {
                closeAllDropdowns();
                closeModalById('detailsReqModal');
                const r = parseReqAttr(rejBtn);
                document.getElementById('rejReqId').value = r.id || '';
                document.getElementById('rejReqNo').textContent = r.request_no || '';
                document.getElementById('rejReasonInput').value = '';
                document.getElementById('rejModalErr').classList.add('hidden');
                openModalById('rejectReqModal');
                return;
            }

            const quickBtn = ev.target.closest('.js-quick-action');
            if (quickBtn) {
                closeAllDropdowns();
                const fd = new FormData();
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('request_id', quickBtn.getAttribute('data-req-id') || '');
                fd.append('action', quickBtn.getAttribute('data-action') || '');
                submitActionPost(fd, null, quickBtn, null);
                return;
            }

            const detBtn = ev.target.closest('.js-open-details');
            if (detBtn) {
                closeAllDropdowns();
                openDetailsModal(detBtn.getAttribute('data-req-id') || '', detBtn.getAttribute('data-tab') || 'overview');
            }
        });
        const syncOpenDropdownPosition = () => {
            if (_activeDotsBtn && actionPortal?.classList.contains('show')) {
                positionPortalMenu(_activeDotsBtn);
            }
        };
        window.addEventListener('scroll', syncOpenDropdownPosition, true);
        window.addEventListener('resize', syncOpenDropdownPosition);
        document.addEventListener('keydown', ev => { if (ev.key === 'Escape') closeAllDropdowns(); });

        document.getElementById('authIssuePresetSelect')?.addEventListener('change', function() {
            const inp = document.getElementById('authIssueReasonInput');
            if (!inp) return;
            if (this.value && this.value !== 'Other Authorized Reason') {
                inp.value = this.value;
            } else if (this.value === 'Other Authorized Reason') {
                inp.value = '';
                inp.focus();
            }
        });

        function showAuthIssueStep(step) {
            const s1 = document.getElementById('authIssueStep1');
            const s2 = document.getElementById('authIssueStep2');
            const backBtn = document.getElementById('authIssueBackBtn');
            const nextBtn = document.getElementById('authIssueNextBtn');
            const subBtn  = document.getElementById('authIssueSubmitBtn');
            const subTitle = document.getElementById('authIssueStepSubtitle');
            const errEl = document.getElementById('authIssueModalErr');
            if (errEl) errEl.classList.add('hidden');

            if (step === 2) {
                s1?.classList.add('hidden');
                s2?.classList.remove('hidden');
                backBtn?.classList.remove('hidden');
                nextBtn?.classList.add('hidden');
                subBtn?.classList.remove('hidden');
                if (subTitle) subTitle.textContent = 'Step 2 of 2 — Final Confirmation';
            } else {
                s2?.classList.add('hidden');
                s1?.classList.remove('hidden');
                backBtn?.classList.add('hidden');
                nextBtn?.classList.remove('hidden');
                subBtn?.classList.add('hidden');
                if (subTitle) subTitle.textContent = 'Step 1 of 2 — Fee Breakdown & Authorization Reason';
            }
        }

        function openAuthorizeIssueModalFromData(r) {
            document.getElementById('authIssueReqId').value = r.id || '';
            document.getElementById('authIssueConfirmToken').value = '';
            document.getElementById('authIssueConfirmStep2').value = '0';
            document.getElementById('authIssueStu').textContent = `${r.request_no || ''} • ${r.student_name || ''}`;
            document.getElementById('authIssueCourse').textContent = r.course_name || '';
            document.getElementById('authIssueTotalFee').textContent = '₹' + (r.certification_fee || '0.00');
            document.getElementById('authIssueVerifiedPaid').textContent = '₹' + (r.verified_paid_amount || '0.00');
            document.getElementById('authIssueOutst').textContent = '₹' + (r.outstanding_amount || '0.00');
            document.getElementById('authIssueConfirmWaive').textContent = '₹' + (r.outstanding_amount || '0.00');
            document.getElementById('authIssueConfirmRevenue').textContent = '₹' + (r.verified_paid_amount || '0.00');
            document.getElementById('authIssuePresetSelect').value = '';
            document.getElementById('authIssueReasonInput').value = '';
            document.getElementById('authIssueConfirmCheck').checked = false;
            showAuthIssueStep(1);
            openModalById('authorizeIssueModal');
        }

        document.getElementById('authIssueNextBtn')?.addEventListener('click', async () => {
            const reqId   = (document.getElementById('authIssueReqId')?.value || '').trim();
            const rVal    = (document.getElementById('authIssueReasonInput')?.value || '').trim();
            const errEl   = document.getElementById('authIssueModalErr');
            const nextBtn = document.getElementById('authIssueNextBtn');
            if (rVal.length < 3) {
                if (errEl) {
                    errEl.textContent = 'Please enter a mandatory authorization reason (at least 3 characters).';
                    errEl.classList.remove('hidden');
                }
                return;
            }
            if (errEl) errEl.classList.add('hidden');
            const origNextHtml = nextBtn ? nextBtn.innerHTML : '';
            if (nextBtn) {
                nextBtn.disabled = true;
                nextBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Validating...';
            }
            try {
                const fd = new FormData();
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('action', 'prepare_authorize_issue');
                fd.append('request_id', reqId);
                fd.append('reason', rVal);
                const resp = await fetch(ACTION_URL, {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd
                });
                const d = await resp.json();
                if (!resp.ok || !d.success || !d.prepare || !d.prepare.confirm_token) {
                    if (errEl) {
                        errEl.textContent = d.message || 'Unable to validate authorization details.';
                        errEl.classList.remove('hidden');
                    }
                    return;
                }
                const p = d.prepare;
                document.getElementById('authIssueConfirmToken').value = p.confirm_token;
                document.getElementById('authIssueConfirmStep2').value = '1';
                document.getElementById('authIssueConfirmReason').textContent = p.reason || rVal;
                document.getElementById('authIssueConfirmWaive').textContent = '₹' + (p.waive_amount || '0.00');
                document.getElementById('authIssueConfirmRevenue').textContent = '₹' + (p.verified_paid_amount || '0.00');
                document.getElementById('authIssueConfirmCheck').checked = false;
                showAuthIssueStep(2);
            } catch {
                if (errEl) {
                    errEl.textContent = 'Network error while preparing confirmation. Please try again.';
                    errEl.classList.remove('hidden');
                }
            } finally {
                if (nextBtn) {
                    nextBtn.disabled = false;
                    nextBtn.innerHTML = origNextHtml;
                }
            }
        });

        document.getElementById('authIssueBackBtn')?.addEventListener('click', () => {
            document.getElementById('authIssueConfirmToken').value = '';
            document.getElementById('authIssueConfirmStep2').value = '0';
            showAuthIssueStep(1);
        });

        async function openVerifyPayModal(r) {
            const reqId = r.id || '';
            document.getElementById('vpayReqId').value = reqId;
            document.getElementById('vpayPayId').value = r.first_pending_payment_id || '';
            document.getElementById('vpayReqNo').textContent = r.request_no || ('#' + reqId);
            document.getElementById('vpayRemarks').value = '';
            document.getElementById('vpayModalErr').classList.add('hidden');
            document.getElementById('vpayLoadingBox').classList.remove('hidden');
            document.getElementById('vpayContentBox').classList.add('hidden');
            document.getElementById('vpayConfirmBtn').disabled = true;
            openModalById('verifyPayModal');

            try {
                const resp = await fetch(`${ACTION_URL}?detail=1&request_id=${encodeURIComponent(reqId)}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const d = await resp.json();
                const pays = Array.isArray(d.payments) ? d.payments : [];
                const pend = pays.find(p => p.status === 'pending_verification');
                if (!resp.ok || !d.success || !pend) {
                    document.getElementById('vpayLoadingBox').classList.add('hidden');
                    document.getElementById('vpayModalErr').textContent = 'No payment submission currently awaiting verification.';
                    document.getElementById('vpayModalErr').classList.remove('hidden');
                    return;
                }
                const dr = d.request || r;
                document.getElementById('vpayPayId').value = pend.payment_id || '';
                document.getElementById('vpayStu').textContent = `${dr.student_name || ''} (${dr.student_code || ''})`;
                document.getElementById('vpayInst').textContent = `${dr.centre_name || ''} (${dr.centre_code || ''})`;
                document.getElementById('vpayPayNo').textContent = pend.payment_no || '';
                document.getElementById('vpayMethodRef').textContent = `${String(pend.payment_method || '').replace(/_/g, ' ')} • ${pend.transaction_reference || 'N/A'}`;
                document.getElementById('vpayDate').textContent = pend.payment_date || '';
                document.getElementById('vpayAmount').textContent = `₹${pend.allocated_amount || pend.payment_total_amount || '0.00'}`;
                const proofRow = document.getElementById('vpayProofRow');
                const proofLink = document.getElementById('vpayProofLink');
                if (pend.proof_path) {
                    proofRow.style.display = 'flex';
                    proofLink.href = `../institute-payments/proof.php?id=${encodeURIComponent(pend.payment_id)}`;
                } else {
                    proofRow.style.display = 'none';
                }
                document.getElementById('vpayManageLink').href = `../institute-payments/index.php?status=pending&search=${encodeURIComponent(pend.payment_no || dr.request_no || '')}`;
                document.getElementById('vpayLoadingBox').classList.add('hidden');
                document.getElementById('vpayContentBox').classList.remove('hidden');
                document.getElementById('vpayConfirmBtn').disabled = false;
            } catch {
                document.getElementById('vpayLoadingBox').classList.add('hidden');
                document.getElementById('vpayModalErr').textContent = 'Unable to load payment details.';
                document.getElementById('vpayModalErr').classList.remove('hidden');
            }
        }

        document.getElementById('verifyPayForm')?.addEventListener('submit', function(ev) {
            ev.preventDefault();
            submitActionPost(new FormData(this), document.getElementById('vpayModalErr'), document.getElementById('vpayConfirmBtn'), 'verifyPayModal');
        });

        document.getElementById('authorizeIssueForm')?.addEventListener('submit', function(ev) {
            ev.preventDefault();
            const rVal = (document.getElementById('authIssueReasonInput')?.value || '').trim();
            const chk  = document.getElementById('authIssueConfirmCheck')?.checked;
            const errEl = document.getElementById('authIssueModalErr');
            if (rVal.length < 3) {
                showAuthIssueStep(1);
                errEl.textContent = 'Please provide a mandatory authorization reason (at least 3 characters).';
                errEl.classList.remove('hidden');
                return;
            }
            if (!chk) {
                errEl.textContent = 'Please check the final confirmation box to authorize and issue.';
                errEl.classList.remove('hidden');
                return;
            }
            submitActionPost(new FormData(this), errEl, document.getElementById('authIssueSubmitBtn'), 'authorizeIssueModal');
        });

        document.getElementById('issueCertForm')?.addEventListener('submit', function(ev) {
            ev.preventDefault();
            submitActionPost(new FormData(this), document.getElementById('issueModalErr'), document.getElementById('issueConfirmBtn'), 'issueCertModal');
        });

        document.getElementById('correctionReqForm')?.addEventListener('submit', function(ev) {
            ev.preventDefault();
            submitActionPost(new FormData(this), document.getElementById('corrModalErr'), document.getElementById('corrConfirmBtn'), 'correctionReqModal');
        });

        document.getElementById('rejectReqForm')?.addEventListener('submit', function(ev) {
            ev.preventDefault();
            submitActionPost(new FormData(this), document.getElementById('rejModalErr'), document.getElementById('rejConfirmBtn'), 'rejectReqModal');
        });

        async function openDetailsModal(reqId, tabKey) {
            const modalEl = document.getElementById('detailsReqModal');
            document.getElementById('detReqNo').textContent = '#' + reqId;
            document.getElementById('detSubtitle').textContent = 'Loading request details...';
            document.getElementById('detOverviewBody').innerHTML = '<div class="py-4 text-center text-slate-500">Loading...</div>';
            document.getElementById('detPaymentsBody').innerHTML = '<div class="py-4 text-center text-slate-500">Loading...</div>';
            document.getElementById('detActivityBody').innerHTML = '<div class="py-4 text-center text-slate-500">Loading...</div>';

            const tabBtnId = tabKey === 'payments' ? 'detTabBtnPayments' : (tabKey === 'activity' ? 'detTabBtnActivity' : 'detTabBtnOverview');
            activateDetailsTab(tabBtnId);
            openModalById('detailsReqModal');

            try {
                const resp = await fetch(`${ACTION_URL}?detail=1&request_id=${encodeURIComponent(reqId)}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const d = await resp.json();
                if (!resp.ok || !d.success || !d.request) {
                    document.getElementById('detOverviewBody').innerHTML = `<div class="alert alert-danger">${escHtml(d.message || 'Unable to load details.')}</div>`;
                    return;
                }
                const r = d.request;
                const el = d.eligibility || {};
                document.getElementById('detReqNo').textContent = r.request_no || '';
                document.getElementById('detSubtitle').textContent = `${r.student_name || ''} (${r.student_code || ''}) — ${r.centre_name || ''}`;

                const reqAttrJson = escHtml(JSON.stringify({
                    id: r.id,
                    request_no: r.request_no || '',
                    student_name: r.student_name || '',
                    student_code: r.student_code || '',
                    centre_name: r.centre_name || '',
                    centre_code: r.centre_code || '',
                    course_name: r.course_name || '',
                    certification_fee: el.certification_fee || r.certification_fee || '0.00',
                    verified_paid_amount: el.verified_paid_amount || '0.00',
                    waived_amount: el.waived_amount || '0.00',
                    outstanding_amount: el.outstanding_amount || '0.00',
                    payment_status_label: d.pay_meta?.label || el.effective_payment_status || '',
                    effective_reg_no: r.sc_reg_no || r.stu_reg_no || '',
                    effective_enroll_no: r.sc_enr_no || r.stu_enr_no || '',
                    grade: r.grade || '',
                    correction_notes: r.correction_notes || ''
                }));
                document.getElementById('detOverviewBody').innerHTML = `
                    <div class="vd-grid text-left">
                        <div class="vd-card">
                            <div class="vd-card-title"><i class="fas fa-id-card text-sky-600"></i> Basic Information</div>
                            <div class="vd-kv"><span class="vd-k">Request ID</span><span class="vd-v font-mono">${escHtml(r.request_no || '')}</span></div>
                            <div class="vd-kv"><span class="vd-k">Student Name</span><span class="vd-v">${escHtml(r.student_name || '')}</span></div>
                            <div class="vd-kv"><span class="vd-k">Student Code</span><span class="vd-v font-mono text-sky-700">${escHtml(r.student_code || '')}</span></div>
                            <div class="vd-kv"><span class="vd-k">Reg. / Enroll No.</span><span class="vd-v font-mono">${escHtml(r.sc_reg_no || r.stu_reg_no || '—')} / ${escHtml(r.sc_enr_no || r.stu_enr_no || '—')}</span></div>
                        </div>
                        <div class="vd-card">
                            <div class="vd-card-title"><i class="fas fa-building text-indigo-600"></i> Related Institute &amp; Course</div>
                            <div class="vd-kv"><span class="vd-k">Institute</span><span class="vd-v"><a href="../centres/details.php?id=${encodeURIComponent(r.centre_id)}" class="text-sky-700 hover:underline">${escHtml(r.centre_name || '')}</a></span></div>
                            <div class="vd-kv"><span class="vd-k">Centre Code</span><span class="vd-v font-mono">${escHtml(r.centre_code || '—')}</span></div>
                            <div class="vd-kv"><span class="vd-k">Course</span><span class="vd-v">${escHtml(r.course_name || '')}</span></div>
                            <div class="vd-kv"><span class="vd-k">Completion &amp; Grade</span><span class="vd-v">${escHtml(r.completion_date || '—')} &bull; Grade ${escHtml(r.grade || '—')}</span></div>
                        </div>
                        <div class="vd-card">
                            <div class="vd-card-title"><i class="fas fa-rupee-sign text-emerald-600"></i> Financial Information</div>
                            <div class="vd-kv"><span class="vd-k">Payment Status</span><span class="vd-v">${escHtml(d.pay_meta?.label || el.effective_payment_status)}</span></div>
                            <div class="vd-kv"><span class="vd-k">Certification Fee</span><span class="vd-v font-mono">₹${escHtml(el.certification_fee || r.certification_fee || '0.00')}</span></div>
                            <div class="vd-kv"><span class="vd-k">Verified Payment</span><span class="vd-v font-mono text-emerald-700">₹${escHtml(el.verified_paid_amount || '0.00')}</span></div>
                            <div class="vd-kv"><span class="vd-k">Waived Amount</span><span class="vd-v font-mono text-purple-700">₹${escHtml(el.waived_amount || '0.00')}</span></div>
                            <div class="vd-kv"><span class="vd-k">Outstanding Balance</span><span class="vd-v font-mono text-rose-700">₹${escHtml(el.outstanding_amount || '0.00')}</span></div>
                        </div>
                        <div class="vd-card">
                            <div class="vd-card-title"><i class="fas fa-certificate text-amber-600"></i> Status &amp; Credentials</div>
                            <div class="vd-kv"><span class="vd-k">Request Status</span><span class="vd-v">${escHtml(d.status_meta?.label || r.status)}</span></div>
                            <div class="vd-kv"><span class="vd-k">Submitted On</span><span class="vd-v">${escHtml(r.created_at || '—')}</span></div>
                            ${r.official_cert_code ? `<div class="vd-kv"><span class="vd-k">Certificate ID</span><span class="vd-v font-mono text-emerald-700">${escHtml(r.official_cert_code)}</span></div>` : ''}
                            ${el.is_waived ? `<div class="vd-kv"><span class="vd-k">Waiver Reason</span><span class="vd-v text-purple-800">${escHtml(r.fee_waiver_reason || '')}</span></div>` : ''}
                            ${r.correction_notes ? `<div class="vd-kv"><span class="vd-k">Correction Notes</span><span class="vd-v text-orange-700">${escHtml(r.correction_notes)}</span></div>` : ''}
                            ${r.rejection_reason ? `<div class="vd-kv"><span class="vd-k">Rejection Reason</span><span class="vd-v text-rose-700">${escHtml(r.rejection_reason)}</span></div>` : ''}
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap justify-between items-center gap-2 pt-2.5 border-t border-slate-100">
                        <div class="flex flex-wrap gap-1.5">
                            <a href="../students/view.php?id=${encodeURIComponent(r.student_id || '')}" class="btn btn-sm btn-outline-secondary"><i class="fas fa-user mr-1"></i> Student Profile</a>
                            ${r.official_cert_code ? `<a href="<?= e(appUrl('verify-certificate.php?id=')) ?>${encodeURIComponent(r.official_cert_code)}" target="_blank" class="btn btn-sm btn-outline-success"><i class="fas fa-shield-check mr-1"></i> Public Verification</a>` : ''}
                            ${el.can_issue ? `<button type="button" class="btn btn-sm btn-success js-open-issue" data-req="${reqAttrJson}"><i class="fas fa-award mr-1"></i> Verify &amp; Issue</button>` : ''}
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            ${el.can_authorize_issue ? `<button type="button" class="btn btn-sm btn-outline-primary js-open-auth-issue" data-req="${reqAttrJson}" style="border-color:#7e22ce;color:#7e22ce;"><i class="fas fa-shield-halved mr-1"></i> Authorize &amp; Issue</button>` : ''}
                            ${el.can_request_correction ? `<button type="button" class="btn btn-sm btn-outline-warning js-open-correction" data-req="${reqAttrJson}"><i class="fas fa-edit mr-1"></i> Request Correction</button>` : ''}
                            ${el.can_reject ? `<button type="button" class="btn btn-sm btn-outline-danger js-open-reject" data-req="${reqAttrJson}"><i class="fas fa-times-circle mr-1"></i> Reject Request</button>` : ''}
                        </div>
                    </div>
                `;

                const pays = Array.isArray(d.payments) ? d.payments : [];
                if (pays.length === 0) {
                    document.getElementById('detPaymentsBody').innerHTML = el.is_waived
                        ? `<div class="p-4 rounded-xl bg-purple-50 border border-purple-200 text-purple-900">Certification fee waiver authorized (₹${escHtml(el.waived_amount)}). Reason: <strong>${escHtml(r.fee_waiver_reason || '')}</strong></div>`
                        : '<div class="py-6 text-center text-slate-500">No payment allocations recorded for this request yet.</div>';
                } else {
                    document.getElementById('detPaymentsBody').innerHTML = pays.map(p => `
                        <div class="border border-slate-200 rounded-xl p-3 mb-2">
                            <div class="flex justify-between items-center font-bold">
                                <span class="font-mono text-slate-900">${escHtml(p.payment_no)} ${p.receipt_no ? `• ${escHtml(p.receipt_no)}` : ''}</span>
                                <span class="badge ${p.status === 'verified' ? 'bg-emerald-100 text-emerald-800' : (p.status === 'pending_verification' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800')}">${escHtml(String(p.status || '').replace(/_/g, ' '))}</span>
                            </div>
                            <div class="mt-1 text-slate-600">Allocated: <strong class="font-mono">₹${escHtml(p.allocated_amount)}</strong> &bull; Method: ${escHtml(p.payment_method)} &bull; Ref: <span class="font-mono">${escHtml(p.transaction_reference || 'N/A')}</span> &bull; Date: ${escHtml(p.payment_date)}</div>
                            ${p.proof_path ? `<div class="mt-1"><a href="../institute-payments/proof.php?id=${encodeURIComponent(p.payment_id)}" target="_blank" class="text-sky-700 underline"><i class="fas fa-paperclip mr-1"></i>View Proof</a></div>` : ''}
                            ${p.status === 'verified' ? `<div class="mt-1"><a href="../institute-payments/receipt.php?id=${encodeURIComponent(p.payment_id)}" target="_blank" class="text-emerald-700 underline"><i class="fas fa-receipt mr-1"></i>View Receipt</a></div>` : ''}
                        </div>
                    `).join('');
                }

                const acts = Array.isArray(d.activities) ? d.activities : [];
                document.getElementById('detActivityBody').innerHTML = acts.length === 0
                    ? '<div class="py-6 text-center text-slate-500">No audit activity entries recorded yet.</div>'
                    : acts.map(a => `
                        <div class="border-b border-slate-100 py-2">
                            <div class="flex justify-between"><strong class="text-slate-800">${escHtml(a.action)}</strong><span class="text-slate-400">${escHtml(a.created_at)}</span></div>
                            <div class="text-slate-600 mt-0.5">${escHtml(a.summary)}</div>
                            <div class="text-[11px] text-slate-400">By ${escHtml(a.admin_name || 'System')}</div>
                        </div>
                    `).join('');
            } catch {
                document.getElementById('detOverviewBody').innerHTML = '<div class="alert alert-danger">Unable to load request details.</div>';
            }
        }
    })();
    </script>
</body>
</html>
