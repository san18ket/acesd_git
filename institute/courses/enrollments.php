<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 25;
$status = trim((string)($_GET['status'] ?? 'all'));
$search = trim((string)($_GET['search'] ?? ''));

$list = listInstituteEnrollments(INSTITUTE_CENTRE_ID, ['status' => $status, 'search' => $search], $page, $limit);
$rows = $list['rows'];
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Course Enrollments — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap justify-between items-center gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Course Management</div>
            <h1 class="page-title">Course Enrollments (<?= (int)$list['total'] ?>)</h1>
        </div>
        <a href="<?= e(instituteUrl('courses/completion.php')) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">Mark Course Completion</a>
    </div>

    <div class="glass-card">
        <?php if (empty($rows)): ?>
            <div class="py-10 text-center text-slate-500">No enrollments found.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle text-xs">
                    <thead><tr><th>Student ID</th><th>Student</th><th>Course</th><th>Enrollment No.</th><th>Batch</th><th>Joining Date</th><th>Training Status</th><th>Certification</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="font-mono font-bold"><?= e($r['student_code']) ?></td>
                            <td><a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['student_db_id'])) ?>"><?= e($r['student_name']) ?></a></td>
                            <td><?= e($r['course_title']) ?></td>
                            <td class="font-mono"><?= e($r['enrollment_no'] ?? '') ?></td>
                            <td><?= e($r['batch_name'] ?: '—') ?></td>
                            <td><?= !empty($r['created_at']) ? e(date('Y-m-d', strtotime((string)$r['created_at']))) : e($r['registration_date'] ?? '') ?></td>
                            <td><span class="badge bg-slate-100 text-slate-800"><?= e(ucfirst((string)$r['sc_status'])) ?></span></td>
                            <td><?= !empty($r['issued_certificate_id']) ? '<span class="badge bg-emerald-100 text-emerald-800">' . e($r['issued_certificate_id']) . '</span>' : (!empty($r['cert_req_no']) ? e($r['cert_req_no']) . ' (' . e($r['cert_req_status']) . ')' : 'Pending') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
