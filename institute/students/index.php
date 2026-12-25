<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once INCLUDES_PATH . '/success_modal.php';

$instAcceptedFlash = null;
if (isset($_SESSION['inst_stu_accepted_flash']) && is_array($_SESSION['inst_stu_accepted_flash'])) {
    $instAcceptedFlash = $_SESSION['inst_stu_accepted_flash'];
    unset($_SESSION['inst_stu_accepted_flash']);
}

$canDeleteInstStudents = isInstituteDeleteEnabled(INSTITUTE_CENTRE_ID, 'students') && !instituteIsReadOnly();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('students/index.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_stu_err', 'Security token invalid or expired.');
    } else {
        $act   = (string)($_POST['action'] ?? '');
        $scId  = (int)($_POST['student_course_id'] ?? 0);
        $stuId = (int)($_POST['student_id'] ?? 0);
        if ($act === 'delete_student') {
            $actor = currentInstituteDeleteActor();
            $auth  = canDeleteRecord('students', $actor, $stuId);
            if (!$auth['allowed']) {
                logDeniedDeletionAttempt('students', $stuId, $auth['reason'], $actor);
                flashSet('inst_stu_err', $auth['reason']);
            } else {
                $res = deleteStudent($stuId);
                if (!empty($res['success'])) {
                    logAdminActivity('student_deleted', 'student', $stuId, "Institute (Centre #" . INSTITUTE_CENTRE_ID . ") deleted eligible student {$auth['identifier']} (ID #{$stuId}).", null);
                }
                flashSet(!empty($res['success']) ? 'inst_stu_ok' : 'inst_stu_err', (string)($res['message'] ?? 'Operation completed.'));
            }
        } elseif ($scId <= 0) {
            flashSet('inst_stu_err', 'Invalid enrollment selection.');
        } elseif ($act === 'mark_complete') {
            $res = markInstituteCourseCompleted(
                INSTITUTE_CENTRE_ID,
                $scId,
                $_POST,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
            );
            flashSet(!empty($res['success']) ? 'inst_stu_ok' : 'inst_stu_err', (string)($res['message'] ?? 'Updated.'));
        } elseif ($act === 'request_certificate') {
            $res = submitCertificateRequests(
                INSTITUTE_CENTRE_ID,
                [$scId],
                ['remarks' => trim((string)($_POST['remarks'] ?? ''))],
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
            );
            if (!empty($res['success'])) {
                $rno = (string)($res['created'][0]['request_no'] ?? '');
                flashSet('inst_stu_ok', 'Certificate request submitted' . ($rno !== '' ? " ({$rno})" : '') . '. Open Certificate Requests to submit certification payment.');
            } else {
                flashSet('inst_stu_err', (string)($res['message'] ?? 'Unable to submit certificate request.'));
            }
        } else {
            flashSet('inst_stu_err', 'Unsupported action.');
        }
    }
    header('Location: ' . instituteUrl('students/index.php'));
    exit;
}

$page     = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 20);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$status   = 'active'; // Only active enrollments on this page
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

$titleLabel = 'Active Students';

$instStuKpiCards = [
    ['kpi_key' => 'active', 'label' => 'Active Students', 'value' => (int)($instStuStats['active_cnt'] ?? 0), 'sub' => 'Ongoing training', 'icon' => 'fa-solid fa-user-clock', 'icon_class' => 'icon-sky', 'tone' => 'sky', 'selected' => true, 'clickable' => false],
    ['kpi_key' => 'completed', 'label' => 'Completed Students', 'value' => (int)($instStuStats['completed_cnt'] ?? 0), 'sub' => 'Ready for certification', 'icon' => 'fa-solid fa-clipboard-check', 'icon_class' => 'icon-teal', 'tone' => 'teal', 'selected' => false, 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'completed', 'href' => instituteUrl('students/completed.php')],
    ['kpi_key' => 'certified', 'label' => 'Certified Students', 'value' => (int)($instStuStats['certified_cnt'] ?? 0), 'sub' => 'Issued ACESD certificates', 'icon' => 'fa-solid fa-certificate', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => false, 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'certified', 'href' => instituteUrl('students/completed.php?status=certified')],
];

