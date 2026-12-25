<?php
$requiredPermission = 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';
require_once INCLUDES_PATH . '/success_modal.php';

$approvedCredsData = null;
$rawApprovedCreds = flashGet('inst_approved_credentials');
if (is_string($rawApprovedCreds) && $rawApprovedCreds !== '') {
    $decCreds = json_decode($rawApprovedCreds, true);
    if (is_array($decCreds)) {
        $approvedCredsData = $decCreds;
    }
}

$canDeleteInstitutes = isMainAdminDeleteEnabled('institutes') && userCanAccess('centres_manage');

$page       = max(1, (int)($_GET['page'] ?? 1));
$limitRaw   = (int)($_GET['limit'] ?? 15);
$limit      = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 15;
$type       = trim((string)($_GET['type'] ?? 'all'));
$status     = trim((string)($_GET['status'] ?? 'all'));
$authStatus = trim((string)($_GET['auth_status'] ?? 'all'));
$state      = trim((string)($_GET['state'] ?? ''));
$search     = trim((string)($_GET['search'] ?? ''));

$isAuthCentresView = ($type === 'authorised_centre');
$counts = getCentreCountsByType();

$pdo = getPdo();
if ($isAuthCentresView) {
    $availableStates = $pdo->query("SELECT DISTINCT `state` FROM `centres` WHERE `centre_type` = 'authorised_centre' AND `state` IS NOT NULL AND `state` != '' ORDER BY `state` ASC")->fetchAll(PDO::FETCH_COLUMN) ?: [];
} elseif (in_array($type, VALID_CENTRE_TYPES, true)) {
    $stStmt = $pdo->prepare("SELECT DISTINCT `state` FROM `centres` WHERE `centre_type` = :ct AND `state` IS NOT NULL AND `state` != '' ORDER BY `state` ASC");
    $stStmt->execute([':ct' => $type]);
    $availableStates = $stStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
} else {
    $availableStates = $pdo->query("SELECT DISTINCT `state` FROM `centres` WHERE `state` IS NOT NULL AND `state` != '' ORDER BY `state` ASC")->fetchAll(PDO::FETCH_COLUMN) ?: [];
}

