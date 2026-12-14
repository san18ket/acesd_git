<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$studentDbId = (int)($_GET['id'] ?? 0);
$scoped      = $studentDbId > 0 ? getInstituteStudentScoped(INSTITUTE_CENTRE_ID, $studentDbId) : null;
if (!$scoped) {
    http_response_code(403);
    exit('Student record not found under your Authorized Training Institute.');
}

$student     = $scoped;
$enrollments = (array)($scoped['institute_enrollments'] ?? []);
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title><?= e($student['full_name']) ?> — Institute Student Profile</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Student Profile</div>
            <h1 class="page-title"><?= e($student['full_name']) ?></h1>
        </div>
        <a href="<?= e(instituteUrl('students/index.php')) ?>" class="btn btn-sm btn-outline-secondary">&larr; Back to Students</a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
        <div class="glass-card">
            <div class="flex items-center gap-3 mb-3">
                <?php if (!empty($student['profile_photo'])): ?>
                    <img src="<?= e(instituteUrl('students/photo.php?id=' . (int)$student['id'])) ?>" alt="Photo" style="width:64px;height:64px;border-radius:14px;object-fit:cover;" />
                <?php else: ?>
                    <div class="rounded-xl bg-sky-100 text-sky-800 flex items-center justify-center font-bold text-xl" style="width:64px;height:64px;">
                        <?= e(strtoupper(mb_substr((string)$student['full_name'], 0, 1))) ?>
                    </div>
                <?php endif; ?>
                <div>
                    <div class="font-mono font-bold text-sky-700"><?= e($student['student_id']) ?></div>
                    <div class="text-xs text-slate-500">Gender: <?= e($student['gender'] ?? '—') ?> | DOB: <?= e($student['date_of_birth'] ?? '—') ?></div>
                </div>
            </div>
            <dl class="text-xs space-y-1.5">
                <div><dt class="text-slate-500">Mobile:</dt><dd class="font-semibold"><?= e($student['mobile'] ?? '—') ?></dd></div>
                <div><dt class="text-slate-500">Email:</dt><dd class="font-semibold"><?= e($student['email'] ?? '—') ?></dd></div>
                <div><dt class="text-slate-500">Address:</dt><dd><?= e($student['address'] ?? '—') ?></dd></div>
            </dl>
        </div>

        <div class="glass-card lg:col-span-2">
            <h5 class="font-bold text-sm mb-3">Enrollments at <?= e($__instCentre['centre_name']) ?></h5>
            <div class="table-responsive">
                <table class="table align-middle text-xs">
                    <thead><tr><th>Course</th><th>Enrollment No.</th><th>Source</th><th>Training Status</th><th>Certificate</th></tr></thead>
                    <tbody>
                        <?php foreach ($enrollments as $eRow): ?>
                        <tr>
                            <td class="font-semibold"><?= e($eRow['course_title']) ?> (<?= e($eRow['course_code']) ?>)</td>
                            <td class="font-mono"><?= e($eRow['enrollment_no'] ?? '') ?></td>
                            <td><?= e(ucfirst((string)($eRow['registration_source'] ?? 'self'))) ?></td>
                            <td>
                                <?= e(ucfirst((string)$eRow['status'])) ?>
                                <?php if (!empty($eRow['completion_grade'])): ?> — Grade: <strong><?= e($eRow['completion_grade']) ?></strong><?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($eRow['issued_cert_code'])): ?>
                                    <span class="badge bg-emerald-100 text-emerald-800 font-mono">
                                        <?= e($eRow['issued_cert_code']) ?>
                                    </span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
