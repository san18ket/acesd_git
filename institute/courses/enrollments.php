<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$page     = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 25);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 25;
$status   = trim((string)($_GET['status'] ?? 'all'));
$search   = trim((string)($_GET['search'] ?? ''));

$list       = listInstituteEnrollments(INSTITUTE_CENTRE_ID, ['status' => $status, 'search' => $search], $page, $limit);
$rows       = $list['rows'];
$total      = (int)$list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$eStmt = getPdo()->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN `status` = 'active' THEN 1 ELSE 0 END) AS active_cnt,
        SUM(CASE WHEN `status` = 'completed' THEN 1 ELSE 0 END) AS comp_cnt,
        SUM(CASE WHEN `status` = 'certified' THEN 1 ELSE 0 END) AS cert_cnt
    FROM `student_courses`
    WHERE `centre_id` = :cid
");
$eStmt->execute([':cid' => INSTITUTE_CENTRE_ID]);
$enrStats = $eStmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'active_cnt' => 0, 'comp_cnt' => 0, 'cert_cnt' => 0];

$enrKpiCards = [
    ['kpi_key' => 'all', 'label' => 'All Enrollments', 'value' => (int)($enrStats['total'] ?? 0), 'sub' => 'Course registrations', 'icon' => 'fa-solid fa-layer-group', 'icon_class' => 'icon-navy', 'tone' => 'navy', 'selected' => ($status === 'all'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'all'],
    ['kpi_key' => 'active', 'label' => 'Active Training', 'value' => (int)($enrStats['active_cnt'] ?? 0), 'sub' => 'In progress', 'icon' => 'fa-solid fa-user-clock', 'icon_class' => 'icon-sky', 'tone' => 'sky', 'selected' => ($status === 'active'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'active'],
    ['kpi_key' => 'completed', 'label' => 'Completed', 'value' => (int)($enrStats['comp_cnt'] ?? 0), 'sub' => 'Training finished', 'icon' => 'fa-solid fa-clipboard-check', 'icon_class' => 'icon-teal', 'tone' => 'teal', 'selected' => ($status === 'completed'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'completed'],
    ['kpi_key' => 'certified', 'label' => 'Certified', 'value' => (int)($enrStats['cert_cnt'] ?? 0), 'sub' => 'Certificates issued', 'icon' => 'fa-solid fa-certificate', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => ($status === 'certified'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'certified'],
];

$enrPills = [
    ['label' => 'All', 'count' => (int)($enrStats['total'] ?? 0), 'active' => ($status === 'all'), 'filter_key' => 'status', 'filter_val' => 'all'],
    ['label' => 'Active', 'count' => (int)($enrStats['active_cnt'] ?? 0), 'active' => ($status === 'active'), 'filter_key' => 'status', 'filter_val' => 'active'],
    ['label' => 'Completed', 'count' => (int)($enrStats['comp_cnt'] ?? 0), 'active' => ($status === 'completed'), 'filter_key' => 'status', 'filter_val' => 'completed'],
    ['label' => 'Certified', 'count' => (int)($enrStats['cert_cnt'] ?? 0), 'active' => ($status === 'certified'), 'filter_key' => 'status', 'filter_val' => 'certified'],
];

$ctxHidden = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? '<input type="hidden" name="ctx" value="' . e(INSTITUTE_ACTIVE_CONTEXT) . '" data-preserve="1" />'
    : '';
$ctxParam = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? ['ctx' => INSTITUTE_ACTIVE_CONTEXT]
    : [];
$activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== 'all' ? 1 : 0);
$enrQueryParams = array_merge($ctxParam, ['status' => $status, 'search' => $search, 'limit' => $limit]);
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Course Enrollments — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(appUrl('institute/courses/enrollments.php')) ?>"
         data-reset-url="<?= e(instituteUrl('courses/enrollments.php')) ?>"
         data-default-status="all"
         data-default-limit="25">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?= renderListingMobileHeader([
        'title'               => 'Course Enrollments',
        'back_url'            => instituteUrl('courses/index.php'),
        'action_html'         => '<a href="' . e(instituteUrl('courses/completion.php')) . '" class="mv-add-btn"><i class="fa-solid fa-clipboard-check"></i><span>Complete</span></a>',
        'form_action'         => appUrl('institute/courses/enrollments.php'),
        'hidden_inputs'       => $ctxHidden,
        'search'              => $search,
        'search_placeholder'  => 'Search student, ID, course, enroll no…',
        'active_filter_count' => $activeFilterCount,
        'pills'               => $enrPills,
    ]) ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Course Enrollments',
        'description' => 'Track batch enrollments, training progress status, and linked certificate issuance.',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('dashboard.php')],
            ['label' => 'Courses', 'url' => instituteUrl('courses/index.php')],
            ['label' => 'Enrollments'],
        ],
        'actions'     => '<a href="' . e(instituteUrl('courses/completion.php')) . '" class="btn btn-primary"><i class="fas fa-clipboard-check"></i><span>Mark Course Completion</span></a>',
    ]) ?>

    <?= renderListingKpiGrid($enrKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="<?= e(appUrl('institute/courses/enrollments.php')) ?>" id="listingFilterForm" class="filter-bar-compact">
        <?= $ctxHidden ?>
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search student, ID, course, enrollment no…" autocomplete="off" />
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="status" class="fbc-select" title="Training Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Completed</option>
            <option value="certified" <?= $status === 'certified' ? 'selected' : '' ?>>Certified</option>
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

    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader('Course Enrollments', $total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState('No Enrollments Found', 'No student course enrollments match your current criteria.', $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '', 'fas fa-layer-group') ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead><tr><th style="width:68px;">Sr. No.</th><th>Student</th><th>Course</th><th class="col-priority-3">Enrollment No.</th><th class="col-priority-3">Batch</th><th class="col-priority-3">Joining Date</th><th>Training Status</th><th class="col-priority-2">Certification</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $idx => $r):
                            $serialNo = (($page - 1) * $limit) + $idx + 1;
                            $st = (string)$r['sc_status'];
                            $pillCls = $st === 'certified' ? 'is-active' : ($st === 'completed' ? 'is-info' : 'is-warning');
                        ?>
                        <tr>
                            <td class="font-mono font-bold text-xs text-slate-600" style="width:68px;" title="Student ID: <?= e($r['student_code']) ?>"><?= $serialNo ?></td>
                            <td><a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="tbl-primary-text no-underline text-sky-800 hover:underline" title="<?= e($r['student_name'] . ' (' . $r['student_code'] . ')') ?>"><?= e($r['student_name']) ?></a></td>
                            <td class="text-xs font-medium"><?= e($r['course_title']) ?></td>
                            <td class="col-priority-3 font-mono text-xs"><?= e($r['enrollment_no'] ?? '') ?></td>
                            <td class="col-priority-3 text-xs"><?= e($r['batch_name'] ?: '—') ?></td>
                            <td class="col-priority-3 text-xs"><?= !empty($r['created_at']) ? e(date('Y-m-d', strtotime((string)$r['created_at']))) : e($r['registration_date'] ?? '') ?></td>
                            <td><span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($st)) ?></span></td>
                            <td class="col-priority-2 text-xs"><?= !empty($r['issued_certificate_id']) ? '<span class="cust-toggle-pill is-active">' . e($r['issued_certificate_id']) . '</span>' : (!empty($r['cert_req_no']) ? e($r['cert_req_no']) . ' (' . e($r['cert_req_status']) . ')' : 'Pending') ?></td>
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
                                <div class="mv-card-sub"><?= e($r['student_code']) ?> &bull; <?= e($r['course_title']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($st)) ?></span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Enroll No</span>
                                <span class="mv-meta-val font-mono"><?= e($r['enrollment_no'] ?: '—') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Cert</span>
                                <span class="mv-meta-val font-mono"><?= !empty($r['issued_certificate_id']) ? e($r['issued_certificate_id']) : 'Pending' ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <?= renderListingPagination(appUrl('institute/courses/enrollments.php'), $enrQueryParams, $page, $totalPages, $total, $limit, 'listingPaginationWrapper', 'enrollment(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
