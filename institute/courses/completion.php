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

    <div class="bookings-page-view">
    <?= renderListingMobileHeader([
        'title'       => 'Course Completion',
        'back_url'    => instituteUrl('courses/index.php'),
        'action_html' => '<a href="' . e(instituteUrl('certificates/request.php')) . '" class="mv-add-btn"><i class="fa-solid fa-certificate"></i><span>Request</span></a>',
        'show_search' => false,
    ]) ?>

    <?= renderListingPageHeader([
        'title'       => 'Mark Student Course Completion',
        'description' => 'Record completion dates and grades for active enrollments before requesting official ACESD certification.',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('dashboard.php')],
            ['label' => 'Courses', 'url' => instituteUrl('courses/index.php')],
            ['label' => 'Course Completion'],
        ],
        'actions'     => '<a href="' . e(instituteUrl('certificates/request.php')) . '" class="btn btn-primary"><i class="fas fa-arrow-right"></i><span>Request Certificates</span></a>',
    ]) ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <?= renderListingKpiGrid([
        ['kpi_key' => 'active', 'label' => 'Awaiting Completion', 'value' => count($rows), 'sub' => 'Active student enrollments', 'icon' => 'fa-solid fa-user-clock', 'icon_class' => 'icon-sky', 'tone' => 'sky'],
    ], 'listingKpiGrid', 'booking-kpi-grid--3') ?>

    <section class="table-card">
        <?= renderListingSectionHeader('Active Enrollments Pending Completion', count($rows)) ?>
        <div class="px-4 py-2.5 bg-sky-50/60 border-b border-slate-100 text-xs text-slate-600">
            Mark an active student enrollment as completed with completion date and assessment grade. Official student certificates can then be requested and are issued solely by ACESD Administration.
        </div>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState('No Active Enrollments Pending Completion', 'All current enrollments have already been completed or none are active.', '<a href="' . e(instituteUrl('certificates/request.php')) . '" class="btn btn-primary">Request Certificates</a>', 'fas fa-clipboard-check') ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead><tr><th>Student</th><th>Course &amp; Enrollment No.</th><th class="col-priority-3">Joined</th><th>Completion Entry</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                        <tr>
                            <td>
                                <div class="tbl-primary-text"><?= e($r['student_name']) ?></div>
                                <div class="font-mono text-xs text-sky-700"><?= e($r['student_code']) ?></div>
                            </td>
                            <td>
                                <div class="font-semibold text-xs"><?= e($r['course_title']) ?></div>
                                <div class="font-mono text-xs text-slate-500"><?= e($r['enrollment_no'] ?? '') ?></div>
                            </td>
                            <td class="col-priority-3 text-xs"><?= e($r['enrollment_date']) ?></td>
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

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $r): ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($r['student_name']) ?></div>
                                <div class="mv-card-sub"><?= e($r['student_code']) ?> &bull; <?= e($r['course_title']) ?></div>
                            </div>
                        </div>
                        <form method="POST" class="space-y-2 mt-2">
                            <?= instituteCsrfField() ?>
                            <input type="hidden" name="student_course_id" value="<?= (int)$r['student_course_id'] ?>" />
                            <div class="grid grid-cols-2 gap-2">
                                <input type="date" name="completion_date" value="<?= e(date('Y-m-d')) ?>" required class="form-control form-control-sm" />
                                <input type="text" name="grade" maxlength="20" placeholder="Grade (A+)" class="form-control form-control-sm" />
                            </div>
                            <input type="text" name="remarks" maxlength="200" placeholder="Remarks (optional)" class="form-control form-control-sm" />
                            <button type="submit" <?= instituteIsReadOnly() ? 'disabled' : '' ?> class="mv-card-btn mv-card-btn--success w-full justify-center">Mark Completed</button>
                        </form>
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
