<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_all_fees') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('courses_error', 'Security token expired. Please refresh and try again.');
        redirect('index.php');
    }
    $targetFees = ((string)($_POST['show_fees'] ?? '1') === '1') ? 1 : 0;
    if (toggleAllCoursesFees($targetFees)) {
        flashSet('courses_success', $targetFees === 1 ? 'Card fees shown across all courses.' : 'Card fees hidden across all courses.');
    } else {
        flashSet('courses_error', 'Unable to update card fees setting.');
    }
    redirect('index.php');
}

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 15;
$search = trim((string)($_GET['search'] ?? ''));
$status = trim((string)($_GET['status'] ?? 'all'));

$list       = listCoursesAdmin(['search' => $search, 'status' => $status], $page, $limit);
$courses    = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));
$stats      = $list['stats'] ?? ['total' => $total, 'active' => 0, 'hidden' => 0];
$rangeFrom  = $total === 0 ? 0 : (($page - 1) * $limit) + 1;
$rangeTo    = min($total, $page * $limit);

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

    <div class="page-header flex justify-between items-center flex-wrap gap-3" style="padding:.85rem 1.25rem;margin-bottom:1rem;border-radius:16px;">
        <div>
            <div class="text-[11px] text-slate-500 font-semibold uppercase" style="letter-spacing:.08em;">Courses Management</div>
            <h1 class="page-title" style="font-size:1.3rem;">All Courses (<?= number_format($total) ?>)</h1>
            <div class="text-xs text-slate-500 mt-0.5"><?= number_format((int)$stats['total']) ?> total · <span class="font-semibold text-emerald-600"><?= number_format((int)$stats['active']) ?> active</span> · <?= number_format((int)$stats['hidden']) ?> hidden</div>
        </div>
        <div class="flex gap-2 flex-wrap">
            <?php if (!empty($courses)): ?>
            <form method="POST" class="inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="toggle_all_fees" />
                <input type="hidden" name="show_fees" value="1" />
                <button type="submit" class="btn-outline-grad" title="Show fees on all public course cards">
                    <i class="fas fa-eye"></i> Show All Fees
                </button>
            </form>
            <form method="POST" class="inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="toggle_all_fees" />
                <input type="hidden" name="show_fees" value="0" />
                <button type="submit" class="btn-outline-grad" title="Hide fees on all public course cards">
                    <i class="fas fa-eye-slash"></i> Hide All Fees
                </button>
            </form>
            <?php endif; ?>
            <a href="<?= e(adminUrl('categories/index.php')) ?>" class="btn-outline-grad">
                <i class="fas fa-tags"></i> Categories
            </a>
            <a href="add.php" class="btn-primary-grad">
                <i class="fas fa-plus"></i> Add Course
            </a>
        </div>
    </div>

    <?php if ($flashSuccess): ?>
        <div class="alert alert-success alert-dismissible rounded-2xl" role="alert">
            <i class="fas fa-check-circle mr-1"></i> <?= e($flashSuccess) ?>
            <button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert alert-danger alert-dismissible rounded-2xl" role="alert">
            <i class="fas fa-exclamation-circle mr-1"></i> <?= e($flashError) ?>
            <button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Courses Panel: Filter Toolbar + Compact Table -->
    <div class="glass-card !p-0 overflow-hidden">
        <form method="GET" class="flex flex-wrap items-center gap-2 px-4 py-3 border-b border-slate-200">
            <input type="text" name="search" class="form-control form-control-sm flex-1" style="min-width:200px;" placeholder="Search by course title or course code..." value="<?= e($search) ?>" />
            <select name="status" class="form-select form-select-sm" style="width:auto;min-width:170px;">
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                <option value="1" <?= $status === '1' ? 'selected' : '' ?>>Active (Visible on Home)</option>
                <option value="0" <?= $status === '0' ? 'selected' : '' ?>>Hidden / Archived</option>
            </select>
            <button type="submit" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">
                <i class="fas fa-search mr-1"></i> Filter
            </button>
            <a href="index.php" class="btn btn-sm btn-outline-secondary">Reset</a>
            <span class="text-xs text-slate-500 ms-auto">Showing <?= number_format($rangeFrom) ?>–<?= number_format($rangeTo) ?> of <?= number_format($total) ?> courses</span>
        </form>

        <div class="table-responsive">
            <table class="table table-hover courses-table mb-0">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Course Name</th>
                        <th>Card Fees</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($courses)): ?>
                    <tr>
                        <td colspan="5" class="text-center py-8 text-slate-500">
                            <i class="fas fa-graduation-cap text-2xl mb-2 block opacity-50"></i>
                            No courses found. <a href="add.php" class="text-[#0284c7] underline">Create a new course</a>.
                        </td>
                    </tr>
                <?php else: foreach ($courses as $c):
                    $cid      = (int)$c['id'];
                    $thumbUrl = !empty($c['thumbnail_path']) ? resolveUploadUrl('courses_thumbnails', (string)$c['thumbnail_path']) : '';
                    $isActive = (int)($c['status'] ?? 0) === 1;
                    $showFees = (int)($c['show_fees'] ?? 1) === 1;
                ?>
                    <tr>
                        <td><span class="font-mono text-xs font-bold text-sky-700 whitespace-nowrap"><?= e($c['course_code']) ?></span></td>
                        <td>
                            <div class="flex items-center gap-2.5 min-w-0">
                                <?php if ($thumbUrl): ?>
                                    <img src="<?= e($thumbUrl) ?>" alt="" class="course-thumb shrink-0" loading="lazy" />
                                <?php else: ?>
                                    <span class="course-thumb-placeholder shrink-0" aria-hidden="true"><i class="fas fa-book-open"></i></span>
                                <?php endif; ?>
                                <div class="font-bold text-slate-900 text-[13px] leading-tight truncate"><?= e($c['title']) ?></div>
                            </div>
                        </td>
                        <td>
                            <div class="flex items-center gap-2 whitespace-nowrap">
                                <label class="toggle-switch">
                                    <input type="checkbox" <?= $showFees ? 'checked' : '' ?> onchange="toggleCourseFees(<?= $cid ?>, this)">
                                    <span class="toggle-slider"></span>
                                </label>
                                <span class="text-[11px] font-bold <?= $showFees ? 'text-emerald-600' : 'text-slate-500' ?>" id="fees-lbl-<?= $cid ?>">
                                    <?= $showFees ? 'Shown' : 'Hidden' ?>
                                </span>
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
                        <td class="text-end">
                            <?php
                                $actPayload = htmlspecialchars(json_encode([
                                    'id'          => $cid,
                                    'viewUrl'     => 'view.php?id=' . $cid,
                                    'roadmapUrl'  => 'roadmap.php?course_id=' . $cid,
                                    'editUrl'     => 'edit.php?id=' . $cid,
                                    'syllabusUrl' => appUrl('syllabus.php?id=' . $cid),
                                ], JSON_UNESCAPED_SLASHES), ENT_QUOTES);
                            ?>
                            <button
                                type="button"
                                class="act-menu-btn"
                                data-actions="<?= $actPayload ?>"
                                onclick="openCourseActionPortal(this)"
                                aria-label="Course actions"
                                aria-expanded="false"
                                title="Actions"
                            >
                                <i class="fas fa-ellipsis-vertical"></i>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
        <div class="flex justify-between items-center px-4 py-2.5 border-t border-slate-200 flex-wrap gap-2">
            <div class="text-xs text-slate-500">Page <?= $page ?> of <?= $totalPages ?> (<?= $total ?> courses)</div>
            <div class="flex gap-1">
                <?php
                $qs = 'search=' . urlencode($search) . '&status=' . urlencode($status);
                for ($p = 1; $p <= $totalPages; $p++):
                ?>
                    <a href="index.php?<?= $qs ?>&page=<?= $p ?>" class="pg-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
                <?php endfor; ?>
            </div>
        </div>
        <?php endif; ?>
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

    <script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
    <script>
    const CSRF_TOKEN = <?= json_encode($csrf) ?>;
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
            if (!confirm('Archive this course (set status to Draft/Hidden)?')) return;
            const idInput = document.getElementById('archiveCoursePortalId');
            const form = document.getElementById('archiveCoursePortalForm');
            if (idInput && form) {
                idInput.value = String(data.id || '');
                form.submit();
            }
        });

        const div = document.createElement('div');
        div.className = 'ap-divider';

        itemsEl.append(
            makeLink(data.viewUrl, 'ap-item', 'ap-icon-view', 'fas fa-eye', 'View Course'),
            makeLink(data.roadmapUrl, 'ap-item ap-roadmap', 'ap-icon-roadmap', 'fas fa-sitemap', 'Roadmap Flowchart'),
            makeLink(data.editUrl, 'ap-item', 'ap-icon-edit', 'fas fa-pen', 'Edit Course'),
            makeLink(data.syllabusUrl, 'ap-item', 'ap-icon-ext', 'fas fa-external-link-alt', 'Live Syllabus', true),
            div,
            archiveBtn
        );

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
    function toggleCourseFees(id, checkbox) {
        adminToggleStatus({
            url: 'toggle_fees.php',
            id: id,
            checkbox: checkbox,
            labelId: 'fees-lbl-' + id,
            activeText: 'Shown',
            inactiveText: 'Hidden',
            csrfToken: CSRF_TOKEN
        });
    }
    </script>
</body>
</html>
