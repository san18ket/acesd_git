<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('students/completed.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_stu_comp_err', 'Security token invalid or expired.');
    } else {
        $act  = (string)($_POST['action'] ?? '');
        $scId = (int)($_POST['student_course_id'] ?? 0);
        if ($scId <= 0) {
            flashSet('inst_stu_comp_err', 'Invalid enrollment selection.');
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
                flashSet('inst_stu_comp_ok', 'Certificate request submitted' . ($rno !== '' ? " ({$rno})" : '') . '. Open Certificate Requests to submit certification payment.');
            } else {
                flashSet('inst_stu_comp_err', (string)($res['message'] ?? 'Unable to submit certificate request.'));
            }
        } else {
            flashSet('inst_stu_comp_err', 'Unsupported action.');
        }
    }
    header('Location: ' . instituteUrl('students/completed.php'));
    exit;
}

$page     = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 20);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$status   = trim((string)($_GET['status'] ?? 'completed'));
$source   = trim((string)($_GET['source'] ?? 'all'));
$courseId = (int)($_GET['course_id'] ?? 0);
$search         = trim((string)($_GET['search'] ?? ''));
$completionDate = trim((string)($_GET['completion_date'] ?? $_GET['date'] ?? ''));
if ($completionDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $completionDate)) {
    $completionDate = '';
}

// Validate status
$allowedStatuses = ['completed', 'certified', 'all'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = 'completed';
}

