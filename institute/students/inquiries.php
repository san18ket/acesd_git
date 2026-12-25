<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$canDeleteInstStuInq = isInstituteDeleteEnabled(INSTITUTE_CENTRE_ID, 'student_inquiries') && !instituteIsReadOnly();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('students/inquiries.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_inq_err', 'Security token invalid or expired.');
    } else {
        $act = (string)($_POST['action'] ?? '');
        $iid = (int)($_POST['inquiry_id'] ?? 0);
        if ($act === 'accept' && $iid > 0) {
            $res = acceptInquiry(
                $iid,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : 0,
                ['batch_name' => trim((string)($_POST['batch_name'] ?? ''))],
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_CENTRE_ID
            );
            if (!empty($res['success'])) {
                $_SESSION['inst_stu_accepted_flash'] = [
                    'title'           => 'Student Accepted Successfully!',
                    'kicker'          => 'Enrollment Confirmed',
                    'student_db_id'   => (int)($res['student_db_id'] ?? 0),
                    'student_id'      => (string)($res['student_id'] ?? ''),
                    'application_no'  => (string)($res['application_no'] ?? ''),
                    'full_name'       => (string)($res['full_name'] ?? ''),
                    'registration_no' => (string)($res['registration_no'] ?? ''),
                    'enrollment_nos'  => (array)($res['enrollment_nos'] ?? []),
                    'courses'         => (array)($res['courses'] ?? []),
                    'centre_label'    => (string)($res['centre_label'] ?? ''),
                    'photo_url'       => !empty($res['profile_photo']) ? instituteUrl('students/photo.php?student_id=' . (int)$res['student_db_id']) : '',
                    'status_text'     => 'Active Student',
                ];
                header('Location: ' . instituteUrl('students/index.php'));
                exit;
            }
            flashSet('inst_inq_err', (string)($res['message'] ?? 'Unable to accept inquiry.'));
        } elseif ($act === 'reject' && $iid > 0) {
            $reason = trim((string)($_POST['reason'] ?? ''));
            $res = rejectInquiry(
                $iid,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : 0,
                $reason,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_CENTRE_ID
            );
            flashSet(!empty($res['success']) ? 'inst_inq_ok' : 'inst_inq_err',
                !empty($res['success']) ? 'Student inquiry rejected and moved to Rejected Students.' : (string)($res['message'] ?? 'Unable to reject inquiry.')
            );
        } elseif ($act === 'delete' && $iid > 0) {
            $actor = currentInstituteDeleteActor();
            $auth  = canDeleteRecord('student_inquiries', $actor, $iid);
            if (!$auth['allowed']) {
                logDeniedDeletionAttempt('student_inquiries', $iid, $auth['reason'], $actor);
                flashSet('inst_inq_err', $auth['reason']);
            } else {
                $res = deleteStudentInquiry($iid, 0, INSTITUTE_CENTRE_ID);
                flashSet(!empty($res['success']) ? 'inst_inq_ok' : 'inst_inq_err', (string)($res['message'] ?? 'Operation completed.'));
            }
        }
    }
    header('Location: ' . instituteUrl('students/inquiries.php'));
    exit;
}

$page     = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 20);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$statusIn = trim((string)($_GET['status'] ?? 'Pending'));
$status   = in_array($statusIn, ['all', 'Pending', 'Accepted', 'Rejected'], true) ? $statusIn : 'Pending';
$search   = trim((string)($_GET['search'] ?? ''));
$inqStats = getInquiryStats(INSTITUTE_CENTRE_ID);

