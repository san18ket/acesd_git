<?php
declare(strict_types=1);

$requiredPermission = 'users_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if (!isHighestAdminRole((string)($currentAdmin['role'] ?? ''))) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>403 Access Denied</title><link rel="icon" href="data:,"></head><body><h1>403 Access Denied</h1><p>Only the highest authorized administrator can access Account Management.</p></body></html>';
    exit;
}

$tab = trim((string)($_GET['tab'] ?? 'admins'));
if (!in_array($tab, ['admins', 'institutes'], true)) {
    $tab = 'admins';
}

$actorId  = (int)$currentAdmin['id'];
$search   = trim((string)($_GET['search'] ?? ''));
$status   = trim((string)($_GET['status'] ?? 'all'));
$roleF    = trim((string)($_GET['role'] ?? 'all'));
$page     = max(1, (int)($_GET['page'] ?? 1));
$limitRaw = (int)($_GET['limit'] ?? 20);
$limit    = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;

$buildBackUrl = static function (string $t) use ($search, $status, $roleF, $page, $limit): string {
    $q = ['tab' => $t, 'limit' => $limit];
    if ($search !== '') $q['search'] = $search;
    if ($status !== 'all') $q['status'] = $status;
    if ($t === 'admins' && $roleF !== 'all') $q['role'] = $roleF;
    if ($page > 1) $q['page'] = $page;
    return 'account-management.php?' . http_build_query($q);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postTab = trim((string)($_POST['return_tab'] ?? $tab));
    if (!in_array($postTab, ['admins', 'institutes'], true)) {
        $postTab = 'admins';
    }
    $redirectUrl = trim((string)($_POST['return_url'] ?? ''));
    if ($redirectUrl === '' || !str_starts_with($redirectUrl, 'account-management.php')) {
        $redirectUrl = $buildBackUrl($postTab);
    }

    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('acct_mgmt_err', 'Your security token expired. Please refresh and try again.');
        redirect($redirectUrl);
    }

    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'change_admin_username') {
        $res = changeMainAdminUsername($actorId, (int)($_POST['target_id'] ?? 0), (string)($_POST['new_username'] ?? ''), (string)($_POST['actor_password'] ?? ''));
        flashSet($res['success'] ? 'acct_mgmt_ok' : 'acct_mgmt_err', (string)$res['message']);
        redirect($redirectUrl);
    }

    if ($action === 'reset_admin_password') {
        $res = resetMainAdminPassword($actorId, (int)($_POST['target_id'] ?? 0), (string)($_POST['new_password'] ?? ''), (string)($_POST['confirm_password'] ?? ''), !empty($_POST['require_change']), (string)($_POST['actor_password'] ?? ''));
        if (!empty($res['success'])) {
            if (!empty($res['reset_self'])) {
                logoutAdmin();
                if (session_status() === PHP_SESSION_NONE) session_start();
                $_SESSION['login_error'] = 'Your password was reset. Please sign in with your new password.';
                redirect(appUrl('login.php'));
            }
            flashSet('acct_mgmt_ok', (string)$res['message']);
        } else {
            flashSet('acct_mgmt_err', (string)$res['message']);
        }
        redirect($redirectUrl);
    }

    if ($action === 'change_institute_username') {
        $res = changeInstituteUsernameByAdmin($actorId, (int)($_POST['target_id'] ?? 0), (string)($_POST['new_username'] ?? ''), (string)($_POST['actor_password'] ?? ''));
        flashSet($res['success'] ? 'acct_mgmt_ok' : 'acct_mgmt_err', (string)$res['message']);
        redirect($redirectUrl);
    }

    if ($action === 'reset_institute_password') {
        $res = resetInstitutePasswordByAdmin($actorId, (int)($_POST['target_id'] ?? 0), (string)($_POST['new_password'] ?? ''), (string)($_POST['confirm_password'] ?? ''), !empty($_POST['require_change']), (string)($_POST['actor_password'] ?? ''));
        flashSet($res['success'] ? 'acct_mgmt_ok' : 'acct_mgmt_err', (string)$res['message']);
        redirect($redirectUrl);
    }

    flashSet('acct_mgmt_err', 'Unsupported action.');
    redirect($redirectUrl);
}

$summary = getAccountManagementSummary();

// Tab-specific dynamic KPI counts from real DB
if ($tab === 'admins') {
    $kpiTotal    = (int)$summary['total_admins'];
    $kpiActive   = (int)$summary['active_admins'];
    $kpiInactive = max(0, $kpiTotal - $kpiActive);
    $kpiPending  = (int)$summary['admins_pwd_pending'];
} else {
    $kpiTotal    = (int)$summary['total_institutes'];
    $kpiActive   = (int)$summary['active_institutes'];
    $kpiInactive = max(0, $kpiTotal - $kpiActive);
    $kpiPending  = (int)$summary['inst_pwd_pending'];
}

