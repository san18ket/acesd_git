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
                    <thead><tr><th style="width:68px;">Sr. No.</th><th>Student</th><th class="col-priority-2">Course</th><th class="col-priority-3">Joined</th><th class="table-col-actions text-right">Actions</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $idx => $r):
                            $serialNo = $idx + 1;
                            $compPayload = htmlspecialchars((string)json_encode([
                                'student_course_id' => (int)$r['student_course_id'],
                                'student_name'      => (string)$r['student_name'],
                                'student_code'      => (string)$r['student_code'],
                                'course_title'      => (string)$r['course_title'],
                                'enrollment_no'     => (string)($r['enrollment_no'] ?? ''),
                            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES);
                            $stuViewUrl = instituteUrl('students/view.php?id=' . (int)$r['student_db_id']);
                            ob_start();
                            if (!instituteIsReadOnly()): ?>
                                <button type="button" class="action-dropdown-item success js-open-complete" data-bs-toggle="modal" data-bs-target="#completeCourseModal" data-comp="<?= $compPayload ?>">
                                    <i class="fas fa-clipboard-check"></i> <span>Mark Completed</span>
                                </button>
                                <div class="action-dropdown-divider"></div>
                            <?php endif; ?>
                            <a href="<?= e($stuViewUrl) ?>" class="action-dropdown-item view">
                                <i class="fas fa-eye"></i> <span>View Student</span>
                            </a>
                            <?php
                            $menuHtml = (string)ob_get_clean();
                        ?>
                        <tr>
                            <td class="font-mono font-bold text-xs text-slate-600" style="width:68px;" title="Student ID: <?= e($r['student_code']) ?><?= !empty($r['enrollment_no']) ? ' | Enroll No: ' . e($r['enrollment_no']) : '' ?>"><?= $serialNo ?></td>
                            <td class="font-semibold text-[#082038]" title="<?= e($r['student_name'] . ' (' . $r['student_code'] . ')') ?>"><?= e($r['student_name']) ?></td>
                            <td class="col-priority-2 text-xs text-slate-700" title="<?= e($r['course_title'] . (!empty($r['enrollment_no']) ? ' (' . $r['enrollment_no'] . ')' : '')) ?>"><?= e($r['course_title']) ?></td>
                            <td class="col-priority-3 text-xs text-slate-600"><?= e($r['enrollment_date']) ?></td>
                            <td class="table-col-actions text-right">
                                <?= renderListingActionMenuWrap($menuHtml) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $idx => $r):
                    $serialNo = $idx + 1;
                    $compPayload = htmlspecialchars((string)json_encode([
                        'student_course_id' => (int)$r['student_course_id'],
                        'student_name'      => (string)$r['student_name'],
                        'student_code'      => (string)$r['student_code'],
                        'course_title'      => (string)$r['course_title'],
                        'enrollment_no'     => (string)($r['enrollment_no'] ?? ''),
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES);
                    $stuViewUrl = instituteUrl('students/view.php?id=' . (int)$r['student_db_id']);
                    ob_start();
                    if (!instituteIsReadOnly()): ?>
                        <button type="button" class="action-dropdown-item success js-open-complete" data-bs-toggle="modal" data-bs-target="#completeCourseModal" data-comp="<?= $compPayload ?>">
                            <i class="fas fa-clipboard-check"></i> <span>Mark Completed</span>
                        </button>
                        <div class="action-dropdown-divider"></div>
                    <?php endif; ?>
                    <a href="<?= e($stuViewUrl) ?>" class="action-dropdown-item view">
                        <i class="fas fa-eye"></i> <span>View Student</span>
                    </a>
                    <?php
                    $mobMenuHtml = (string)ob_get_clean();
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($r['student_name']) ?></div>
                                <div class="mv-card-sub truncate">#<?= $serialNo ?> &bull; <?= e($r['student_code']) ?> &bull; <?= e($r['course_title']) ?></div>
                            </div>
                            <span class="cust-toggle-pill is-warning">Active</span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Joined</span>
                                <span class="mv-meta-val"><?= e($r['enrollment_date'] ?: '—') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Enroll No</span>
                                <span class="mv-meta-val font-mono"><?= e($r['enrollment_no'] ?: '—') ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions justify-end">
                            <?= renderListingActionMenuWrap($mobMenuHtml) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    </div>

    <!-- Course Completion Modal -->
    <div class="modal fade" id="completeCourseModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content rounded-4 border-0 shadow-lg">
                <?= instituteCsrfField() ?>
                <input type="hidden" name="student_course_id" id="compScId" />
                <div class="modal-header border-bottom">
                    <h5 class="modal-title font-bold text-slate-900">
                        <i class="fas fa-clipboard-check text-emerald-600 mr-2"></i>Mark Course Completed
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body space-y-3 text-xs">
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Student:</span><strong id="compStuName" class="text-slate-900"></strong></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Student ID:</span><span id="compStuCode" class="font-mono text-sky-700 font-bold"></span></div>
                        <div class="flex justify-between gap-2"><span class="text-slate-500">Course:</span><span id="compCourseTitle" class="font-semibold text-slate-800"></span></div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="form-label font-bold text-slate-700" for="compDateInput">Completion Date *</label>
                            <input type="date" id="compDateInput" name="completed_at" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required class="form-control form-control-sm" />
                        </div>
                        <div>
                            <label class="form-label font-bold text-slate-700" for="compGradeInput">Grade / Result</label>
                            <select id="compGradeInput" name="grade" class="form-control form-control-sm">
                                <option value="">Select Grade (Optional)</option>
                                <option value="A+">A+</option>
                                <option value="A">A</option>
                                <option value="B+">B+</option>
                                <option value="B">B</option>
                                <option value="C+">C+</option>
                                <option value="C">C</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="form-label font-bold text-slate-700" for="compRemarksInput">Remarks (Optional)</label>
                        <textarea id="compRemarksInput" name="remarks" rows="2" maxlength="200" placeholder="Assessment notes or remarks..." class="form-control form-control-sm"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" <?= instituteIsReadOnly() ? 'disabled' : '' ?> class="btn btn-sm btn-success">
                        <i class="fas fa-check mr-1"></i> Mark Completed
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    (() => {
        const modal = document.getElementById('completeCourseModal');
        if (!modal) return;
        if (modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }

        function fillCompleteModal(btn) {
            if (!btn) return;
            let d = {};
            try { d = JSON.parse(btn.getAttribute('data-comp') || '{}'); } catch {}
            document.getElementById('compScId').value = d.student_course_id || '';
            document.getElementById('compStuName').textContent = d.student_name || '';
            document.getElementById('compStuCode').textContent = d.student_code || '';
            document.getElementById('compCourseTitle').textContent = d.course_title || '';
            document.getElementById('compGradeInput').value = '';
            document.getElementById('compRemarksInput').value = '';
        }

        function showCompleteModal() {
            modal.style.removeProperty('display');
            modal.classList.add('show');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        }

        function hideCompleteModal() {
            modal.style.removeProperty('display');
            modal.classList.remove('show');
            modal.setAttribute('aria-hidden', 'true');
            if (!document.querySelector('.modal.show')) {
                document.body.style.overflow = '';
            }
        }

        modal.addEventListener('show.bs.modal', ev => {
            fillCompleteModal(ev.relatedTarget || null);
            modal.style.removeProperty('display');
        });

        document.addEventListener('click', ev => {
            const btn = ev.target.closest('.js-open-complete');
            if (btn) {
                fillCompleteModal(btn);
                queueMicrotask(() => {
                    if (!modal.classList.contains('show')) {
                        showCompleteModal();
                    }
                });
                return;
            }
            if (modal.classList.contains('show')) {
                const dismiss = ev.target.closest('#completeCourseModal [data-bs-dismiss="modal"]');
                if (dismiss || ev.target === modal) {
                    hideCompleteModal();
                }
            }
        });

        document.addEventListener('keydown', ev => {
            if (ev.key === 'Escape' && modal.classList.contains('show')) {
                hideCompleteModal();
            }
        });
    })();
    </script>
</body>
</html>