if ($isAuthCentresView) {
    $list       = listAuthorisedCentresWithStats([
        'search'      => $search,
        'auth_status' => $authStatus,
        'status'      => $status,
        'state'       => $state,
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
        'state'       => $state,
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
if ($isAuthCentresView && $authStatus !== 'all' && $authStatus !== '') $activeFilterCount++;
if ($status !== 'all' && $status !== '') $activeFilterCount++;
if ($state !== '' && $state !== 'all') $activeFilterCount++;

$centreQueryParams = [
    'type'        => $type,
    'status'      => $status,
    'auth_status' => $authStatus,
    'state'       => $state,
    'search'      => $search,
    'limit'       => $limit,
];
$resetUrl = $isAuthCentresView ? adminUrl('centres/index.php?type=authorised_centre') : ($type !== 'all' ? adminUrl('centres/index.php?type=' . urlencode($type)) : adminUrl('centres/index.php'));

$flashSuccess = flashGet('centres_success');
$flashError   = flashGet('centres_error');
$csrf         = ensureCsrfToken();

// Build allowlisted hidden return fields so delete.php redirects back to the exact filtered listing
$centreReturnHiddenHtml =
    '<input type="hidden" name="return_type" value="' . e($type) . '" />'
    . '<input type="hidden" name="return_status" value="' . e($status) . '" />'
    . '<input type="hidden" name="return_auth_status" value="' . e($authStatus) . '" />'
    . '<input type="hidden" name="return_state" value="' . e($state) . '" />'
    . '<input type="hidden" name="return_search" value="' . e($search) . '" />'
    . '<input type="hidden" name="return_page" value="' . (int)$page . '" />'
    . '<input type="hidden" name="return_limit" value="' . (int)$limit . '" />';

// Shared renderer for Dependency-Aware Delete Institute / Location action across desktop & mobile (both views)
$renderCentreDeleteAction = static function (int $lid, array $loc, bool $isAuthLabel) use ($canDeleteInstitutes): string {
    if (!$canDeleteInstitutes) {
        return '';
    }
    $label = $isAuthLabel ? 'Delete Institute' : 'Delete Location';
    $cName = trim((string)($loc['centre_name'] ?? 'Record #' . $lid));
    return '<div class="action-dropdown-divider"></div>'
        . '<button type="button" class="action-dropdown-item danger" data-acesd-delete="1" data-entity="institutes" data-id="' . $lid . '" data-label="' . e($cName) . '" data-mode="cascade">'
        . '<i class="fas fa-trash-alt"></i> <span>' . e($label) . '</span></button>';
};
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
    $stateOptionsHtml = '<option value="">All States</option>';
    foreach ($availableStates as $stOpt) {
        $stStr = (string)$stOpt;
        $stateOptionsHtml .= '<option value="' . e($stStr) . '"' . ($state === $stStr ? ' selected' : '') . '>' . e($stStr) . '</option>';
    }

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
                <select name="auth_status" id="mvFilterAuthStatus" data-default="all">
                    <option value="all"' . ($authStatus === 'all' ? ' selected' : '') . '>All Auth Statuses</option>
                    <option value="active"' . ($authStatus === 'active' ? ' selected' : '') . '>Active</option>
                    <option value="suspended"' . ($authStatus === 'suspended' ? ' selected' : '') . '>Suspended</option>
                    <option value="inactive"' . ($authStatus === 'inactive' ? ' selected' : '') . '>Inactive</option>
                </select>
            </div>
            <div class="mv-filter-field">
                <label>Listing Toggle</label>
                <select name="status" id="mvFilterListingStatus" data-default="all">
                    <option value="all"' . ($status === 'all' ? ' selected' : '') . '>All Statuses</option>
                    <option value="1"' . ($status === '1' ? ' selected' : '') . '>Active</option>
                    <option value="0"' . ($status === '0' ? ' selected' : '') . '>Inactive</option>
                </select>
            </div>';
    } else {
        $mobFilterHtml .= '
            <div class="mv-filter-field">
                <label>Status</label>
                <select name="status" id="mvFilterStatus" data-default="all">
                    <option value="all"' . ($status === 'all' ? ' selected' : '') . '>All Statuses</option>
                    <option value="1"' . ($status === '1' ? ' selected' : '') . '>Active (Public)</option>
                    <option value="0"' . ($status === '0' ? ' selected' : '') . '>Inactive (Hidden)</option>
                </select>
            </div>';
    }
    $mobFilterHtml .= '
            <div class="mv-filter-field">
                <label>State</label>
                <select name="state" id="mvFilterState" data-default="">
                    ' . $stateOptionsHtml . '
                </select>
            </div>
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
        'hidden_inputs'       => '<input type="hidden" name="type" value="' . e($type) . '">',
        'search'              => $search,
        'search_placeholder'  => 'Search code, name, contact, phone, city…',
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
        'actions'     => '<a href="applications.php" class="btn btn-outline"><i class="fa-solid fa-file-signature"></i><span>Applications</span></a><a href="add.php" class="btn btn-primary"><i class="fa-solid fa-plus"></i><span>Add Institute</span></a>',
    ]) ?>

    <?php if (is_array($approvedCredsData)): ?>
        <div class="alert rounded-2xl mb-3" style="border:1px solid #86efac;background:#f0fdf4;color:#14532d;padding:14px 18px;">
            <div class="font-bold text-sm mb-1"><i class="fas fa-key mr-1.5"></i>One-Time Institute Portal Login Credentials (Save Securely)</div>
            <div class="text-xs flex flex-wrap gap-x-6 gap-y-1">
                <span><strong>Institute:</strong> <?= e((string)($approvedCredsData['centre_name'] ?? '')) ?></span>
                <span><strong>Centre Code:</strong> <code class="font-mono font-bold"><?= e((string)($approvedCredsData['centre_code'] ?? '')) ?></code></span>
                <span><strong>Username:</strong> <code class="font-mono font-bold"><?= e((string)($approvedCredsData['username'] ?? '')) ?></code></span>
                <span><strong>Temporary Password:</strong> <code class="font-mono font-bold"><?= e((string)($approvedCredsData['temp_password'] ?? '')) ?></code></span>
            </div>
            <div class="text-[11px] text-emerald-800 mt-1">This temporary password is shown only once to authorized Main Admin staff and is never displayed publicly.</div>
        </div>
    <?php endif; ?>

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
            <i class="fa-solid fa-magnifying-glass fbc-search-icon" id="fbcSearchIcon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search by code, name, contact person, phone, city, state, or pincode…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-search-clear" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <?php if ($isAuthCentresView): ?>
            <select name="auth_status" class="fbc-select" data-default="all" data-mobile-sync="mvFilterAuthStatus" title="Authorization Status">
                <option value="all" <?= $authStatus === 'all' ? 'selected' : '' ?>>All Auth Statuses</option>
                <option value="active" <?= $authStatus === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="suspended" <?= $authStatus === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                <option value="inactive" <?= $authStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
            <select name="status" class="fbc-select" data-default="all" data-mobile-sync="mvFilterListingStatus" title="Toggle Status">
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Visibility</option>
                <option value="1" <?= $status === '1' ? 'selected' : '' ?>>Active Toggle</option>
                <option value="0" <?= $status === '0' ? 'selected' : '' ?>>Inactive Toggle</option>
            </select>
        <?php else: ?>
            <select name="status" class="fbc-select" data-default="all" data-mobile-sync="mvFilterStatus" title="Public Status">
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                <option value="1" <?= $status === '1' ? 'selected' : '' ?>>Active (Public)</option>
                <option value="0" <?= $status === '0' ? 'selected' : '' ?>>Inactive (Hidden)</option>
            </select>
        <?php endif; ?>

        <select name="state" class="fbc-select" data-default="" data-mobile-sync="mvFilterState" title="Filter by State">
            <?= $stateOptionsHtml ?>
        </select>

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
                'No Authorised Centres match your search or filter criteria.',
                $activeFilterCount > 0
                    ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>'
                    : '<a href="applications.php" class="btn btn-primary">Review Institute Applications</a>',
                'fas fa-building'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <th>Institute</th>
                            <th>Owner</th>
                            <th class="text-center col-priority-2">Students</th>
                            <th class="text-center col-priority-2">Pending Req</th>
                            <th class="text-center col-priority-3">Verified</th>
                            <th class="text-center">Status</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($locations as $idx => $loc):
                        $lid = (int)$loc['id'];
                        $aSt = (string)($loc['auth_status'] ?? 'active');
                        $pillCls = match ($aSt) {
                            'active'    => 'is-active',
                            'suspended' => 'is-warning',
                            default     => 'is-inactive',
                        };
                        $srNo = (($page - 1) * $limit) + $idx + 1;
                        $isActive = (int)($loc['status'] ?? 1) === 1;
                    ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                            <td title="<?= e($loc['centre_name'] . ' | ' . ($loc['contact_person'] ?: '') . ' | ' . $loc['city'] . ', ' . $loc['state']) ?>">
                                <a href="details.php?id=<?= $lid ?>" class="font-semibold text-[#082038] no-underline hover:text-sky-700"><?= e($loc['centre_name']) ?></a>
                            </td>
                            <td>
                                <div class="font-medium text-slate-900"><?= e($loc['contact_person'] ?: '—') ?></div>
                                <div class="text-xs text-slate-500 font-mono"><?= e($loc['phone'] ?: '—') ?></div>
                            </td>
                            <td class="text-center font-semibold text-xs col-priority-2" title="Unique Students: <?= (int)$loc['unique_students'] ?> | Total Enrollments: <?= (int)$loc['total_enrollments'] ?>">
                                <?= (int)$loc['unique_students'] ?>
                            </td>
                            <td class="text-center col-priority-2">
                                <?php if ((int)$loc['pending_cert_requests'] > 0): ?>
                                    <span class="cust-toggle-pill is-warning"><?= (int)$loc['pending_cert_requests'] ?></span>
                                <?php else: ?>
                                    <span class="text-slate-400 text-xs">0</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center font-semibold text-emerald-700 col-priority-3"><?= (int)$loc['certified_students'] ?></td>
                            <td class="text-center">
                                <div class="flex items-center justify-center gap-2 whitespace-nowrap">
                                    <label class="toggle-switch">
                                        <input type="checkbox" <?= $isActive ? 'checked' : '' ?> onchange="toggleCentreStatus(<?= $lid ?>, this)">
                                        <span class="toggle-slider"></span>
                                    </label>
                                    <span class="text-xs font-bold <?= $isActive ? 'text-emerald-600' : 'text-slate-500' ?>" id="clbl-<?= $lid ?>">
                                        <?= $isActive ? 'Active' : 'Inactive' ?>
                                    </span>
                                </div>
                            </td>
                            <td class="table-col-actions text-right">
                                <?php ob_start(); ?>
                                <?php if (userCanAccess('institute_portal_view')): ?>
                                    <form method="POST" action="open_portal.php" target="_blank">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="centre_id" value="<?= $lid ?>" />
                                        <button type="submit" class="action-dropdown-item view"><i class="fas fa-external-link-alt"></i> <span>Open Portal</span></button>
                                    </form>
                                    <div class="action-dropdown-divider"></div>
                                <?php endif; ?>
                                <a href="details.php?id=<?= $lid ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>Institute Details</span></a>
                                <a href="details.php?id=<?= $lid ?>&amp;tab=account" class="action-dropdown-item view"><i class="fas fa-user-shield"></i> <span>Portal Account</span></a>
                                <a href="edit.php?id=<?= $lid ?>" class="action-dropdown-item edit"><i class="fas fa-pen"></i> <span>Edit Centre</span></a>
                                <?= $renderCentreDeleteAction($lid, $loc, true) ?>
                                <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($locations as $idx => $loc):
                    $lid = (int)$loc['id'];
                    $aSt = (string)($loc['auth_status'] ?? 'active');
                    $pillCls = match ($aSt) {
                        'active'    => 'is-active',
                        'suspended' => 'is-warning',
                        default     => 'is-inactive',
                    };
                    $srNo = (($page - 1) * $limit) + $idx + 1;
                    $isActive = (int)($loc['status'] ?? 1) === 1;
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                    <a href="details.php?id=<?= $lid ?>" class="mv-card-title truncate no-underline block"><?= e($loc['centre_name']) ?></a>
                                </div>
                                <div class="mv-card-sub truncate"><?= e($loc['city']) ?> &bull; <?= e($loc['state']) ?></div>
                            </div>
                            <div class="flex items-center gap-2 whitespace-nowrap">
                                <label class="toggle-switch">
                                    <input type="checkbox" <?= $isActive ? 'checked' : '' ?> onchange="toggleCentreStatus(<?= $lid ?>, this)">
                                    <span class="toggle-slider"></span>
                                </label>
                                <span class="text-xs font-bold <?= $isActive ? 'text-emerald-600' : 'text-slate-500' ?>" id="clbl-<?= $lid ?>">
                                    <?= $isActive ? 'Active' : 'Inactive' ?>
                                </span>
                            </div>
                        </div>

                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Owner</span>
                                <span class="mv-meta-val"><?= e($loc['contact_person'] ?: '—') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Mobile</span>
                                <span class="mv-meta-val font-mono"><?= e($loc['phone'] ?: '—') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Students / Enr</span>
                                <span class="mv-meta-val"><?= (int)$loc['unique_students'] ?> / <?= (int)$loc['total_enrollments'] ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Verified</span>
                                <span class="mv-meta-val text-emerald-700 font-bold"><?= (int)$loc['certified_students'] ?></span>
                            </div>
                        </div>

                        <div class="mv-card-actions justify-end">
                            <?php ob_start(); ?>
                            <?php if (userCanAccess('institute_portal_view')): ?>
                                <form method="POST" action="open_portal.php" target="_blank">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="centre_id" value="<?= $lid ?>" />
                                    <button type="submit" class="action-dropdown-item view"><i class="fas fa-external-link-alt"></i> <span>Open Portal</span></button>
                                </form>
                                <div class="action-dropdown-divider"></div>
                            <?php endif; ?>
                            <a href="details.php?id=<?= $lid ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>Institute Details</span></a>
                            <a href="details.php?id=<?= $lid ?>&amp;tab=account" class="action-dropdown-item view"><i class="fas fa-user-shield"></i> <span>Portal Account</span></a>
                            <a href="edit.php?id=<?= $lid ?>" class="action-dropdown-item edit"><i class="fas fa-pen"></i> <span>Edit Centre</span></a>
                            <?= $renderCentreDeleteAction($lid, $loc, true) ?>
                            <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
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
                $activeFilterCount > 0
                    ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>'
                    : '<a href="add.php" class="btn btn-primary"><i class="fas fa-plus"></i> Add Institute</a>',
                'fas fa-map-marked-alt'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <th>Code</th>
                            <th class="col-priority-2">Type</th>
                            <th>Name</th>
                            <th class="col-priority-3">City</th>
                            <th class="col-priority-3">Phone</th>
                            <th>Status</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($locations as $idx => $loc):
                        $srNo = (($page - 1) * $limit) + $idx + 1;
                        $lid = (int)$loc['id'];
                        $isOffice = $loc['centre_type'] === 'enrollment_office';
                        $isActive = (int)$loc['status'] === 1;
                    ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                            <td class="font-mono text-xs font-bold text-[#082038]"><?= e($loc['centre_code']) ?></td>
                            <td class="col-priority-2">
                                <?php if ($isOffice): ?>
                                    <span class="badge-office">Enrollment Office</span>
                                <?php else: ?>
                                    <span class="badge-centre">Authorised Centre</span>
                                <?php endif; ?>
                            </td>
                            <td class="font-semibold text-[#082038]" title="<?= e($loc['centre_name'] . ' | ' . $loc['address_line'] . (!empty($loc['contact_person']) ? ' | ' . $loc['contact_person'] : '')) ?>">
                                <?= e($loc['centre_name']) ?>
                            </td>
                            <td class="col-priority-3 text-xs text-slate-600" title="<?= e($loc['city'] . ', ' . $loc['state'] . ' - ' . $loc['pincode']) ?>"><?= e($loc['city']) ?>, <?= e($loc['state']) ?></td>
                            <td class="col-priority-3 font-mono text-xs text-slate-600" title="<?= e($loc['email'] ?? '') ?>"><?= e($loc['phone']) ?></td>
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
                                <?php ob_start(); ?>
                                <?php if (!$isOffice): ?>
                                    <a href="details.php?id=<?= $lid ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>Institute Details</span></a>
                                <?php endif; ?>
                                <a href="edit.php?id=<?= $lid ?>" class="action-dropdown-item edit"><i class="fas fa-pen"></i> <span>Edit Location</span></a>
                                <?= $renderCentreDeleteAction($lid, $loc, false) ?>
                                <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($locations as $idx => $loc):
                    $srNo = (($page - 1) * $limit) + $idx + 1;
                    $lid = (int)$loc['id'];
                    $isOffice = $loc['centre_type'] === 'enrollment_office';
                    $isActive = (int)$loc['status'] === 1;
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                    <div class="mv-card-title truncate"><?= e($loc['centre_name']) ?></div>
                                </div>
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
                        <div class="mv-card-actions justify-end">
                            <?php ob_start(); ?>
                            <?php if (!$isOffice): ?>
                                <a href="details.php?id=<?= $lid ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>Institute Details</span></a>
                            <?php endif; ?>
                            <a href="edit.php?id=<?= $lid ?>" class="action-dropdown-item edit"><i class="fas fa-pen"></i> <span>Edit Location</span></a>
                            <?= $renderCentreDeleteAction($lid, $loc, false) ?>
                            <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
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

    document.addEventListener('submit', function (e) {
        const form = e.target.closest('.js-centre-delete-form');
        if (!form) return;
        const msg = form.getAttribute('data-confirm-msg') || 'Permanently delete this record?';
        if (!window.confirm(msg)) {
            e.preventDefault();
        }
    });

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.js-protected-centre-info');
        if (!btn) return;
        e.preventDefault();
        const reason = btn.getAttribute('data-reason') || 'This institute has linked historical records and cannot be permanently deleted.';
        if (typeof adminShowToast === 'function') {
            adminShowToast('error', reason, 4500);
        } else {
            window.alert(reason);
        }
    });
    </script>
