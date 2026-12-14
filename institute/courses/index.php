<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$courses = getInstituteAuthorizedCourses(INSTITUTE_CENTRE_ID, false);
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Authorized Courses — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex justify-between items-center gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Course Management</div>
            <h1 class="page-title">Authorized Courses</h1>
        </div>
    </div>

    <div class="glass-card">
        <p class="text-xs text-slate-600 mb-3">
            Your institute is authorized by ACESD to train students and request certification for the courses listed below.
        </p>
        <?php if (empty($courses)): ?>
            <div class="py-10 text-center text-slate-500">No courses have been authorized for your institute yet. Contact ACESD Administration.</div>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                <?php foreach ($courses as $c):
                    $isActive = (int)$c['auth_active'] === 1;
                ?>
                <div class="border border-slate-200 rounded-2xl p-4 bg-white">
                    <div class="flex justify-between items-start gap-2">
                        <span class="font-mono text-xs font-bold text-sky-700"><?= e($c['course_code']) ?></span>
                        <span class="badge <?= $isActive ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' ?>">
                            <?= $isActive ? 'Authorized Active' : 'Deactivated' ?>
                        </span>
                    </div>
                    <h5 class="font-bold text-base text-slate-900 mt-2 mb-1"><?= e($c['title']) ?></h5>
                    <div class="text-xs text-slate-600 space-y-1">
                        <div>Duration: <strong><?= e($c['duration']) ?></strong></div>
                        <div>Certification Fee: <strong class="font-mono text-[#1C5973]">&#8377;<?= number_format((float)($c['certification_fee'] ?? 0), 2) ?></strong></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
