<?php
$requiredPermission = 'students_view';
require_once __DIR__ . '/../includes/auth_check.php';

$adminId = (int)($_SESSION['admin_id'] ?? 0);
$canManageCerts = userCanAccess('certificate_manage') || userCanAccess('certificate_requests_manage') || userCanAccess('students_certify');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['action'] ?? ''), ['mark_delivered', 'share_with_institute'], true) && $canManageCerts) {
    $act = (string)$_POST['action'];
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('cert_idx_err', 'Security token invalid or expired.');
    } else {
        $cid = (int)($_POST['cert_db_id'] ?? 0);
        $confirmOnShare = ((string)($_POST['confirm_review_on_share'] ?? '') === '1');
        $res = $act === 'share_with_institute'
            ? shareCertificateWithInstitute($cid, $adminId, trim((string)($_POST['notes'] ?? '')), $confirmOnShare)
            : markCertificateDelivered($cid, $adminId);
        flashSet(!empty($res['success']) ? 'cert_idx_ok' : 'cert_idx_err', (string)($res['message'] ?? 'Updated.'));
    }
    $redirQuery = $_GET;
    $redir = 'index.php' . (!empty($redirQuery) ? '?' . http_build_query($redirQuery) : '');
    header('Location: ' . $redir);
    exit;
}

