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
$limitRaw   = (int)($_GET['limit'] ?? 20);
$limit      = in_array($limitRaw, [10, 15, 20, 25, 50, 100], true) ? $limitRaw : 20;
$search     = trim((string)($_GET['search'] ?? ''));
$status     = trim((string)($_GET['status'] ?? 'all'));
$list       = listStudentAccounts(['search' => $search, 'status' => $status], $page, $limit);
$rows       = $list['rows'];
$total      = $list['total'];
$totalPages = max(1, (int)ceil($total / $limit));

$saStatsRow = getPdo()->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN `status` = 'active' THEN 1 ELSE 0 END) AS active_cnt,
        SUM(CASE WHEN `status` = 'pending_verification' THEN 1 ELSE 0 END) AS pending_cnt,
        SUM(CASE WHEN `status` = 'suspended' THEN 1 ELSE 0 END) AS suspended_cnt
    FROM `student_accounts`
")->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'active_cnt' => 0, 'pending_cnt' => 0, 'suspended_cnt' => 0];

$saKpiCards = [
    [
        'kpi_key'    => 'all',
        'label'      => 'Total Accounts',
        'value'      => (int)($saStatsRow['total'] ?? 0),
        'sub'        => 'Registered portal accounts',
        'icon'       => 'fa-solid fa-user-shield',
        'icon_class' => 'icon-navy',
        'tone'       => 'navy',
        'selected'   => ($status === 'all'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'all',
    ],
    [
        'kpi_key'    => 'active',
        'label'      => 'Active',
        'value'      => (int)($saStatsRow['active_cnt'] ?? 0),
        'sub'        => 'Verified & enabled',
        'icon'       => 'fa-solid fa-circle-check',
        'icon_class' => 'icon-emerald',
        'tone'       => 'emerald',
        'selected'   => ($status === 'active'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'active',
    ],
    [
        'kpi_key'    => 'pending_verification',
        'label'      => 'Pending Verification',
        'value'      => (int)($saStatsRow['pending_cnt'] ?? 0),
        'sub'        => 'Awaiting email/account check',
        'icon'       => 'fa-solid fa-clock',
        'icon_class' => 'icon-amber',
        'tone'       => 'amber',
        'selected'   => ($status === 'pending_verification'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'pending_verification',
    ],
    [
        'kpi_key'    => 'suspended',
        'label'      => 'Suspended',
        'value'      => (int)($saStatsRow['suspended_cnt'] ?? 0),
        'sub'        => 'Access restricted',
        'icon'       => 'fa-solid fa-ban',
        'icon_class' => 'icon-rose',
        'tone'       => 'rose',
        'selected'   => ($status === 'suspended'),
        'clickable'  => true,
        'filter_key' => 'status',
        'filter_val' => 'suspended',
    ],
];

$saMvPills = [
    ['label' => 'All', 'count' => (int)($saStatsRow['total'] ?? 0), 'active' => ($status === 'all'), 'filter_key' => 'status', 'filter_val' => 'all'],
    ['label' => 'Active', 'count' => (int)($saStatsRow['active_cnt'] ?? 0), 'active' => ($status === 'active'), 'filter_key' => 'status', 'filter_val' => 'active'],
    ['label' => 'Pending', 'count' => (int)($saStatsRow['pending_cnt'] ?? 0), 'active' => ($status === 'pending_verification'), 'filter_key' => 'status', 'filter_val' => 'pending_verification'],
    ['label' => 'Suspended', 'count' => (int)($saStatsRow['suspended_cnt'] ?? 0), 'active' => ($status === 'suspended'), 'filter_key' => 'status', 'filter_val' => 'suspended'],
];

$activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== 'all' ? 1 : 0);
$saQueryParams = ['search' => $search, 'status' => $status, 'limit' => $limit];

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

    <div class="bookings-page-view"
         data-listing-ajax="true"
         data-base-url="<?= e(adminUrl('student-accounts/index.php')) ?>"
         data-reset-url="<?= e(adminUrl('student-accounts/index.php')) ?>"
         data-default-status="all"
         data-default-limit="20">

    <!-- Mobile App Bar Header (<= 768px) -->
    <?php
    $mobFilterHtml = '
        <div class="mv-filter-grid">
            <div class="mv-filter-field">
                <label>Account Status</label>
                <select id="mvFilterStatus">
                    <option value="all"' . ($status === 'all' ? ' selected' : '') . '>All Statuses</option>
                    <option value="active"' . ($status === 'active' ? ' selected' : '') . '>Active</option>
                    <option value="pending_verification"' . ($status === 'pending_verification' ? ' selected' : '') . '>Pending Verification</option>
                    <option value="suspended"' . ($status === 'suspended' ? ' selected' : '') . '>Suspended</option>
                </select>
            </div>
        </div>
        <div class="mv-filter-actions">
            <button type="button" id="mvFilterClearBtn" class="mv-btn-reset">Reset Filters</button>
            <button type="button" class="mv-btn-apply" onclick="toggleMobileFilter()">Apply</button>
        </div>';

    echo renderListingMobileHeader([
        'title'               => 'Student Accounts',
        'back_url'            => adminUrl('students/index.php'),
        'action_html'         => '<a href="' . e(adminUrl('students/index.php')) . '" class="mv-add-btn"><i class="fa-solid fa-user-graduate"></i><span>Students</span></a>',
        'form_action'         => 'index.php',
        'search'              => $search,
        'search_placeholder'  => 'Search name, email, code, mobile…',
        'filter_panel_html'   => $mobFilterHtml,
        'active_filter_count' => $activeFilterCount,
        'pills'               => $saMvPills,
    ]);
    ?>

    <!-- Desktop Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Student Accounts',
        'description' => 'Manage student portal login accounts, profile links, verification and account status.',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Student Management', 'url' => adminUrl('students/index.php')],
            ['label' => 'Student Accounts'],
        ],
        'actions'     => '<a href="' . e(adminUrl('students/index.php')) . '" class="btn btn-outline"><i class="fa-solid fa-user-graduate"></i><span>Official Student Registry</span></a>',
    ]) ?>

    <?php if ($flashSuccess): ?>
        <div class="alert alert-success alert-dismissible rounded-2xl mb-3" role="alert">
            <i class="fas fa-check-circle mr-1"></i> <?= e($flashSuccess) ?>
            <button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert alert-danger alert-dismissible rounded-2xl mb-3" role="alert">
            <i class="fas fa-exclamation-circle mr-1"></i> <?= e($flashError) ?>
            <button type="button" class="btn-close" data-alert-dismiss aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- KPI Summary Cards -->
    <?= renderListingKpiGrid($saKpiCards, 'listingKpiGrid') ?>

    <!-- Desktop Compact Filter Bar -->
    <form method="GET" action="index.php" id="listingFilterForm" class="filter-bar-compact">
        <div class="fbc-search">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search name, email, account code, mobile, student code…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="status" class="fbc-select" data-mobile-sync="mvFilterStatus" title="Account Status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="pending_verification" <?= $status === 'pending_verification' ? 'selected' : '' ?>>Pending Verification</option>
            <option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>Suspended</option>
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
        <?= renderListingSectionHeader('Student Portal Accounts', (int)$total, 'totalRecordsPill') ?>

        <?php if (empty($rows)): ?>
            <?= renderListingEmptyState(
                'No Student Accounts Found',
                'No student portal accounts match the selected filter criteria.',
                $activeFilterCount > 0 ? '<button type="button" class="btn btn-outline" id="filterClearBtn"><i class="fa-solid fa-filter-circle-xmark"></i> Clear Filters</button>' : '',
                'fas fa-user-shield'
            ) ?>
        <?php else: ?>
            <div class="modern-table-container">
                <table class="modern-table">
                    <thead>
                        <tr>
                            <th>Account</th>
                            <th class="col-priority-2">Contact</th>
                            <th class="col-priority-2">Linked Student Profile</th>
                            <th>Status</th>
                            <th class="col-priority-3">Last Login</th>
                            <th class="table-col-actions text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row):
                            $st = (string)$row['status'];
                            $pillCls = match ($st) {
                                'active' => 'is-active',
                                'suspended' => 'is-inactive',
                                default => 'is-warning',
                            };
                        ?>
                            <tr>
                                <td>
                                    <div class="tbl-primary-text"><?= e($row['full_name']) ?></div>
                                    <div class="text-xs font-mono text-[#0369a1]"><?= e($row['account_code']) ?></div>
                                </td>
                                <td class="col-priority-2">
                                    <div class="text-xs font-semibold text-slate-700"><?= e($row['email']) ?></div>
                                    <div class="tbl-sub-text"><?= e($row['mobile'] ?: 'No mobile') ?></div>
                                </td>
                                <td class="col-priority-2">
                                    <?php if (!empty($row['student_code'])): ?>
                                        <span class="tbl-code-pill"><?= e($row['student_code']) ?></span>
                                        <div class="tbl-sub-text mt-0.5"><?= e($row['linked_student_name'] ?? '') ?></div>
                                    <?php else: ?>
                                        <span class="text-xs text-slate-400 italic">Not linked yet</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucwords(str_replace('_', ' ', $st))) ?></span>
                                </td>
                                <td class="col-priority-3 text-xs text-slate-600">
                                    <?= !empty($row['last_login_at']) ? e($row['last_login_at']) : '<span class="text-slate-400">Never</span>' ?>
                                </td>
                                <td class="table-col-actions text-right">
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
                                            <form method="POST" class="inline">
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
                    </tbody>
                </table>
            </div>

            <!-- Mobile App-Like Cards (<= 768px) -->
            <div class="cards-grid">
                <?php foreach ($rows as $row):
                    $st = (string)$row['status'];
                    $pillCls = match ($st) {
                        'active' => 'is-active',
                        'suspended' => 'is-inactive',
                        default => 'is-warning',
                    };
                ?>
                <div class="mv-booking-card-wrapper">
                    <div class="mv-booking-card">
                        <div class="mv-card-header">
                            <div class="min-w-0">
                                <div class="mv-card-title truncate"><?= e($row['full_name']) ?></div>
                                <div class="mv-card-sub truncate"><?= e($row['account_code']) ?> &bull; <?= e($row['email']) ?></div>
                            </div>
                            <span class="cust-toggle-pill <?= $pillCls ?>"><?= e(ucwords(str_replace('_', ' ', $st))) ?></span>
                        </div>
                        <div class="mv-card-meta-grid">
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Mobile</span>
                                <span class="mv-meta-val"><?= e($row['mobile'] ?: 'No mobile') ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Student Profile</span>
                                <span class="mv-meta-val"><?= !empty($row['student_code']) ? e($row['student_code']) : 'Not linked' ?></span>
                            </div>
                            <div class="mv-meta-item">
                                <span class="mv-meta-label">Last Login</span>
                                <span class="mv-meta-val"><?= !empty($row['last_login_at']) ? e($row['last_login_at']) : 'Never' ?></span>
                            </div>
                        </div>
                        <div class="mv-card-actions">
                            <a href="view.php?id=<?= (int)$row['id'] ?>" class="mv-card-btn mv-card-btn--primary">
                                <i class="fas fa-eye"></i> Manage
                            </a>
                            <?php if ($st !== 'active'): ?>
                                <form method="POST" class="inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="set_status" />
                                    <input type="hidden" name="account_id" value="<?= (int)$row['id'] ?>" />
                                    <input type="hidden" name="new_status" value="active" />
                                    <button type="submit" class="mv-card-btn mv-card-btn--success">Activate</button>
                                </form>
                            <?php else: ?>
                                <form method="POST" class="inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="set_status" />
                                    <input type="hidden" name="account_id" value="<?= (int)$row['id'] ?>" />
                                    <input type="hidden" name="new_status" value="suspended" />
                                    <button type="submit" class="mv-card-btn mv-card-btn--danger">Suspend</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?= renderListingPagination('index.php', $saQueryParams, $page, $totalPages, (int)$total, $limit, 'listingPaginationWrapper', 'account(s)') ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
