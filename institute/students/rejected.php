<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../../functions/inquiries.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('students/rejected.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_rej_err', 'Security token invalid or expired.');
    } else {
        $act = (string)($_POST['action'] ?? '');
        $iid = (int)($_POST['inquiry_id'] ?? 0);
        if ($act === 'reopen' && $iid > 0) {
            $res = reopenInquiry(
                $iid,
                INSTITUTE_IS_DELEGATED ? INSTITUTE_ADMIN_ID : 0,
                INSTITUTE_ACCOUNT_ID > 0 ? INSTITUTE_ACCOUNT_ID : null,
                INSTITUTE_CENTRE_ID
            );
            flashSet(!empty($res['success']) ? 'inst_rej_ok' : 'inst_rej_err',
                !empty($res['success'])
                    ? 'Student inquiry reopened and moved back to Pending Student Inquiries.'
                    : (string)($res['message'] ?? 'Unable to reopen inquiry.')
            );
        }
    }
    header('Location: ' . instituteUrl('students/rejected.php'));
    exit;
}

$page       = max(1, (int)($_GET['page'] ?? 1));
$limit      = 20;
$search     = trim((string)($_GET['search'] ?? ''));
$res        = listInquiries(['centre_id' => INSTITUTE_CENTRE_ID, 'status' => 'Rejected', 'search' => $search], $page, $limit);
$rows       = $res['rows'];
$total      = (int)$res['total'];
$totalPages = max(1, (int)ceil($total / $limit));
$inqStats   = getInquiryStats(INSTITUTE_CENTRE_ID);

