<?php
$requiredPermission = 'students_view';
require_once __DIR__ . '/../includes/auth_check.php';

$adminId   = (int)($_SESSION['admin_id'] ?? 0);
$csrf      = ensureCsrfToken();
$canDeleteStudentInq = isMainAdminDeleteEnabled('student_inquiries') && userCanAccess('students_manage');

// ── Handle POST actions ──────────────────────────────────────
$ajaxError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Security token expired. Refresh and try again.']);
            exit;
        }
        $ajaxError = 'Security token expired.';
    } else {
        $action = trim((string)($_POST['action'] ?? ''));

        if ($action === 'accept' && userCanAccess('students_manage')) {
            $iid = (int)($_POST['inquiry_id'] ?? 0);
            $confirmed = !empty($_POST['confirmed']);

            if (!$confirmed) {
                $result = ['success' => false, 'message' => 'Please confirm and verify the applicant details before proceeding.'];
            } else {
                // Normal acceptance always auto-generates Registration & Enrollment numbers inside the DB transaction
                $result = acceptInquiry($iid, $adminId, []);
                if (!empty($result['success'])) {
                    $_SESSION['admin_stu_accepted_flash'] = [
                        'title'           => 'Student Accepted Successfully!',
                        'kicker'          => 'Enrollment Confirmed',
                        'student_db_id'   => (int)($result['student_db_id'] ?? 0),
                        'student_id'      => (string)($result['student_id'] ?? ''),
                        'application_no'  => (string)($result['application_no'] ?? ''),
                        'full_name'       => (string)($result['full_name'] ?? ''),
                        'registration_no' => (string)($result['registration_no'] ?? ''),
                        'enrollment_nos'  => (array)($result['enrollment_nos'] ?? []),
                        'courses'         => (array)($result['courses'] ?? []),
                        'centre_label'    => (string)($result['centre_label'] ?? 'Direct Registration — ACESD'),
                        'photo_url'       => !empty($result['profile_photo']) ? resolveUploadUrl('students', (string)$result['profile_photo']) : '',
                        'status_text'     => 'Active Student',
                    ];
                }
            }
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                while (ob_get_level()) ob_end_clean();
                header('Content-Type: application/json');
                if (!empty($result['success'])) {
                    $result['redirect_url'] = 'index.php';
                }
                echo json_encode($result);
                exit;
            }
            if (!empty($result['success'])) {
                header('Location: index.php', true, 303);
            } else {
                header('Location: inquiries.php?error=' . urlencode((string)($result['message'] ?? 'Error')));
            }
            exit;
        }

        if ($action === 'reject' && userCanAccess('students_manage')) {
            $iid    = (int)($_POST['inquiry_id'] ?? 0);
            $reason = trim((string)($_POST['reason'] ?? ''));
            $result = rejectInquiry($iid, $adminId, $reason);
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                while (ob_get_level()) ob_end_clean();
                header('Content-Type: application/json');
                echo json_encode($result);
                exit;
            }
            header('Location: inquiries.php?' . ($result['success'] ? 'rejected=1' : 'error=' . urlencode($result['message'] ?? 'Error')));
            exit;
        }

        if ($action === 'reopen' && userCanAccess('students_manage')) {
            $iid    = (int)($_POST['inquiry_id'] ?? 0);
            $result = reopenInquiry($iid, $adminId);
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                while (ob_get_level()) ob_end_clean();
                header('Content-Type: application/json');
                echo json_encode($result);
                exit;
            }
            header('Location: inquiries.php?' . ($result['success'] ? 'reopened=1' : 'error=' . urlencode($result['message'] ?? 'Error')));
            exit;
        }

        if ($action === 'delete') {
            $iid   = (int)($_POST['inquiry_id'] ?? 0);
            $actor = currentAdminDeleteActor();
            $auth  = canDeleteRecord('student_inquiries', $actor, $iid);
            if (!$auth['allowed']) {
                logDeniedDeletionAttempt('student_inquiries', $iid, $auth['reason'], $actor);
                $result = ['success' => false, 'message' => $auth['reason']];
            } else {
                $result = deleteStudentInquiry($iid, $adminId, 0);
            }
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                while (ob_get_level()) ob_end_clean();
                http_response_code(!empty($result['success']) ? 200 : ($auth['allowed'] ? 400 : $auth['code']));
                header('Content-Type: application/json');
                echo json_encode($result);
                exit;
            }
            header('Location: inquiries.php?' . (!empty($result['success']) ? 'deleted=1' : 'error=' . urlencode((string)($result['message'] ?? 'Error'))));
            exit;
        }
    }
}

// ── Filters & pagination ─────────────────────────────────────
$page     = max(1, (int)($_GET['page']   ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 25);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 25;
$search   = trim((string)($_GET['search']    ?? ''));
$status   = trim((string)($_GET['status']    ?? 'Pending'));
$courseId = (int)($_GET['course_id'] ?? 0);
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
    'status'    => $status,
    'course_id' => $courseId,
    'date_from' => $dateFrom,
    'date_to'   => $dateTo,
];

$list       = listInquiries($filters, $page, $limit);
$stats      = getInquiryStats();
$courses    = getAllCourses();
$totalPages = $list['total'] > 0 ? (int)ceil($list['total'] / $limit) : 1;

