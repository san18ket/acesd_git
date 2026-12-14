<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$pdo = getPdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('certificates/request.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_creq_err', 'Security token invalid or expired.');
    } else {
        $scIds = array_map('intval', (array)($_POST['student_course_ids'] ?? []));
        $res   = submitCertificateRequests(
            INSTITUTE_CENTRE_ID,
            $scIds,
            ['remarks' => trim((string)($_POST['remarks'] ?? ''))],
            INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
            INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
        );
        if (!empty($res['success'])) {
            $cnt = count((array)($res['created'] ?? []));
            $msg = $cnt . ' certificate request(s) submitted successfully.';
            if (!empty($res['errors'])) {
                $msg .= ' Note: ' . implode(' | ', (array)$res['errors']);
            }
            flashSet('inst_creq_ok', $msg);
            header('Location: ' . instituteUrl('certificates/requests.php'));
            exit;
        }
        flashSet('inst_creq_err', (string)($res['message'] ?? 'Unable to submit certificate requests.'));
    }
    header('Location: ' . instituteUrl('certificates/request.php'));
    exit;
}

// Completed enrollments belonging to THIS institute with no active/issued certificate request
$stmt = $pdo->prepare("
    SELECT sc.`id` AS `student_course_id`, sc.`enrollment_no`, DATE(sc.`completed_at`) AS `completion_date`, sc.`completion_grade`,
           s.`student_id` AS `student_code`, COALESCE(NULLIF(s.`full_name`, ''), s.`name`) AS `student_name`,
           COALESCE(NULLIF(c.`title`, ''), c.`name`) AS `course_title`, c.`course_code`, c.`certification_fee`
    FROM `student_courses` sc
    INNER JOIN `students` s ON s.`id` = sc.`student_id`
    INNER JOIN `courses` c ON c.`id` = sc.`course_id`
    LEFT JOIN `certificate_requests` cr
      ON cr.`student_course_id` = sc.`id`
      AND cr.`status` IN ('pending', 'under_review', 'correction_required', 'approved', 'issued')
    WHERE sc.`centre_id` = :cid
      AND sc.`status` = 'completed'
      AND sc.`completed_at` IS NOT NULL
      AND cr.`id` IS NULL
    ORDER BY sc.`completed_at` DESC, sc.`id` DESC
");
$stmt->execute([':cid' => INSTITUTE_CENTRE_ID]);
$eligible = $stmt->fetchAll();

$flashOk  = flashGet('inst_creq_ok');
$flashErr = flashGet('inst_creq_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Request Certificate — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap justify-between items-center gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Certificate Management</div>
            <h1 class="page-title">Request Official ACESD Certificates</h1>
        </div>
        <a href="<?= e(instituteUrl('certificates/requests.php')) ?>" class="btn btn-sm btn-outline-primary">View Submitted Requests</a>
    </div>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="glass-card">
        <?php if (empty($eligible)): ?>
            <div class="py-10 text-center text-slate-500">
                No completed enrollments are awaiting certificate request submission.
                <div class="mt-2"><a href="<?= e(instituteUrl('courses/completion.php')) ?>" class="btn btn-sm btn-outline-primary">Mark Course Completion</a></div>
            </div>
        <?php else: ?>
            <form method="POST">
                <?= instituteCsrfField() ?>
                <div class="table-responsive mb-3">
                    <table class="table align-middle text-xs">
                        <thead>
                            <tr>
                                <th><input type="checkbox" id="chkAll" onchange="document.querySelectorAll('.req-chk').forEach(c => c.checked = this.checked)" /></th>
                                <th>Student &amp; ID</th>
                                <th>Course &amp; Enroll No.</th>
                                <th>Centre Code</th>
                                <th>Completion Date &amp; Grade</th>
                                <th class="text-end">Certification Fee</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($eligible as $el): ?>
                            <tr>
                                <td><input type="checkbox" name="student_course_ids[]" value="<?= (int)$el['student_course_id'] ?>" class="req-chk form-check-input" /></td>
                                <td>
                                    <div class="font-bold"><?= e($el['student_name']) ?></div>
                                    <div class="font-mono text-sky-700"><?= e($el['student_code']) ?></div>
                                </td>
                                <td>
                                    <div class="font-semibold"><?= e($el['course_title']) ?></div>
                                    <div class="font-mono text-slate-500"><?= e($el['enrollment_no'] ?? '') ?></div>
                                </td>
                                <td class="font-mono"><?= e($__instCentre['centre_code'] ?? '') ?></td>
                                <td><?= e($el['completion_date']) ?> (<?= e($el['completion_grade'] ?: '—') ?>)</td>
                                <td class="text-end font-mono font-bold">&#8377;<?= number_format((float)$el['certification_fee'], 2) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                    <div class="md:col-span-8">
                        <label class="form-label text-xs font-bold">Additional Remarks (Optional)</label>
                        <input type="text" name="remarks" maxlength="500" class="form-control" placeholder="Notes for ACESD certification review team..." />
                    </div>
                    <div class="md:col-span-4">
                        <button type="submit" <?= instituteIsReadOnly() ? 'disabled' : '' ?> class="btn btn-primary w-full" style="background:#002d54;border-color:#002d54;">
                            <i class="fas fa-paper-plane mr-1"></i> Submit Selected Certificate Requests
                        </button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