$filters = [
    'status'          => $status,
    'source'          => $source,
    'course_id'       => $courseId,
    'search'          => $search,
    'completion_date' => $completionDate,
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

// Certificate request stats for completed/certified enrollments
$crStmt = getPdo()->prepare("
    SELECT
        SUM(CASE WHEN cr.`status` IN ('pending','under_review','correction_required') THEN 1 ELSE 0 END) AS pending_req,
        SUM(CASE WHEN cr.`status` = 'issued' THEN 1 ELSE 0 END) AS issued_req
    FROM `certificate_requests` cr
    INNER JOIN `student_courses` sc ON sc.`id` = cr.`student_course_id` AND cr.`active_student_course_id` = sc.`id`
    WHERE sc.`centre_id` = :cid AND sc.`status` IN ('completed', 'certified')
");
$crStmt->execute([':cid' => INSTITUTE_CENTRE_ID]);
$crStats = $crStmt->fetch(PDO::FETCH_ASSOC) ?: ['pending_req' => 0, 'issued_req' => 0];

$titleLabel = match ($status) {
    'completed' => 'Completed Students',
    'certified' => 'Certified Students',
    'all'       => 'Completed & Certified Students',
    default     => 'Completed Students',
};

$instStuKpiCards = [
    ['kpi_key' => 'completed', 'label' => 'Completed Students', 'value' => (int)($instStuStats['completed_cnt'] ?? 0), 'sub' => 'Coursework finished', 'icon' => 'fa-solid fa-clipboard-check', 'icon_class' => 'icon-teal', 'tone' => 'teal', 'selected' => ($status === 'completed' || $status === 'all'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'completed', 'href' => instituteUrl('students/completed.php?status=completed')],
    ['kpi_key' => 'ready_cert', 'label' => 'Ready for Certificate', 'value' => max(0, (int)($instStuStats['completed_cnt'] ?? 0) - (int)($crStats['pending_req'] ?? 0) - (int)($crStats['issued_req'] ?? 0)), 'sub' => 'Completed, no cert request', 'icon' => 'fa-solid fa-file-signature', 'icon_class' => 'icon-sky', 'tone' => 'sky', 'selected' => false, 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'completed', 'href' => instituteUrl('students/completed.php?status=completed')],
    ['kpi_key' => 'cert_requested', 'label' => 'Certificate Requested', 'value' => (int)($crStats['pending_req'] ?? 0), 'sub' => 'Awaiting payment/verification', 'icon' => 'fa-solid fa-file-signature', 'icon_class' => 'icon-amber', 'tone' => 'amber', 'selected' => false, 'clickable' => false],
    ['kpi_key' => 'certified', 'label' => 'Certified Students', 'value' => (int)($instStuStats['certified_cnt'] ?? 0), 'sub' => 'Issued ACESD certificates', 'icon' => 'fa-solid fa-certificate', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => ($status === 'certified'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'certified', 'href' => instituteUrl('students/completed.php?status=certified')],
];

$instStuPills = [
    ['label' => 'All', 'count' => (int)($instStuStats['completed_cnt'] ?? 0) + (int)($instStuStats['certified_cnt'] ?? 0), 'active' => ($status === 'all'), 'filter_key' => 'status', 'filter_val' => 'all', 'href' => instituteUrl('students/completed.php')],
    ['label' => 'Completed', 'count' => (int)($instStuStats['completed_cnt'] ?? 0), 'active' => ($status === 'completed'), 'filter_key' => 'status', 'filter_val' => 'completed', 'href' => instituteUrl('students/completed.php?status=completed')],
    ['label' => 'Certified', 'count' => (int)($instStuStats['certified_cnt'] ?? 0), 'active' => ($status === 'certified'), 'filter_key' => 'status', 'filter_val' => 'certified', 'href' => instituteUrl('students/completed.php?status=certified')],
];

$ctxHidden = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? '<input type="hidden" name="ctx" value="' . e(INSTITUTE_ACTIVE_CONTEXT) . '" data-preserve="1" />'
    : '';
$ctxParam = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? ['ctx' => INSTITUTE_ACTIVE_CONTEXT]
    : [];
$activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== 'completed' ? 1 : 0) + ($source !== 'all' ? 1 : 0) + ($courseId > 0 ? 1 : 0) + ($completionDate !== '' ? 1 : 0);
$stuQueryParams = array_merge($ctxParam, ['status' => $status, 'source' => $source, 'course_id' => $courseId, 'search' => $search, 'completion_date' => $completionDate, 'limit' => $limit]);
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
         data-base-url="<?= e(appUrl('institute/students/completed.php')) ?>"
         data-reset-url="<?= e(instituteUrl('students/completed.php')) ?>"
         data-default-status="completed"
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
                <select name="source" id="mvFilterSource" data-default="all">
                    <option value="all"' . ($source === 'all' ? ' selected' : '') . '>All Sources</option>
                    <option value="self"' . ($source === 'self' ? ' selected' : '') . '>Self Registration</option>
                    <option value="institute"' . ($source === 'institute' ? ' selected' : '') . '>Institute Registration</option>
                </select>
            </div>
            <div class="mv-filter-field">
                <label>Course</label>
                <select name="course_id" id="mvFilterCourse" data-default="0">' . $courseOptsHtml . '</select>
            </div>
            <div class="mv-filter-field">
                <label>Certificate Status</label>
                <select name="status" id="mvFilterCertStatus" data-default="completed">
                    <option value="completed"' . ($status === 'completed' ? ' selected' : '') . '>Completed</option>
                    <option value="certified"' . ($status === 'certified' ? ' selected' : '') . '>Certified</option>
                    <option value="all"' . ($status === 'all' ? ' selected' : '') . '>All</option>
                </select>
            </div>
            <div class="mv-filter-field">
                <label>Completion Date</label>
                <input type="date" name="completion_date" id="mvFilterCompletionDate" value="' . e($completionDate) . '" data-default="">
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => $titleLabel,
        'back_url'            => instituteUrl('dashboard.php'),
        'action_html'         => '',
        'form_action'         => appUrl('institute/students/completed.php'),
        'hidden_inputs'       => $ctxHidden,
        'search'              => $search,
        'search_placeholder'  => 'Search ID, name, mobile, enroll no…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $instStuPills,
    ]);
    ?>

    <?php
    $hdrActions = '';

    echo renderListingPageHeader([
        'title'       => $titleLabel,
        'description' => 'View and manage students who have successfully completed their training.',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('dashboard.php')],
            ['label' => 'Student Management'],
            ['label' => $titleLabel],
        ],
        'actions'     => $hdrActions,
    ]);
    ?>

    <?php if ($okMsg = flashGet('inst_stu_comp_ok')): ?>
        <div class="alert alert-success flex items-center gap-2 mb-3 rounded-2xl" role="alert"><i class="fas fa-check-circle"></i> <span><?= e($okMsg) ?></span></div>
    <?php endif; ?>
    <?php if ($errMsg = flashGet('inst_stu_comp_err')): ?>
        <div class="alert alert-danger flex items-center gap-2 mb-3 rounded-2xl" role="alert"><i class="fas fa-exclamation-triangle"></i> <span><?= e($errMsg) ?></span></div>
    <?php endif; ?>

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($instStuKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="<?= e(appUrl('institute/students/completed.php')) ?>" id="listingFilterForm" class="filter-bar-compact">
        <?= $ctxHidden ?>
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon" id="fbcSearchIcon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search student ID, name, mobile, enrollment no…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-search-clear" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="status" class="fbc-select" data-default="completed" data-mobile-sync="mvFilterCertStatus" title="Certificate Status">
            <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Completed</option>
            <option value="certified" <?= $status === 'certified' ? 'selected' : '' ?>>Certified</option>
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All</option>
        </select>

        <select name="source" class="fbc-select" data-default="all" data-mobile-sync="mvFilterSource" title="Registration Source">
            <option value="all" <?= $source === 'all' ? 'selected' : '' ?>>All Sources</option>
            <option value="self" <?= $source === 'self' ? 'selected' : '' ?>>Self Registration</option>
            <option value="institute" <?= $source === 'institute' ? 'selected' : '' ?>>Institute Registration</option>
        </select>

        <select name="course_id" class="fbc-select" data-default="0" data-mobile-sync="mvFilterCourse" title="Course">
            <option value="0">All Courses</option>
            <?php foreach ($authCourses as $ac): ?>
            <option value="<?= (int)$ac['id'] ?>" <?= $courseId === (int)$ac['id'] ? 'selected' : '' ?>><?= e($ac['title']) ?></option>
            <?php endforeach; ?>
        </select>

        <input type="date" name="completion_date" value="<?= e($completionDate) ?>" data-default="" data-mobile-sync="mvFilterCompletionDate" class="fbc-date" title="Completion Date">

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
                'No completed or certified student enrollments match your selected filters for this institute.',
                $activeFilterCount > 0
                    ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>'
                    : '',
                'fas fa-clipboard-check'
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
                            <th class="col-priority-2">Completion Date</th>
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
                            <td class="col-priority-2 text-xs text-slate-600"><?= e($r['completed_at'] ?? '—') ?></td>
                            <td class="col-priority-2 text-xs">
                                <?php $certSt = getInstituteEnrollmentCertificateState($r, INSTITUTE_CENTRE_ID); ?>
                                <?php if (!empty($certSt['can_preview'])): ?>
                                    <div class="inline-flex flex-wrap items-center gap-1">
                                        <?= renderListingStatusPill('Received', 'success') ?>
                                        <a href="<?= e(instituteUrl('certificates/view.php?id=' . urlencode($certSt['cert_code']))) ?>" class="btn btn-xs btn-outline-primary font-semibold"><i class="fas fa-eye"></i> Preview</a>
                                        <a href="<?= e(instituteUrl('certificates/print.php?id=' . urlencode($certSt['cert_code']))) ?>" target="_blank" class="btn btn-xs btn-outline-success font-semibold"><i class="fas fa-print"></i> Print</a>
                                    </div>
                                <?php else: ?>
                                    <?= renderListingStatusPill($certSt['label'], $certSt['tone']) ?>
                                <?php endif; ?>
                            </td>
                            <td class="table-col-actions text-right">
                                <?php ob_start(); ?>
                                <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Profile</span></a>
                                <?php if (!empty($certSt['can_preview'])): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <a href="<?= e(instituteUrl('certificates/view.php?id=' . urlencode($certSt['cert_code']))) ?>" class="action-dropdown-item success"><i class="fas fa-certificate"></i> <span>Preview Certificate</span></a>
                                    <a href="<?= e(instituteUrl('certificates/print.php?id=' . urlencode($certSt['cert_code']))) ?>" target="_blank" class="action-dropdown-item view"><i class="fas fa-print"></i> <span>Print Certificate</span></a>
                                    <?php if (!empty($r['cert_req_id'])): ?>
                                        <a href="<?= e(instituteUrl('certificates/request_view.php?id=' . (int)$r['cert_req_id'])) ?>" class="action-dropdown-item view" target="_blank"><i class="fas fa-file-alt"></i> <span>Request Details</span></a>
                                    <?php endif; ?>
                                <?php elseif ($st === 'completed' && empty($r['cert_req_no']) && empty($r['issued_certificate_id']) && !instituteIsReadOnly()): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <form method="POST" class="m-0">
                                        <?= instituteCsrfField() ?>
                                        <input type="hidden" name="action" value="request_certificate" />
                                        <input type="hidden" name="student_course_id" value="<?= (int)$r['student_course_id'] ?>" />
                                        <button type="submit" class="action-dropdown-item view"><i class="fas fa-paper-plane"></i> <span>Request Certificate</span></button>
                                    </form>
                                <?php elseif (!empty($r['cert_req_no']) && $r['cert_req_status'] !== 'issued' && !instituteIsReadOnly()): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <a href="<?= e(instituteUrl('certificates/request_view.php?id=' . (int)$r['cert_req_id'])) ?>" class="action-dropdown-item warning" target="_blank"><i class="fas fa-edit"></i> <span>View Request</span></a>
                                    <?php if (in_array($r['cert_req_payment_status'], ['unpaid', 'payment_submitted', 'partially_paid'], true)): ?>
                                        <a href="<?= e(instituteUrl('payments/pay.php?request_id=' . (int)$r['cert_req_id'])) ?>" class="action-dropdown-item success"><i class="fas fa-rupee-sign"></i> <span>Make Payment</span></a>
                                    <?php endif; ?>
                                <?php elseif (!empty($r['cert_req_id'])): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <a href="<?= e(instituteUrl('certificates/request_view.php?id=' . (int)$r['cert_req_id'])) ?>" class="action-dropdown-item view" target="_blank"><i class="fas fa-file-alt"></i> <span>Request Details</span></a>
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
                                <span class="mv-meta-label">Completed</span>
                                <span class="mv-meta-val"><?= e($r['completed_at'] ?? '—') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Certificate</span>
                                <?php $mCertSt = getInstituteEnrollmentCertificateState($r, INSTITUTE_CENTRE_ID); ?>
                                <span class="mv-meta-val"><?= renderListingStatusPill($mCertSt['label'], $mCertSt['tone']) ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions justify-between gap-2">
                            <?php if (!empty($mCertSt['can_preview'])): ?>
                                <div class="inline-flex gap-1.5">
                                    <a href="<?= e(instituteUrl('certificates/view.php?id=' . urlencode($mCertSt['cert_code']))) ?>" class="btn btn-xs btn-outline-primary font-semibold"><i class="fas fa-eye mr-1"></i>Preview</a>
                                    <a href="<?= e(instituteUrl('certificates/print.php?id=' . urlencode($mCertSt['cert_code']))) ?>" target="_blank" class="btn btn-xs btn-outline-success font-semibold"><i class="fas fa-print mr-1"></i>Print</a>
                                </div>
                            <?php endif; ?>
                            <?php ob_start(); ?>
                            <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Profile</span></a>
                            <?php if (!empty($mCertSt['can_preview'])): ?>
                                <div class="action-dropdown-divider"></div>
                                <a href="<?= e(instituteUrl('certificates/view.php?id=' . urlencode($mCertSt['cert_code']))) ?>" class="action-dropdown-item success"><i class="fas fa-certificate"></i> <span>Preview Certificate</span></a>
                                <a href="<?= e(instituteUrl('certificates/print.php?id=' . urlencode($mCertSt['cert_code']))) ?>" target="_blank" class="action-dropdown-item view"><i class="fas fa-print"></i> <span>Print Certificate</span></a>
                            <?php elseif ($st === 'completed' && empty($r['cert_req_no']) && empty($r['issued_certificate_id']) && !instituteIsReadOnly()): ?>
                                <div class="action-dropdown-divider"></div>
                                <form method="POST" class="m-0">
                                    <?= instituteCsrfField() ?>
                                    <input type="hidden" name="action" value="request_certificate" />
                                    <input type="hidden" name="student_course_id" value="<?= (int)$r['student_course_id'] ?>" />
                                    <button type="submit" class="action-dropdown-item view"><i class="fas fa-paper-plane"></i> <span>Request Certificate</span></button>
                                </form>
                            <?php elseif (!empty($r['cert_req_no']) && $r['cert_req_status'] !== 'issued' && !instituteIsReadOnly()): ?>
                                <div class="action-dropdown-divider"></div>
                                <a href="<?= e(instituteUrl('certificates/request_view.php?id=' . (int)$r['cert_req_id'])) ?>" class="action-dropdown-item warning" target="_blank"><i class="fas fa-edit"></i> <span>View Request</span></a>
                                <?php if (in_array($r['cert_req_payment_status'], ['unpaid', 'payment_submitted', 'partially_paid'], true)): ?>
                                    <a href="<?= e(instituteUrl('payments/pay.php?request_id=' . (int)$r['cert_req_id'])) ?>" class="action-dropdown-item success"><i class="fas fa-rupee-sign"></i> <span>Make Payment</span></a>
                                <?php endif; ?>
                            <?php elseif (!empty($r['cert_req_id'])): ?>
                                <div class="action-dropdown-divider"></div>
                                <a href="<?= e(instituteUrl('certificates/request_view.php?id=' . (int)$r['cert_req_id'])) ?>" class="action-dropdown-item view" target="_blank"><i class="fas fa-file-alt"></i> <span>Request Details</span></a>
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
    <?= renderListingPagination(appUrl('institute/students/completed.php'), $stuQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'student(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    // Mobile certificate status filter sync
    document.getElementById('mvFilterCertStatus')?.addEventListener('change', function() {
        const statusSelect = document.querySelector('select[name="status"]');
        if (statusSelect) statusSelect.value = this.value;
    });
    </script>
</body>
</html>