<?php
declare(strict_types=1);

$requiredPermission = 'students_view';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../../functions/inquiries.php';

$csrf      = ensureCsrfToken();
$adminId   = (int)($_SESSION['admin_id'] ?? 0);
$canManage = userCanAccess('students_manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        header('Location: rejected.php?error=' . urlencode('Security token invalid or expired.'));
        exit;
    }
    $act = trim((string)($_POST['action'] ?? ''));
    $iid = (int)($_POST['inquiry_id'] ?? 0);
    if ($act === 'reopen' && $iid > 0) {
        $result = reopenInquiry($iid, $adminId);
        if (!empty($result['success'])) {
            header('Location: rejected.php?reopened=1');
        } else {
            header('Location: rejected.php?error=' . urlencode((string)($result['message'] ?? 'Unable to reopen inquiry.')));
        }
        exit;
    }
}

$page      = max(1, (int)($_GET['page'] ?? 1));
$limitRaw  = (int)($_GET['limit'] ?? 25);
$limit     = in_array($limitRaw, [10, 25, 50, 100], true) ? $limitRaw : 25;
$search    = trim((string)($_GET['search'] ?? ''));
$courseId  = (int)($_GET['course_id'] ?? 0);
$centreId  = (int)($_GET['centre_id'] ?? 0);
$dateRange = trim((string)($_GET['date_range'] ?? 'all'));

$dateFrom = '';
$dateTo   = '';
if ($dateRange === 'today') {
    $dateFrom = $dateTo = date('Y-m-d');
} elseif ($dateRange === 'week') {
    $dateFrom = date('Y-m-d', strtotime('monday this week'));
    $dateTo   = date('Y-m-d');
} elseif ($dateRange === 'month') {
    $dateFrom = date('Y-m-01');
    $dateTo   = date('Y-m-d');
}

$filters = [
    'search'    => $search,
    'status'    => 'Rejected',
    'course_id' => $courseId,
    'centre_id' => $centreId,
    'date_from' => $dateFrom,
    'date_to'   => $dateTo,
];

$list       = listInquiries($filters, $page, $limit);
$rows       = $list['rows'];
$total      = (int)$list['total'];
$totalPages = max(1, (int)ceil($total / $limit));
$stats      = getInquiryStats();
$courses    = getAllActiveCourses();
$centres    = getPdo()->query('SELECT `id`, `centre_name`, `centre_code` FROM `centres` ORDER BY `centre_name` ASC')->fetchAll();

