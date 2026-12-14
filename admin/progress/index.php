<?php
$requiredPermission = 'progress_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_lesson_state') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('prog_error', 'Invalid CSRF security token.');
        redirect('index.php');
    }
    $accountId = (int)($_POST['account_id'] ?? 0);
    $lessonId  = (int)($_POST['lesson_id'] ?? 0);
    $state     = trim((string)($_POST['target_state'] ?? ''));
    $adminId   = (int)($_SESSION['admin_id'] ?? 0);

    $res = adminUpdateLessonProgress($accountId, $lessonId, $state, $adminId);
    flashSet($res['success'] ? 'prog_success' : 'prog_error', (string)$res['message']);
    redirect('index.php?account_id=' . $accountId . '&course_id=' . (int)($_POST['course_id'] ?? 0));
}

$page       = max(1, (int)($_GET['page'] ?? 1));
$limit      = 20;
$search     = trim((string)($_GET['search'] ?? ''));
$courseId   = (int)($_GET['course_id'] ?? 0);
$compState  = trim((string)($_GET['completion_state'] ?? 'all'));

$list = listLearningProgressAdmin([
    'search'           => $search,
    'course_id'        => $courseId,
    'completion_state' => $compState,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));
$courses    = getAllCourses();

$inspectAccountId = (int)($_GET['account_id'] ?? 0);
$inspectCourseId  = (int)($_GET['inspect_course_id'] ?? $_GET['course_id'] ?? 0);
$inspectSummary   = ($inspectAccountId > 0 && $inspectCourseId > 0)
    ? getCourseProgressSummary($inspectAccountId, $inspectCourseId)
    : null;

