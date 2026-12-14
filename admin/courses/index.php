<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 15;
$search = trim((string)($_GET['search'] ?? ''));
$status = trim((string)($_GET['status'] ?? 'all'));

$list       = listCoursesAdmin(['search' => $search, 'status' => $status], $page, $limit);
$courses    = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$flashSuccess = flashGet('courses_success');
$flashError   = flashGet('courses_error');
$csrf         = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <style>
        .course-thumb { width: 54px; height: 40px; border-radius: 8px; object-fit: cover; border: 1px solid #e2e8f0; background: #f8fafc; }
        .code-pill { font-family: monospace; font-size: .78rem; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 3px 9px; border-radius: 6px; }
        .order-pill { font-size: .78rem; font-weight: 700; background: #f1f5f9; color: #334155; padding: 3px 9px; border-radius: 6px; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex justify-between items-center flex-wrap gap-3">
        <div>
            <div class="text-xs text-slate-500 font-semibold uppercase" style="letter-spacing:.08em;">Courses Management</div>
            <h1 class="page-title">All Courses (<?= number_format($total) ?>)</h1>
        </div>
        <a href="add.php" class="btn-primary-grad">
            <i class="fas fa-plus"></i> Add Course
        </a>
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

    <!-- Search & Filter -->
    <div class="glass-card">
        <form method="GET" class="filter-form grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
            <div class="md:col-span-6">
                <input type="text" name="search" class="form-control" placeholder="Search by course title or course code..." value="<?= e($search) ?>" />
            </div>
            <div class="md:col-span-3">
                <select name="status" class="form-select">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="1" <?= $status === '1' ? 'selected' : '' ?>>Active (Visible on Home)</option>
                    <option value="0" <?= $status === '0' ? 'selected' : '' ?>>Hidden / Archived</option>
                </select>
            </div>
            <div class="md:col-span-3 flex gap-2">
                <button type="submit" class="btn btn-primary flex-1" style="background:#002d54;border-color:#002d54;">
                    <i class="fas fa-search mr-1"></i> Filter
                </button>
                <a href="index.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Courses Table -->
    <div class="glass-card !p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th class="!pl-6">Course Code</th>
                        <th>Title</th>
                        <th>Duration</th>
                        <th>Display Order</th>
                        <th>Status</th>
                        <th class="!text-right !pr-6">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($courses)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-12 text-slate-500">
                            <i class="fas fa-graduation-cap text-2xl mb-2 block opacity-50"></i>
                            No courses found. <a href="add.php" class="text-[#0284c7] underline">Create a new course</a>.
                        </td>
                    </tr>
                <?php else: foreach ($courses as $c):
                    $cid      = (int)$c['id'];
                    $thumbUrl = !empty($c['thumbnail_path']) ? resolveUploadUrl('courses_thumbnails', (string)$c['thumbnail_path']) : '';
                    $isActive = (int)($c['status'] ?? 0) === 1;
                ?>
                    <tr>
                        <td class="!pl-6"><span class="code-pill"><?= e($c['course_code']) ?></span></td>
                        <td>
                            <div class="flex items-center gap-3">
                                <?php if ($thumbUrl): ?>
                                    <img src="<?= e($thumbUrl) ?>" alt="" class="course-thumb shrink-0" />
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-900"><?= e($c['title']) ?></div>
                                    <div class="text-xs text-slate-500 truncate" style="max-width:340px;"><?= e($c['short_description']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><span class="text-xs font-semibold"><?= e($c['duration']) ?></span></td>
                        <td><span class="order-pill">#<?= (int)$c['display_order'] ?></span></td>
                        <td>
                            <div class="flex items-center gap-2">
                                <label class="toggle-switch">
                                    <input type="checkbox" <?= $isActive ? 'checked' : '' ?> onchange="toggleCourseStatus(<?= $cid ?>, this)">
                                    <span class="toggle-slider"></span>
                                </label>
                                <span class="text-xs font-bold <?= $isActive ? 'text-emerald-600' : 'text-slate-500' ?>" id="status-lbl-<?= $cid ?>">
                                    <?= $isActive ? 'Active' : 'Hidden' ?>
                                </span>
                            </div>
                        </td>
                        <td class="text-right !pr-6">
                            <div class="inline-flex gap-1.5">
                                <a href="view.php?id=<?= $cid ?>" class="btn-action btn-view" title="View Course"><i class="fas fa-eye"></i></a>
                                <a href="edit.php?id=<?= $cid ?>" class="btn-action btn-edit" title="Edit Course"><i class="fas fa-pen"></i></a>
                                <form method="POST" action="delete.php" class="inline" onsubmit="return confirm('Archive this course (set status to Draft/Hidden)?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= $cid ?>">
                                    <button type="submit" class="btn-action btn-del" title="Archive Course"><i class="fas fa-archive"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
        <div class="flex justify-between items-center px-6 py-3 border-t border-slate-200 flex-wrap gap-2">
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

    <script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
    <script>
    const CSRF_TOKEN = <?= json_encode($csrf) ?>;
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
