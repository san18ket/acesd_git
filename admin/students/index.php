<?php
$requiredPermission = 'students_view';
require_once __DIR__ . '/../includes/auth_check.php';
require_once INCLUDES_PATH . '/success_modal.php';

$acceptedStudentFlash = null;
if (isset($_SESSION['admin_stu_accepted_flash']) && is_array($_SESSION['admin_stu_accepted_flash'])) {
    $acceptedStudentFlash = $_SESSION['admin_stu_accepted_flash'];
    unset($_SESSION['admin_stu_accepted_flash']);
}

$canDeleteStudents = isMainAdminDeleteEnabled('students') && userCanAccess('students_manage');

$page           = max(1, (int)($_GET['page'] ?? 1));
$limitRaw       = (int)($_GET['limit'] ?? 25);
$limit          = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 25;
$search         = trim((string)($_GET['search'] ?? ''));
$status         = trim((string)($_GET['status'] ?? 'all'));
$courseId       = (int)($_GET['course_id'] ?? 0);
$instScope      = trim((string)($_GET['institute_scope'] ?? 'all'));
if ($instScope === 'external_partner') {
    $instScope = 'external_partners';
}
$centreId       = (int)($_GET['centre_id'] ?? 0);
$centreCode     = trim((string)($_GET['centre_code'] ?? ''));
$regSource      = trim((string)($_GET['registration_source'] ?? 'all'));
$trainingStatus = trim((string)($_GET['training_status'] ?? 'all'));
$dateFrom       = trim((string)($_GET['date_from'] ?? ''));
$dateTo         = trim((string)($_GET['date_to'] ?? ''));

$filters = [
    'search'              => $search,
    'status'              => $status,
    'course_id'           => $courseId,
    'institute_scope'     => $instScope,
    'centre_id'           => $centreId,
    'centre_code'         => $centreCode,
    'registration_source' => $regSource,
    'training_status'     => $trainingStatus,
    'date_from'           => $dateFrom,
    'date_to'             => $dateTo,
];
$list         = listStudents($filters, $page, $limit);
$courses      = getAllCourses();
$centresList  = getPdo()->query("SELECT `id`, `centre_name`, `centre_code` FROM `centres` WHERE `centre_type` = 'authorised_centre' ORDER BY `centre_name` ASC")->fetchAll();
$csrf         = ensureCsrfToken();
$totalPages   = $list['total'] > 0 ? (int)ceil($list['total'] / $limit) : 1;

// Real database KPI statistics (distinguishing unique students)
$stuKpiStmt = getPdo()->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN s.`status` = 'Certified' THEN 1 ELSE 0 END) AS certified_students,
        SUM(CASE WHEN EXISTS (SELECT 1 FROM `student_courses` sc WHERE sc.`student_id` = s.`id` AND sc.`status` = 'active') THEN 1 ELSE 0 END) AS active_students,
        SUM(CASE WHEN EXISTS (SELECT 1 FROM `student_courses` sc WHERE sc.`student_id` = s.`id` AND sc.`status` = 'completed') THEN 1 ELSE 0 END) AS completed_students
    FROM `students` s
");
$stuKpi = $stuKpiStmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'active_students' => 0, 'completed_students' => 0, 'certified_students' => 0];

