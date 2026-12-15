<?php
$requiredPermission = 'enrollments_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('enr_error', 'Invalid CSRF security token.');
        redirect('index.php');
    }

    $action  = trim((string)($_POST['action'] ?? ''));
    $adminId = (int)($_SESSION['admin_id'] ?? 0);

    if ($action === 'manual_enroll') {
        $stuId = (int)($_POST['student_db_id'] ?? 0);
        $cid   = (int)($_POST['course_id'] ?? 0);
        $regNo = trim((string)($_POST['registration_no'] ?? ''));
        $enrNo = trim((string)($_POST['enrollment_no'] ?? ''));
        $res   = grantCourseEnrollment($stuId, $cid, 'manual', null, $regNo, $enrNo);
        if (!empty($res['success']) && function_exists('logAdminActivity')) {
            logAdminActivity('enrollment_manual_grant', 'student_course', (int)($res['enrollment_id'] ?? 0), "Granted manual enrollment for student #{$stuId} in course #{$cid}.", $adminId);
        }
        flashSet($res['success'] ? 'enr_success' : 'enr_error', (string)$res['message']);
    } elseif ($action === 'set_status') {
        $eid    = (int)($_POST['enrollment_id'] ?? 0);
        $status = trim((string)($_POST['new_status'] ?? ''));
        $res    = setEnrollmentStatus($eid, $status, $adminId);
        flashSet($res['success'] ? 'enr_success' : 'enr_error', (string)$res['message']);
    }

    redirect('index.php');
}

