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
$limitRaw = (int)($_GET['limit'] ?? 20);
$limit  = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$search = trim((string)($_GET['search'] ?? ''));
$cidFil = (int)($_GET['centre_id'] ?? 0);
$status = trim((string)($_GET['status'] ?? 'all'));

$list       = listInstituteAccountsAdmin(['search' => $search, 'centre_id' => $cidFil, 'status' => $status], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$iaStats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN `is_active` = 1 THEN 1 ELSE 0 END) AS active_cnt,
        SUM(CASE WHEN `is_active` = 0 THEN 1 ELSE 0 END) AS inactive_cnt,
        SUM(CASE WHEN `must_change_password` = 1 THEN 1 ELSE 0 END) AS pwd_cnt
    FROM `institute_accounts`
")->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'active_cnt' => 0, 'inactive_cnt' => 0, 'pwd_cnt' => 0];

$iaKpiCards = [
    [
        'kpi_key'    => 'all',
        'label'      => 'Total Accounts',
        'value'      => (int)($iaStats['total'] ?? 0),
        'sub'        => 'All portal logins',
        'icon'       => 'fa-solid fa-user-lock',
        'icon_class' => 'icon-navy',
        'tone'       => 'navy',
        'selected'   => ($status === 'all'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'all',
    ],
    [
        'kpi_key'    => 'active',
        'label'      => 'Active Accounts',
        'value'      => (int)($iaStats['active_cnt'] ?? 0),
        'sub'        => 'Enabled for login',
        'icon'       => 'fa-solid fa-circle-check',
        'icon_class' => 'icon-emerald',
        'tone'       => 'emerald',
        'selected'   => ($status === 'active'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'active',
    ],
    [
        'kpi_key'    => 'inactive',
        'label'      => 'Inactive Accounts',
        'value'      => (int)($iaStats['inactive_cnt'] ?? 0),
        'sub'        => 'Disabled access',
        'icon'       => 'fa-solid fa-user-slash',
        'icon_class' => 'icon-rose',
        'tone'       => 'rose',
        'selected'   => ($status === 'inactive'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'inactive',
    ],
    [
        'kpi_key'    => 'pwd_change',
        'label'      => 'Password Change Req.',
        'value'      => (int)($iaStats['pwd_cnt'] ?? 0),
        'sub'        => 'Pending first-login update',
        'icon'       => 'fa-solid fa-key',
        'icon_class' => 'icon-amber',
        'tone'       => 'amber',
        'selected'   => ($status === 'pwd_change'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'pwd_change',
    ],
];

$iaMvPills = [
    ['label' => 'All', 'count' => (int)($iaStats['total'] ?? 0), 'active' => ($status === 'all'), 'filter_key' => 'status', 'filter_val' => 'all'],
    ['label' => 'Active', 'count' => (int)($iaStats['active_cnt'] ?? 0), 'active' => ($status === 'active'), 'filter_key' => 'status', 'filter_val' => 'active'],
    ['label' => 'Inactive', 'count' => (int)($iaStats['inactive_cnt'] ?? 0), 'active' => ($status === 'inactive'), 'filter_key' => 'status', 'filter_val' => 'inactive'],
    ['label' => 'Pwd Req', 'count' => (int)($iaStats['pwd_cnt'] ?? 0), 'active' => ($status === 'pwd_change'), 'filter_key' => 'status', 'filter_val' => 'pwd_change'],
];

$activeFilterCount = ($search !== '' ? 1 : 0) + ($cidFil > 0 ? 1 : 0) + ($status !== 'all' ? 1 : 0);
$iaQueryParams = ['search' => $search, 'centre_id' => $cidFil, 'status' => $status, 'limit' => $limit];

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

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(adminUrl('centres/accounts.php')) ?>"
         data-reset-url="<?= e(adminUrl('centres/accounts.php')) ?>"
         data-default-status="all"
         data-default-limit="20">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $centreOpts = '<option value="0">All Authorised Centres</option>';
    foreach ($centresList as $cl) {
        $sel = $cidFil === (int)$cl['id'] ? ' selected' : '';
        $centreOpts .= '<option value="' . (int)$cl['id'] . '"' . $sel . '>' . e($cl['centre_name']) . '</option>';
    }
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Authorised Centre</label>
                <select id="mvFilterCentre">' . $centreOpts . '</select>
            </div>
            <div class="mv-filter-field">
                <label>Account Status</label>
                <select id="mvFilterStatus">
                    <option value="all"' . ($status === 'all' ? ' selected' : '') . '>All Accounts</option>
                    <option value="active"' . ($status === 'active' ? ' selected' : '') . '>Active</option>
                    <option value="inactive"' . ($status === 'inactive' ? ' selected' : '') . '>Inactive</option>
                    <option value="pwd_change"' . ($status === 'pwd_change' ? ' selected' : '') . '>Password Change Required</option>
                </select>
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => 'Institute Accounts',
        'back_url'            => adminUrl('centres/index.php?type=authorised_centre'),
        'action_html'         => '<button type="button" class="mv-add-btn" data-bs-toggle="modal" data-bs-target="#createInstAccModal"><i class="fa-solid fa-plus"></i><span>Create</span></button>',
        'form_action'         => 'accounts.php',
        'search'              => $search,
        'search_placeholder'  => 'Search username, email, institute…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $iaMvPills,
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Institute Portal Accounts',
        'description' => 'Create and manage training partner portal login accounts and temporary password resets.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Centres Management', 'url' => adminUrl('centres/index.php?type=authorised_centre')],
            ['label' => 'Institute Accounts'],
        ],
        'actions'     => '<button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createInstAccModal"><i class="fa-solid fa-plus"></i><span>Create Institute Account</span></button>',
    ]) ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-3"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-3"><?= e($flashErr) ?></div><?php endif; ?>

    <?php if ($credBox): ?>
    <div class="glass-card mb-4 border-2 border-sky-400 bg-sky-50">
        <h6 class="font-bold text-sky-900 mb-1"><?= e($credBox['label']) ?> (Shown Once)</h6>
        <div class="text-xs text-slate-700">
            Username: <code class="font-bold"><?= e($credBox['username']) ?></code> |
            Temporary Password: <code class="font-bold text-rose-700"><?= e($credBox['temp_password']) ?></code>
        </div>
    </div>
    <?php endif; ?>

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($iaKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="accounts.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search username, email, name, institute or centre code…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="centre_id" class="fbc-select" data-mobile-sync="mvFilterCentre" title="Authorised Centre">
            <option value="0">All Authorised Centres</option>
            <?php foreach ($centresList as $cl): ?>
            <option value="<?= (int)$cl['id'] ?>" <?= $cidFil === (int)$cl['id'] ? 'selected' : '' ?>>
                <?= e($cl['centre_name']) ?> (<?= e($cl['centre_code'] ?? '') ?>)
            </option>
            <?php endforeach; ?>
        </select>

        <select name="status" class="fbc-select" data-mobile-sync="mvFilterStatus" title="Account Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Status</option>
            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            <option value="pwd_change" <?= $status === 'pwd_change' ? 'selected' : '' ?>>Password Change Required</option>
        </select>

        <select name="limit" class="fbc-select fbc-select--limit" data-default="20" title="Records per page">
            <?= renderListingPerPageOptions($limit, [10, 15, 20, 25, 50, 100]) ?>
        </select>

        <div class="fbc-actions">
            <button type="button" id="refreshBtn" class="fbc-btn" title="Refresh Listing">
                <i class="fa-solid fa-rotate-right"></i>
            </button>
            <div id="fbcClearWrapper" style="<?= $activeFilterCount > 0 ? '' : 'display:none;' ?>">
                <button type="button" id="filterClearBtn" class="fbc-btn fbc-btn--clear" title="Clear All Filters">
                    <i class="fa-solid fa-filter-circle-xmark"></i>
                    <span>Clear (<?= $activeFilterCount ?>)</span>
                </button>
            </div>
        </div>
    </form>

    <!-- Listing Section -->
    <section id="listingSection" class="table-card">
        <?= renderListingSectionHeader('Institute Portal Accounts', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Institute Accounts Found',
                'No institute portal accounts match your current search or filter criteria.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '<button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createInstAccModal"><i class="fa-solid fa-plus"></i> Create Account</button>',
                'fas fa-user-lock'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Institute</th>
                            <th class="col-priority-2">Contact Name</th>
                            <th>Username</th>
                            <th>Status</th>
                            <th class="col-priority-3">Last Login</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $acc): ?>
                        <tr>
                            <td title="<?= e($acc['centre_name'] . ' (' . ($acc['centre_code'] ?? '') . ') | Auth: ' . ucfirst((string)$acc['auth_status'])) ?>">
                                <a href="details.php?id=<?= (int)$acc['centre_id'] ?>" class="font-semibold text-sky-800 no-underline hover:underline"><?= e($acc['centre_name']) ?></a>
                            </td>
                            <td class="col-priority-2 text-slate-800"><?= e($acc['full_name']) ?></td>
                            <td class="font-mono text-xs font-bold text-[#082038]" title="<?= e($acc['email']) ?>"><?= e($acc['username']) ?></td>
                            <td title="<?= (int)$acc['must_change_password'] === 1 ? 'Password change required on next login' : 'Password active' ?>">
                                <?php if ((int)$acc['is_active'] === 1 && (int)$acc['must_change_password'] === 1): ?>
                                    <span class="cust-toggle-pill is-warning">Pwd Req</span>
                                <?php else: ?>
                                    <span class="cust-toggle-pill <?= (int)$acc['is_active'] === 1 ? 'is-active' : 'is-inactive' ?>">
                                        <?= (int)$acc['is_active'] === 1 ? 'Active' : 'Disabled' ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="col-priority-3 text-xs text-slate-500"><?= !empty($acc['last_login_at']) ? e(date('d M Y', strtotime((string)$acc['last_login_at']))) : 'Never' ?></td>
                            <td class="table-col-actions text-right">
                                <?php ob_start(); ?>
                                <a href="details.php?id=<?= (int)$acc['centre_id'] ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>Institute Details</span></a>
                                <div class="action-dropdown-divider"></div>
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                    <input type="hidden" name="action" value="reset_password" />
                                    <input type="hidden" name="account_id" value="<?= (int)$acc['id'] ?>" />
                                    <button type="submit" class="action-dropdown-item warning"><i class="fas fa-key"></i> <span>Reset Password</span></button>
                                </form>
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                    <input type="hidden" name="action" value="toggle_active" />
                                    <input type="hidden" name="account_id" value="<?= (int)$acc['id'] ?>" />
                                    <input type="hidden" name="is_active" value="<?= (int)$acc['is_active'] === 1 ? 0 : 1 ?>" />
                                    <button type="submit" class="action-dropdown-item <?= (int)$acc['is_active'] === 1 ? 'danger' : 'success' ?>">
                                        <i class="fas <?= (int)$acc['is_active'] === 1 ? 'fa-ban' : 'fa-check-circle' ?>"></i>
                                        <span><?= (int)$acc['is_active'] === 1 ? 'Disable Account' : 'Enable Account' ?></span>
                                    </button>
                                </form>
                                <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $acc): ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <a href="details.php?id=<?= (int)$acc['centre_id'] ?>" class="mv-card-title truncate no-underline block"><?= e($acc['centre_name']) ?></a>
                                <div class="mv-card-sub truncate"><?= e($acc['username']) ?> &bull; <?= e($acc['full_name']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= (int)$acc['is_active'] === 1 ? 'is-active' : 'is-inactive' ?>">
                                <?= (int)$acc['is_active'] === 1 ? 'Active' : 'Disabled' ?>
                            </span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Centre Code</span>
                                <span class="mv-meta-val font-mono"><?= e($acc['centre_code'] ?? '') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Last Login</span>
                                <span class="mv-meta-val"><?= !empty($acc['last_login_at']) ? e(date('d M Y', strtotime((string)$acc['last_login_at']))) : 'Never' ?></span>
                            </div>
                            <div class="mv-meta-item" style="grid-column:1 / -1;">
                                <span class="mv-meta-label">Email</span>
                                <span class="mv-meta-val truncate"><?= e($acc['email']) ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions justify-end">
                            <?php ob_start(); ?>
                            <a href="details.php?id=<?= (int)$acc['centre_id'] ?>" class="action-dropdown-item view"><i class="fas fa-eye"></i> <span>Institute Details</span></a>
                            <div class="action-dropdown-divider"></div>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                <input type="hidden" name="action" value="reset_password" />
                                <input type="hidden" name="account_id" value="<?= (int)$acc['id'] ?>" />
                                <button type="submit" class="action-dropdown-item warning"><i class="fas fa-key"></i> <span>Reset Password</span></button>
                            </form>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                <input type="hidden" name="action" value="toggle_active" />
                                <input type="hidden" name="account_id" value="<?= (int)$acc['id'] ?>" />
                                <input type="hidden" name="is_active" value="<?= (int)$acc['is_active'] === 1 ? 0 : 1 ?>" />
                                <button type="submit" class="action-dropdown-item <?= (int)$acc['is_active'] === 1 ? 'danger' : 'success' ?>">
                                    <i class="fas <?= (int)$acc['is_active'] === 1 ? 'fa-ban' : 'fa-check-circle' ?>"></i>
                                    <span><?= (int)$acc['is_active'] === 1 ? 'Disable Account' : 'Enable Account' ?></span>
                                </button>
                            </form>
                            <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('accounts.php', $iaQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'account(s)') ?>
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
