<?php
declare(strict_types=1);

$requiredPermission = 'students_view';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../functions/inquiries.php';

$csrf      = ensureCsrfToken();
$adminId   = (int)($_SESSION['admin_id'] ?? 0);
$canManage = userCanAccess('students_manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        header('Location: rejected.php?error=' . urlencode('Security token invalid or expired.'));
        exit;
    }
    $act = trim((string)($_POST['action'] ?? ''));
    $iid = (int)($_POST['inquiry_id'] ?? 0);
    if ($act === 'reopen' && $iid > 0) {
        $result = reopenInquiry($iid, $adminId);
        if (!empty($result['success'])) {
            header('Location: rejected.php?reopened=1');
        } else {
            header('Location: rejected.php?error=' . urlencode((string)($result['message'] ?? 'Unable to reopen inquiry.')));
        }
        exit;
    }
}

$page      = max(1, (int)($_GET['page'] ?? 1));
$limitRaw  = (int)($_GET['limit'] ?? 25);
$limit     = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 25;
$search    = trim((string)($_GET['search'] ?? ''));
$courseId  = (int)($_GET['course_id'] ?? 0);
$centreId  = (int)($_GET['centre_id'] ?? 0);
$dateRange = trim((string)($_GET['date_range'] ?? 'all'));

$dateFrom = '';
$dateTo   = '';
if ($dateRange === 'today') {
    $dateFrom = $dateTo = date('Y-m-d');
} elseif ($dateRange === 'week') {
    $dateFrom = date('Y-m-d', strtotime('monday this week'));
    $dateTo   = date('Y-m-d');
} elseif ($dateRange === 'month') {
    $dateFrom = date('Y-m-01');
    $dateTo   = date('Y-m-d');
}

$filters = [
    'search'    => $search,
    'status'    => 'Rejected',
    'course_id' => $courseId,
    'centre_id' => $centreId,
    'date_from' => $dateFrom,
    'date_to'   => $dateTo,
];

$list       = listInquiries($filters, $page, $limit);
$rows       = $list['rows'];
$total      = (int)$list['total'];
$totalPages = max(1, (int)ceil($total / $limit));
$stats      = getInquiryStats();
$courses    = getAllActiveCourses();
$centres    = getPdo()->query('SELECT `id`, `centre_name`, `centre_code` FROM `centres` ORDER BY `centre_name` ASC')->fetchAll();

$flashOk  = !empty($_GET['reopened']) ? 'Student inquiry reopened and moved back to Pending Student Inquiries.' : '';
$flashErr = trim((string)($_GET['error'] ?? ''));

$rejKpiCards = [
    [
        'kpi_key'    => 'rejected',
        'label'      => 'Rejected Inquiries',
        'value'      => (int)($stats['Rejected'] ?? 0),
        'sub'        => 'Declined applications',
        'icon'       => 'fa-solid fa-user-times',
        'icon_class' => 'icon-rose',
        'tone'       => 'rose',
        'selected'   => true,
    ],
    [
        'kpi_key'    => 'pending',
        'label'      => 'Pending Review',
        'value'      => (int)($stats['Pending'] ?? 0),
        'sub'        => 'Open Pending Inquiries →',
        'icon'       => 'fa-solid fa-clock',
        'icon_class' => 'icon-amber',
        'tone'       => 'amber',
        'clickable'  => true,
        'href'       => adminUrl('students/inquiries.php?status=Pending'),
    ],
    [
        'kpi_key'    => 'accepted',
        'label'      => 'Accepted Students',
        'value'      => (int)($stats['Accepted'] ?? 0),
        'sub'        => 'View Accepted Applications →',
        'icon'       => 'fa-solid fa-user-check',
        'icon_class' => 'icon-emerald',
        'tone'       => 'emerald',
        'clickable'  => true,
        'href'       => adminUrl('students/inquiries.php?status=Accepted'),
    ],
];

$activeFilterCount = 0;
if ($search !== '') $activeFilterCount++;
if ($centreId > 0) $activeFilterCount++;
if ($courseId > 0) $activeFilterCount++;
if ($dateRange !== 'all') $activeFilterCount++;

