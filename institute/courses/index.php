<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$courses = getInstituteAuthorizedCourses(INSTITUTE_CENTRE_ID, false);
$activeCoursesCnt = count(array_filter($courses, static fn($c) => (int)$c['auth_active'] === 1));
$inactiveCoursesCnt = count($courses) - $activeCoursesCnt;
$icKpiCards = [
    ['kpi_key' => 'total', 'label' => 'Authorized Courses', 'value' => count($courses), 'sub' => 'Approved curriculum', 'icon' => 'fa-solid fa-graduation-cap', 'icon_class' => 'icon-navy', 'tone' => 'navy'],
    ['kpi_key' => 'active', 'label' => 'Active Courses', 'value' => $activeCoursesCnt, 'sub' => 'Available for enrollment', 'icon' => 'fa-solid fa-circle-check', 'icon_class' => 'icon-emerald', 'tone' => 'emerald'],
    ['kpi_key' => 'inactive', 'label' => 'Deactivated', 'value' => $inactiveCoursesCnt, 'sub' => 'Currently paused', 'icon' => 'fa-solid fa-pause-circle', 'icon_class' => 'icon-amber', 'tone' => 'amber'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Authorized Courses — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
    <?= renderListingMobileHeader([
        'title'       => 'Authorized Courses',
        'back_url'    => instituteUrl('dashboard.php'),
        'action_html' => !instituteIsReadOnly() ? '<a href="' . e(instituteUrl('students/register.php')) . '" class="mv-add-btn"><i class="fa-solid fa-user-plus"></i><span>Register</span></a>' : '',
        'show_search' => false,
    ]) ?>

    <?= renderListingPageHeader([
        'title'       => 'Authorized Courses',
        'description' => 'Courses authorized by ACESD Administration for student enrollment and certification requests at your institute.',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('dashboard.php')],
            ['label' => 'Course Management'],
            ['label' => 'Authorized Courses'],
        ],
        'actions'     => '<a href="' . e(instituteUrl('students/index.php')) . '" class="btn btn-outline"><i class="fas fa-users"></i><span>All Students</span></a>' . (!instituteIsReadOnly() ? '<a href="' . e(instituteUrl('students/register.php')) . '" class="btn btn-primary"><i class="fas fa-user-plus"></i><span>Register Student</span></a>' : ''),
    ]) ?>

    <?= renderListingKpiGrid($icKpiCards, 'listingKpiGrid', 'booking-kpi-grid--3') ?>

    <section class="table-card">
        <?= renderListingSectionHeader('Authorized Curriculum', count($courses)) ?>
        <?php if (empty($courses)): ?>
            <?= renderListingEmptyState('No Authorized Courses', 'No courses have been authorized for your institute yet. Contact ACESD Administration.', '', 'fas fa-graduation-cap') ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                            <th>Code</th>
                            <th>Course Title</th>
                            <th class="col-priority-2">Duration</th>
                            <th>Certification Fee</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($courses as $idx => $c):
                            $srNo = $idx + 1;
                            $isActive = (int)$c['auth_active'] === 1;
                        ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                            <td><code class="tbl-code-pill text-sky-700 font-bold"><?= e($c['course_code']) ?></code></td>
                            <td class="tbl-primary-text"><?= e($c['title']) ?></td>
                            <td class="col-priority-2 text-xs font-medium text-slate-700"><?= e($c['duration']) ?></td>
                            <td class="font-mono font-bold text-[#1C5973]">&#8377;<?= number_format((float)($c['certification_fee'] ?? 0), 2) ?></td>
                            <td>
                                <span class="cust-toggle-pill <?= $isActive ? 'is-active' : 'is-muted' ?>">
                                    <?= $isActive ? 'Authorized Active' : 'Deactivated' ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($courses as $idx => $c):
                    $srNo = $idx + 1;
                    $isActive = (int)$c['auth_active'] === 1;
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                    <div class="mv-card-title truncate"><?= e($c['title']) ?></div>
                                </div>
                                <div class="mv-card-sub"><?= e($c['course_code']) ?> &bull; <?= e($c['duration']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $isActive ? 'is-active' : 'is-muted' ?>">
                                <?= $isActive ? 'Active' : 'Inactive' ?>
                            </span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item" style="grid-column:1 / -1;">
                                <span class="mv-meta-label">Certification Fee</span>
                                <span class="mv-meta-val font-mono text-[#1C5973]">&#8377;<?= number_format((float)($c['certification_fee'] ?? 0), 2) ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
