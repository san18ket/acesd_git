<?php
$requiredPermission = 'content_manage';
require_once __DIR__ . '/includes/auth_check.php';

$pdo = getPdo();
$fetchCount = static function (PDO $pdo, string $sql): int {
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    return (int)$stmt->fetchColumn();
};

$statTotal        = $fetchCount($pdo, 'SELECT COUNT(*) FROM `students`');
$statCertified    = $fetchCount($pdo, "SELECT COUNT(*) FROM `students` WHERE `status` = 'Certified'");
$statCerts        = $fetchCount($pdo, 'SELECT COUNT(*) FROM `certificates`');
$statValidCerts   = $fetchCount($pdo, "SELECT COUNT(*) FROM `certificates` WHERE `status` = 'valid'");
$statRevokedCerts = $fetchCount($pdo, "SELECT COUNT(*) FROM `certificates` WHERE `status` = 'revoked'");
$statCourses      = $fetchCount($pdo, 'SELECT COUNT(*) FROM `courses` WHERE `status` = 1');
$statPendingInq   = $fetchCount($pdo, "SELECT COUNT(*) FROM `student_inquiries` WHERE `status` = 'Pending'");
$centreStats      = getCentreCountsByType();
$dashMetrics      = function_exists('getAdminDashboardMetrics') ? getAdminDashboardMetrics() : [];
$atpStats         = function_exists('getAccurateSystemMonitoringStats') ? getAccurateSystemMonitoringStats() : [];

