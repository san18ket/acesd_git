<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('students/inquiries.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_inq_err', 'Security token invalid or expired.');
    } else {
        $act = (string)($_POST['action'] ?? '');
        $iid = (int)($_POST['inquiry_id'] ?? 0);
        if ($act === 'accept' && $iid > 0) {
            $res = acceptInquiry(
                $iid,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : 0,
                ['batch_name' => trim((string)($_POST['batch_name'] ?? ''))],
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_CENTRE_ID
            );
            if (!empty($res['success'])) {
                flashSet('inst_stu_ok', 'Inquiry accepted! Student moved to All Students (Student ID: ' . $res['student_id'] . ').');
                header('Location: ' . instituteUrl('students/index.php'));
                exit;
            }
            flashSet('inst_inq_err', (string)($res['message'] ?? 'Unable to accept inquiry.'));
        } elseif ($act === 'reject' && $iid > 0) {
            $reason = trim((string)($_POST['reason'] ?? ''));
            $res = rejectInquiry(
                $iid,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : 0,
                $reason,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_CENTRE_ID
            );
            flashSet(!empty($res['success']) ? 'inst_inq_ok' : 'inst_inq_err',
                !empty($res['success']) ? 'Student inquiry rejected and moved to Rejected Students.' : (string)($res['message'] ?? 'Unable to reject inquiry.')
            );
        }
    }
    header('Location: ' . instituteUrl('students/inquiries.php'));
    exit;
}

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 20;
$status = 'Pending';
$search = trim((string)($_GET['search'] ?? ''));
$inqStats = getInquiryStats(INSTITUTE_CENTRE_ID);

