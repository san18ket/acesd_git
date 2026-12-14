<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$page     = max(1, (int)($_GET['page'] ?? 1));
$limit    = 20;
$status   = trim((string)($_GET['status'] ?? 'all'));
$source   = trim((string)($_GET['source'] ?? 'all'));
$courseId = (int)($_GET['course_id'] ?? 0);
$search   = trim((string)($_GET['search'] ?? ''));

$filters = [
    'status'   => $status,
    'source'   => $source,
    'course_id'=> $courseId,
    'search'   => $search,
];

$list        = listInstituteEnrollments(INSTITUTE_CENTRE_ID, $filters, $page, $limit);
$rows        = $list['rows'];
$total       = $list['total'];
$totalPages  = max(1, (int)ceil($total / $limit));
$authCourses = getInstituteAuthorizedCourses(INSTITUTE_CENTRE_ID, false);

$titleLabel = match ($status) {
    'active'    => 'Active Students',
    'completed' => 'Completed Students',
    'certified' => 'Certified Students',
    default     => 'All Students',
};
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title><?= e($titleLabel) ?> — <?= e($__instCentre['centre_name'] ?? 'Institute Portal') ?></title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Student Management</div>
            <h1 class="page-title"><?= e($titleLabel) ?> (<?= (int)$total ?>)</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="<?= e(instituteUrl('students/register.php')) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;"><i class="fas fa-user-plus mr-1"></i> Register Student</a>
            <a href="<?= e(instituteUrl('students/bulk-register.php')) ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-file-csv mr-1"></i> Bulk CSV</a>
        </div>
    </div>

    <?php if ($okMsg = flashGet('inst_stu_ok')): ?>
        <div class="alert alert-success flex items-center gap-2 mb-4" role="alert"><i class="fas fa-check-circle"></i> <span><?= e($okMsg) ?></span></div>
    <?php endif; ?>
    <?php if ($errMsg = flashGet('inst_stu_err')): ?>
        <div class="alert alert-danger flex items-center gap-2 mb-4" role="alert"><i class="fas fa-exclamation-triangle"></i> <span><?= e($errMsg) ?></span></div>
    <?php endif; ?>

    <div class="glass-card mb-4">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <?php if (defined('INSTITUTE_ACTIVE_CONTEXT')): ?>
                <input type="hidden" name="ctx" value="<?= e(INSTITUTE_ACTIVE_CONTEXT) ?>" />
            <?php endif; ?>
            <div class="md:col-span-4"><input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Search student ID, name, mobile, enrollment no..." /></div>
            <div class="md:col-span-2">
                <select name="status" class="form-select">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active Training</option>
                    <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="certified" <?= $status === 'certified' ? 'selected' : '' ?>>Certified</option>
                </select>
            </div>
            <div class="md:col-span-2">
                <select name="source" class="form-select">
                    <option value="all" <?= $source === 'all' ? 'selected' : '' ?>>All Sources</option>
                    <option value="self" <?= $source === 'self' ? 'selected' : '' ?>>Self Registration</option>
                    <option value="institute" <?= $source === 'institute' ? 'selected' : '' ?>>Institute Registration</option>
                </select>
            </div>
            <div class="md:col-span-2">
                <select name="course_id" class="form-select">
                    <option value="0">All Courses</option>
                    <?php foreach ($authCourses as $ac): ?>
                    <option value="<?= (int)$ac['id'] ?>" <?= $courseId === (int)$ac['id'] ? 'selected' : '' ?>><?= e($ac['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-2 flex gap-2">
                <button type="submit" class="btn btn-primary flex-1" style="background:#002d54;border-color:#002d54;">Filter</button>
                <a href="<?= e(instituteUrl('students/index.php')) ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="glass-card">
        <?php if (empty($rows)): ?>
            <div class="py-10 text-center text-slate-500">No students match these filters for your institute.</div>
        <?php else: ?>
            <div class="table-responsive hidden md:block">
                <table class="table align-middle text-xs">
                    <thead>
                        <tr>
                            <th>Student ID &amp; Name</th>
                            <th>Course &amp; Enroll No.</th>
                            <th>Source</th>
                            <th>Training Status</th>
                            <th>Certificate</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $st = (string)$r['sc_status'];
                        ?>
                        <tr>
                            <td>
                                <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="font-bold text-slate-900 no-underline hover:text-sky-700"><?= e($r['student_name']) ?></a>
                                <div class="font-mono text-sky-700"><?= e($r['student_code']) ?> &bull; <?= e($r['mobile']) ?></div>
                            </td>
                            <td>
                                <div class="font-semibold"><?= e($r['course_title']) ?></div>
                                <div class="font-mono text-slate-500"><?= e($r['enrollment_no'] ?? '') ?> <?= !empty($r['batch_name']) ? '• ' . e($r['batch_name']) : '' ?></div>
                            </td>
                            <td><span class="badge bg-indigo-100 text-indigo-800"><?= e(ucfirst((string)($r['registration_source'] ?? 'self'))) ?></span></td>
                            <td>
                                <span class="badge <?= $st === 'certified' ? 'bg-emerald-100 text-emerald-800' : ($st === 'completed' ? 'bg-sky-100 text-sky-800' : 'bg-amber-100 text-amber-800') ?>">
                                    <?= e(ucfirst($st)) ?>
                                </span>
                                <?php if (!empty($r['completion_grade'])): ?>
                                    <div class="text-slate-600 mt-0.5">Grade: <strong><?= e($r['completion_grade']) ?></strong></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($r['issued_certificate_id'])): ?>
                                    <span class="font-mono font-bold text-emerald-700"><?= e($r['issued_certificate_id']) ?></span>
                                <?php elseif (!empty($r['cert_req_no'])): ?>
                                    <span class="font-mono text-sky-700"><?= e($r['cert_req_no']) ?> (<?= e($r['cert_req_status']) ?>)</span>
                                <?php else: ?>
                                    <span class="text-slate-400">Not Requested</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="inline-flex gap-1">
                                    <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="btn btn-sm btn-outline-primary">View</a>
                                    <?php if ($st === 'active' && !instituteIsReadOnly()): ?>
                                        <a href="<?= e(instituteUrl('courses/completion.php')) ?>" class="btn btn-sm btn-outline-success">Complete</a>
                                    <?php elseif ($st === 'completed' && empty($r['cert_req_no']) && !instituteIsReadOnly()): ?>
                                        <a href="<?= e(instituteUrl('certificates/request.php')) ?>" class="btn btn-sm btn-outline-info">Request Cert</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Cards -->
            <div class="grid gap-3 md:hidden">
                <?php foreach ($rows as $r): ?>
                <div class="border border-slate-200 rounded-2xl p-3 bg-white text-xs">
                    <div class="flex justify-between">
                        <span class="font-mono text-sky-700 font-bold"><?= e($r['student_code']) ?></span>
                        <span class="badge bg-slate-100 text-slate-800"><?= e(ucfirst((string)$r['sc_status'])) ?></span>
                    </div>
                    <div class="font-bold text-sm mt-1"><?= e($r['student_name']) ?></div>
                    <div class="text-slate-600"><?= e($r['course_title']) ?> (<?= e($r['enrollment_no'] ?? '') ?>)</div>
                    <div class="mt-2"><a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>" class="btn btn-sm btn-outline-primary w-full">View Profile</a></div>
                </div>
                <?php endforeach; ?>
            </div>
            <?= renderInstitutePagination('students/index.php', ['status' => $status, 'source' => $source, 'course_id' => $courseId, 'search' => $search], $page, $totalPages) ?>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