$topStmt = $pdo->prepare('
    SELECT c.`id`, c.`course_code`, c.`title`, c.`duration`, COUNT(sc.`id`) AS enrolled_count
    FROM `courses` c
    LEFT JOIN `student_courses` sc ON sc.`course_id` = c.`id`
    WHERE c.`status` = 1
    GROUP BY c.`id`, c.`course_code`, c.`title`, c.`duration`
    ORDER BY enrolled_count DESC, c.`display_order` ASC, c.`id` DESC
    LIMIT 4
');
$topStmt->execute();
$topCourses       = $topStmt->fetchAll();
$totalEnrollments = array_sum(array_map(static fn($r) => (int)$r['enrolled_count'], $topCourses));

$recentInquiries = [];
if (userCanAccess('students_view')) {
    try {
        $inqStmt = $pdo->query("SELECT `id`, `application_no`, `full_name`, `email`, `status`, `created_at` FROM `student_inquiries` ORDER BY `id` DESC LIMIT 4");
        $recentInquiries = $inqStmt ? $inqStmt->fetchAll() : [];
    } catch (Throwable $e) {
        $recentInquiries = [];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/includes/head.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/includes/sidebar.php'; ?>
    <div class="overlay" id="overlay"></div>

    <div class="main-content" id="mainContent">
        <?php include __DIR__ . '/includes/navbar.php'; ?>

        <!-- STAT CARDS -->
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4 mb-4">
            <div class="sc sc-1">
                <div class="sc-bar"></div>
                <div class="sc-title-row">
                    <div class="sc-icon"><i class="fas fa-graduation-cap"></i></div>
                    <span class="sc-label">Total Students</span>
                </div>
                <div class="sc-value"><?= number_format($statTotal) ?></div>
            </div>
            <div class="sc sc-2">
                <div class="sc-bar"></div>
                <div class="sc-title-row">
                    <div class="sc-icon"><i class="fas fa-certificate"></i></div>
                    <span class="sc-label">Certificates Issued</span>
                </div>
                <div class="sc-value"><?= number_format($statCerts) ?></div>
            </div>
            <div class="sc sc-3">
                <div class="sc-bar"></div>
                <div class="sc-title-row">
                    <div class="sc-icon"><i class="fas fa-chalkboard"></i></div>
                    <span class="sc-label">Active Courses</span>
                </div>
                <div class="sc-value"><?= number_format($statCourses) ?></div>
            </div>
            <div class="sc sc-4">
                <div class="sc-bar"></div>
                <div class="sc-title-row">
                    <div class="sc-icon"><i class="fas fa-map-marked-alt"></i></div>
                    <span class="sc-label">Active Locations</span>
                </div>
                <div class="sc-value"><?= number_format((int)$centreStats['active_total']) ?></div>
            </div>
        </div>

        <!-- MOBILE QUICK ACTIONS (Tours & Travels Reference App Pattern) -->
        <div class="mobile-quick-actions" aria-label="Quick Admin Operations">
            <div class="mqa-grid">
                <?php if (userCanAccess('students_manage')): ?>
                <a href="students/add.php" class="mqa-btn">
                    <span class="mqa-icon is-navy"><i class="fas fa-user-plus"></i></span>
                    <span class="mqa-label">Add Student</span>
                </a>
                <?php endif; ?>
                <?php if (userCanAccess('courses_manage')): ?>
                <a href="courses/add.php" class="mqa-btn">
                    <span class="mqa-icon is-sky"><i class="fas fa-plus"></i></span>
                    <span class="mqa-label">Add Course</span>
                </a>
                <?php endif; ?>
                <?php if (userCanAccess('students_view')): ?>
                <a href="students/inquiries.php" class="mqa-btn">
                    <span class="mqa-icon is-amber"><i class="fas fa-inbox"></i></span>
                    <span class="mqa-label">Inquiries (<?= number_format($statPendingInq) ?>)</span>
                </a>
                <?php endif; ?>
                <?php if (userCanAccess('enrollments_manage')): ?>
                <a href="enrollments/index.php" class="mqa-btn">
                    <span class="mqa-icon is-emerald"><i class="fas fa-user-check"></i></span>
                    <span class="mqa-label">Enrollments</span>
                </a>
                <?php elseif (userCanAccess('students_view')): ?>
                <a href="certificates/index.php" class="mqa-btn">
                    <span class="mqa-icon is-emerald"><i class="fas fa-certificate"></i></span>
                    <span class="mqa-label">Certificates</span>
                </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Two column layout: course enrollment share + registry status -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6">
            <div class="lg:col-span-7">
                <div class="chart-luxury">
                    <div class="flex justify-between items-center mb-3">
                        <h6 class="font-bold mb-0 text-sm text-[#082038]">
                            <i class="fas fa-chart-simple mr-2 gradient-text"></i> Active Courses (Enrollment Share)
                        </h6>
                        <span class="badge" style="background: rgba(2, 132, 199, 0.12); color: #0284c7; font-weight: 700;">Live Registry</span>
                    </div>
                    <?php if (empty($topCourses)): ?>
                        <p class="text-slate-500 text-xs mb-0">No active courses added yet. <a href="courses/add.php" class="text-[#0284c7] underline">Add your first course</a>.</p>
                    <?php else: ?>
                        <?php
                        $gradients = [
                            'linear-gradient(90deg, #002d54, #0284c7)',
                            'linear-gradient(90deg, #0284c7, #38bdf8)',
                            'linear-gradient(90deg, #d97706, #f59e0b)',
                            'linear-gradient(90deg, #005a9c, #0ea5e9)',
                        ];
                        foreach ($topCourses as $idx => $tc):
                            $cnt = (int)$tc['enrolled_count'];
                            $pct = $totalEnrollments > 0 ? round(($cnt / $totalEnrollments) * 100) : 0;
                        ?>
                        <div class="mb-3">
                            <div class="flex justify-between text-sm">
                                <span><?= e($tc['title']) ?> <small class="text-slate-500">(<?= e($tc['course_code']) ?>)</small></span>
                                <span class="font-bold"><?= $cnt ?> enrolled (<?= $pct ?>%)</span>
                            </div>
                            <div class="mt-1.5 overflow-hidden rounded-full" style="height: 8px; background: #e2e8f0">
                                <div style="width: <?= $pct ?>%; height: 100%; background: <?= $gradients[$idx % count($gradients)] ?>; border-radius: 8px;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <hr class="gradient-hr my-3" />
                    <div class="flex justify-between items-center flex-wrap gap-2">
                        <small class="text-xs text-slate-500">Certified Students: <strong class="text-slate-700"><?= number_format($statCertified) ?></strong> &bull; Pending Inquiries: <strong class="text-slate-700"><?= number_format($statPendingInq) ?></strong></small>
                        <a href="courses/index.php" class="text-xs font-bold text-[#0284c7] hover:underline">Manage Courses &rarr;</a>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-5">
                <div class="profile-card h-full">
                    <div class="flex items-center gap-3 mb-4">
                        <div style="width:50px;height:50px;background:linear-gradient(145deg,rgba(0,45,84,0.08),rgba(2,132,199,0.14));border-radius:14px;display:flex;align-items:center;justify-content:center;">
                            <i class="fas fa-qrcode" style="font-size:1.4rem;color:#0284c7"></i>
                        </div>
                        <div>
                            <h6 class="font-bold mb-0 text-sm text-[#082038]">Registry &amp; Centres Summary</h6>
                            <small class="text-xs text-slate-500">Database-verified live totals</small>
                        </div>
                    </div>
                    <div class="flex justify-between items-center border-b border-slate-200/80 pb-2 mb-2 text-sm">
                        <span>Total Certificates</span><span class="font-bold"><?= number_format($statCerts) ?></span>
                    </div>
                    <div class="flex justify-between items-center border-b border-slate-200/80 pb-2 mb-2 text-sm">
                        <span>Valid Certificates</span><span class="font-bold text-emerald-600"><?= number_format($statValidCerts) ?></span>
                    </div>
                    <div class="flex justify-between items-center border-b border-slate-200/80 pb-2 mb-2 text-sm">
                        <span>Revoked Certificates</span><span class="font-bold text-red-600"><?= number_format($statRevokedCerts) ?></span>
                    </div>
                    <div class="flex justify-between items-center border-b border-slate-200/80 pb-2 mb-2 text-sm">
                        <span>Official Enrollment Offices</span><span class="font-bold"><?= number_format((int)$centreStats['enrollment_office']) ?></span>
                    </div>
                    <div class="flex justify-between items-center mb-4 text-sm">
                        <span>Authorised Centres</span><span class="font-bold"><?= number_format((int)$centreStats['authorised_centre']) ?></span>
                    </div>
                    <div class="flex gap-2">
                        <a href="students/inquiries.php" class="btn-primary-grad-sm flex-1 text-center">
                            <i class="fas fa-inbox mr-1"></i> Inquiries (<?= $statPendingInq ?>)
                        </a>
                        <a href="centres/index.php" class="btn-primary-grad-sm flex-1 text-center">
                            <i class="fas fa-map-marker-alt mr-1"></i> Centres
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- LMS, Student Accounts & Commerce Overview (Real DB Metrics; Sandbox Strictly Isolated) -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6">
            <div class="lg:col-span-6">
                <div class="glass-card h-full">
                    <div class="flex justify-between items-center mb-3">
                        <h6 class="font-bold mb-0 text-sm text-[#082038]">
                            <i class="fas fa-layer-group mr-2 text-[#0284c7]"></i> LMS &amp; Student Operations
                        </h6>
                        <?php if (userCanAccess('lms_content_manage')): ?>
                            <a href="course-content/index.php" class="text-xs font-bold text-[#0284c7] hover:underline">Manage Content &rarr;</a>
                        <?php endif; ?>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-3">
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/80">
                            <div class="text-xs text-slate-500 font-semibold">Student Accounts</div>
                            <div class="text-xl font-extrabold text-[#082038]"><?= number_format((int)($dashMetrics['student_accounts_total'] ?? 0)) ?></div>
                            <div class="text-[11px] text-slate-500"><?= number_format((int)($dashMetrics['student_accounts_active'] ?? 0)) ?> active</div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/80">
                            <div class="text-xs text-slate-500 font-semibold">Course Enrollments</div>
                            <div class="text-xl font-extrabold text-[#082038]"><?= number_format((int)($dashMetrics['enrollments_active'] ?? 0)) ?></div>
                            <div class="text-[11px] text-slate-500"><?= number_format((int)($dashMetrics['enrollments_total'] ?? 0)) ?> total records</div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/80">
                            <div class="text-xs text-slate-500 font-semibold">Published Curriculum</div>
                            <div class="text-xl font-extrabold text-[#082038]"><?= number_format((int)($dashMetrics['lms_lessons_published'] ?? 0)) ?></div>
                            <div class="text-[11px] text-slate-500"><?= number_format((int)($dashMetrics['lms_modules_published'] ?? 0)) ?> modules &bull; <?= number_format((int)($dashMetrics['lms_resources_active'] ?? 0)) ?> files</div>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <?php if (userCanAccess('student_accounts_manage')): ?>
                            <a href="student-accounts/index.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-user-shield mr-1"></i> Accounts</a>
                        <?php endif; ?>
                        <?php if (userCanAccess('enrollments_manage')): ?>
                            <a href="enrollments/index.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-user-check mr-1"></i> Enrollments</a>
                        <?php endif; ?>
                        <?php if (userCanAccess('progress_manage')): ?>
                            <a href="progress/index.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-tasks mr-1"></i> Progress (<?= number_format((int)($dashMetrics['lessons_completed_events'] ?? 0)) ?>)</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-6">
                <div class="glass-card h-full">
                    <div class="flex justify-between items-center mb-3">
                        <h6 class="font-bold mb-0 text-sm text-[#082038]">
                            <i class="fas fa-receipt mr-2 text-[#0284c7]"></i> Orders, Sandbox &amp; Audit Activity
                        </h6>
                        <?php if (userCanAccess('reports_view')): ?>
                            <a href="reports/index.php" class="text-xs font-bold text-[#0284c7] hover:underline">Open Reports &rarr;</a>
                        <?php endif; ?>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                        <div class="p-3 rounded-xl bg-amber-50/70 border border-amber-200/80">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-amber-800">Sandbox Orders (TEST MODE)</span>
                                <span class="badge bg-amber-100 text-amber-800">Simulated</span>
                            </div>
                            <div class="text-xl font-extrabold text-amber-900 mt-1">₹<?= e((string)($dashMetrics['sandbox_amount_total'] ?? '0.00')) ?></div>
                            <div class="text-[11px] text-amber-700"><?= number_format((int)($dashMetrics['sandbox_orders_paid'] ?? 0)) ?> paid / <?= number_format((int)($dashMetrics['sandbox_orders_total'] ?? 0)) ?> test orders</div>
                        </div>
                        <div class="p-3 rounded-xl bg-emerald-50/60 border border-emerald-200/80">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-emerald-800">Verified Live Revenue</span>
                                <span class="badge bg-emerald-100 text-emerald-800">Production</span>
                            </div>
                            <div class="text-xl font-extrabold text-emerald-900 mt-1">₹<?= e((string)($dashMetrics['real_amount_total'] ?? '0.00')) ?></div>
                            <div class="text-[11px] text-emerald-700"><?= number_format((int)($dashMetrics['real_orders_paid'] ?? 0)) ?> live settled orders</div>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <?php if (userCanAccess('orders_view')): ?>
                            <a href="orders/index.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-shopping-bag mr-1"></i> Orders</a>
                        <?php endif; ?>
                        <?php if (userCanAccess('sandbox_test')): ?>
                            <a href="payments/sandbox.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-flask mr-1"></i> Sandbox Tester</a>
                        <?php endif; ?>
                        <?php if (userCanAccess('logs_view')): ?>
                            <a href="settings/activity_logs.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-history mr-1"></i> Activity Logs</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <?php if (!empty($atpStats)): ?>
        <!-- AUTHORIZED TRAINING PARTNER & CERTIFICATION MONITORING -->
        <div class="glass-card mb-6">
            <div class="flex flex-wrap justify-between items-center gap-2 mb-3">
                <div>
                    <h6 class="font-bold mb-0 text-sm text-[#082038]">
                        <i class="fas fa-network-wired mr-2 text-[#0284c7]"></i> Authorized Training Partners &amp; Certification Overview
                    </h6>
                    <div class="text-xs text-slate-500">Live centralized monitoring across ACETECH and external authorized training institutes</div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="centres/applications.php" class="btn btn-sm btn-outline-primary">Applications (<?= (int)($atpStats['pending_applications'] ?? 0) ?>)</a>
                    <a href="centres/index.php?type=authorised_centre" class="btn btn-sm btn-outline-primary">Authorised Centres</a>
                    <a href="certificates/requests.php" class="btn btn-sm btn-outline-primary">Cert Requests</a>
                    <a href="institute-payments/index.php?status=pending" class="btn btn-sm btn-outline-primary">Institute Payments</a>
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5 text-xs mb-4">
                <a href="centres/index.php?type=authorised_centre" class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 no-underline block hover:bg-white">
                    <div class="text-slate-500 font-semibold">Total / Active / Susp.</div>
                    <div class="text-lg font-extrabold text-[#082038] mt-1">
                        <?= (int)$atpStats['total_institutes'] ?> /
                        <span class="text-emerald-700"><?= (int)$atpStats['active_institutes'] ?></span> /
                        <span class="text-amber-700"><?= (int)$atpStats['suspended_institutes'] ?></span>
                    </div>
                </a>
                <a href="centres/applications.php?status=pending" class="p-3 rounded-xl bg-amber-50/70 border border-amber-200 no-underline block hover:bg-white">
                    <div class="text-amber-800 font-semibold">Pending Applications</div>
                    <div class="text-lg font-extrabold text-amber-900 mt-1"><?= (int)$atpStats['pending_applications'] ?></div>
                </a>
                <a href="students/index.php" class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 no-underline block hover:bg-white">
                    <div class="text-slate-500 font-semibold">Unique Students / Enr.</div>
                    <div class="text-lg font-extrabold text-[#082038] mt-1"><?= (int)$atpStats['unique_students'] ?> / <span class="text-sky-700"><?= (int)$atpStats['total_enrollments'] ?></span></div>
                </a>
                <a href="students/index.php?institute_scope=acetech" class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 no-underline block hover:bg-white">
                    <div class="text-slate-500 font-semibold">ACETECH / Partners</div>
                    <div class="text-lg font-extrabold text-[#082038] mt-1"><?= (int)$atpStats['acetech_students'] ?> / <span class="text-indigo-700"><?= (int)$atpStats['partner_students'] ?></span></div>
                </a>
                <a href="students/index.php?registration_source=self" class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 no-underline block hover:bg-white">
                    <div class="text-slate-500 font-semibold">Self / Inst Enr.</div>
                    <div class="text-lg font-extrabold text-[#082038] mt-1"><?= (int)$atpStats['self_reg_enrollments'] ?> / <span class="text-teal-700"><?= (int)$atpStats['inst_reg_enrollments'] ?></span></div>
                </a>
                <a href="students/inquiries.php?status=Pending" class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 no-underline block hover:bg-white">
                    <div class="text-slate-500 font-semibold">Pending Inquiries</div>
                    <div class="text-lg font-extrabold text-[#082038] mt-1"><?= (int)$atpStats['pending_student_inquiries'] ?></div>
                </a>
                <a href="students/index.php?training_status=active" class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 no-underline block hover:bg-white">
                    <div class="text-slate-500 font-semibold">Active / Comp Enroll.</div>
                    <div class="text-lg font-extrabold text-[#082038] mt-1"><?= (int)$atpStats['active_enrollments'] ?> / <?= (int)$atpStats['completed_enrollments'] ?></div>
                </a>
                <a href="certificates/requests.php" class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 no-underline block hover:bg-white">
                    <div class="text-slate-500 font-semibold">Cert Requests / Appr.</div>
                    <div class="text-lg font-extrabold text-[#082038] mt-1"><?= (int)$atpStats['cert_requests_total'] ?> / <span class="text-indigo-700"><?= (int)$atpStats['cert_requests_approved'] ?></span></div>
                </a>
                <a href="certificates/requests.php?filter=payment_pending" class="p-3 rounded-xl bg-rose-50/70 border border-rose-200 no-underline block hover:bg-white">
                    <div class="text-rose-800 font-semibold">Payment Pending Req.</div>
                    <div class="text-lg font-extrabold text-rose-900 mt-1"><?= (int)$atpStats['cert_requests_pay_pending'] ?></div>
                </a>
                <a href="certificates/index.php" class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 no-underline block hover:bg-white">
                    <div class="text-slate-500 font-semibold">Issued Certificates</div>
                    <div class="text-lg font-extrabold text-emerald-700 mt-1"><?= (int)$atpStats['issued_certificates'] ?></div>
                </a>
                <a href="institute-payments/index.php?status=verified" class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 no-underline block hover:bg-white">
                    <div class="text-emerald-800 font-semibold">Verified Cert Revenue</div>
                    <div class="text-lg font-extrabold text-emerald-900 mt-1">&#8377;<?= number_format((float)$atpStats['verified_cert_revenue'], 2) ?></div>
                </a>
                <a href="institute-payments/index.php?view=outstanding" class="p-3 rounded-xl bg-amber-50/70 border border-amber-200 no-underline block hover:bg-white">
                    <div class="text-amber-800 font-semibold">Outstanding Cert Fees</div>
                    <div class="text-lg font-extrabold text-amber-900 mt-1">&#8377;<?= number_format((float)$atpStats['outstanding_cert_fees'], 2) ?></div>
                </a>
            </div>

            <!-- Charts & Distributions -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 text-xs">
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80">
                    <div class="font-bold text-slate-800 mb-2">Institute-wise Student Distribution</div>
                    <?php $instDist = (array)($atpStats['institute_distribution'] ?? []);
                    $maxDist = max(1, ...array_map(static fn($d) => (int)$d['enrollments'], $instDist ?: [['enrollments' => 1]]));
                    if (empty($instDist)): ?>
                        <div class="text-slate-400">No partner enrollments yet.</div>
                    <?php else: foreach ($instDist as $idRow): $pct = (int)round(((int)$idRow['enrollments'] / $maxDist) * 100); ?>
                        <div class="mb-2">
                            <div class="flex justify-between"><span><?= e($idRow['centre_name']) ?></span><strong><?= (int)$idRow['unique_students'] ?> stu / <?= (int)$idRow['enrollments'] ?> enr</strong></div>
                            <div class="w-full bg-slate-200 rounded-full h-1.5 mt-1"><div class="bg-[#0284c7] h-1.5 rounded-full" style="width:<?= $pct ?>%"></div></div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80">
                    <div class="font-bold text-slate-800 mb-2">Registration Source Distribution (Enrollments)</div>
                    <?php
                    $srcDist = [
                        'Self Registration' => (int)($atpStats['self_reg_enrollments'] ?? 0),
                        'Institute Registration' => (int)($atpStats['inst_reg_enrollments'] ?? 0),
                        'ACETECH Transfer' => (int)($atpStats['acetech_enrollments'] ?? 0),
                        'Legacy / Other' => (int)($atpStats['legacy_other_enrollments'] ?? 0),
                    ];
                    $srcMax = max(1, ...array_values($srcDist));
                    foreach ($srcDist as $sLbl => $sVal): $pct = (int)round(($sVal / $srcMax) * 100); ?>
                        <div class="mb-2">
                            <div class="flex justify-between"><span><?= e($sLbl) ?></span><strong><?= $sVal ?></strong></div>
                            <div class="w-full bg-slate-200 rounded-full h-1.5 mt-1"><div class="bg-[#002d54] h-1.5 rounded-full" style="width:<?= $pct ?>%"></div></div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80">
                    <div class="font-bold text-slate-800 mb-2">Monthly Trends (Last 6 Months)</div>
                    <?php
                    $byMonth = [];
                    foreach ((array)($atpStats['monthly_registrations'] ?? []) as $mr) {
                        $byMonth[$mr['ym']]['reg'] = (int)$mr['cnt'];
                    }
                    foreach ((array)($atpStats['monthly_certificates'] ?? []) as $mc) {
                        $byMonth[$mc['ym']]['cert'] = (int)$mc['cnt'];
                    }
                    foreach ((array)($atpStats['monthly_payments'] ?? []) as $mp) {
                        $byMonth[$mp['ym']]['pay'] = (float)$mp['total_amt'];
                    }
                    ksort($byMonth);
                    ?>
                    <div class="space-y-1.5">
                        <?php if (empty($byMonth)): ?>
                            <div class="text-slate-400">No recent monthly activity yet.</div>
                        <?php else: foreach ($byMonth as $ymKey => $mv): ?>
                        <div class="flex justify-between items-center py-1 border-b border-slate-200/60">
                            <span class="font-mono font-bold"><?= e((string)$ymKey) ?></span>
                            <span>Reg: <strong><?= (int)($mv['reg'] ?? 0) ?></strong></span>
                            <span>Cert: <strong><?= (int)($mv['cert'] ?? 0) ?></strong></span>
                            <span class="text-emerald-700">&#8377;<?= number_format((float)($mv['pay'] ?? 0), 0) ?></span>
                        </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($recentInquiries)): ?>
        <div class="glass-card mb-6">
            <div class="flex justify-between items-center mb-3 flex-wrap gap-2">
                <h6 class="font-bold mb-0 text-sm text-[#082038]">
                    <i class="fas fa-inbox mr-2 text-[#0284c7]"></i> Recent Registration Inquiries
                </h6>
                <a href="students/inquiries.php" class="text-xs font-bold text-[#0284c7] hover:underline">Manage All Inquiries &rarr;</a>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <?php foreach ($recentInquiries as $ri):
                    $riStatus = (string)($ri['status'] ?? 'Pending');
                    $riBadge  = match ($riStatus) {
                        'Accepted' => 'bg-emerald-100 text-emerald-700',
                        'Rejected' => 'bg-red-100 text-red-700',
                        default    => 'bg-amber-100 text-amber-800',
                    };
                ?>
                <a href="students/inquiries.php?search=<?= urlencode((string)$ri['application_no']) ?>" class="block p-3.5 rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white transition no-underline">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-bold text-sm text-[#082038] truncate"><?= e((string)$ri['full_name']) ?></div>
                            <div class="text-xs text-slate-500 truncate"><?= e((string)$ri['email']) ?></div>
                        </div>
                        <span class="badge shrink-0 <?= $riBadge ?>"><?= e($riStatus) ?></span>
                    </div>
                    <div class="mt-2 flex items-center justify-between text-[11px] text-slate-500">
                        <span class="font-mono font-bold text-[#0284c7]"><?= e((string)$ri['application_no']) ?></span>
                        <span><?= !empty($ri['created_at']) ? e(date('d M Y', strtotime((string)$ri['created_at']))) : '' ?></span>
                    </div>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php include __DIR__ . '/includes/footer.php'; ?>
    </div>

</body>
</html>
