<?php
$requiredPermission = 'student_accounts_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$accountId = (int)($_GET['id'] ?? $_POST['account_id'] ?? 0);
$account   = getStudentAccountById($accountId);
if (!$account) {
    flashSet('sa_error', 'Student account not found.');
    redirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('sa_error', 'Invalid CSRF security token.');
        redirect('view.php?id=' . $accountId);
    }

    $action  = trim((string)($_POST['action'] ?? ''));
    $adminId = (int)($_SESSION['admin_id'] ?? 0);

    if ($action === 'set_status') {
        $res = setStudentAccountStatus($accountId, trim((string)($_POST['new_status'] ?? '')), $adminId);
        flashSet($res['success'] ? 'sa_success' : 'sa_error', (string)$res['message']);
    } elseif ($action === 'link_student') {
        $sidRaw = (int)($_POST['student_db_id'] ?? 0);
        $res = adminLinkStudentAccount($accountId, $sidRaw > 0 ? $sidRaw : null, $adminId);
        flashSet($res['success'] ? 'sa_success' : 'sa_error', (string)$res['message']);
    } elseif ($action === 'send_recovery') {
        $res = adminInitiateStudentRecovery($accountId, $adminId);
        flashSet($res['success'] ? 'sa_success' : 'sa_error', (string)$res['message']);
    }

    redirect('view.php?id=' . $accountId);
}

$account     = getStudentAccountById($accountId);
$linkedSid   = (int)($account['student_id'] ?? 0);
$linkedStu   = $linkedSid > 0 ? getStudentById($linkedSid) : null;
$enrollments = getStudentEnrolledCoursesByAccount($accountId);