$list = listInquiries([
    'centre_id' => INSTITUTE_CENTRE_ID,
    'status'    => $status,
    'search'    => $search,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$totalInq = (int)($inqStats['Pending'] ?? 0) + (int)($inqStats['Accepted'] ?? 0) + (int)($inqStats['Rejected'] ?? 0);
$inqKpiCards = [
    ['kpi_key' => 'all', 'label' => 'Total Inquiries', 'value' => $totalInq, 'sub' => 'Institute applications', 'icon' => 'fa-solid fa-inbox', 'icon_class' => 'icon-navy', 'tone' => 'navy', 'selected' => ($status === 'all'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'all'],
    ['kpi_key' => 'pending', 'label' => 'Pending Review', 'value' => (int)($inqStats['Pending'] ?? 0), 'sub' => 'Awaiting admission check', 'icon' => 'fa-solid fa-clock', 'icon_class' => 'icon-amber', 'tone' => 'amber', 'pulse' => ((int)($inqStats['Pending'] ?? 0) > 0), 'selected' => ($status === 'Pending'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'Pending'],
    ['kpi_key' => 'accepted', 'label' => 'Accepted', 'value' => (int)($inqStats['Accepted'] ?? 0), 'sub' => 'Approved students', 'icon' => 'fa-solid fa-circle-check', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'selected' => ($status === 'Accepted'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'Accepted'],
    ['kpi_key' => 'rejected', 'label' => 'Rejected', 'value' => (int)($inqStats['Rejected'] ?? 0), 'sub' => 'Declined applications', 'icon' => 'fa-solid fa-circle-xmark', 'icon_class' => 'icon-rose', 'tone' => 'rose', 'selected' => ($status === 'Rejected'), 'clickable' => true, 'filter_key' => 'status', 'filter_val' => 'Rejected'],
];

$inqMvPills = [
    ['label' => 'All', 'count' => $totalInq, 'active' => ($status === 'all'), 'filter_key' => 'status', 'filter_val' => 'all'],
    ['label' => 'Pending', 'count' => (int)($inqStats['Pending'] ?? 0), 'active' => ($status === 'Pending'), 'filter_key' => 'status', 'filter_val' => 'Pending'],
    ['label' => 'Accepted', 'count' => (int)($inqStats['Accepted'] ?? 0), 'active' => ($status === 'Accepted'), 'filter_key' => 'status', 'filter_val' => 'Accepted'],
    ['label' => 'Rejected', 'count' => (int)($inqStats['Rejected'] ?? 0), 'active' => ($status === 'Rejected'), 'filter_key' => 'status', 'filter_val' => 'Rejected'],
];

$ctxHidden = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? '<input type="hidden" name="ctx" value="' . e(INSTITUTE_ACTIVE_CONTEXT) . '" data-preserve="1" />'
    : '';
$ctxParam = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? ['ctx' => INSTITUTE_ACTIVE_CONTEXT]
    : [];
$activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== 'Pending' ? 1 : 0);
$inqQueryParams = array_merge($ctxParam, ['status' => $status, 'search' => $search, 'limit' => $limit]);

$flashOk  = flashGet('inst_inq_ok');
$flashErr = flashGet('inst_inq_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Student Inquiries — <?= e($__instCentre['centre_name'] ?? 'Institute Portal') ?></title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(appUrl('institute/students/inquiries.php')) ?>"
         data-reset-url="<?= e(instituteUrl('students/inquiries.php')) ?>"
         data-default-status="Pending"
         data-default-limit="20">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?= renderListingMobileHeader([
        'title'               => 'Student Inquiries',
        'back_url'            => instituteUrl('index.php'),
        'action_html'         => !instituteIsReadOnly() ? '<a href="' . e(instituteUrl('students/register.php')) . '" class="mv-add-btn"><i class="fa-solid fa-user-plus"></i><span>Register</span></a>' : '',
        'form_action'         => appUrl('institute/students/inquiries.php'),
        'hidden_inputs'       => $ctxHidden,
        'search'              => $search,
        'search_placeholder'  => 'Search ref, name, mobile, email…',
        'active_filter_count' => $activeFilterCount,
        'pills'               => $inqMvPills,
    ]) ?>

    <?php
    $hdrActions = '<a href="' . e(instituteUrl('students/rejected.php')) . '" class="btn btn-outline"><i class="fas fa-user-times text-rose-600"></i><span>Rejected (' . (int)($inqStats['Rejected'] ?? 0) . ')</span></a>';
    if (!instituteIsReadOnly()) {
        $hdrActions .= '<a href="' . e(instituteUrl('students/register.php')) . '" class="btn btn-primary"><i class="fas fa-user-plus"></i><span>Direct Register Student</span></a>';
    }
    echo renderListingPageHeader([
        'title'       => 'Student Inquiries',
        'description' => 'Screen incoming student admission inquiries, accept qualified applicants, or decline ineligible applications.',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('index.php')],
            ['label' => 'Student Management', 'url' => instituteUrl('students/index.php')],
            ['label' => 'Inquiries'],
        ],
        'actions'     => $hdrActions,
    ]);
    ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <?= renderListingKpiGrid($inqKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="<?= e(appUrl('institute/students/inquiries.php')) ?>" id="listingFilterForm" class="filter-bar-compact">
        <?= $ctxHidden ?>
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search inquiry ref, student name, mobile, email…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="status" class="fbc-select" data-default="Pending" title="Inquiry Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
            <option value="Pending" <?= $status === 'Pending' ? 'selected' : '' ?>>Pending</option>
            <option value="Accepted" <?= $status === 'Accepted' ? 'selected' : '' ?>>Accepted</option>
            <option value="Rejected" <?= $status === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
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
        <?= renderListingSectionHeader('Student Inquiries', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Student Inquiries Found',
                'No student inquiries match your current search or filter criteria.',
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
                            <th class="col-priority-2">Course</th>
                            <th class="col-priority-3">Source</th>
                            <th class="col-priority-3">Date</th>
                            <th>Status</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $idx => $r):
                            $srNo = (($page - 1) * $limit) + $idx + 1;
                            $st = (string)($r['status'] ?? 'Pending');
                            $cNames = array_map(static fn($c) => (string)$c['name'], (array)($r['courses'] ?? []));
                            $pillCls = $st === 'Accepted' ? 'is-active' : ($st === 'Rejected' ? 'is-inactive' : 'is-warning');
                        ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                            <td class="font-semibold text-[#082038]" title="<?= e($r['full_name'] . ' | ' . $r['mobile'] . ' | ' . $r['email']) ?>">
                                <a href="<?= e(instituteUrl('students/inquiry_view.php?id=' . (int)$r['id'])) ?>" class="text-[#082038] hover:text-sky-700 no-underline hover:underline"><?= e($r['full_name']) ?></a>
                            </td>
                            <td class="col-priority-2 text-xs font-medium" title="<?= e(implode(', ', $cNames)) ?>"><?= e(implode(', ', $cNames) ?: '—') ?></td>
                            <td class="col-priority-3 text-xs text-slate-600"><?= e(ucfirst((string)($r['registration_source'] ?? 'self'))) ?></td>
                            <td class="col-priority-3 text-xs text-slate-600"><?= e($r['registration_date']) ?></td>
                            <td>
                                <span class="cust-toggle-pill <?= $pillCls ?>"><?= e($st) ?></span>
                            </td>
                            <td class="table-col-actions text-right">
                                <?php ob_start(); ?>
                                <a href="<?= e(instituteUrl('students/inquiry_view.php?id=' . (int)$r['id'])) ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Inquiry</span></a>
                                <?php if ($st === 'Pending' && !instituteIsReadOnly()): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <form method="POST">
                                        <?= instituteCsrfField() ?>
                                        <input type="hidden" name="action" value="accept" />
                                        <input type="hidden" name="inquiry_id" value="<?= (int)$r['id'] ?>" />
                                        <button type="submit" class="action-dropdown-item success"><i class="fas fa-check"></i> <span>Accept Inquiry</span></button>
                                    </form>
                                    <form method="POST">
                                        <?= instituteCsrfField() ?>
                                        <input type="hidden" name="action" value="reject" />
                                        <input type="hidden" name="inquiry_id" value="<?= (int)$r['id'] ?>" />
                                        <input type="hidden" name="reason" value="Rejected by institute during screening." />
                                        <button type="submit" class="action-dropdown-item danger"><i class="fas fa-times"></i> <span>Reject Inquiry</span></button>
                                    </form>
                                <?php elseif ($st === 'Accepted' && !empty($r['approved_student_id'])): ?>
                                    <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['approved_student_id'])) ?>" class="action-dropdown-item view"><i class="fas fa-user-graduate"></i> <span>View Student</span></a>
                                <?php endif; ?>
                                <?php if ($st !== 'Accepted' && $canDeleteInstStuInq): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <form method="POST" onsubmit="return confirm('Delete this unapproved student inquiry?');">
                                        <?= instituteCsrfField() ?>
                                        <input type="hidden" name="action" value="delete" />
                                        <input type="hidden" name="inquiry_id" value="<?= (int)$r['id'] ?>" />
                                        <button type="submit" class="action-dropdown-item danger"><i class="fas fa-trash"></i> <span>Delete Inquiry</span></button>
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
                    $st = (string)($r['status'] ?? 'Pending');
                    $cNames = array_map(static fn($c) => (string)$c['name'], (array)($r['courses'] ?? []));
                    $pillCls = $st === 'Accepted' ? 'is-active' : ($st === 'Rejected' ? 'is-inactive' : 'is-warning');
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                    <a href="<?= e(instituteUrl('students/inquiry_view.php?id=' . (int)$r['id'])) ?>" class="mv-card-title truncate no-underline block"><?= e($r['full_name']) ?></a>
                                </div>
                                <div class="mv-card-sub"><?= e($r['mobile']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>"><?= e($st) ?></span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item" style="grid-column:1 / -1;">
                                <span class="mv-meta-label">Courses</span>
                                <span class="mv-meta-val"><?= e(implode(', ', $cNames) ?: '—') ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions justify-end">
                            <?php ob_start(); ?>
                            <a href="<?= e(instituteUrl('students/inquiry_view.php?id=' . (int)$r['id'])) ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Inquiry</span></a>
                            <?php if ($st === 'Pending' && !instituteIsReadOnly()): ?>
                                <div class="action-dropdown-divider"></div>
                                <form method="POST">
                                    <?= instituteCsrfField() ?>
                                    <input type="hidden" name="action" value="accept" />
                                    <input type="hidden" name="inquiry_id" value="<?= (int)$r['id'] ?>" />
                                    <button type="submit" class="action-dropdown-item success"><i class="fas fa-check"></i> <span>Accept Inquiry</span></button>
                                </form>
                                <form method="POST">
                                    <?= instituteCsrfField() ?>
                                    <input type="hidden" name="action" value="reject" />
                                    <input type="hidden" name="inquiry_id" value="<?= (int)$r['id'] ?>" />
                                    <input type="hidden" name="reason" value="Rejected by institute during screening." />
                                    <button type="submit" class="action-dropdown-item danger"><i class="fas fa-times"></i> <span>Reject Inquiry</span></button>
                                </form>
                            <?php elseif ($st === 'Accepted' && !empty($r['approved_student_id'])): ?>
                                <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['approved_student_id'])) ?>" class="action-dropdown-item view"><i class="fas fa-user-graduate"></i> <span>View Student</span></a>
                            <?php endif; ?>
                            <?php if ($st !== 'Accepted' && $canDeleteInstStuInq): ?>
                                <div class="action-dropdown-divider"></div>
                                <form method="POST" onsubmit="return confirm('Delete this unapproved student inquiry?');">
                                    <?= instituteCsrfField() ?>
                                    <input type="hidden" name="action" value="delete" />
                                    <input type="hidden" name="inquiry_id" value="<?= (int)$r['id'] ?>" />
                                    <button type="submit" class="action-dropdown-item danger"><i class="fas fa-trash"></i> <span>Delete Inquiry</span></button>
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
    <?= renderListingPagination(appUrl('institute/students/inquiries.php'), $inqQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'inquiry(ies)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
