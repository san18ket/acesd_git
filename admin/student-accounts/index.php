<?php
$requiredPermission = 'student_accounts_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('sa_error', 'Invalid CSRF security token. Please refresh and try again.');
        redirect('index.php');
    }

    $action    = trim((string)($_POST['action'] ?? ''));
    $accountId = (int)($_POST['account_id'] ?? 0);
    $adminId   = (int)($_SESSION['admin_id'] ?? 0);

    if ($action === 'set_status') {
        $newStatus = trim((string)($_POST['new_status'] ?? ''));
        $res = setStudentAccountStatus($accountId, $newStatus, $adminId);
        flashSet($res['success'] ? 'sa_success' : 'sa_error', (string)$res['message']);
    } elseif ($action === 'send_recovery') {
        $res = adminInitiateStudentRecovery($accountId, $adminId);
        flashSet($res['success'] ? 'sa_success' : 'sa_error', (string)$res['message']);
    }

    redirect('index.php');
}

$page       = max(1, (int)($_GET['page'] ?? 1));
$limit      = 20;
$search     = trim((string)($_GET['search'] ?? ''));
$status     = trim((string)($_GET['status'] ?? 'all'));
$list       = listStudentAccounts(['search' => $search, 'status' => $status], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$flashSuccess = flashGet('sa_success');
$flashError   = flashGet('sa_error');
$csrf         = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex justify-between items-center flex-wrap gap-3">
        <div>
            <div class="text-xs text-slate-500 font-semibold uppercase" style="letter-spacing:.08em;">Student Management</div>
            <h1 class="page-title">Student Accounts (<?= number_format($total) ?>)</h1>
        </div>
        <a href="<?= e(adminUrl('students/index.php')) ?>" class="btn-outline-grad">
            <i class="fas fa-user-graduate mr-1"></i> Official Student Registry
        </a>
    </div>

    <?php if ($flashSuccess): ?>
        <div class="alert alert-success alert-dismissible rounded-2xl" role="alert">
            <i class="fas fa-check-circle mr-1"></i> <?= e($flashSuccess) ?>
            <button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert alert-danger alert-dismissible rounded-2xl" role="alert">
            <i class="fas fa-exclamation-circle mr-1"></i> <?= e($flashError) ?>
            <button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="glass-card mb-4">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-6">
                <label class="form-label">Search Account / Email / Student ID</label>
                <input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Search by name, email, account code, mobile, or student code..." />
            </div>
            <div class="md:col-span-4">
                <label class="form-label">Account Status</label>
                <select name="status" class="form-select">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="pending_verification" <?= $status === 'pending_verification' ? 'selected' : '' ?>>Pending Verification</option>
                    <option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                </select>
            </div>
            <div class="md:col-span-2 flex gap-2">
                <button type="submit" class="btn-primary-grad flex-1 justify-center"><i class="fas fa-search"></i> Filter</button>
                <?php if ($search !== '' || $status !== 'all'): ?>
                    <a href="index.php" class="btn-outline-grad" title="Reset"><i class="fas fa-times"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="glass-card">
        <div class="overflow-x-auto">
            <table class="table w-full">
                <thead>
                    <tr>
                        <th>Account</th>
                        <th>Contact</th>
                        <th>Linked Student Profile</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-10 text-slate-400">
                                <i class="fas fa-user-shield text-3xl mb-2 block"></i>
                                No student accounts match the selected filter.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $st = (string)$row['status'];
                            $badgeClass = match ($st) {
                                'active' => 'bg-emerald-100 text-emerald-700',
                                'suspended' => 'bg-red-100 text-red-700',
                                default => 'bg-amber-100 text-amber-800',
                            };
                            ?>
                            <tr>
                                <td>
                                    <div class="font-bold text-slate-800 text-sm"><?= e($row['full_name']) ?></div>
                                    <div class="text-xs font-mono text-[#0369a1]"><?= e($row['account_code']) ?></div>
                                </td>
                                <td>
                                    <div class="text-xs font-semibold text-slate-700"><?= e($row['email']) ?></div>
                                    <div class="text-xs text-slate-500"><?= e($row['mobile'] ?: 'No mobile') ?></div>
                                </td>
                                <td>
                                    <?php if (!empty($row['student_code'])): ?>
                                        <span class="badge bg-sky-100 text-sky-800"><?= e($row['student_code']) ?></span>
                                        <div class="text-xs text-slate-500 mt-0.5"><?= e($row['linked_student_name'] ?? '') ?></div>
                                    <?php else: ?>
                                        <span class="text-xs text-slate-400 italic">Not linked yet</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $badgeClass ?>"><?= e(str_replace('_', ' ', $st)) ?></span>
                                </td>
                                <td class="text-xs text-slate-600">
                                    <?= !empty($row['last_login_at']) ? e($row['last_login_at']) : '<span class="text-slate-400">Never</span>' ?>
                                </td>
                                <td class="text-right">
                                    <div class="inline-flex gap-1.5 flex-wrap justify-end">
                                        <a href="view.php?id=<?= (int)$row['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-eye"></i> Manage</a>
                                        <?php if ($st !== 'active'): ?>
                                            <form method="POST" class="inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="set_status" />
                                                <input type="hidden" name="account_id" value="<?= (int)$row['id'] ?>" />
                                                <input type="hidden" name="new_status" value="active" />
                                                <button type="submit" class="btn btn-sm bg-emerald-600 text-white hover:bg-emerald-700">Activate</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" class="inline" onsubmit="return confirm('Suspend student account access?');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="set_status" />
                                                <input type="hidden" name="account_id" value="<?= (int)$row['id'] ?>" />
                                                <input type="hidden" name="new_status" value="suspended" />
                                                <button type="submit" class="btn btn-sm bg-amber-600 text-white hover:bg-amber-700">Suspend</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="flex justify-between items-center flex-wrap gap-3 mt-4 pt-3 border-t border-slate-100">
                <div class="text-xs text-slate-500">Page <?= $page ?> of <?= $totalPages ?> (<?= number_format($total) ?> total)</div>
                <div class="flex gap-1">
                    <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                        <a href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>" class="btn btn-sm <?= $p === $page ? 'btn-primary-grad' : 'btn-outline-secondary' ?>"><?= $p ?></a>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
    <script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
</body>
</html>
