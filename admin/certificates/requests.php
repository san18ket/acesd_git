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
        if ($reqId > 0 && in_array($action, ['verify_student', 'generate_numbers', 'correction_required', 'reject', 'authorize_and_issue', 'issue'], true)) {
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
    $redirParams = array_filter([
        'search'    => $search !== '' ? $search : null,
        'course_id' => $courseId > 0 ? $courseId : null,
    ], static fn($v) => $v !== null);
    header('Location: index.php' . (!empty($redirParams) ? '?' . http_build_query($redirParams) : ''));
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
                            <th class="col-priority-1">Certificate</th>
                            <th class="col-priority-1 table-col-actions text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="creqTableBody">
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="8">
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

    <!-- 3C. Send Certificate to Institute Confirmation Modal -->
    <div class="modal fade" id="shareCertModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="shareCertForm" method="POST" data-no-loading-guard="1" class="modal-content rounded-4 border-0 shadow-lg">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="share_with_institute" />
                <input type="hidden" name="request_id" id="shareReqId" />
                <input type="hidden" name="cert_db_id" id="shareCertDbId" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-slate-900">
                        <i class="fas fa-paper-plane text-sky-700 mr-2"></i>Send Certificate to Institute
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-3 text-xs">
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
                        <div class="creq-kv-row"><span class="text-slate-500">Student Name</span><strong id="shareStu"></strong></div>
                        <div class="creq-kv-row"><span class="text-slate-500">Destination Institute</span><strong id="shareInst"></strong></div>
                        <div class="creq-kv-row"><span class="text-slate-500">Course Name</span><strong id="shareCourse"></strong></div>
                        <div class="creq-kv-row"><span class="text-slate-500">Certificate ID</span><strong class="font-mono text-emerald-700" id="shareCertId"></strong></div>
                        <div class="creq-kv-row"><span class="text-slate-500">Registration No.</span><strong class="font-mono" id="shareRegNo"></strong></div>
                        <div class="creq-kv-row"><span class="text-slate-500">Enrollment No.</span><strong class="font-mono" id="shareEnrollNo"></strong></div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-sky-50 border border-sky-200 text-sky-900">
                        <i class="fas fa-bell mr-1"></i> Sharing makes this certificate immediately available to preview and print inside the destination Institute Admin Panel and sends an institute notification.
                    </div>
                    <div id="shareModalErr" class="hidden alert alert-danger mb-0 py-2 text-xs"></div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="shareConfirmBtn" class="btn btn-sm btn-primary font-semibold px-3" style="background:#0B1F3A;border-color:#0B1F3A;">
                        <i class="fas fa-paper-plane mr-1"></i> Confirm &amp; Send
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

        let _creqToastTimer = 0;
        function showPageAlert(ok, msg, extraHtml = '') {
            const box = document.getElementById('creqAjaxAlert');
            if (window.AcesdToast && typeof window.AcesdToast.show === 'function') {
                if (box) box.classList.add('hidden');
                window.AcesdToast.show(ok ? 'success' : 'error', ok ? 'Success' : 'Error', String(msg || ''), { duration: 3000 });
                return;
            }
            if (!box) return;
            clearTimeout(_creqToastTimer);
            box.className = 'rounded-2xl alert shadow-lg ' + (ok ? 'alert-success' : 'alert-danger');
            box.style.cssText = 'position:fixed;top:84px;right:20px;z-index:9999;max-width:min(440px,calc(100vw - 32px));margin:0;';
            box.innerHTML = `<i class="fas ${ok ? 'fa-check-circle' : 'fa-exclamation-triangle'} mr-1"></i> ${escHtml(msg)}${extraHtml}`;
            box.classList.remove('hidden');
            _creqToastTimer = setTimeout(() => {
                box.classList.add('hidden');
            }, 3000);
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
            const movedToIssued = String(res.request.status || '').toLowerCase() === 'issued';
            if (movedToIssued) {
                document.querySelector(`#creqTableBody tr[data-req-id="${rid}"]`)?.remove();
                document.querySelector(`#creqMobileCards .creq-mobile-card[data-req-id="${rid}"]`)?.remove();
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
                    const href = certCode ? `view.php?id=${encodeURIComponent(certCode)}` : 'index.php';
                    extraLink = ` <a href="${escHtml(href)}" class="underline font-bold ml-2">Preview Certificate &rarr;</a>`;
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

            const authIssueBtn = ev.target.closest('.js-open-auth-issue');
            if (authIssueBtn) {
                closeAllDropdowns();
                const r = parseReqAttr(authIssueBtn);
                openAuthorizeIssueModalFromData(r);
                return;
            }

            const genNumBtn = ev.target.closest('.js-generate-numbers');
            if (genNumBtn) {
                closeAllDropdowns();
                const r = parseReqAttr(genNumBtn);
                const rid = genNumBtn.getAttribute('data-req-id') || r.id || '';
                const fd = new FormData();
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('request_id', rid);
                fd.append('action', 'generate_numbers');
                submitActionPost(fd, null, genNumBtn, null);
                return;
            }

            const shareBtn = ev.target.closest('.js-open-share-cert');
            if (shareBtn) {
                closeAllDropdowns();
                const r = parseReqAttr(shareBtn);
                document.getElementById('shareReqId').value = r.id || '';
                document.getElementById('shareCertDbId').value = r.official_cert_db_id || r.certificate_id || '';
                document.getElementById('shareStu').textContent = r.student_name || '';
                document.getElementById('shareInst').textContent = `${r.centre_name || ''}${r.centre_code ? ' (' + r.centre_code + ')' : ''}`;
                document.getElementById('shareCourse').textContent = r.course_name || '';
                document.getElementById('shareCertId').textContent = r.official_certificate_id || '';
                document.getElementById('shareRegNo').textContent = r.effective_reg_no || '—';
                document.getElementById('shareEnrollNo').textContent = r.effective_enroll_no || '—';
                document.getElementById('shareModalErr').classList.add('hidden');
                openModalById('shareCertModal');
                return;
            }

            const corrBtn = ev.target.closest('.js-open-correction');
            if (corrBtn) {
                closeAllDropdowns();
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

        document.getElementById('shareCertForm')?.addEventListener('submit', function(ev) {
            ev.preventDefault();
            submitActionPost(new FormData(this), document.getElementById('shareModalErr'), document.getElementById('shareConfirmBtn'), 'shareCertModal');
        });

        document.getElementById('correctionReqForm')?.addEventListener('submit', function(ev) {
            ev.preventDefault();
            submitActionPost(new FormData(this), document.getElementById('corrModalErr'), document.getElementById('corrConfirmBtn'), 'correctionReqModal');
        });

        document.getElementById('rejectReqForm')?.addEventListener('submit', function(ev) {
            ev.preventDefault();
            submitActionPost(new FormData(this), document.getElementById('rejModalErr'), document.getElementById('rejConfirmBtn'), 'rejectReqModal');
        });
    })();
    </script>
</body>
</html>
