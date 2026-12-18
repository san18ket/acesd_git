<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

if (!isset($__company)) {
    $__company = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
}
$__mvLogoUrl = !empty($__company['logo']) ? resolveUploadUrl('company', (string)$__company['logo']) : '';
$__mvOrgName = !empty($__company['name']) ? trim((string)$__company['name']) : 'ACESD';
$__mvShort   = mb_strlen($__mvOrgName) > 22 ? 'ACESD' : $__mvOrgName;
$__mvAdminName  = trim((string)($_SESSION['admin_name'] ?? 'Admin'));
$__mvAdminRole  = ucfirst(str_replace('_', ' ', (string)($_SESSION['admin_role'] ?? 'admin')));
$__mvAdminEmail = trim((string)($_SESSION['admin_email'] ?? ''));
$__mvInitial    = strtoupper(mb_substr($__mvAdminName !== '' ? $__mvAdminName : 'A', 0, 1));
?>
<!-- Mobile App Top Navbar (< 992px, Tours & Travels Reference Architecture) -->
<header class="mv-dash-topbar no-print" id="mvDashTopbar">
    <a href="<?= e(adminUrl('index.php')) ?>" class="mv-dash-logo" title="<?= e($__mvOrgName) ?> — Admin Console">
        <?php if ($__mvLogoUrl !== ''): ?>
            <img src="<?= e($__mvLogoUrl) ?>" alt="<?= e($__mvOrgName) ?> Logo" class="mv-logo-bus-img" />
        <?php else: ?>
            <span class="mv-logo-icon-badge" aria-hidden="true">
                <i class="fas fa-graduation-cap"></i>
            </span>
        <?php endif; ?>
        <div class="mv-logo-text">
            <span class="mv-brand-title"><?= e($__mvShort) ?></span>
            <span class="mv-brand-sub">Admin Console</span>
        </div>
    </a>

    <?php $__mvUnread = function_exists('getUnreadNotificationCount') ? getUnreadNotificationCount('admin', 0) : 0; ?>
    <?php $__mvCsrf = ensureCsrfToken(); ?>
    <div class="mv-dash-top-actions">
        <button type="button"
                class="relative inline-flex items-center justify-center rounded-full bg-slate-100 text-[#082038] mr-1"
                style="width:36px;height:36px;"
                aria-label="Notifications"
                data-notification-bell="true"
                data-notification-api="<?= e(adminUrl('notifications/api/api.php')) ?>"
                data-notification-csrf="<?= e($__mvCsrf) ?>"
                data-notification-history-url="<?= e(adminUrl('notifications/index.php')) ?>">
            <i class="fas fa-bell text-xs"></i>
            <?php if ($__mvUnread > 0): ?>
            <span class="absolute -top-1 -right-1 inline-flex items-center justify-center rounded-full bg-rose-600 text-white text-[9px] font-bold px-1 min-w-[16px] h-[16px]"><?= $__mvUnread > 99 ? '99+' : $__mvUnread ?></span>
            <?php endif; ?>
        </button>
        <div class="mv-dash-dropdown mv-dash-profile-dropdown" id="mvProfileDropdown">
            <button
                type="button"
                id="mvProfileBtn"
                class="mv-dash-avatar-btn"
                aria-label="Account menu"
                aria-expanded="false"
                aria-controls="mvProfileMenu"
                title="<?= e($__mvAdminName) ?>"
            >
                <span class="mv-dash-avatar-img"><?= e($__mvInitial) ?></span>
                <i class="fas fa-chevron-down mv-dropdown-chevron" aria-hidden="true"></i>
            </button>

            <div class="mv-dash-menu mv-dash-profile-menu" id="mvProfileMenu" role="menu">
                <div class="mv-profile-card-head">
                    <div class="mv-profile-head-avatar"><?= e($__mvInitial) ?></div>
                    <div class="mv-profile-head-meta">
                        <strong class="mv-profile-name"><?= e($__mvAdminName) ?></strong>
                        <span class="mv-profile-role-pill"><?= e($__mvAdminRole) ?></span>
                        <?php if ($__mvAdminEmail !== ''): ?>
                            <span class="mv-profile-email"><?= e($__mvAdminEmail) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="mv-menu-divider"></div>
                <a href="<?= e(adminUrl('index.php')) ?>" class="mv-menu-item" role="menuitem">
                    <span class="mv-menu-item-icon is-sky"><i class="fas fa-tachometer-alt"></i></span>
                    <span class="mv-menu-item-label">Dashboard</span>
                    <i class="fas fa-chevron-right mv-menu-item-arrow" aria-hidden="true"></i>
                </a>
                <?php if (function_exists('userCanAccess') && userCanAccess('settings_manage')): ?>
                <a href="<?= e(adminUrl('settings/index.php')) ?>" class="mv-menu-item" role="menuitem">
                    <span class="mv-menu-item-icon is-navy"><i class="fas fa-sliders-h"></i></span>
                    <span class="mv-menu-item-label">Runtime Settings</span>
                    <i class="fas fa-chevron-right mv-menu-item-arrow" aria-hidden="true"></i>
                </a>
                <?php endif; ?>
                <a href="<?= e(appUrl('')) ?>" target="_blank" rel="noopener" class="mv-menu-item" role="menuitem">
                    <span class="mv-menu-item-icon is-emerald"><i class="fas fa-globe"></i></span>
                    <span class="mv-menu-item-label">View Public Portal</span>
                    <i class="fas fa-arrow-up-right-from-square mv-menu-item-arrow" aria-hidden="true"></i>
                </a>
                <div class="mv-menu-divider"></div>
                <a href="<?= e(adminUrl('logout.php')) ?>" class="mv-menu-item mv-logout-link" role="menuitem">
                    <span class="mv-menu-item-icon is-danger"><i class="fas fa-sign-out-alt"></i></span>
                    <span class="mv-menu-item-label is-danger-label">Logout</span>
                </a>
            </div>
        </div>
    </div>
</header>
