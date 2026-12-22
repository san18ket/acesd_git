<?php
declare(strict_types=1);

$requiredPermission = 'settings_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if (!isHighestAdminRole((string)($currentAdmin['role'] ?? ''))) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>403 Access Denied</title><link rel="icon" href="data:,"></head><body><h1>403 Access Denied</h1><p>Only the highest authorized main administrator can manage Delete Permissions.</p></body></html>';
    exit;
}

$tab = trim((string)($_GET['tab'] ?? 'main'));
if (!in_array($tab, ['main', 'institute'], true)) {
    $tab = 'main';
}

$actorId      = (int)$currentAdmin['id'];
$selectedInst = max(0, (int)($_GET['centre_id'] ?? 0));
$instSearch   = trim((string)($_GET['search'] ?? ''));
$instPage     = max(1, (int)($_GET['page'] ?? 1));
$instLimit    = 15;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');

    $postTab = trim((string)($_POST['return_tab'] ?? $tab));
    if (!in_array($postTab, ['main', 'institute'], true)) {
        $postTab = 'main';
    }
    $postCentreId = max(0, (int)($_POST['centre_id'] ?? 0));
    $redirectUrl  = 'delete-permissions.php?tab=' . urlencode($postTab)
        . ($postTab === 'institute' && $postCentreId > 0 ? '&centre_id=' . $postCentreId : '');

    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        if ($isAjax) {
            http_response_code(419);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Security token expired. Please refresh the page and try again.']);
            exit;
        }
        flashSet('del_perm_err', 'Security token expired. Please refresh and try again.');
        redirect($redirectUrl);
    }

    $action = trim((string)($_POST['action'] ?? ''));

    // Direct instant toggle endpoint (AJAX)
    if ($action === 'toggle_permission') {
        $key     = trim((string)($_POST['key'] ?? ''));
        $enabled = !empty($_POST['enabled']) && (string)$_POST['enabled'] !== '0';

        if ($postTab === 'main') {
            $modules = getMainAdminDeleteModules();
            if (!isset($modules[$key])) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'Unsupported permission key.']);
                exit;
            }
            $res   = saveMainAdminDeletePermissions([$key => $enabled], $actorId, [$key]);
            $perms = getMainAdminDeletePermissions();
            $enCnt = count(array_filter($perms, static fn($v) => !empty($v)));
            $diCnt = count($modules) - $enCnt;
            $label = $modules[$key]['label'];
            $msg   = !empty($res['success'])
                ? ($label . ' delete permission ' . ($enabled ? 'enabled.' : 'disabled.'))
                : (string)($res['message'] ?? 'Unable to update permission.');

            http_response_code(!empty($res['success']) ? 200 : 400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success'        => !empty($res['success']),
                'message'        => $msg,
                'key'            => $key,
                'enabled'        => !empty($perms[$key]),
                'enabled_count'  => $enCnt,
                'disabled_count' => $diCnt,
                'scope'          => 'main',
            ]);
            exit;
        }

        // Institute scope
        $modules = getInstituteDeleteModules();
        if (!isset($modules[$key]) || $postCentreId <= 0) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Invalid institute or permission key.']);
            exit;
        }
        $res   = saveInstituteDeletePermissions($postCentreId, [$key => $enabled], $actorId, [$key]);
        $perms = getInstituteDeletePermissions($postCentreId);
        $enCnt = count(array_filter($perms, static fn($v) => !empty($v)));
        $diCnt = count($modules) - $enCnt;
        $label = $modules[$key]['label'];
        $msg   = !empty($res['success'])
            ? ($label . ' delete permission ' . ($enabled ? 'enabled' : 'disabled') . ' for this institute.')
            : (string)($res['message'] ?? 'Unable to update permission.');

        http_response_code(!empty($res['success']) ? 200 : 400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success'        => !empty($res['success']),
            'message'        => $msg,
            'key'            => $key,
            'enabled'        => !empty($perms[$key]),
            'enabled_count'  => $enCnt,
            'disabled_count' => $diCnt,
            'centre_id'      => $postCentreId,
            'scope'          => 'institute',
        ]);
        exit;
    }

    if ($action === 'disable_all_main') {
        $res = disableAllMainAdminDeletePermissions($actorId);
        flashSet(!empty($res['success']) ? 'del_perm_ok' : 'del_perm_err', !empty($res['success']) ? 'All Main Admin delete permissions have been disabled.' : (string)$res['message']);
        redirect('delete-permissions.php?tab=main');
    }

    if ($action === 'disable_all_institute') {
        $res = disableAllInstituteDeletePermissions($postCentreId, $actorId);
        flashSet(!empty($res['success']) ? 'del_perm_ok' : 'del_perm_err', !empty($res['success']) ? 'All delete permissions disabled for the selected institute.' : (string)$res['message']);
        redirect('delete-permissions.php?tab=institute&centre_id=' . $postCentreId);
    }

    if ($isAjax) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Unsupported action.']);
        exit;
    }
    flashSet('del_perm_err', 'Unsupported action.');
    redirect($redirectUrl);
}

