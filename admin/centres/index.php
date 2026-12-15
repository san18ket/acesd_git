<?php
$requiredPermission = 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$page       = max(1, (int)($_GET['page'] ?? 1));
$limitRaw   = (int)($_GET['limit'] ?? 15);
$limit      = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 15;
$type       = trim((string)($_GET['type'] ?? 'all'));
$status     = trim((string)($_GET['status'] ?? 'all'));
$authStatus = trim((string)($_GET['auth_status'] ?? 'all'));
$search     = trim((string)($_GET['search'] ?? ''));

$isAuthCentresView = ($type === 'authorised_centre');
$counts = getCentreCountsByType();

if ($isAuthCentresView) {
    $list       = listAuthorisedCentresWithStats([
        'search'      => $search,
        'auth_status' => $authStatus,
    ], $page, $limit);
    $locations  = $list['rows'];
    $total      = $list['total'];
    $totalPages = max(1, (int)ceil($total / $limit));

    $authStats = getPdo()->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN COALESCE(`auth_status`, 'active') = 'active' THEN 1 ELSE 0 END) AS active_cnt,
            SUM(CASE WHEN `auth_status` = 'suspended' THEN 1 ELSE 0 END) AS suspended_cnt
        FROM `centres`
        WHERE `centre_type` = 'authorised_centre'
    ")->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'active_cnt' => 0, 'suspended_cnt' => 0];
    $instStudentsCnt = (int)getPdo()->query("SELECT COUNT(DISTINCT `student_id`) FROM `student_courses` WHERE `centre_id` IS NOT NULL")->fetchColumn();

    $centresKpiCards = [
        [
            'kpi_key'    => 'all',
            'label'      => 'Total Institutes',
            'value'      => (int)($authStats['total'] ?? 0),
            'sub'        => 'Authorized training centres',
            'icon'       => 'fa-solid fa-building',
            'icon_class' => 'icon-navy',
            'tone'       => 'navy',
            'selected'   => ($authStatus === 'all'),
            'clickable'  => true,
            'filter_key' => 'auth_status',
            'filter_val' => 'all',
        ],
        [
            'kpi_key'    => 'active',
            'label'      => 'Active Institutes',
            'value'      => (int)($authStats['active_cnt'] ?? 0),
            'sub'        => 'Verified partner centres',
            'icon'       => 'fa-solid fa-circle-check',
            'icon_class' => 'icon-emerald',
            'tone'       => 'emerald',
            'selected'   => ($authStatus === 'active'),
            'clickable'  => true,
            'filter_key' => 'auth_status',
            'filter_val' => 'active',
        ],
        [
            'kpi_key'    => 'suspended',
            'label'      => 'Suspended Institutes',
            'value'      => (int)($authStats['suspended_cnt'] ?? 0),
            'sub'        => 'Portal / intake paused',
            'icon'       => 'fa-solid fa-ban',
            'icon_class' => 'icon-amber',
            'tone'       => 'amber',
            'selected'   => ($authStatus === 'suspended'),
            'clickable'  => true,
            'filter_key' => 'auth_status',
            'filter_val' => 'suspended',
        ],
        [
            'kpi_key'    => 'students',
            'label'      => 'Total Students',
            'value'      => $instStudentsCnt,
            'sub'        => 'Unique partner learners',
            'icon'       => 'fa-solid fa-user-graduate',
            'icon_class' => 'icon-sky',
            'tone'       => 'sky',
        ],
    ];
    $centresMvPills = [
        ['label' => 'All', 'count' => (int)($authStats['total'] ?? 0), 'active' => ($authStatus === 'all'), 'filter_key' => 'auth_status', 'filter_val' => 'all'],
        ['label' => 'Active', 'count' => (int)($authStats['active_cnt'] ?? 0), 'active' => ($authStatus === 'active'), 'filter_key' => 'auth_status', 'filter_val' => 'active'],
        ['label' => 'Suspended', 'count' => (int)($authStats['suspended_cnt'] ?? 0), 'active' => ($authStatus === 'suspended'), 'filter_key' => 'auth_status', 'filter_val' => 'suspended'],
    ];
} else {
    $filters = [
        'centre_type' => in_array($type, VALID_CENTRE_TYPES, true) ? $type : '',
        'status'      => $status,
        'search'      => $search,
    ];
    $list       = listCentresAdmin($filters, $page, $limit);
    $locations  = $list['rows'];
    $total      = $list['total'];
    $totalPages = max(1, (int)ceil($total / $limit));

    $publicActiveCnt = (int)getPdo()->query("SELECT COUNT(*) FROM `centres` WHERE `status` = 1")->fetchColumn();
    $centresKpiCards = [
        [
            'kpi_key'    => 'all',
            'label'      => 'Total Locations',
            'value'      => (int)($counts['all'] ?? 0),
            'sub'        => 'All offices & centres',
            'icon'       => 'fa-solid fa-map-location-dot',
            'icon_class' => 'icon-navy',
            'tone'       => 'navy',
            'selected'   => ($type === 'all' || $type === ''),
            'clickable'  => true,
            'href'       => 'index.php',
        ],
        [
            'kpi_key'    => 'office',
            'label'      => 'Enrollment Offices',
            'value'      => (int)($counts['enrollment_office'] ?? 0),
            'sub'        => 'Official ACESD branches',
            'icon'       => 'fa-solid fa-landmark',
            'icon_class' => 'icon-amber',
            'tone'       => 'amber',
            'selected'   => ($type === 'enrollment_office'),
            'clickable'  => true,
            'href'       => 'index.php?type=enrollment_office',
        ],
        [
            'kpi_key'    => 'authorised',
            'label'      => 'Authorised Centres',
            'value'      => (int)($counts['authorised_centre'] ?? 0),
            'sub'        => 'Open institute analytics →',
            'icon'       => 'fa-solid fa-building',
            'icon_class' => 'icon-sky',
            'tone'       => 'sky',
            'clickable'  => true,
            'href'       => 'index.php?type=authorised_centre',
        ],
        [
            'kpi_key'    => 'public',
            'label'      => 'Active Public Listings',
            'value'      => $publicActiveCnt,
            'sub'        => 'Visible on public finder',
            'icon'       => 'fa-solid fa-eye',
            'icon_class' => 'icon-emerald',
            'tone'       => 'emerald',
        ],
    ];
    $centresMvPills = [
        ['label' => 'All', 'count' => (int)($counts['all'] ?? 0), 'active' => ($status === 'all'), 'filter_key' => 'status', 'filter_val' => 'all'],
        ['label' => 'Active', 'count' => $publicActiveCnt, 'active' => ($status === '1'), 'filter_key' => 'status', 'filter_val' => '1'],
        ['label' => 'Inactive', 'count' => max(0, (int)($counts['all'] ?? 0) - $publicActiveCnt), 'active' => ($status === '0'), 'filter_key' => 'status', 'filter_val' => '0'],
    ];
}

