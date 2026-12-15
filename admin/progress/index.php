<?php
$requiredPermission = 'progress_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_lesson_state') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('prog_error', 'Invalid CSRF security token.');
        redirect('index.php');
    }
    $accountId = (int)($_POST['account_id'] ?? 0);
    $lessonId  = (int)($_POST['lesson_id'] ?? 0);
    $state     = trim((string)($_POST['target_state'] ?? ''));
    $adminId   = (int)($_SESSION['admin_id'] ?? 0);

    $res = adminUpdateLessonProgress($accountId, $lessonId, $state, $adminId);
    flashSet($res['success'] ? 'prog_success' : 'prog_error', (string)$res['message']);
    redirect('index.php?account_id=' . $accountId . '&course_id=' . (int)($_POST['course_id'] ?? 0));
}

$page       = max(1, (int)($_GET['page'] ?? 1));
$limitRaw   = (int)($_GET['limit'] ?? 20);
$limit      = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$search     = trim((string)($_GET['search'] ?? ''));
$courseId   = (int)($_GET['course_id'] ?? 0);
$compState  = trim((string)($_GET['completion_state'] ?? 'all'));

$list = listLearningProgressAdmin([
    'search'           => $search,
    'course_id'        => $courseId,
    'completion_state' => $compState,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));
$courses    = getAllCourses();

$activeFilterCount = ($search !== '' ? 1 : 0) + ($courseId > 0 ? 1 : 0) + ($compState !== 'all' ? 1 : 0);
$progQueryParams = ['search' => $search, 'course_id' => $courseId, 'completion_state' => $compState, 'limit' => $limit];

$totalTrackedCnt = (int)getPdo()->query('SELECT COUNT(*) FROM `student_courses`')->fetchColumn();
$progKpiCards = [
    ['kpi_key' => 'all', 'label' => 'All Enrollments', 'value' => $totalTrackedCnt, 'sub' => 'Learning records', 'icon' => 'fa-solid fa-tasks', 'icon_class' => 'icon-navy', 'tone' => 'navy', 'selected' => ($compState === 'all'), 'clickable' => true, 'filter_key' => 'completion_state', 'filter_val' => 'all'],
    ['kpi_key' => 'completed', 'label' => 'Completed (100%)', 'value' => (int)listLearningProgressAdmin(['completion_state' => 'completed'], 1, 1)['total'], 'sub' => 'All required lessons done', 'icon' => 'fa-solid fa-circle-check', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => ($compState === 'completed'), 'clickable' => true, 'filter_key' => 'completion_state', 'filter_val' => 'completed'],
    ['kpi_key' => 'in_progress', 'label' => 'In Progress', 'value' => (int)listLearningProgressAdmin(['completion_state' => 'in_progress'], 1, 1)['total'], 'sub' => 'Actively learning', 'icon' => 'fa-solid fa-spinner', 'icon_class' => 'icon-sky', 'tone' => 'sky', 'selected' => ($compState === 'in_progress'), 'clickable' => true, 'filter_key' => 'completion_state', 'filter_val' => 'in_progress'],
    ['kpi_key' => 'not_started', 'label' => 'Not Started', 'value' => (int)listLearningProgressAdmin(['completion_state' => 'not_started'], 1, 1)['total'], 'sub' => 'Pending lesson activity', 'icon' => 'fa-solid fa-hourglass-start', 'icon_class' => 'icon-amber', 'tone' => 'amber', 'selected' => ($compState === 'not_started'), 'clickable' => true, 'filter_key' => 'completion_state', 'filter_val' => 'not_started'],
];

$progMvPills = [
    ['label' => 'All', 'count' => $totalTrackedCnt, 'active' => ($compState === 'all'), 'filter_key' => 'completion_state', 'filter_val' => 'all'],
    ['label' => 'Completed', 'count' => (int)$progKpiCards[1]['value'], 'active' => ($compState === 'completed'), 'filter_key' => 'completion_state', 'filter_val' => 'completed'],
    ['label' => 'In Progress', 'count' => (int)$progKpiCards[2]['value'], 'active' => ($compState === 'in_progress'), 'filter_key' => 'completion_state', 'filter_val' => 'in_progress'],
    ['label' => 'Not Started', 'count' => (int)$progKpiCards[3]['value'], 'active' => ($compState === 'not_started'), 'filter_key' => 'completion_state', 'filter_val' => 'not_started'],
];

