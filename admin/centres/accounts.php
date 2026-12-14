<?php
declare(strict_types=1);

$requiredPermission = 'institute_applications_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = getPdo();
$centresList = $pdo->query("SELECT `id`, `centre_name`, `centre_code` FROM `centres` WHERE `centre_type` = 'authorised_centre' ORDER BY `centre_name` ASC")->fetchAll();

$resetBanner = flashGet('inst_acc_creds');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_acc_err', 'Security token invalid or expired.');
    } else {
        $act     = (string)($_POST['action'] ?? '');
        $adminId = (int)($_SESSION['admin_id'] ?? 0);

        if ($act === 'create_account') {
            $cid = (int)($_POST['centre_id'] ?? 0);
            $res = createInstituteAccountForCentre($cid, $_POST, $adminId);
            if (!empty($res['success'])) {
                flashSet('inst_acc_ok', 'Institute account created successfully.');
                flashSet('inst_acc_creds', json_encode([
                    'username'      => (string)$res['username'],
                    'temp_password' => (string)$res['temp_password'],
                    'label'         => 'New Account Created',
                ]));
            } else {
                flashSet('inst_acc_err', (string)($res['message'] ?? 'Unable to create account.'));
            }
        } elseif ($act === 'reset_password') {
            $aid = (int)($_POST['account_id'] ?? 0);
            $res = resetInstituteAccountPassword($aid, $adminId);
            if (!empty($res['success'])) {
                flashSet('inst_acc_ok', 'Temporary password reset successfully. First-login change required.');
                flashSet('inst_acc_creds', json_encode([
                    'username'      => (string)$res['username'],
                    'temp_password' => (string)$res['temp_password'],
                    'label'         => 'Password Reset',
                ]));
            } else {
                flashSet('inst_acc_err', (string)($res['message'] ?? 'Unable to reset password.'));
            }
        } elseif ($act === 'toggle_active') {
            $aid    = (int)($_POST['account_id'] ?? 0);
            $active = (int)($_POST['is_active'] ?? 0);
            $res    = toggleInstituteAccountActive($aid, $active, $adminId);
            if (!empty($res['success'])) {
                flashSet('inst_acc_ok', $active === 1 ? 'Institute account enabled.' : 'Institute account disabled.');
            } else {
                flashSet('inst_acc_err', (string)($res['message'] ?? 'Unable to update account status.'));
            }
        }
    }
    header('Location: accounts.php');
    exit;
}

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 20;
$search = trim((string)($_GET['search'] ?? ''));
$cidFil = (int)($_GET['centre_id'] ?? 0);