$mainInventory = getMainAdminPageInventory();
$mainPerms     = getMainAdminDeletePermissions();

$instInventory  = getInstitutePageInventory();
$instModules    = getInstituteDeleteModules();
$instModCount   = count($instModules);
$allInstMap     = loadDeletePermJsonSetting(DELETE_PERM_SETTING_INST);
$selectedCentre = null;
$selectedPerms  = [];

if ($selectedInst > 0) {
    $cand = getCentreById($selectedInst);
    if ($cand && ($cand['centre_type'] ?? '') === 'authorised_centre') {
        $selectedCentre = $cand;
        $selectedPerms  = getInstituteDeletePermissions($selectedInst);
    } else {
        $selectedInst = 0;
    }
}

$instOverviewList = ['rows' => [], 'total' => 0];
if ($tab === 'institute') {
    $instOverviewList = listCentresAdmin([
        'centre_type' => 'authorised_centre',
        'search'      => $instSearch,
    ], $instPage, $instLimit);
}
$instRows  = $instOverviewList['rows'];
$instTotal = (int)$instOverviewList['total'];
$instPages = max(1, (int)ceil($instTotal / $instLimit));

// Compute real dynamic KPI summary counts from the active inventory & permission state
$activeInv   = $tab === 'main' ? $mainInventory : $instInventory;
$activePerms = $tab === 'main' ? $mainPerms : ($selectedCentre ? $selectedPerms : []);
$totalPagesCnt = count($activeInv);
$cntEnabled    = 0;
$cntDisabled   = 0;
$cntProtected  = 0;
$cntNA         = 0;
$groupNames    = [];

foreach ($activeInv as $item) {
    $groupNames[$item['group']] = true;
    $cls = (string)$item['classification'];
    if ($cls === 'delete_supported' || $cls === 'archive_only') {
        $pk = (string)$item['permission_key'];
        if (!empty($activePerms[$pk])) {
            $cntEnabled++;
        } else {
            $cntDisabled++;
        }
    } elseif ($cls === 'protected') {
        $cntProtected++;
    } else {
        $cntNA++;
    }
}
$groupList = array_keys($groupNames);

$dpKpiCards = [
    ['kpi_key' => 'total',     'label' => 'Total Pages',     'value' => $totalPagesCnt, 'sub' => ($tab === 'main' ? 'Main Admin pages' : 'Institute pages'), 'icon' => 'fa-solid fa-layer-group',   'icon_class' => 'icon-navy',    'tone' => 'navy'],
    ['kpi_key' => 'enabled',   'label' => 'Delete Enabled',  'value' => $cntEnabled,    'sub' => 'Active toggles ON',                                       'icon' => 'fa-solid fa-circle-check',  'icon_class' => 'icon-emerald', 'tone' => 'emerald'],
    ['kpi_key' => 'disabled',  'label' => 'Delete Disabled', 'value' => $cntDisabled,   'sub' => 'Safe default OFF',                                        'icon' => 'fa-solid fa-ban',           'icon_class' => 'icon-amber',   'tone' => 'amber'],
    ['kpi_key' => 'protected', 'label' => 'Protected',       'value' => $cntProtected,  'sub' => 'Locked · ' . $cntNA . ' N/A',                             'icon' => 'fa-solid fa-lock',          'icon_class' => 'icon-sky',     'tone' => 'sky'],
];