$totalInqCount = (int)array_sum($stats);
$inqKpiCards = [
    [
        'kpi_key'    => 'all',
        'label'      => 'Total Inquiries',
        'value'      => $totalInqCount,
        'sub'        => 'All applications',
        'icon'       => 'fa-solid fa-inbox',
        'icon_class' => 'icon-navy',
        'tone'       => 'navy',
        'selected'   => ($status === 'all'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'all',
    ],
    [
        'kpi_key'    => 'pending',
        'label'      => 'Pending',
        'value'      => (int)($stats['Pending'] ?? 0),
        'sub'        => 'Awaiting review',
        'icon'       => 'fa-solid fa-clock',
        'icon_class' => 'icon-amber',
        'tone'       => 'amber',
        'pulse'      => ((int)($stats['Pending'] ?? 0) > 0),
        'selected'   => ($status === 'Pending'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'Pending',
    ],
    [
        'kpi_key'    => 'accepted',
        'label'      => 'Accepted',
        'value'      => (int)($stats['Accepted'] ?? 0),
        'sub'        => 'Approved enrollments',
        'icon'       => 'fa-solid fa-circle-check',
        'icon_class' => 'icon-emerald',
        'tone'       => 'emerald',
        'selected'   => ($status === 'Accepted'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'Accepted',
    ],
    [
        'kpi_key'    => 'rejected',
        'label'      => 'Rejected',
        'value'      => (int)($stats['Rejected'] ?? 0),
        'sub'        => 'Declined applications',
        'icon'       => 'fa-solid fa-circle-xmark',
        'icon_class' => 'icon-rose',
        'tone'       => 'rose',
        'selected'   => ($status === 'Rejected'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'Rejected',
    ],
];

$inqMvPills = [
    [
        'label'      => 'All',
        'count'      => $totalInqCount,
        'active'     => ($status === 'all'),
        'filter_key' => 'status',
        'filter_val' => 'all',
    ],
    [
        'label'      => 'Pending',
        'count'      => (int)($stats['Pending'] ?? 0),
        'active'     => ($status === 'Pending'),
        'filter_key' => 'status',
        'filter_val' => 'Pending',
    ],
    [
        'label'      => 'Accepted',
        'count'      => (int)($stats['Accepted'] ?? 0),
        'active'     => ($status === 'Accepted'),
        'filter_key' => 'status',
        'filter_val' => 'Accepted',
    ],
    [
        'label'      => 'Rejected',
        'count'      => (int)($stats['Rejected'] ?? 0),
        'active'     => ($status === 'Rejected'),
        'filter_key' => 'status',
        'filter_val' => 'Rejected',
    ],
];

$activeFilterCount = 0;
if ($search !== '') $activeFilterCount++;
if ($status !== 'Pending') $activeFilterCount++;
if ($courseId > 0) $activeFilterCount++;
if ($dateRange !== 'all') $activeFilterCount++;

$inqQueryParams = [
    'search'     => $search,
    'status'     => $status,
    'course_id'  => $courseId,
    'date_range' => $dateRange,
    'limit'      => $limit,
];

// Flash messages
$flashSuccess = '';
$flashError   = '';
if (!empty($_GET['accepted']))  $flashSuccess = 'Registration accepted. Student ID: ' . htmlspecialchars($_GET['sid'] ?? '');
if (!empty($_GET['rejected']))  $flashSuccess = 'Registration rejected.';
if (!empty($_GET['reopened']))  $flashSuccess = 'Inquiry reopened successfully.';
if (!empty($_GET['deleted']))   $flashSuccess = 'Student inquiry deleted permanently.';
if (!empty($_GET['error']))     $flashError   = htmlspecialchars($_GET['error']);
if ($ajaxError)                 $flashError   = $ajaxError;

$canManage = userCanAccess('students_manage');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <style>
        .inq-avatar { width:36px; height:36px; border-radius:50%; object-fit:cover; background:linear-gradient(135deg,#002d54,#0284c7); display:flex; align-items:center; justify-content:center; color:#fff; font-weight:800; font-size:.8rem; flex-shrink:0; border:2px solid #e2e8f0; }
        .course-chip { display:inline-block; background:#f1f5f9; color:#334155; border-radius:999px; padding:2px 8px; font-size:.68rem; font-weight:600; margin:2px 2px 2px 0; }
        .more-chip { background:#e0f2fe; color:#0369a1; cursor:pointer; }
        .action-btn { display:inline-flex; align-items:center; gap:5px; padding:6px 11px; border-radius:8px; font-size:.75rem; font-weight:600; text-decoration:none; border:none; cursor:pointer; transition:all .15s; white-space:nowrap; }
        .ab-view   { background:#e0f2fe; color:#0369a1; }
        .ab-accept { background:rgba(16,185,129,.12); color:#047857; }
        .ab-reject { background:#fee2e2; color:#b91c1c; }
        .ab-reopen { background:rgba(245,158,11,.12); color:#b45309; }
        .ab-stu    { background:rgba(6,182,212,.1); color:#0e7490; }
        .action-btn:hover { filter:brightness(.94); transform:translateY(-1px); }
        .action-btn:disabled { opacity:.5; pointer-events:none; }
        /* Modal */
        .inq-modal { display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,.45); backdrop-filter:blur(4px); align-items:center; justify-content:center; }
        .inq-modal.open { display:flex; }
        .inq-modal-box { background:#fff; border-radius:24px; padding:2rem; max-width:480px; width:94%; box-shadow:0 24px 60px rgba(0,0,0,.2); max-height:90vh; overflow-y:auto; }
        .modal-info-row { display:flex; justify-content:space-between; align-items:flex-start; padding:8px 0; border-bottom:1px solid #f1f5f9; font-size:.83rem; }
        .modal-info-row:last-child { border-bottom:0; }
        .modal-info-label { color:#94a3b8; font-weight:700; font-size:.72rem; text-transform:uppercase; letter-spacing:.06em; flex-shrink:0; margin-right:12px; }
        .modal-info-val { font-weight:600; text-align:right; }
        .grade-select { border:1px solid #e5e7eb; border-radius:10px; padding:10px 13px; width:100%; font-size:.88rem; }
        .grade-select:focus { outline:none; border-color:#0284c7; box-shadow:0 0 0 3px rgba(2,132,199,.15); }
    </style>
</head>
<body>
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="overlay" id="overlay"></div>

<div class="main-content" id="mainContent">
    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(adminUrl('students/inquiries.php')) ?>"
         data-reset-url="<?= e(adminUrl('students/inquiries.php')) ?>"
         data-default-status="Pending"
         data-default-limit="25">

    <?php if ($flashSuccess): ?>
        <div class="alert flex items-center gap-2 mb-3" style="border-radius:14px;border:1px solid #bbf7d0;background:#f0fdf4;color:#166534;font-weight:600;padding:12px 16px;">
            <i class="fas fa-check-circle"></i> <?= $flashSuccess ?>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert flex items-center gap-2 mb-3" style="border-radius:14px;border:1px solid #fecaca;background:#fef2f2;color:#991b1b;font-weight:600;padding:12px 16px;">
            <i class="fas fa-exclamation-circle"></i> <?= $flashError ?>
        </div>
    <?php endif; ?>

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $courseOptsHtml = '<option value="0">All Courses</option>';
    foreach ($courses as $c) {
        $sel = $courseId === (int)$c['id'] ? ' selected' : '';
        $courseOptsHtml .= '<option value="' . (int)$c['id'] . '"' . $sel . '>' . htmlspecialchars($c['name']) . '</option>';
    }
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Course</label>
                <select id="mvFilterCourse">' . $courseOptsHtml . '</select>
            </div>
            <div class="mv-filter-field">
                <label>Date Range</label>
                <select id="mvFilterDateRange">
                    <option value="all"' . ($dateRange === 'all' ? ' selected' : '') . '>All Time</option>
                    <option value="today"' . ($dateRange === 'today' ? ' selected' : '') . '>Today</option>
                    <option value="week"' . ($dateRange === 'week' ? ' selected' : '') . '>This Week</option>
                    <option value="month"' . ($dateRange === 'month' ? ' selected' : '') . '>This Month</option>
                </select>
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => 'Registration Inquiries',
        'back_url'            => adminUrl('students/index.php'),
        'action_html'         => '<a href="rejected.php" class="mv-add-btn" title="Rejected Inquiries"><i class="fa-solid fa-user-times"></i><span>Rejected (' . (int)($stats['Rejected'] ?? 0) . ')</span></a>',
        'form_action'         => 'inquiries.php',
        'search'              => $search,
        'search_placeholder'  => 'Search app no, name, email, mobile…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $inqMvPills,
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Registration Inquiries',
        'description' => 'Review and manage student registration applications submitted from website & centres.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Student Management', 'url' => adminUrl('students/index.php')],
            ['label' => 'Inquiries'],
        ],
        'actions'     => '<a href="rejected.php" class="btn btn-outline"><i class="fa-solid fa-user-times text-rose-600"></i><span>Rejected (' . (int)($stats['Rejected'] ?? 0) . ')</span></a>',
    ]) ?>

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($inqKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="inquiries.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= htmlspecialchars($search) ?>" placeholder="Search application no, name, email or mobile…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="status" class="fbc-select" data-default="Pending" title="Inquiry Status">
            <option value="all"      <?= $status === 'all'      ? 'selected' : '' ?>>All Status</option>
            <option value="Pending"  <?= $status === 'Pending'  ? 'selected' : '' ?>>Pending</option>
            <option value="Accepted" <?= $status === 'Accepted' ? 'selected' : '' ?>>Accepted</option>
            <option value="Rejected" <?= $status === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
        </select>

        <div class="fbc-actions">
            <button type="button" class="fbc-btn fbc-adv-toggle" id="advFilterToggleBtn" aria-expanded="false" aria-controls="advFilterPanel" title="More Filters">
                <i class="fa-solid fa-sliders"></i> <span>Filters</span>
            </button>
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

        <div class="fbc-adv-panel" id="advFilterPanel">
            <select name="course_id" class="fbc-select" data-mobile-sync="mvFilterCourse" title="Course">
                <option value="0">All Courses</option>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $courseId === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                <?php endforeach; ?>
            </select>

            <select name="date_range" class="fbc-select" data-mobile-sync="mvFilterDateRange" title="Date Range">
                <option value="all"   <?= $dateRange === 'all'   ? 'selected' : '' ?>>All Time</option>
                <option value="today" <?= $dateRange === 'today' ? 'selected' : '' ?>>Today</option>
                <option value="week"  <?= $dateRange === 'week'  ? 'selected' : '' ?>>This Week</option>
                <option value="month" <?= $dateRange === 'month' ? 'selected' : '' ?>>This Month</option>
            </select>
        </div>
    </form>

    <!-- Listing Section -->
    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader('Student Applications', (int)$list['total'], 'totalRecordsPill') ?>

        <?php if (empty($list['rows'])): ?>
            <?= renderListingEmptyState(
                'No Registration Inquiries',
                'There are currently no applications matching your search or filter criteria.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-inbox'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <th>Applicant</th>
                            <th class="col-priority-2">Institute</th>
                            <th class="col-priority-2">Course</th>
                            <th class="col-priority-3">Date</th>
                            <th>Status</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($list['rows'] as $idx => $row):
                        $srNo     = (($page - 1) * $limit) + $idx + 1;
                        $iid      = (int)$row['id'];
                        $appNo    = htmlspecialchars($row['application_no'] ?? '');
                        $name     = htmlspecialchars($row['full_name'] ?? 'N/A');
                        $email    = htmlspecialchars($row['email'] ?? '');
                        $mobile   = htmlspecialchars($row['mobile'] ?? '');
                        $rowStatus = $row['status'] ?? 'Pending';
                        $photo    = !empty($row['profile_photo']) ? resolveUploadUrl('students', (string)$row['profile_photo']) : '';
                        $initials = strtoupper(mb_substr($row['full_name'] ?? 'A', 0, 1));
                        $pillCls  = $rowStatus === 'Accepted' ? 'is-active' : ($rowStatus === 'Rejected' ? 'is-inactive' : 'is-warning');
                        $pillIcon = $rowStatus === 'Accepted' ? 'fa-check-circle' : ($rowStatus === 'Rejected' ? 'fa-times-circle' : 'fa-clock');
                        $rowCourses = $row['courses'] ?? [];
                        $submittedDate = !empty($row['created_at']) ? date('d M Y', strtotime($row['created_at'])) : ($row['registration_date'] ?? 'N/A');
                        $coursesJson = htmlspecialchars(json_encode(array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name']], $rowCourses)), ENT_QUOTES);
                    ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]" title="App: <?= $appNo ?> | Source: <?= htmlspecialchars(ucfirst((string)($row['registration_source'] ?? 'self'))) ?>"><?= $srNo ?></td>
                            <td title="<?= htmlspecialchars(($row['full_name'] ?? 'N/A') . ($appNo ? ' (' . $appNo . ')' : '') . ($email ? ' | ' . $email : '') . ($mobile ? ' | ' . $mobile : '')) ?>">
                                <a href="inquiry_view.php?id=<?= $iid ?>" class="font-semibold text-[#082038] hover:text-sky-700 no-underline hover:underline"><?= $name ?></a>
                            </td>
                            <td class="col-priority-2" title="<?= htmlspecialchars((string)($row['centre_name'] ?? 'Self / Direct') . (!empty($row['centre_code']) ? ' (' . $row['centre_code'] . ')' : '')) ?>">
                                <?= htmlspecialchars((string)($row['centre_name'] ?? 'Direct')) ?>
                            </td>
                            <td class="col-priority-2" title="<?= htmlspecialchars(implode(', ', array_column($rowCourses, 'name'))) ?>">
                                <?php if (empty($rowCourses)): ?>
                                    <span class="text-xs text-slate-400">—</span>
                                <?php elseif (count($rowCourses) === 1): ?>
                                    <span class="cell-ellipsis"><?= htmlspecialchars($rowCourses[0]['name']) ?></span>
                                <?php else: ?>
                                    <button type="button" class="course-chip more-chip" onclick="showCoursesModal(<?= $coursesJson ?>)">
                                        <?= htmlspecialchars($rowCourses[0]['name']) ?> +<?= count($rowCourses) - 1 ?>
                                    </button>
                                <?php endif; ?>
                            </td>
                            <td class="col-priority-3 text-xs text-slate-600"><?= htmlspecialchars($submittedDate) ?></td>
                            <td>
                                <span class="cust-toggle-pill <?= $pillCls ?>"><?= htmlspecialchars($rowStatus) ?></span>
                            </td>
                            <td class="table-col-actions text-right">
                                <?php
                                $inqCentreLabel = !empty($row['centre_name'])
                                    ? ((string)$row['centre_name'] . (!empty($row['centre_code']) ? ' (' . (string)$row['centre_code'] . ')' : ''))
                                    : 'Direct Registration — ACESD';
                                $inqItems = '<a href="inquiry_view.php?id=' . $iid . '" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Application</span></a>';
                                if ($rowStatus === 'Pending' && $canManage) {
                                    $inqRowJson = htmlspecialchars(json_encode([
                                        'id'        => $iid,
                                        'app_no'    => $row['application_no'] ?? '',
                                        'name'      => $row['full_name'] ?? '',
                                        'email'     => $row['email'] ?? '',
                                        'mobile'    => $row['mobile'] ?? '',
                                        'institute' => $inqCentreLabel,
                                        'status'    => $rowStatus,
                                        'courses'   => array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name']], $rowCourses),
                                    ]), ENT_QUOTES);
                                    $inqItems .= '<div class="action-dropdown-divider"></div>';
                                    $inqItems .= '<button type="button" class="action-dropdown-item success btn-accept" data-row="' . $inqRowJson . '"><i class="fas fa-check"></i> <span>Accept Inquiry</span></button>';
                                    $inqItems .= '<button type="button" class="action-dropdown-item danger btn-reject" data-id="' . $iid . '" data-name="' . htmlspecialchars($row['full_name'] ?? '', ENT_QUOTES) . '"><i class="fas fa-times"></i> <span>Reject Inquiry</span></button>';
                                } elseif ($rowStatus === 'Accepted' && !empty($row['approved_student_id'])) {
                                    $inqItems .= '<a href="view.php?id=' . (int)$row['approved_student_id'] . '" class="action-dropdown-item view"><i class="fas fa-user-graduate"></i> <span>View Student Profile</span></a>';
                                } elseif ($rowStatus === 'Accepted') {
                                    $inqItems .= '<a href="index.php?search=' . urlencode((string)($row['mobile'] ?? '')) . '" class="action-dropdown-item view"><i class="fas fa-user-graduate"></i> <span>View Student</span></a>';
                                } elseif ($rowStatus === 'Rejected' && $canManage) {
                                    $inqItems .= '<button type="button" class="action-dropdown-item warning btn-reopen" data-id="' . $iid . '" data-name="' . htmlspecialchars($row['full_name'] ?? '', ENT_QUOTES) . '"><i class="fas fa-redo"></i> <span>Reopen Inquiry</span></button>';
                                }
                                if ($canDeleteStudentInq) {
                                    $inqItems .= '<div class="action-dropdown-divider"></div><button type="button" class="action-dropdown-item danger" data-acesd-delete="1" data-entity="student_inquiries" data-id="' . $iid . '" data-label="' . e((string)($row['full_name'] ?? 'Inquiry')) . '"><i class="fas fa-trash"></i> <span>Delete Inquiry</span></button>';
                                }
                                echo renderListingActionMenuWrap($inqItems);
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($list['rows'] as $idx => $row):
                    $srNo     = (($page - 1) * $limit) + $idx + 1;
                    $iid      = (int)$row['id'];
                    $appNo    = htmlspecialchars($row['application_no'] ?? '');
                    $name     = htmlspecialchars($row['full_name'] ?? 'N/A');
                    $email    = htmlspecialchars($row['email'] ?? '');
                    $mobile   = htmlspecialchars($row['mobile'] ?? '');
                    $rowStatus = $row['status'] ?? 'Pending';
                    $photo    = !empty($row['profile_photo']) ? resolveUploadUrl('students', (string)$row['profile_photo']) : '';
                    $initials = strtoupper(mb_substr($row['full_name'] ?? 'A', 0, 1));
                    $pillCls  = $rowStatus === 'Accepted' ? 'is-active' : ($rowStatus === 'Rejected' ? 'is-inactive' : 'is-warning');
                    $pillIcon = $rowStatus === 'Accepted' ? 'fa-check-circle' : ($rowStatus === 'Rejected' ? 'fa-times-circle' : 'fa-clock');
                    $rowCourses = $row['courses'] ?? [];
                    $submittedDate = !empty($row['created_at']) ? date('d M Y', strtotime($row['created_at'])) : ($row['registration_date'] ?? 'N/A');
                    $coursesJson = htmlspecialchars(json_encode(array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name']], $rowCourses)), ENT_QUOTES);
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <?php if ($photo): ?>
                                    <img src="<?= $photo ?>" alt="" class="inq-avatar">
                                <?php else: ?>
                                    <div class="inq-avatar"><?= htmlspecialchars($initials) ?></div>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                        <a href="inquiry_view.php?id=<?= $iid ?>" class="mv-card-title truncate no-underline block"><?= $name ?></a>
                                    </div>
                                    <div class="mv-card-sub truncate"><?= $email ?: ($mobile ?: '—') ?></div>
                                </div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>">
                                <i class="fas <?= $pillIcon ?>"></i> <?= htmlspecialchars($rowStatus) ?>
                            </span>
                        </div>

                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Contact</span>
                                <span class="mv-meta-val"><?= $mobile ?: '—' ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Submitted</span>
                                <span class="mv-meta-val"><?= htmlspecialchars($submittedDate) ?></span>
                            </div>
                            <div class="mv-meta-item" style="grid-column:1 / -1;">
                                <span class="mv-meta-label">Courses</span>
                                <span class="mv-meta-val">
                                    <?php if (empty($rowCourses)): ?>
                                        —
                                    <?php elseif (count($rowCourses) <= 2): ?>
                                        <?php foreach ($rowCourses as $c): ?><span class="course-chip"><?= htmlspecialchars($c['name']) ?></span><?php endforeach; ?>
                                    <?php else: ?>
                                        <?php foreach (array_slice($rowCourses, 0, 2) as $c): ?><span class="course-chip"><?= htmlspecialchars($c['name']) ?></span><?php endforeach; ?>
                                        <span class="course-chip more-chip" onclick="showCoursesModal(<?= $coursesJson ?>)">+<?= count($rowCourses) - 2 ?> more</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>

                        <div class="mv-card-actions justify-end">
                            <?php
                            $inqCentreLabelM = !empty($row['centre_name'])
                                ? ((string)$row['centre_name'] . (!empty($row['centre_code']) ? ' (' . (string)$row['centre_code'] . ')' : ''))
                                : 'Direct Registration — ACESD';
                            $inqMobItems = '<a href="inquiry_view.php?id=' . $iid . '" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Application</span></a>';
                            if ($rowStatus === 'Pending' && $canManage) {
                                $inqRowJsonM = htmlspecialchars(json_encode([
                                    'id'        => $iid,
                                    'app_no'    => $row['application_no'] ?? '',
                                    'name'      => $row['full_name'] ?? '',
                                    'email'     => $row['email'] ?? '',
                                    'mobile'    => $row['mobile'] ?? '',
                                    'institute' => $inqCentreLabelM,
                                    'status'    => $rowStatus,
                                    'courses'   => array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name']], $rowCourses),
                                ]), ENT_QUOTES);
                                $inqMobItems .= '<div class="action-dropdown-divider"></div>';
                                $inqMobItems .= '<button type="button" class="action-dropdown-item success btn-accept" data-row="' . $inqRowJsonM . '"><i class="fas fa-check"></i> <span>Accept Inquiry</span></button>';
                                $inqMobItems .= '<button type="button" class="action-dropdown-item danger btn-reject" data-id="' . $iid . '" data-name="' . htmlspecialchars($row['full_name'] ?? '', ENT_QUOTES) . '"><i class="fas fa-times"></i> <span>Reject Inquiry</span></button>';
                            } elseif ($rowStatus === 'Accepted' && !empty($row['approved_student_id'])) {
                                $inqMobItems .= '<a href="view.php?id=' . (int)$row['approved_student_id'] . '" class="action-dropdown-item view"><i class="fas fa-user-graduate"></i> <span>View Student Profile</span></a>';
                            } elseif ($rowStatus === 'Accepted') {
                                $inqMobItems .= '<a href="index.php?search=' . urlencode((string)($row['mobile'] ?? '')) . '" class="action-dropdown-item view"><i class="fas fa-user-graduate"></i> <span>View Student</span></a>';
                            } elseif ($rowStatus === 'Rejected' && $canManage) {
                                $inqMobItems .= '<button type="button" class="action-dropdown-item warning btn-reopen" data-id="' . $iid . '" data-name="' . htmlspecialchars($row['full_name'] ?? '', ENT_QUOTES) . '"><i class="fas fa-redo"></i> <span>Reopen Inquiry</span></button>';
                            }
                            if ($canDeleteStudentInq) {
                                $inqMobItems .= '<div class="action-dropdown-divider"></div><button type="button" class="action-dropdown-item danger" data-acesd-delete="1" data-entity="student_inquiries" data-id="' . $iid . '" data-label="' . e((string)($row['full_name'] ?? 'Inquiry')) . '"><i class="fas fa-trash"></i> <span>Delete Inquiry</span></button>';
                            }
                            echo renderListingActionMenuWrap($inqMobItems);
                            ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('inquiries.php', $inqQueryParams, $page, $totalPages, (int)$list['total'], $limit, 'listingPaginationWrapper', 'application(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</div>

<!-- Accept Modal (Simplified: Auto-generates Registration & Enrollment Numbers) -->
<div class="inq-modal" id="acceptModal" role="dialog" aria-modal="true" aria-labelledby="acceptModalTitle">
    <div class="inq-modal-box">
        <div style="text-align:center;margin-bottom:1.2rem;">
            <div style="width:52px;height:52px;background:rgba(16,185,129,.12);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 10px;">
                <i class="fas fa-check-circle" style="font-size:1.3rem;color:#047857;"></i>
            </div>
            <h5 id="acceptModalTitle" class="font-bold mb-1">Accept Student Registration</h5>
            <p class="text-slate-500 text-xs mb-0">Registration number will be generated automatically. Enrollment number will be assigned when the certificate is generated.</p>
        </div>
        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:1rem;margin-bottom:1rem;">
            <div class="modal-info-row"><span class="modal-info-label">Applicant</span><span class="modal-info-val" id="acc-name"></span></div>
            <div class="modal-info-row"><span class="modal-info-label">Application Ref.</span><span class="modal-info-val font-mono" id="acc-appno" style="color:#1C5973;"></span></div>
            <div class="modal-info-row"><span class="modal-info-label">Institute</span><span class="modal-info-val" id="acc-institute"></span></div>
            <div class="modal-info-row" style="border-bottom:0;"><span class="modal-info-label">Course(s)</span><span class="modal-info-val" id="acc-courses"></span></div>
        </div>
        <div style="display:flex;align-items:center;gap:9px;background:#f0f9ff;border:1px solid #bae6fd;border-radius:10px;padding:9px 12px;margin-bottom:1rem;font-size:.78rem;color:#0c4a6e;">
            <i class="fas fa-wand-magic-sparkles" style="color:#0284c7;flex-shrink:0;"></i>
            <span>Registration number is generated automatically on approval. Enrollment number is assigned when the certificate is generated.</span>
        </div>
        <div class="mb-3">
            <label for="acc-confirm-check" id="acc-confirm-box" style="display:flex;align-items:flex-start;gap:11px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:11px 13px;cursor:pointer;transition:all .2s ease;user-select:none;">
                <input type="checkbox" id="acc-confirm-check" style="margin-top:2px;width:17px;height:17px;accent-color:#059669;cursor:pointer;flex-shrink:0;">
                <div>
                    <div style="font-size:.83rem;font-weight:700;color:#1e293b;line-height:1.35;">I confirm and verify the applicant details</div>
                    <div style="font-size:.72rem;color:#64748b;margin-top:2px;">This creates an official active student record in All Students.</div>
                </div>
            </label>
        </div>
        <form id="acceptForm" method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="action" value="accept">
            <input type="hidden" name="inquiry_id" id="acc-inquiry-id">
            <input type="hidden" name="confirmed" id="acc-confirmed-hidden" value="0">
            <div class="flex gap-2 justify-center">
                <button type="button" onclick="closeModal('acceptModal')" style="padding:10px 20px;border-radius:10px;background:#f3f4f6;border:none;font-weight:600;cursor:pointer;">Cancel</button>
                <button type="submit" id="acc-submit-btn" style="padding:10px 22px;border-radius:10px;background:linear-gradient(135deg,#10b981,#059669);border:none;color:#fff;font-weight:700;cursor:pointer;">
                    <i class="fas fa-check mr-1"></i> Accept Student
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Reject Modal -->
<div class="inq-modal" id="rejectModal">
    <div class="inq-modal-box">
        <div style="text-align:center;margin-bottom:1.2rem;">
            <div style="width:52px;height:52px;background:#fee2e2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 10px;">
                <i class="fas fa-times-circle" style="font-size:1.3rem;color:#b91c1c;"></i>
            </div>
            <h5 class="font-bold mb-1">Reject Application</h5>
            <p class="text-slate-500 text-xs mb-0">Rejecting: <strong id="rej-name"></strong></p>
        </div>
        <div class="mb-3">
            <label style="display:block;font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:#002d54;margin-bottom:6px;">Reason (Optional)</label>
            <textarea id="rej-reason" rows="3" placeholder="Enter rejection reason…" style="width:100%;border:1px solid #e5e7eb;border-radius:10px;padding:9px 12px;font-size:.88rem;resize:vertical;"></textarea>
        </div>
        <form id="rejectForm" method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="inquiry_id" id="rej-inquiry-id">
            <input type="hidden" name="reason" id="rej-reason-hidden">
            <div class="flex gap-2 justify-center">
                <button type="button" onclick="closeModal('rejectModal')" style="padding:10px 20px;border-radius:10px;background:#f3f4f6;border:none;font-weight:600;cursor:pointer;">Cancel</button>
                <button type="submit" id="rej-submit-btn" style="padding:10px 22px;border-radius:10px;background:linear-gradient(135deg,#ef4444,#b91c1c);border:none;color:#fff;font-weight:700;cursor:pointer;">
                    <i class="fas fa-times mr-1"></i> Reject Application
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Reopen Modal -->
<div class="inq-modal" id="reopenModal">
    <div class="inq-modal-box" style="max-width:400px;">
        <div style="text-align:center;margin-bottom:1.2rem;">
            <div style="width:52px;height:52px;background:rgba(245,158,11,.12);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 10px;">
                <i class="fas fa-redo" style="font-size:1.3rem;color:#b45309;"></i>
            </div>
            <h5 class="font-bold mb-1">Reopen Inquiry</h5>
            <p class="text-slate-500 text-xs mb-0">Reopen rejected application for <strong id="reopen-name"></strong>?</p>
        </div>
        <form id="reopenForm" method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="action" value="reopen">
            <input type="hidden" name="inquiry_id" id="reopen-inquiry-id">
            <div class="flex gap-2 justify-center">
                <button type="button" onclick="closeModal('reopenModal')" style="padding:10px 20px;border-radius:10px;background:#f3f4f6;border:none;font-weight:600;cursor:pointer;">Cancel</button>
                <button type="submit" style="padding:10px 22px;border-radius:10px;background:linear-gradient(135deg,#f59e0b,#d97706);border:none;color:#fff;font-weight:700;cursor:pointer;">
                    <i class="fas fa-redo mr-1"></i> Reopen
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Courses Modal -->
<div class="inq-modal" id="coursesModal">
    <div class="inq-modal-box" style="max-width:360px;">
        <h5 class="font-bold mb-3">All Courses</h5>
        <div id="courses-modal-list"></div>
        <div class="text-center mt-3">
            <button type="button" onclick="closeModal('coursesModal')" style="padding:9px 22px;border-radius:10px;background:#f3f4f6;border:none;font-weight:600;cursor:pointer;">Close</button>
        </div>
    </div>
</div>

<script>
function closeModal(id) {
    document.getElementById(id).classList.remove('open');
}
document.querySelectorAll('.inq-modal').forEach(m => {
    m.addEventListener('click', function(e) { if (e.target === this) this.classList.remove('open'); });
});

document.addEventListener('click', function(e) {
    const acceptBtn = e.target.closest('.btn-accept');
    if (acceptBtn) { openAcceptModal(JSON.parse(acceptBtn.dataset.row)); return; }
    const rejectBtn = e.target.closest('.btn-reject');
    if (rejectBtn) { openRejectModal(rejectBtn.dataset.id, rejectBtn.dataset.name); return; }
    const reopenBtn = e.target.closest('.btn-reopen');
    if (reopenBtn) { openReopenModal(reopenBtn.dataset.id, reopenBtn.dataset.name); return; }
});

function openAcceptModal(row) {
    document.getElementById('acc-name').textContent      = row.name || '—';
    document.getElementById('acc-appno').textContent     = row.app_no || '—';
    const instEl = document.getElementById('acc-institute');
    if (instEl) instEl.textContent = row.institute || 'Direct Registration — ACESD';
    document.getElementById('acc-inquiry-id').value      = row.id;
    const confirmCheck = document.getElementById('acc-confirm-check');
    const confirmBox   = document.getElementById('acc-confirm-box');
    if (confirmCheck) confirmCheck.checked = false;
    if (confirmBox) {
        confirmBox.style.borderColor = '#e2e8f0';
        confirmBox.style.background  = '#f8fafc';
        confirmBox.style.boxShadow   = 'none';
    }
    const courseHtml = (row.courses || []).map(c =>
        '<span class="course-chip">' + escHtml(c.name) + '</span>'
    ).join(' ');
    document.getElementById('acc-courses').innerHTML = courseHtml || '—';
    document.getElementById('acceptModal').classList.add('open');
}

const confirmCheckEl = document.getElementById('acc-confirm-check');
const confirmBoxEl   = document.getElementById('acc-confirm-box');
if (confirmCheckEl && confirmBoxEl) {
    confirmCheckEl.addEventListener('change', function() {
        if (this.checked) {
            confirmBoxEl.style.borderColor = '#86efac';
            confirmBoxEl.style.background  = '#f0fdf4';
            confirmBoxEl.style.boxShadow   = '0 0 0 3px rgba(16,185,129,.1)';
        } else {
            confirmBoxEl.style.borderColor = '#e2e8f0';
            confirmBoxEl.style.background  = '#f8fafc';
            confirmBoxEl.style.boxShadow   = 'none';
        }
    });
}

document.getElementById('acceptForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const confirmCheck = document.getElementById('acc-confirm-check');
    const confirmBox   = document.getElementById('acc-confirm-box');
    if (confirmCheck && !confirmCheck.checked) {
        showToast('Please confirm and verify applicant details before proceeding.', 'error');
        if (confirmBox) {
            confirmBox.style.borderColor = '#ef4444';
            confirmBox.style.background  = '#fef2f2';
            confirmBox.style.boxShadow   = '0 0 0 3px rgba(239,68,68,.12)';
        }
        confirmCheck.focus();
        return;
    }

    const btn = document.getElementById('acc-submit-btn');
    document.getElementById('acc-confirmed-hidden').value = '1';
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Accepting…';

    const fd = new FormData(this);
    fetch('inquiries.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: fd
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            window.location.href = res.redirect_url || 'index.php';
        } else {
            closeModal('acceptModal');
            showToast(res.message || 'Unable to accept registration.', 'error');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-check mr-1"></i> Accept Student';
        }
    })
    .catch(() => {
        closeModal('acceptModal');
        showToast('Unable to accept registration. Please try again.', 'error');
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-check mr-1"></i> Accept Student';
    });
});

function openRejectModal(id, name) {
    document.getElementById('rej-inquiry-id').value = id;
    document.getElementById('rej-name').textContent  = name;
    document.getElementById('rej-reason').value      = '';
    document.getElementById('rejectModal').classList.add('open');
}

document.getElementById('rejectForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const btn = document.getElementById('rej-submit-btn');
    document.getElementById('rej-reason-hidden').value = document.getElementById('rej-reason').value;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Rejecting…';

    const fd = new FormData(this);
    fetch('inquiries.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: fd
    })
    .then(r => r.json())
    .then(res => {
        closeModal('rejectModal');
        if (res.success) {
            showToast('Application rejected.', 'success');
            setTimeout(() => location.reload(), 1200);
        } else {
            showToast(res.message || 'Unable to reject application.', 'error');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-times mr-1"></i> Reject Application';
        }
    })
    .catch(() => {
        closeModal('rejectModal');
        showToast('Unable to reject application. Please try again.', 'error');
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-times mr-1"></i> Reject Application';
    });
});

function openReopenModal(id, name) {
    document.getElementById('reopen-inquiry-id').value  = id;
    document.getElementById('reopen-name').textContent  = name;
    document.getElementById('reopenModal').classList.add('open');
}

function showCoursesModal(courses) {
    const list = document.getElementById('courses-modal-list');
    list.innerHTML = (courses || []).map(c =>
        '<div style="padding:8px 0;border-bottom:1px solid #f1f5f9;font-size:.88rem;font-weight:600;">' +
        '<i class="fas fa-chalkboard mr-2" style="color:#0284c7;"></i>' + escHtml(c.name) + '</div>'
    ).join('');
    document.getElementById('coursesModal').classList.add('open');
}

function escHtml(s) {
    return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function showToast(msg, type) {
    adminShowToast(type === 'success' ? 'success' : 'error', msg, 4000);
}
</script>
</body>
</html>
