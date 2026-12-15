<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../functions/inquiries.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('students/rejected.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_rej_err', 'Security token invalid or expired.');
    } else {
        $act = (string)($_POST['action'] ?? '');
        $iid = (int)($_POST['inquiry_id'] ?? 0);
        if ($act === 'reopen' && $iid > 0) {
            $res = reopenInquiry(
                $iid,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : 0,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_CENTRE_ID
            );
            flashSet(!empty($res['success']) ? 'inst_rej_ok' : 'inst_rej_err',
                !empty($res['success'])
                    ? 'Student inquiry reopened and moved back to Pending Student Inquiries.'
                    : (string)($res['message'] ?? 'Unable to reopen inquiry.')
            );
        }
    }
    header('Location: ' . instituteUrl('students/rejected.php'));
    exit;
}

$page       = max(1, (int)($_GET['page'] ?? 1));
$limitRaw   = (int)($_GET['limit'] ?? 20);
$limit      = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$search     = trim((string)($_GET['search'] ?? ''));
$res        = listInquiries(['centre_id' => INSTITUTE_CENTRE_ID, 'status' => 'Rejected', 'search' => $search], $page, $limit);
$rows       = $res['rows'];
$total      = (int)$res['total'];
$totalPages = max(1, (int)ceil($total / $limit));
$inqStats   = getInquiryStats(INSTITUTE_CENTRE_ID);

$rejKpiCards = [
    ['kpi_key' => 'rejected', 'label' => 'Rejected Inquiries', 'value' => (int)($inqStats['Rejected'] ?? 0), 'sub' => 'Declined at institute', 'icon' => 'fa-solid fa-user-times', 'icon_class' => 'icon-rose', 'tone' => 'rose', 'selected' => true],
    ['kpi_key' => 'pending', 'label' => 'Pending Review', 'value' => (int)($inqStats['Pending'] ?? 0), 'sub' => 'Open Inquiries →', 'icon' => 'fa-solid fa-clock', 'icon_class' => 'icon-amber', 'tone' => 'amber', 'clickable' => true, 'href' => instituteUrl('students/inquiries.php?status=Pending')],
    ['kpi_key' => 'accepted', 'label' => 'Accepted Students', 'value' => (int)($inqStats['Accepted'] ?? 0), 'sub' => 'Enrolled learners →', 'icon' => 'fa-solid fa-user-check', 'icon_class' => 'icon-emerald', 'tone' => 'emerald', 'clickable' => true, 'href' => instituteUrl('students/index.php')],
];

$ctxHidden = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? '<input type="hidden" name="ctx" value="' . e(INSTITUTE_ACTIVE_CONTEXT) . '" data-preserve="1" />'
    : '';
$ctxParam = (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '')
    ? ['ctx' => INSTITUTE_ACTIVE_CONTEXT]
    : [];
$activeFilterCount = $search !== '' ? 1 : 0;
$rejQueryParams = array_merge($ctxParam, ['search' => $search, 'limit' => $limit]);