$isDefaultAll = ($trainingStatus === 'all' && $status === 'all');
$stuKpiCards = [
    [
        'kpi_key'    => 'total',
        'label'      => 'Total Students',
        'value'      => (int)($stuKpi['total'] ?? 0),
        'sub'        => 'All registered learners',
        'icon'       => 'fa-solid fa-users',
        'icon_class' => 'icon-navy',
        'tone'       => 'navy',
        'selected'   => $isDefaultAll,
        'clickable'  => true,
        'filter_key' => 'training_status',
        'filter_val' => 'all',
        'clear_key'  => 'status',
    ],
    [
        'kpi_key'    => 'active',
        'label'      => 'Active Students',
        'value'      => (int)($stuKpi['active_students'] ?? 0),
        'sub'        => 'Currently in training',
        'icon'       => 'fa-solid fa-user-clock',
        'icon_class' => 'icon-sky',
        'tone'       => 'sky',
        'selected'   => ($trainingStatus === 'active' && $status === 'all'),
        'clickable'  => true,
        'filter_key' => 'training_status',
        'filter_val' => 'active',
        'clear_key'  => 'status',
    ],
    [
        'kpi_key'    => 'completed',
        'label'      => 'Completed Students',
        'value'      => (int)($stuKpi['completed_students'] ?? 0),
        'sub'        => 'Coursework finished',
        'icon'       => 'fa-solid fa-clipboard-check',
        'icon_class' => 'icon-teal',
        'tone'       => 'teal',
        'selected'   => ($trainingStatus === 'completed' && $status === 'all'),
        'clickable'  => true,
        'filter_key' => 'training_status',
        'filter_val' => 'completed',
        'clear_key'  => 'status',
    ],
    [
        'kpi_key'    => 'certified',
        'label'      => 'Certified Students',
        'value'      => (int)($stuKpi['certified_students'] ?? 0),
        'sub'        => 'Certificate awarded',
        'icon'       => 'fa-solid fa-certificate',
        'icon_class' => 'icon-emerald',
        'tone'       => 'emerald',
        'selected'   => ($status === 'Certified'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'Certified',
        'clear_key'  => 'training_status',
    ],
];

$stuMvPills = [
    [
        'label'      => 'All',
        'count'      => (int)($stuKpi['total'] ?? 0),
        'active'     => $isDefaultAll,
        'filter_key' => 'training_status',
        'filter_val' => 'all',
        'clear_key'  => 'status',
    ],
    [
        'label'      => 'Active',
        'count'      => (int)($stuKpi['active_students'] ?? 0),
        'active'     => ($trainingStatus === 'active' && $status === 'all'),
        'filter_key' => 'training_status',
        'filter_val' => 'active',
        'clear_key'  => 'status',
    ],
    [
        'label'      => 'Completed',
        'count'      => (int)($stuKpi['completed_students'] ?? 0),
        'active'     => ($trainingStatus === 'completed' && $status === 'all'),
        'filter_key' => 'training_status',
        'filter_val' => 'completed',
        'clear_key'  => 'status',
    ],
    [
        'label'      => 'Certified',
        'count'      => (int)($stuKpi['certified_students'] ?? 0),
        'active'     => ($status === 'Certified'),
        'filter_key' => 'status',
        'filter_val' => 'Certified',
        'clear_key'  => 'training_status',
    ],
];

$activeFilterCount = 0;
if ($search !== '') $activeFilterCount++;
if ($instScope !== 'all') $activeFilterCount++;
if ($centreId > 0) $activeFilterCount++;
if ($centreCode !== '') $activeFilterCount++;
if ($regSource !== 'all') $activeFilterCount++;
if ($trainingStatus !== 'all') $activeFilterCount++;
if ($status !== 'all') $activeFilterCount++;
if ($courseId > 0) $activeFilterCount++;
if ($dateFrom !== '' || $dateTo !== '') $activeFilterCount++;

$stuQueryParams = [
    'search'              => $search,
    'status'              => $status,
    'course_id'           => $courseId,
    'institute_scope'     => $instScope,
    'centre_id'           => $centreId,
    'centre_code'         => $centreCode,
    'registration_source' => $regSource,
    'training_status'     => $trainingStatus,
    'date_from'           => $dateFrom,
    'date_to'             => $dateTo,
    'limit'               => $limit,
];

$flashSuccess = '';
$flashError   = '';
if (!empty($_GET['added']))        $flashSuccess = 'Student added successfully.';
if (!empty($_GET['accepted_sid'])) $flashSuccess = 'Inquiry accepted! Student moved to All Students (Student ID: ' . htmlspecialchars($_GET['accepted_sid']) . ').';
if (!empty($_GET['updated']))      $flashSuccess = 'Student updated successfully.';
if (!empty($_GET['deleted']))      $flashSuccess = 'Student deleted successfully.';
if (!empty($_GET['certified']))    $flashSuccess = 'Course certified! Certificate ID: ' . htmlspecialchars($_GET['certified']);
if (!empty($_GET['error']))        $flashError   = htmlspecialchars($_GET['error']);

// Load per-course cert status for each student row
$studentCertData = [];
foreach ($list['rows'] as $row) {
    $studentCertData[(int)$row['id']] = getStudentCoursesCertStatus((int)$row['id']);
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <style>
        .stu-avatar { width:38px; height:38px; border-radius:50%; object-fit:cover; background:linear-gradient(135deg,#002d54,#0284c7); display:flex; align-items:center; justify-content:center; color:#fff; font-weight:800; font-size:.85rem; flex-shrink:0; border:2px solid #e2e8f0; }
        .course-dropdown-btn { border:1px solid #e5e7eb; border-radius:8px; padding:5px 10px; font-size:.78rem; font-weight:600; background:#fff; cursor:pointer; display:inline-flex; align-items:center; gap:5px; transition:all .2s; white-space:nowrap; }
        .course-dropdown-btn:hover { border-color:#0284c7; color:#0284c7; }
        #coursePortal { position:fixed; z-index:99999; background:#fff; border:1px solid #e5e7eb; border-radius:14px; min-width:240px; box-shadow:0 12px 40px rgba(0,45,84,.15),0 2px 8px rgba(0,90,156,.08); display:none; overflow:hidden; }
        #coursePortal.open { display:block; animation:portalIn .15s cubic-bezier(.16,1,.3,1); }
        .course-portal-header { padding:10px 14px 8px; border-bottom:1px solid #f1f5f9; font-size:.62rem; font-weight:800; letter-spacing:.08em; text-transform:uppercase; color:#002d54; }
        .course-menu-item { display:flex; align-items:center; justify-content:space-between; gap:8px; padding:9px 14px; cursor:pointer; font-size:.82rem; transition:background .15s; border-bottom:1px solid #f1f5f9; }
        .course-menu-item:last-child { border-bottom:0; }
        .course-menu-item:hover { background:#f0f7fd; }
        .course-menu-item.selected { background:#e0f2fe; color:#0369a1; }
        .cert-dot-ok { color:#047857; font-size:.72rem; display:inline-flex; align-items:center; gap:3px; }
        .cert-dot-no { color:#94a3b8; font-size:.72rem; display:inline-flex; align-items:center; gap:3px; }
        /* ── Action menu portal ── */
        .act-menu-btn { width:30px; height:30px; border-radius:8px; border:1px solid #e5e7eb; background:#fff; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; font-size:.9rem; color:#64748b; transition:all .2s; }
        .act-menu-btn:hover { background:#f3f4f6; border-color:#0284c7; color:#0284c7; }
        #actionPortal { position:fixed; z-index:99999; background:#fff; border:1px solid #e5e7eb; border-radius:14px; min-width:180px; box-shadow:0 12px 40px rgba(0,45,84,.15),0 2px 8px rgba(0,90,156,.08); display:none; overflow:hidden; padding:6px; }
        #actionPortal.open { display:block; animation:portalIn .15s cubic-bezier(.16,1,.3,1); }
        .ap-item { display:flex; align-items:center; gap:9px; padding:8px 10px; border-radius:9px; font-size:.8rem; font-weight:600; cursor:pointer; text-decoration:none; transition:background .15s; color:#374151; border:none; background:none; width:100%; text-align:left; }
        .ap-item:hover { background:#f0f7fd; color:#002d54; }
        .ap-item.ap-cert:hover { background:rgba(16,185,129,.08); color:#047857; }
        .ap-item.ap-del:hover  { background:#fef2f2; color:#b91c1c; }
        .ap-item.ap-vcert:hover { background:rgba(6,182,212,.08); color:#0e7490; }
        .ap-icon { width:26px; height:26px; border-radius:7px; display:flex; align-items:center; justify-content:center; font-size:.72rem; flex-shrink:0; }
        .ap-item .ap-icon-view  { background:#e0f2fe; color:#0369a1; }
        .ap-item .ap-icon-edit  { background:#f3f4f6; color:#374151; }
        .ap-item .ap-icon-cert  { background:rgba(16,185,129,.12); color:#047857; }
        .ap-item .ap-icon-del   { background:#fee2e2; color:#b91c1c; }
        .ap-item .ap-icon-vcert { background:rgba(6,182,212,.1); color:#0e7490; }
        .ap-divider { height:1px; background:#f1f5f9; margin:4px 0; }
        @keyframes portalIn { from{opacity:0;transform:translateY(-6px) scale(.97)} to{opacity:1;transform:translateY(0) scale(1)} }
        /* ── misc ── */
        .student-meta { font-size:.7rem; color:#94a3b8; margin-top:1px; }
        .grade-select { border:1px solid #e5e7eb; border-radius:10px; padding:10px 13px; width:100%; font-size:.88rem; }
        .grade-select:focus { outline:none; border-color:#0284c7; box-shadow:0 0 0 3px rgba(2,132,199,.15); }

        /* ── Course Column Professional Card & Option Styles ── */
        .course-display-card {
            background:#f8fafc;
            border:1px solid #e2e8f0;
            border-radius:10px;
            padding:7px 10px;
            box-shadow:0 1px 2px rgba(0,0,0,.03);
            transition:all .2s ease;
            max-width:320px;
        }
        .course-display-card:hover {
            background:#ffffff;
            border-color:#cbd5e1;
            box-shadow:0 3px 10px rgba(0,0,0,.06);
        }
        .course-pill-name {
            font-size:.78rem;
            font-weight:700;
            color:#002d54;
            letter-spacing:.01em;
            display:inline-flex;
            align-items:center;
            max-width:200px;
        }
        .course-select-wrap {
            position:relative;
            display:flex;
            align-items:center;
        }
        .course-select-wrap .select-icon {
            position:absolute;
            left:8px;
            top:50%;
            transform:translateY(-50%);
            font-size:.72rem;
            color:#0284c7;
            pointer-events:none;
            z-index:2;
        }
        .course-option-select {
            width:100%;
            font-size:.76rem;
            font-weight:700;
            color:#0f172a;
            background-color:#ffffff;
            border:1px solid #cbd5e1;
            border-radius:7px;
            padding:3px 22px 3px 24px;
            cursor:pointer;
            line-height:1.4;
            transition:all .15s ease;
            appearance:none;
            -webkit-appearance:none;
            background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='10' fill='%2364748b' viewBox='0 0 16 16'%3E%3Cpath d='M7.247 11.14 2.451 5.658C1.885 5.013 2.345 4 3.204 4h9.592a1 1 0 0 1 .753 1.659l-4.796 5.48a1 1 0 0 1-1.506 0z'/%3E%3C/svg%3E");
            background-repeat:no-repeat;
            background-position:right 6px center;
        }
        .course-option-select:focus {
            outline:none;
            border-color:#0284c7;
            box-shadow:0 0 0 2px rgba(2,132,199,.15);
        }
        .btn-edit-num {
            width:22px;
            height:22px;
            border-radius:6px;
            background:rgba(2,132,199,.08);
            color:#0284c7;
            border:none;
            cursor:pointer;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            font-size:.64rem;
            transition:all .15s;
            padding:0;
            flex-shrink:0;
        }
        .btn-edit-num:hover {
            background:#0284c7;
            color:#fff;
            transform:scale(1.05);
        }
        .badge-cert-mini {
            width:18px;
            height:18px;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            font-size:.72rem;
            flex-shrink:0;
        }
        .badge-cert-mini.ok { color:#059669; }
        .badge-cert-mini.pending { color:#94a3b8; }
        .course-num-stack {
            display:flex;
            flex-direction:column;
            gap:3px;
            margin-top:5px;
            transition:opacity .2s ease;
        }
        .course-num-stack.fade-pulse {
            animation:fadeInQuick .25s ease-out;
        }
        @keyframes fadeInQuick {
            from { opacity:.4; transform:translateY(-2px); }
            to   { opacity:1; transform:translateY(0); }
        }
        .course-id-line {
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:8px;
            background:#ffffff;
            border:1px solid #e2e8f0;
            border-radius:6px;
            padding:2px 7px;
            box-shadow:0 1px 2px rgba(0,0,0,.02);
            font-size:.73rem;
        }
        .course-id-label {
            font-size:.62rem;
            font-weight:800;
            color:#475569;
            letter-spacing:.04em;
            text-transform:uppercase;
            flex-shrink:0;
            display:inline-flex;
            align-items:center;
            gap:4px;
        }
        .course-id-val {
            font-weight:700;
            color:#0f172a;
            font-size:.74rem;
            text-align:right;
            word-break:break-all;
        }
        .course-id-val.font-mono {
            font-family:ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size:.73rem;
        }
        .course-id-val.unassigned {
            color:#94a3b8;
            font-style:italic;
            font-weight:500;
        }
        .multi-count-pill {
            font-size:.62rem;
            font-weight:700;
            color:#0284c7;
            background:#e0f2fe;
            border-radius:999px;
            padding:1px 6px;
            letter-spacing:.02em;
        }
        .btn-more-courses {
            border:1px dashed #cbd5e1;
            background:#fff;
            color:#0284c7;
            font-size:.68rem;
            font-weight:700;
            border-radius:6px;
            padding:2px 7px;
            cursor:pointer;
            transition:all .15s;
        }
        .btn-more-courses:hover {
            background:#e0f2fe;
            border-color:#0284c7;
        }
        .btn-manage-all-num {
            border:none;
            background:transparent;
            color:#002d54;
            font-size:.68rem;
            font-weight:700;
            cursor:pointer;
            padding:2px 4px;
            text-decoration:underline;
            text-underline-offset:2px;
            transition:color .15s;
        }
        .btn-manage-all-num:hover {
            color:#0284c7;
        }
        /* Enhanced Course Portal Card */
        #coursePortal {
            min-width: min(320px, calc(100vw - 24px));
            max-width: min(360px, calc(100vw - 24px));
        }
        .course-portal-card {
            padding:11px 14px;
            border-bottom:1px solid #f1f5f9;
            transition:background .15s;
        }
        .course-portal-card:last-child {
            border-bottom:0;
        }
        .course-portal-card:hover {
            background:#f8fafc;
        }
        .portal-num-badge {
            font-size:.68rem;
            background:#f1f5f9;
            border:1px solid #e2e8f0;
            border-radius:4px;
            padding:1px 6px;
            color:#334155;
            font-weight:600;
            display:inline-block;
        }
        .portal-action-link {
            font-size:.7rem;
            font-weight:700;
            padding:3px 8px;
            border-radius:6px;
            text-decoration:none;
            display:inline-flex;
            align-items:center;
            gap:4px;
            border:none;
            cursor:pointer;
            transition:all .15s;
        }
        .pal-cert { background:rgba(16,185,129,.12); color:#047857; }
        .pal-cert:hover { background:#10b981; color:#fff; }
        .pal-edit { background:rgba(2,132,199,.1); color:#0284c7; }
        .pal-edit:hover { background:#0284c7; color:#fff; }
        .pal-view { background:rgba(6,182,212,.1); color:#0e7490; }
        .pal-view:hover { background:#06b6d4; color:#fff; }
        .act-menu-btn { width:32px; height:32px; border-radius:8px; border:1px solid #e2e8f0; background:#ffffff; color:#475569; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; font-size:.86rem; transition:all .15s; }
        .act-menu-btn:hover { background:#f1f5f9; border-color:#cbd5e1; color:#0f172a; }
        .mv-booking-card .course-display-card { max-width: 100%; background: #f8fafc; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="overlay" id="overlay"></div>

<div class="main-content" id="mainContent">
    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(adminUrl('students/index.php')) ?>"
         data-reset-url="<?= e(adminUrl('students/index.php')) ?>"
         data-default-status="all"
         data-default-limit="25">

    <?php if ($flashSuccess): ?>
        <div class="alert alert-success flex items-center gap-2 mb-3" style="border-radius:14px;border:1px solid #bbf7d0;background:#f0fdf4;color:#166534;font-weight:600;padding:12px 16px;">
            <i class="fas fa-check-circle"></i> <?= $flashSuccess ?>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert flex items-center gap-2 mb-3" style="border-radius:14px;border:1px solid #fecaca;background:#fef2f2;color:#991b1b;font-weight:600;padding:12px 16px;">
            <i class="fas fa-exclamation-circle"></i> <?= $flashError ?>
        </div>
    <?php endif; ?>

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Institute Scope</label>
                <select id="mvFilterScope">
                    <option value="all"' . ($instScope === 'all' ? ' selected' : '') . '>All Institutes</option>
                    <option value="acetech"' . ($instScope === 'acetech' ? ' selected' : '') . '>ACETECH Only</option>
                    <option value="external_partners"' . ($instScope === 'external_partners' ? ' selected' : '') . '>Partner Institutes</option>
                </select>
            </div>
            <div class="mv-filter-field">
                <label>Training Status</label>
                <select id="mvFilterTraining">
                    <option value="all"' . ($trainingStatus === 'all' ? ' selected' : '') . '>All Training</option>
                    <option value="active"' . ($trainingStatus === 'active' ? ' selected' : '') . '>Active</option>
                    <option value="completed"' . ($trainingStatus === 'completed' ? ' selected' : '') . '>Completed</option>
                    <option value="certified"' . ($trainingStatus === 'certified' ? ' selected' : '') . '>Certified</option>
                </select>
            </div>
            <div class="mv-filter-field">
                <label>Cert Status</label>
                <select id="mvFilterStatus">
                    <option value="all"' . ($status === 'all' ? ' selected' : '') . '>All Status</option>
                    <option value="Certified"' . ($status === 'Certified' ? ' selected' : '') . '>Certified</option>
                    <option value="Partially Certified"' . ($status === 'Partially Certified' ? ' selected' : '') . '>Partially Certified</option>
                    <option value="Not Certified"' . ($status === 'Not Certified' ? ' selected' : '') . '>Not Certified</option>
                </select>
            </div>
            <div class="mv-filter-field">
                <label>Reg Source</label>
                <select id="mvFilterRegSource">
                    <option value="all"' . ($regSource === 'all' ? ' selected' : '') . '>All Sources</option>
                    <option value="self"' . ($regSource === 'self' ? ' selected' : '') . '>Self Registration</option>
                    <option value="institute"' . ($regSource === 'institute' ? ' selected' : '') . '>Institute Registration</option>
                    <option value="acetech"' . ($regSource === 'acetech' ? ' selected' : '') . '>ACETECH Transfer</option>
                    <option value="legacy"' . ($regSource === 'legacy' ? ' selected' : '') . '>Other / Legacy</option>
                </select>
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => 'All Students',
        'back_url'            => adminUrl('index.php'),
        'action_html'         => '<a href="add.php" class="mv-add-btn" title="Add Student"><i class="fa-solid fa-plus"></i><span>Add</span></a>',
        'form_action'         => 'index.php',
        'search'              => $search,
        'search_placeholder'  => 'Search ID, Reg No, name, email…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $stuMvPills,
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'All Students',
        'description' => 'Manage registered learners, course identifiers, training status, and certification records.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Student Management'],
            ['label' => 'All Students'],
        ],
        'actions'     => '<a href="add.php" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i><span>Add Student</span></a>',
    ]) ?>

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($stuKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar + Collapsible Secondary Advanced Filters -->
    <form method="GET" action="index.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search" style="min-width:200px;">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= htmlspecialchars($search) ?>" placeholder="Search ID, name, email, mobile…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="training_status" class="fbc-select" data-mobile-sync="mvFilterTraining" title="Training Status">
            <option value="all" <?= $trainingStatus === 'all' ? 'selected' : '' ?>>All Training</option>
            <option value="active" <?= $trainingStatus === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="completed" <?= $trainingStatus === 'completed' ? 'selected' : '' ?>>Completed</option>
            <option value="certified" <?= $trainingStatus === 'certified' ? 'selected' : '' ?>>Certified</option>
        </select>

        <select name="status" class="fbc-select" data-mobile-sync="mvFilterStatus" title="Certification Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Status</option>
            <option value="Certified" <?= $status === 'Certified' ? 'selected' : '' ?>>Certified</option>
            <option value="Partially Certified" <?= $status === 'Partially Certified' ? 'selected' : '' ?>>Partial</option>
            <option value="Not Certified" <?= $status === 'Not Certified' ? 'selected' : '' ?>>Not Certified</option>
        </select>

        <select name="limit" class="fbc-select fbc-select--limit" data-default="25" title="Records per page">
            <?= renderListingPerPageOptions($limit, [10, 15, 20, 25, 50, 100]) ?>
        </select>

        <div class="fbc-actions">
            <button type="button" class="fbc-btn fbc-adv-toggle" id="advFilterToggleBtn" aria-expanded="false" aria-controls="advFilterPanel" title="More Filters">
                <i class="fa-solid fa-sliders"></i> <span>Filters</span>
            </button>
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

        <div class="fbc-adv-panel" id="advFilterPanel">
            <select name="institute_scope" class="fbc-select" data-mobile-sync="mvFilterScope" title="Institute Scope">
                <option value="all" <?= $instScope === 'all' ? 'selected' : '' ?>>All Institutes</option>
                <option value="acetech" <?= $instScope === 'acetech' ? 'selected' : '' ?>>ACETECH Only</option>
                <option value="external_partners" <?= $instScope === 'external_partners' ? 'selected' : '' ?>>Partner Institutes</option>
            </select>

            <select name="centre_id" class="fbc-select" title="Individual Institute">
                <option value="0">Any Institute</option>
                <?php foreach ($centresList as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>" <?= $centreId === (int)$cl['id'] ? 'selected' : '' ?>><?= htmlspecialchars($cl['centre_name'] . ' (' . ($cl['centre_code'] ?? '') . ')') ?></option>
                <?php endforeach; ?>
            </select>

            <input type="text" name="centre_code" value="<?= htmlspecialchars($centreCode) ?>" class="fbc-text-input font-mono" placeholder="Centre Code">

            <select name="registration_source" class="fbc-select" data-mobile-sync="mvFilterRegSource" title="Registration Source">
                <option value="all" <?= $regSource === 'all' ? 'selected' : '' ?>>All Sources</option>
                <option value="self" <?= $regSource === 'self' ? 'selected' : '' ?>>Self Registration</option>
                <option value="institute" <?= $regSource === 'institute' ? 'selected' : '' ?>>Institute Registration</option>
                <option value="acetech" <?= $regSource === 'acetech' ? 'selected' : '' ?>>ACETECH Transfer</option>
                <option value="legacy" <?= $regSource === 'legacy' ? 'selected' : '' ?>>Other / Legacy</option>
            </select>

            <select name="course_id" class="fbc-select" title="Course">
                <option value="0">All Courses</option>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $courseId === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                <?php endforeach; ?>
            </select>

            <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>" class="fbc-date" title="From Date">
            <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>" class="fbc-date" title="To Date">
        </div>
    </form>

    <!-- Listing Section (Desktop Modern Table + Mobile Record Cards) -->
    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader('Registered Students', (int)$list['total'], 'totalRecordsPill') ?>

        <?php if (empty($list['rows'])): ?>
            <?= renderListingEmptyState(
                'No students found',
                $activeFilterCount > 0
                    ? 'No student records match your current search or filter criteria.'
                    : 'No students have been registered yet.',
                $activeFilterCount > 0
                    ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>'
                    : '<a href="add.php" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Add Student</a>',
                'fas fa-user-graduate'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <th>Student</th>
                            <th class="col-priority-2">Institute</th>
                            <th class="col-priority-2">Course</th>
                            <th class="col-priority-3">Registered</th>
                            <th>Status</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($list['rows'] as $idx => $row):
                        $srNo      = (($page - 1) * $limit) + $idx + 1;
                        $stu       = $row;
                        $sid       = (int)$stu['id'];
                        $stuStatus = $stu['status'] ?? 'Not Certified';
                        $isCert    = $stuStatus === 'Certified';
                        $isPartial = $stuStatus === 'Partially Certified';
                        $photo     = !empty($stu['profile_photo']) ? resolveUploadUrl('students', (string)$stu['profile_photo']) : '';
                        $initials  = strtoupper(mb_substr($stu['full_name'] ?? 'S', 0, 1));
                        $certData  = $studentCertData[$sid] ?? [];
                        $pillCls   = $isCert ? 'is-active' : ($isPartial ? 'is-warning' : 'is-muted');
                        $statusIcon = $isCert ? 'fas fa-certificate' : ($isPartial ? 'fas fa-adjust' : 'fas fa-clock');
                        $escapedStuName = htmlspecialchars(addslashes($stu['full_name'] ?? ''), ENT_QUOTES);

                        $canCertify    = userCanAccess('students_certify') && !empty($certData);
                        $certify1      = $canCertify && count($certData) === 1 && !$certData[0]['is_certified'];
                        $certifyMulti  = $canCertify && count($certData) > 1;
                        $certifiedList = array_values(array_filter($certData, fn($c) => !empty($c['is_certified']) && !empty($c['certificate_id'])));
                        $actionsJson   = htmlspecialchars(json_encode([
                            'sid'          => $sid,
                            'viewUrl'      => 'view.php?id=' . $sid,
                            'editUrl'      => 'edit.php?id=' . $sid,
                            'name'         => $stu['full_name'] ?? '',
                            'reg'          => $stu['registration_no'] ?? '',
                            'enr'          => $stu['enrollment_no'] ?? '',
                            'courses'      => array_map(fn($c) => [
                                'course_id'      => (int)$c['course_id'],
                                'course_name'    => $c['course_name'],
                                'registration_no'=> $c['registration_no'] ?: ($stu['registration_no'] ?? ''),
                                'enrollment_no'  => $c['enrollment_no'] ?: ($stu['enrollment_no'] ?? ''),
                                'is_certified'   => (bool)$c['is_certified'],
                                'certificate_id' => $c['certificate_id'] ?? '',
                            ], $certData),
                            'canDelete'    => $canDeleteStudents,
                            'showVCert'    => $isCert || $isPartial || !empty($certifiedList),
                            'certList'     => array_map(fn($c) => [
                                'course_id'      => (int)$c['course_id'],
                                'course_name'    => $c['course_name'],
                                'certificate_id' => $c['certificate_id'],
                                'certUrl'        => appUrl('verify-certificate.php?id=' . urlencode($c['certificate_id'])),
                            ], $certifiedList),
                            'certify1'     => $certify1,
                            'certify1CId'  => $certify1 ? (int)$certData[0]['course_id'] : 0,
                            'certify1Name' => $certify1 ? ($certData[0]['course_name'] ?? '') : '',
                            'certify1Reg'  => $certify1 ? ($certData[0]['registration_no'] ?: ($stu['registration_no'] ?? '')) : '',
                            'certify1Enr'  => $certify1 ? ($certData[0]['enrollment_no'] ?: ($stu['enrollment_no'] ?? '')) : '',
                            'certifyMulti' => $certifyMulti,
                        ]), ENT_QUOTES);
                    ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                            <td title="<?= htmlspecialchars(($stu['full_name'] ?? 'N/A') . (!empty($stu['student_id']) ? ' (' . $stu['student_id'] . ')' : '') . (!empty($stu['email']) ? ' | ' . $stu['email'] : '') . (!empty($stu['mobile']) ? ' | ' . $stu['mobile'] : '')) ?>">
                                <span class="font-semibold text-[#082038]"><?= htmlspecialchars($stu['full_name'] ?? 'N/A') ?></span>
                            </td>
                            <td class="col-priority-2" title="<?= htmlspecialchars((string)($stu['institute_label'] ?? 'ACESD / Direct') . (!empty($stu['centre_codes']) ? ' (' . implode(', ', (array)$stu['centre_codes']) . ')' : '')) ?>"><?= htmlspecialchars((string)($stu['institute_label'] ?? 'ACESD / Direct')) ?></td>
                            <td class="col-priority-2" id="stu-courses-cell-<?= $sid ?>">
                                <?php if (empty($certData)): ?>
                                    <span class="text-xs text-slate-400">—</span>
                                <?php elseif (count($certData) === 1):
                                    $c = $certData[0];
                                    $cReg = $c['registration_no'] ?: ($stu['registration_no'] ?? '');
                                    $cEnr = $c['enrollment_no'] ?: ($stu['enrollment_no'] ?? '');
                                ?>
                                    <span class="cell-ellipsis text-slate-700" title="<?= htmlspecialchars($c['course_name'] . ($cReg ? ' | Reg: ' . $cReg : '') . ($cEnr ? ' | Enroll: ' . $cEnr : '')) ?>"><?= htmlspecialchars($c['course_name']) ?></span>
                                <?php else:
                                    $firstCourse = $certData[0];
                                ?>
                                    <a href="view.php?id=<?= $sid ?>" class="course-dropdown-btn" style="text-decoration:none;color:inherit;" title="<?= htmlspecialchars(implode(', ', array_column($certData, 'course_name'))) ?>">
                                        <span class="truncate max-w-[130px]"><?= htmlspecialchars($firstCourse['course_name']) ?></span>
                                        <span class="multi-count-pill">+<?= count($certData) - 1 ?></span>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td class="col-priority-3 text-xs text-slate-600"><?= htmlspecialchars($stu['registration_date'] ?? '—') ?></td>
                            <td title="<?= !empty($stu['training_statuses']) ? htmlspecialchars('Training: ' . implode(', ', array_map('ucfirst', (array)$stu['training_statuses']))) : '' ?>">
                                <span class="cust-toggle-pill <?= $pillCls ?>">
                                    <?= htmlspecialchars($isPartial ? 'Partial' : $stuStatus) ?>
                                </span>
                            </td>
                            <td class="table-col-actions text-right">
                                <?php
                                ob_start();
                                ?>
                                <a href="view.php?id=<?= $sid ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Profile</span></a>
                                <?php if (userCanAccess('students_manage')): ?>
                                    <a href="edit.php?id=<?= $sid ?>" class="action-dropdown-item edit"><i class="fas fa-pen"></i> <span>Edit Student</span></a>
                                <?php endif; ?>
                                <?php if ($certify1): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <button type="button" class="action-dropdown-item success" onclick="openCertifyModal(<?= $sid ?>, <?= (int)$certData[0]['course_id'] ?>, '<?= $escapedStuName ?>', '<?= htmlspecialchars(addslashes($certData[0]['course_name'] ?? ''), ENT_QUOTES) ?>', '<?= htmlspecialchars(addslashes($certData[0]['registration_no'] ?: ($stu['registration_no'] ?? '')), ENT_QUOTES) ?>', '<?= htmlspecialchars(addslashes($certData[0]['enrollment_no'] ?: ($stu['enrollment_no'] ?? '')), ENT_QUOTES) ?>')">
                                        <i class="fas fa-certificate"></i> <span>Certify Course</span>
                                    </button>
                                <?php elseif ($certifyMulti && !empty($certData)):
                                    $pendingCourses = array_values(array_filter($certData, fn($pc) => empty($pc['is_certified'])));
                                    if (!empty($pendingCourses)):
                                ?>
                                    <div class="action-dropdown-divider"></div>
                                    <?php foreach ($pendingCourses as $pc): ?>
                                        <button type="button" class="action-dropdown-item success" onclick="openCertifyModal(<?= $sid ?>, <?= (int)$pc['course_id'] ?>, '<?= $escapedStuName ?>', '<?= htmlspecialchars(addslashes($pc['course_name'] ?? ''), ENT_QUOTES) ?>', '<?= htmlspecialchars(addslashes($pc['registration_no'] ?: ($stu['registration_no'] ?? '')), ENT_QUOTES) ?>', '<?= htmlspecialchars(addslashes($pc['enrollment_no'] ?: ($stu['enrollment_no'] ?? '')), ENT_QUOTES) ?>')">
                                            <i class="fas fa-certificate"></i> <span>Certify: <?= htmlspecialchars($pc['course_name']) ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                <?php endif; endif; ?>
                                <?php if ($isCert || $isPartial || !empty($certifiedList)): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <?php if (!empty($certifiedList)): ?>
                                        <?php foreach ($certifiedList as $cl): ?>
                                            <a href="<?= e(appUrl('verify-certificate.php?id=' . urlencode((string)$cl['certificate_id']))) ?>" target="_blank" class="action-dropdown-item success">
                                                <i class="fas fa-shield-check"></i> <span><?= count($certifiedList) > 1 ? 'Verify: ' . htmlspecialchars($cl['course_name']) : 'Verify Certificate' ?></span>
                                            </a>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($canDeleteStudents): ?>
                                    <div class="action-dropdown-divider"></div>
                                    <button type="button" class="action-dropdown-item danger" data-acesd-delete="1" data-entity="students" data-id="<?= $sid ?>" data-label="<?= e((string)($stu['full_name'] ?? 'Student')) ?>"><i class="fas fa-trash"></i> <span>Delete Student</span></button>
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
                <?php foreach ($list['rows'] as $idx => $row):
                    $srNo      = (($page - 1) * $limit) + $idx + 1;
                    $stu       = $row;
                    $sid       = (int)$stu['id'];
                    $stuStatus = $stu['status'] ?? 'Not Certified';
                    $isCert    = $stuStatus === 'Certified';
                    $isPartial = $stuStatus === 'Partially Certified';
                    $photo     = !empty($stu['profile_photo']) ? resolveUploadUrl('students', (string)$stu['profile_photo']) : '';
                    $initials  = strtoupper(mb_substr($stu['full_name'] ?? 'S', 0, 1));
                    $certData  = $studentCertData[$sid] ?? [];
                    $pillCls   = $isCert ? 'is-active' : ($isPartial ? 'is-warning' : 'is-muted');
                    $statusIcon = $isCert ? 'fas fa-certificate' : ($isPartial ? 'fas fa-adjust' : 'fas fa-clock');
                    $escapedStuName = htmlspecialchars(addslashes($stu['full_name'] ?? ''), ENT_QUOTES);

                    $canCertify    = userCanAccess('students_certify') && !empty($certData);
                    $certify1      = $canCertify && count($certData) === 1 && !$certData[0]['is_certified'];
                    $certifyMulti  = $canCertify && count($certData) > 1;
                    $certifiedList = array_values(array_filter($certData, fn($c) => !empty($c['is_certified']) && !empty($c['certificate_id'])));
                    $actionsJson   = htmlspecialchars(json_encode([
                        'sid'          => $sid,
                        'viewUrl'      => 'view.php?id=' . $sid,
                        'editUrl'      => 'edit.php?id=' . $sid,
                        'name'         => $stu['full_name'] ?? '',
                        'reg'          => $stu['registration_no'] ?? '',
                        'enr'          => $stu['enrollment_no'] ?? '',
                        'courses'      => array_map(fn($c) => [
                            'course_id'      => (int)$c['course_id'],
                            'course_name'    => $c['course_name'],
                            'registration_no'=> $c['registration_no'] ?: ($stu['registration_no'] ?? ''),
                            'enrollment_no'  => $c['enrollment_no'] ?: ($stu['enrollment_no'] ?? ''),
                            'is_certified'   => (bool)$c['is_certified'],
                            'certificate_id' => $c['certificate_id'] ?? '',
                        ], $certData),
                        'canDelete'    => $canDeleteStudents,
                        'showVCert'    => $isCert || $isPartial || !empty($certifiedList),
                        'certList'     => array_map(fn($c) => [
                            'course_id'      => (int)$c['course_id'],
                            'course_name'    => $c['course_name'],
                            'certificate_id' => $c['certificate_id'],
                            'certUrl'        => appUrl('verify-certificate.php?id=' . urlencode($c['certificate_id'])),
                        ], $certifiedList),
                        'certify1'     => $certify1,
                        'certify1CId'  => $certify1 ? (int)$certData[0]['course_id'] : 0,
                        'certify1Name' => $certify1 ? ($certData[0]['course_name'] ?? '') : '',
                        'certify1Reg'  => $certify1 ? ($certData[0]['registration_no'] ?: ($stu['registration_no'] ?? '')) : '',
                        'certify1Enr'  => $certify1 ? ($certData[0]['enrollment_no'] ?: ($stu['enrollment_no'] ?? '')) : '',
                        'certifyMulti' => $certifyMulti,
                    ]), ENT_QUOTES);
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
                                        <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                        <div class="mv-card-title truncate"><?= htmlspecialchars($stu['full_name'] ?? 'N/A') ?></div>
                                    </div>
                                    <div class="mv-card-sub truncate"><?= htmlspecialchars($stu['email'] ?: ($stu['mobile'] ?? '—')) ?></div>
                                </div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>">
                                <i class="<?= $statusIcon ?>"></i> <?= htmlspecialchars($stuStatus) ?>
                            </span>
                        </div>

                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Institute</span>
                                <span class="mv-meta-val truncate"><?= htmlspecialchars((string)($stu['institute_label'] ?? 'ACESD / Direct')) ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Contact</span>
                                <span class="mv-meta-val"><?= htmlspecialchars($stu['mobile'] ?? 'N/A') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Registered</span>
                                <span class="mv-meta-val"><?= htmlspecialchars($stu['registration_date'] ?? 'N/A') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Source</span>
                                <span class="mv-meta-val"><?= htmlspecialchars(!empty($stu['registration_sources']) ? implode(', ', array_map('ucfirst', (array)$stu['registration_sources'])) : 'Direct') ?></span>
                            </div>
                        </div>

                        <div id="stu-courses-cell-mob-<?= $sid ?>" class="mt-2">
                            <?php if (empty($certData)): ?>
                                <div class="text-xs text-slate-500 italic">No course enrolled</div>
                            <?php elseif (count($certData) === 1):
                                $c = $certData[0];
                                $cReg = $c['registration_no'] ?: ($stu['registration_no'] ?? '');
                                $cEnr = $c['enrollment_no'] ?: ($stu['enrollment_no'] ?? '');
                            ?>
                                <div class="course-display-card">
                                    <div class="flex items-center justify-between gap-1 mb-1">
                                        <span class="course-pill-name truncate"><i class="fas fa-graduation-cap mr-1" style="color:#0284c7;"></i><?= htmlspecialchars($c['course_name']) ?></span>
                                        <div class="flex items-center gap-1">
                                            <span class="badge-cert-mini <?= $c['is_certified'] ? 'ok' : 'pending' ?>"><i class="fas <?= $c['is_certified'] ? 'fa-check-circle' : 'fa-clock' ?>"></i></span>
                                        </div>
                                    </div>
                                    <div class="course-num-stack">
                                        <div class="course-id-line">
                                            <span class="course-id-label">Reg No:</span>
                                            <span class="course-id-val <?= empty($cReg) ? 'unassigned' : '' ?>"><?= htmlspecialchars($cReg ?: 'Not set') ?></span>
                                        </div>
                                        <div class="course-id-line">
                                            <span class="course-id-label">Enroll No:</span>
                                            <span class="course-id-val font-mono <?= empty($cEnr) ? 'unassigned' : '' ?>" title="Assigned when certificate is generated"><?= htmlspecialchars($cEnr ?: 'Not Assigned') ?></span>
                                        </div>
                                    </div>
                                </div>
                            <?php else:
                                $firstCourse = $certData[0];
                                $fReg = $firstCourse['registration_no'] ?: ($stu['registration_no'] ?? '');
                                $fEnr = $firstCourse['enrollment_no'] ?: ($stu['enrollment_no'] ?? '');
                            ?>
                                <div class="course-display-card">
                                    <div class="flex items-center justify-between gap-1 mb-1">
                                        <div class="course-select-wrap flex-1">
                                            <i class="fas fa-graduation-cap select-icon"></i>
                                            <select class="course-option-select" id="course-select-mob-<?= $sid ?>" onchange="onCourseSelectChange(this, <?= $sid ?>, '<?= $escapedStuName ?>', 'mob')">
                                                <?php foreach ($certData as $idx => $c):
                                                    $cReg = $c['registration_no'] ?: ($stu['registration_no'] ?? '');
                                                    $cEnr = $c['enrollment_no'] ?: ($stu['enrollment_no'] ?? '');
                                                ?>
                                                    <option value="<?= (int)$c['course_id'] ?>"
                                                        data-name="<?= htmlspecialchars($c['course_name']) ?>"
                                                        data-reg="<?= htmlspecialchars($cReg) ?>"
                                                        data-enr="<?= htmlspecialchars($cEnr) ?>"
                                                        data-cert="<?= $c['is_certified'] ? '1' : '0' ?>"
                                                        <?= $idx === 0 ? 'selected' : '' ?>>
                                                        <?= ($idx + 1) . '. ' . htmlspecialchars($c['course_name']) . ($c['is_certified'] ? ' ✓' : '') ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <span class="multi-count-pill"><?= count($certData) ?></span>
                                    </div>
                                    <div class="course-num-stack" id="course-num-stack-mob-<?= $sid ?>">
                                        <div class="course-id-line">
                                            <span class="course-id-label">Reg No:</span>
                                            <span class="course-id-val <?= empty($fReg) ? 'unassigned' : '' ?>" id="active-reg-mob-<?= $sid ?>"><?= htmlspecialchars($fReg ?: 'Not Assigned') ?></span>
                                        </div>
                                        <div class="course-id-line">
                                            <span class="course-id-label">Enroll No:</span>
                                            <span class="course-id-val font-mono <?= empty($fEnr) ? 'unassigned' : '' ?>" id="active-enr-mob-<?= $sid ?>" title="Assigned when certificate is generated"><?= htmlspecialchars($fEnr ?: 'Not Assigned') ?></span>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="mv-card-actions justify-end">
                            <?php ob_start(); ?>
                            <a href="view.php?id=<?= $sid ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Profile</span></a>
                            <?php if (userCanAccess('students_manage')): ?>
                                <a href="edit.php?id=<?= $sid ?>" class="action-dropdown-item edit"><i class="fas fa-pen"></i> <span>Edit Student</span></a>
                            <?php endif; ?>
                            <?php if ($certify1): ?>
                                <div class="action-dropdown-divider"></div>
                                <button type="button" class="action-dropdown-item success" onclick="openCertifyModal(<?= $sid ?>, <?= (int)$certData[0]['course_id'] ?>, '<?= $escapedStuName ?>', '<?= htmlspecialchars(addslashes($certData[0]['course_name'] ?? ''), ENT_QUOTES) ?>', '<?= htmlspecialchars(addslashes($certData[0]['registration_no'] ?: ($stu['registration_no'] ?? '')), ENT_QUOTES) ?>', '<?= htmlspecialchars(addslashes($certData[0]['enrollment_no'] ?: ($stu['enrollment_no'] ?? '')), ENT_QUOTES) ?>')">
                                    <i class="fas fa-certificate"></i> <span>Certify Course</span>
                                </button>
                            <?php elseif ($certifyMulti && !empty($certData)):
                                $pendingCourses = array_values(array_filter($certData, fn($pc) => empty($pc['is_certified'])));
                                if (!empty($pendingCourses)):
                            ?>
                                <div class="action-dropdown-divider"></div>
                                <?php foreach ($pendingCourses as $pc): ?>
                                    <button type="button" class="action-dropdown-item success" onclick="openCertifyModal(<?= $sid ?>, <?= (int)$pc['course_id'] ?>, '<?= $escapedStuName ?>', '<?= htmlspecialchars(addslashes($pc['course_name'] ?? ''), ENT_QUOTES) ?>', '<?= htmlspecialchars(addslashes($pc['registration_no'] ?: ($stu['registration_no'] ?? '')), ENT_QUOTES) ?>', '<?= htmlspecialchars(addslashes($pc['enrollment_no'] ?: ($stu['enrollment_no'] ?? '')), ENT_QUOTES) ?>')">
                                        <i class="fas fa-certificate"></i> <span>Certify: <?= htmlspecialchars($pc['course_name']) ?></span>
                                    </button>
                                <?php endforeach; ?>
                            <?php endif; endif; ?>
                            <?php if ($isCert || $isPartial || !empty($certifiedList)): ?>
                                <div class="action-dropdown-divider"></div>
                                <?php if (!empty($certifiedList)): ?>
                                    <?php foreach ($certifiedList as $cl): ?>
                                        <a href="<?= e(appUrl('verify-certificate.php?id=' . urlencode((string)$cl['certificate_id']))) ?>" target="_blank" class="action-dropdown-item success">
                                            <i class="fas fa-shield-check"></i> <span><?= count($certifiedList) > 1 ? 'Verify: ' . htmlspecialchars($cl['course_name']) : 'Verify Certificate' ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($canDeleteStudents): ?>
                                <div class="action-dropdown-divider"></div>
                                <button type="button" class="action-dropdown-item danger" data-acesd-delete="1" data-entity="students" data-id="<?= $sid ?>" data-label="<?= e((string)($stu['full_name'] ?? 'Student')) ?>"><i class="fas fa-trash"></i> <span>Delete Student</span></button>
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
    <?= renderListingPagination('index.php', $stuQueryParams, $page, $totalPages, (int)$list['total'], $limit, 'listingPaginationWrapper', 'student(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
<!-- Manage Course Numbers Modal -->
<div id="courseNumbersModal" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.45);backdrop-filter:blur(4px);align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:24px;padding:2rem;max-width:540px;width:92%;box-shadow:0 24px 60px rgba(0,0,0,.2);max-height:90vh;overflow-y:auto;">
        <div class="flex justify-between items-center mb-3">
            <div>
                <div style="font-size:.68rem;letter-spacing:.08em;text-transform:uppercase;font-weight:800;color:#0284c7;">Course Identifiers</div>
                <h5 class="font-bold mb-0 mt-1" id="cnm-title">Manage Course Numbers</h5>
                <div class="text-xs text-slate-500" id="cnm-subtitle">Student Name</div>
            </div>
            <button type="button" onclick="closeCourseNumbersModal()" style="border:none;background:#f1f5f9;width:32px;height:32px;border-radius:50%;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;color:#64748b;">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div id="cnm-alert" style="display:none;padding:10px 14px;border-radius:10px;font-size:.82rem;font-weight:600;margin-bottom:12px;"></div>

        <div id="cnm-course-list">
            <!-- Dynamic course list -->
        </div>

        <div class="flex justify-end gap-2 mt-3 pt-3" style="border-top:1px solid #f1f5f9;">
            <button type="button" onclick="closeCourseNumbersModal()" style="padding:9px 20px;border-radius:10px;background:#f3f4f6;border:none;font-weight:600;cursor:pointer;font-size:.85rem;">Done</button>
        </div>
    </div>
</div>

<!-- Certify Modal -->
<div id="certifyModal" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.45);backdrop-filter:blur(4px);align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:24px;padding:2rem;max-width:460px;width:92%;box-shadow:0 24px 60px rgba(0,0,0,.2);max-height:90vh;overflow-y:auto;">
        <div style="text-align:center;margin-bottom:1.2rem;">
            <div style="width:56px;height:56px;background:rgba(16,185,129,.12);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 12px;">
                <i class="fas fa-certificate" style="font-size:1.4rem;color:#047857;"></i>
            </div>
            <h5 class="font-bold mb-1">Certify Course</h5>
            <p class="text-slate-500 text-xs mb-0">A new certificate will be generated for this course.</p>
        </div>
        <div style="background:#f8fafc;border-radius:12px;padding:1rem;margin-bottom:1.2rem;">
            <div class="flex justify-between py-1" style="border-bottom:1px solid #f1f5f9;">
                <span class="text-xs text-slate-500 font-bold">Student</span>
                <span class="text-xs font-bold" id="cm-student"></span>
            </div>
            <div class="flex justify-between py-1">
                <span class="text-xs text-slate-500 font-bold">Course</span>
                <span class="text-xs font-bold" id="cm-course" style="color:#5b21b6;"></span>
            </div>
        </div>
        <form method="POST" action="<?= e(adminUrl('certificates/certify.php')) ?>" id="certifyForm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="student_id" id="cm-student-id">
            <input type="hidden" name="course_id"  id="cm-course-id">
            <div class="mb-3">
                <label style="display:block;font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:#002d54;margin-bottom:6px;">Registration No. <span style="color:#ef4444;">*</span></label>
                <input type="text" name="registration_no" id="cm-reg-no" required placeholder="e.g. E-3864" style="width:100%;border:1px solid #e5e7eb;border-radius:10px;padding:9px 12px;font-size:.88rem;box-sizing:border-box;">
            </div>
            <div class="mb-3">
                <label style="display:block;font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:#002d54;margin-bottom:6px;">Enrollment No. <span style="color:#ef4444;">*</span></label>
                <input type="text" name="enrollment_no" id="cm-enroll-no" required placeholder="e.g. ACE/2026/PY/61" style="width:100%;border:1px solid #e5e7eb;border-radius:10px;padding:9px 12px;font-size:.88rem;box-sizing:border-box;">
            </div>
            <div class="mb-3">
                <label style="display:block;font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:#002d54;margin-bottom:6px;">Grade (Optional)</label>
                <select name="grade" class="grade-select">
                    <option value="">&#8212; No Grade &#8212;</option>
                    <option value="A+">A+ (Distinction)</option>
                    <option value="A">A (Excellent)</option>
                    <option value="B+">B+ (Very Good)</option>
                    <option value="B">B (Good)</option>
                    <option value="C+">C+ (Above Average)</option>
                    <option value="C">C (Average)</option>
                    <option value="Pass">Pass</option>
                </select>
            </div>
            <div class="flex gap-2 justify-center">
                <button type="button" onclick="closeCertifyModal()" style="padding:10px 20px;border-radius:10px;background:#f3f4f6;border:none;font-weight:600;cursor:pointer;">Cancel</button>
                <button type="submit" name="confirm_certify" value="1" style="padding:10px 20px;border-radius:10px;background:linear-gradient(135deg,#10b981,#059669);border:none;color:#fff;font-weight:700;cursor:pointer;">
                    <i class="fas fa-certificate mr-1"></i> Generate Certificate
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Modal -->
<div id="deleteModal" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.45);backdrop-filter:blur(4px);align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:24px;padding:2rem;max-width:420px;width:90%;box-shadow:0 24px 60px rgba(0,0,0,.2);">
        <div style="text-align:center;margin-bottom:1.2rem;">
            <div style="width:56px;height:56px;background:#fee2e2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 12px;">
                <i class="fas fa-trash" style="font-size:1.4rem;color:#b91c1c;"></i>
            </div>
            <h5 class="font-bold mb-1">Confirm Delete Student</h5>
            <p class="text-slate-500 text-xs mb-1">Are you sure you want to delete <strong id="deleteName"></strong>?</p>
            <p class="text-[11px] font-mono text-slate-600 mb-0" id="deleteStuIdentWrap" style="display:none;">Identifier: <strong id="deleteStuIdent"></strong></p>
            <p class="text-rose-700 text-[11px] mt-1 mb-0">This permanently removes the eligible student record. Certified, payment-linked, and ACETECH records are blocked on the server.</p>
        </div>
        <form method="POST" action="delete.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="student_id" id="deleteStudentId">
            <div class="mb-3 text-left">
                <label for="deleteReasonInput" class="block text-[11px] font-bold text-slate-700 mb-1">Reason for Deletion (logged)</label>
                <input type="text" id="deleteReasonInput" name="delete_reason" maxlength="250" placeholder="e.g. Duplicate uncertified entry" style="width:100%;border:1px solid #cbd5e1;border-radius:10px;padding:8px 12px;font-size:.82rem;" />
            </div>
            <div class="flex gap-2 justify-center">
                <button type="button" onclick="closeDeleteModal()" style="padding:10px 20px;border-radius:10px;background:#f3f4f6;border:none;font-weight:600;cursor:pointer;">Cancel</button>
                <button type="submit" name="confirm_delete" value="1" style="padding:10px 20px;border-radius:10px;background:#b91c1c;border:none;color:#fff;font-weight:700;cursor:pointer;">
                    <i class="fas fa-trash mr-1"></i> Delete Record
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Course Portal (renders outside table, fixed to viewport) -->
<div id="coursePortal">
    <div class="course-portal-header" id="coursePortalTitle">Enrolled Courses</div>
    <div id="coursePortalItems"></div>
</div>

<!-- Action Portal (renders outside table, fixed to viewport) -->
<div id="actionPortal">
    <div id="actionPortalItems"></div>
</div>

<script>
const _ajaxHandlerUrl = <?= json_encode(adminUrl('ajax/handler.php')) ?>;
const _certViewBaseUrl = <?= json_encode(appUrl('verify-certificate.php')) ?>;
// ── Portal state ──────────────────────────────────────────────
let _courseBtn = null, _actionBtn = null;
const selectedCourse = {};

// ── Position & close portals (shared utility delegation) ──────
function positionPortal(portal, triggerEl) {
    adminPositionPortal(portal, triggerEl);
}

function closeAllPortals() {
    adminCloseAllPortals(['coursePortal', 'actionPortal']);
    _courseBtn = null;
    _actionBtn = null;
}

const _csrfToken = '<?= htmlspecialchars($csrf) ?>';

// ── Course Portal ─────────────────────────────────────────────
function openCoursePortal(btn) {
    const portal = document.getElementById('coursePortal');
    if (_courseBtn === btn && portal.classList.contains('open')) { closeAllPortals(); return; }
    closeAllPortals();
    _courseBtn = btn;

    const sid     = parseInt(btn.dataset.sid, 10);
    const courses = JSON.parse(btn.dataset.courses || '[]');
    const sname   = btn.dataset.sname;

    document.getElementById('coursePortalTitle').innerHTML = `
        <div class="flex items-center justify-between">
            <span class="truncate" style="max-width:240px;">${sname ? sname + ' — Courses' : 'Enrolled Courses'}</span>
        </div>`;

    const items = document.getElementById('coursePortalItems');
    if (!courses || courses.length === 0) {
        items.innerHTML = '<div class="p-3 text-center text-slate-500 text-xs">No courses found.</div>';
    } else {
        items.innerHTML = courses.map(c => `
            <div class="course-portal-card">
                <div class="flex items-center justify-between gap-1 mb-1">
                    <span style="font-weight:800;font-size:.82rem;color:#002d54;">
                        <i class="fas fa-graduation-cap mr-1 text-[#0284c7]"></i> ${c.name}
                    </span>
                    ${ c.cert
                        ? '<span class="cert-dot-ok"><i class="fas fa-check-circle"></i> Certified</span>'
                        : '<span class="cert-dot-no"><i class="far fa-circle"></i> Pending</span>' }
                </div>
                <div class="flex items-center gap-2 mb-2 flex-wrap">
                    <span class="portal-num-badge" title="Course Registration No">
                        <strong>Reg:</strong> ${c.reg ? c.reg : '<span class="text-slate-400">Not set</span>'}
                    </span>
                    <span class="portal-num-badge font-mono" title="Assigned when certificate is generated">
                        <strong>Enr:</strong> ${c.enr ? c.enr : '<span class="text-slate-400">Not Assigned</span>'}
                    </span>
                </div>
                <div class="flex items-center gap-1">
                    ${ !c.cert ? `
                        <button type="button" class="portal-action-link pal-cert" onclick="openCertifyModal(${sid}, ${c.id}, '${esc(sname)}', '${esc(c.name)}', '${esc(c.reg||'')}', '${esc(c.enr||'')}');closeAllPortals();">
                            <i class="fas fa-certificate"></i> Certify
                        </button>` : `
                        <a href="${_certViewBaseUrl}?certificate_id=${encodeURIComponent(c.cert_id)}" target="_blank" class="portal-action-link pal-view">
                            <i class="fas fa-file-certificate"></i> View Cert
                        </a>`
                    }
                </div>
            </div>
        `).join('');
    }

    portal.classList.add('open');
    positionPortal(portal, btn);
}

// ── Action Portal ─────────────────────────────────────────────
function openActionPortal(btn) {
    const portal = document.getElementById('actionPortal');
    if (_actionBtn === btn && portal.classList.contains('open')) { closeAllPortals(); return; }
    closeAllPortals();
    _actionBtn = btn;

    const a = JSON.parse(btn.dataset.actions);

    let html = `
        <a href="${a.viewUrl}" class="ap-item">
            <span class="ap-icon ap-icon-view"><i class="fas fa-eye"></i></span> View Profile
        </a>
        <a href="${a.editUrl}" class="ap-item">
            <span class="ap-icon ap-icon-edit"><i class="fas fa-pen"></i></span> Edit Student
        </a>`;

    // Single-course certify
    if (a.certify1) {
        html += `<div class="ap-divider"></div>
        <button class="ap-item ap-cert" onclick="openCertifyModal(${a.sid},${a.certify1CId},'${esc(a.name)}','${esc(a.certify1Name)}','${esc(a.certify1Reg||a.reg||'')}','${esc(a.certify1Enr||a.enr||'')}');closeAllPortals();">
            <span class="ap-icon ap-icon-cert"><i class="fas fa-certificate"></i></span> Certify Course
        </button>`;
    }

    // Multi-course certify: show direct options for all pending courses
    if (a.certifyMulti && a.courses && a.courses.length > 0) {
        const pendingCourses = a.courses.filter(c => !c.is_certified);
        if (pendingCourses.length > 0) {
            html += `<div class="ap-divider"></div>`;
            pendingCourses.forEach(pc => {
                html += `<button class="ap-item ap-cert" onclick="openCertifyModal(${a.sid},${pc.course_id},'${esc(a.name)}','${esc(pc.course_name)}','${esc(pc.registration_no||a.reg||'')}','${esc(pc.enrollment_no||a.enr||'')}');closeAllPortals();">
                    <span class="ap-icon ap-icon-cert"><i class="fas fa-certificate"></i></span> Certify: ${esc(pc.course_name)}
                </button>`;
            });
        }
    }

    if (a.showVCert && a.certList && a.certList.length > 0) {
        html += `<div class="ap-divider"></div>`;
        if (a.certList.length === 1) {
            html += `<a href="${a.certList[0].certUrl}" target="_blank" class="ap-item ap-vcert">
                <span class="ap-icon ap-icon-vcert"><i class="fas fa-shield-alt"></i></span> Verify Certificate
            </a>`;
        } else {
            a.certList.forEach(c => {
                html += `<a href="${c.certUrl}" target="_blank" class="ap-item ap-vcert">
                    <span class="ap-icon ap-icon-vcert"><i class="fas fa-shield-alt"></i></span> Verify Cert: ${esc(c.course_name)}
                </a>`;
            });
        }
    }

    <?php if ($canDeleteStudents): ?>
    if (a.canDelete) {
        html += `<div class="ap-divider"></div>
        <button class="ap-item ap-del" onclick="deleteStudent(${a.sid},'${esc(a.name)}','${esc(a.stuCode || '')}');closeAllPortals();">
            <span class="ap-icon ap-icon-del"><i class="fas fa-trash"></i></span> Delete Student
        </button>`;
    }
    <?php endif; ?>

    document.getElementById('actionPortalItems').innerHTML = html;
    portal.classList.add('open');
    positionPortal(portal, btn);
}

function esc(s) { return String(s||'').replace(/\\/g,'\\\\').replace(/'/g,"\\'"); }

// ── Course Numbers Modal (Per-Course Identifiers) ─────────────
let _activeModalStudentId = null;

function openStudentCoursesModal(studentId, studentName) {
    _activeModalStudentId = studentId;
    document.getElementById('cnm-title').textContent = 'Manage Course Reg & Enroll No';
    document.getElementById('cnm-subtitle').textContent = studentName || 'Student';
    const alertBox = document.getElementById('cnm-alert');
    alertBox.style.display = 'none';

    const container = document.getElementById('cnm-course-list');
    container.innerHTML = '<div class="p-4 text-center text-slate-500"><i class="fas fa-spinner fa-spin mr-2"></i>Loading courses…</div>';
    document.getElementById('courseNumbersModal').style.display = 'flex';

    // Fetch latest course details via AJAX
    const fd = new FormData();
    fd.append('action', 'get_student_courses');
    fd.append('student_id', studentId);
    fd.append('csrf_token', _csrfToken);

    fetch(_ajaxHandlerUrl, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (!res.success || !res.courses) {
                container.innerHTML = '<div class="alert alert-danger">Unable to load courses.</div>';
                return;
            }
            renderCourseNumbersList(studentId, studentName, res.courses);
        })
        .catch(() => {
            container.innerHTML = '<div class="alert alert-danger">Error connecting to server.</div>';
        });
}

function renderCourseNumbersList(studentId, studentName, courses) {
    const container = document.getElementById('cnm-course-list');
    if (!courses || courses.length === 0) {
        container.innerHTML = '<div class="text-slate-500 text-center p-3">No enrolled courses for this student.</div>';
        return;
    }

    container.innerHTML = courses.map(c => `
        <div class="p-3 mb-3" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;" id="cnm-course-card-${c.course_id}">
            <div class="flex justify-between items-center mb-2">
                <div class="font-bold" style="font-size:.88rem;color:#002d54;">
                    <i class="fas fa-graduation-cap mr-1 text-[#0284c7]"></i> ${c.course_name}
                </div>
                <div class="flex items-center gap-2">
                    ${ c.is_certified
                        ? '<span class="cust-toggle-pill is-active"><i class="fas fa-check-circle"></i> Certified</span>'
                        : '<span class="cust-toggle-pill is-warning"><i class="fas fa-clock"></i> Pending Cert</span>' }
                </div>
            </div>
            <div class="grid grid-cols-12 gap-2 items-end">
                <div class="col-span-12 sm:col-span-5">
                    <label class="text-xs text-slate-500 font-bold block mb-1" style="font-size:.68rem;letter-spacing:.03em;text-transform:uppercase;">Registration No.</label>
                    <input type="text" class="form-control form-control-sm" id="cnm-reg-${c.course_id}" value="${c.registration_no || ''}" placeholder="e.g. E-3864" style="border-radius:8px;font-size:.84rem;border:1px solid #cbd5e1;padding:7px 10px;width:100%;">
                </div>
                <div class="col-span-12 sm:col-span-5">
                    <label class="text-xs text-slate-500 font-bold block mb-1" style="font-size:.68rem;letter-spacing:.03em;text-transform:uppercase;">Enrollment No.</label>
                    <input type="text" class="form-control form-control-sm font-mono" id="cnm-enr-${c.course_id}" value="${c.enrollment_no || ''}" placeholder="e.g. ACE/2026/PY/61" style="border-radius:8px;font-size:.84rem;border:1px solid #cbd5e1;padding:7px 10px;width:100%;">
                </div>
                <div class="col-span-12 sm:col-span-2 grid">
                    <button type="button" class="btn btn-sm" id="cnm-btn-${c.course_id}" onclick="saveSingleCourseNumbers(${studentId}, ${c.course_id}, this)" style="border-radius:8px;padding:7px 10px;font-size:.8rem;font-weight:700;background:linear-gradient(135deg,#002d54,#0284c7);color:#fff;border:none;cursor:pointer;transition:all .2s;">
                        <i class="fas fa-save mr-1"></i> Save
                    </button>
                </div>
            </div>
            ${ !c.is_certified ? `
                <div class="mt-2 pt-2 flex justify-end" style="border-top:1px dashed #e2e8f0;">
                    <button type="button" class="portal-action-link pal-cert" onclick="closeCourseNumbersModal();openCertifyModal(${studentId}, ${c.course_id}, '${esc(studentName)}', '${esc(c.course_name)}', document.getElementById('cnm-reg-${c.course_id}').value, document.getElementById('cnm-enr-${c.course_id}').value)">
                        <i class="fas fa-certificate mr-1"></i> Certify This Course
                    </button>
                </div>` : `
                <div class="mt-2 pt-2 flex justify-between items-center" style="border-top:1px dashed #e2e8f0;">
                    <span class="text-xs text-slate-500" style="font-size:.7rem;">Certificate ID: <strong>${c.certificate_id || 'Valid'}</strong></span>
                    <a href="${_certViewBaseUrl}?certificate_id=${encodeURIComponent(c.certificate_id)}" target="_blank" class="portal-action-link pal-view">
                        <i class="fas fa-file-certificate mr-1"></i> View Certificate
                    </a>
                </div>`
            }
        </div>
    `).join('');
}

function openEditNumbersModal(studentId, courseId, studentName, courseName, currentReg, currentEnr) {
    openStudentCoursesModal(studentId, studentName);
    // Focus target course card after rendering
    setTimeout(() => {
        const targetInput = document.getElementById(`cnm-reg-${courseId}`);
        if (targetInput) {
            targetInput.focus();
            const card = document.getElementById(`cnm-course-card-${courseId}`);
            if (card) {
                card.style.borderColor = '#0284c7';
                card.style.background = '#f0f9ff';
            }
        }
    }, 450);
}

function closeCourseNumbersModal() {
    document.getElementById('courseNumbersModal').style.display = 'none';
    _activeModalStudentId = null;
}

function saveSingleCourseNumbers(studentId, courseId, btnEl) {
    const regInput = document.getElementById(`cnm-reg-${courseId}`);
    const enrInput = document.getElementById(`cnm-enr-${courseId}`);
    const regVal   = regInput ? regInput.value.trim() : '';
    const enrVal   = enrInput ? enrInput.value.trim() : '';

    const origHtml = btnEl.innerHTML;
    btnEl.disabled = true;
    btnEl.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

    const fd = new FormData();
    fd.append('action', 'update_course_identifiers');
    fd.append('student_id', studentId);
    fd.append('course_id', courseId);
    fd.append('registration_no', regVal);
    fd.append('enrollment_no', enrVal);
    fd.append('csrf_token', _csrfToken);

    fetch(_ajaxHandlerUrl, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            btnEl.disabled = false;
            if (res.success) {
                btnEl.innerHTML = '<i class="fas fa-check text-white"></i> Saved';
                btnEl.style.background = 'linear-gradient(135deg,#10b981,#059669)';
                setTimeout(() => {
                    btnEl.innerHTML = origHtml;
                    btnEl.style.background = 'linear-gradient(135deg,#002d54,#0284c7)';
                }, 1500);

                const alertBox = document.getElementById('cnm-alert');
                alertBox.className = 'alert alert-success flex items-center gap-2 mb-3';
                alertBox.style.cssText = 'border-radius:10px;border:1px solid #bbf7d0;background:#f0fdf4;color:#166534;font-weight:600;padding:8px 12px;font-size:.82rem;display:flex;';
                alertBox.innerHTML = '<i class="fas fa-check-circle"></i> ' + (res.message || 'Course numbers updated.');
                
                // Update table row in background
                refreshStudentRowCell(studentId);
            } else {
                btnEl.innerHTML = origHtml;
                adminShowToast('error', res.message || 'Failed to update course identifiers.');
            }
        })
        .catch(() => {
            btnEl.disabled = false;
            btnEl.innerHTML = origHtml;
            adminShowToast('error', 'Network error while saving course identifiers.');
        });
}

// ── Course Selector & Identifiers Display Logic ───────────────
function onCourseSelectChange(selectEl, studentId, studentName, suffix = '') {
    const opt = selectEl.options[selectEl.selectedIndex];
    if (!opt) return;
    const sfx = suffix ? '-' + suffix : '';
    const reg = opt.dataset.reg || '';
    const enr = opt.dataset.enr || '';
    const isCert = opt.dataset.cert === '1';

    const regEl = document.getElementById(`active-reg${sfx}-${studentId}`);
    if (regEl) {
        regEl.textContent = reg || 'Not set';
        regEl.className = 'course-id-val' + (!reg ? ' unassigned' : '');
    }

    const enrEl = document.getElementById(`active-enr${sfx}-${studentId}`);
    if (enrEl) {
        enrEl.textContent = enr || 'Not set';
        enrEl.className = 'course-id-val font-mono' + (!enr ? ' unassigned' : '');
    }

    const certBadge = document.getElementById(`course-cert-badge${sfx}-${studentId}`);
    if (certBadge) {
        certBadge.className = 'badge-cert-mini ' + (isCert ? 'ok' : 'pending');
        certBadge.title = isCert ? 'Certified' : 'Pending';
        certBadge.innerHTML = `<i class="fas ${isCert ? 'fa-check-circle' : 'fa-clock'}"></i>`;
    }

    const stack = document.getElementById(`course-num-stack${sfx}-${studentId}`);
    if (stack) {
        stack.classList.remove('fade-pulse');
        void stack.offsetWidth;
        stack.classList.add('fade-pulse');
    }
}

function openEditActiveCourse(studentId, studentName, suffix = '') {
    const sfx = suffix ? '-' + suffix : '';
    const selectEl = document.getElementById(`course-select${sfx}-${studentId}`);
    if (!selectEl) return;
    const opt = selectEl.options[selectEl.selectedIndex];
    if (!opt) return;
    const courseId = parseInt(opt.value, 10);
    const courseName = opt.dataset.name || opt.text;
    const reg = opt.dataset.reg || '';
    const enr = opt.dataset.enr || '';
    openEditNumbersModal(studentId, courseId, studentName, courseName, reg, enr);
}

function refreshStudentRowCell(studentId) {
    // Fetch updated courses and update table cell live
    const fd = new FormData();
    fd.append('action', 'get_student_courses');
    fd.append('student_id', studentId);
    fd.append('csrf_token', _csrfToken);

    fetch(_ajaxHandlerUrl, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (!res.success || !res.courses) return;
            const cell = document.getElementById(`stu-courses-cell-${studentId}`);
            if (!cell) return;

            const courses = res.courses;
            if (courses.length === 0) {
                cell.innerHTML = '<span class="text-xs text-slate-500" style="font-style:italic;">No course enrolled</span>';
                return;
            }

            // Remember previously selected course ID if available
            const prevSelect = document.getElementById(`course-select-${studentId}`);
            const prevCourseId = prevSelect ? parseInt(prevSelect.value, 10) : null;

            if (courses.length === 1) {
                const c = courses[0];
                const cReg = c.registration_no || '';
                const cEnr = c.enrollment_no || '';
                cell.innerHTML = `
                    <div class="course-display-card">
                        <div class="flex items-center justify-between gap-1 mb-1">
                            <span class="course-pill-name truncate" title="${esc(c.course_name)}">
                                <i class="fas fa-graduation-cap mr-1" style="color:#0284c7;"></i>
                                ${esc(c.course_name)}
                            </span>
                            <div class="flex items-center gap-1">
                                <span class="badge-cert-mini ${c.is_certified ? 'ok' : 'pending'}" title="${c.is_certified ? 'Certified' : 'Pending'}">
                                    <i class="fas ${c.is_certified ? 'fa-check-circle' : 'fa-clock'}"></i>
                                </span>
                            </div>
                        </div>
                        <div class="course-num-stack">
                            <div class="course-id-line" title="Registration No.">
                                <span class="course-id-label"><i class="fas fa-id-badge text-slate-400" style="font-size:.6rem;"></i> Reg No:</span>
                                <span class="course-id-val ${!cReg ? 'unassigned' : ''}">${esc(cReg || 'Not Assigned')}</span>
                            </div>
                            <div class="course-id-line" title="Assigned when certificate is generated">
                                <span class="course-id-label"><i class="fas fa-hashtag text-slate-400" style="font-size:.6rem;"></i> Enroll No:</span>
                                <span class="course-id-val font-mono ${!cEnr ? 'unassigned' : ''}">${esc(cEnr || 'Not Assigned')}</span>
                            </div>
                        </div>
                    </div>`;
            } else {
                let selectedIdx = 0;
                if (prevCourseId) {
                    const found = courses.findIndex(c => c.course_id === prevCourseId);
                    if (found >= 0) selectedIdx = found;
                }
                const active = courses[selectedIdx];
                const activeReg = active.registration_no || '';
                const activeEnr = active.enrollment_no || '';

                let optionsHtml = '';
                courses.forEach((c, idx) => {
                    const isSel = (idx === selectedIdx);
                    optionsHtml += `<option value="${c.course_id}"
                        data-name="${esc(c.course_name)}"
                        data-reg="${esc(c.registration_no||'')}"
                        data-enr="${esc(c.enrollment_no||'')}"
                        data-cert="${c.is_certified ? '1' : '0'}"
                        data-certid="${esc(c.certificate_id||'')}"
                        ${isSel ? 'selected' : ''}>
                        ${idx + 1}. ${esc(c.course_name)}${c.is_certified ? ' ✓' : ''}
                    </option>`;
                });

                cell.innerHTML = `
                    <div class="course-display-card">
                        <div class="flex items-center justify-between gap-1 mb-1">
                            <div class="course-select-wrap flex-1">
                                <i class="fas fa-graduation-cap select-icon"></i>
                                <select class="course-option-select" id="course-select-${studentId}" onchange="onCourseSelectChange(this, ${studentId}, '')">
                                    ${optionsHtml}
                                </select>
                            </div>
                            <div class="flex items-center gap-1">
                                <span class="multi-count-pill" title="Total Enrolled Courses">${courses.length}</span>
                                <span id="course-cert-badge-${studentId}" class="badge-cert-mini ${active.is_certified ? 'ok' : 'pending'}" title="${active.is_certified ? 'Certified' : 'Pending'}">
                                    <i class="fas ${active.is_certified ? 'fa-check-circle' : 'fa-clock'}"></i>
                                </span>
                            </div>
                        </div>
                        <div class="course-num-stack" id="course-num-stack-${studentId}">
                            <div class="course-id-line" title="Registration No.">
                                <span class="course-id-label"><i class="fas fa-id-badge text-slate-400" style="font-size:.6rem;"></i> Reg No:</span>
                                <span class="course-id-val ${!activeReg ? 'unassigned' : ''}" id="active-reg-${studentId}">${esc(activeReg || 'Not Assigned')}</span>
                            </div>
                            <div class="course-id-line" title="Assigned when certificate is generated">
                                <span class="course-id-label"><i class="fas fa-hashtag text-slate-400" style="font-size:.6rem;"></i> Enroll No:</span>
                                <span class="course-id-val font-mono ${!activeEnr ? 'unassigned' : ''}" id="active-enr-${studentId}">${esc(activeEnr || 'Not Assigned')}</span>
                            </div>
                        </div>
                    </div>`;
            }

            // Update action portal button dataset if present
            const actBtn = document.querySelector(`.act-menu-btn[data-sid="${studentId}"]`) || document.querySelector(`button[data-actions*='"sid":${studentId}']`);
            if (actBtn && actBtn.dataset.actions) {
                try {
                    const actData = JSON.parse(actBtn.dataset.actions);
                    actData.courses = courses.map(c => ({
                        course_id: c.course_id,
                        course_name: c.course_name,
                        registration_no: c.registration_no || '',
                        enrollment_no: c.enrollment_no || '',
                        is_certified: c.is_certified,
                        certificate_id: c.certificate_id || '',
                    }));
                    actBtn.dataset.actions = JSON.stringify(actData);
                } catch(e) {}
            }
        });
}

// ── Certify Modal ─────────────────────────────────────────────
function openCertifyModal(studentId, courseId, studentName, courseName, regNo, enrollNo) {
    document.getElementById('cm-student-id').value    = studentId;
    document.getElementById('cm-course-id').value     = courseId;
    document.getElementById('cm-student').textContent = studentName || 'Student';
    document.getElementById('cm-course').textContent  = courseName || 'Selected Course';
    const regInput = document.getElementById('cm-reg-no');
    const enrInput = document.getElementById('cm-enroll-no');
    regInput.value = regNo || '';
    enrInput.value = enrollNo || '';
    document.getElementById('certifyModal').style.display = 'flex';
    setTimeout(() => {
        if (!regInput.value.trim()) {
            regInput.focus();
        } else if (!enrInput.value.trim()) {
            enrInput.focus();
        }
    }, 100);
}
function closeCertifyModal() { document.getElementById('certifyModal').style.display = 'none'; }

const certifyForm = document.getElementById('certifyForm');
if (certifyForm) {
    certifyForm.addEventListener('submit', function(e) {
        const regInput = document.getElementById('cm-reg-no');
        const enrInput = document.getElementById('cm-enroll-no');
        if (!regInput.value.trim()) {
            e.preventDefault();
            adminShowToast('error', 'Registration No. is required to certify this course.');
            regInput.focus();
            return false;
        }
        if (!enrInput.value.trim()) {
            e.preventDefault();
            adminShowToast('error', 'Enrollment No. is required to certify this course.');
            enrInput.focus();
            return false;
        }
    });
}

// ── Delete Modal ──────────────────────────────────────────────
function deleteStudent(id, name, ident) {
    if (window.AcesdDeleteModal) {
        window.AcesdDeleteModal.open({ entity: 'students', id: Number(id || 0), label: name || ident || '' });
        return;
    }
    document.getElementById('deleteStudentId').value    = id;
    document.getElementById('deleteName').textContent   = name;
    const identWrap = document.getElementById('deleteStuIdentWrap');
    const identEl   = document.getElementById('deleteStuIdent');
    if (identWrap && identEl) {
        if (ident) {
            identEl.textContent = ident;
            identWrap.style.display = 'block';
        } else {
            identWrap.style.display = 'none';
        }
    }
    const reasonEl = document.getElementById('deleteReasonInput');
    if (reasonEl) reasonEl.value = '';
    document.getElementById('deleteModal').style.display = 'flex';
}
function closeDeleteModal() { document.getElementById('deleteModal').style.display = 'none'; }

// ── Global close on outside click / scroll ────────────────────
document.addEventListener('click', e => {
    if (!e.target.closest('#coursePortal') && !e.target.closest('.course-dropdown-btn') &&
        !e.target.closest('#actionPortal') && !e.target.closest('.act-menu-btn')) {
        closeAllPortals();
    }
});
window.addEventListener('scroll', closeAllPortals, true);

['certifyModal','deleteModal','courseNumbersModal'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
        el.addEventListener('click', function(e) { if (e.target === this) this.style.display = 'none'; });
    }
});
</script>
<?php
if (is_array($acceptedStudentFlash)) {
    $accEnrList = [];
    foreach ((array)($acceptedStudentFlash['enrollment_nos'] ?? []) as $enrRow) {
        $ev = trim((string)($enrRow['enrollment_no'] ?? ''));
        if ($ev !== '') {
            $accEnrList[] = $ev;
        }
    }
    $accCourses = array_filter(array_map('strval', (array)($acceptedStudentFlash['courses'] ?? [])));
    $accDetails = [
        ['label' => 'Student Name', 'value' => (string)($acceptedStudentFlash['full_name'] ?? '')],
        ['label' => 'Registration No.', 'value' => (string)($acceptedStudentFlash['registration_no'] ?? '—'), 'mono' => true],
    ];
    if (!empty($accEnrList)) {
        $accDetails[] = ['label' => 'Enrollment No.', 'value' => implode(', ', $accEnrList), 'mono' => true, 'wide' => true];
    }
    $accDetails[] = ['label' => 'Course(s)', 'value' => !empty($accCourses) ? implode(', ', $accCourses) : '—', 'wide' => true];
    $accDetails[] = ['label' => 'Institute', 'value' => (string)($acceptedStudentFlash['centre_label'] ?? 'Direct Registration — ACESD'), 'wide' => true];
    $accActions = [
        ['label' => 'Done — All Students', 'variant' => 'secondary', 'close' => true],
    ];
    if (!empty($acceptedStudentFlash['is_add'])) {
        $accActions[] = ['label' => 'Add Another', 'url' => adminUrl('students/add.php'), 'variant' => 'secondary'];
    }
    $accStuDbId = (int)($acceptedStudentFlash['student_db_id'] ?? 0);
    if ($accStuDbId > 0) {
        $accActions[] = ['label' => 'View Student Profile', 'url' => adminUrl('students/view.php?id=' . $accStuDbId), 'variant' => 'primary'];
    }
    $accNote = !empty($accEnrList)
        ? 'Registration and enrollment numbers have been linked permanently to this student profile.'
        : 'The permanent Registration Number has been generated automatically. The Enrollment Number will be assigned when the certificate is generated.';
    if (!empty($acceptedStudentFlash['duplicate_warning'])) {
        $accNote .= ' ' . (string)$acceptedStudentFlash['duplicate_warning'];
    }
    echo renderRegistrationSuccessModal([
        'id'          => 'admin-stu-accepted-modal',
        'open'        => true,
        'kicker'      => (string)($acceptedStudentFlash['kicker'] ?? 'Enrollment Confirmed'),
        'title'       => (string)($acceptedStudentFlash['title'] ?? 'Student Accepted Successfully!'),
        'message'     => 'Official student record created for ' . (string)($acceptedStudentFlash['full_name'] ?? 'student') . '.',
        'ref_label'   => 'Student ID',
        'ref_value'   => (string)($acceptedStudentFlash['student_id'] ?? ''),
        'photo_url'   => (string)($acceptedStudentFlash['photo_url'] ?? ''),
        'status_text' => (string)($acceptedStudentFlash['status_text'] ?? 'Active Student'),
        'status_tone' => 'green',
        'details'     => $accDetails,
        'note'        => $accNote,
        'actions'     => $accActions,
    ]);
}
?>
</body>
</html>