$ok  = flashGet('inst_rej_ok');
$err = flashGet('inst_rej_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Rejected Students — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Student Management</div>
            <h1 class="page-title">Rejected Students (<?= $total ?>)</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="<?= e(instituteUrl('students/inquiries.php')) ?>" class="btn btn-sm btn-outline-primary">
                <i class="fas fa-inbox mr-1"></i> Pending Inquiries (<?= (int)($inqStats['Pending'] ?? 0) ?>)
            </a>
            <a href="<?= e(instituteUrl('students/index.php')) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">
                <i class="fas fa-users mr-1"></i> All Students
            </a>
        </div>
    </div>

    <?php if ($ok): ?>
        <div class="alert alert-success flex flex-wrap items-center justify-between gap-2 mb-4" role="alert">
            <span><i class="fas fa-check-circle mr-1"></i> <?= e($ok) ?></span>
            <a href="<?= e(instituteUrl('students/inquiries.php')) ?>" class="btn btn-sm btn-outline-success">View Pending Inquiries</a>
        </div>
    <?php endif; ?>
    <?php if ($err): ?>
        <div class="alert alert-danger flex items-center gap-2 mb-4" role="alert">
            <i class="fas fa-exclamation-triangle"></i> <span><?= e($err) ?></span>
        </div>
    <?php endif; ?>

    <div class="glass-card mb-4">
        <form method="GET" action="<?= e(instituteUrl('students/rejected.php')) ?>" class="flex flex-wrap gap-3 items-end">
            <?php if (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== ''): ?>
                <input type="hidden" name="ctx" value="<?= e(INSTITUTE_ACTIVE_CONTEXT) ?>" />
            <?php endif; ?>
            <div class="flex-1 min-w-[220px]">
                <label class="text-xs font-semibold text-slate-600 mb-1 block">Search Rejected Students</label>
                <input type="text" name="search" value="<?= e($search) ?>" class="form-control" placeholder="Search by application no, student name, mobile or email..." />
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary" style="background:#002d54;border-color:#002d54;">
                    <i class="fas fa-search mr-1"></i> Search
                </button>
                <a href="<?= e(instituteUrl('students/rejected.php')) ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="glass-card">
        <?php if (empty($rows)): ?>
            <div class="py-12 text-center text-slate-500">
                <i class="fas fa-user-times text-3xl text-slate-300 mb-2 block"></i>
                <div class="font-semibold text-slate-700">No rejected student inquiries found.</div>
                <div class="text-xs mt-1">Any inquiry rejected from Pending Student Inquiries appears here for review or reopening.</div>
            </div>
        <?php else: ?>
            <div class="table-responsive hidden md:block">
                <table class="table align-middle text-xs">
                    <thead>
                        <tr>
                            <th>Ref &amp; Student</th>
                            <th>Source</th>
                            <th>Courses</th>
                            <th>Rejection Reason</th>
                            <th>Rejected On</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row):
                            $courseNames = array_map(static fn($c) => (string)$c['name'], $row['courses'] ?? []);
                            $reasonText  = trim((string)($row['admin_notes'] ?? ''));
                            $rejDate     = !empty($row['reviewed_at']) ? date('d M Y, h:i A', strtotime((string)$row['reviewed_at'])) : date('d M Y', strtotime((string)$row['created_at']));
                            $revBy       = trim((string)($row['reviewer_institute_username'] ?? $row['reviewer_name'] ?? ''));
                        ?>
                        <tr>
                            <td>
                                <div class="font-mono text-rose-700 font-bold"><?= e($row['application_no']) ?></div>
                                <div class="font-bold text-slate-900 mt-0.5"><?= e($row['full_name']) ?></div>
                                <div class="text-slate-500"><?= e($row['mobile']) ?> &bull; <?= e($row['email']) ?></div>
                            </td>
                            <td>
                                <span class="badge bg-indigo-100 text-indigo-800"><?= e(ucfirst((string)($row['registration_source'] ?? 'self'))) ?></span>
                            </td>
                            <td>
                                <div class="font-semibold text-slate-800"><?= e(implode(', ', $courseNames) ?: '—') ?></div>
                            </td>
                            <td>
                                <div class="text-rose-800 bg-rose-50 border border-rose-200 rounded-lg px-2.5 py-1.5 max-w-xs">
                                    <?= e($reasonText !== '' ? $reasonText : 'Rejected without specific note') ?>
                                </div>
                            </td>
                            <td>
                                <div class="text-slate-700 font-medium"><?= e($rejDate) ?></div>
                                <?php if ($revBy !== ''): ?>
                                    <div class="text-slate-400 mt-0.5">By <?= e($revBy) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if (!instituteIsReadOnly()): ?>
                                    <form method="POST" action="<?= e(instituteUrl('students/rejected.php')) ?>" class="inline">
                                        <?= instituteCsrfField() ?>
                                        <input type="hidden" name="action" value="reopen" />
                                        <input type="hidden" name="inquiry_id" value="<?= (int)$row['id'] ?>" />
                                        <button type="submit" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-undo mr-1"></i> Reopen to Inquiries
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge bg-slate-100 text-slate-600">View Only</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Cards -->
            <div class="grid gap-3 md:hidden">
                <?php foreach ($rows as $row):
                    $courseNames = array_map(static fn($c) => (string)$c['name'], $row['courses'] ?? []);
                    $reasonText  = trim((string)($row['admin_notes'] ?? ''));
                    $rejDate     = !empty($row['reviewed_at']) ? date('d M Y', strtotime((string)$row['reviewed_at'])) : date('d M Y', strtotime((string)$row['created_at']));
                ?>
                <div class="border border-rose-200 rounded-2xl p-3 bg-white text-xs">
                    <div class="flex justify-between items-start gap-2">
                        <span class="font-mono font-bold text-rose-700"><?= e($row['application_no']) ?></span>
                        <span class="badge bg-rose-100 text-rose-800">Rejected</span>
                    </div>
                    <div class="font-bold text-sm text-slate-900 mt-1"><?= e($row['full_name']) ?></div>
                    <div class="text-slate-500"><?= e($row['mobile']) ?> &bull; <?= e($row['email']) ?></div>
                    <div class="mt-2 font-semibold text-slate-800"><?= e(implode(', ', $courseNames) ?: '—') ?></div>
                    <div class="mt-2 text-rose-800 bg-rose-50 border border-rose-200 rounded-lg p-2">
                        <strong>Reason:</strong> <?= e($reasonText !== '' ? $reasonText : 'Rejected without specific note') ?>
                    </div>
                    <div class="text-slate-400 mt-1.5">Rejected on <?= e($rejDate) ?></div>
                    <?php if (!instituteIsReadOnly()): ?>
                        <form method="POST" action="<?= e(instituteUrl('students/rejected.php')) ?>" class="mt-2.5">
                            <?= instituteCsrfField() ?>
                            <input type="hidden" name="action" value="reopen" />
                            <input type="hidden" name="inquiry_id" value="<?= (int)$row['id'] ?>" />
                            <button type="submit" class="btn btn-sm btn-outline-primary w-full">
                                <i class="fas fa-undo mr-1"></i> Reopen to Inquiries
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>

            <?= renderInstitutePagination('students/rejected.php', ['search' => $search], $page, $totalPages) ?>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