$pdo = getPdo();
// Available students for linking (exclude students already linked to other accounts)
$stuStmt = $pdo->prepare('
    SELECT s.`id`, s.`student_id`, s.`full_name`, s.`email`
    FROM `students` s
    LEFT JOIN `student_accounts` sa ON sa.`student_id` = s.`id`
    WHERE sa.`id` IS NULL OR sa.`id` = :aid
    ORDER BY s.`id` DESC
    LIMIT 200
');
$stuStmt->execute([':aid' => $accountId]);
$linkableStudents = $stuStmt->fetchAll();

// Purchase orders for this student account
$ordStmt = $pdo->prepare('SELECT * FROM `orders` WHERE `account_id` = :aid ORDER BY `id` DESC LIMIT 20');
$ordStmt->execute([':aid' => $accountId]);
$orders = $ordStmt->fetchAll();

$flashSuccess = flashGet('sa_success');
$flashError   = flashGet('sa_error');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <?= renderListingPageHeader([
        'title'       => (string)$account['full_name'],
        'description' => 'Account Code: ' . (string)$account['account_code'] . ' | Status & Enrollment Links',
        'icon'        => 'fas fa-user-shield',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Student Accounts', 'url' => adminUrl('student-accounts/index.php')],
            ['label' => (string)$account['account_code']],
        ],
        'actions'     => '<a href="index.php" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back to Accounts</span></a>',
    ]) ?>
    <?= renderListingMobileHeader([
        'title'       => (string)$account['full_name'],
        'back_url'    => adminUrl('student-accounts/index.php'),
        'show_search' => false,
    ]) ?>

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

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6">
        <div class="lg:col-span-5">
            <div class="glass-card h-full">
                <h6 class="font-bold text-sm text-[#082038] mb-4"><i class="fas fa-id-card mr-2 text-[#0284c7]"></i> Account Credentials &amp; Security</h6>
                <div class="space-y-2 text-sm mb-4">
                    <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Account Code</span><strong class="font-mono"><?= e($account['account_code']) ?></strong></div>
                    <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Email</span><strong><?= e($account['email']) ?></strong></div>
                    <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Mobile</span><strong><?= e($account['mobile'] ?: '-') ?></strong></div>
                    <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Status</span><strong class="uppercase"><?= e(str_replace('_', ' ', $account['status'])) ?></strong></div>
                    <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Verified At</span><span><?= e($account['email_verified_at'] ?: 'Pending') ?></span></div>
                    <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Last Login</span><span><?= e($account['last_login_at'] ?: 'Never') ?></span></div>
                    <div class="flex justify-between py-1"><span class="text-slate-500">Password Hash</span><span class="text-xs text-slate-400 italic">Protected (Hidden from Admin)</span></div>
                </div>

                <div class="flex flex-wrap gap-2">
                    <?php if ($account['status'] !== 'active'): ?>
                        <form method="POST" class="inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="account_id" value="<?= $accountId ?>" />
                            <input type="hidden" name="action" value="set_status" />
                            <input type="hidden" name="new_status" value="active" />
                            <button type="submit" class="btn btn-sm bg-emerald-600 text-white hover:bg-emerald-700"><i class="fas fa-check mr-1"></i> Activate Account</button>
                        </form>
                    <?php else: ?>
                        <form method="POST" class="inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="account_id" value="<?= $accountId ?>" />
                            <input type="hidden" name="action" value="set_status" />
                            <input type="hidden" name="new_status" value="suspended" />
                            <button type="submit" class="btn btn-sm bg-amber-600 text-white hover:bg-amber-700"><i class="fas fa-ban mr-1"></i> Suspend Account</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($account['status'] !== 'suspended'): ?>
                        <form method="POST" class="inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="account_id" value="<?= $accountId ?>" />
                            <input type="hidden" name="action" value="send_recovery" />
                            <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="fas fa-key mr-1"></i> Trigger Password Reset</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="lg:col-span-7">
            <div class="glass-card h-full">
                <h6 class="font-bold text-sm text-[#082038] mb-3"><i class="fas fa-link mr-2 text-[#0284c7]"></i> Official Student Registry Link (1:1)</h6>
                <?php if ($linkedStu): ?>
                    <div class="p-3 rounded-xl bg-sky-50/70 border border-sky-200 mb-4 flex justify-between items-center flex-wrap gap-2">
                        <div>
                            <div class="text-xs font-bold text-sky-900">Linked to Student <?= e($linkedStu['student_id']) ?> &mdash; <?= e($linkedStu['full_name']) ?></div>
                            <div class="text-xs text-sky-700">Email: <?= e($linkedStu['email']) ?> &bull; Status: <?= e($linkedStu['status']) ?></div>
                        </div>
                        <a href="<?= e(adminUrl('students/view.php?id=' . (int)$linkedStu['id'])) ?>" class="btn btn-sm btn-outline-secondary">Open Student Profile</a>
                    </div>
                <?php else: ?>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 mb-4 text-xs text-slate-600">
                        Not yet linked to an official <code>students</code> registry profile. Linking occurs automatically upon verified email matching, sandbox/live checkout fulfillment, or administrator assignment below.
                    </div>
                <?php endif; ?>

                <form method="POST" class="flex flex-wrap gap-2 items-end mb-6">
                    <?= csrfField() ?>
                    <input type="hidden" name="account_id" value="<?= $accountId ?>" />
                    <input type="hidden" name="action" value="link_student" />
                    <div class="flex-1 min-w-0 w-full sm:w-auto sm:min-w-[220px]">
                        <label class="form-label">Assign / Unlink Official Student Profile</label>
                        <select name="student_db_id" class="form-select">
                            <option value="0">-- Unlinked (None) --</option>
                            <?php foreach ($linkableStudents as $ls): ?>
                                <option value="<?= (int)$ls['id'] ?>" <?= $linkedSid === (int)$ls['id'] ? 'selected' : '' ?>>
                                    <?= e($ls['student_id']) ?> &mdash; <?= e($ls['full_name']) ?> (<?= e($ls['email']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn-primary-grad"><i class="fas fa-save mr-1"></i> Save Link</button>
                </form>

                <h6 class="font-bold text-sm text-[#082038] mb-2">Enrolled Courses &amp; Progress</h6>
                <?php if (empty($enrollments)): ?>
                    <p class="text-xs text-slate-400 italic">No linked course enrollments found yet.</p>
                <?php else: ?>
                    <div class="space-y-2">
                        <?php foreach ($enrollments as $enr): ?>
                            <?php $prog = getCourseProgressSummary($accountId, (int)$enr['course_id']); ?>
                            <div class="p-2.5 rounded-xl border border-slate-200 flex justify-between items-center gap-2 text-xs">
                                <div>
                                    <strong><?= e($enr['title']) ?></strong>
                                    <span class="text-slate-500 ml-1">(<?= e($enr['course_code']) ?>)</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="badge bg-sky-100 text-sky-800"><?= (int)$prog['progress_percent'] ?>% Progress</span>
                                    <span class="badge <?= ($enr['certification_status'] ?? '') === 'certified' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' ?>">
                                        <?= e($enr['certification_status'] ?? 'not_certified') ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="glass-card">
        <h6 class="font-bold text-sm text-[#082038] mb-3"><i class="fas fa-receipt mr-2 text-[#0284c7]"></i> Order History</h6>
        <?php if (empty($orders)): ?>
            <p class="text-xs text-slate-400 italic">No orders placed by this student account yet.</p>
        <?php else: ?>
            <div class="modern-table-container !mb-0 !p-2">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Order Ref</th>
                            <th>Mode</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $ord): ?>
                            <tr>
                                <td class="font-mono font-bold" title="<?= e($ord['order_ref']) ?>"><?= e($ord['order_ref']) ?></td>
                                <td><span class="cust-toggle-pill <?= (int)$ord['is_sandbox'] === 1 ? 'is-warn' : 'is-active' ?>"><?= (int)$ord['is_sandbox'] === 1 ? 'Sandbox' : 'Live' ?></span></td>
                                <td><?= e($ord['currency']) ?> <?= e($ord['total_amount']) ?></td>
                                <td><span class="cust-toggle-pill is-muted"><?= e(ucfirst((string)$ord['status'])) ?></span></td>
                                <td class="text-xs text-slate-500"><?= e($ord['created_at']) ?></td>
                                <td class="table-col-actions text-right">
                                    <?php if (userCanAccess('orders_view')): ?>
                                        <?= renderListingActionMenuWrap('<a href="' . e(adminUrl('orders/view.php?id=' . (int)$ord['id'])) . '" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>View Order Details</span></a>') ?>
                                    <?php else: ?>
                                        <span class="text-xs text-slate-400">&mdash;</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
