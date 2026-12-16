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

    <div class="bookings-page-view">
    <?= renderListingMobileHeader([
        'title'       => 'Request Certificates',
        'back_url'    => instituteUrl('certificates/requests.php'),
        'action_html' => '<a href="' . e(instituteUrl('certificates/requests.php')) . '" class="mv-add-btn"><i class="fa-solid fa-file-signature"></i><span>Requests</span></a>',
        'show_search' => false,
    ]) ?>

    <?= renderListingPageHeader([
        'title'       => 'Request Official ACESD Certificates',
        'description' => 'Select completed institute enrollments below to submit batch certificate issuance requests.',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('dashboard.php')],
            ['label' => 'Certificate Requests', 'url' => instituteUrl('certificates/requests.php')],
            ['label' => 'New Request'],
        ],
        'actions'     => '<a href="' . e(instituteUrl('certificates/requests.php')) . '" class="btn btn-outline"><i class="fas fa-list"></i><span>View Submitted Requests</span></a>',
    ]) ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <?= renderListingKpiGrid([
        ['kpi_key' => 'eligible', 'label' => 'Eligible Enrollments', 'value' => count($eligible), 'sub' => 'Completed without open request', 'icon' => 'fa-solid fa-user-check', 'icon_class' => 'icon-emerald', 'tone' => 'emerald'],
    ], 'listingKpiGrid', 'booking-kpi-grid--3') ?>

    <section class="table-card">
        <?= renderListingSectionHeader('Eligible Completed Students', count($eligible)) ?>
        <?php if (empty($eligible)): ?>
            <?= renderListingEmptyState('No Eligible Students Awaiting Request', 'No completed enrollments are awaiting certificate request submission.', '<a href="' . e(instituteUrl('students/index.php?status=active')) . '" class="btn btn-primary">Mark Course Completion</a>', 'fas fa-certificate') ?>
        <?php else: ?>
            <form method="POST" id="certRequestBatchForm">
                <?= instituteCsrfField() ?>
                <div class="modern-table-container">
                    <table class="modern-table">
                        <thead>
                            <tr>
                                <th style="width:36px;"><input type="checkbox" id="chkAll" onchange="toggleAllCertReq(this.checked)" aria-label="Select all" /></th>
                                <th class="col-priority-1" style="width:68px;">Sr. No.</th>
                                <th>Student</th>
                                <th>Course &amp; Enroll No.</th>
                                <th class="col-priority-3">Centre Code</th>
                                <th class="col-priority-2">Completion Date &amp; Grade</th>
                                <th class="text-right">Certification Fee</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($eligible as $idx => $el):
                                $srNo  = $idx + 1;
                                $scVal = (int)$el['student_course_id'];
                            ?>
                            <tr>
                                <td><input type="checkbox" name="student_course_ids[]" value="<?= $scVal ?>" class="req-chk form-check-input" onchange="syncReqChk(this)" /></td>
                                <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                                <td title="<?= e($el['student_name'] . ' (' . $el['student_code'] . ')') ?>">
                                    <div class="tbl-primary-text"><?= e($el['student_name']) ?></div>
                                </td>
                                <td>
                                    <div class="font-semibold text-xs"><?= e($el['course_title']) ?></div>
                                    <div class="font-mono text-xs text-slate-500"><?= e($el['enrollment_no'] ?? '') ?></div>
                                </td>
                                <td class="col-priority-3 font-mono text-xs"><?= e($__instCentre['centre_code'] ?? '') ?></td>
                                <td class="col-priority-2 text-xs"><?= e($el['completion_date']) ?> (<?= e($el['completion_grade'] ?: '—') ?>)</td>
                                <td class="text-right font-mono font-bold">&#8377;<?= number_format((float)$el['certification_fee'], 2) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile App-Like Selectable Cards (<= 768px) -->
                <div class="cards-grid">
                    <?php foreach ($eligible as $idx => $el):
                        $srNo  = $idx + 1;
                        $scVal = (int)$el['student_course_id'];
                    ?>
                    <div class="mv-booking-card-wrapper">
                        <label class="mv-booking-card block cursor-pointer">
                            <div class="mv-card-header">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <input type="checkbox" value="<?= $scVal ?>" class="req-chk-mob form-check-input" onchange="syncReqChk(this)" />
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <span class="col-sr-no font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded"><?= $srNo ?></span>
                                            <div class="mv-card-title truncate"><?= e($el['student_name']) ?></div>
                                        </div>
                                        <div class="mv-card-sub"><?= e($el['course_title']) ?></div>
                                    </div>
                                </div>
                                <span class="font-mono font-bold text-xs text-[#002d54]">&#8377;<?= number_format((float)$el['certification_fee'], 0) ?></span>
                            </div>
                            <div class="text-xs text-slate-500 mt-1">Completed: <?= e($el['completion_date']) ?> (<?= e($el['completion_grade'] ?: '—') ?>)</div>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="p-4 border-t border-slate-100 grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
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
            <script>
            function toggleAllCertReq(checked) {
                document.querySelectorAll('.req-chk, .req-chk-mob').forEach(c => c.checked = checked);
            }
            function syncReqChk(el) {
                const v = el.value;
                document.querySelectorAll('.req-chk[value="' + v + '"], .req-chk-mob[value="' + v + '"]').forEach(c => {
                    if (c !== el) c.checked = el.checked;
                });
            }
            </script>
        <?php endif; ?>
    </section>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