$flashOk  = !empty($_GET['reopened']) ? 'Student inquiry reopened and moved back to Pending Student Inquiries.' : '';
$flashErr = trim((string)($_GET['error'] ?? ''));
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Rejected Students — ACESD Admin</title>
    <style>
        .inq-table th { font-size:.7rem; letter-spacing:.08em; text-transform:uppercase; color:#6b7280; background:#faf7ff; font-weight:700; }
        .inq-table td { vertical-align:middle; }
        .inq-table tr:last-child td { border-bottom:0; }
        .status-pill { display:inline-block; padding:4px 10px; border-radius:999px; font-size:.7rem; font-weight:700; }
        .pill-rejected { background:rgba(239,68,68,.12); color:#b91c1c; }
        .inq-avatar { width:36px; height:36px; border-radius:50%; object-fit:cover; background:linear-gradient(135deg,#9f1239,#e11d48); display:flex; align-items:center; justify-content:center; color:#fff; font-weight:800; font-size:.8rem; flex-shrink:0; }
        .course-chip { display:inline-block; background:#f3f4f6; color:#374151; border-radius:999px; padding:2px 8px; font-size:.67rem; font-weight:600; margin:2px 2px 2px 0; }
        .filter-form select, .filter-form input[type=text] { border:1px solid #e5e7eb; border-radius:10px; padding:9px 12px; font-size:.85rem; background:#fff; }
        .filter-form select:focus, .filter-form input:focus { outline:none; border-color:#0284c7; box-shadow:0 0 0 3px rgba(2,132,199,.15); }
        .pg-btn { display:inline-flex; align-items:center; justify-content:center; min-width:36px; height:36px; padding:0 10px; border-radius:8px; font-size:.8rem; font-weight:600; text-decoration:none; border:1px solid #e5e7eb; color:#374151; background:#fff; transition:all .2s; }
        .pg-btn:hover, .pg-btn.active { background:linear-gradient(135deg,#002d54,#0284c7); color:#fff; border-color:transparent; }
        .pg-btn.disabled { opacity:.4; pointer-events:none; }
        .card-field-label { display:none; }
        @media (max-width: 991.98px) {
            .glass-card-table { background:transparent !important; border:none !important; box-shadow:none !important; padding:0 !important; }
            .table-responsive-wrapper { overflow:visible !important; }
            .inq-table thead { display:none !important; }
            .inq-table, .inq-table tbody { display:block !important; width:100% !important; }
            .inq-table tbody { display:flex !important; flex-direction:column !important; gap:14px !important; }
            .inq-table tr.inq-row-card { display:grid !important; grid-template-columns:1fr 1fr !important; background:#fff !important; border:1px solid #fecaca !important; border-radius:16px !important; padding:16px !important; gap:10px 14px !important; position:relative !important; }
            .inq-table tr.inq-row-card > td { padding:0 !important; border:none !important; }
            .inq-td-student, .inq-td-courses, .inq-td-reason, .inq-td-actions { grid-column:1 / -1 !important; }
            .card-field-label { display:inline-block !important; font-size:.68rem; font-weight:700; text-transform:uppercase; color:#94a3b8; margin-right:6px; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase" style="letter-spacing:.08em;">Student Management</div>
            <h1 class="page-title">Rejected Student Inquiries</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="inquiries.php" style="padding:10px 18px;font-size:.85rem;border-radius:12px;text-decoration:none;border:1px solid #bae6fd;background:#f0f9ff;color:#0369a1;font-weight:600;display:inline-flex;align-items:center;gap:6px;">
                <i class="fas fa-inbox"></i> Pending Inquiries (<?= (int)$stats['Pending'] ?>)
            </a>
            <a href="index.php" class="btn-primary-grad-sm" style="padding:10px 20px;font-size:.85rem;border-radius:12px;text-decoration:none;">
                <i class="fas fa-users mr-1"></i> All Students
            </a>
        </div>
    </div>

    <?php if ($flashOk !== ''): ?>
        <div class="alert alert-success rounded-2xl flex flex-wrap items-center justify-between gap-2 mb-4" role="alert">
            <span><i class="fas fa-check-circle mr-1"></i> <?= e($flashOk) ?></span>
            <a href="inquiries.php" class="btn btn-sm btn-outline-success">Open Pending Inquiries</a>
        </div>
    <?php endif; ?>
    <?php if ($flashErr !== ''): ?>
        <div class="alert alert-danger rounded-2xl mb-4" role="alert"><i class="fas fa-exclamation-triangle mr-1"></i> <?= e($flashErr) ?></div>
    <?php endif; ?>

    <!-- Summary Strip -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-5">
        <div class="glass-card p-4 flex items-center justify-between">
            <div>
                <div class="text-xs font-semibold text-slate-500 uppercase">Rejected Inquiries</div>
                <div class="text-2xl font-extrabold text-rose-700 mt-1"><?= (int)$stats['Rejected'] ?></div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center text-lg"><i class="fas fa-user-times"></i></div>
        </div>
        <div class="glass-card p-4 flex items-center justify-between">
            <div>
                <div class="text-xs font-semibold text-slate-500 uppercase">Pending Review</div>
                <div class="text-2xl font-extrabold text-amber-600 mt-1"><?= (int)$stats['Pending'] ?></div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center text-lg"><i class="fas fa-clock"></i></div>
        </div>
        <div class="glass-card p-4 flex items-center justify-between">
            <div>
                <div class="text-xs font-semibold text-slate-500 uppercase">Accepted Students</div>
                <div class="text-2xl font-extrabold text-emerald-700 mt-1"><?= (int)$stats['Accepted'] ?></div>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg"><i class="fas fa-user-check"></i></div>
        </div>
    </div>

    <!-- Filters -->
    <div class="glass-card mb-4">
        <form method="GET" action="rejected.php" class="filter-form grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-4">
                <label class="text-xs font-semibold text-slate-500 mb-1 block">Search</label>
                <input type="text" name="search" value="<?= e($search) ?>" class="w-full" placeholder="Application no, name, mobile, email..." />
            </div>
            <div class="md:col-span-3">
                <label class="text-xs font-semibold text-slate-500 mb-1 block">Institute / Centre</label>
                <select name="centre_id" class="w-full">
                    <option value="0">All Institutes</option>
                    <?php foreach ($centres as $ct): ?>
                        <option value="<?= (int)$ct['id'] ?>" <?= $centreId === (int)$ct['id'] ? 'selected' : '' ?>>
                            <?= e($ct['centre_name']) ?> (<?= e($ct['centre_code'] ?? '') ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="text-xs font-semibold text-slate-500 mb-1 block">Course</label>
                <select name="course_id" class="w-full">
                    <option value="0">All Courses</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $courseId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-1">
                <label class="text-xs font-semibold text-slate-500 mb-1 block">Date</label>
                <select name="date_range" class="w-full">
                    <option value="all" <?= $dateRange === 'all' ? 'selected' : '' ?>>All</option>
                    <option value="today" <?= $dateRange === 'today' ? 'selected' : '' ?>>Today</option>
                    <option value="week" <?= $dateRange === 'week' ? 'selected' : '' ?>>Week</option>
                    <option value="month" <?= $dateRange === 'month' ? 'selected' : '' ?>>Month</option>
                </select>
            </div>
            <div class="md:col-span-2 flex gap-2">
                <button type="submit" class="btn-primary-grad-sm flex-1" style="padding:10px 14px;border-radius:10px;border:none;cursor:pointer;">Filter</button>
                <a href="rejected.php" class="pg-btn" style="padding:0 14px;">Reset</a>
            </div>
        </form>
    </div>

    <!-- Rejected Inquiries List -->
    <div class="glass-card glass-card-table">
        <?php if (empty($rows)): ?>
            <div class="py-12 text-center text-slate-400">
                <i class="fas fa-user-times text-4xl mb-3 block text-slate-300"></i>
                <div class="font-bold text-slate-600 text-base">No Rejected Inquiries Found</div>
                <div class="text-xs mt-1">Rejected student inquiries across institutes appear here with rejection notes and a 1-click Reopen action.</div>
            </div>
        <?php else: ?>
            <div class="table-responsive-wrapper overflow-x-auto">
                <table class="table inq-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Application &amp; Student</th>
                            <th>Institute &amp; Source</th>
                            <th>Courses</th>
                            <th>Rejection Reason</th>
                            <th>Rejected On</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row):
                            $initials  = strtoupper(mb_substr((string)$row['full_name'], 0, 1));
                            $reasonTxt = trim((string)($row['admin_notes'] ?? ''));
                            $rejDate   = !empty($row['reviewed_at']) ? date('d M Y, h:i A', strtotime((string)$row['reviewed_at'])) : date('d M Y', strtotime((string)$row['created_at']));
                            $revName   = trim((string)($row['reviewer_institute_username'] ?? $row['reviewer_name'] ?? ''));
                            $srcLabel  = ucfirst((string)($row['registration_source'] ?? 'self'));
                        ?>
                        <tr class="inq-row-card">
                            <td class="inq-td-student">
                                <div class="flex items-center gap-3">
                                    <?php if (!empty($row['profile_photo'])): ?>
                                        <img src="<?= e(resolveUploadUrl('student_photos', (string)$row['profile_photo'])) ?>" alt="" class="inq-avatar" />
                                    <?php else: ?>
                                        <div class="inq-avatar"><?= e($initials) ?></div>
                                    <?php endif; ?>
                                    <div>
                                        <div class="font-mono text-xs font-bold text-rose-700"><?= e($row['application_no']) ?></div>
                                        <div class="font-bold text-slate-900 text-sm"><?= e($row['full_name']) ?></div>
                                        <div class="text-xs text-slate-500"><?= e($row['mobile']) ?> &bull; <?= e($row['email']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="card-field-label">Institute:</span>
                                <div class="text-xs font-semibold text-slate-800"><?= e($row['centre_name'] ?? 'Main / Unassigned') ?></div>
                                <?php if (!empty($row['centre_code'])): ?>
                                    <div class="font-mono text-[11px] text-sky-700"><?= e($row['centre_code']) ?></div>
                                <?php endif; ?>
                                <span class="badge bg-indigo-50 text-indigo-700 mt-1 text-[11px]"><?= e($srcLabel) ?></span>
                            </td>
                            <td class="inq-td-courses">
                                <span class="card-field-label">Courses:</span>
                                <?php foreach ($row['courses'] ?? [] as $c): ?>
                                    <span class="course-chip"><?= e($c['name']) ?></span>
                                <?php endforeach; ?>
                            </td>
                            <td class="inq-td-reason">
                                <span class="card-field-label">Reason:</span>
                                <div class="text-xs text-rose-800 bg-rose-50 border border-rose-200 rounded-lg px-2.5 py-1.5 max-w-xs">
                                    <?= e($reasonTxt !== '' ? $reasonTxt : 'Rejected without specific note') ?>
                                </div>
                            </td>
                            <td>
                                <span class="card-field-label">Rejected:</span>
                                <div class="text-xs font-medium text-slate-700"><?= e($rejDate) ?></div>
                                <?php if ($revName !== ''): ?>
                                    <div class="text-[11px] text-slate-400">By <?= e($revName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="inq-td-actions text-end">
                                <?php if ($canManage): ?>
                                    <form method="POST" action="rejected.php" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                        <input type="hidden" name="action" value="reopen" />
                                        <input type="hidden" name="inquiry_id" value="<?= (int)$row['id'] ?>" />
                                        <button type="submit" class="btn btn-sm btn-outline-warning" style="border-radius:10px;font-weight:600;">
                                            <i class="fas fa-undo mr-1"></i> Reopen Inquiry
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="status-pill pill-rejected">Rejected</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
            <div class="flex flex-wrap items-center justify-between gap-2 mt-4 pt-3 border-t border-slate-100 text-xs text-slate-500">
                <div>Showing page <?= $page ?> of <?= $totalPages ?> (<?= $total ?> total rejected inquiries)</div>
                <div class="flex gap-1">
                    <?php
                    $qsBase = ['search' => $search, 'course_id' => $courseId, 'centre_id' => $centreId, 'date_range' => $dateRange, 'limit' => $limit];
                    for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++):
                        $url = 'rejected.php?' . http_build_query($qsBase + ['page' => $p]);
                    ?>
                        <a href="<?= e($url) ?>" class="pg-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
                    <?php endfor; ?>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
