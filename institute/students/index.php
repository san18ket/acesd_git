<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$page     = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 20);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$status   = trim((string)($_GET['status'] ?? 'all'));
$source   = trim((string)($_GET['source'] ?? 'all'));
$courseId = (int)($_GET['course_id'] ?? 0);
$search   = trim((string)($_GET['search'] ?? ''));

$filters = [
    'status'   => $status,
    'source'   => $source,
    'course_id'=> $courseId,
    'search'   => $search,
];

$list        = listInstituteEnrollments(INSTITUTE_CENTRE_ID, $filters, $page, $limit);
$rows        = $list['rows'];
$total       = $list['total'];
$totalPages  = max(1, (int)ceil($total / $limit));
$authCourses = getInstituteAuthorizedCourses(INSTITUTE_CENTRE_ID, false);

// Real DB stats strictly isolated to INSTITUTE_CENTRE_ID
$stStmt = getPdo()->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN `status` = 'active' THEN 1 ELSE 0 END) AS active_cnt,
        SUM(CASE WHEN `status` = 'completed' THEN 1 ELSE 0 END) AS completed_cnt,
        SUM(CASE WHEN `status` = 'certified' THEN 1 ELSE 0 END) AS certified_cnt
    FROM `student_courses`
    WHERE `centre_id` = :cid
");
$stStmt->execute([':cid' => INSTITUTE_CENTRE_ID]);
$instStuStats = $stStmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'active_cnt' => 0, 'completed_cnt' => 0, 'certified_cnt' => 0];

$titleLabel = match ($status) {
    'active'    => 'Active Students',
    'completed' => 'Completed Students',
    'certified' => 'Certified Students',
    default     => 'All Students',
};