$flashOk  = flashGet('del_perm_ok');
$flashErr = flashGet('del_perm_err');
$showPermTable = ($tab === 'main') || ($tab === 'institute' && $selectedCentre !== null);
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Delete Permissions — ACESD Admin Console</title>
    <style>
        .dp-tab-btn {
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
        .dp-tab-btn.is-active {
            background: #0B1F3A;
            color: #ffffff;
            border-color: #0B1F3A;
            box-shadow: 0 4px 12px -4px rgba(11, 31, 58, 0.35);
        }
        .dp-tab-btn:not(.is-active):hover {
            background: #f8fafc;
            color: #0B1F3A;
            border-color: #cbd5e1;
        }
        .dp-switch {
            position: relative;
            display: inline-flex;
            align-items: center;
            width: 46px;
            height: 26px;
            flex-shrink: 0;
            cursor: pointer;
        }
        .dp-switch input {
            opacity: 0;
            width: 0;
            height: 0;
            position: absolute;
        }
        .dp-slider {
            position: absolute;
            inset: 0;
            border-radius: 999px;
            background: #cbd5e1;
            transition: background-color 0.16s ease;
        }
        .dp-slider::before {
            content: "";
            position: absolute;
            width: 20px;
            height: 20px;
            left: 3px;
            top: 3px;
            border-radius: 50%;
            background: #ffffff;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
            transition: transform 0.16s ease;
        }
        .dp-switch input:checked + .dp-slider {
            background: #059669;
        }
        .dp-switch input:checked + .dp-slider::before {
            transform: translateX(20px);
        }
        .dp-switch input:focus-visible + .dp-slider {
            box-shadow: 0 0 0 3px rgba(11, 31, 58, 0.28);
        }
        .dp-switch input:disabled + .dp-slider {
            opacity: 0.6;
            cursor: wait;
        }
        .dp-group-row td {
            background: #f1f5f9 !important;
            color: #0B1F3A;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            padding: 8px 16px !important;
            border-top: 1px solid #e2e8f0;
            border-bottom: 1px solid #e2e8f0;
        }
        .dp-info-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            border-radius: 999px;
            border: 0;
            background: transparent;
            color: #94a3b8;
            cursor: pointer;
            padding: 0;
            font-size: 0.78rem;
        }
        .dp-info-btn:hover {
            color: #0B1F3A;
            background: #e2e8f0;
        }
        .dp-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            border-radius: 999px;
            padding: 3px 10px;
            font-size: 0.72rem;
            font-weight: 700;
            white-space: nowrap;
        }
        .dp-pill-enabled   { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .dp-pill-disabled  { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .dp-pill-archive   { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
        .dp-pill-protected { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
        .dp-pill-na        { background: #f8fafc; color: #64748b; border: 1px solid #e2e8f0; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view pb-24 lg:pb-8">
        <?= renderListingMobileHeader([
            'title'       => 'Delete Permissions',
            'back_url'    => adminUrl('settings/index.php'),
            'show_search' => false,
            'action_html' => '<a href="account-management.php" class="mv-add-btn"><i class="fas fa-user-shield"></i><span>Accounts</span></a>',
        ]) ?>

        <?= renderListingPageHeader([
            'title'       => 'Delete Permissions',
            'description' => 'Control eligible deletion actions independently for Main Admin pages and each Authorized Institute.',
            'icon'        => 'fas fa-shield-halved',
            'breadcrumbs' => [
                ['label' => 'Admin', 'url' => adminUrl('index.php')],
                ['label' => 'Settings', 'url' => adminUrl('settings/index.php')],
                ['label' => 'Delete Permissions'],
            ],
            'actions'     => '<a href="account-management.php" class="btn btn-outline"><i class="fas fa-user-shield"></i><span>Account Management</span></a>',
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

        <!-- Dynamic KPI Summary Cards -->
        <?= renderListingKpiGrid($dpKpiCards, 'dpKpiGrid') ?>

        <!-- Tabs Bar (visible on desktop & mobile) -->
        <div class="rounded-2xl border border-slate-200 bg-white p-3 mb-3 shadow-xs flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap gap-2 w-full sm:w-auto" role="tablist" aria-label="Delete permission scopes">
                <a href="delete-permissions.php?tab=main" role="tab" aria-selected="<?= $tab === 'main' ? 'true' : 'false' ?>" class="dp-tab-btn flex-1 sm:flex-none <?= $tab === 'main' ? 'is-active' : '' ?>">
                    <i class="fas fa-user-shield text-xs"></i>
                    <span>Main Admin</span>
                </a>
                <a href="delete-permissions.php?tab=institute" role="tab" aria-selected="<?= $tab === 'institute' ? 'true' : 'false' ?>" class="dp-tab-btn flex-1 sm:flex-none <?= $tab === 'institute' ? 'is-active' : '' ?>">
                    <i class="fas fa-building text-xs"></i>
                    <span>Institute Admin</span>
                </a>
            </div>
            <?php if ($tab === 'institute' && $selectedCentre): ?>
                <a href="delete-permissions.php?tab=institute" class="btn btn-outline btn-sm shrink-0">
                    <i class="fas fa-arrow-left"></i><span>Switch Institute</span>
                </a>
            <?php endif; ?>
        </div>

        <?php if ($showPermTable): ?>
            <!-- Filter Toolbar -->
            <div class="filter-bar-compact mb-4">
                <div class="fbc-search">
                    <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
                    <input type="text" id="dpSearchInput" placeholder="Search page name or module…" autocomplete="off">
                </div>
                <select id="dpGroupFilter" class="fbc-select" title="Filter by module">
                    <option value="">All Modules</option>
                    <?php foreach ($groupList as $gName): ?>
                        <option value="<?= e($gName) ?>"><?= e($gName) ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="dpStatusFilter" class="fbc-select" title="Filter by permission status">
                    <option value="">All Statuses</option>
                    <option value="enabled">Enabled Only</option>
                    <option value="disabled">Disabled Only</option>
                    <option value="archive_only">Archive Only</option>
                    <option value="protected">Protected Only</option>
                    <option value="not_applicable">Not Applicable</option>
                </select>
                <button type="button" id="dpResetFiltersBtn" class="fbc-btn" title="Reset Filters">
                    <i class="fa-solid fa-rotate-left"></i>
                </button>
            </div>

            <form method="POST" action="delete-permissions.php?tab=<?= e($tab) ?><?= $selectedCentre ? '&amp;centre_id=' . (int)$selectedCentre['id'] : '' ?>" id="permForm">
                <?= csrfField() ?>
                <input type="hidden" name="return_tab" value="<?= e($tab) ?>" />
                <?php if ($selectedCentre): ?>
                    <input type="hidden" name="centre_id" value="<?= (int)$selectedCentre['id'] ?>" />
                <?php endif; ?>

                <section class="table-card">
                    <div class="flex flex-wrap items-center justify-between gap-2 px-4 sm:px-5 py-3.5 border-b border-slate-100">
                        <div class="min-w-0">
                            <?php if ($tab === 'main'): ?>
                                <h2 class="text-sm font-extrabold text-[#0B1F3A] mb-0">Main Admin Page Permissions</h2>
                            <?php else: ?>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-sm font-extrabold text-[#0B1F3A] mb-0 break-words"><?= e((string)$selectedCentre['centre_name']) ?></h2>
                                    <code class="tbl-code-pill text-xs"><?= e((string)$selectedCentre['centre_code']) ?></code>
                                    <span class="dp-pill <?= ($selectedCentre['auth_status'] ?? '') === 'active' ? 'dp-pill-enabled' : 'dp-pill-protected' ?>">
                                        <?= e(ucfirst((string)($selectedCentre['auth_status'] ?? 'inactive'))) ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700" id="dpVisibleCount"><?= $totalPagesCnt ?> Page(s)</span>
                    </div>

                    <!-- Desktop Table -->
                    <div class="modern-table-container">
                        <table class="modern-table">
                            <thead>
                                <tr>
                                    <th style="width:68px;">Sr. No.</th>
                                    <th>Page Name</th>
                                    <th>Module / Category</th>
                                    <th>Permission Status</th>
                                    <th class="text-right" style="width:150px;">Allow Delete</th>
                                </tr>
                            </thead>
                            <tbody id="dpTableBody">
                                <?php
                                $lastGroup = '';
                                $sr = 0;
                                foreach ($activeInv as $item):
                                    $sr++;
                                    $grp = (string)$item['group'];
                                    $cls = (string)$item['classification'];
                                    $pk  = (string)($item['permission_key'] ?? '');
                                    $isToggleable = ($cls === 'delete_supported' || $cls === 'archive_only') && $pk !== '';
                                    $isOn = $isToggleable ? !empty($activePerms[$pk]) : false;
                                    $statusFilterVal = $isToggleable ? ($isOn ? 'enabled' : 'disabled') : $cls;
                                    $badgeCls = $isToggleable
                                        ? ($isOn ? 'dp-pill-enabled' : ($cls === 'archive_only' ? 'dp-pill-archive' : 'dp-pill-disabled'))
                                        : ($cls === 'protected' ? 'dp-pill-protected' : 'dp-pill-na');
                                    $badgeTxt = $isToggleable
                                        ? ($isOn ? ($cls === 'archive_only' ? 'Enabled (Archive)' : 'Enabled') : ($cls === 'archive_only' ? 'Archive Only' : 'Disabled'))
                                        : ($cls === 'protected' ? 'Protected' : 'Not Applicable');
                                    if ($grp !== $lastGroup):
                                        $lastGroup = $grp;
                                ?>
                                    <tr class="dp-group-row" data-group-header="<?= e($grp) ?>">
                                        <td colspan="5"><?= e($grp) ?></td>
                                    </tr>
                                <?php endif; ?>
                                <tr class="dp-row"
                                    data-group="<?= e($grp) ?>"
                                    data-cls="<?= e($cls) ?>"
                                    data-key="<?= e($pk) ?>"
                                    data-search="<?= e(strtolower($item['page_name'] . ' ' . $grp . ' ' . $item['path'])) ?>"
                                    data-status="<?= e($statusFilterVal) ?>">
                                    <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= $sr ?></td>
                                    <td>
                                        <div class="inline-flex items-center gap-1.5 min-w-0">
                                            <span class="font-semibold text-[#0B1F3A]"><?= e($item['page_name']) ?></span>
                                            <button type="button" class="dp-info-btn" title="<?= e($item['tooltip']) ?>" data-info-title="<?= e($item['page_name']) ?>" data-info-body="<?= e($item['tooltip']) ?>" data-info-path="<?= e($item['path']) ?>" aria-label="Details for <?= e($item['page_name']) ?>">
                                                <i class="fas fa-circle-info"></i>
                                            </button>
                                        </div>
                                    </td>
                                    <td class="text-xs text-slate-600"><?= e($grp) ?></td>
                                    <td>
                                        <span class="dp-pill <?= $badgeCls ?>" data-pill-for="<?= e($item['id']) ?>"><?= e($badgeTxt) ?></span>
                                    </td>
                                    <td class="text-right">
                                        <?php if ($isToggleable): ?>
                                            <label class="dp-switch" aria-label="Allow delete on <?= e($item['page_name']) ?>">
                                                <input type="checkbox"
                                                    name="perms[<?= e($pk) ?>]"
                                                    value="1"
                                                    class="dp-toggle-input"
                                                    data-row-id="<?= e($item['id']) ?>"
                                                    data-key="<?= e($pk) ?>"
                                                    data-cls="<?= e($cls) ?>"
                                                    data-initial="<?= $isOn ? '1' : '0' ?>"
                                                    <?= $isOn ? 'checked' : '' ?> />
                                                <span class="dp-slider"></span>
                                            </label>
                                        <?php elseif ($cls === 'protected'): ?>
                                            <span class="text-xs font-semibold text-amber-700" title="<?= e($item['tooltip']) ?>"><i class="fas fa-lock mr-1"></i>Locked</span>
                                        <?php else: ?>
                                            <span class="text-xs text-slate-400">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Mobile Cards (<= 768px) -->
                    <div class="cards-grid" id="dpMobileList">
                        <?php
                        $sr = 0;
                        foreach ($activeInv as $item):
                            $sr++;
                            $grp = (string)$item['group'];
                            $cls = (string)$item['classification'];
                            $pk  = (string)($item['permission_key'] ?? '');
                            $isToggleable = ($cls === 'delete_supported' || $cls === 'archive_only') && $pk !== '';
                            $isOn = $isToggleable ? !empty($activePerms[$pk]) : false;
                            $badgeCls = $isToggleable
                                ? ($isOn ? 'dp-pill-enabled' : ($cls === 'archive_only' ? 'dp-pill-archive' : 'dp-pill-disabled'))
                                : ($cls === 'protected' ? 'dp-pill-protected' : 'dp-pill-na');
                            $badgeTxt = $isToggleable
                                ? ($isOn ? ($cls === 'archive_only' ? 'Enabled (Archive)' : 'Enabled') : ($cls === 'archive_only' ? 'Archive Only' : 'Disabled'))
                                : ($cls === 'protected' ? 'Protected' : 'Not Applicable');
                        ?>
                        <div class="mv-booking-card-wrapper dp-mob-row"
                            data-group="<?= e($grp) ?>"
                            data-cls="<?= e($cls) ?>"
                            data-key="<?= e($pk) ?>"
                            data-search="<?= e(strtolower($item['page_name'] . ' ' . $grp . ' ' . $item['path'])) ?>">
                            <div class="mv-booking-card">
                                <div class="flex items-center justify-between gap-3 w-full">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-1.5">
                                            <span class="font-mono text-[11px] font-bold text-slate-500"><?= $sr ?>.</span>
                                            <span class="mv-card-title truncate"><?= e($item['page_name']) ?></span>
                                            <button type="button" class="dp-info-btn shrink-0" data-info-title="<?= e($item['page_name']) ?>" data-info-body="<?= e($item['tooltip']) ?>" data-info-path="<?= e($item['path']) ?>" aria-label="Details">
                                                <i class="fas fa-circle-info"></i>
                                            </button>
                                        </div>
                                        <div class="mt-1 flex items-center flex-wrap gap-1.5">
                                            <span class="text-[11px] text-slate-500"><?= e($grp) ?></span>
                                            <span class="dp-pill <?= $badgeCls ?>" data-mob-pill-for="<?= e($item['id']) ?>"><?= e($badgeTxt) ?></span>
                                        </div>
                                    </div>
                                    <div class="shrink-0 flex items-center justify-end" style="min-width:54px;">
                                        <?php if ($isToggleable): ?>
                                            <label class="dp-switch" aria-label="Allow delete on <?= e($item['page_name']) ?>">
                                                <input type="checkbox"
                                                    class="dp-mob-toggle"
                                                    data-sync-key="<?= e($pk) ?>"
                                                    data-initial="<?= $isOn ? '1' : '0' ?>"
                                                    <?= $isOn ? 'checked' : '' ?> />
                                                <span class="dp-slider"></span>
                                            </label>
                                        <?php elseif ($cls === 'protected'): ?>
                                            <span class="text-xs font-bold text-amber-700"><i class="fas fa-lock"></i></span>
                                        <?php else: ?>
                                            <span class="text-xs text-slate-400">&mdash;</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Footer Bar (Instant auto-save; Disable All only) -->
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-4 sm:px-5 py-3">
                        <span class="text-xs text-slate-500">
                            <i class="fas fa-bolt text-emerald-600 mr-1"></i>Changes apply instantly when you toggle a switch.
                        </span>
                        <button type="submit" name="action" value="<?= $tab === 'main' ? 'disable_all_main' : 'disable_all_institute' ?>" class="min-h-9 rounded-xl border border-rose-200 bg-rose-50 px-4 text-xs font-semibold text-rose-700 hover:bg-rose-100 cursor-pointer" onclick="return confirm('Disable ALL eligible delete permissions for <?= $tab === 'main' ? 'Main Admin' : 'this institute' ?>?');">
                            <i class="fas fa-ban mr-1.5"></i> Disable All
                        </button>
                    </div>
                </section>
            </form>
        <?php endif; ?>

        <!-- Institute Selector / Overview Table (in Institute Admin tab) -->
        <?php if ($tab === 'institute'): ?>
            <div class="<?= $selectedCentre ? 'mt-5' : '' ?>">
                <form method="GET" action="delete-permissions.php" class="filter-bar-compact mb-3">
                    <input type="hidden" name="tab" value="institute" />
                    <div class="fbc-search">
                        <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
                        <input type="text" name="search" value="<?= e($instSearch) ?>" placeholder="Search institute name or center code…" autocomplete="off">
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm shrink-0">Find Institute</button>
                </form>

                <section class="table-card">
                    <?= renderListingSectionHeader('Authorized Institutes', $instTotal, 'instTotalPill') ?>
                    <?php if (empty($instRows)): ?>
                        <?= renderListingEmptyState('No Authorized Institutes Found', 'Try adjusting your institute search filter.', '', 'fas fa-building') ?>
                    <?php else: ?>
                        <div class="modern-table-container">
                            <table class="modern-table">
                                <thead>
                                    <tr>
                                        <th style="width:68px;">Sr. No.</th>
                                        <th>Institute Name</th>
                                        <th>Center Code</th>
                                        <th>Status</th>
                                        <th>Enabled</th>
                                        <th>Disabled</th>
                                        <th class="table-col-actions text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($instRows as $idx => $row):
                                        $cid   = (int)$row['id'];
                                        $pMap  = $allInstMap[(string)$cid] ?? [];
                                        $enCnt = 0;
                                        foreach (array_keys($instModules) as $mk) {
                                            if (!empty($pMap[$mk])) {
                                                $enCnt++;
                                            }
                                        }
                                        $disCnt = $instModCount - $enCnt;
                                        $isSel  = ($cid === $selectedInst);
                                    ?>
                                    <tr class="<?= $isSel ? 'bg-sky-50/50' : '' ?>">
                                        <td class="col-sr-no font-mono text-xs font-bold text-[#082038]"><?= (($instPage - 1) * $instLimit) + $idx + 1 ?></td>
                                        <td class="font-semibold text-[#0B1F3A]"><?= e((string)$row['centre_name']) ?></td>
                                        <td><code class="tbl-code-pill text-xs"><?= e((string)$row['centre_code']) ?></code></td>
                                        <td><span class="cust-toggle-pill <?= ($row['auth_status'] ?? '') === 'active' ? 'is-active' : 'is-inactive' ?>"><?= e(ucfirst((string)($row['auth_status'] ?? 'inactive'))) ?></span></td>
                                        <td class="font-bold text-emerald-700" data-inst-en="<?= $cid ?>"><?= $enCnt ?></td>
                                        <td class="font-semibold text-slate-600" data-inst-dis="<?= $cid ?>"><?= $disCnt ?></td>
                                        <td class="table-col-actions text-right">
                                            <a href="delete-permissions.php?tab=institute&amp;centre_id=<?= $cid ?>" class="btn btn-sm <?= $isSel ? 'btn-primary' : 'btn-outline' ?>">
                                                <i class="fas fa-sliders"></i><span><?= $isSel ? 'Selected' : 'Manage' ?></span>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="cards-grid">
                            <?php foreach ($instRows as $row):
                                $cid   = (int)$row['id'];
                                $pMap  = $allInstMap[(string)$cid] ?? [];
                                $enCnt = 0;
                                foreach (array_keys($instModules) as $mk) {
                                    if (!empty($pMap[$mk])) {
                                        $enCnt++;
                                    }
                                }
                                $disCnt = $instModCount - $enCnt;
                            ?>
                            <div class="mv-booking-card-wrapper">
                                <div class="mv-booking-card flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="mv-card-title truncate"><?= e((string)$row['centre_name']) ?></div>
                                        <div class="mv-card-sub font-mono"><?= e((string)$row['centre_code']) ?> &bull; <span class="text-emerald-700 font-bold" data-inst-mob-en="<?= $cid ?>"><?= $enCnt ?> ON</span> / <span data-inst-mob-dis="<?= $cid ?>"><?= $disCnt ?> OFF</span></div>
                                    </div>
                                    <a href="delete-permissions.php?tab=institute&amp;centre_id=<?= $cid ?>" class="btn btn-sm btn-outline shrink-0">Manage</a>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($instPages > 1): ?>
                            <div class="px-4 py-3 border-t border-slate-100">
                                <?= renderListingPagination('delete-permissions.php', ['tab' => 'institute', 'search' => $instSearch, 'centre_id' => $selectedInst], $instPage, $instPages, $instTotal, $instLimit, 'instPermPagination', 'institute(s)') ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            </div>
        <?php endif; ?>
    </div>

    <!-- Compact Info Details Modal -->
    <div id="dpInfoModal" class="hidden fixed inset-0 z-[1060] flex items-center justify-center p-4" style="background:rgba(11,31,58,0.5);">
        <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white shadow-xl overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                <h3 id="dpInfoTitle" class="text-sm font-extrabold text-[#0B1F3A] mb-0">Page Protection Details</h3>
                <button type="button" id="dpInfoClose" class="border-0 bg-transparent text-slate-400 hover:text-slate-700 cursor-pointer"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-5 space-y-2 text-xs text-slate-700">
                <p id="dpInfoBody" class="mb-0 leading-relaxed"></p>
                <div class="pt-2 text-[11px] font-mono text-slate-500">Path: <span id="dpInfoPath"></span></div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>

    <script>
    (function () {
        const DP_TAB       = <?= json_encode($tab) ?>;
        const DP_CENTRE_ID = <?= (int)($selectedCentre['id'] ?? 0) ?>;
        const DP_CSRF      = <?= json_encode(ensureCsrfToken()) ?>;

        const deskToggles = Array.from(document.querySelectorAll('.dp-toggle-input'));
        const mobToggles  = Array.from(document.querySelectorAll('.dp-mob-toggle'));

        function notify(ok, msg) {
            if (typeof adminShowToast === 'function') {
                adminShowToast(ok ? 'success' : 'error', msg);
            }
        }

        function updatePill(el, isOn, cls) {
            if (!el) return;
            if (isOn) {
                el.textContent = cls === 'archive_only' ? 'Enabled (Archive)' : 'Enabled';
                el.className = 'dp-pill dp-pill-enabled';
            } else {
                el.textContent = cls === 'archive_only' ? 'Archive Only' : 'Disabled';
                el.className = 'dp-pill ' + (cls === 'archive_only' ? 'dp-pill-archive' : 'dp-pill-disabled');
            }
        }

        function setKeyState(key, isOn, disableSwitch) {
            deskToggles.forEach((cb) => {
                if (cb.getAttribute('data-key') !== key) return;
                cb.checked = isOn;
                if (typeof disableSwitch === 'boolean') cb.disabled = disableSwitch;
                const rowId = cb.getAttribute('data-row-id');
                const cls   = cb.getAttribute('data-cls');
                updatePill(document.querySelector('[data-pill-for="' + rowId + '"]'), isOn, cls);
                updatePill(document.querySelector('[data-mob-pill-for="' + rowId + '"]'), isOn, cls);
                const row = cb.closest('.dp-row');
                if (row) row.setAttribute('data-status', isOn ? 'enabled' : (cls === 'archive_only' ? 'archive_only' : 'disabled'));
            });
            mobToggles.forEach((mt) => {
                if (mt.getAttribute('data-sync-key') !== key) return;
                mt.checked = isOn;
                if (typeof disableSwitch === 'boolean') mt.disabled = disableSwitch;
            });
        }

        function saveToggle(key, nextState, prevState) {
            setKeyState(key, nextState, true);

            const body = new URLSearchParams({
                action: 'toggle_permission',
                return_tab: DP_TAB,
                centre_id: String(DP_CENTRE_ID),
                key: key,
                enabled: nextState ? '1' : '0',
                csrf_token: DP_CSRF,
            });

            fetch('delete-permissions.php?tab=' + encodeURIComponent(DP_TAB) + (DP_CENTRE_ID > 0 ? '&centre_id=' + DP_CENTRE_ID : ''), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                body: body.toString(),
            })
                .then(async (r) => {
                    let data = null;
                    try { data = await r.json(); } catch {}
                    if (!r.ok || !data || !data.success) {
                        throw new Error((data && data.message) || 'Failed to update permission.');
                    }
                    setKeyState(key, Boolean(data.enabled), false);
                    const kEn  = document.querySelector('[data-kpi="enabled"]');
                    const kDis = document.querySelector('[data-kpi="disabled"]');
                    if (kEn && typeof data.enabled_count === 'number') kEn.textContent = String(data.enabled_count);
                    if (kDis && typeof data.disabled_count === 'number') kDis.textContent = String(data.disabled_count);
                    if (data.scope === 'institute' && data.centre_id) {
                        const tEn  = document.querySelector('[data-inst-en="' + data.centre_id + '"]');
                        const tDis = document.querySelector('[data-inst-dis="' + data.centre_id + '"]');
                        const mEn  = document.querySelector('[data-inst-mob-en="' + data.centre_id + '"]');
                        const mDis = document.querySelector('[data-inst-mob-dis="' + data.centre_id + '"]');
                        if (tEn)  tEn.textContent  = String(data.enabled_count);
                        if (tDis) tDis.textContent = String(data.disabled_count);
                        if (mEn)  mEn.textContent  = data.enabled_count + ' ON';
                        if (mDis) mDis.textContent = data.disabled_count + ' OFF';
                    }
                    applyFilters();
                    notify(true, data.message || 'Permission updated.');
                })
                .catch((err) => {
                    setKeyState(key, prevState, false);
                    applyFilters();
                    notify(false, err.message || 'Network error updating permission.');
                });
        }

        deskToggles.forEach((cb) => {
            cb.addEventListener('change', () => {
                const key = cb.getAttribute('data-key');
                saveToggle(key, cb.checked, !cb.checked);
            });
        });

        mobToggles.forEach((mt) => {
            mt.addEventListener('change', () => {
                const key = mt.getAttribute('data-sync-key');
                saveToggle(key, mt.checked, !mt.checked);
            });
        });

        // Client-side search & filters
        const qEl = document.getElementById('dpSearchInput');
        const gEl = document.getElementById('dpGroupFilter');
        const sEl = document.getElementById('dpStatusFilter');
        const cntEl = document.getElementById('dpVisibleCount');

        function applyFilters() {
            const q = (qEl?.value || '').trim().toLowerCase();
            const g = gEl?.value || '';
            const s = sEl?.value || '';
            let visible = 0;
            const groupCounts = {};

            document.querySelectorAll('.dp-row').forEach((row) => {
                const hay = row.getAttribute('data-search') || '';
                const rg  = row.getAttribute('data-group') || '';
                const rc  = row.getAttribute('data-cls') || '';
                const rs  = row.getAttribute('data-status') || '';
                let show = true;
                if (q && !hay.includes(q)) show = false;
                if (g && rg !== g) show = false;
                if (s) {
                    if (s === 'enabled' && rs !== 'enabled') show = false;
                    else if (s === 'disabled' && rs !== 'disabled' && !(rc === 'archive_only' && rs !== 'enabled')) show = false;
                    else if (s === 'archive_only' && rc !== 'archive_only') show = false;
                    else if (s === 'protected' && rc !== 'protected') show = false;
                    else if (s === 'not_applicable' && rc !== 'not_applicable') show = false;
                }
                row.style.display = show ? '' : 'none';
                if (show) {
                    visible++;
                    groupCounts[rg] = (groupCounts[rg] || 0) + 1;
                }
            });

            document.querySelectorAll('.dp-group-row').forEach((gr) => {
                const gn = gr.getAttribute('data-group-header') || '';
                gr.style.display = (groupCounts[gn] > 0) ? '' : 'none';
            });

            document.querySelectorAll('.dp-mob-row').forEach((card) => {
                const hay = card.getAttribute('data-search') || '';
                const rg  = card.getAttribute('data-group') || '';
                const rc  = card.getAttribute('data-cls') || '';
                const cb  = card.querySelector('.dp-mob-toggle');
                const isOn = cb ? cb.checked : false;
                let show = true;
                if (q && !hay.includes(q)) show = false;
                if (g && rg !== g) show = false;
                if (s) {
                    if (s === 'enabled' && !isOn) show = false;
                    else if (s === 'disabled' && (rc === 'protected' || rc === 'not_applicable' || isOn)) show = false;
                    else if (s === 'archive_only' && rc !== 'archive_only') show = false;
                    else if (s === 'protected' && rc !== 'protected') show = false;
                    else if (s === 'not_applicable' && rc !== 'not_applicable') show = false;
                }
                card.style.display = show ? '' : 'none';
            });

            if (cntEl) cntEl.textContent = visible + ' Page(s)';
        }

        qEl?.addEventListener('input', applyFilters);
        gEl?.addEventListener('change', applyFilters);
        sEl?.addEventListener('change', applyFilters);
        document.getElementById('dpResetFiltersBtn')?.addEventListener('click', () => {
            if (qEl) qEl.value = '';
            if (gEl) gEl.value = '';
            if (sEl) sEl.value = '';
            applyFilters();
        });

        // Info details modal
        const infoModal = document.getElementById('dpInfoModal');
        document.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-info-title]');
            if (btn) {
                document.getElementById('dpInfoTitle').textContent = btn.getAttribute('data-info-title') || '';
                document.getElementById('dpInfoBody').textContent = btn.getAttribute('data-info-body') || '';
                document.getElementById('dpInfoPath').textContent = btn.getAttribute('data-info-path') || '';
                infoModal.classList.remove('hidden');
            }
        });
        document.getElementById('dpInfoClose')?.addEventListener('click', () => infoModal.classList.add('hidden'));
        infoModal?.addEventListener('click', (e) => { if (e.target === infoModal) infoModal.classList.add('hidden'); });
    })();
    </script>
</body>
</html>
