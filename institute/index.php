<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$metrics      = getInstituteDashboardMetrics(INSTITUTE_CENTRE_ID);
$recentNotifs = listNotifications('institute', INSTITUTE_CENTRE_ID, 6, false);

$flashOk  = flashGet('inst_portal_ok');
$flashErr = flashGet('inst_portal_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/includes/head.php'; ?>
    <title>Dashboard — <?= e($__instCentre['centre_name'] ?? 'Institute Portal') ?></title>
</head>
<body>
    <?php include __DIR__ . '/includes/header.php'; ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl"><?= e($flashErr) ?></div><?php endif; ?>

    <!-- Institute Header Summary -->
    <div class="glass-card mb-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="badge bg-sky-100 text-sky-800 font-mono font-bold"><?= e($__instCentre['centre_code'] ?? '') ?></span>
                    <span class="badge <?= ($__instCentre['auth_status'] ?? 'active') === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?>">
                        <?= e(ucfirst((string)($__instCentre['auth_status'] ?? 'active'))) ?> Partner
                    </span>
                </div>
                <h1 class="text-xl sm:text-2xl font-extrabold text-[#082038] mt-1 mb-0"><?= e($__instCentre['centre_name']) ?></h1>
                <div class="text-xs text-slate-500 mt-1"><?= e(($__instCentre['city'] ?? '') . ', ' . ($__instCentre['state'] ?? '')) ?></div>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="<?= e(instituteUrl('students/register.php')) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;"><i class="fas fa-user-plus mr-1"></i> Register Student</a>
                <a href="<?= e(instituteUrl('certificates/request.php')) ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-paper-plane mr-1"></i> Request Certificate</a>
                <a href="<?= e(instituteUrl('payments/submit.php')) ?>" class="btn btn-sm btn-outline-success"><i class="fas fa-rupee-sign mr-1"></i> Submit Payment</a>
            </div>
        </div>
    </div>

    <!-- Dashboard Metrics Grid (All Live Database Records) -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 mb-4 text-xs">
        <a href="<?= e(instituteUrl('students/index.php')) ?>" class="glass-card p-3 no-underline block hover:bg-white">
            <div class="text-slate-500 font-semibold">Unique Students</div>
            <div class="text-2xl font-extrabold text-[#082038] mt-1"><?= (int)$metrics['unique_students'] ?></div>
        </a>
        <a href="<?= e(instituteUrl('courses/enrollments.php')) ?>" class="glass-card p-3 no-underline block hover:bg-white">
            <div class="text-slate-500 font-semibold">Course Enrollments</div>
            <div class="text-2xl font-extrabold text-sky-700 mt-1"><?= (int)$metrics['total_enrollments'] ?></div>
        </a>
        <a href="<?= e(instituteUrl('students/index.php?source=self')) ?>" class="glass-card p-3 no-underline block hover:bg-white">
            <div class="text-slate-500 font-semibold">Self / Inst Registered</div>
            <div class="text-xl font-extrabold text-indigo-700 mt-1"><?= (int)$metrics['self_registered'] ?> / <span class="text-teal-700"><?= (int)$metrics['institute_registered'] ?></span></div>
        </a>
        <a href="<?= e(instituteUrl('students/inquiries.php')) ?>" class="glass-card p-3 no-underline block hover:bg-white">
            <div class="text-amber-600 font-semibold">Pending Inquiries</div>
            <div class="text-2xl font-extrabold text-amber-700 mt-1"><?= (int)$metrics['pending_inquiries'] ?></div>
        </a>
        <a href="<?= e(instituteUrl('students/index.php?status=active')) ?>" class="glass-card p-3 no-underline block hover:bg-white">
            <div class="text-slate-500 font-semibold">Active Enrollments</div>
            <div class="text-2xl font-extrabold text-[#082038] mt-1"><?= (int)$metrics['active_students'] ?></div>
        </a>

        <a href="<?= e(instituteUrl('students/index.php?status=completed')) ?>" class="glass-card p-3 no-underline block hover:bg-white">
            <div class="text-slate-500 font-semibold">Completed Enrollments</div>
            <div class="text-2xl font-extrabold text-sky-800 mt-1"><?= (int)$metrics['completed_enrollments'] ?></div>
        </a>
        <a href="<?= e(instituteUrl('certificates/requests.php?status=issued')) ?>" class="glass-card p-3 no-underline block hover:bg-white">
            <div class="text-emerald-600 font-semibold">Certified Students</div>
            <div class="text-2xl font-extrabold text-emerald-700 mt-1"><?= (int)$metrics['certified_students'] ?></div>
        </a>
        <a href="<?= e(instituteUrl('certificates/request.php')) ?>" class="glass-card p-3 no-underline block hover:bg-white">
            <div class="text-orange-600 font-semibold">Completed, Not Certified</div>
            <div class="text-2xl font-extrabold text-orange-700 mt-1"><?= (int)$metrics['completed_uncertified'] ?></div>
        </a>
        <a href="<?= e(instituteUrl('certificates/requests.php?status=pending')) ?>" class="glass-card p-3 no-underline block hover:bg-white">
            <div class="text-slate-500 font-semibold">Pending / Approved Req.</div>
            <div class="text-xl font-extrabold text-[#082038] mt-1"><?= (int)$metrics['pending_cert_requests'] ?> / <span class="text-indigo-700"><?= (int)$metrics['approved_cert_requests'] ?></span></div>
        </a>
        <a href="<?= e(instituteUrl('payments/index.php')) ?>" class="glass-card p-3 no-underline block hover:bg-white">
            <div class="text-emerald-600 font-semibold">Verified / Outstanding</div>
            <div class="text-sm font-extrabold text-emerald-700 mt-1">&#8377;<?= number_format((float)$metrics['verified_payments'], 2) ?></div>
            <div class="text-xs font-bold text-rose-700">Outst: &#8377;<?= number_format((float)$metrics['outstanding_fees'], 2) ?></div>
        </a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <!-- Monthly Registration Trends -->
        <div class="glass-card">
            <h5 class="font-bold text-sm mb-3"><i class="fas fa-chart-line mr-1 text-[#0284c7]"></i> Monthly Enrollment Trend (Last 6 Months)</h5>
            <?php
            $trends = (array)($metrics['monthly_trend'] ?? []);
            $maxT = max(1, ...array_map(static fn($t) => (int)$t['cnt'], $trends ?: [['cnt' => 1]]));
            ?>
            <div class="space-y-2 text-xs">
                <?php foreach ($trends as $tr):
                    $pct = (int)round(((int)$tr['cnt'] / $maxT) * 100);
                ?>
                <div>
                    <div class="flex justify-between">
                        <span class="font-mono font-bold"><?= e($tr['ym']) ?></span>
                        <span><strong><?= (int)$tr['cnt'] ?></strong> enrollments</span>
                    </div>
                    <div class="w-full bg-slate-200 rounded-full h-2 mt-1">
                        <div class="bg-[#0284c7] h-2 rounded-full" style="width:<?= $pct ?>%"></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Recent Institute Notifications & Activities -->
        <div class="glass-card">
            <div class="flex justify-between items-center mb-3">
                <h5 class="font-bold text-sm mb-0"><i class="fas fa-bell mr-1 text-[#0284c7]"></i> Recent Notifications &amp; Activity</h5>
                <a href="<?= e(instituteUrl('notifications.php')) ?>" class="text-xs text-[#0284c7] font-semibold">View All &rarr;</a>
            </div>
            <?php if (empty($recentNotifs)): ?>
                <p class="text-xs text-slate-500">No recent notifications for your institute yet.</p>
            <?php else: ?>
                <div class="space-y-2 text-xs">
                    <?php foreach ($recentNotifs as $rn): ?>
                    <div class="p-2.5 rounded-xl border border-slate-200 <?= empty($rn['is_read']) ? 'bg-sky-50/70' : 'bg-white' ?>">
                        <div class="flex justify-between">
                            <strong><?= e($rn['title']) ?></strong>
                            <span class="text-slate-400"><?= e(date('d M', strtotime((string)$rn['created_at']))) ?></span>
                        </div>
                        <div class="text-slate-600 mt-0.5"><?= e($rn['message']) ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