$flashSuccess = flashGet('prog_success');
$flashError   = flashGet('prog_error');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex justify-between items-center flex-wrap gap-3">
        <div>
            <div class="text-xs text-slate-500 font-semibold uppercase" style="letter-spacing:.08em;">Student Management</div>
            <h1 class="page-title">Learning Progress Tracker (<?= number_format($total) ?>)</h1>
        </div>
        <a href="<?= e(adminUrl('enrollments/index.php')) ?>" class="btn-outline-grad">Enrollments</a>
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

    <?php if ($inspectSummary !== null): ?>
        <div class="glass-card mb-6">
            <div class="flex justify-between items-center mb-3 flex-wrap gap-2">
                <div>
                    <h6 class="font-bold text-sm text-[#082038] mb-0">
                        Detailed Lesson Breakdown (<?= (int)$inspectSummary['completed_required_lessons'] ?> / <?= (int)$inspectSummary['total_required_lessons'] ?> required &bull; <?= (int)$inspectSummary['progress_percent'] ?>%)
                    </h6>
                </div>
                <a href="index.php" class="btn btn-sm btn-outline-secondary">Close Breakdown</a>
            </div>
            <?php if (empty($inspectSummary['lesson_states'])): ?>
                <p class="text-xs text-slate-400 italic mb-0">This course has no published modules/lessons yet.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="table w-full text-xs">
                        <thead>
                            <tr>
                                <th>Module</th>
                                <th>Lesson</th>
                                <th>Required</th>
                                <th>Current State</th>
                                <th>Last Accessed</th>
                                <th class="text-right">Override State</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($inspectSummary['lesson_states'] as $ls): ?>
                                <tr>
                                    <td><?= e($ls['module_title']) ?></td>
                                    <td class="font-semibold"><?= e($ls['title']) ?></td>
                                    <td><?= $ls['is_required'] ? 'Yes' : 'Optional' ?></td>
                                    <td><span class="badge <?= $ls['status'] === 'completed' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-700' ?>"><?= e($ls['status']) ?></span></td>
                                    <td><?= e($ls['last_accessed_at'] ?: '-') ?></td>
                                    <td class="text-right">
                                        <form method="POST" class="inline-flex gap-1 items-center">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="update_lesson_state" />
                                            <input type="hidden" name="account_id" value="<?= $inspectAccountId ?>" />
                                            <input type="hidden" name="course_id" value="<?= $inspectCourseId ?>" />
                                            <input type="hidden" name="lesson_id" value="<?= (int)$ls['lesson_id'] ?>" />
                                            <select name="target_state" class="form-select !py-1 !text-xs">
                                                <option value="completed" <?= $ls['status'] === 'completed' ? 'selected' : '' ?>>completed</option>
                                                <option value="started" <?= $ls['status'] === 'started' ? 'selected' : '' ?>>started</option>
                                                <option value="not_started" <?= $ls['status'] === 'not_started' ? 'selected' : '' ?>>not_started</option>
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-primary-grad !py-1">Save</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="glass-card mb-4">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-5">
                <label class="form-label">Search Student / Course</label>
                <input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Student name, code, account email, course..." />
            </div>
            <div class="md:col-span-3">
                <label class="form-label">Course</label>
                <select name="course_id" class="form-select">
                    <option value="0">All Courses</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $courseId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="form-label">Completion</label>
                <select name="completion_state" class="form-select">
                    <option value="all" <?= $compState === 'all' ? 'selected' : '' ?>>All States</option>
                    <option value="completed" <?= $compState === 'completed' ? 'selected' : '' ?>>Completed (100%)</option>
                    <option value="in_progress" <?= $compState === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                    <option value="not_started" <?= $compState === 'not_started' ? 'selected' : '' ?>>Not Started</option>
                </select>
            </div>
            <div class="md:col-span-2 flex gap-1">
                <button type="submit" class="btn-primary-grad flex-1 justify-center"><i class="fas fa-search"></i> Filter</button>
                <?php if ($search !== '' || $courseId > 0 || $compState !== 'all'): ?>
                    <a href="index.php" class="btn-outline-grad"><i class="fas fa-times"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="glass-card">
        <div class="overflow-x-auto">
            <table class="table w-full text-sm">
                <thead>
                    <tr>
                        <th>Student / Account</th>
                        <th>Course</th>
                        <th>Required Lessons</th>
                        <th>Progress %</th>
                        <th>Certification</th>
                        <th class="text-right">Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-10 text-slate-400">No enrolled students found matching your filter.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td>
                                    <div class="font-bold text-slate-800"><?= e($row['full_name']) ?></div>
                                    <div class="text-xs text-slate-500 font-mono">
                                        <?= e($row['student_code']) ?>
                                        <?= !empty($row['account_code']) ? (' &bull; ' . e($row['account_code'])) : ' &bull; No web account linked' ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="font-semibold"><?= e($row['course_title']) ?></div>
                                    <div class="text-xs text-slate-500"><?= e($row['course_code']) ?></div>
                                </td>
                                <td class="text-xs">
                                    <strong><?= (int)$row['completed_required'] ?></strong> / <?= (int)$row['total_required'] ?>
                                </td>
                                <td>
                                    <div class="flex items-center gap-2">
                                        <div class="w-24 h-2 bg-slate-200 rounded-full overflow-hidden">
                                            <div class="h-full bg-[#0284c7]" style="width: <?= (int)$row['progress_percent'] ?>%"></div>
                                        </div>
                                        <span class="font-bold text-xs"><?= (int)$row['progress_percent'] ?>%</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge <?= ($row['certification_status'] ?? '') === 'certified' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' ?>">
                                        <?= e($row['certification_status'] ?? 'not_certified') ?>
                                    </span>
                                </td>
                                <td class="text-right">
                                    <?php if (!empty($row['account_id'])): ?>
                                        <a href="?account_id=<?= (int)$row['account_id'] ?>&inspect_course_id=<?= (int)$row['course_id'] ?>" class="btn btn-sm btn-outline-secondary">Inspect Lessons</a>
                                    <?php else: ?>
                                        <span class="text-xs text-slate-400 italic">Account unlinked</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($totalPages > 1): ?>
            <div class="flex justify-between items-center mt-4 pt-3 border-t border-slate-100 text-xs">
                <span class="text-slate-500">Page <?= $page ?> of <?= $totalPages ?></span>
                <div class="flex gap-1">
                    <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                        <a href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&course_id=<?= $courseId ?>&completion_state=<?= urlencode($compState) ?>" class="btn btn-sm <?= $p === $page ? 'btn-primary-grad' : 'btn-outline-secondary' ?>"><?= $p ?></a>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
    <script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
</body>
</html>