$ok  = flashGet('inst_rej_ok');
$err = flashGet('inst_rej_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Rejected Students — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(appUrl('institute/students/rejected.php')) ?>"
         data-reset-url="<?= e(instituteUrl('students/rejected.php')) ?>"
         data-default-status=""
         data-default-limit="20">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?= renderListingMobileHeader([
        'title'               => 'Rejected Students',
        'back_url'            => instituteUrl('students/inquiries.php'),
        'action_html'         => '<a href="' . e(instituteUrl('students/inquiries.php')) . '" class="mv-add-btn"><i class="fa-solid fa-inbox"></i><span>Inquiries</span></a>',
        'form_action'         => appUrl('institute/students/rejected.php'),
        'hidden_inputs'       => $ctxHidden,
        'search'              => $search,
        'search_placeholder'  => 'Search ref, name, mobile, email…',
        'active_filter_count' => $activeFilterCount,
    ]) ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Rejected Student Inquiries',
        'description' => 'Review declined institute applications and reopen records back to pending inquiries when needed.',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('dashboard.php')],
            ['label' => 'Student Inquiries', 'url' => instituteUrl('students/inquiries.php')],
            ['label' => 'Rejected'],
        ],
        'actions'     => '<a href="' . e(instituteUrl('students/inquiries.php')) . '" class="btn btn-outline"><i class="fas fa-inbox"></i><span>Pending (' . (int)($inqStats['Pending'] ?? 0) . ')</span></a><a href="' . e(instituteUrl('students/index.php')) . '" class="btn btn-primary"><i class="fas fa-users"></i><span>All Students</span></a>',
    ]) ?>

    <?php if ($ok): ?>
        <div class="alert alert-success flex flex-wrap items-center justify-between gap-2 mb-3 rounded-2xl" role="alert">
            <span><i class="fas fa-check-circle mr-1"></i> <?= e($ok) ?></span>
            <a href="<?= e(instituteUrl('students/inquiries.php')) ?>" class="btn btn-sm btn-outline-success">View Pending Inquiries</a>
        </div>
    <?php endif; ?>
    <?php if ($err): ?>
        <div class="alert alert-danger flex items-center gap-2 mb-3 rounded-2xl" role="alert">
            <i class="fas fa-exclamation-triangle"></i> <span><?= e($err) ?></span>
        </div>
    <?php endif; ?>

    <?= renderListingKpiGrid($rejKpiCards, 'listingKpiGrid', 'booking-kpi-grid--3') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="<?= e(appUrl('institute/students/rejected.php')) ?>" id="listingFilterForm" class="filter-bar-compact">
        <?= $ctxHidden ?>
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search application no, student name, mobile or email…" autocomplete="off" />
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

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
        <?= renderListingSectionHeader('Rejected Inquiries', $total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Rejected Inquiries Found',
                'Any inquiry rejected from Pending Student Inquiries appears here for review or reopening.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-user-times'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Ref &amp; Student</th>
                            <th class="col-priority-3">Source</th>
                            <th class="col-priority-2">Courses</th>
                            <th class="col-priority-2">Rejection Reason</th>
                            <th class="col-priority-3">Rejected On</th>
                            <th class="table-col-actions text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row):
                            $courseNames = array_map(static fn($c) => (string)$c['name'], $row['courses'] ?? []);
                            $reasonText  = trim((string)($row['admin_notes'] ?? ''));
                            $rejDate     = !empty($row['reviewed_at']) ? date('d M Y, h:i A', strtotime((string)$row['reviewed_at'])) : date('d M Y', strtotime((string)$row['created_at']));
                            $revBy       = trim((string)($row['reviewer_institute_username'] ?? $row['reviewer_name'] ?? ''));
                        ?>
                        <tr>
                            <td>
                                <div class="font-mono text-rose-700 font-bold text-xs"><?= e($row['application_no']) ?></div>
                                <div class="tbl-primary-text mt-0.5"><?= e($row['full_name']) ?></div>
                                <div class="tbl-sub-text"><?= e($row['mobile']) ?> &bull; <?= e($row['email']) ?></div>
                            </td>
                            <td class="col-priority-3">
                                <span class="badge bg-indigo-100 text-indigo-800"><?= e(ucfirst((string)($row['registration_source'] ?? 'self'))) ?></span>
                            </td>
                            <td class="col-priority-2">
                                <div class="font-semibold text-xs text-slate-800"><?= e(implode(', ', $courseNames) ?: '—') ?></div>
                            </td>
                            <td class="col-priority-2">
                                <div class="text-xs text-rose-800 bg-rose-50 border border-rose-200 rounded-lg px-2.5 py-1.5 max-w-xs">
                                    <?= e($reasonText !== '' ? $reasonText : 'Rejected without specific note') ?>
                                </div>
                            </td>
                            <td class="col-priority-3 text-xs">
                                <div class="text-slate-700 font-medium"><?= e($rejDate) ?></div>
                                <?php if ($revBy !== ''): ?>
                                    <div class="tbl-sub-text mt-0.5">By <?= e($revBy) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="table-col-actions text-right">
                                <?php if (!instituteIsReadOnly()): ?>
                                    <form method="POST" action="<?= e(instituteUrl('students/rejected.php')) ?>" class="inline">
                                        <?= instituteCsrfField() ?>
                                        <input type="hidden" name="action" value="reopen" />
                                        <input type="hidden" name="inquiry_id" value="<?= (int)$row['id'] ?>" />
                                        <button type="submit" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-undo mr-1"></i> Reopen
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="cust-toggle-pill is-muted">View Only</span>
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
                    $courseNames = array_map(static fn($c) => (string)$c['name'], $row['courses'] ?? []);
                    $reasonText  = trim((string)($row['admin_notes'] ?? ''));
                    $rejDate     = !empty($row['reviewed_at']) ? date('d M Y', strtotime((string)$row['reviewed_at'])) : date('d M Y', strtotime((string)$row['created_at']));
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($row['full_name']) ?></div>
                                <div class="mv-card-sub"><?= e($row['application_no']) ?> &bull; <?= e($row['mobile']) ?></div>
                            </div>
                            <span class="cust-toggle-pill is-inactive">Rejected</span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item" style="grid-column:1 / -1;">
                                <span class="mv-meta-label">Courses</span>
                                <span class="mv-meta-val"><?= e(implode(', ', $courseNames) ?: '—') ?></span>
                            </div>
                            <div class="mv-meta-item" style="grid-column:1 / -1;">
                                <span class="mv-meta-label">Reason (<?= e($rejDate) ?>)</span>
                                <span class="mv-meta-val text-rose-700"><?= e($reasonText !== '' ? $reasonText : 'Rejected without specific note') ?></span>
                            </div>
                        </div>
                        <?php if (!instituteIsReadOnly()): ?>
                        <div class="mv-card-actions">
                            <form method="POST" action="<?= e(instituteUrl('students/rejected.php')) ?>" class="w-full">
                                <?= instituteCsrfField() ?>
                                <input type="hidden" name="action" value="reopen" />
                                <input type="hidden" name="inquiry_id" value="<?= (int)$row['id'] ?>" />
                                <button type="submit" class="mv-card-btn mv-card-btn--primary w-full justify-center">
                                    <i class="fas fa-undo"></i> Reopen to Inquiries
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
    <?= renderListingPagination(appUrl('institute/students/rejected.php'), $rejQueryParams, $page, $totalPages, $total, $limit, 'listingPaginationWrapper', 'rejected inquiry(ies)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