<?php
if (is_array($approvedCredsData)) {
    $apprCentreId = (int)($approvedCredsData['centre_id'] ?? 0);
    $apprActions  = [['label' => 'Done', 'variant' => 'secondary', 'close' => true]];
    if ($apprCentreId > 0) {
        $apprActions[] = ['label' => 'View Institute Profile', 'url' => adminUrl('centres/details.php?id=' . $apprCentreId), 'variant' => 'primary'];
    }
    echo renderRegistrationSuccessModal([
        'id'          => 'admin-inst-approved-modal',
        'open'        => true,
        'kicker'      => 'Partner Authorized',
        'title'       => 'Institute Approved Successfully!',
        'message'     => (string)($approvedCredsData['centre_name'] ?? 'The institute') . ' is now an Authorized Training Institute.',
        'ref_label'   => 'Centre Code',
        'ref_value'   => (string)($approvedCredsData['centre_code'] ?? ''),
        'status_text' => 'Authorized',
        'status_tone' => 'green',
        'details'     => [
            ['label' => 'Institute Name', 'value' => (string)($approvedCredsData['centre_name'] ?? ''), 'wide' => true],
            ['label' => 'Authorization Ref.', 'value' => (string)($approvedCredsData['authorization_ref'] ?? '—'), 'mono' => true, 'wide' => true],
        ],
        'note'        => 'Portal login credentials are shown securely in the one-time notice banner on this page for authorized delivery only.',
        'actions'     => $apprActions,
    ]);
}
?>
</body>
</html>
