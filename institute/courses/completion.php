<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('courses/completion.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_comp_err', 'Security token invalid or expired.');
    } else {
        $scId = (int)($_POST['student_course_id'] ?? 0);
        $res  = markInstituteCourseCompleted(
            INSTITUTE_CENTRE_ID,
            $scId,
            $_POST,
            INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
            INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
        );
        flashSet(!empty($res['success']) ? 'inst_comp_ok' : 'inst_comp_err', (string)($res['message'] ?? 'Updated.'));
    }
    header('Location: ' . instituteUrl('courses/completion.php'));
    exit;
}

$activeList = listInstituteEnrollments(INSTITUTE_CENTRE_ID, ['status' => 'active'], 1, 100);
$rows       = $activeList['rows'];
$flashOk    = flashGet('inst_comp_ok');
$flashErr   = flashGet('inst_comp_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Course Completion — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap justify-between items-center gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Course Management</div>
            <h1 class="page-title">Mark Student Course Completion</h1>
        </div>
        <a href="<?= e(instituteUrl('certificates/request.php')) ?>" class="btn btn-sm btn-outline-primary">Proceed to Certificate Request &rarr;</a>
    </div>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="glass-card">
        <p class="text-xs text-slate-600 mb-3">
            Mark an active student enrollment as completed with completion date and assessment grade. Official student certificates can then be requested and are issued solely by ACESD Administration.
        </p>
        <?php if (empty($rows)): ?>
            <div class="py-10 text-center text-slate-500">No active enrollments pending completion.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle text-xs">
                    <thead><tr><th>Student</th><th>Course &amp; Enrollment No.</th><th>Joined</th><th>Completion Entry</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                        <tr>
                            <td>
                                <div class="font-bold"><?= e($r['student_name']) ?></div>
                                <div class="font-mono text-sky-700"><?= e($r['student_code']) ?></div>
                            </td>
                            <td>
                                <div class="font-semibold"><?= e($r['course_title']) ?></div>
                                <div class="font-mono text-slate-500"><?= e($r['enrollment_no'] ?? '') ?></div>
                            </td>
                            <td><?= e($r['enrollment_date']) ?></td>
                            <td>
                                <form method="POST" class="flex flex-wrap items-center gap-2">
                                    <?= instituteCsrfField() ?>
                                    <input type="hidden" name="student_course_id" value="<?= (int)$r['student_course_id'] ?>" />
                                    <input type="date" name="completion_date" value="<?= e(date('Y-m-d')) ?>" required class="form-control form-control-sm" style="width:135px;" />
                                    <input type="text" name="grade" maxlength="20" placeholder="Grade (e.g. A+)" class="form-control form-control-sm" style="width:105px;" />
                                    <input type="text" name="remarks" maxlength="200" placeholder="Remarks" class="form-control form-control-sm" style="width:140px;" />
                                    <button type="submit" <?= instituteIsReadOnly() ? 'disabled' : '' ?> class="btn btn-sm btn-success">Mark Completed</button>
                                </form>
                            </td>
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