$rejQueryParams = [
    'search'     => $search,
    'course_id'  => $courseId,
    'centre_id'  => $centreId,
    'date_range' => $dateRange,
    'limit'      => $limit,
];
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Rejected Students — ACESD Admin</title>
    <style>
        .inq-avatar { width:36px; height:36px; border-radius:50%; object-fit:cover; background:linear-gradient(135deg,#9f1239,#e11d48); display:flex; align-items:center; justify-content:center; color:#fff; font-weight:800; font-size:.8rem; flex-shrink:0; border:2px solid #fecdd3; }
        .course-chip { display:inline-block; background:#f1f5f9; color:#334155; border-radius:999px; padding:2px 8px; font-size:.67rem; font-weight:600; margin:2px 2px 2px 0; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(adminUrl('students/rejected.php')) ?>"
         data-reset-url="<?= e(adminUrl('students/rejected.php')) ?>"
         data-default-status=""
         data-default-limit="25">

    <?php if ($flashOk !== ''): ?>
        <div class="alert alert-success rounded-2xl flex flex-wrap items-center justify-between gap-2 mb-4" role="alert">
            <span><i class="fas fa-check-circle mr-1"></i> <?= e($flashOk) ?></span>
            <a href="inquiries.php" class="btn btn-sm btn-outline-success">Open Pending Inquiries</a>
        </div>
    <?php endif; ?>
    <?php if ($flashErr !== ''): ?>
        <div class="alert alert-danger rounded-2xl mb-4" role="alert"><i class="fas fa-exclamation-triangle mr-1"></i> <?= e($flashErr) ?></div>
    <?php endif; ?>

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $centreOpts = '<option value="0">All Institutes</option>';
    foreach ($centres as $ct) {
        $sel = $centreId === (int)$ct['id'] ? ' selected' : '';
        $centreOpts .= '<option value="' . (int)$ct['id'] . '"' . $sel . '>' . e($ct['centre_name']) . '</option>';
    }
    $courseOpts = '<option value="0">All Courses</option>';
    foreach ($courses as $c) {
        $sel = $courseId === (int)$c['id'] ? ' selected' : '';
        $courseOpts .= '<option value="' . (int)$c['id'] . '"' . $sel . '>' . e($c['title']) . '</option>';
    }
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Institute / Centre</label>
                <select id="mvFilterCentre">' . $centreOpts . '</select>
            </div>
            <div class="mv-filter-field">
                <label>Course</label>
                <select id="mvFilterCourse">' . $courseOpts . '</select>
            </div>
            <div class="mv-filter-field">
                <label>Date Range</label>
                <select id="mvFilterDateRange">
                    <option value="all"' . ($dateRange === 'all' ? ' selected' : '') . '>All Time</option>
                    <option value="today"' . ($dateRange === 'today' ? ' selected' : '') . '>Today</option>
                    <option value="week"' . ($dateRange === 'week' ? ' selected' : '') . '>Week</option>
                    <option value="month"' . ($dateRange === 'month' ? ' selected' : '') . '>Month</option>
                </select>
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => 'Rejected Inquiries',
        'back_url'            => adminUrl('students/inquiries.php'),
        'action_html'         => '<a href="inquiries.php" class="mv-add-btn"><i class="fa-solid fa-inbox"></i><span>Pending</span></a>',
        'form_action'         => 'rejected.php',
        'search'              => $search,
        'search_placeholder'  => 'Search app no, name, mobile, email…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Rejected Student Inquiries',
        'description' => 'Review declined applications across institutes with rejection notes and one-click reopen support.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Student Management', 'url' => adminUrl('students/index.php')],
            ['label' => 'Rejected Inquiries'],
        ],
        'actions'     => '<a href="inquiries.php" class="btn btn-outline"><i class="fa-solid fa-inbox text-sky-600"></i><span>Pending (' . (int)($stats['Pending'] ?? 0) . ')</span></a><a href="index.php" class="btn btn-primary"><i class="fa-solid fa-users"></i><span>All Students</span></a>',
    ]) ?>

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($rejKpiCards, 'listingKpiGrid', 'booking-kpi-grid--3') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="rejected.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Application no, name, mobile, email…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="centre_id" class="fbc-select" data-mobile-sync="mvFilterCentre" title="Institute / Centre">
            <option value="0">All Institutes</option>
            <?php foreach ($centres as $ct): ?>
                <option value="<?= (int)$ct['id'] ?>" <?= $centreId === (int)$ct['id'] ? 'selected' : '' ?>>
                    <?= e($ct['centre_name']) ?> (<?= e($ct['centre_code'] ?? '') ?>)
                </option>
            <?php endforeach; ?>
        </select>

        <select name="course_id" class="fbc-select" data-mobile-sync="mvFilterCourse" title="Course">
            <option value="0">All Courses</option>
            <?php foreach ($courses as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $courseId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option>
            <?php endforeach; ?>
        </select>

        <select name="date_range" class="fbc-select" data-mobile-sync="mvFilterDateRange" title="Date Range">
            <option value="all" <?= $dateRange === 'all' ? 'selected' : '' ?>>All Time</option>
            <option value="today" <?= $dateRange === 'today' ? 'selected' : '' ?>>Today</option>
            <option value="week" <?= $dateRange === 'week' ? 'selected' : '' ?>>This Week</option>
            <option value="month" <?= $dateRange === 'month' ? 'selected' : '' ?>>This Month</option>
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

    <!-- Rejected Inquiries Listing -->
    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader('Rejected Inquiries', $total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Rejected Inquiries Found',
                'Rejected student inquiries across institutes appear here with rejection notes and a one-click Reopen action.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-user-times'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Application &amp; Student</th>
                            <th class="col-priority-2">Institute &amp; Source</th>
                            <th class="col-priority-3">Courses</th>
                            <th class="col-priority-2">Rejection Reason</th>
                            <th class="col-priority-3">Rejected On</th>
                            <th class="table-col-actions text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row):
                            $initials  = strtoupper(mb_substr((string)$row['full_name'], 0, 1));
                            $reasonTxt = trim((string)($row['admin_notes'] ?? ''));
                            $rejDate   = !empty($row['reviewed_at']) ? date('d M Y, h:i A', strtotime((string)$row['reviewed_at'])) : date('d M Y', strtotime((string)$row['created_at']));
                            $revName   = trim((string)($row['reviewer_institute_username'] ?? $row['reviewer_name'] ?? ''));
                            $srcLabel  = ucfirst((string)($row['registration_source'] ?? 'self'));
                        ?>
                        <tr>
                            <td>
                                <div class="flex items-center gap-3">
                                    <?php if (!empty($row['profile_photo'])): ?>
                                        <img src="<?= e(resolveUploadUrl('student_photos', (string)$row['profile_photo'])) ?>" alt="" class="inq-avatar" />
                                    <?php else: ?>
                                        <div class="inq-avatar"><?= e($initials) ?></div>
                                    <?php endif; ?>
                                    <div class="min-w-0">
                                        <div class="font-mono text-xs font-bold text-rose-700"><?= e($row['application_no']) ?></div>
                                        <div class="tbl-primary-text truncate"><?= e($row['full_name']) ?></div>
                                        <div class="tbl-sub-text truncate"><?= e($row['mobile']) ?> &bull; <?= e($row['email']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="col-priority-2">
                                <div class="text-xs font-semibold text-slate-800"><?= e($row['centre_name'] ?? 'Main / Unassigned') ?></div>
                                <?php if (!empty($row['centre_code'])): ?>
                                    <div class="font-mono text-[11px] text-sky-700"><?= e($row['centre_code']) ?></div>
                                <?php endif; ?>
                                <span class="badge bg-indigo-50 text-indigo-700 mt-1 text-[11px]"><?= e($srcLabel) ?></span>
                            </td>
                            <td class="col-priority-3">
                                <?php foreach ($row['courses'] ?? [] as $c): ?>
                                    <span class="course-chip"><?= e($c['name']) ?></span>
                                <?php endforeach; ?>
                            </td>
                            <td class="col-priority-2">
                                <div class="text-xs text-rose-800 bg-rose-50 border border-rose-200 rounded-lg px-2.5 py-1.5 max-w-xs">
                                    <?= e($reasonTxt !== '' ? $reasonTxt : 'Rejected without specific note') ?>
                                </div>
                            </td>
                            <td class="col-priority-3">
                                <div class="text-xs font-medium text-slate-700"><?= e($rejDate) ?></div>
                                <?php if ($revName !== ''): ?>
                                    <div class="tbl-sub-text">By <?= e($revName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="table-col-actions text-right">
                                <?php if ($canManage): ?>
                                    <form method="POST" action="rejected.php" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                        <input type="hidden" name="action" value="reopen" />
                                        <input type="hidden" name="inquiry_id" value="<?= (int)$row['id'] ?>" />
                                        <button type="submit" class="btn btn-sm btn-outline-warning" style="border-radius:10px;font-weight:600;">
                                            <i class="fas fa-undo mr-1"></i> Reopen
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="cust-toggle-pill is-inactive">Rejected</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $row):
                    $initials  = strtoupper(mb_substr((string)$row['full_name'], 0, 1));
                    $reasonTxt = trim((string)($row['admin_notes'] ?? ''));
                    $rejDate   = !empty($row['reviewed_at']) ? date('d M Y, h:i A', strtotime((string)$row['reviewed_at'])) : date('d M Y', strtotime((string)$row['created_at']));
                    $revName   = trim((string)($row['reviewer_institute_username'] ?? $row['reviewer_name'] ?? ''));
                    $srcLabel  = ucfirst((string)($row['registration_source'] ?? 'self'));
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <?php if (!empty($row['profile_photo'])): ?>
                                    <img src="<?= e(resolveUploadUrl('student_photos', (string)$row['profile_photo'])) ?>" alt="" class="inq-avatar" />
                                <?php else: ?>
                                    <div class="inq-avatar"><?= e($initials) ?></div>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <div class="mv-card-title truncate"><?= e($row['full_name']) ?></div>
                                    <div class="mv-card-sub truncate"><?= e($row['application_no']) ?> &bull; <?= e($row['mobile']) ?></div>
                                </div>
                            </div>
                            <span class="cust-toggle-pill is-inactive"><i class="fas fa-times-circle"></i> Rejected</span>
                        </div>

                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Institute</span>
                                <span class="mv-meta-val truncate"><?= e($row['centre_name'] ?? 'Main / Direct') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Rejected On</span>
                                <span class="mv-meta-val"><?= e($rejDate) ?></span>
                            </div>
                            <div class="mv-meta-item" style="grid-column:1 / -1;">
                                <span class="mv-meta-label">Reason<?= $revName !== '' ? ' (by ' . e($revName) . ')' : '' ?></span>
                                <span class="mv-meta-val text-rose-700"><?= e($reasonTxt !== '' ? $reasonTxt : 'Rejected without specific note') ?></span>
                            </div>
                            <div class="mv-meta-item" style="grid-column:1 / -1;">
                                <span class="mv-meta-label">Courses (<?= e($srcLabel) ?>)</span>
                                <span class="mv-meta-val">
                                    <?php foreach ($row['courses'] ?? [] as $c): ?><span class="course-chip"><?= e($c['name']) ?></span><?php endforeach; ?>
                                </span>
                            </div>
                        </div>

                        <?php if ($canManage): ?>
                        <div class="mv-card-actions">
                            <form method="POST" action="rejected.php" class="w-full">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                <input type="hidden" name="action" value="reopen" />
                                <input type="hidden" name="inquiry_id" value="<?= (int)$row['id'] ?>" />
                                <button type="submit" class="mv-card-btn mv-card-btn--primary w-full justify-center">
                                    <i class="fas fa-undo"></i> Reopen Inquiry
                                </button>
                            </form>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('rejected.php', $rejQueryParams, $page, $totalPages, $total, $limit, 'listingPaginationWrapper', 'rejected inquiry(ies)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
