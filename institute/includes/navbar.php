<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

if (!isset($__company)) {
    $__company = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
}
$__navLogoUrl = !empty($__company['logo']) ? resolveUploadUrl('company', (string)$__company['logo']) : '';
$__instUnread = function_exists('getUnreadNotificationCount') ? getUnreadNotificationCount('institute', INSTITUTE_CENTRE_ID) : 0;
$__userLabel  = (string)($__instUser['full_name'] ?? 'Institute');
$__centreName = (string)($__instCentre['centre_name'] ?? 'Authorized Institute');
$__centreCode = (string)($__instCentre['centre_code'] ?? '');
$__csrfToken  = ensureCsrfToken();
?>
<header class="mv-dash-topbar no-print" id="mvDashTopbar">
    <a href="<?= e(instituteUrl('index.php')) ?>" class="mv-dash-logo">
        <?php if ($__navLogoUrl !== ''): ?>
            <img src="<?= e($__navLogoUrl) ?>" alt="Logo" class="mv-logo-bus-img" />
        <?php else: ?>
            <span class="mv-logo-icon-badge"><i class="fas fa-building"></i></span>
        <?php endif; ?>
        <div class="mv-logo-text">
            <span class="mv-brand-title"><?= e(mb_strimwidth($__centreName, 0, 18, '...')) ?></span>
            <span class="mv-brand-sub font-mono"><?= e($__centreCode) ?></span>
        </div>
    </a>
    <div class="mv-dash-top-actions">
        <button type="button"
                class="relative inline-flex items-center justify-center rounded-full bg-slate-100 text-[#082038] mr-1"
                style="width:36px;height:36px;"
                aria-label="Notifications"
                data-notification-bell="true"
                data-notification-api="<?= e(instituteUrl('notifications/api/api.php')) ?>"
                data-notification-csrf="<?= e($__csrfToken) ?>"
                data-notification-history-url="<?= e(instituteUrl('notifications/index.php')) ?>">
            <i class="fas fa-bell text-xs"></i>
            <span class="absolute -top-1 -right-1 inline-flex items-center justify-center rounded-full bg-rose-600 text-white text-[9px] font-bold px-1 min-w-[16px] h-[16px] <?= $__instUnread > 0 ? '' : 'hidden' ?>"><?= $__instUnread > 99 ? '99+' : $__instUnread ?></span>
        </button>
        <div class="mv-dash-dropdown mv-dash-profile-dropdown" id="mvProfileDropdown">
            <button type="button" id="mvProfileBtn" class="mv-dash-avatar-btn" aria-expanded="false">
                <span class="mv-dash-avatar-img"><?= e(strtoupper(mb_substr($__userLabel, 0, 1))) ?></span>
                <i class="fas fa-chevron-down mv-dropdown-chevron"></i>
            </button>
            <div class="mv-dash-menu mv-dash-profile-menu" id="mvProfileMenu">
                <div class="mv-profile-card-head">
                    <div class="mv-profile-head-meta">
                        <strong class="mv-profile-name"><?= e($__userLabel) ?></strong>
                        <span class="mv-profile-role-pill font-mono"><?= e($__centreCode) ?></span>
                    </div>
                </div>
                <div class="mv-menu-divider"></div>
                <a href="<?= e(instituteUrl('profile/index.php')) ?>" class="mv-menu-item"><span class="mv-menu-item-label">Institute Profile</span></a>
                <a href="<?= e(instituteUrl('profile/authorization-certificate.php')) ?>" class="mv-menu-item"><span class="mv-menu-item-label">Authorization Certificate</span></a>
                <?php if (!INSTITUTE_IS_DELEGATED): ?>
                <a href="<?= e(instituteUrl('change-password.php')) ?>" class="mv-menu-item"><span class="mv-menu-item-label">Change Password</span></a>
                <a href="<?= e(instituteUrl('logout.php')) ?>" class="mv-menu-item mv-logout-link"><span class="mv-menu-item-label is-danger-label">Logout</span></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>

<div class="luxury-navbar flex flex-wrap items-center justify-between no-print">
    <div class="flex items-center gap-2">
        <button class="sidebar-collapse-btn" id="sidebarCollapseBtn" type="button" aria-label="Collapse sidebar">
            <i class="fas fa-bars" style="color: #0284c7"></i>
        </button>
        <button class="menu-toggle" id="menuToggle" type="button" aria-label="Toggle menu">
            <i class="fas fa-bars" style="color: #0284c7"></i>
        </button>
        <div>
            <div class="font-bold text-sm text-[#082038]"><?= e($__centreName) ?></div>
            <div class="text-xs text-slate-500 font-mono">Centre Code: <?= e($__centreCode) ?></div>
        </div>
    </div>
    <div class="flex gap-3 items-center mt-2 sm:mt-0">
        <button type="button"
                class="relative inline-flex items-center justify-center rounded-full bg-slate-100 hover:bg-sky-50 text-[#082038] transition"
                style="width:40px;height:40px;"
                title="Notifications"
                aria-label="Notifications"
                data-notification-bell="true"
                data-notification-api="<?= e(instituteUrl('notifications/api/api.php')) ?>"
                data-notification-csrf="<?= e($__csrfToken) ?>"
                data-notification-history-url="<?= e(instituteUrl('notifications/index.php')) ?>">
            <i class="fas fa-bell text-sm"></i>
            <span class="absolute -top-1 -right-1 inline-flex items-center justify-center rounded-full bg-rose-600 text-white text-[10px] font-bold px-1.5 min-w-[18px] h-[18px] <?= $__instUnread > 0 ? '' : 'hidden' ?>"><?= $__instUnread > 99 ? '99+' : $__instUnread ?></span>
        </button>
        <div class="flex gap-3 items-center profile-dropdown-wrap" id="profileWrap">
            <div class="rounded-full flex items-center justify-center" style="width:40px;height:40px;background:linear-gradient(135deg,#002d54,#0284c7);cursor:pointer;">
                <i class="fas fa-building text-white text-sm"></i>
            </div>
            <div class="hidden md:block" style="cursor: pointer">
                <div class="font-bold text-sm text-[#082038]"><?= e($__userLabel) ?></div>
                <div class="text-xs text-slate-500"><?= INSTITUTE_IS_DELEGATED ? 'Delegated Admin View' : 'Authorized Partner' ?></div>
            </div>
            <div class="profile-dropdown" id="profileDropdown">
                <a href="<?= e(instituteUrl('profile/index.php')) ?>" class="pd-item" style="text-decoration:none;"><i class="fas fa-building"></i> Institute Profile</a>
                <a href="<?= e(instituteUrl('profile/authorization-certificate.php')) ?>" class="pd-item" style="text-decoration:none;"><i class="fas fa-certificate"></i> Auth Certificate</a>
                <?php if (!INSTITUTE_IS_DELEGATED): ?>
                <a href="<?= e(instituteUrl('change-password.php')) ?>" class="pd-item" style="text-decoration:none;"><i class="fas fa-key"></i> Change Password</a>
                <hr class="gradient-hr m-0" />
                <a href="<?= e(instituteUrl('logout.php')) ?>" class="pd-item" style="color: #e11d48; text-decoration:none;"><i class="fas fa-sign-out-alt"></i> Logout</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