$list = listInquiries([
    'centre_id' => INSTITUTE_CENTRE_ID,
    'status'    => $status,
    'search'    => $search,
], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$flashOk  = flashGet('inst_inq_ok');
$flashErr = flashGet('inst_inq_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Student Inquiries — <?= e($__instCentre['centre_name'] ?? 'Institute Portal') ?></title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Student Management</div>
            <h1 class="page-title">Pending Student Inquiries (<?= (int)$total ?>)</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="<?= e(instituteUrl('students/rejected.php')) ?>" class="btn btn-sm btn-outline-danger">
                <i class="fas fa-user-times mr-1"></i> Rejected Students (<?= (int)($inqStats['Rejected'] ?? 0) ?>)
            </a>
            <a href="<?= e(instituteUrl('students/register.php')) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">
                <i class="fas fa-user-plus mr-1"></i> Direct Register Student
            </a>
        </div>
    </div>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="glass-card mb-4">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <?php if (defined('INSTITUTE_ACTIVE_CONTEXT')): ?>
                <input type="hidden" name="ctx" value="<?= e(INSTITUTE_ACTIVE_CONTEXT) ?>" />
            <?php endif; ?>
            <div class="md:col-span-6"><input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Search inquiry ref, student name, mobile, email..." /></div>
            <div class="md:col-span-3">
                <select name="status" class="form-select">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="Pending" <?= $status === 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="Accepted" <?= $status === 'Accepted' ? 'selected' : '' ?>>Accepted</option>
                    <option value="Rejected" <?= $status === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
                </select>
            </div>
            <div class="md:col-span-3 flex gap-2">
                <button type="submit" class="btn btn-primary flex-1" style="background:#002d54;border-color:#002d54;">Filter</button>
                <a href="<?= e(instituteUrl('students/inquiries.php')) ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="glass-card">
        <?php if (empty($rows)): ?>
            <div class="py-10 text-center text-slate-500">No student inquiries found for your institute.</div>
        <?php else: ?>
            <div class="table-responsive hidden md:block">
                <table class="table align-middle text-xs">
                    <thead>
                        <tr>
                            <th>Inquiry Ref</th>
                            <th>Student Details</th>
                            <th>Course(s)</th>
                            <th>Source</th>
                            <th>Submitted</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $st = (string)($r['status'] ?? 'Pending');
                            $cNames = array_map(static fn($c) => (string)$c['name'], (array)($r['courses'] ?? []));
                        ?>
                        <tr>
                            <td>
                                <div class="font-mono font-bold"><?= e($r['application_no']) ?></div>
                                <div class="font-mono text-sky-700"><?= e($__instCentre['centre_code'] ?? '') ?></div>
                            </td>
                            <td>
                                <div class="font-bold text-slate-900"><?= e($r['full_name']) ?></div>
                                <div class="text-slate-500"><?= e($r['mobile']) ?> • <?= e($r['email']) ?></div>
                            </td>
                            <td><?= e(implode(', ', $cNames) ?: '—') ?></td>
                            <td><span class="badge bg-indigo-100 text-indigo-800"><?= e(ucfirst((string)($r['registration_source'] ?? 'self'))) ?> Registration</span></td>
                            <td><?= e($r['registration_date']) ?></td>
                            <td>
                                <span class="badge <?= $st === 'Accepted' ? 'bg-emerald-100 text-emerald-800' : ($st === 'Rejected' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') ?>">
                                    <?= e($st) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <?php if ($st === 'Pending' && !instituteIsReadOnly()): ?>
                                    <form method="POST" class="inline">
                                        <?= instituteCsrfField() ?>
                                        <input type="hidden" name="action" value="accept" />
                                        <input type="hidden" name="inquiry_id" value="<?= (int)$r['id'] ?>" />
                                        <button type="submit" class="btn btn-sm btn-success">Accept</button>
                                    </form>
                                    <form method="POST" class="inline">
                                        <?= instituteCsrfField() ?>
                                        <input type="hidden" name="action" value="reject" />
                                        <input type="hidden" name="inquiry_id" value="<?= (int)$r['id'] ?>" />
                                        <input type="hidden" name="reason" value="Rejected by institute during screening." />
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Reject</button>
                                    </form>
                                <?php elseif ($st === 'Accepted' && !empty($r['approved_student_id'])): ?>
                                    <a href="<?= e(instituteUrl('students/view.php?id=' . (int)$r['approved_student_id'])) ?>" class="btn btn-sm btn-outline-primary">View Student</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Cards -->
            <div class="grid gap-3 md:hidden">
                <?php foreach ($rows as $r):
                    $st = (string)($r['status'] ?? 'Pending');
                    $cNames = array_map(static fn($c) => (string)$c['name'], (array)($r['courses'] ?? []));
                ?>
                <div class="border border-slate-200 rounded-2xl p-3 bg-white text-xs">
                    <div class="flex justify-between">
                        <span class="font-mono font-bold"><?= e($r['application_no']) ?></span>
                        <span class="badge bg-slate-100 text-slate-800"><?= e($st) ?></span>
                    </div>
                    <div class="font-bold text-sm mt-1"><?= e($r['full_name']) ?></div>
                    <div class="text-slate-600"><?= e($r['mobile']) ?> • <?= e(implode(', ', $cNames)) ?></div>
                    <?php if ($st === 'Pending' && !instituteIsReadOnly()): ?>
                    <div class="flex gap-2 mt-3">
                        <form method="POST" class="flex-1">
                            <?= instituteCsrfField() ?>
                            <input type="hidden" name="action" value="accept" />
                            <input type="hidden" name="inquiry_id" value="<?= (int)$r['id'] ?>" />
                            <button type="submit" class="btn btn-sm btn-success w-full">Accept</button>
                        </form>
                        <form method="POST" class="flex-1">
                            <?= instituteCsrfField() ?>
                            <input type="hidden" name="action" value="reject" />
                            <input type="hidden" name="inquiry_id" value="<?= (int)$r['id'] ?>" />
                            <input type="hidden" name="reason" value="Rejected by institute during screening." />
                            <button type="submit" class="btn btn-sm btn-outline-danger w-full">Reject</button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?= renderInstitutePagination('students/inquiries.php', ['status' => $status, 'search' => $search], $page, $totalPages) ?>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
