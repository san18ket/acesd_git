<?php
$requiredPermission = 'enrollments_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('enr_error', 'Invalid CSRF security token.');
        redirect('index.php');
    }

    $action  = trim((string)($_POST['action'] ?? ''));
    $adminId = (int)($_SESSION['admin_id'] ?? 0);

    if ($action === 'manual_enroll') {
        $stuId = (int)($_POST['student_db_id'] ?? 0);
        $cid   = (int)($_POST['course_id'] ?? 0);
        $regNo = trim((string)($_POST['registration_no'] ?? ''));
        $enrNo = trim((string)($_POST['enrollment_no'] ?? ''));
        $res   = grantCourseEnrollment($stuId, $cid, 'manual', null, $regNo, $enrNo);
        if (!empty($res['success']) && function_exists('logAdminActivity')) {
            logAdminActivity('enrollment_manual_grant', 'student_course', (int)($res['enrollment_id'] ?? 0), "Granted manual enrollment for student #{$stuId} in course #{$cid}.", $adminId);
        }
        flashSet($res['success'] ? 'enr_success' : 'enr_error', (string)$res['message']);
    } elseif ($action === 'set_status') {
        $eid    = (int)($_POST['enrollment_id'] ?? 0);
        $status = trim((string)($_POST['new_status'] ?? ''));
        $res    = setEnrollmentStatus($eid, $status, $adminId);
        flashSet($res['success'] ? 'enr_success' : 'enr_error', (string)$res['message']);
    }

    redirect('index.php');
}