$instStuPills = [
    ['label' => 'Active', 'count' => (int)($instStuStats['active_cnt'] ?? 0), 'active' => true, 'filter_key' => 'status', 'filter_val' => 'active'],
    ['label' => 'Completed', 'count' => (int)($instStuStats['completed_cnt'] ?? 0), 'active' => false, 'filter_key' => 'status', 'filter_val' => 'completed', 'href' => instituteUrl('students/completed.php')],
    ['label' => 'Certified', 'count' => (int)($instStuStats['certified_cnt'] ?? 0), 'active' => false, 'filter_key' => 'status', 'filter_val' => 'certified', 'href' => instituteUrl('students/completed.php?status=certified')],
];

$ctxHidden = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? '<input type="hidden" name="ctx" value="' . e(INSTITUTE_ACTIVE_CONTEXT) . '" data-preserve="1" />'
    : '';
$ctxParam = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? ['ctx' => INSTITUTE_ACTIVE_CONTEXT]
    : [];
$activeFilterCount = ($search !== '' ? 1 : 0) + ($source !== 'all' ? 1 : 0) + ($courseId > 0 ? 1 : 0);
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
         data-default-status="active"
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
        'back_url'            => instituteUrl('index.php'),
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
            ['label' => 'Institute Portal', 'url' => instituteUrl('index.php')],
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

        <span class="fbc-badge fbc-badge--active" title="Showing active enrollments only">
            <i class="fas fa-user-clock mr-1"></i> Active Only
        </span>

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
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <th>Student</th>
                            <th>Course</th>
                            <th class="col-priority-3">Source</th>
                            <th>Training</th>
                            <th class="col-priority-2">Certificate</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $idx => $r):
                            $srNo = (($page - 1) * $limit) + $idx + 1;
                            $st = (string)$r['sc_status'];
                            $pillCls = $st === 'certified' ? 'is-active' : ($st === 'completed' ? 'is-info' : 'is-warning');
                        ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                            <td title="<?= e($r['student_name'] . ' (' . $r['student_code'] . ') | ' . $r['mobile']) ?>">
                                <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="font-semibold text-[#082038] no-underline hover:text-sky-700"><?= e($r['student_name']) ?></a>
                            </td>
                            <td title="<?= e($r['course_title'] . (!empty($r['enrollment_no']) ? ' | ' . $r['enrollment_no'] : '')) ?>"><?= e($r['course_title']) ?></td>
                            <td class="col-priority-3 text-xs text-slate-600"><?= e(ucfirst((string)($r['registration_source'] ?? 'self'))) ?></td>
                            <td title="<?= !empty($r['completion_grade']) ? 'Grade: ' . e($r['completion_grade']) : '' ?>">
                                <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($st)) ?></span>
                            </td>
                            <td class="col-priority-2 text-xs">
                                <?php $certSt = getInstituteEnrollmentCertificateState($r, INSTITUTE_CENTRE_ID); ?>
                                <?php if (!empty($certSt['can_preview'])): ?>
                                    <div class="inline-flex flex-wrap items-center gap-1">
                                        <?= renderListingStatusPill('Received', 'success') ?>
                                        <a href="<?= e(instituteUrl('certificates/view.php?id=' . urlencode($certSt['cert_code']))) ?>" class="btn btn-xs btn-outline-primary font-semibold" title="Preview Certificate"><i class="fas fa-eye"></i> Preview</a>
                                        <a href="<?= e(instituteUrl('certificates/print.php?id=' . urlencode($certSt['cert_code']))) ?>" target="_blank" class="btn btn-xs btn-outline-success font-semibold" title="Print A4 Certificate"><i class="fas fa-print"></i> Print</a>
                                    </div>
                                <?php else: ?>
                                    <?= renderListingStatusPill($certSt['label'], $certSt['tone']) ?>
                                <?php endif; ?>
                            </td>
                            <td class="table-col-actions text-right">
                                <?php ob_start(); ?>
                                <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Profile</span></a>
                                <?php if ($st === 'active' && !instituteIsReadOnly()): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <button type="button" class="action-dropdown-item success js-open-mark-complete"
                                        data-bs-toggle="modal" data-bs-target="#markCompleteModal"
                                        data-sc-id="<?= (int)$r['student_course_id'] ?>"
                                        data-student="<?= e($r['student_name']) ?>"
                                        data-course="<?= e($r['course_title']) ?>"
                                        data-enrolled="<?= e(!empty($r['enrolled_at']) ? substr((string)$r['enrolled_at'], 0, 10) : '') ?>">
                                        <i class="fas fa-check-circle"></i> <span>Mark Complete</span>
                                    </button>
                                <?php elseif ($st === 'completed' && empty($r['cert_req_no']) && empty($r['issued_certificate_id']) && !instituteIsReadOnly()): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <form method="POST" class="m-0">
                                        <?= instituteCsrfField() ?>
                                        <input type="hidden" name="action" value="request_certificate" />
                                        <input type="hidden" name="student_course_id" value="<?= (int)$r['student_course_id'] ?>" />
                                        <button type="submit" class="action-dropdown-item view"><i class="fas fa-paper-plane"></i> <span>Request Certificate</span></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($st === 'active' && $canDeleteInstStudents): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <form method="POST" class="m-0" onsubmit="return confirm('Delete this eligible uncertified student record? Certified, request-linked, and ACETECH records are protected.');">
                                        <?= instituteCsrfField() ?>
                                        <input type="hidden" name="action" value="delete_student" />
                                        <input type="hidden" name="student_id" value="<?= (int)$r['student_db_id'] ?>" />
                                        <button type="submit" class="action-dropdown-item danger"><i class="fas fa-trash"></i> <span>Delete Student</span></button>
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
                <?php foreach ($rows as $idx => $r):
                    $srNo = (($page - 1) * $limit) + $idx + 1;
                    $st = (string)$r['sc_status'];
                    $pillCls = $st === 'certified' ? 'is-active' : ($st === 'completed' ? 'is-info' : 'is-warning');
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                    <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="mv-card-title truncate no-underline block"><?= e($r['student_name']) ?></a>
                                </div>
                                <div class="mv-card-sub"><?= e($r['mobile']) ?></div>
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
                                <?php $mCertSt = getInstituteEnrollmentCertificateState($r, INSTITUTE_CENTRE_ID); ?>
                                <span class="mv-meta-val"><?= renderListingStatusPill($mCertSt['label'], $mCertSt['tone']) ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions justify-end">
                            <?php ob_start(); ?>
                            <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Profile</span></a>
                            <?php if (!empty($certSt['can_preview'])): ?>
                                <div class="action-dropdown-divider"></div>
                                <a href="<?= e(instituteUrl('certificates/view.php?id=' . urlencode($certSt['cert_code']))) ?>" class="action-dropdown-item success"><i class="fas fa-certificate"></i> <span>Preview Certificate</span></a>
                                <a href="<?= e(instituteUrl('certificates/print.php?id=' . urlencode($certSt['cert_code']))) ?>" target="_blank" class="action-dropdown-item view"><i class="fas fa-print"></i> <span>Print Certificate</span></a>
                            <?php elseif ($st === 'active' && !instituteIsReadOnly()): ?>
                                <div class="action-dropdown-divider"></div>
                                <button type="button" class="action-dropdown-item success js-open-mark-complete"
                                    data-bs-toggle="modal" data-bs-target="#markCompleteModal"
                                    data-sc-id="<?= (int)$r['student_course_id'] ?>"
                                    data-student="<?= e($r['student_name']) ?>"
                                    data-course="<?= e($r['course_title']) ?>"
                                    data-enrolled="<?= e(!empty($r['enrolled_at']) ? substr((string)$r['enrolled_at'], 0, 10) : '') ?>">
                                    <i class="fas fa-check-circle"></i> <span>Mark Complete</span>
                                </button>
                            <?php elseif ($st === 'completed' && empty($r['cert_req_no']) && empty($r['issued_certificate_id']) && !instituteIsReadOnly()): ?>
                                <div class="action-dropdown-divider"></div>
                                <form method="POST" class="m-0">
                                    <?= instituteCsrfField() ?>
                                    <input type="hidden" name="action" value="request_certificate" />
                                    <input type="hidden" name="student_course_id" value="<?= (int)$r['student_course_id'] ?>" />
                                    <button type="submit" class="action-dropdown-item view"><i class="fas fa-paper-plane"></i> <span>Request Certificate</span></button>
                                </form>
                            <?php endif; ?>
                            <?php if ($st === 'active' && $canDeleteInstStudents): ?>
                                <div class="action-dropdown-divider"></div>
                                <form method="POST" class="m-0" onsubmit="return confirm('Delete this eligible uncertified student record?');">
                                    <?= instituteCsrfField() ?>
                                    <input type="hidden" name="action" value="delete_student" />
                                    <input type="hidden" name="student_id" value="<?= (int)$r['student_db_id'] ?>" />
                                    <button type="submit" class="action-dropdown-item danger"><i class="fas fa-trash"></i> <span>Delete Student</span></button>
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
    <?= renderListingPagination(appUrl('institute/students/index.php'), $stuQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'student(s)') ?>
    </div>

    <!-- Mark Complete Modal -->
    <div class="modal fade" id="markCompleteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content rounded-4 border-0 shadow-lg">
                <?= instituteCsrfField() ?>
                <input type="hidden" name="action" value="mark_complete" />
                <input type="hidden" name="student_course_id" id="mcScId" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-slate-900"><i class="fas fa-check-circle text-emerald-600 mr-1.5"></i>Mark Course Completed</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-3 text-xs">
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
                        <div>Student: <strong id="mcStudent"></strong></div>
                        <div class="mt-0.5">Course: <strong id="mcCourse"></strong></div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="form-label font-bold">Completion Date <span class="text-rose-600">*</span></label>
                            <input type="date" name="completed_at" id="mcDate" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required class="form-control form-control-sm" />
                        </div>
                        <div>
                            <label class="form-label font-bold">Grade (Optional)</label>
                            <select name="grade" class="form-select form-select-sm">
                                <option value="">-- Select Grade --</option>
                                <?php foreach (VALID_COMPLETION_GRADES as $gr): ?>
                                    <option value="<?= e($gr) ?>"><?= e($gr) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="form-label font-bold">Remarks (Optional)</label>
                        <input type="text" name="remarks" maxlength="500" class="form-control form-control-sm" placeholder="Assessment or practical notes..." />
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-success font-semibold">Confirm Completion</button>
                </div>
            </form>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    document.getElementById('markCompleteModal')?.addEventListener('show.bs.modal', ev => {
        window.closeAllActionMenus?.();
        const b = ev.detail?.relatedTarget ?? ev.relatedTarget;
        if (!b) return;
        
        const scId = b.getAttribute('data-sc-id') || '';
        const scIdInt = parseInt(scId, 10);
        
        // Validate enrollment ID is a positive integer
        if (!scId || scIdInt <= 0 || isNaN(scIdInt)) {
            alert('Invalid enrollment selection. Please try again.');
            // Prevent modal from showing by dismissing it
            const modal = document.getElementById('markCompleteModal');
            if (modal) {
                const bsModal = bootstrap.Modal.getInstance(modal) || new bootstrap.Modal(modal);
                bsModal.hide();
            }
            return;
        }
        
        // Clear previous modal data
        document.getElementById('mcScId').value = '';
        document.getElementById('mcStudent').textContent = '';
        document.getElementById('mcCourse').textContent = '';
        document.getElementById('mcDate').value = '<?= e(date('Y-m-d')) ?>';
        document.getElementById('mcDate').min = '';
        document.querySelector('select[name="grade"]').value = '';
        document.querySelector('input[name="remarks"]').value = '';
        
        // Populate new data
        document.getElementById('mcScId').value = scId;
        document.getElementById('mcStudent').textContent = b.getAttribute('data-student') || '';
        document.getElementById('mcCourse').textContent = b.getAttribute('data-course') || '';
        
        const enr = b.getAttribute('data-enrolled') || '';
        const dateInp = document.getElementById('mcDate');
        if (dateInp && enr) {
            dateInp.min = enr;
        } else if (dateInp) {
            dateInp.min = '';
        }
    });
    
    // Validate form before submission
    document.getElementById('markCompleteModal')?.querySelector('form')?.addEventListener('submit', function(e) {
        const scId = document.getElementById('mcScId').value;
        const scIdInt = parseInt(scId, 10);
        const completionDate = document.getElementById('mcDate').value;
        
        if (!scId || scIdInt <= 0 || isNaN(scIdInt)) {
            e.preventDefault();
            alert('Invalid enrollment ID. Please close the modal and try again.');
            return false;
        }
        
        if (!completionDate) {
            e.preventDefault();
            alert('Completion date is required.');
            return false;
        }
        
        // Disable submit button to prevent double submission
        const submitBtn = this.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Submitting...';
        }
    });
    </script>