$amKpiCards = [
    ['kpi_key' => 'total',    'label' => 'Total Accounts',           'value' => $kpiTotal,    'sub' => $tab === 'admins' ? 'Administrator accounts' : 'Institute logins', 'icon' => 'fa-solid fa-users',         'icon_class' => 'icon-navy',    'tone' => 'navy'],
    ['kpi_key' => 'active',   'label' => 'Active Accounts',          'value' => $kpiActive,   'sub' => 'Currently enabled',                                                 'icon' => 'fa-solid fa-circle-check',  'icon_class' => 'icon-emerald', 'tone' => 'emerald'],
    ['kpi_key' => 'inactive', 'label' => 'Inactive Accounts',        'value' => $kpiInactive, 'sub' => 'Disabled / suspended',                                              'icon' => 'fa-solid fa-user-slash',    'icon_class' => 'icon-rose',    'tone' => 'rose'],
    ['kpi_key' => 'pending',  'label' => 'Password Change Required', 'value' => $kpiPending,  'sub' => 'Pending next sign-in',                                              'icon' => 'fa-solid fa-key',           'icon_class' => 'icon-amber',   'tone' => 'amber'],
];

// Filtered dataset + pagination
$rows       = [];
$totalRows  = 0;
if ($tab === 'admins') {
    $allAdmins = listMainAdminAccounts($search);
    $filtered  = array_values(array_filter($allAdmins, static function (array $r) use ($status, $roleF): bool {
        $isAct  = (int)$r['is_active'] === 1;
        $isPend = (int)($r['must_change_password'] ?? 0) === 1;
        if ($status === 'active' && !$isAct) return false;
        if ($status === 'inactive' && $isAct) return false;
        if ($status === 'pwd_change' && !$isPend) return false;
        if ($roleF !== 'all' && strtolower((string)$r['role']) !== strtolower($roleF)) return false;
        return true;
    }));
    $totalRows = count($filtered);
    $rows      = array_slice($filtered, ($page - 1) * $limit, $limit);
} else {
    $instList  = listInstituteAccountsAdmin(['search' => $search, 'status' => $status], $page, $limit);
    $rows      = $instList['rows'];
    $totalRows = (int)$instList['total'];
}
$totalPages = max(1, (int)ceil($totalRows / $limit));
$queryParams = array_filter([
    'tab'    => $tab,
    'search' => $search,
    'status' => $status !== 'all' ? $status : '',
    'role'   => ($tab === 'admins' && $roleF !== 'all') ? $roleF : '',
    'limit'  => $limit,
], static fn($v) => $v !== '');
$activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== 'all' ? 1 : 0) + ($tab === 'admins' && $roleF !== 'all' ? 1 : 0);
$returnUrl = $buildBackUrl($tab);