$page       = max(1, (int)($_GET['page'] ?? 1));
$limit      = 20;
$search     = trim((string)($_GET['search'] ?? ''));
$courseId   = (int)($_GET['course_id'] ?? 0);
$source     = trim((string)($_GET['source'] ?? 'all'));
$status     = trim((string)($_GET['status'] ?? 'all'));
$list       = listEnrollmentsAdmin([
    'search'    => $search,
    'course_id' => $courseId,
    'source'    => $source === 'all' ? '' : $source,
    'status'    => $status === 'all' ? '' : $status,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$courses = getAllCourses();
$pdo = getPdo();
$allStudents = $pdo->query('SELECT `id`, `student_id`, `full_name` FROM `students` ORDER BY `id` DESC LIMIT 200')->fetchAll();

$flashSuccess = flashGet('enr_success');
$flashError   = flashGet('enr_error');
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
            <h1 class="page-title">Course Enrollments (<?= number_format($total) ?>)</h1>
        </div>
        <a href="<?= e(adminUrl('progress/index.php')) ?>" class="btn-outline-grad">
            <i class="fas fa-tasks mr-1"></i> Learning Progress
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

    <div class="glass-card mb-4">
        <h6 class="font-bold text-sm text-[#082038] mb-3"><i class="fas fa-user-plus mr-2 text-[#0284c7]"></i> Manual Course Enrollment</h6>
        <form method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="manual_enroll" />
            <div class="md:col-span-4">
                <label class="form-label">Student <span class="text-red-600">*</span></label>
                <select name="student_db_id" class="form-select" required>
                    <option value="">Select Student...</option>
                    <?php foreach ($allStudents as $stu): ?>
                        <option value="<?= (int)$stu['id'] ?>"><?= e($stu['student_id']) ?> &mdash; <?= e($stu['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-3">
                <label class="form-label">Course <span class="text-red-600">*</span></label>
                <select name="course_id" class="form-select" required>
                    <option value="">Select Course...</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int)$c['id'] ?>"><?= e($c['course_code']) ?> &mdash; <?= e($c['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="form-label">Reg. No (Opt)</label>
                <input type="text" name="registration_no" class="form-control" maxlength="100" />
            </div>
            <div class="md:col-span-2">
                <label class="form-label">Enroll. No (Opt)</label>
                <input type="text" name="enrollment_no" class="form-control" maxlength="100" />
            </div>
            <div class="md:col-span-1">
                <button type="submit" class="btn-primary-grad w-full justify-center">Enroll</button>
            </div>
        </form>
    </div>

    <div class="glass-card mb-4">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-4">
                <label class="form-label">Search</label>
                <input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Student name, ID, course..." />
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
                <label class="form-label">Source</label>
                <select name="source" class="form-select">
                    <option value="all" <?= $source === 'all' ? 'selected' : '' ?>>All Sources</option>
                    <option value="manual" <?= $source === 'manual' ? 'selected' : '' ?>>Manual</option>
                    <option value="inquiry" <?= $source === 'inquiry' ? 'selected' : '' ?>>Inquiry</option>
                    <option value="sandbox_order" <?= $source === 'sandbox_order' ? 'selected' : '' ?>>Sandbox Order</option>
                    <option value="order" <?= $source === 'order' ? 'selected' : '' ?>>Live Order</option>
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Status</option>
                    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                    <option value="revoked" <?= $status === 'revoked' ? 'selected' : '' ?>>Revoked</option>
                </select>
            </div>
            <div class="md:col-span-1 flex gap-1">
                <button type="submit" class="btn-primary-grad flex-1 justify-center"><i class="fas fa-search"></i></button>
                <?php if ($search !== '' || $courseId > 0 || $source !== 'all' || $status !== 'all'): ?>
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
                        <th>Student</th>
                        <th>Course</th>
                        <th>Source / Order</th>
                        <th>Access Status</th>
                        <th>Certification</th>
                        <th class="text-right">Controls</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-10 text-slate-400">No enrollments match your criteria.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $st = (string)$row['status'];
                            $stBadge = match ($st) {
                                'active' => 'bg-emerald-100 text-emerald-700',
                                'suspended' => 'bg-amber-100 text-amber-800',
                                default => 'bg-red-100 text-red-700',
                            };
                            ?>
                            <tr>
                                <td>
                                    <div class="font-bold text-slate-800"><?= e($row['full_name']) ?></div>
                                    <div class="text-xs font-mono text-[#0369a1]"><?= e($row['student_code']) ?></div>
                                </td>
                                <td>
                                    <div class="font-semibold text-slate-800"><?= e($row['course_title']) ?></div>
                                    <div class="text-xs text-slate-500"><?= e($row['course_code']) ?></div>
                                </td>
                                <td>
                                    <span class="badge bg-slate-100 text-slate-700"><?= e(str_replace('_', ' ', (string)($row['enrollment_source'] ?? 'manual'))) ?></span>
                                    <?php if (!empty($row['order_ref'])): ?>
                                        <div class="text-xs font-mono text-amber-700 mt-0.5"><?= e($row['order_ref']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge <?= $stBadge ?>"><?= e($st) ?></span></td>
                                <td>
                                    <span class="badge <?= ($row['certification_status'] ?? '') === 'certified' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' ?>">
                                        <?= e($row['certification_status'] ?? 'not_certified') ?>
                                    </span>
                                </td>
                                <td class="text-right">
                                    <div class="inline-flex gap-1">
                                        <?php if ($st !== 'active'): ?>
                                            <form method="POST" class="inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="set_status" />
                                                <input type="hidden" name="enrollment_id" value="<?= (int)$row['id'] ?>" />
                                                <input type="hidden" name="new_status" value="active" />
                                                <button type="submit" class="btn btn-sm bg-emerald-600 text-white">Reactivate</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($st === 'active'): ?>
                                            <form method="POST" class="inline" onsubmit="return confirm('Suspend course access?');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="set_status" />
                                                <input type="hidden" name="enrollment_id" value="<?= (int)$row['id'] ?>" />
                                                <input type="hidden" name="new_status" value="suspended" />
                                                <button type="submit" class="btn btn-sm bg-amber-600 text-white">Suspend</button>
                                            </form>
                                            <form method="POST" class="inline" onsubmit="return confirm('Revoke course access?');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="set_status" />
                                                <input type="hidden" name="enrollment_id" value="<?= (int)$row['id'] ?>" />
                                                <input type="hidden" name="new_status" value="revoked" />
                                                <button type="submit" class="btn btn-sm bg-red-600 text-white">Revoke</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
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
                        <a href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&course_id=<?= $courseId ?>&source=<?= urlencode($source) ?>&status=<?= urlencode($status) ?>" class="btn btn-sm <?= $p === $page ? 'btn-primary-grad' : 'btn-outline-secondary' ?>"><?= $p ?></a>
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
