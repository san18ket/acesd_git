<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$canDeleteCourses = isMainAdminDeleteEnabled('courses');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_all_fees') {
    flashSet('courses_error', 'Training fee display is disabled in ACESD Certification Management.');
    redirect('index.php');
}

$page   = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 15);
$limit  = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 15;
$search = trim((string)($_GET['search'] ?? ''));
$status = trim((string)($_GET['status'] ?? 'all'));

$list       = listCoursesAdmin(['search' => $search, 'status' => $status], $page, $limit);
$courses    = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));
$stats      = $list['stats'] ?? ['total' => $total, 'active' => 0, 'hidden' => 0];
$totalEnrollmentsCnt = (int)getPdo()->query('SELECT COUNT(*) FROM `student_courses`')->fetchColumn();

$coursesKpiCards = [
    [
        'kpi_key'    => 'all',
        'label'      => 'Total Courses',
        'value'      => (int)($stats['total'] ?? 0),
        'sub'        => 'All catalog courses',
        'icon'       => 'fa-solid fa-graduation-cap',
        'icon_class' => 'icon-navy',
        'tone'       => 'navy',
        'selected'   => ($status === 'all'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'all',
    ],
    [
        'kpi_key'    => 'active',
        'label'      => 'Active Courses',
        'value'      => (int)($stats['active'] ?? 0),
        'sub'        => 'Visible on public catalog',
        'icon'       => 'fa-solid fa-circle-check',
        'icon_class' => 'icon-emerald',
        'tone'       => 'emerald',
        'selected'   => ($status === '1'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => '1',
    ],
    [
        'kpi_key'    => 'hidden',
        'label'      => 'Inactive / Hidden',
        'value'      => (int)($stats['hidden'] ?? 0),
        'sub'        => 'Archived or draft',
        'icon'       => 'fa-solid fa-eye-slash',
        'icon_class' => 'icon-amber',
        'tone'       => 'amber',
        'selected'   => ($status === '0'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => '0',
    ],
    [
        'kpi_key'    => 'enrollments',
        'label'      => 'Total Enrollments',
        'value'      => $totalEnrollmentsCnt,
        'sub'        => 'Course seats assigned',
        'icon'       => 'fa-solid fa-user-check',
        'icon_class' => 'icon-sky',
        'tone'       => 'sky',
    ],
];

$coursesMvPills = [
    ['label' => 'All', 'count' => (int)($stats['total'] ?? 0), 'active' => ($status === 'all'), 'filter_key' => 'status', 'filter_val' => 'all'],
    ['label' => 'Active', 'count' => (int)($stats['active'] ?? 0), 'active' => ($status === '1'), 'filter_key' => 'status', 'filter_val' => '1'],
    ['label' => 'Hidden', 'count' => (int)($stats['hidden'] ?? 0), 'active' => ($status === '0'), 'filter_key' => 'status', 'filter_val' => '0'],
];

$activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== 'all' ? 1 : 0);
$courseQueryParams = ['search' => $search, 'status' => $status, 'limit' => $limit];

$flashSuccess = flashGet('courses_success');
$flashError   = flashGet('courses_error');
$csrf         = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <style>
        .course-thumb { width: 44px; height: 32px; border-radius: 6px; object-fit: cover; border: 1px solid #e2e8f0; background: #f8fafc; }
        .course-thumb-placeholder { display: grid; place-items: center; width: 44px; height: 32px; border-radius: 6px; border: 1px solid #e2e8f0; background: #f8fafc; color: #94a3b8; font-size: .8rem; }
        .order-pill { font-size: .75rem; font-weight: 700; background: #f1f5f9; color: #334155; padding: 2px 8px; border-radius: 6px; }
        .courses-table > thead th { padding: .5rem .75rem; font-size: .68rem; }
        .courses-table > tbody td { padding: .45rem .75rem; font-size: .8125rem; }
        .act-menu-btn { width:32px; height:32px; border-radius:8px; border:1px solid #e2e8f0; background:#fff; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; font-size:.9rem; color:#64748b; transition:all .2s; }
        .act-menu-btn:hover { background:#f1f5f9; border-color:#0284c7; color:#002d54; }
        #actionPortal { position:fixed; z-index:99999; background:#fff; border:1px solid #e2e8f0; border-radius:14px; min-width:205px; box-shadow:0 12px 36px rgba(0,0,0,.14),0 2px 8px rgba(0,45,84,.08); display:none; overflow:hidden; padding:6px; }
        #actionPortal.open { display:block; animation:portalIn .15s cubic-bezier(.16,1,.3,1); }
        .ap-item { display:flex; align-items:center; gap:9px; padding:8px 10px; border-radius:9px; font-size:.8rem; font-weight:600; cursor:pointer; text-decoration:none; transition:background .15s; color:#334155; border:none; background:none; width:100%; text-align:left; }
        .ap-item:hover { background:#f0f7ff; color:#002d54; }
        .ap-item.ap-roadmap:hover { background:#f0f9ff; color:#0369a1; }
        .ap-item.ap-archive:hover { background:#fef2f2; color:#b91c1c; }
        .ap-icon { width:26px; height:26px; border-radius:7px; display:flex; align-items:center; justify-content:center; font-size:.72rem; flex-shrink:0; }
        .ap-icon-view    { background:rgba(2,132,199,.1); color:#0284c7; }
        .ap-icon-roadmap { background:rgba(14,116,144,.12); color:#0e7490; }
        .ap-icon-edit    { background:rgba(0,45,84,.08); color:#002d54; }
        .ap-icon-ext     { background:rgba(16,185,129,.12); color:#047857; }
        .ap-icon-archive { background:#fee2e2; color:#b91c1c; }
        .ap-divider { height:1px; background:#f1f5f9; margin:4px 0; }
        @keyframes portalIn { from{opacity:0;transform:translateY(-6px) scale(.97)} to{opacity:1;transform:translateY(0) scale(1)} }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(adminUrl('courses/index.php')) ?>"
         data-reset-url="<?= e(adminUrl('courses/index.php')) ?>"
         data-default-status="all"
         data-default-limit="15">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Visibility Status</label>
                <select id="mvFilterStatus">
                    <option value="all"' . ($status === 'all' ? ' selected' : '') . '>All Statuses</option>
                    <option value="1"' . ($status === '1' ? ' selected' : '') . '>Active (Visible on Home)</option>
                    <option value="0"' . ($status === '0' ? ' selected' : '') . '>Hidden / Archived</option>
                </select>
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => 'All Courses',
        'back_url'            => adminUrl('index.php'),
        'action_html'         => '<a href="add.php" class="mv-add-btn"><i class="fa-solid fa-plus"></i><span>Add</span></a>',
        'form_action'         => 'index.php',
        'search'              => $search,
        'search_placeholder'  => 'Search course title or code…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $coursesMvPills,
    ]);
    ?>

    <?php
    $hdrActions = '<a href="' . e(adminUrl('categories/index.php')) . '" class="btn btn-outline"><i class="fas fa-tags"></i><span>Categories</span></a>'
        . '<a href="add.php" class="btn btn-primary"><i class="fas fa-plus"></i><span>Add Course</span></a>';

    echo renderListingPageHeader([
        'title'       => 'All Courses',
        'description' => 'Manage course catalog, syllabus, and publishing status.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Courses Management'],
            ['label' => 'All Courses'],
        ],
        'actions'     => $hdrActions,
    ]);
    ?>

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
    <?= renderListingKpiGrid($coursesKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="index.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search by course title or course code…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="status" class="fbc-select" data-mobile-sync="mvFilterStatus" title="Visibility Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
            <option value="1" <?= $status === '1' ? 'selected' : '' ?>>Active (Visible on Home)</option>
            <option value="0" <?= $status === '0' ? 'selected' : '' ?>>Hidden / Archived</option>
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

    <!-- Courses Listing Section -->
    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader('Course Catalog', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($courses)): ?>
            <?= renderListingEmptyState(
                'No courses found',
                'No courses match your current search or filter criteria.',
                '<a href="add.php" class="btn btn-primary"><i class="fas fa-plus"></i> Create New Course</a>',
                'fas fa-graduation-cap'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table courses-table">
                    <thead>
                        <tr>
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <th>Code</th>
                            <th>Course Name</th>
                            <th>Status</th>
                            <th class="whitespace-nowrap">Date</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($courses as $idx => $c):
                        $srNo     = (($page - 1) * $limit) + $idx + 1;
                        $cid      = (int)$c['id'];
                        $thumbUrl = !empty($c['thumbnail_path']) ? resolveUploadUrl('courses_thumbnails', (string)$c['thumbnail_path']) : '';
                        $isActive = (int)($c['status'] ?? 0) === 1;
                        $showFees = (int)($c['show_fees'] ?? 1) === 1;
                        $actPayload = htmlspecialchars(json_encode([
                            'id'          => $cid,
                            'viewUrl'     => 'view.php?id=' . $cid,
                            'editUrl'     => 'edit.php?id=' . $cid,
                            'syllabusUrl' => appUrl('syllabus.php?id=' . $cid),
                        ], JSON_UNESCAPED_SLASHES), ENT_QUOTES);
                    ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                            <td>
                                <?php $cCodeNeeds = function_exists('isPlaceholderCourseCode') && isPlaceholderCourseCode((string)$c['course_code']); ?>
                                <?php if ($cCodeNeeds): ?>
                                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800" title="Configure a short code like PY or CPP for enrollment numbers">
                                        <i class="fas fa-exclamation-triangle text-[10px]"></i> Short code needed
                                    </span>
                                <?php else: ?>
                                    <code class="tbl-code-pill text-sky-700"><?= e($c['course_code']) ?></code>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <?php if ($thumbUrl): ?>
                                        <img src="<?= e($thumbUrl) ?>" alt="" class="course-thumb shrink-0" loading="lazy" />
                                    <?php else: ?>
                                        <span class="course-thumb-placeholder shrink-0" aria-hidden="true"><i class="fas fa-book-open"></i></span>
                                    <?php endif; ?>
                                    <div class="tbl-primary-text truncate"><?= e($c['title']) ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="flex items-center gap-2 whitespace-nowrap">
                                    <label class="toggle-switch">
                                        <input type="checkbox" <?= $isActive ? 'checked' : '' ?> onchange="toggleCourseStatus(<?= $cid ?>, this)">
                                        <span class="toggle-slider"></span>
                                    </label>
                                    <span class="text-[11px] font-bold <?= $isActive ? 'text-emerald-600' : 'text-slate-500' ?>" id="status-lbl-<?= $cid ?>">
                                        <?= $isActive ? 'Active' : 'Hidden' ?>
                                    </span>
                                </div>
                            </td>
                            <td class="whitespace-nowrap">
                                <?php
                                    $rawCreated = trim((string)($c['created_at'] ?? ''));
                                    $createdTs  = $rawCreated !== '' ? strtotime($rawCreated) : false;
                                ?>
                                <?php if ($createdTs !== false): ?>
                                    <div class="text-xs font-semibold text-slate-800"><?= e(date('d M Y', $createdTs)) ?></div>
                                    <div class="text-[10.5px] text-slate-500"><?= e(date('h:i A', $createdTs)) ?></div>
                                <?php else: ?>
                                    <span class="text-xs text-slate-400">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td class="table-col-actions text-right">
                                <?php ob_start(); ?>
                                <a href="view.php?id=<?= $cid ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Course</span></a>
                                <a href="edit.php?id=<?= $cid ?>" class="action-dropdown-item edit"><i class="fas fa-pen"></i> <span>Edit Course</span></a>
                                <a href="<?= e(appUrl('syllabus.php?id=' . $cid)) ?>" target="_blank" class="action-dropdown-item"><i class="fas fa-external-link-alt"></i> <span>Live Syllabus</span></a>
                                <?php if ($canDeleteCourses): ?>
                                <div class="action-dropdown-divider"></div>
                                <button type="button" class="action-dropdown-item warning" data-acesd-delete="1" data-entity="courses" data-id="<?= $cid ?>" data-label="<?= e((string)$c['title']) ?>" data-mode="archive"><i class="fas fa-archive"></i> <span>Archive Course</span></button>
                                <button type="button" class="action-dropdown-item danger" data-acesd-delete="1" data-entity="courses" data-id="<?= $cid ?>" data-label="<?= e((string)$c['title']) ?>" data-mode="delete"><i class="fas fa-trash-alt"></i> <span>Delete Course</span></button>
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
                <?php foreach ($courses as $idx => $c):
                    $srNo     = (($page - 1) * $limit) + $idx + 1;
                    $cid      = (int)$c['id'];
                    $thumbUrl = !empty($c['thumbnail_path']) ? resolveUploadUrl('courses_thumbnails', (string)$c['thumbnail_path']) : '';
                    $isActive = (int)($c['status'] ?? 0) === 1;
                    $showFees = (int)($c['show_fees'] ?? 1) === 1;
                    $actPayload = htmlspecialchars(json_encode([
                        'id'          => $cid,
                        'viewUrl'     => 'view.php?id=' . $cid,
                        'editUrl'     => 'edit.php?id=' . $cid,
                        'syllabusUrl' => appUrl('syllabus.php?id=' . $cid),
                    ], JSON_UNESCAPED_SLASHES), ENT_QUOTES);
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <?php if ($thumbUrl): ?>
                                    <img src="<?= e($thumbUrl) ?>" alt="" class="course-thumb shrink-0" loading="lazy" />
                                <?php else: ?>
                                    <span class="course-thumb-placeholder shrink-0"><i class="fas fa-book-open"></i></span>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                        <div class="mv-card-title truncate"><?= e($c['title']) ?></div>
                                    </div>
                                    <div class="mv-card-sub">
                                        <?php if (function_exists('isPlaceholderCourseCode') && isPlaceholderCourseCode((string)$c['course_code'])): ?>
                                            <span class="text-amber-700 font-semibold">Short code needed</span>
                                        <?php else: ?>
                                            <?= e($c['course_code']) ?>
                                        <?php endif; ?>
                                        <?php
                                            $mCreated = trim((string)($c['created_at'] ?? ''));
                                            $mTs      = $mCreated !== '' ? strtotime($mCreated) : false;
                                        ?>
                                        <?php if ($mTs !== false): ?>
                                            <span class="text-slate-400"> &middot; <?= e(date('d M Y', $mTs)) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <span class="cust-toggle-pill <?= $isActive ? 'is-active' : 'is-inactive' ?>"><?= $isActive ? 'Active' : 'Hidden' ?></span>
                        </div>
                        <div class="mv-card-actions justify-end">
                            <?php ob_start(); ?>
                            <a href="view.php?id=<?= $cid ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Course</span></a>
                            <a href="edit.php?id=<?= $cid ?>" class="action-dropdown-item edit"><i class="fas fa-pen"></i> <span>Edit Course</span></a>
                            <a href="<?= e(appUrl('syllabus.php?id=' . $cid)) ?>" target="_blank" class="action-dropdown-item"><i class="fas fa-external-link-alt"></i> <span>Live Syllabus</span></a>
                            <?php if ($canDeleteCourses): ?>
                            <div class="action-dropdown-divider"></div>
                            <button type="button" class="action-dropdown-item warning" data-acesd-delete="1" data-entity="courses" data-id="<?= $cid ?>" data-label="<?= e((string)$c['title']) ?>" data-mode="archive"><i class="fas fa-archive"></i> <span>Archive Course</span></button>
                            <button type="button" class="action-dropdown-item danger" data-acesd-delete="1" data-entity="courses" data-id="<?= $cid ?>" data-label="<?= e((string)$c['title']) ?>" data-mode="delete"><i class="fas fa-trash-alt"></i> <span>Delete Course</span></button>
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
    <?= renderListingPagination('index.php', $courseQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'course(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>

    <!-- Action Dropdown Portal -->
    <div id="actionPortal" role="menu" aria-label="Course row actions">
        <div id="actionPortalItems"></div>
    </div>
    <form id="archiveCoursePortalForm" method="POST" action="delete.php" class="hidden">
        <?= csrfField() ?>
        <input type="hidden" name="id" id="archiveCoursePortalId" value="" />
    </form>

    <script>
    const CSRF_TOKEN = <?= json_encode($csrf) ?>;
    const CAN_DELETE_COURSES = <?= $canDeleteCourses ? 'true' : 'false' ?>;
    let _activeCourseActionBtn = null;

    function closeCourseActionPortal() {
        adminCloseAllPortals(['actionPortal']);
        if (_activeCourseActionBtn) {
            _activeCourseActionBtn.setAttribute('aria-expanded', 'false');
            _activeCourseActionBtn = null;
        }
    }

    function openCourseActionPortal(btn) {
        const portal = document.getElementById('actionPortal');
        const itemsEl = document.getElementById('actionPortalItems');
        if (!portal || !itemsEl) return;

        if (_activeCourseActionBtn === btn && portal.classList.contains('open')) {
            closeCourseActionPortal();
            return;
        }
        closeCourseActionPortal();
        _activeCourseActionBtn = btn;
        btn.setAttribute('aria-expanded', 'true');

        const data = JSON.parse(btn.dataset.actions || '{}');
        itemsEl.textContent = '';

        const makeLink = (href, itemCls, iconWrapCls, iconCls, label, newTab = false) => {
            const a = document.createElement('a');
            a.href = href;
            a.className = itemCls;
            a.setAttribute('role', 'menuitem');
            if (newTab) {
                a.target = '_blank';
                a.rel = 'noopener noreferrer';
            }
            const wrap = document.createElement('span');
            wrap.className = 'ap-icon ' + iconWrapCls;
            const ico = document.createElement('i');
            ico.className = iconCls;
            wrap.appendChild(ico);
            a.append(wrap, document.createTextNode(' ' + label));
            return a;
        };

        const nodes = [
            makeLink(data.viewUrl, 'ap-item', 'ap-icon-view', 'fas fa-eye', 'View Course'),
            makeLink(data.roadmapUrl, 'ap-item ap-roadmap', 'ap-icon-roadmap', 'fas fa-sitemap', 'Roadmap Flowchart'),
            makeLink(data.editUrl, 'ap-item', 'ap-icon-edit', 'fas fa-pen', 'Edit Course'),
            makeLink(data.syllabusUrl, 'ap-item', 'ap-icon-ext', 'fas fa-external-link-alt', 'Live Syllabus', true)
        ];
        <?php if ($canDeleteCourses): ?>
        if (CAN_DELETE_COURSES) {
            const archiveBtn = document.createElement('button');
            archiveBtn.type = 'button';
            archiveBtn.className = 'ap-item ap-archive';
            archiveBtn.setAttribute('role', 'menuitem');
            const arcWrap = document.createElement('span');
            arcWrap.className = 'ap-icon ap-icon-archive';
            const arcIco = document.createElement('i');
            arcIco.className = 'fas fa-archive';
            arcWrap.appendChild(arcIco);
            archiveBtn.append(arcWrap, document.createTextNode(' Archive Course'));
            archiveBtn.addEventListener('click', () => {
                closeCourseActionPortal();
                const idInput = document.getElementById('archiveCoursePortalId');
                const form = document.getElementById('archiveCoursePortalForm');
                if (idInput && form) {
                    idInput.value = String(data.id || '');
                    form.submit();
                }
            });
            const div = document.createElement('div');
            div.className = 'ap-divider';
            nodes.push(div, archiveBtn);
        }
        <?php endif; ?>
        itemsEl.append(...nodes);

        portal.classList.add('open');
        adminPositionPortal(portal, btn);
    }

    document.addEventListener('click', (e) => {
        if (!e.target.closest('#actionPortal') && !e.target.closest('.act-menu-btn')) {
            closeCourseActionPortal();
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeCourseActionPortal();
    });
    window.addEventListener('scroll', closeCourseActionPortal, true);

    function toggleCourseStatus(id, checkbox) {
        adminToggleStatus({
            url: 'toggle_status.php',
            id: id,
            checkbox: checkbox,
            labelId: 'status-lbl-' + id,
            activeText: 'Active',
            inactiveText: 'Hidden',
            csrfToken: CSRF_TOKEN
        });
    }
    </script>
</body>
</html>