$page       = max(1, (int)($_GET['page'] ?? 1));
$limitRaw   = (int)($_GET['limit'] ?? 20);
$limit      = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$search     = trim((string)($_GET['search'] ?? ''));
$courseId   = (int)($_GET['course_id'] ?? 0);
$source     = trim((string)($_GET['source'] ?? 'all'));
$status     = trim((string)($_GET['status'] ?? 'all'));
$list       = listEnrollmentsAdmin([
    'search'    => $search,
    'course_id' => $courseId,
    'source'    => $source === 'all' ? '' : $source,
    'status'    => $status === 'all' ? '' : $status,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$courses = getAllCourses();
$pdo = getPdo();
$allStudents = $pdo->query('SELECT `id`, `student_id`, `full_name` FROM `students` ORDER BY `id` DESC LIMIT 200')->fetchAll();

$enrStats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN `status` = 'active' THEN 1 ELSE 0 END) AS active_cnt,
        SUM(CASE WHEN `status` = 'suspended' THEN 1 ELSE 0 END) AS suspended_cnt,
        SUM(CASE WHEN `certification_status` = 'certified' THEN 1 ELSE 0 END) AS cert_cnt
    FROM `student_courses`
")->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'active_cnt' => 0, 'suspended_cnt' => 0, 'cert_cnt' => 0];

$enrKpiCards = [
    ['kpi_key' => 'all', 'label' => 'Total Enrollments', 'value' => (int)($enrStats['total'] ?? 0), 'sub' => 'All course registrations', 'icon' => 'fa-solid fa-layer-group', 'icon_class' => 'icon-navy', 'tone' => 'navy', 'selected' => ($status === 'all'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'all'],
    ['kpi_key' => 'active', 'label' => 'Active Access', 'value' => (int)($enrStats['active_cnt'] ?? 0), 'sub' => 'Currently enrolled', 'icon' => 'fa-solid fa-circle-check', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => ($status === 'active'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'active'],
    ['kpi_key' => 'suspended', 'label' => 'Suspended', 'value' => (int)($enrStats['suspended_cnt'] ?? 0), 'sub' => 'LMS access paused', 'icon' => 'fa-solid fa-pause-circle', 'icon_class' => 'icon-amber', 'tone' => 'amber', 'selected' => ($status === 'suspended'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'suspended'],
    ['kpi_key' => 'certified', 'label' => 'Certified Seats', 'value' => (int)($enrStats['cert_cnt'] ?? 0), 'sub' => 'Completed & certified', 'icon' => 'fa-solid fa-certificate', 'icon_class' => 'icon-sky', 'tone' => 'sky'],
];

$enrMvPills = [
    ['label' => 'All', 'count' => (int)($enrStats['total'] ?? 0), 'active' => ($status === 'all'), 'filter_key' => 'status', 'filter_val' => 'all'],
    ['label' => 'Active', 'count' => (int)($enrStats['active_cnt'] ?? 0), 'active' => ($status === 'active'), 'filter_key' => 'status', 'filter_val' => 'active'],
    ['label' => 'Suspended', 'count' => (int)($enrStats['suspended_cnt'] ?? 0), 'active' => ($status === 'suspended'), 'filter_key' => 'status', 'filter_val' => 'suspended'],
    ['label' => 'Revoked', 'count' => max(0, (int)($enrStats['total'] ?? 0) - (int)($enrStats['active_cnt'] ?? 0) - (int)($enrStats['suspended_cnt'] ?? 0)), 'active' => ($status === 'revoked'), 'filter_key' => 'status', 'filter_val' => 'revoked'],
];

$activeFilterCount = ($search !== '' ? 1 : 0) + ($courseId > 0 ? 1 : 0) + ($source !== 'all' ? 1 : 0) + ($status !== 'all' ? 1 : 0);
$enrQueryParams = ['search' => $search, 'course_id' => $courseId, 'source' => $source, 'status' => $status, 'limit' => $limit];

$flashSuccess = flashGet('enr_success');
$flashError   = flashGet('enr_error');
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
         data-base-url="<?= e(adminUrl('enrollments/index.php')) ?>"
         data-reset-url="<?= e(adminUrl('enrollments/index.php')) ?>"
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
            <div class="mv-filter-field">
                <label>Source</label>
                <select id="mvFilterSource">
                    <option value="all"' . ($source === 'all' ? ' selected' : '') . '>All Sources</option>
                    <option value="manual"' . ($source === 'manual' ? ' selected' : '') . '>Manual</option>
                    <option value="inquiry"' . ($source === 'inquiry' ? ' selected' : '') . '>Inquiry</option>
                    <option value="sandbox_order"' . ($source === 'sandbox_order' ? ' selected' : '') . '>Sandbox Order</option>
                    <option value="order"' . ($source === 'order' ? ' selected' : '') . '>Live Order</option>
                </select>
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => 'Course Enrollments',
        'back_url'            => adminUrl('index.php'),
        'action_html'         => '<a href="' . e(adminUrl('progress/index.php')) . '" class="mv-add-btn"><i class="fa-solid fa-tasks"></i><span>Progress</span></a>',
        'form_action'         => 'index.php',
        'search'              => $search,
        'search_placeholder'  => 'Search student name, ID, course…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $enrMvPills,
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Course Enrollments',
        'description' => 'Manage student course access, enrollment sources, suspensions, and manual grants.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Courses Management', 'url' => adminUrl('courses/index.php')],
            ['label' => 'Enrollments'],
        ],
        'actions'     => '<a href="' . e(adminUrl('progress/index.php')) . '" class="btn btn-outline"><i class="fas fa-tasks"></i><span>Learning Progress</span></a>',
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
    <?= renderListingKpiGrid($enrKpiCards, 'listingKpiGrid') ?>

    <!-- Manual Enrollment Form Card -->
    <div class="glass-card mb-3">
        <h6 class="font-bold text-sm text-[#082038] mb-3"><i class="fas fa-user-plus mr-2 text-[#0284c7]"></i> Manual Course Enrollment</h6>
        <form method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="manual_enroll" />
            <div class="md:col-span-4">
                <label class="form-label">Student <span class="text-red-600">*</span></label>
                <select name="student_db_id" class="form-select" required>
                    <option value="">Select Student...</option>
                    <?php foreach ($allStudents as $stu): ?>
                        <option value="<?= (int)$stu['id'] ?>"><?= e($stu['student_id']) ?> &mdash; <?= e($stu['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-3">
                <label class="form-label">Course <span class="text-red-600">*</span></label>
                <select name="course_id" class="form-select" required>
                    <option value="">Select Course...</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int)$c['id'] ?>"><?= e($c['course_code']) ?> &mdash; <?= e($c['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="form-label">Reg. No (Opt)</label>
                <input type="text" name="registration_no" class="form-control" maxlength="100" />
            </div>
            <div class="md:col-span-2">
                <label class="form-label">Enroll. No (Opt)</label>
                <input type="text" name="enrollment_no" class="form-control" maxlength="100" />
            </div>
            <div class="md:col-span-1">
                <button type="submit" class="btn-primary-grad w-full justify-center">Enroll</button>
            </div>
        </form>
    </div>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="index.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Student name, ID, course…" autocomplete="off">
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

        <select name="source" class="fbc-select" data-mobile-sync="mvFilterSource" title="Source">
            <option value="all" <?= $source === 'all' ? 'selected' : '' ?>>All Sources</option>
            <option value="manual" <?= $source === 'manual' ? 'selected' : '' ?>>Manual</option>
            <option value="inquiry" <?= $source === 'inquiry' ? 'selected' : '' ?>>Inquiry</option>
            <option value="sandbox_order" <?= $source === 'sandbox_order' ? 'selected' : '' ?>>Sandbox Order</option>
            <option value="order" <?= $source === 'order' ? 'selected' : '' ?>>Live Order</option>
        </select>

        <select name="status" class="fbc-select" title="Access Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Status</option>
            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>Suspended</option>
            <option value="revoked" <?= $status === 'revoked' ? 'selected' : '' ?>>Revoked</option>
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
        <?= renderListingSectionHeader('Course Enrollments', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Enrollments Found',
                'No course enrollments match your current criteria.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-layer-group'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Course</th>
                            <th class="col-priority-2">Source</th>
                            <th>Access</th>
                            <th class="col-priority-3">Certificate</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row):
                            $st = (string)$row['status'];
                            $pillCls = match ($st) {
                                'active' => 'is-active',
                                'suspended' => 'is-warning',
                                default => 'is-inactive',
                            };
                        ?>
                            <tr>
                                <td class="font-semibold text-[#082038]" title="<?= e($row['full_name'] . ' (' . $row['student_code'] . ')') ?>"><?= e($row['full_name']) ?></td>
                                <td title="<?= e($row['course_title'] . ' (' . $row['course_code'] . ')') ?>"><?= e($row['course_title']) ?></td>
                                <td class="col-priority-2 text-xs text-slate-600" title="<?= !empty($row['order_ref']) ? 'Order: ' . e($row['order_ref']) : '' ?>"><?= e(ucwords(str_replace('_', ' ', (string)($row['enrollment_source'] ?? 'manual')))) ?></td>
                                <td><span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($st)) ?></span></td>
                                <td class="col-priority-3">
                                    <span class="cust-toggle-pill <?= ($row['certification_status'] ?? '') === 'certified' ? 'is-active' : 'is-muted' ?>">
                                        <?= ($row['certification_status'] ?? '') === 'certified' ? 'Certified' : 'Pending' ?>
                                    </span>
                                </td>
                                <td class="table-col-actions text-right">
                                    <?php ob_start(); ?>
                                    <a href="../students/view.php?id=<?= (int)$row['student_id'] ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Student</span></a>
                                    <?php if ($st !== 'active'): ?>
                                        <form method="POST">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="set_status" />
                                            <input type="hidden" name="enrollment_id" value="<?= (int)$row['id'] ?>" />
                                            <input type="hidden" name="new_status" value="active" />
                                            <button type="submit" class="action-dropdown-item success"><i class="fas fa-check-circle"></i> <span>Reactivate</span></button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($st === 'active'): ?>
                                        <div class="action-dropdown-divider"></div>
                                        <form method="POST">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="set_status" />
                                            <input type="hidden" name="enrollment_id" value="<?= (int)$row['id'] ?>" />
                                            <input type="hidden" name="new_status" value="suspended" />
                                            <button type="submit" class="action-dropdown-item warning"><i class="fas fa-pause-circle"></i> <span>Suspend</span></button>
                                        </form>
                                        <form method="POST">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="set_status" />
                                            <input type="hidden" name="enrollment_id" value="<?= (int)$row['id'] ?>" />
                                            <input type="hidden" name="new_status" value="revoked" />
                                            <button type="submit" class="action-dropdown-item danger"><i class="fas fa-ban"></i> <span>Revoke Access</span></button>
                                        </form>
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
                <?php foreach ($rows as $row):
                    $st = (string)$row['status'];
                    $pillCls = match ($st) {
                        'active' => 'is-active',
                        'suspended' => 'is-warning',
                        default => 'is-inactive',
                    };
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($row['full_name']) ?></div>
                                <div class="mv-card-sub truncate"><?= e($row['student_code']) ?> &bull; <?= e($row['course_title']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($st)) ?></span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Source</span>
                                <span class="mv-meta-val"><?= e(ucfirst(str_replace('_', ' ', (string)($row['enrollment_source'] ?? 'manual')))) ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Certification</span>
                                <span class="mv-meta-val"><?= e(ucwords(str_replace('_', ' ', (string)($row['certification_status'] ?? 'not_certified')))) ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions justify-end">
                            <?php ob_start(); ?>
                            <a href="../students/view.php?id=<?= (int)$row['student_id'] ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Student</span></a>
                            <?php if ($st !== 'active'): ?>
                                <form method="POST">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="set_status" />
                                    <input type="hidden" name="enrollment_id" value="<?= (int)$row['id'] ?>" />
                                    <input type="hidden" name="new_status" value="active" />
                                    <button type="submit" class="action-dropdown-item success"><i class="fas fa-check-circle"></i> <span>Reactivate</span></button>
                                </form>
                            <?php endif; ?>
                            <?php if ($st === 'active'): ?>
                                <div class="action-dropdown-divider"></div>
                                <form method="POST">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="set_status" />
                                    <input type="hidden" name="enrollment_id" value="<?= (int)$row['id'] ?>" />
                                    <input type="hidden" name="new_status" value="suspended" />
                                    <button type="submit" class="action-dropdown-item warning"><i class="fas fa-pause-circle"></i> <span>Suspend</span></button>
                                </form>
                                <form method="POST">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="set_status" />
                                    <input type="hidden" name="enrollment_id" value="<?= (int)$row['id'] ?>" />
                                    <input type="hidden" name="new_status" value="revoked" />
                                    <button type="submit" class="action-dropdown-item danger"><i class="fas fa-ban"></i> <span>Revoke Access</span></button>
                                </form>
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
    <?= renderListingPagination('index.php', $enrQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'enrollment(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
