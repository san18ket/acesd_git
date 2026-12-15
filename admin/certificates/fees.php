<?php
declare(strict_types=1);

$requiredPermission = 'certificate_requests_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$adminId = (int)($_SESSION['admin_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('cert_fees_err', 'Security token invalid or expired.');
    } else {
        $cid = (int)($_POST['course_id'] ?? 0);
        $fee = trim((string)($_POST['certification_fee'] ?? '0'));
        $res = updateCourseCertificationFee($cid, $fee, $adminId);
        flashSet(!empty($res['success']) ? 'cert_fees_ok' : 'cert_fees_err', (string)($res['message'] ?? 'Updated.'));
    }
    header('Location: fees.php');
    exit;
}

$courses  = getPdo()->query('SELECT `id`, `title`, `course_code`, `status`, `certification_fee` FROM `courses` ORDER BY `title` ASC')->fetchAll();
$flashOk  = flashGet('cert_fees_ok');
$flashErr = flashGet('cert_fees_err');

$activeCoursesCnt = 0;
$paidCoursesCnt   = 0;
foreach ($courses as $c) {
    if ((int)$c['status'] === 1) $activeCoursesCnt++;
    if ((float)$c['certification_fee'] > 0) $paidCoursesCnt++;
}
$feeKpiCards = [
    [
        'kpi_key'    => 'total',
        'label'      => 'Total Courses',
        'value'      => count($courses),
        'sub'        => 'Configured fee schedules',
        'icon'       => 'fa-solid fa-book',
        'icon_class' => 'icon-navy',
        'tone'       => 'navy',
    ],
    [
        'kpi_key'    => 'active',
        'label'      => 'Active Courses',
        'value'      => $activeCoursesCnt,
        'sub'        => 'Open for institute issuance',
        'icon'       => 'fa-solid fa-circle-check',
        'icon_class' => 'icon-emerald',
        'tone'       => 'emerald',
    ],
    [
        'kpi_key'    => 'paid',
        'label'      => 'Fee Configured (> ₹0)',
        'value'      => $paidCoursesCnt,
        'sub'        => 'Billable to external centres',
        'icon'       => 'fa-solid fa-indian-rupee-sign',
        'icon_class' => 'icon-sky',
        'tone'       => 'sky',
    ],
];
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Certification Fees — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
    <?= renderListingMobileHeader([
        'title'       => 'Certification Fees',
        'back_url'    => adminUrl('certificates/requests.php'),
        'action_html' => '<a href="requests.php" class="mv-add-btn"><i class="fa-solid fa-arrow-left"></i><span>Requests</span></a>',
        'show_search' => false,
    ]) ?>

    <?= renderListingPageHeader([
        'title'       => 'Per-Course Certification Fees',
        'description' => 'Configure the certification fee payable by Authorized Training Institutes per course.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Certificate Management', 'url' => adminUrl('certificates/requests.php')],
            ['label' => 'Certification Fees'],
        ],
        'actions'     => '<a href="requests.php" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i><span>Back to Requests</span></a>',
    ]) ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <?= renderListingKpiGrid($feeKpiCards, 'listingKpiGrid', 'booking-kpi-grid--3') ?>

    <section class="table-card">
        <?= renderListingSectionHeader('Course Certification Fee Schedule', count($courses)) ?>
        <div class="px-4 py-2.5 bg-sky-50/60 border-b border-slate-100 text-xs text-slate-600">
            <i class="fa-solid fa-circle-info text-sky-600 mr-1"></i>
            Existing certificate requests lock in the fee captured at submission time so rate updates never alter past invoices.
        </div>

        <?php if (empty($courses)): ?>
            <?= renderListingEmptyState('No Courses Configured', 'Create a course first before assigning certification fees.', '<a href="' . e(adminUrl('courses/add.php')) . '" class="btn btn-primary">Add Course</a>', 'fas fa-book') ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Course</th>
                            <th class="col-priority-2">Code</th>
                            <th class="col-priority-3">Course Status</th>
                            <th>Update Certification Fee (&#8377;)</th>
                            <th class="text-right">Current Fee</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($courses as $c): ?>
                        <tr>
                            <td><div class="tbl-primary-text"><?= e($c['title']) ?></div></td>
                            <td class="col-priority-2"><code class="tbl-code-pill"><?= e($c['course_code']) ?></code></td>
                            <td class="col-priority-3">
                                <span class="cust-toggle-pill <?= (int)$c['status'] === 1 ? 'is-active' : 'is-inactive' ?>">
                                    <?= (int)$c['status'] === 1 ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td>
                                <form method="POST" class="flex items-center gap-2 max-w-xs">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="course_id" value="<?= (int)$c['id'] ?>" />
                                    <input type="number" name="certification_fee" step="0.01" min="0" required class="form-control form-control-sm font-mono font-bold" value="<?= e(number_format((float)$c['certification_fee'], 2, '.', '')) ?>" />
                                    <button type="submit" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">Save</button>
                                </form>
                            </td>
                            <td class="text-right font-mono font-bold text-slate-800">&#8377;<?= number_format((float)$c['certification_fee'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($courses as $c): ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($c['title']) ?></div>
                                <div class="mv-card-sub"><?= e($c['course_code']) ?> &bull; &#8377;<?= number_format((float)$c['certification_fee'], 2) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= (int)$c['status'] === 1 ? 'is-active' : 'is-inactive' ?>">
                                <?= (int)$c['status'] === 1 ? 'Active' : 'Inactive' ?>
                            </span>
                        </div>
                        <form method="POST" class="flex items-center gap-2 mt-3">
                            <?= csrfField() ?>
                            <input type="hidden" name="course_id" value="<?= (int)$c['id'] ?>" />
                            <input type="number" name="certification_fee" step="0.01" min="0" required class="form-control form-control-sm font-mono font-bold flex-1" value="<?= e(number_format((float)$c['certification_fee'], 2, '.', '')) ?>" />
                            <button type="submit" class="mv-card-btn mv-card-btn--primary">Save Fee</button>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