<?php
if (is_array($instAcceptedFlash)) {
    $enrVals = [];
    foreach ((array)($instAcceptedFlash['enrollment_nos'] ?? []) as $er) {
        if (!empty($er['enrollment_no'])) {
            $enrVals[] = (string)$er['enrollment_no'];
        }
    }
    $instStuCourses = array_filter(array_map('strval', (array)($instAcceptedFlash['courses'] ?? [])));
    $instAccActions = [
        ['label' => 'Done — All Students', 'variant' => 'secondary', 'close' => true],
    ];
    $instStuDbId = (int)($instAcceptedFlash['student_db_id'] ?? 0);
    if ($instStuDbId > 0) {
        $instAccActions[] = ['label' => 'View Student Profile', 'url' => instituteUrl('students/view.php?id=' . $instStuDbId), 'variant' => 'primary'];
    }
    echo renderRegistrationSuccessModal([
        'id'          => 'inst-stu-accepted-modal',
        'open'        => true,
        'kicker'      => (string)($instAcceptedFlash['kicker'] ?? 'Enrollment Confirmed'),
        'title'       => (string)($instAcceptedFlash['title'] ?? 'Student Accepted Successfully!'),
        'message'     => 'Student enrolled successfully under ' . (string)($__instCentre['centre_name'] ?? 'your institute') . '.',
        'ref_label'   => 'Student ID',
        'ref_value'   => (string)($instAcceptedFlash['student_id'] ?? ''),
        'photo_url'   => (string)($instAcceptedFlash['photo_url'] ?? ''),
        'status_text' => (string)($instAcceptedFlash['status_text'] ?? 'Active Student'),
        'status_tone' => 'green',
        'details'     => array_values(array_filter([
            ['label' => 'Student Name', 'value' => (string)($instAcceptedFlash['full_name'] ?? '')],
            ['label' => 'Registration No.', 'value' => (string)($instAcceptedFlash['registration_no'] ?? '—'), 'mono' => true],
            !empty($enrVals) ? ['label' => 'Enrollment No.', 'value' => implode(', ', $enrVals), 'mono' => true, 'wide' => true] : null,
            ['label' => 'Course(s)', 'value' => !empty($instStuCourses) ? implode(', ', $instStuCourses) : '—', 'wide' => true],
        ])),
        'note'        => !empty($enrVals)
            ? 'Registration and enrollment numbers are linked permanently to this student.'
            : 'Registration number was generated automatically. Enrollment number will be assigned when the certificate is generated.',
        'actions'     => $instAccActions,
    ]);
}
?>
</body>
</html>