$inspectAccountId = (int)($_GET['account_id'] ?? 0);
$inspectCourseId  = (int)($_GET['inspect_course_id'] ?? $_GET['course_id'] ?? 0);
$inspectSummary   = ($inspectAccountId > 0 && $inspectCourseId > 0)
    ? getCourseProgressSummary($inspectAccountId, $inspectCourseId)
    : null;

$flashSuccess = flashGet('prog_success');
$flashError   = flashGet('prog_error');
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
         data-base-url="<?= e(adminUrl('progress/index.php')) ?>"
         data-reset-url="<?= e(adminUrl('progress/index.php')) ?>"
         data-default-status="all"
         data-default-limit="20">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $courseOptsHtml = '<option value="0">All Courses</option>';
    foreach ($courses as $c) {
        $sel = $courseId === (int)$c['id'] ? ' selected' : '';
        $courseOptsHtml .= '<option value="' . (int)$c['id'] . '"' . $sel . '>' . e($c['title']) . '</option>';
    }
    $mobFilterHtml = '
        <div class="mv-filter-grid">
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
        'title'               => 'Learning Progress',
        'back_url'            => adminUrl('index.php'),
        'action_html'         => '<a href="' . e(adminUrl('enrollments/index.php')) . '" class="mv-add-btn"><i class="fa-solid fa-layer-group"></i><span>Enrollments</span></a>',
        'form_action'         => 'index.php',
        'search'              => $search,
        'search_placeholder'  => 'Search student, code, email, course…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $progMvPills,
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Learning Progress Tracker',
        'description' => 'Monitor required lesson completion across enrolled students and override lesson states when verified.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Courses Management', 'url' => adminUrl('courses/index.php')],
            ['label' => 'Learning Progress'],
        ],
        'actions'     => '<a href="' . e(adminUrl('enrollments/index.php')) . '" class="btn btn-outline"><i class="fa-solid fa-layer-group"></i><span>Enrollments</span></a>',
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

    <?= renderListingKpiGrid($progKpiCards, 'listingKpiGrid') ?>

    <?php if ($inspectSummary !== null): ?>
        <section class="table-card mb-4">
            <div class="section-header">
                <h3>Detailed Lesson Breakdown (<?= (int)$inspectSummary['completed_required_lessons'] ?> / <?= (int)$inspectSummary['total_required_lessons'] ?> required &bull; <?= (int)$inspectSummary['progress_percent'] ?>%)</h3>
                <a href="index.php" class="btn btn-sm btn-outline-secondary">Close Breakdown</a>
            </div>
            <?php if (empty($inspectSummary['lesson_states'])): ?>
                <?= renderListingEmptyState('No Published Lessons', 'This course has no published modules/lessons yet.', '', 'fas fa-book-open') ?>
            <?php else: ?>
                <div class="modern-table-container">
                    <table class="modern-table">
                        <thead>
                            <tr>
                                <th>Module</th>
                                <th>Lesson</th>
                                <th class="col-priority-3">Required</th>
                                <th>Current State</th>
                                <th class="col-priority-3">Last Accessed</th>
                                <th class="table-col-actions text-right">Override State</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($inspectSummary['lesson_states'] as $ls): ?>
                                <tr>
                                    <td class="text-xs font-medium"><?= e($ls['module_title']) ?></td>
                                    <td class="tbl-primary-text"><?= e($ls['title']) ?></td>
                                    <td class="col-priority-3 text-xs"><?= $ls['is_required'] ? 'Yes' : 'Optional' ?></td>
                                    <td><span class="cust-toggle-pill <?= $ls['status'] === 'completed' ? 'is-active' : 'is-muted' ?>"><?= e(ucwords(str_replace('_', ' ', (string)$ls['status']))) ?></span></td>
                                    <td class="col-priority-3 text-xs"><?= e($ls['last_accessed_at'] ?: '-') ?></td>
                                    <td class="table-col-actions text-right">
                                        <form method="POST" class="inline-flex gap-1 items-center">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="update_lesson_state" />
                                            <input type="hidden" name="account_id" value="<?= $inspectAccountId ?>" />
                                            <input type="hidden" name="course_id" value="<?= $inspectCourseId ?>" />
                                            <input type="hidden" name="lesson_id" value="<?= (int)$ls['lesson_id'] ?>" />
                                            <select name="target_state" class="form-select !py-1 !text-xs">
                                                <option value="completed" <?= $ls['status'] === 'completed' ? 'selected' : '' ?>>completed</option>
                                                <option value="started" <?= $ls['status'] === 'started' ? 'selected' : '' ?>>started</option>
                                                <option value="not_started" <?= $ls['status'] === 'not_started' ? 'selected' : '' ?>>not_started</option>
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-primary-grad !py-1">Save</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="index.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Student name, code, account email, course…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="course_id" class="fbc-select" data-mobile-sync="mvFilterCourse" title="Course">
            <option value="0">All Courses</option>
            <?php foreach ($courses as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $courseId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option>
            <?php endforeach; ?>
        </select>

        <select name="completion_state" class="fbc-select" title="Completion State">
            <option value="all" <?= $compState === 'all' ? 'selected' : '' ?>>All States</option>
            <option value="completed" <?= $compState === 'completed' ? 'selected' : '' ?>>Completed (100%)</option>
            <option value="in_progress" <?= $compState === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
            <option value="not_started" <?= $compState === 'not_started' ? 'selected' : '' ?>>Not Started</option>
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
        <?= renderListingSectionHeader('Student Learning Progress', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Enrolled Students Found',
                'No learning progress records match your current filter.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-tasks'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Student / Account</th>
                            <th>Course</th>
                            <th class="col-priority-2">Required Lessons</th>
                            <th>Progress %</th>
                            <th class="col-priority-3">Certification</th>
                            <th class="table-col-actions text-right">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td>
                                    <div class="tbl-primary-text"><?= e($row['full_name']) ?></div>
                                    <div class="text-xs text-slate-500 font-mono">
                                        <?= e($row['student_code']) ?>
                                        <?= !empty($row['account_code']) ? (' &bull; ' . e($row['account_code'])) : ' &bull; No web account linked' ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="font-semibold text-xs text-slate-800"><?= e($row['course_title']) ?></div>
                                    <div class="tbl-sub-text"><?= e($row['course_code']) ?></div>
                                </td>
                                <td class="col-priority-2 text-xs">
                                    <strong><?= (int)$row['completed_required'] ?></strong> / <?= (int)$row['total_required'] ?>
                                </td>
                                <td>
                                    <div class="flex items-center gap-2">
                                        <div class="w-24 h-2 bg-slate-200 rounded-full overflow-hidden">
                                            <div class="h-full bg-[#0284c7]" style="width: <?= (int)$row['progress_percent'] ?>%"></div>
                                        </div>
                                        <span class="font-bold text-xs"><?= (int)$row['progress_percent'] ?>%</span>
                                    </div>
                                </td>
                                <td class="col-priority-3">
                                    <span class="cust-toggle-pill <?= ($row['certification_status'] ?? '') === 'certified' ? 'is-active' : 'is-muted' ?>">
                                        <?= e(ucwords(str_replace('_', ' ', (string)($row['certification_status'] ?? 'not_certified')))) ?>
                                    </span>
                                </td>
                                <td class="table-col-actions text-right">
                                    <?php if (!empty($row['account_id'])): ?>
                                        <a href="?account_id=<?= (int)$row['account_id'] ?>&inspect_course_id=<?= (int)$row['course_id'] ?>" class="btn btn-sm btn-outline-secondary">Inspect Lessons</a>
                                    <?php else: ?>
                                        <span class="text-xs text-slate-400 italic">Account unlinked</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $row): ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($row['full_name']) ?></div>
                                <div class="mv-card-sub truncate"><?= e($row['student_code']) ?> &bull; <?= e($row['course_title']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= (int)$row['progress_percent'] >= 100 ? 'is-active' : 'is-info' ?>"><?= (int)$row['progress_percent'] ?>%</span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Required Lessons</span>
                                <span class="mv-meta-val"><?= (int)$row['completed_required'] ?> / <?= (int)$row['total_required'] ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Certification</span>
                                <span class="mv-meta-val"><?= e(ucwords(str_replace('_', ' ', (string)($row['certification_status'] ?? 'not_certified')))) ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions">
                            <?php if (!empty($row['account_id'])): ?>
                                <a href="?account_id=<?= (int)$row['account_id'] ?>&inspect_course_id=<?= (int)$row['course_id'] ?>" class="mv-card-btn mv-card-btn--primary w-full justify-center">Inspect Lessons</a>
                            <?php else: ?>
                                <span class="text-xs text-slate-400 italic">Account unlinked</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('index.php', $progQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'enrollment(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
