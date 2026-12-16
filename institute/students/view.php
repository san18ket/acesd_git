<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$studentDbId = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $studentDbId > 0) {
    instituteAssertWritable(instituteUrl('students/view.php?id=' . $studentDbId));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_stu_view_err', 'Security token invalid or expired.');
    } else {
        $act  = (string)($_POST['action'] ?? '');
        $scId = (int)($_POST['student_course_id'] ?? 0);
        if ($act === 'mark_complete' && $scId > 0) {
            $res = markInstituteCourseCompleted(
                INSTITUTE_CENTRE_ID,
                $scId,
                $_POST,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
            );
            flashSet(!empty($res['success']) ? 'inst_stu_view_ok' : 'inst_stu_view_err', (string)($res['message'] ?? 'Updated.'));
        } elseif ($act === 'request_certificate' && $scId > 0) {
            $res = submitCertificateRequests(
                INSTITUTE_CENTRE_ID,
                [$scId],
                ['remarks' => trim((string)($_POST['remarks'] ?? ''))],
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : null
            );
            if (!empty($res['success'])) {
                $rno = (string)($res['created'][0]['request_no'] ?? '');
                flashSet('inst_stu_view_ok', 'Certificate request submitted' . ($rno !== '' ? " ({$rno})" : '') . '.');
            } else {
                flashSet('inst_stu_view_err', (string)($res['message'] ?? 'Unable to submit certificate request.'));
            }
        }
    }
    header('Location: ' . instituteUrl('students/view.php?id=' . $studentDbId));
    exit;
}

$scoped      = $studentDbId > 0 ? getInstituteStudentScoped(INSTITUTE_CENTRE_ID, $studentDbId) : null;
if (!$scoped) {
    http_response_code(403);
    exit('Student record not found under your Authorized Training Institute.');
}

$student     = $scoped;
$enrollments = (array)($scoped['institute_enrollments'] ?? []);
$flashOk     = flashGet('inst_stu_view_ok');
$flashErr    = flashGet('inst_stu_view_err');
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

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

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
                    <thead><tr><th class="col-priority-1" style="width:68px;">Sr. No.</th><th>Course</th><th>Enrollment No.</th><th class="col-priority-3">Source</th><th>Training Status</th><th>Certificate</th><th class="text-right">Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($enrollments as $idx => $eRow):
                            $srNo = $idx + 1;
                            $est  = (string)($eRow['status'] ?? '');
                            $scId = (int)($eRow['id'] ?? 0);
                        ?>
                        <tr>
                            <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>
                            <td class="font-semibold" title="<?= e($eRow['course_title'] . ' (' . $eRow['course_code'] . ')') ?>"><?= e($eRow['course_title']) ?></td>
                            <td class="font-mono text-xs"><?= e($eRow['enrollment_no'] ?? '') ?></td>
                            <td class="col-priority-3 text-xs"><?= e(ucfirst((string)($eRow['registration_source'] ?? 'self'))) ?></td>
                            <td title="<?= !empty($eRow['completion_grade']) ? 'Grade: ' . e($eRow['completion_grade']) : '' ?>">
                                <span class="cust-toggle-pill <?= $est === 'certified' ? 'is-active' : ($est === 'completed' ? 'is-info' : 'is-warning') ?>">
                                    <?= e(ucfirst($est)) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($eRow['issued_cert_code'])): ?>
                                    <a href="<?= e(appUrl('verify-certificate.php?id=' . urlencode((string)$eRow['issued_cert_code']))) ?>" target="_blank" class="badge bg-emerald-100 text-emerald-800 font-mono no-underline">
                                        <?= e($eRow['issued_cert_code']) ?>
                                    </a>
                                <?php elseif (!empty($eRow['cert_req_no'])): ?>
                                    <span class="font-mono text-xs text-sky-700"><?= e($eRow['cert_req_no']) ?></span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($est === 'active' && !instituteIsReadOnly()): ?>
                                    <button type="button" class="btn btn-xs btn-outline-success" data-bs-toggle="modal" data-bs-target="#markCompleteViewModal"
                                        data-sc-id="<?= $scId ?>" data-course="<?= e($eRow['course_title']) ?>">
                                        <i class="fas fa-check-circle mr-1"></i>Mark Complete
                                    </button>
                                <?php elseif ($est === 'completed' && empty($eRow['cert_req_no']) && empty($eRow['issued_cert_code']) && !instituteIsReadOnly()): ?>
                                    <form method="POST" class="inline m-0">
                                        <?= instituteCsrfField() ?>
                                        <input type="hidden" name="action" value="request_certificate" />
                                        <input type="hidden" name="student_course_id" value="<?= $scId ?>" />
                                        <button type="submit" class="btn btn-xs btn-primary" style="background:#002d54;border-color:#002d54;"><i class="fas fa-paper-plane mr-1"></i>Request Certificate</button>
                                    </form>
                                <?php elseif (!empty($eRow['cert_req_id'])): ?>
                                    <a href="<?= e(instituteUrl('payments/pay.php?request_id=' . (int)$eRow['cert_req_id'])) ?>" class="btn btn-xs btn-outline-primary">Payment</a>
                                <?php else: ?>
                                    <span class="text-xs text-slate-400">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Mark Complete Modal -->
    <div class="modal fade" id="markCompleteViewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content rounded-4 border-0 shadow-lg">
                <?= instituteCsrfField() ?>
                <input type="hidden" name="action" value="mark_complete" />
                <input type="hidden" name="student_course_id" id="mcvScId" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-slate-900">Mark Course Completed</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-3 text-xs">
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-2.5">Course: <strong id="mcvCourse"></strong></div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="form-label font-bold">Completion Date *</label>
                            <input type="date" name="completed_at" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required class="form-control form-control-sm" />
                        </div>
                        <div>
                            <label class="form-label font-bold">Grade (Optional)</label>
                            <select name="grade" class="form-select form-select-sm">
                                <option value="">-- Select Grade --</option>
                                <?php foreach (VALID_COMPLETION_GRADES as $gr): ?>
                                    <option value="<?= e($gr) ?>"><?= e($gr) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="form-label font-bold">Remarks (Optional)</label>
                        <input type="text" name="remarks" maxlength="500" class="form-control form-control-sm" />
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-success font-semibold">Confirm Completion</button>
                </div>
            </form>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    document.getElementById('markCompleteViewModal')?.addEventListener('show.bs.modal', ev => {
        const b = ev.detail?.relatedTarget ?? ev.relatedTarget;
        if (!b) return;
        document.getElementById('mcvScId').value = b.getAttribute('data-sc-id') || '';
        document.getElementById('mcvCourse').textContent = b.getAttribute('data-course') || '';
    });
    </script>
</body>
</html>