if (!function_exists('renderIssuedCertificateColumnHtml')) {
    function renderIssuedCertificateColumnHtml(array $row, array $latest, bool $canShareAction = false): string
    {
        $certCode     = (string)($latest['certificate_id'] ?? '');
        $certDbId     = (int)($latest['id'] ?? 0);
        $isValid      = strtolower((string)($latest['status'] ?? '')) === 'valid';
        $isReviewed   = (int)($latest['preview_reviewed'] ?? 0) === 1;
        $isShared     = (int)($latest['shared_with_institute'] ?? 0) === 1;
        $ownerCid     = (int)($latest['owner_centre_id'] ?? 0);
        $centreType   = (string)($latest['centre_type'] ?? '');
        $hasInstitute = ($ownerCid > 0 && $centreType === 'authorised_centre' && !empty($latest['centre_name']));
        $viewHref     = $certCode !== '' ? adminUrl('certificates/view.php?id=' . urlencode($certCode) . '&from=index') : '#';

        $previewBtn = '<a href="' . e($viewHref) . '" class="cert-col-btn cert-col-btn--preview">'
                    . '<i class="fas fa-eye"></i><span>Preview</span></a>';

        if (!$isValid) {
            return '<div class="cert-col-row">'
                 . renderListingStatusPill('Revoked', 'danger')
                 . $previewBtn
                 . '</div>';
        }
        if ($isShared) {
            return '<div class="cert-col-row">'
                 . renderListingStatusPill('Shared', 'success')
                 . $previewBtn
                 . '</div>';
        }
        $html = '<div class="cert-col-row">' . $previewBtn;
        if ($hasInstitute && $canShareAction) {
            $payload = json_encode([
                'cert_db_id'     => $certDbId,
                'certificate_id' => $certCode,
                'student_name'   => (string)($row['full_name'] ?? ''),
                'centre_name'    => (string)($latest['centre_name'] ?? ''),
                'centre_code'    => (string)($latest['centre_code'] ?? ''),
                'course_name'    => (string)($latest['course_name'] ?? ''),
                'registration_no'=> (string)($latest['registration_no'] ?? ''),
                'enrollment_no'  => (string)($latest['enrollment_no'] ?? ''),
                'reviewed'       => $isReviewed,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $html .= '<button type="button" class="cert-col-btn cert-col-btn--send js-open-share-cert" data-cert="' . e((string)$payload) . '">'
                   . '<i class="fas fa-paper-plane"></i><span>Send</span></button>';
        }
        return $html . '</div>';
    }
}

$page       = max(1, (int)($_GET['page'] ?? 1));
$limitRaw   = (int)($_GET['limit'] ?? 25);
$limit      = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 25;
$search     = trim((string)($_GET['search'] ?? ''));
$courseId   = (int)($_GET['course_id'] ?? 0);
$certStatus = trim((string)($_GET['cert_status'] ?? 'all'));

$list       = listCertifiedStudents(['search' => $search, 'course_id' => $courseId, 'cert_status' => $certStatus], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$courses    = getAllCourses();
$totalPages = $total > 0 ? (int)max(1, ceil($total / $limit)) : 1;
$csrf       = ensureCsrfToken();

// Real DB KPI statistics from certificates table
$certKpiRow = getPdo()->query("
    SELECT
        COUNT(*) AS total_certs,
        SUM(CASE WHEN LOWER(`status`) = 'valid' THEN 1 ELSE 0 END) AS valid_certs,
        SUM(CASE WHEN LOWER(`status`) = 'revoked' THEN 1 ELSE 0 END) AS revoked_certs,
        SUM(CASE WHEN COALESCE(`issue_date`, DATE(`created_at`)) >= DATE_FORMAT(CURDATE(), '%Y-%m-01') THEN 1 ELSE 0 END) AS this_month_certs
    FROM `certificates`
")->fetch(PDO::FETCH_ASSOC) ?: ['total_certs' => 0, 'valid_certs' => 0, 'revoked_certs' => 0, 'this_month_certs' => 0];

$certKpiCards = [
    [
        'kpi_key'    => 'all',
        'label'      => 'Total Certificates',
        'value'      => (int)($certKpiRow['total_certs'] ?? 0),
        'sub'        => 'All issued credentials',
        'icon'       => 'fa-solid fa-certificate',
        'icon_class' => 'icon-navy',
        'tone'       => 'navy',
        'selected'   => ($certStatus === 'all'),
        'clickable'  => true,
        'filter_key' => 'cert_status',
        'filter_val' => 'all',
    ],
    [
        'kpi_key'    => 'valid',
        'label'      => 'Valid Certificates',
        'value'      => (int)($certKpiRow['valid_certs'] ?? 0),
        'sub'        => 'Active & verifiable',
        'icon'       => 'fa-solid fa-circle-check',
        'icon_class' => 'icon-emerald',
        'tone'       => 'emerald',
        'selected'   => ($certStatus === 'valid'),
        'clickable'  => true,
        'filter_key' => 'cert_status',
        'filter_val' => 'valid',
    ],
    [
        'kpi_key'    => 'revoked',
        'label'      => 'Revoked Certificates',
        'value'      => (int)($certKpiRow['revoked_certs'] ?? 0),
        'sub'        => 'Cancelled / invalid',
        'icon'       => 'fa-solid fa-ban',
        'icon_class' => 'icon-rose',
        'tone'       => 'rose',
        'selected'   => ($certStatus === 'revoked'),
        'clickable'  => true,
        'filter_key' => 'cert_status',
        'filter_val' => 'revoked',
    ],
    [
        'kpi_key'    => 'month',
        'label'      => 'Issued This Month',
        'value'      => (int)($certKpiRow['this_month_certs'] ?? 0),
        'sub'        => date('F Y'),
        'icon'       => 'fa-solid fa-calendar-check',
        'icon_class' => 'icon-sky',
        'tone'       => 'sky',
    ],
];

$certMvPills = [
    ['label' => 'All', 'count' => (int)($certKpiRow['total_certs'] ?? 0), 'active' => ($certStatus === 'all'), 'filter_key' => 'cert_status', 'filter_val' => 'all'],
    ['label' => 'Valid', 'count' => (int)($certKpiRow['valid_certs'] ?? 0), 'active' => ($certStatus === 'valid'), 'filter_key' => 'cert_status', 'filter_val' => 'valid'],
    ['label' => 'Revoked', 'count' => (int)($certKpiRow['revoked_certs'] ?? 0), 'active' => ($certStatus === 'revoked'), 'filter_key' => 'cert_status', 'filter_val' => 'revoked'],
];

$activeFilterCount = 0;
if ($search !== '') $activeFilterCount++;
if ($certStatus !== 'all') $activeFilterCount++;
if ($courseId > 0) $activeFilterCount++;

$certQueryParams = [
    'search'      => $search,
    'cert_status' => $certStatus,
    'course_id'   => $courseId,
    'limit'       => $limit,
];

$flashSuccess = flashGet('cert_idx_ok') ?: (!empty($_GET['revoked']) ? 'Certificate revoked successfully.' : '');
$flashError   = flashGet('cert_idx_err') ?: (!empty($_GET['error']) ? htmlspecialchars($_GET['error']) : '');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <style>
        .course-badge { display:inline-block; background:#f1f5f9; color:#334155; border-radius:999px; padding:3px 9px; font-size:.68rem; font-weight:600; margin:2px 2px 2px 0; }
        .stu-avatar { width:36px; height:36px; border-radius:50%; object-fit:cover; background:linear-gradient(135deg,#002d54,#0284c7); display:flex; align-items:center; justify-content:center; color:#fff; font-weight:800; font-size:.8rem; flex-shrink:0; border:2px solid #e2e8f0; }
        /* ── Course portal ── */
        .course-dropdown-btn { border:1px solid #cbd5e1; border-radius:8px; padding:5px 10px; font-size:.78rem; font-weight:600; background:#fff; cursor:pointer; display:inline-flex; align-items:center; gap:5px; transition:all .2s; white-space:nowrap; }
        .course-dropdown-btn:hover { border-color:#0284c7; color:#002d54; }
        #coursePortal { position:fixed; z-index:99999; background:#fff; border:1px solid #e5e7eb; border-radius:14px; min-width:min(340px, calc(100vw - 24px)); max-width:min(460px, calc(100vw - 24px)); box-shadow:0 12px 40px rgba(0,0,0,.15),0 2px 8px rgba(0,45,84,.08); display:none; overflow:hidden; }
        #coursePortal.open { display:block; animation:portalIn .15s cubic-bezier(.16,1,.3,1); }
        .cp-header { padding:10px 14px 9px; border-bottom:1px solid #f1f5f9; display:flex; align-items:center; justify-content:space-between; }
        .cp-header-title { font-size:.62rem; font-weight:800; letter-spacing:.08em; text-transform:uppercase; color:#002d54; }
        .cp-header-count { font-size:.65rem; font-weight:700; background:rgba(2,132,199,.1); color:#005a9c; border-radius:999px; padding:1px 8px; }
        .cp-row { display:grid; grid-template-columns:1fr auto auto auto; align-items:center; gap:8px; padding:10px 14px; border-bottom:1px solid #f8f9fa; transition:background .12s; }
        .creq-kv-row { display:flex; justify-content:space-between; gap:12px; padding:6px 0; border-bottom:1px dashed #e2e8f0; font-size:0.82rem; }
        .creq-kv-row:last-child { border-bottom:0; }
        .cert-col-row { display:inline-flex; flex-wrap:nowrap; align-items:center; gap:7px; white-space:nowrap; }
        .cert-col-btn { display:inline-flex; align-items:center; justify-content:center; gap:5px; padding:5px 11px; font-size:0.75rem; font-weight:600; line-height:1.25; border-radius:8px; border:1px solid transparent; text-decoration:none !important; cursor:pointer; white-space:nowrap; transition:all .15s ease; }
        .cert-col-btn--preview { color:#002d54; background:#f8fbff; border-color:#cbd5e1; }
        .cert-col-btn--preview:hover { color:#002d54; background:#eff6ff; border-color:#0284c7; }
        .cert-col-btn--send { color:#ffffff; background:#0B1F3A; border-color:#0B1F3A; box-shadow:0 2px 6px rgba(11,31,58,.18); }
        .cert-col-btn--send:hover { color:#ffffff; background:#14335c; border-color:#14335c; }
        .cp-row:last-child { border-bottom:0; }
        .cp-row:hover { background:#f0f7ff; }
        .cp-course { font-size:.8rem; font-weight:700; color:#0f172a; }
        .cp-cert-id { font-size:.68rem; font-family:monospace; background:#f0fdf4; color:#166534; border-radius:5px; padding:2px 6px; white-space:nowrap; }
        .cp-status-ok  { font-size:.65rem; font-weight:700; background:rgba(16,185,129,.12); color:#047857; border-radius:999px; padding:2px 8px; white-space:nowrap; }
        .cp-status-rev { font-size:.65rem; font-weight:700; background:#fee2e2; color:#b91c1c; border-radius:999px; padding:2px 8px; white-space:nowrap; }
        .cp-date { font-size:.65rem; color:#94a3b8; white-space:nowrap; }
        .act-menu-btn { width:32px; height:32px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; font-size:.86rem; color:#475569; transition:all .15s; }
        .act-menu-btn:hover { background:#f1f5f9; border-color:#cbd5e1; color:#0f172a; }
        #actionPortal { position:fixed; z-index:99999; background:#fff; border:1px solid #e5e7eb; border-radius:14px; min-width:190px; box-shadow:0 12px 40px rgba(0,0,0,.15),0 2px 8px rgba(0,45,84,.08); display:none; overflow:hidden; padding:6px; }
        #actionPortal.open { display:block; animation:portalIn .15s cubic-bezier(.16,1,.3,1); }
        .ap-item { display:flex; align-items:center; gap:9px; padding:8px 10px; border-radius:9px; font-size:.8rem; font-weight:600; cursor:pointer; text-decoration:none; transition:background .15s; color:#374151; border:none; background:none; width:100%; text-align:left; }
        .ap-item:hover { background:#f0f7ff; color:#002d54; }
        .ap-item.ap-vcert:hover { background:rgba(6,182,212,.08); color:#0e7490; }
        .ap-item.ap-verify:hover { background:rgba(2,132,199,.08); color:#005a9c; }
        .ap-item.ap-revoke:hover { background:#fef2f2; color:#b91c1c; }
        .ap-icon { width:26px; height:26px; border-radius:7px; display:flex; align-items:center; justify-content:center; font-size:.72rem; flex-shrink:0; }
        .ap-icon-view   { background:rgba(2,132,199,.1); color:#005a9c; }
        .ap-icon-vcert  { background:rgba(6,182,212,.1); color:#0e7490; }
        .ap-icon-verify { background:rgba(0,45,84,.1); color:#002d54; }
        .ap-icon-revoke { background:#fee2e2; color:#b91c1c; }
        .ap-divider { height:1px; background:#f1f5f9; margin:4px 0; }
        @keyframes portalIn { from{opacity:0;transform:translateY(-6px) scale(.97)} to{opacity:1;transform:translateY(0) scale(1)} }
    </style>
</head>
<body>
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="overlay" id="overlay"></div>

<div class="main-content" id="mainContent">
    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(adminUrl('certificates/index.php')) ?>"
         data-reset-url="<?= e(adminUrl('certificates/index.php')) ?>"
         data-default-status="all"
         data-default-limit="25">

    <?php if ($flashSuccess): ?>
        <div class="alert alert-success flex items-center gap-2 mb-3" style="border-radius:14px; border:1px solid #bbf7d0; background:#f0fdf4; color:#166534; font-weight:600; padding:12px 16px;">
            <i class="fas fa-check-circle"></i> <?= $flashSuccess ?>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert flex items-center gap-2 mb-3" style="border-radius:14px; border:1px solid #fecaca; background:#fef2f2; color:#991b1b; font-weight:600; padding:12px 16px;">
            <i class="fas fa-exclamation-circle"></i> <?= $flashError ?>
        </div>
    <?php endif; ?>

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $courseOptsHtml = '<option value="0">All Courses</option>';
    foreach ($courses as $c) {
        $sel = $courseId === (int)$c['id'] ? ' selected' : '';
        $courseOptsHtml .= '<option value="' . (int)$c['id'] . '"' . $sel . '>' . htmlspecialchars($c['name']) . '</option>';
    }
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Certificate Status</label>
                <select id="mvFilterCertStatus">
                    <option value="all"' . ($certStatus === 'all' ? ' selected' : '') . '>All Statuses</option>
                    <option value="valid"' . ($certStatus === 'valid' ? ' selected' : '') . '>Valid</option>
                    <option value="revoked"' . ($certStatus === 'revoked' ? ' selected' : '') . '>Revoked</option>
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
        'title'               => 'Issued Certificates',
        'back_url'            => adminUrl('index.php'),
        'action_html'         => '<a href="' . e(adminUrl('certificates/requests.php')) . '" class="mv-add-btn"><i class="fa-solid fa-file-signature"></i><span>Requests</span></a>',
        'form_action'         => 'index.php',
        'search'              => $search,
        'search_placeholder'  => 'Search name, Student ID, Cert ID…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $certMvPills,
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Issued Certificates & Certified Students',
        'description' => 'Browse all issued credentials, verification status, course coverage, and revoke/view actions.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Certificate Management', 'url' => adminUrl('certificates/requests.php')],
            ['label' => 'Issued Certificates'],
        ],
        'actions'     => '<a href="' . e(adminUrl('students/index.php')) . '" class="btn btn-outline"><i class="fa-solid fa-users"></i><span>All Students</span></a><a href="requests.php" class="btn btn-primary"><i class="fa-solid fa-file-signature"></i><span>Certificate Requests</span></a>',
    ]) ?>

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($certKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="index.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= htmlspecialchars($search) ?>" placeholder="Search name, Student ID, Certificate ID…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="cert_status" class="fbc-select" data-mobile-sync="mvFilterCertStatus" title="Certificate Status">
            <option value="all" <?= $certStatus === 'all' ? 'selected' : '' ?>>All Status</option>
            <option value="valid" <?= $certStatus === 'valid' ? 'selected' : '' ?>>Valid</option>
            <option value="revoked" <?= $certStatus === 'revoked' ? 'selected' : '' ?>>Revoked</option>
        </select>

        <select name="course_id" class="fbc-select" data-mobile-sync="mvFilterCourse" title="Course">
            <option value="0">All Courses</option>
            <?php foreach ($courses as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $courseId === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
            <?php endforeach; ?>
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

    <!-- Listing Section -->
    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader('Certified Students', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No certified students found',
                'No issued certificates match your search or filter criteria.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-certificate'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <th>Student</th>
                            <th class="col-priority-2">Course</th>
                            <th class="col-priority-3">Issued</th>
                            <th>Status</th>
                            <th class="col-priority-1">Certificate</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $idx => $row):
                        $serialNo = (($page - 1) * $limit) + $idx + 1;
                        $certs    = $row['certs'];
                        $latest   = $certs[count($certs) - 1];
                        $allValid = !empty($certs) && count(array_filter($certs, fn($c) => strtolower($c['status']) === 'valid')) === count($certs);
                        $anyValid = !empty(array_filter($certs, fn($c) => strtolower($c['status']) === 'valid'));
                        $photo    = !empty($row['profile_photo']) ? resolveUploadUrl('students', (string)$row['profile_photo']) : '';
                        $initials = strtoupper(mb_substr($row['full_name'] ?? 'S', 0, 1));
                        $stuUrl   = adminUrl('students/view.php?id=' . (int)$row['student_db_id']);
                        $latestId = (int)($latest['id'] ?? 0);
                        $latestCode = (string)($latest['certificate_id'] ?? '');
                        $latestValid = strtolower((string)($latest['status'] ?? '')) === 'valid';
                        $latestDeliv = (string)($latest['delivery_status'] ?? 'issued');
                        $latestTok = (string)($latest['verification_token'] ?? '');
                        $verifyUrl = ($latestTok !== '' && isValidVerificationTokenFormat($latestTok))
                            ? buildCertificateVerificationUrl($latestTok, true)
                            : appUrl('verify-certificate.php?id=' . urlencode($latestCode));
                        $pillCls  = !$allValid && !$anyValid ? 'is-inactive' : ($latestDeliv === 'delivered' ? 'is-info' : 'is-active');
                        $statusLbl = !$allValid && !$anyValid ? 'Revoked' : ($latestDeliv === 'delivered' ? 'Delivered' : 'Issued');
                    ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $serialNo ?></td>
                            <td class="font-semibold text-[#082038]" title="<?= htmlspecialchars(($row['full_name'] ?? '') . (!empty($row['student_code']) ? ' (' . $row['student_code'] . ')' : '') . (!empty($row['email']) ? ' | ' . $row['email'] : '')) ?>"><?= htmlspecialchars($row['full_name'] ?? '') ?></td>
                            <td class="col-priority-2">
                                <?php if (count($certs) === 1): ?>
                                    <span class="cell-ellipsis" title="<?= htmlspecialchars(($certs[0]['course_name'] ?: '—') . ' (' . $certs[0]['certificate_id'] . ')') ?>"><?= htmlspecialchars($certs[0]['course_name'] ?: '—') ?></span>
                                <?php else:
                                    $certsJson = htmlspecialchars(json_encode(array_map(fn($c) => [
                                        'cert_db_id'   => (int)($c['id'] ?? 0),
                                        'course'       => $c['course_name'] ?: '—',
                                        'cert_id'      => $c['certificate_id'],
                                        'date'         => $c['issue_date'],
                                        'status'       => strtolower($c['status'] ?? ''),
                                        'student_name' => (string)($row['full_name'] ?? ''),
                                        'centre_name'  => (string)($c['centre_name'] ?? ''),
                                        'centre_code'  => (string)($c['centre_code'] ?? ''),
                                        'reg_no'       => (string)($c['registration_no'] ?? ''),
                                        'enroll_no'    => (string)($c['enrollment_no'] ?? ''),
                                        'shared'       => ((int)($c['shared_with_institute'] ?? 0) === 1),
                                        'can_share'    => ($canManageCerts && strtolower((string)($c['status'] ?? '')) === 'valid' && (int)($c['shared_with_institute'] ?? 0) !== 1 && (int)($c['owner_centre_id'] ?? 0) > 0 && (string)($c['centre_type'] ?? '') === 'authorised_centre' && !empty($c['centre_name'])),
                                    ], $certs)), ENT_QUOTES);
                                ?>
                                    <button type="button" class="course-dropdown-btn"
                                        data-certs="<?= $certsJson ?>"
                                        data-label="<?= htmlspecialchars($row['full_name'] ?? '', ENT_QUOTES) ?>"
                                        onclick="openCoursePortal(this)">
                                        <?= count($certs) ?> Certs <i class="fas fa-chevron-down" style="font-size:.6rem;"></i>
                                    </button>
                                <?php endif; ?>
                            </td>
                            <td class="col-priority-3 text-xs text-slate-600"><?= htmlspecialchars($latest['issue_date'] ?? '') ?></td>
                            <td>
                                <span class="cust-toggle-pill <?= $pillCls ?>"><?= e($statusLbl) ?></span>
                            </td>
                            <td class="col-priority-1 no-truncate" style="max-width:none;">
                                <?= renderIssuedCertificateColumnHtml($row, $latest, $canManageCerts) ?>
                            </td>
                            <td class="table-col-actions text-right">
                                <?php
                                $isLatestReviewed = (int)($latest['preview_reviewed'] ?? 0) === 1;
                                $isLatestShared   = (int)($latest['shared_with_institute'] ?? 0) === 1;
                                $hasInstOwner     = ((int)($latest['owner_centre_id'] ?? 0) > 0 && (string)($latest['centre_type'] ?? '') === 'authorised_centre' && !empty($latest['centre_name']));
                                $certMenuHtml = '<a href="' . e(adminUrl('certificates/view.php?id=' . urlencode($latestCode) . '&from=index')) . '" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>Preview &amp; Share</span></a>';
                                if ($latestValid) {
                                    $certMenuHtml .= '<a href="' . e(adminUrl('certificates/print.php?id=' . urlencode($latestCode))) . '" target="_blank" class="action-dropdown-item success"><i class="fas fa-print"></i> <span>Print A4 Certificate</span></a>';
                                    if (!$isLatestShared && $hasInstOwner && $canManageCerts) {
                                        $shareMenuPayload = json_encode([
                                            'cert_db_id'     => $latestId,
                                            'certificate_id' => $latestCode,
                                            'student_name'   => (string)($row['full_name'] ?? ''),
                                            'centre_name'    => (string)($latest['centre_name'] ?? ''),
                                            'centre_code'    => (string)($latest['centre_code'] ?? ''),
                                            'course_name'    => (string)($latest['course_name'] ?? ''),
                                            'registration_no'=> (string)($latest['registration_no'] ?? ''),
                                            'enrollment_no'  => (string)($latest['enrollment_no'] ?? ''),
                                            'reviewed'       => $isLatestReviewed,
                                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                                        $certMenuHtml .= '<button type="button" class="action-dropdown-item view js-open-share-cert" data-cert="' . e((string)$shareMenuPayload) . '"><i class="fas fa-paper-plane"></i> <span>Send to Institute</span></button>';
                                    }
                                }
                                if ($latestValid && $latestDeliv !== 'delivered' && $canManageCerts) {
                                    $certMenuHtml .= '<form method="POST" class="m-0"><input type="hidden" name="csrf_token" value="' . e($csrf) . '"><input type="hidden" name="action" value="mark_delivered"><input type="hidden" name="cert_db_id" value="' . $latestId . '"><button type="submit" class="action-dropdown-item success"><i class="fas fa-truck"></i> <span>Mark Physical Delivered</span></button></form><div class="action-dropdown-divider"></div>';
                                }
                                $certMenuHtml .= '<a href="' . e($verifyUrl) . '" target="_blank" class="action-dropdown-item view"><i class="fas fa-shield-check"></i> <span>Public Verification</span></a>'
                                              . '<a href="' . e($stuUrl) . '" class="action-dropdown-item"><i class="fas fa-user"></i> <span>View Student</span></a>';
                                echo renderListingActionMenuWrap($certMenuHtml);
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $idx => $row):
                    $serialNo = (($page - 1) * $limit) + $idx + 1;
                    $certs    = $row['certs'];
                    $latest   = $certs[count($certs) - 1];
                    $allValid = !empty($certs) && count(array_filter($certs, fn($c) => strtolower($c['status']) === 'valid')) === count($certs);
                    $anyValid = !empty(array_filter($certs, fn($c) => strtolower($c['status']) === 'valid'));
                    $photo    = !empty($row['profile_photo']) ? resolveUploadUrl('students', (string)$row['profile_photo']) : '';
                    $initials = strtoupper(mb_substr($row['full_name'] ?? 'S', 0, 1));
                    $stuUrl   = adminUrl('students/view.php?id=' . (int)$row['student_db_id']);
                    $latestId = (int)($latest['id'] ?? 0);
                    $latestCode = (string)($latest['certificate_id'] ?? '');
                    $latestValid = strtolower((string)($latest['status'] ?? '')) === 'valid';
                    $latestDeliv = (string)($latest['delivery_status'] ?? 'issued');
                    $latestTok = (string)($latest['verification_token'] ?? '');
                    $verifyUrl = ($latestTok !== '' && isValidVerificationTokenFormat($latestTok))
                        ? buildCertificateVerificationUrl($latestTok, true)
                        : appUrl('verify-certificate.php?id=' . urlencode($latestCode));
                    $pillCls  = !$allValid && !$anyValid ? 'is-inactive' : ($latestDeliv === 'delivered' ? 'is-info' : 'is-active');
                    $pillHtml = !$allValid && !$anyValid ? '<i class="fas fa-ban"></i> Revoked' : ($latestDeliv === 'delivered' ? '<i class="fas fa-truck"></i> Delivered' : '<i class="fas fa-check-circle"></i> Issued');
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <?php if ($photo): ?>
                                    <img src="<?= $photo ?>" alt="" class="stu-avatar">
                                <?php else: ?>
                                    <div class="stu-avatar"><?= htmlspecialchars($initials) ?></div>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $serialNo ?></span>
                                        <div class="mv-card-title truncate"><?= htmlspecialchars($row['full_name'] ?? '') ?></div>
                                    </div>
                                    <div class="mv-card-sub truncate"><?= htmlspecialchars($row['email'] ?? '—') ?></div>
                                </div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>"><?= $pillHtml ?></span>
                        </div>

                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Issued Date</span>
                                <span class="mv-meta-val"><?= htmlspecialchars($latest['issue_date'] ?? '') ?></span>
                            </div>
                            <div class="mv-meta-item" style="grid-column:1 / -1;">
                                <span class="mv-meta-label">Courses / Certificates</span>
                                <span class="mv-meta-val">
                                    <?php if (count($certs) === 1): ?>
                                        <span class="course-badge"><?= htmlspecialchars($certs[0]['course_name'] ?: '—') ?></span>
                                    <?php else:
                                        $nValid = count(array_filter($certs, fn($c) => strtolower($c['status']) === 'valid'));
                                        $certsJson = htmlspecialchars(json_encode(array_map(fn($c) => [
                                            'cert_db_id'   => (int)($c['id'] ?? 0),
                                            'course'       => $c['course_name'] ?: '—',
                                            'cert_id'      => $c['certificate_id'],
                                            'date'         => $c['issue_date'],
                                            'status'       => strtolower($c['status'] ?? ''),
                                            'student_name' => (string)($row['full_name'] ?? ''),
                                            'centre_name'  => (string)($c['centre_name'] ?? ''),
                                            'centre_code'  => (string)($c['centre_code'] ?? ''),
                                            'reg_no'       => (string)($c['registration_no'] ?? ''),
                                            'enroll_no'    => (string)($c['enrollment_no'] ?? ''),
                                            'shared'       => ((int)($c['shared_with_institute'] ?? 0) === 1),
                                            'can_share'    => ($canManageCerts && strtolower((string)($c['status'] ?? '')) === 'valid' && (int)($c['shared_with_institute'] ?? 0) !== 1 && (int)($c['owner_centre_id'] ?? 0) > 0 && (string)($c['centre_type'] ?? '') === 'authorised_centre' && !empty($c['centre_name'])),
                                        ], $certs)), ENT_QUOTES);
                                    ?>
                                        <button type="button" class="course-dropdown-btn"
                                            data-certs="<?= $certsJson ?>"
                                            data-label="<?= htmlspecialchars($row['full_name'] ?? '', ENT_QUOTES) ?>"
                                            onclick="openCoursePortal(this)">
                                            <i class="fas fa-certificate"></i> <?= count($certs) ?> Certs (<?= $nValid ?> Valid)
                                            <i class="fas fa-chevron-down" style="font-size:.6rem;"></i>
                                        </button>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="mv-meta-item" style="grid-column:1 / -1;">
                                <span class="mv-meta-label">Certificate</span>
                                <span class="mv-meta-val"><?= renderIssuedCertificateColumnHtml($row, $latest, $canManageCerts) ?></span>
                            </div>
                        </div>

                        <div class="mv-card-actions justify-end">
                            <?php
                            $certMenuMob = '<a href="' . e(adminUrl('certificates/view.php?id=' . urlencode($latestCode) . '&from=index')) . '" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>Preview &amp; Share</span></a>';
                            if ($latestValid) {
                                $certMenuMob .= '<a href="' . e(adminUrl('certificates/print.php?id=' . urlencode($latestCode))) . '" target="_blank" class="action-dropdown-item success"><i class="fas fa-print"></i> <span>Print A4 Certificate</span></a>';
                                if (!empty($hasInstOwner) && empty($isLatestShared) && $canManageCerts) {
                                    $certMenuMob .= '<button type="button" class="action-dropdown-item view js-open-share-cert" data-cert="' . e((string)$shareMenuPayload) . '"><i class="fas fa-paper-plane"></i> <span>Send to Institute</span></button>';
                                }
                            }
                            if ($latestValid && $latestDeliv !== 'delivered' && $canManageCerts) {
                                $certMenuMob .= '<form method="POST" class="m-0"><input type="hidden" name="csrf_token" value="' . e($csrf) . '"><input type="hidden" name="action" value="mark_delivered"><input type="hidden" name="cert_db_id" value="' . $latestId . '"><button type="submit" class="action-dropdown-item success"><i class="fas fa-truck"></i> <span>Mark Physical Delivered</span></button></form><div class="action-dropdown-divider"></div>';
                            }
                            $certMenuMob .= '<a href="' . e($verifyUrl) . '" target="_blank" class="action-dropdown-item view"><i class="fas fa-shield-check"></i> <span>Public Verification</span></a>'
                                        . '<a href="' . e($stuUrl) . '" class="action-dropdown-item"><i class="fas fa-user"></i> <span>View Student</span></a>';
                            echo renderListingActionMenuWrap($certMenuMob);
                            ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('index.php', $certQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'certificate record(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</div>

<!-- Course Portal -->
<div id="coursePortal">
    <div class="cp-header">
        <span class="cp-header-title" id="cpTitle">Certificates</span>
        <span class="cp-header-count" id="cpCount"></span>
    </div>
    <div id="cpItems"></div>
</div>

<!-- Action Portal -->
<div id="actionPortal">
    <div id="actionPortalItems"></div>
</div>

<!-- Send Certificate to Institute Confirmation Modal -->
<div class="modal fade" id="shareCertModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="shareCertForm" method="POST" class="modal-content rounded-4 border-0 shadow-lg">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
            <input type="hidden" name="action" value="share_with_institute" />
            <input type="hidden" name="cert_db_id" id="idxShareCertDbId" />
            <input type="hidden" name="confirm_review_on_share" value="1" />
            <div class="modal-header border-bottom">
                <h5 class="modal-title font-bold text-slate-900">
                    <i class="fas fa-paper-plane text-sky-700 mr-2"></i>Send Certificate to Institute
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" onclick="closeIdxShareModal()"></button>
            </div>
            <div class="modal-body space-y-3 text-xs">
                <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
                    <div class="creq-kv-row"><span class="text-slate-500">Student Name</span><strong id="idxShareStu"></strong></div>
                    <div class="creq-kv-row"><span class="text-slate-500">Destination Institute</span><strong id="idxShareInst"></strong></div>
                    <div class="creq-kv-row"><span class="text-slate-500">Course Name</span><strong id="idxShareCourse"></strong></div>
                    <div class="creq-kv-row"><span class="text-slate-500">Certificate ID</span><strong class="font-mono text-emerald-700" id="idxShareCertId"></strong></div>
                    <div class="creq-kv-row"><span class="text-slate-500">Registration No.</span><strong class="font-mono" id="idxShareRegNo"></strong></div>
                    <div class="creq-kv-row"><span class="text-slate-500">Enrollment No.</span><strong class="font-mono" id="idxShareEnrollNo"></strong></div>
                </div>
                <div class="p-2.5 rounded-xl bg-sky-50 border border-sky-200 text-sky-900">
                    <i class="fas fa-bell mr-1"></i> Sharing authorizes preview delivery and makes this official certificate immediately available for <strong>Preview</strong> and <strong>A4 Print</strong> inside the destination Institute Admin Panel (with an institute notification).
                </div>
            </div>
            <div class="modal-footer border-top flex items-center justify-between gap-2">
                <a href="#" id="idxSharePreviewLink" class="btn btn-sm btn-outline-primary font-semibold">
                    <i class="fas fa-eye mr-1"></i> Open A4 Preview
                </a>
                <div class="flex items-center gap-2 ms-auto">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal" onclick="closeIdxShareModal()">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary font-semibold px-3" style="background:#0B1F3A;border-color:#0B1F3A;">
                        <i class="fas fa-paper-plane mr-1"></i> Confirm &amp; Send
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
const IDX_VIEW_BASE = <?= json_encode(adminUrl('certificates/view.php')) ?>;
function closeIdxShareModal() {
    const m = document.getElementById('shareCertModal');
    if (!m) return;
    m.classList.remove('show');
    m.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
}
document.addEventListener('click', ev => {
    const btn = ev.target.closest('.js-open-share-cert');
    if (!btn) return;
    closeAllPortals();
    if (typeof window.closeAllActionMenus === 'function') window.closeAllActionMenus(false);
    let c = {};
    try { c = JSON.parse(btn.getAttribute('data-cert') || '{}'); } catch { c = {}; }
    document.getElementById('idxShareCertDbId').value = c.cert_db_id || '';
    document.getElementById('idxShareStu').textContent = c.student_name || '';
    document.getElementById('idxShareInst').textContent = (c.centre_name || '') + (c.centre_code ? ' (' + c.centre_code + ')' : '');
    document.getElementById('idxShareCourse').textContent = c.course_name || '';
    document.getElementById('idxShareCertId').textContent = c.certificate_id || '';
    document.getElementById('idxShareRegNo').textContent = c.registration_no || '—';
    document.getElementById('idxShareEnrollNo').textContent = c.enrollment_no || '—';
    const prevA = document.getElementById('idxSharePreviewLink');
    if (prevA && c.certificate_id) {
        prevA.href = IDX_VIEW_BASE + '?id=' + encodeURIComponent(c.certificate_id) + '&from=index';
    }
    const m = document.getElementById('shareCertModal');
    if (m) {
        m.classList.add('show');
        m.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }
});
let _courseBtn = null, _actionBtn = null;

function positionPortal(portal, trigger) {
    adminPositionPortal(portal, trigger);
}

function closeAllPortals() {
    adminCloseAllPortals(['coursePortal', 'actionPortal']);
    _courseBtn = null;
    _actionBtn = null;
}

// ── Course Portal ──────────────────────────────────────────────────────────
function openCoursePortal(btn) {
    const portal = document.getElementById('coursePortal');
    if (_courseBtn === btn && portal.classList.contains('open')) { closeAllPortals(); return; }
    closeAllPortals();
    _courseBtn = btn;

    const certs = JSON.parse(btn.dataset.certs);
    const label = btn.dataset.label || 'Certificates';

    document.getElementById('cpTitle').textContent  = label;
    document.getElementById('cpCount').textContent  = certs.length + ' cert' + (certs.length !== 1 ? 's' : '');

    const cpItems = document.getElementById('cpItems');
    cpItems.textContent = '';
    certs.forEach(c => {
        const isValid = c.status === 'valid';
        const row = document.createElement('div');
        row.className = 'cp-row';

        const left = document.createElement('div');
        const cTitle = document.createElement('div');
        cTitle.className = 'cp-course';
        cTitle.textContent = c.course || '—';
        const cDate = document.createElement('div');
        cDate.className = 'cp-date';
        cDate.textContent = c.date || '—';
        left.append(cTitle, cDate);

        const codeEl = document.createElement('code');
        codeEl.className = 'cp-cert-id';
        codeEl.textContent = c.cert_id || '';

        const statusSpan = document.createElement('span');
        statusSpan.className = isValid ? 'cp-status-ok' : 'cp-status-rev';
        const statusIcon = document.createElement('i');
        statusIcon.className = isValid ? 'fas fa-check-circle' : 'fas fa-ban';
        statusSpan.append(statusIcon, document.createTextNode(isValid ? ' Valid' : ' Revoked'));

        const previewLink = document.createElement('a');
        previewLink.href = IDX_VIEW_BASE + '?id=' + encodeURIComponent(c.cert_id || '') + '&from=index';
        previewLink.className = 'cert-col-btn cert-col-btn--preview';
        const prevIco = document.createElement('i');
        prevIco.className = 'fas fa-eye';
        previewLink.append(prevIco, document.createTextNode('Preview'));

        const actWrap = document.createElement('div');
        actWrap.className = 'cert-col-row';
        actWrap.append(previewLink);
        if (c.can_share && !c.shared) {
            const sendBtn = document.createElement('button');
            sendBtn.type = 'button';
            sendBtn.className = 'cert-col-btn cert-col-btn--send js-open-share-cert';
            sendBtn.setAttribute('data-cert', JSON.stringify({
                cert_db_id: c.cert_db_id || 0,
                certificate_id: c.cert_id || '',
                student_name: c.student_name || label,
                centre_name: c.centre_name || '',
                centre_code: c.centre_code || '',
                course_name: c.course || '',
                registration_no: c.reg_no || '',
                enrollment_no: c.enroll_no || ''
            }));
            const sendIco = document.createElement('i');
            sendIco.className = 'fas fa-paper-plane';
            sendBtn.append(sendIco, document.createTextNode('Send'));
            actWrap.append(sendBtn);
        }

        row.append(left, codeEl, statusSpan, actWrap);
        cpItems.appendChild(row);
    });

    portal.classList.add('open');
    positionPortal(portal, btn);
}

// ── Action Portal ──────────────────────────────────────────────────────────
function openActionPortal(btn) {
    const portal = document.getElementById('actionPortal');
    if (_actionBtn === btn && portal.classList.contains('open')) { closeAllPortals(); return; }
    closeAllPortals();
    _actionBtn = btn;

    const a = JSON.parse(btn.dataset.actions);
    const itemsEl = document.getElementById('actionPortalItems');
    itemsEl.textContent = '';

    const makeLink = (href, cls, iconWrapCls, iconCls, label) => {
        const link = document.createElement('a');
        link.href = href;
        link.className = cls;
        const wrap = document.createElement('span');
        wrap.className = iconWrapCls;
        const ico = document.createElement('i');
        ico.className = iconCls;
        wrap.appendChild(ico);
        link.append(wrap, document.createTextNode(' ' + label));
        return link;
    };

    const divider = document.createElement('div');
    divider.className = 'ap-divider';
    itemsEl.append(
        makeLink(a.stuUrl, 'ap-item', 'ap-icon ap-icon-view', 'fas fa-user', 'View Student'),
        divider,
        makeLink(a.certUrl, 'ap-item ap-vcert', 'ap-icon ap-icon-vcert', 'fas fa-file-certificate', 'View Certificate')
    );

    portal.classList.add('open');
    positionPortal(portal, btn);
}

// ── Close on outside click / scroll ───────────────────────────────────────
document.addEventListener('click', e => {
    if (!e.target.closest('#coursePortal') && !e.target.closest('.course-dropdown-btn') &&
        !e.target.closest('#actionPortal')  && !e.target.closest('.act-menu-btn')) {
        closeAllPortals();
    }
});
window.addEventListener('scroll', closeAllPortals, true);
</script>
</html>