$instStuKpiCards = [
    ['kpi_key' => 'all', 'label' => 'All Enrollments', 'value' => (int)($instStuStats['total'] ?? 0), 'sub' => 'Institute student records', 'icon' => 'fa-solid fa-users', 'icon_class' => 'icon-navy', 'tone' => 'navy', 'selected' => ($status === 'all'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'all'],
    ['kpi_key' => 'active', 'label' => 'Active Training', 'value' => (int)($instStuStats['active_cnt'] ?? 0), 'sub' => 'Ongoing students', 'icon' => 'fa-solid fa-user-clock', 'icon_class' => 'icon-sky', 'tone' => 'sky', 'selected' => ($status === 'active'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'active'],
    ['kpi_key' => 'completed', 'label' => 'Completed Course', 'value' => (int)($instStuStats['completed_cnt'] ?? 0), 'sub' => 'Ready for certification', 'icon' => 'fa-solid fa-clipboard-check', 'icon_class' => 'icon-teal', 'tone' => 'teal', 'selected' => ($status === 'completed'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'completed'],
    ['kpi_key' => 'certified', 'label' => 'Certified Students', 'value' => (int)($instStuStats['certified_cnt'] ?? 0), 'sub' => 'Issued ACESD certificates', 'icon' => 'fa-solid fa-certificate', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => ($status === 'certified'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'certified'],
];

$instStuPills = [
    ['label' => 'All', 'count' => (int)($instStuStats['total'] ?? 0), 'active' => ($status === 'all'), 'filter_key' => 'status', 'filter_val' => 'all'],
    ['label' => 'Active', 'count' => (int)($instStuStats['active_cnt'] ?? 0), 'active' => ($status === 'active'), 'filter_key' => 'status', 'filter_val' => 'active'],
    ['label' => 'Completed', 'count' => (int)($instStuStats['completed_cnt'] ?? 0), 'active' => ($status === 'completed'), 'filter_key' => 'status', 'filter_val' => 'completed'],
    ['label' => 'Certified', 'count' => (int)($instStuStats['certified_cnt'] ?? 0), 'active' => ($status === 'certified'), 'filter_key' => 'status', 'filter_val' => 'certified'],
];

$ctxHidden = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? '<input type="hidden" name="ctx" value="' . e(INSTITUTE_ACTIVE_CONTEXT) . '" data-preserve="1" />'
    : '';
$ctxParam = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? ['ctx' => INSTITUTE_ACTIVE_CONTEXT]
    : [];
$activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== 'all' ? 1 : 0) + ($source !== 'all' ? 1 : 0) + ($courseId > 0 ? 1 : 0);
$stuQueryParams = array_merge($ctxParam, ['status' => $status, 'source' => $source, 'course_id' => $courseId, 'search' => $search, 'limit' => $limit]);
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title><?= e($titleLabel) ?> — <?= e($__instCentre['centre_name'] ?? 'Institute Portal') ?></title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(appUrl('institute/students/index.php')) ?>"
         data-reset-url="<?= e(instituteUrl('students/index.php')) ?>"
         data-default-status="all"
         data-default-limit="20">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $courseOptsHtml = '<option value="0">All Courses</option>';
    foreach ($authCourses as $ac) {
        $courseOptsHtml .= '<option value="' . (int)$ac['id'] . '"' . ($courseId === (int)$ac['id'] ? ' selected' : '') . '>' . e($ac['title']) . '</option>';
    }
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Registration Source</label>
                <select id="mvFilterSource">
                    <option value="all"' . ($source === 'all' ? ' selected' : '') . '>All Sources</option>
                    <option value="self"' . ($source === 'self' ? ' selected' : '') . '>Self Registration</option>
                    <option value="institute"' . ($source === 'institute' ? ' selected' : '') . '>Institute Registration</option>
                </select>
            </div>
            <div class="mv-filter-field">
                <label>Course</label>
                <select id="mvFilterCourse">' . $courseOptsHtml . '</select>
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => $titleLabel,
        'back_url'            => instituteUrl('dashboard.php'),
        'action_html'         => !instituteIsReadOnly() ? '<a href="' . e(instituteUrl('students/register.php')) . '" class="mv-add-btn"><i class="fa-solid fa-user-plus"></i><span>Register</span></a>' : '',
        'form_action'         => appUrl('institute/students/index.php'),
        'hidden_inputs'       => $ctxHidden,
        'search'              => $search,
        'search_placeholder'  => 'Search ID, name, mobile, enroll no…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $instStuPills,
    ]);
    ?>

    <?php
    $hdrActions = !instituteIsReadOnly()
        ? '<a href="' . e(instituteUrl('students/bulk-register.php')) . '" class="btn btn-outline"><i class="fas fa-file-csv"></i><span>Bulk CSV</span></a>'
          . '<a href="' . e(instituteUrl('students/register.php')) . '" class="btn btn-primary"><i class="fas fa-user-plus"></i><span>Register Student</span></a>'
        : '<a href="' . e(instituteUrl('reports/index.php')) . '" class="btn btn-outline"><i class="fas fa-chart-bar"></i><span>Reports</span></a>';

    echo renderListingPageHeader([
        'title'       => $titleLabel,
        'description' => 'View and manage students enrolled under ' . e($__instCentre['centre_name'] ?? 'your institute') . '.',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('dashboard.php')],
            ['label' => 'Student Management'],
            ['label' => $titleLabel],
        ],
        'actions'     => $hdrActions,
    ]);
    ?>

    <?php if ($okMsg = flashGet('inst_stu_ok')): ?>
        <div class="alert alert-success flex items-center gap-2 mb-3 rounded-2xl" role="alert"><i class="fas fa-check-circle"></i> <span><?= e($okMsg) ?></span></div>
    <?php endif; ?>
    <?php if ($errMsg = flashGet('inst_stu_err')): ?>
        <div class="alert alert-danger flex items-center gap-2 mb-3 rounded-2xl" role="alert"><i class="fas fa-exclamation-triangle"></i> <span><?= e($errMsg) ?></span></div>
    <?php endif; ?>

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($instStuKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="<?= e(appUrl('institute/students/index.php')) ?>" id="listingFilterForm" class="filter-bar-compact">
        <?= $ctxHidden ?>
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search student ID, name, mobile, enrollment no…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="status" class="fbc-select" title="Training Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active Training</option>
            <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Completed</option>
            <option value="certified" <?= $status === 'certified' ? 'selected' : '' ?>>Certified</option>
        </select>

        <select name="source" class="fbc-select" data-mobile-sync="mvFilterSource" title="Registration Source">
            <option value="all" <?= $source === 'all' ? 'selected' : '' ?>>All Sources</option>
            <option value="self" <?= $source === 'self' ? 'selected' : '' ?>>Self Registration</option>
            <option value="institute" <?= $source === 'institute' ? 'selected' : '' ?>>Institute Registration</option>
        </select>

        <select name="course_id" class="fbc-select" data-mobile-sync="mvFilterCourse" title="Course">
            <option value="0">All Courses</option>
            <?php foreach ($authCourses as $ac): ?>
            <option value="<?= (int)$ac['id'] ?>" <?= $courseId === (int)$ac['id'] ? 'selected' : '' ?>><?= e($ac['title']) ?></option>
            <?php endforeach; ?>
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
        <?= renderListingSectionHeader($titleLabel, (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Students Match Criteria',
                'No student enrollments match your selected filters for this institute.',
                $activeFilterCount > 0
                    ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>'
                    : (!instituteIsReadOnly() ? '<a href="' . e(instituteUrl('students/register.php')) . '" class="btn btn-primary"><i class="fas fa-user-plus"></i> Register Student</a>' : ''),
                'fas fa-user-graduate'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Student ID</th>
                            <th>Student</th>
                            <th>Course</th>
                            <th class="col-priority-3">Source</th>
                            <th>Training</th>
                            <th class="col-priority-2">Certificate</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $st = (string)$r['sc_status'];
                            $pillCls = $st === 'certified' ? 'is-active' : ($st === 'completed' ? 'is-info' : 'is-warning');
                        ?>
                        <tr>
                            <td class="font-mono text-xs text-sky-700 font-bold"><?= e($r['student_code']) ?></td>
                            <td title="<?= e($r['student_name'] . ' | ' . $r['mobile']) ?>">
                                <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="font-semibold text-[#082038] no-underline hover:text-sky-700"><?= e($r['student_name']) ?></a>
                            </td>
                            <td title="<?= e($r['course_title'] . (!empty($r['enrollment_no']) ? ' | ' . $r['enrollment_no'] : '')) ?>"><?= e($r['course_title']) ?></td>
                            <td class="col-priority-3 text-xs text-slate-600"><?= e(ucfirst((string)($r['registration_source'] ?? 'self'))) ?></td>
                            <td title="<?= !empty($r['completion_grade']) ? 'Grade: ' . e($r['completion_grade']) : '' ?>">
                                <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($st)) ?></span>
                            </td>
                            <td class="col-priority-2 font-mono text-xs">
                                <?php if (!empty($r['issued_certificate_id'])): ?>
                                    <span class="font-bold text-emerald-700"><?= e($r['issued_certificate_id']) ?></span>
                                <?php elseif (!empty($r['cert_req_no'])): ?>
                                    <span class="text-sky-700" title="Status: <?= e($r['cert_req_status']) ?>"><?= e($r['cert_req_no']) ?></span>
                                <?php else: ?>
                                    <span class="text-slate-400">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="table-col-actions text-right">
                                <?php ob_start(); ?>
                                <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Profile</span></a>
                                <?php if ($st === 'active' && !instituteIsReadOnly()): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <a href="<?= e(instituteUrl('courses/completion.php')) ?>" class="action-dropdown-item success"><i class="fas fa-check-circle"></i> <span>Mark Complete</span></a>
                                <?php elseif ($st === 'completed' && empty($r['cert_req_no']) && !instituteIsReadOnly()): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <a href="<?= e(instituteUrl('certificates/request.php')) ?>" class="action-dropdown-item view"><i class="fas fa-paper-plane"></i> <span>Request Certificate</span></a>
                                <?php endif; ?>
                                <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $r):
                    $st = (string)$r['sc_status'];
                    $pillCls = $st === 'certified' ? 'is-active' : ($st === 'completed' ? 'is-info' : 'is-warning');
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="mv-card-title truncate no-underline block"><?= e($r['student_name']) ?></a>
                                <div class="mv-card-sub"><?= e($r['student_code']) ?> &bull; <?= e($r['mobile']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($st)) ?></span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item" style="grid-column:1 / -1;">
                                <span class="mv-meta-label">Course</span>
                                <span class="mv-meta-val truncate"><?= e($r['course_title']) ?> <?= !empty($r['enrollment_no']) ? '(' . e($r['enrollment_no']) . ')' : '' ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Source</span>
                                <span class="mv-meta-val"><?= e(ucfirst((string)($r['registration_source'] ?? 'self'))) ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Certificate</span>
                                <span class="mv-meta-val font-mono"><?= !empty($r['issued_certificate_id']) ? e($r['issued_certificate_id']) : (!empty($r['cert_req_no']) ? e($r['cert_req_no']) : 'Not Requested') ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions justify-end">
                            <?php ob_start(); ?>
                            <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Profile</span></a>
                            <?php if ($st === 'active' && !instituteIsReadOnly()): ?>
                                <div class="action-dropdown-divider"></div>
                                <a href="<?= e(instituteUrl('courses/completion.php')) ?>" class="action-dropdown-item success"><i class="fas fa-check-circle"></i> <span>Mark Complete</span></a>
                            <?php elseif ($st === 'completed' && empty($r['cert_req_no']) && !instituteIsReadOnly()): ?>
                                <div class="action-dropdown-divider"></div>
                                <a href="<?= e(instituteUrl('certificates/request.php')) ?>" class="action-dropdown-item view"><i class="fas fa-paper-plane"></i> <span>Request Certificate</span></a>
                            <?php endif; ?>
                            <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination(appUrl('institute/students/index.php'), $stuQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'student(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