$list       = listInstituteAccountsAdmin(['search' => $search, 'centre_id' => $cidFil], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$flashOk  = flashGet('inst_acc_ok');
$flashErr = flashGet('inst_acc_err');
$csrf     = ensureCsrfToken();

$credBox = null;
if (is_string($resetBanner) && $resetBanner !== '') {
    $d = json_decode($resetBanner, true);
    if (is_array($d)) {
        $credBox = $d;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Institute Accounts — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="page-header flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase" style="letter-spacing:.08em;">Centres Management</div>
            <h1 class="page-title">Institute Portal Accounts</h1>
        </div>
        <button type="button" class="btn-primary-grad" data-bs-toggle="modal" data-bs-target="#createInstAccModal">
            <i class="fas fa-plus"></i> Create Institute Account
        </button>
    </div>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl"><?= e($flashErr) ?></div><?php endif; ?>

    <?php if ($credBox): ?>
    <div class="glass-card mb-4 border-2 border-sky-400 bg-sky-50">
        <h6 class="font-bold text-sky-900 mb-1"><?= e($credBox['label']) ?> (Shown Once)</h6>
        <div class="text-xs text-slate-700">
            Username: <code class="font-bold"><?= e($credBox['username']) ?></code> |
            Temporary Password: <code class="font-bold text-rose-700"><?= e($credBox['temp_password']) ?></code>
        </div>
    </div>
    <?php endif; ?>

    <div class="glass-card mb-4">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            <div class="md:col-span-5">
                <input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Search username, email, name, institute or centre code..." />
            </div>
            <div class="md:col-span-4">
                <select name="centre_id" class="form-select">
                    <option value="0">All Authorised Centres</option>
                    <?php foreach ($centresList as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>" <?= $cidFil === (int)$cl['id'] ? 'selected' : '' ?>>
                        <?= e($cl['centre_name']) ?> (<?= e($cl['centre_code'] ?? '') ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="md:col-span-3 flex gap-2">
                <button type="submit" class="btn btn-primary flex-1" style="background:#002d54;border-color:#002d54;">Filter</button>
                <a href="accounts.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="glass-card">
        <?php if (empty($rows)): ?>
            <div class="py-10 text-center text-slate-500">No institute portal accounts found.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Institute &amp; Code</th>
                            <th>Account Holder</th>
                            <th>Username / Email</th>
                            <th>Security</th>
                            <th>Last Login</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $acc): ?>
                        <tr>
                            <td>
                                <a href="details.php?id=<?= (int)$acc['centre_id'] ?>" class="font-semibold text-sky-800 no-underline"><?= e($acc['centre_name']) ?></a>
                                <div class="font-mono text-xs text-slate-500"><?= e($acc['centre_code'] ?? '') ?> • Auth: <?= e(ucfirst((string)$acc['auth_status'])) ?></div>
                            </td>
                            <td><?= e($acc['full_name']) ?></td>
                            <td>
                                <div class="font-mono text-xs font-bold"><?= e($acc['username']) ?></div>
                                <div class="text-xs text-slate-500"><?= e($acc['email']) ?></div>
                            </td>
                            <td>
                                <span class="badge <?= (int)$acc['is_active'] === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' ?>">
                                    <?= (int)$acc['is_active'] === 1 ? 'Active' : 'Disabled' ?>
                                </span>
                                <?php if ((int)$acc['must_change_password'] === 1): ?>
                                    <span class="badge bg-amber-100 text-amber-800">Pwd Change Pending</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-xs text-slate-500"><?= !empty($acc['last_login_at']) ? e(date('d M Y H:i', strtotime((string)$acc['last_login_at']))) : 'Never' ?></td>
                            <td class="text-end">
                                <div class="inline-flex gap-1">
                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                        <input type="hidden" name="action" value="reset_password" />
                                        <input type="hidden" name="account_id" value="<?= (int)$acc['id'] ?>" />
                                        <button type="submit" class="btn btn-sm btn-outline-warning">Reset Password</button>
                                    </form>
                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                        <input type="hidden" name="action" value="toggle_active" />
                                        <input type="hidden" name="account_id" value="<?= (int)$acc['id'] ?>" />
                                        <input type="hidden" name="is_active" value="<?= (int)$acc['is_active'] === 1 ? 0 : 1 ?>" />
                                        <button type="submit" class="btn btn-sm <?= (int)$acc['is_active'] === 1 ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                            <?= (int)$acc['is_active'] === 1 ? 'Disable' : 'Enable' ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Create Account Modal -->
    <div class="modal fade" id="createInstAccModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                <input type="hidden" name="action" value="create_account" />
                <div class="modal-header">
                    <h5 class="modal-title font-bold">Create Institute Portal Account</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body space-y-3">
                    <div>
                        <label class="form-label text-xs font-semibold">Authorised Centre *</label>
                        <select name="centre_id" required class="form-select">
                            <option value="">-- Select Centre --</option>
                            <?php foreach ($centresList as $cl): ?>
                            <option value="<?= (int)$cl['id'] ?>"><?= e($cl['centre_name']) ?> (<?= e($cl['centre_code'] ?? '') ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label text-xs font-semibold">Contact Full Name *</label>
                        <input type="text" name="full_name" required class="form-control" />
                    </div>
                    <div>
                        <label class="form-label text-xs font-semibold">Username *</label>
                        <input type="text" name="username" required pattern="[a-z0-9_.\-]{4,50}" class="form-control font-mono" placeholder="lowercase letters/numbers" />
                    </div>
                    <div>
                        <label class="form-label text-xs font-semibold">Email *</label>
                        <input type="email" name="email" required class="form-control" />
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Account</button>
                </div>
            </form>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