$flashOk  = flashGet('acct_mgmt_ok');
$flashErr = flashGet('acct_mgmt_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Account Management — ACESD Admin Console</title>
    <style>
        .am-tab-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 9px 16px;
            border-radius: 10px;
            font-size: 0.85rem;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.15s ease;
            border: 1px solid #e2e8f0;
            background: #ffffff;
            color: #334155;
        }
        .am-tab-btn.is-active {
            background: #0B1F3A;
            color: #ffffff;
            border-color: #0B1F3A;
            box-shadow: 0 4px 12px -4px rgba(11, 31, 58, 0.35);
        }
        .am-tab-btn:not(.is-active):hover {
            background: #f8fafc;
            color: #0B1F3A;
            border-color: #cbd5e1;
        }
        .am-modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 1060;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
            background: rgba(11, 31, 58, 0.55);
            backdrop-filter: blur(3px);
        }
        .am-modal-backdrop.is-open { display: flex; }
        .am-modal-dialog {
            width: 100%;
            max-width: 500px;
            max-height: calc(100vh - 32px);
            overflow-y: auto;
            background: #ffffff;
            border-radius: 18px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 24px 60px -16px rgba(11, 31, 58, 0.35);
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view pb-24 lg:pb-8">
        <?= renderListingMobileHeader([
            'title'       => 'Account Management',
            'back_url'    => adminUrl('settings/index.php'),
            'show_search' => false,
            'action_html' => '<a href="delete-permissions.php" class="mv-add-btn"><i class="fas fa-shield-halved"></i><span>Delete Perms</span></a>',
        ]) ?>

        <?= renderListingPageHeader([
            'title'       => 'Account Management',
            'description' => 'View and securely update main administrator and institute login usernames and passwords.',
            'icon'        => 'fas fa-user-shield',
            'breadcrumbs' => [
                ['label' => 'Admin', 'url' => adminUrl('index.php')],
                ['label' => 'Settings', 'url' => adminUrl('settings/index.php')],
                ['label' => 'Account Management'],
            ],
            'actions'     => '<a href="' . e(adminUrl('change-password.php')) . '" class="btn btn-outline"><i class="fas fa-key"></i><span>My Password</span></a> '
                           . '<a href="delete-permissions.php" class="btn btn-outline"><i class="fas fa-shield-halved"></i><span>Delete Permissions</span></a>',
        ]) ?>

        <?php if ($flashOk !== ''): ?>
            <div class="alert alert-success alert-dismissible rounded-2xl mb-3" role="status">
                <i class="fas fa-check-circle mr-1"></i> <?= e($flashOk) ?>
                <button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if ($flashErr !== ''): ?>
            <div class="alert alert-danger rounded-2xl mb-3" role="alert">
                <i class="fas fa-exclamation-circle mr-1"></i> <?= e($flashErr) ?>
            </div>
        <?php endif; ?>

        <!-- Summary Cards -->
        <?= renderListingKpiGrid($amKpiCards, 'amKpiGrid') ?>

        <!-- Tabs (visible on desktop & mobile) -->
        <div class="rounded-2xl border border-slate-200 bg-white p-3 mb-3 shadow-xs">
            <div class="grid grid-cols-2 sm:flex gap-2 w-full sm:w-auto" role="tablist" aria-label="Account types">
                <a href="account-management.php?tab=admins" role="tab" aria-selected="<?= $tab === 'admins' ? 'true' : 'false' ?>" class="am-tab-btn text-xs sm:text-sm <?= $tab === 'admins' ? 'is-active' : '' ?>">
                    <i class="fas fa-user-shield text-xs shrink-0"></i>
                    <span class="sm:hidden">Main Admin</span>
                    <span class="hidden sm:inline">Main Admin Accounts</span>
                </a>
                <a href="account-management.php?tab=institutes" role="tab" aria-selected="<?= $tab === 'institutes' ? 'true' : 'false' ?>" class="am-tab-btn text-xs sm:text-sm <?= $tab === 'institutes' ? 'is-active' : '' ?>">
                    <i class="fas fa-building text-xs shrink-0"></i>
                    <span class="sm:hidden">Institutes</span>
                    <span class="hidden sm:inline">Institute Accounts</span>
                </a>
            </div>
        </div>

        <!-- Search & Filter Toolbar -->
        <form method="GET" action="account-management.php" class="filter-bar-compact mb-4">
            <input type="hidden" name="tab" value="<?= e($tab) ?>" />
            <div class="fbc-search">
                <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
                <input type="text" name="search" value="<?= e($search) ?>" placeholder="<?= $tab === 'admins' ? 'Search admin name, username…' : 'Search institute, center code, username…' ?>" autocomplete="off">
            </div>

            <select name="status" class="fbc-select" title="Account Status">
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                <option value="pwd_change" <?= $status === 'pwd_change' ? 'selected' : '' ?>>Password Change Required</option>
            </select>

            <?php if ($tab === 'admins'): ?>
            <select name="role" class="fbc-select" title="Role">
                <option value="all" <?= $roleF === 'all' ? 'selected' : '' ?>>All Roles</option>
                <option value="admin" <?= $roleF === 'admin' ? 'selected' : '' ?>>Main Administrator</option>
                <option value="editor" <?= $roleF === 'editor' ? 'selected' : '' ?>>Staff Editor</option>
            </select>
            <?php endif; ?>

            <select name="limit" class="fbc-select fbc-select--limit" title="Records per page">
                <?= renderListingPerPageOptions($limit, [10, 15, 20, 25, 50, 100]) ?>
            </select>

            <div class="fbc-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                <?php if ($activeFilterCount > 0): ?>
                    <a href="account-management.php?tab=<?= e($tab) ?>" class="fbc-btn fbc-btn--clear" title="Clear filters">
                        <i class="fa-solid fa-filter-circle-xmark"></i>
                        <span>Clear</span>
                    </a>
                <?php endif; ?>
            </div>
        </form>

        <!-- Accounts Listing Table Card -->
        <section class="table-card">
            <?= renderListingSectionHeader($tab === 'admins' ? 'Main Admin Accounts' : 'Institute Accounts', $totalRows, 'amTotalPill') ?>

            <?php if (empty($rows)): ?>
                <?= renderListingEmptyState('No Accounts Found', 'No accounts matched your search or filter criteria.', '', 'fas fa-user-shield') ?>
            <?php else: ?>
                <!-- Desktop Single-Row Horizontal Table -->
                <div class="modern-table-container">
                    <table class="modern-table">
                        <thead>
                            <tr>
                                <th style="width:64px;">Sr. No.</th>
                                <?php if ($tab === 'admins'): ?>
                                    <th>Administrator Name</th>
                                    <th>Username</th>
                                    <th>Role</th>
                                <?php else: ?>
                                    <th>Institute Name</th>
                                    <th>Center Code</th>
                                    <th>Username</th>
                                <?php endif; ?>
                                <th>Status</th>
                                <th>Last Login</th>
                                <th class="table-col-actions text-right" style="width:105px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $idx => $row):
                                $srNo  = (($page - 1) * $limit) + $idx + 1;
                                $uname = (string)$row['username'];
                                $mustChg = (int)($row['must_change_password'] ?? 0) === 1;
                                $lastLogin = !empty($row['last_login_at']) ? date('d M Y, h:i A', strtotime((string)$row['last_login_at'])) : 'Never';
                            ?>
                            <tr>
                                <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $srNo ?></td>

                                <?php if ($tab === 'admins'):
                                    $uid       = (int)$row['id'];
                                    $isActive  = (int)$row['is_active'] === 1;
                                    $canManage = canActorManageAdminTarget($currentAdmin, $row);
                                    $dispName  = (string)$row['name'];
                                ?>
                                    <td class="max-w-[220px]" title="<?= e($dispName) ?>">
                                        <div class="truncate font-semibold text-[#0B1F3A]">
                                            <?= e($dispName) ?>
                                            <?php if ($uid === $actorId): ?>
                                                <span class="ml-1 rounded-full bg-sky-100 px-1.5 py-0.5 text-[10px] font-bold text-sky-800">You</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="max-w-[200px]" title="<?= e($uname) ?>">
                                        <code class="tbl-code-pill font-mono text-xs inline-block max-w-full truncate align-middle"><?= e($uname) ?></code>
                                    </td>
                                    <td class="whitespace-nowrap">
                                        <span class="cust-toggle-pill <?= isHighestAdminRole((string)$row['role']) ? 'is-info' : 'is-muted' ?>"><?= e(formatAdminRoleLabel((string)$row['role'])) ?></span>
                                    </td>
                                    <td class="whitespace-nowrap">
                                        <span class="cust-toggle-pill <?= $isActive ? 'is-active' : 'is-inactive' ?>"><?= $isActive ? 'Active' : 'Inactive' ?></span>
                                        <?php if ($mustChg): ?>
                                            <span class="ml-1 text-amber-600 text-xs" title="Password change required on next login"><i class="fas fa-key"></i></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-xs text-slate-600 whitespace-nowrap"><?= e($lastLogin) ?></td>
                                    <td class="table-col-actions text-right">
                                        <?php ob_start(); ?>
                                        <button type="button" class="action-dropdown-item" data-copy-text="<?= e($uname) ?>" data-copy-label="Username">
                                            <i class="fa-regular fa-copy"></i> <span>Copy Username</span>
                                        </button>
                                        <?php if ($canManage): ?>
                                            <button type="button" class="action-dropdown-item edit"
                                                data-open-username-modal
                                                data-account-type="admin"
                                                data-target-id="<?= $uid ?>"
                                                data-account-name="<?= e($dispName) ?>"
                                                data-current-username="<?= e($uname) ?>">
                                                <i class="fas fa-user-pen"></i> <span>Change Username</span>
                                            </button>
                                            <div class="action-dropdown-divider"></div>
                                            <button type="button" class="action-dropdown-item warning"
                                                data-open-reset-modal
                                                data-account-type="admin"
                                                data-target-id="<?= $uid ?>"
                                                data-account-name="<?= e($dispName) ?>"
                                                data-current-username="<?= e($uname) ?>">
                                                <i class="fas fa-key"></i> <span>Reset Password</span>
                                            </button>
                                        <?php endif; ?>
                                        <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                                    </td>

                                <?php else:
                                    $aid       = (int)$row['id'];
                                    $instName  = (string)$row['centre_name'];
                                    $code      = (string)$row['centre_code'];
                                    $isActive  = (int)$row['is_active'] === 1 && ($row['auth_status'] ?? '') === 'active' && (int)($row['centre_status'] ?? 0) === 1;
                                    $statusLbl = (int)$row['is_active'] !== 1 ? 'Disabled' : (($row['auth_status'] ?? '') === 'active' && (int)($row['centre_status'] ?? 0) === 1 ? 'Active' : ucfirst((string)($row['auth_status'] ?? 'Inactive')));
                                ?>
                                    <td class="max-w-[240px]" title="<?= e($instName) ?>">
                                        <div class="truncate font-semibold text-[#0B1F3A]"><?= e($instName) ?></div>
                                    </td>
                                    <td class="whitespace-nowrap">
                                        <code class="tbl-code-pill font-mono text-xs"><?= e($code) ?></code>
                                    </td>
                                    <td class="max-w-[180px]" title="<?= e($uname) ?>">
                                        <code class="tbl-code-pill font-mono text-xs inline-block max-w-full truncate align-middle"><?= e($uname) ?></code>
                                    </td>
                                    <td class="whitespace-nowrap">
                                        <span class="cust-toggle-pill <?= $isActive ? 'is-active' : 'is-inactive' ?>"><?= e($statusLbl) ?></span>
                                        <?php if ($mustChg): ?>
                                            <span class="ml-1 text-amber-600 text-xs" title="Password change required on next login"><i class="fas fa-key"></i></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-xs text-slate-600 whitespace-nowrap"><?= e($lastLogin) ?></td>
                                    <td class="table-col-actions text-right">
                                        <?php ob_start(); ?>
                                        <button type="button" class="action-dropdown-item" data-copy-text="<?= e($uname) ?>" data-copy-label="Username">
                                            <i class="fa-regular fa-copy"></i> <span>Copy Username</span>
                                        </button>
                                        <button type="button" class="action-dropdown-item edit"
                                            data-open-username-modal
                                            data-account-type="institute"
                                            data-target-id="<?= $aid ?>"
                                            data-account-name="<?= e($instName . ' (' . $code . ')') ?>"
                                            data-current-username="<?= e($uname) ?>">
                                            <i class="fas fa-user-pen"></i> <span>Change Username</span>
                                        </button>
                                        <div class="action-dropdown-divider"></div>
                                        <button type="button" class="action-dropdown-item warning"
                                            data-open-reset-modal
                                            data-account-type="institute"
                                            data-target-id="<?= $aid ?>"
                                            data-account-name="<?= e($instName . ' (' . $code . ')') ?>"
                                            data-current-username="<?= e($uname) ?>">
                                            <i class="fas fa-key"></i> <span>Reset Password</span>
                                        </button>
                                        <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Cards (<= 768px) -->
                <div class="cards-grid">
                    <?php foreach ($rows as $idx => $row):
                        $srNo      = (($page - 1) * $limit) + $idx + 1;
                        $uname     = (string)$row['username'];
                        $mustChg   = (int)($row['must_change_password'] ?? 0) === 1;
                        $lastLogin = !empty($row['last_login_at']) ? date('d M Y, h:i A', strtotime((string)$row['last_login_at'])) : 'Never';
                        if ($tab === 'admins') {
                            $tid       = (int)$row['id'];
                            $title     = (string)$row['name'];
                            $sub       = formatAdminRoleLabel((string)$row['role']);
                            $isActive  = (int)$row['is_active'] === 1;
                            $statusLbl = $isActive ? 'Active' : 'Inactive';
                            $canManage = canActorManageAdminTarget($currentAdmin, $row);
                            $mType     = 'admin';
                            $mName     = $title;
                        } else {
                            $tid       = (int)$row['id'];
                            $title     = (string)$row['centre_name'];
                            $sub       = (string)$row['centre_code'];
                            $isActive  = (int)$row['is_active'] === 1 && ($row['auth_status'] ?? '') === 'active' && (int)($row['centre_status'] ?? 0) === 1;
                            $statusLbl = (int)$row['is_active'] !== 1 ? 'Disabled' : (($row['auth_status'] ?? '') === 'active' && (int)($row['centre_status'] ?? 0) === 1 ? 'Active' : ucfirst((string)($row['auth_status'] ?? 'Inactive')));
                            $canManage = true;
                            $mType     = 'institute';
                            $mName     = $title . ' (' . $sub . ')';
                        }
                    ?>
                    <div class="mv-booking-card-wrapper">
                        <div class="mv-booking-card">
                            <div class="mv-card-header">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="font-mono text-xs font-bold text-[#082038] bg-slate-100 px-2 py-0.5 rounded shrink-0"><?= $srNo ?></span>
                                        <div class="mv-card-title truncate"><?= e($title) ?></div>
                                    </div>
                                    <div class="mv-card-sub truncate"><?= e($sub) ?></div>
                                </div>
                                <span class="cust-toggle-pill <?= $isActive ? 'is-active' : 'is-inactive' ?> shrink-0"><?= e($statusLbl) ?></span>
                            </div>
                            <div class="mv-card-meta-grid">
                                <div class="mv-meta-item">
                                    <span class="mv-meta-label">Username</span>
                                    <span class="mv-meta-val font-mono truncate"><?= e($uname) ?></span>
                                </div>
                                <div class="mv-meta-item">
                                    <span class="mv-meta-label">Last Login</span>
                                    <span class="mv-meta-val"><?= e($lastLogin) ?></span>
                                </div>
                            </div>
                            <?php if ($mustChg): ?>
                                <div class="text-[11px] font-semibold text-amber-700 mt-1"><i class="fas fa-key mr-1"></i>Password change required on next login</div>
                            <?php endif; ?>
                            <div class="mv-card-actions justify-end">
                                <?php ob_start(); ?>
                                <button type="button" class="action-dropdown-item" data-copy-text="<?= e($uname) ?>" data-copy-label="Username">
                                    <i class="fa-regular fa-copy"></i> <span>Copy Username</span>
                                </button>
                                <?php if ($canManage): ?>
                                    <button type="button" class="action-dropdown-item edit"
                                        data-open-username-modal data-account-type="<?= $mType ?>" data-target-id="<?= $tid ?>"
                                        data-account-name="<?= e($mName) ?>" data-current-username="<?= e($uname) ?>">
                                        <i class="fas fa-user-pen"></i> <span>Change Username</span>
                                    </button>
                                    <button type="button" class="action-dropdown-item warning"
                                        data-open-reset-modal data-account-type="<?= $mType ?>" data-target-id="<?= $tid ?>"
                                        data-account-name="<?= e($mName) ?>" data-current-username="<?= e($uname) ?>">
                                        <i class="fas fa-key"></i> <span>Reset Password</span>
                                    </button>
                                <?php endif; ?>
                                <?= renderListingActionMenuWrap((string)ob_get_clean()) ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <?= renderListingPagination('account-management.php', $queryParams, $page, $totalPages, $totalRows, $limit, 'listingPaginationWrapper', 'account(s)') ?>
    </div>

    <!-- Change Username Modal -->
    <div class="am-modal-backdrop" id="changeUsernameModal" role="dialog" aria-modal="true" aria-labelledby="chgUserModalTitle">
        <div class="am-modal-dialog">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <h3 id="chgUserModalTitle" class="text-base font-bold text-[#0B1F3A] mb-0"><i class="fas fa-user-pen text-sky-600 mr-2"></i>Change Username</h3>
                <button type="button" class="inline-flex size-8 items-center justify-center rounded-lg border-0 bg-transparent text-slate-400 hover:bg-slate-100 cursor-pointer" data-close-modal="changeUsernameModal" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST" action="account-management.php" class="p-5 space-y-4">
                <?= csrfField() ?>
                <input type="hidden" name="action" id="chgUserAction" value="" />
                <input type="hidden" name="target_id" id="chgUserTargetId" value="" />
                <input type="hidden" name="return_tab" value="<?= e($tab) ?>" />
                <input type="hidden" name="return_url" value="<?= e($returnUrl) ?>" />

                <div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs space-y-1">
                    <div><span class="text-slate-500">Account:</span> <strong id="chgUserAccountName" class="text-[#0B1F3A]"></strong></div>
                    <div><span class="text-slate-500">Current Username:</span> <code id="chgUserCurrent" class="font-mono font-bold text-slate-800"></code></div>
                </div>
                <div>
                    <label for="new_username_input" class="mb-1 block text-xs font-bold text-slate-700">New Username <span class="text-rose-600">*</span></label>
                    <input type="text" id="new_username_input" name="new_username" required minlength="4" maxlength="80" autocomplete="off" placeholder="Enter new lowercase username" class="w-full min-h-11 rounded-xl border border-slate-300 bg-white px-3.5 font-mono text-sm focus:border-[#0B1F3A] focus:outline-none focus:ring-2 focus:ring-[#0B1F3A]/15" />
                </div>
                <div>
                    <label for="chg_user_actor_pwd" class="mb-1 block text-xs font-bold text-slate-700">Your Current Admin Password <span class="text-rose-600">*</span></label>
                    <div class="relative">
                        <input type="password" id="chg_user_actor_pwd" name="actor_password" required autocomplete="current-password" placeholder="Confirm with your current password" class="w-full min-h-11 rounded-xl border border-slate-300 bg-white pl-3.5 pr-11 text-sm focus:border-[#0B1F3A] focus:outline-none focus:ring-2 focus:ring-[#0B1F3A]/15" />
                        <button type="button" class="absolute inset-y-0 right-0 flex w-10 items-center justify-center border-0 bg-transparent text-slate-400 cursor-pointer" data-toggle-pwd="chg_user_actor_pwd" aria-label="Show password"><i class="fa-regular fa-eye text-sm"></i></button>
                    </div>
                </div>
                <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" class="min-h-10 rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 cursor-pointer" data-close-modal="changeUsernameModal">Cancel</button>
                    <button type="submit" class="min-h-10 rounded-xl bg-[#0B1F3A] px-5 text-sm font-bold text-white cursor-pointer border-0">Save Username</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Reset Password Modal -->
    <div class="am-modal-backdrop" id="resetPasswordModal" role="dialog" aria-modal="true" aria-labelledby="resetPwdModalTitle">
        <div class="am-modal-dialog">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <h3 id="resetPwdModalTitle" class="text-base font-bold text-[#0B1F3A] mb-0"><i class="fas fa-key text-amber-600 mr-2"></i>Reset Password</h3>
                <button type="button" class="inline-flex size-8 items-center justify-center rounded-lg border-0 bg-transparent text-slate-400 hover:bg-slate-100 cursor-pointer" data-close-modal="resetPasswordModal" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST" action="account-management.php" id="resetPwdForm" class="p-5 space-y-4">
                <?= csrfField() ?>
                <input type="hidden" name="action" id="resetPwdAction" value="" />
                <input type="hidden" name="target_id" id="resetPwdTargetId" value="" />
                <input type="hidden" name="return_tab" value="<?= e($tab) ?>" />
                <input type="hidden" name="return_url" value="<?= e($returnUrl) ?>" />

                <div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs space-y-1">
                    <div><span class="text-slate-500">Account:</span> <strong id="resetPwdAccountName" class="text-[#0B1F3A]"></strong></div>
                    <div><span class="text-slate-500">Username:</span> <code id="resetPwdUsername" class="font-mono font-bold text-slate-800"></code></div>
                </div>
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                        <label for="reset_new_password" class="text-xs font-bold text-slate-700">New Password <span class="font-normal text-slate-400">(min 15 chars)</span> *</label>
                        <div class="flex items-center gap-1.5">
                            <button type="button" id="generateSecurePwdBtn" class="inline-flex items-center gap-1 rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1 text-[11px] font-bold text-sky-800 cursor-pointer"><i class="fas fa-wand-magic-sparkles"></i> Generate</button>
                            <button type="button" id="copyNewPwdBtn" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700 cursor-pointer"><i class="fa-regular fa-copy"></i> Copy</button>
                        </div>
                    </div>
                    <div class="relative">
                        <input type="password" id="reset_new_password" name="new_password" required minlength="15" autocomplete="new-password" placeholder="Minimum 15 characters or passphrase" class="w-full min-h-11 rounded-xl border border-slate-300 bg-white pl-3.5 pr-11 font-mono text-sm focus:border-[#0B1F3A] focus:outline-none focus:ring-2 focus:ring-[#0B1F3A]/15" />
                        <button type="button" class="absolute inset-y-0 right-0 flex w-10 items-center justify-center border-0 bg-transparent text-slate-400 cursor-pointer" data-toggle-pwd="reset_new_password" aria-label="Show password"><i class="fa-regular fa-eye text-sm"></i></button>
                    </div>
                </div>
                <div>
                    <label for="reset_confirm_password" class="mb-1 block text-xs font-bold text-slate-700">Confirm New Password *</label>
                    <div class="relative">
                        <input type="password" id="reset_confirm_password" name="confirm_password" required minlength="15" autocomplete="new-password" placeholder="Re-enter the new password" class="w-full min-h-11 rounded-xl border border-slate-300 bg-white pl-3.5 pr-11 font-mono text-sm focus:border-[#0B1F3A] focus:outline-none focus:ring-2 focus:ring-[#0B1F3A]/15" />
                        <button type="button" class="absolute inset-y-0 right-0 flex w-10 items-center justify-center border-0 bg-transparent text-slate-400 cursor-pointer" data-toggle-pwd="reset_confirm_password" aria-label="Show password"><i class="fa-regular fa-eye text-sm"></i></button>
                    </div>
                    <p id="resetPwdMatchMsg" class="mt-1 text-[11px] font-semibold hidden mb-0"></p>
                </div>
                <label class="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-950 cursor-pointer">
                    <input type="checkbox" name="require_change" value="1" checked class="mt-0.5 size-4 accent-[#0B1F3A]" />
                    <span><strong>Require Password Change on Next Login</strong></span>
                </label>
                <div>
                    <label for="reset_actor_pwd" class="mb-1 block text-xs font-bold text-slate-700">Your Current Admin Password *</label>
                    <div class="relative">
                        <input type="password" id="reset_actor_pwd" name="actor_password" required autocomplete="current-password" placeholder="Confirm with your current password" class="w-full min-h-11 rounded-xl border border-slate-300 bg-white pl-3.5 pr-11 text-sm focus:border-[#0B1F3A] focus:outline-none focus:ring-2 focus:ring-[#0B1F3A]/15" />
                        <button type="button" class="absolute inset-y-0 right-0 flex w-10 items-center justify-center border-0 bg-transparent text-slate-400 cursor-pointer" data-toggle-pwd="reset_actor_pwd" aria-label="Show password"><i class="fa-regular fa-eye text-sm"></i></button>
                    </div>
                </div>
                <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" class="min-h-10 rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 cursor-pointer" data-close-modal="resetPasswordModal">Cancel</button>
                    <button type="submit" class="min-h-10 rounded-xl bg-amber-600 px-5 text-sm font-bold text-white cursor-pointer border-0">Reset Password</button>
                </div>
            </form>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>

    <script>
    (function () {
        function notify(ok, msg) {
            if (typeof adminShowToast === 'function') adminShowToast(ok ? 'success' : 'error', msg);
            else alert(msg);
        }
        function copyText(val, label) {
            if (!val) { notify(false, 'Nothing to copy yet.'); return; }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(val).then(() => notify(true, label + ' copied to clipboard.')).catch(() => fallbackCopy(val, label));
            } else fallbackCopy(val, label);
        }
        function fallbackCopy(val, label) {
            const ta = document.createElement('textarea');
            ta.value = val; ta.style.position = 'fixed'; ta.style.opacity = '0';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); notify(true, label + ' copied to clipboard.'); } catch (e) {}
            ta.remove();
        }
        document.addEventListener('click', (e) => {
            const copyBtn = e.target.closest('[data-copy-text]');
            if (copyBtn) { copyText(copyBtn.getAttribute('data-copy-text'), copyBtn.getAttribute('data-copy-label') || 'Value'); return; }
            const toggleBtn = e.target.closest('[data-toggle-pwd]');
            if (toggleBtn) {
                const input = document.getElementById(toggleBtn.getAttribute('data-toggle-pwd'));
                const icon  = toggleBtn.querySelector('i');
                if (!input) return;
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                if (icon) icon.className = show ? 'fa-regular fa-eye-slash text-sm' : 'fa-regular fa-eye text-sm';
                return;
            }
            const closeBtn = e.target.closest('[data-close-modal]');
            if (closeBtn) { document.getElementById(closeBtn.getAttribute('data-close-modal'))?.classList.remove('is-open'); return; }
            const openUserBtn = e.target.closest('[data-open-username-modal]');
            if (openUserBtn) {
                const type = openUserBtn.getAttribute('data-account-type');
                document.getElementById('chgUserAction').value = type === 'admin' ? 'change_admin_username' : 'change_institute_username';
                document.getElementById('chgUserTargetId').value = openUserBtn.getAttribute('data-target-id') || '';
                document.getElementById('chgUserAccountName').textContent = openUserBtn.getAttribute('data-account-name') || '';
                document.getElementById('chgUserCurrent').textContent = openUserBtn.getAttribute('data-current-username') || '';
                document.getElementById('new_username_input').value = '';
                document.getElementById('chg_user_actor_pwd').value = '';
                document.getElementById('changeUsernameModal').classList.add('is-open');
                return;
            }
            const openResetBtn = e.target.closest('[data-open-reset-modal]');
            if (openResetBtn) {
                const type = openResetBtn.getAttribute('data-account-type');
                document.getElementById('resetPwdAction').value = type === 'admin' ? 'reset_admin_password' : 'reset_institute_password';
                document.getElementById('resetPwdTargetId').value = openResetBtn.getAttribute('data-target-id') || '';
                document.getElementById('resetPwdAccountName').textContent = openResetBtn.getAttribute('data-account-name') || '';
                document.getElementById('resetPwdUsername').textContent = openResetBtn.getAttribute('data-current-username') || '';
                const np = document.getElementById('reset_new_password');
                const cp = document.getElementById('reset_confirm_password');
                np.value = ''; np.type = 'password'; cp.value = ''; cp.type = 'password';
                document.getElementById('reset_actor_pwd').value = '';
                document.getElementById('resetPwdMatchMsg').classList.add('hidden');
                document.getElementById('resetPasswordModal').classList.add('is-open');
                return;
            }
        });
        ['changeUsernameModal', 'resetPasswordModal'].forEach((id) => {
            const el = document.getElementById(id);
            el?.addEventListener('click', (e) => { if (e.target === el) el.classList.remove('is-open'); });
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                document.getElementById('changeUsernameModal')?.classList.remove('is-open');
                document.getElementById('resetPasswordModal')?.classList.remove('is-open');
            }
        });
        function generateCsprngPassword(len = 18) {
            const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ', lower = 'abcdefghijkmnopqrstuvwxyz', digits = '23456789', syms = '@#$%!&*-_+=';
            const all = upper + lower + digits + syms;
            function rc(str) {
                const b = new Uint32Array(1), max = Math.floor(0x100000000 / str.length) * str.length;
                let v; do { crypto.getRandomValues(b); v = b[0]; } while (v >= max);
                return str[v % str.length];
            }
            const arr = [rc(upper), rc(lower), rc(digits), rc(syms)];
            while (arr.length < len) arr.push(rc(all));
            for (let i = arr.length - 1; i > 0; i--) { const b = new Uint32Array(1); crypto.getRandomValues(b); const j = b[0] % (i + 1); [arr[i], arr[j]] = [arr[j], arr[i]]; }
            return arr.join('');
        }
        const npEl = document.getElementById('reset_new_password'), cpEl = document.getElementById('reset_confirm_password'), mmEl = document.getElementById('resetPwdMatchMsg');
        function checkMatch() {
            if (!cpEl.value) { mmEl.classList.add('hidden'); return; }
            mmEl.classList.remove('hidden');
            mmEl.className = npEl.value === cpEl.value ? 'mt-1 text-[11px] font-semibold text-emerald-700 mb-0' : 'mt-1 text-[11px] font-semibold text-rose-700 mb-0';
            mmEl.textContent = npEl.value === cpEl.value ? 'Passwords match.' : 'Passwords do not match.';
        }
        npEl?.addEventListener('input', checkMatch); cpEl?.addEventListener('input', checkMatch);
        document.getElementById('generateSecurePwdBtn')?.addEventListener('click', () => {
            const p = generateCsprngPassword(18);
            npEl.value = p; cpEl.value = p; npEl.type = 'text'; cpEl.type = 'text';
            checkMatch();
            notify(true, 'Secure 18-character password generated. Copy it before saving.');
        });
        document.getElementById('copyNewPwdBtn')?.addEventListener('click', () => copyText(npEl.value, 'New Password'));
        document.getElementById('resetPwdForm')?.addEventListener('submit', (e) => {
            if (npEl.value !== cpEl.value) { e.preventDefault(); notify(false, 'Passwords do not match.'); cpEl.focus(); }
        });
    })();
    </script>
</body>
</html>
