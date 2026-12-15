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

    <?= renderListingPageHeader([
        'title'       => (string)$student['full_name'],
        'description' => 'Student Code: ' . (string)$student['student_id'] . ' | Course Enrollments & Credentials',
        'icon'        => 'fas fa-user-graduate',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('index.php')],
            ['label' => 'Students', 'url' => instituteUrl('students/index.php')],
            ['label' => (string)$student['full_name']],
        ],
        'actions'     => '<a href="' . e(instituteUrl('students/index.php')) . '" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back to Students</span></a>',
    ]) ?>
    <?= renderListingMobileHeader([
        'title'       => (string)$student['full_name'],
        'back_url'    => instituteUrl('students/index.php'),
        'show_search' => false,
    ]) ?>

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
            <div class="modern-table-container !mb-0 !p-2">
                <table class="modern-table">
                    <thead><tr><th>Course</th><th>Enrollment No.</th><th class="col-priority-3">Source</th><th>Training Status</th><th>Certificate</th></tr></thead>
                    <tbody>
                        <?php foreach ($enrollments as $eRow): ?>
                        <tr>
                            <td class="font-semibold" title="<?= e($eRow['course_title'] . ' (' . $eRow['course_code'] . ')') ?>"><?= e($eRow['course_title']) ?></td>
                            <td class="font-mono text-xs"><?= e($eRow['enrollment_no'] ?? '') ?></td>
                            <td class="col-priority-3 text-xs"><?= e(ucfirst((string)($eRow['registration_source'] ?? 'self'))) ?></td>
                            <td title="<?= !empty($eRow['completion_grade']) ? 'Grade: ' . e($eRow['completion_grade']) : '' ?>">
                                <span class="cust-toggle-pill <?= $eRow['status'] === 'certified' ? 'is-active' : ($eRow['status'] === 'completed' ? 'is-info' : 'is-warning') ?>">
                                    <?= e(ucfirst((string)$eRow['status'])) ?>
                                </span>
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