$activeFilterCount = 0;
if ($search !== '') $activeFilterCount++;
if ($isAuthCentresView && $authStatus !== 'all') $activeFilterCount++;
if (!$isAuthCentresView && $status !== 'all') $activeFilterCount++;

$centreQueryParams = [
    'type'        => $type,
    'status'      => $status,
    'auth_status' => $authStatus,
    'search'      => $search,
    'limit'       => $limit,
];
$resetUrl = $isAuthCentresView ? adminUrl('centres/index.php?type=authorised_centre') : ($type !== 'all' ? adminUrl('centres/index.php?type=' . urlencode($type)) : adminUrl('centres/index.php'));

$flashSuccess = flashGet('centres_success');
$flashError   = flashGet('centres_error');
$csrf         = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <style>
        .type-tab { display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 50px; font-size: .8rem; font-weight: 700; text-decoration: none; border: 1px solid #cbd5e1; color: #334155; background: #fff; white-space: nowrap; flex-shrink: 0; }
        .type-tab.active { background: linear-gradient(135deg, #002d54, #0284c7); color: #fff; border-color: transparent; }
        .type-tabs-bar { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
        @media (max-width: 768px) {
            .type-tabs-bar { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; padding-bottom: 2px; }
            .type-tabs-bar::-webkit-scrollbar { display: none; }
            .type-tab { padding: 5px 11px; font-size: .74rem; }
        }
        .badge-office { background: #fef3c7; color: #92400e; font-weight: 700; font-size: .72rem; padding: 4px 10px; border-radius: 50px; }
        .badge-centre { background: #e0f2fe; color: #0369a1; font-weight: 700; font-size: .72rem; padding: 4px 10px; border-radius: 50px; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(adminUrl('centres/index.php')) ?>"
         data-reset-url="<?= e($resetUrl) ?>"
         data-default-status="all"
         data-default-limit="15">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Location View</label>
                <select onchange="if(this.value) window.location.href=this.value">
                    <option value="index.php"' . ($type === 'all' || $type === '' ? ' selected' : '') . '>All Locations (' . (int)$counts['all'] . ')</option>
                    <option value="index.php?type=enrollment_office"' . ($type === 'enrollment_office' ? ' selected' : '') . '>Enrollment Offices (' . (int)$counts['enrollment_office'] . ')</option>
                    <option value="index.php?type=authorised_centre"' . ($type === 'authorised_centre' ? ' selected' : '') . '>Authorised Centres (' . (int)$counts['authorised_centre'] . ')</option>
                </select>
            </div>';
    if ($isAuthCentresView) {
        $mobFilterHtml .= '
            <div class="mv-filter-field">
                <label>Auth Status</label>
                <select id="mvFilterAuthStatus">
                    <option value="all"' . ($authStatus === 'all' ? ' selected' : '') . '>All Auth Statuses</option>
                    <option value="active"' . ($authStatus === 'active' ? ' selected' : '') . '>Active</option>
                    <option value="suspended"' . ($authStatus === 'suspended' ? ' selected' : '') . '>Suspended</option>
                    <option value="inactive"' . ($authStatus === 'inactive' ? ' selected' : '') . '>Inactive</option>
                </select>
            </div>';
    } else {
        $mobFilterHtml .= '
            <div class="mv-filter-field">
                <label>Status</label>
                <select id="mvFilterStatus">
                    <option value="all"' . ($status === 'all' ? ' selected' : '') . '>All Statuses</option>
                    <option value="1"' . ($status === '1' ? ' selected' : '') . '>Active (Public)</option>
                    <option value="0"' . ($status === '0' ? ' selected' : '') . '>Inactive (Hidden)</option>
                </select>
            </div>';
    }
    $mobFilterHtml .= '
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => $isAuthCentresView ? 'Authorised Centres' : 'Offices & Centres',
        'back_url'            => adminUrl('index.php'),
        'action_html'         => '<a href="add.php' . (in_array($type, VALID_CENTRE_TYPES, true) ? '?type=' . urlencode($type) : '') . '" class="mv-add-btn"><i class="fa-solid fa-plus"></i><span>Add</span></a>',
        'form_action'         => 'index.php',
        'search'              => $search,
        'search_placeholder'  => 'Search code, name, contact, city…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $centresMvPills,
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => $isAuthCentresView ? 'Authorised Training Institutes' : 'Enrollment Offices & Authorised Centres',
        'description' => $isAuthCentresView ? 'Monitor authorized partner institutes, student enrollments, pending requests, and verified payments.' : 'Manage official ACESD enrollment branches and public-listed partner centres.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Centres & Institutes'],
            ['label' => $isAuthCentresView ? 'Authorised Centres' : 'Locations'],
        ],
        'actions'     => '<a href="applications.php" class="btn btn-outline"><i class="fa-solid fa-file-signature"></i><span>Applications</span></a><a href="add.php' . (in_array($type, VALID_CENTRE_TYPES, true) ? '?type=' . urlencode($type) : '') . '" class="btn btn-primary"><i class="fa-solid fa-plus"></i><span>Add Office / Centre</span></a>',
    ]) ?>

    <?php if ($flashSuccess): ?>
        <div class="alert alert-success alert-dismissible rounded-2xl mb-3"><?= e($flashSuccess) ?><button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button></div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert alert-danger alert-dismissible rounded-2xl mb-3"><?= e($flashError) ?><button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button></div>
    <?php endif; ?>

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($centresKpiCards, 'listingKpiGrid') ?>

    <!-- Location Type Switcher + Desktop Compact Filter Bar -->
    <div class="type-tabs-bar">
        <a href="index.php" class="type-tab <?= $type === 'all' || $type === '' ? 'active' : '' ?>">
            All Locations <span class="badge bg-slate-100 text-slate-800"><?= (int)$counts['all'] ?></span>
        </a>
        <a href="index.php?type=enrollment_office" class="type-tab <?= $type === 'enrollment_office' ? 'active' : '' ?>">
            <i class="fas fa-landmark"></i> Official Enrollment Offices <span class="badge bg-slate-100 text-slate-800"><?= (int)$counts['enrollment_office'] ?></span>
        </a>
        <a href="index.php?type=authorised_centre" class="type-tab <?= $type === 'authorised_centre' ? 'active' : '' ?>">
            <i class="fas fa-building"></i> Authorised Centres <span class="badge bg-slate-100 text-slate-800"><?= (int)$counts['authorised_centre'] ?></span>
        </a>
    </div>

    <form method="GET" action="index.php" id="listingFilterForm" class="filter-bar-compact">
        <input type="hidden" name="type" value="<?= e($type) ?>" data-preserve="1" />
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search by code, name, contact person, city, state, or pincode…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <?php if ($isAuthCentresView): ?>
            <select name="auth_status" class="fbc-select" data-mobile-sync="mvFilterAuthStatus" title="Authorization Status">
                <option value="all" <?= $authStatus === 'all' ? 'selected' : '' ?>>All Auth Statuses</option>
                <option value="active" <?= $authStatus === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="suspended" <?= $authStatus === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                <option value="inactive" <?= $authStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
        <?php else: ?>
            <select name="status" class="fbc-select" data-mobile-sync="mvFilterStatus" title="Public Status">
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                <option value="1" <?= $status === '1' ? 'selected' : '' ?>>Active (Public)</option>
                <option value="0" <?= $status === '0' ? 'selected' : '' ?>>Inactive (Hidden)</option>
            </select>
        <?php endif; ?>

        <select name="limit" class="fbc-select fbc-select--limit" data-default="15" title="Records per page">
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
    <?php if ($isAuthCentresView): ?>
        <?= renderListingSectionHeader('Authorised Partner Institutes', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($locations)): ?>
            <?= renderListingEmptyState(
                'No Authorised Centres Found',
                'No Authorised Centres match your search or status filter.',
                '<a href="applications.php" class="btn btn-primary">Review Institute Applications</a>',
                'fas fa-building'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Institute &amp; Code</th>
                            <th class="col-priority-2">Contact &amp; City</th>
                            <th>Auth Status</th>
                            <th class="text-center col-priority-2">Students / Enr</th>
                            <th class="text-center col-priority-3">Self / Inst</th>
                            <th class="text-center col-priority-3">Act / Comp / Cert</th>
                            <th class="text-center col-priority-2">Pending Req</th>
                            <th class="text-right">Verified / Outst</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($locations as $loc):
                        $lid = (int)$loc['id'];
                        $aSt = (string)($loc['auth_status'] ?? 'active');
                        $pillCls = match ($aSt) {
                            'active'    => 'is-active',
                            'suspended' => 'is-warning',
                            default     => 'is-inactive',
                        };
                    ?>
                        <tr>
                            <td>
                                <a href="details.php?id=<?= $lid ?>" class="tbl-primary-text no-underline hover:text-sky-700"><?= e($loc['centre_name']) ?></a>
                                <div class="font-mono text-[11px] font-bold text-sky-700 mt-0.5"><?= e($loc['centre_code'] ?? '') ?></div>
                            </td>
                            <td class="col-priority-2">
                                <div class="font-medium text-xs text-slate-800"><?= e($loc['contact_person'] ?: '—') ?></div>
                                <div class="tbl-sub-text"><?= e($loc['city']) ?>, <?= e($loc['state']) ?></div>
                            </td>
                            <td>
                                <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($aSt)) ?></span>
                            </td>
                            <td class="text-center font-semibold text-xs col-priority-2">
                                <span title="Unique Students"><?= (int)$loc['unique_students'] ?></span> /
                                <span class="text-sky-700" title="Course Enrollments"><?= (int)$loc['total_enrollments'] ?></span>
                            </td>
                            <td class="text-center text-xs col-priority-3">
                                <span class="text-indigo-700 font-semibold" title="Self-Registered"><?= (int)$loc['self_registered'] ?></span> /
                                <span class="text-teal-700 font-semibold" title="Institute-Registered"><?= (int)$loc['institute_registered'] ?></span>
                            </td>
                            <td class="text-center text-xs col-priority-3">
                                <span><?= (int)$loc['active_enrollments'] ?></span> /
                                <span><?= (int)$loc['completed_enrollments'] ?></span> /
                                <span class="text-emerald-700 font-bold"><?= (int)$loc['certified_students'] ?></span>
                            </td>
                            <td class="text-center col-priority-2">
                                <?php if ((int)$loc['pending_cert_requests'] > 0): ?>
                                    <span class="cust-toggle-pill is-warning"><?= (int)$loc['pending_cert_requests'] ?></span>
                                <?php else: ?>
                                    <span class="text-slate-400 text-xs">0</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right font-mono text-xs">
                                <div class="text-emerald-700 font-bold">&#8377;<?= number_format((float)$loc['verified_payments'], 2) ?></div>
                                <div class="text-amber-700">&#8377;<?= number_format((float)$loc['outstanding_fees'], 2) ?></div>
                            </td>
                            <td class="table-col-actions text-right">
                                <div class="inline-flex flex-wrap gap-1 justify-end">
                                    <?php if (userCanAccess('institute_portal_view')): ?>
                                    <form method="POST" action="open_portal.php" target="_blank" class="inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="centre_id" value="<?= $lid ?>" />
                                        <button type="submit" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;" title="Open Institute Portal in new browser tab">
                                            <i class="fas fa-external-link-alt mr-1"></i> Portal
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    <a href="details.php?id=<?= $lid ?>" class="btn btn-sm btn-outline-primary" title="Manage Institute Details">Details</a>
                                    <a href="edit.php?id=<?= $lid ?>" class="btn-action btn-edit" title="Edit Centre"><i class="fas fa-pen"></i></a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($locations as $loc):
                    $lid = (int)$loc['id'];
                    $aSt = (string)($loc['auth_status'] ?? 'active');
                    $pillCls = match ($aSt) {
                        'active'    => 'is-active',
                        'suspended' => 'is-warning',
                        default     => 'is-inactive',
                    };
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <a href="details.php?id=<?= $lid ?>" class="mv-card-title truncate no-underline block"><?= e($loc['centre_name']) ?></a>
                                <div class="mv-card-sub truncate"><?= e($loc['centre_code'] ?? '') ?> &bull; <?= e($loc['city']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucfirst($aSt)) ?></span>
                        </div>

                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Students / Enr</span>
                                <span class="mv-meta-val"><?= (int)$loc['unique_students'] ?> / <?= (int)$loc['total_enrollments'] ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Certified</span>
                                <span class="mv-meta-val text-emerald-700"><?= (int)$loc['certified_students'] ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Verified Pay</span>
                                <span class="mv-meta-val text-emerald-700 font-mono">&#8377;<?= number_format((float)$loc['verified_payments'], 0) ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Outstanding</span>
                                <span class="mv-meta-val text-amber-700 font-mono">&#8377;<?= number_format((float)$loc['outstanding_fees'], 0) ?></span>
                            </div>
                        </div>

                        <div class="mv-card-actions">
                            <?php if (userCanAccess('institute_portal_view')): ?>
                            <form method="POST" action="open_portal.php" target="_blank" class="flex-1">
                                <?= csrfField() ?>
                                <input type="hidden" name="centre_id" value="<?= $lid ?>" />
                                <button type="submit" class="mv-card-btn mv-card-btn--primary w-full justify-center">
                                    <i class="fas fa-external-link-alt"></i> Open Portal
                                </button>
                            </form>
                            <?php endif; ?>
                            <a href="details.php?id=<?= $lid ?>" class="mv-card-btn">Details</a>
                            <a href="edit.php?id=<?= $lid ?>" class="mv-card-btn"><i class="fas fa-pen"></i></a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <?= renderListingSectionHeader('Enrollment Offices & Authorised Centres', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($locations)): ?>
            <?= renderListingEmptyState(
                'No Offices or Centres Found',
                'No locations match your search or status filter criteria.',
                '<a href="add.php" class="btn btn-primary"><i class="fas fa-plus"></i> Add Office / Centre</a>',
                'fas fa-map-marked-alt'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th class="col-priority-2">Type</th>
                            <th>Name &amp; Address</th>
                            <th class="col-priority-3">City / State</th>
                            <th class="col-priority-3">Contact</th>
                            <th class="col-priority-3">Order</th>
                            <th>Status</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($locations as $loc):
                        $lid = (int)$loc['id'];
                        $isOffice = $loc['centre_type'] === 'enrollment_office';
                        $isActive = (int)$loc['status'] === 1;
                    ?>
                        <tr>
                            <td><code class="tbl-code-pill font-bold"><?= e($loc['centre_code']) ?></code></td>
                            <td class="col-priority-2">
                                <?php if ($isOffice): ?>
                                    <span class="badge-office"><i class="fas fa-landmark mr-1"></i> Enrollment Office</span>
                                <?php else: ?>
                                    <span class="badge-centre"><i class="fas fa-building mr-1"></i> Authorised Centre</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="tbl-primary-text"><?= e($loc['centre_name']) ?></div>
                                <div class="tbl-sub-text truncate" style="max-width:280px;"><?= e($loc['address_line']) ?></div>
                                <?php if (!empty($loc['contact_person'])): ?>
                                    <div class="text-xs text-[#0284c7] mt-0.5"><i class="fas fa-user mr-1"></i><?= e($loc['contact_person']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="col-priority-3">
                                <div class="font-semibold text-xs"><?= e($loc['city']) ?>, <?= e($loc['state']) ?></div>
                                <div class="tbl-sub-text">PIN: <?= e($loc['pincode']) ?></div>
                            </td>
                            <td class="col-priority-3">
                                <div class="text-xs"><i class="fas fa-phone mr-1 text-slate-400"></i><?= e($loc['phone']) ?></div>
                                <?php if (!empty($loc['email'])): ?>
                                    <div class="tbl-sub-text"><i class="fas fa-envelope mr-1"></i><?= e($loc['email']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($loc['google_map_url']) && validateHttpUrl((string)$loc['google_map_url'])): ?>
                                    <a href="<?= e($loc['google_map_url']) ?>" target="_blank" rel="noopener" class="text-xs text-[#0284c7] hover:underline"><i class="fas fa-map-pin mr-1"></i>Map</a>
                                <?php endif; ?>
                            </td>
                            <td class="col-priority-3"><span class="badge bg-slate-100 text-slate-800 border border-slate-200">#<?= (int)$loc['display_order'] ?></span></td>
                            <td>
                                <div class="flex items-center gap-2">
                                    <label class="toggle-switch">
                                        <input type="checkbox" <?= $isActive ? 'checked' : '' ?> onchange="toggleCentreStatus(<?= $lid ?>, this)">
                                        <span class="toggle-slider"></span>
                                    </label>
                                    <span class="text-xs font-bold <?= $isActive ? 'text-emerald-600' : 'text-slate-500' ?>" id="clbl-<?= $lid ?>"><?= $isActive ? 'Active' : 'Inactive' ?></span>
                                </div>
                            </td>
                            <td class="table-col-actions text-right">
                                <div class="inline-flex gap-1.5">
                                    <?php if (!$isOffice): ?>
                                        <a href="details.php?id=<?= $lid ?>" class="btn-action" title="Institute Details"><i class="fas fa-eye"></i></a>
                                    <?php endif; ?>
                                    <a href="edit.php?id=<?= $lid ?>" class="btn-action btn-edit" title="Edit Location"><i class="fas fa-pen"></i></a>
                                    <form method="POST" action="delete.php" class="inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="id" value="<?= $lid ?>" />
                                        <input type="hidden" name="mode" value="delete" />
                                        <button type="submit" class="btn-action btn-del" title="Delete Location"><i class="fas fa-trash-alt"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($locations as $loc):
                    $lid = (int)$loc['id'];
                    $isOffice = $loc['centre_type'] === 'enrollment_office';
                    $isActive = (int)$loc['status'] === 1;
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($loc['centre_name']) ?></div>
                                <div class="mv-card-sub truncate"><?= e($loc['centre_code']) ?> &bull; <?= e($loc['city']) ?>, <?= e($loc['state']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $isActive ? 'is-active' : 'is-inactive' ?>">
                                <?= $isActive ? 'Active' : 'Inactive' ?>
                            </span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Type</span>
                                <span class="mv-meta-val"><?= $isOffice ? 'Enrollment Office' : 'Authorised Centre' ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Phone</span>
                                <span class="mv-meta-val"><?= e($loc['phone']) ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions">
                            <?php if (!$isOffice): ?>
                                <a href="details.php?id=<?= $lid ?>" class="mv-card-btn mv-card-btn--primary"><i class="fas fa-eye"></i> Details</a>
                            <?php endif; ?>
                            <a href="edit.php?id=<?= $lid ?>" class="mv-card-btn"><i class="fas fa-pen"></i> Edit</a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('index.php', $centreQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', $isAuthCentresView ? 'centre(s)' : 'location(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>

    <script>
    const CSRF_TOKEN = <?= json_encode($csrf) ?>;
    function toggleCentreStatus(id, checkbox) {
        adminToggleStatus({
            url: 'toggle_status.php',
            id: id,
            checkbox: checkbox,
            labelId: 'clbl-' + id,
            activeText: 'Active',
            inactiveText: 'Inactive',
            csrfToken: CSRF_TOKEN
        });
    }
    </script>
</body>
</html>
