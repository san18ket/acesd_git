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
$__navName    = !empty($__company['name']) ? e($__company['name']) : 'Admin Portal';
$__navLogoSrc = $__navLogoUrl;
$__adminUnread = function_exists('getUnreadNotificationCount') ? getUnreadNotificationCount('admin', 0) : 0;
$__csrfToken   = ensureCsrfToken();
include __DIR__ . '/mobile_topbar.php';
?>
<div class="luxury-navbar flex flex-wrap items-center justify-between">
    <div class="flex items-center gap-2">
        <button class="sidebar-collapse-btn" id="sidebarCollapseBtn" type="button" aria-label="Collapse sidebar">
            <i class="fas fa-bars" style="color: #0284c7"></i>
        </button>
        <button class="menu-toggle" id="menuToggle" type="button" aria-label="Toggle menu">
            <i class="fas fa-bars" style="color: #0284c7"></i>
        </button>
        <?php if ($__navLogoSrc !== ''): ?>
        <img src="<?= e($__navLogoSrc) ?>" alt="logo" class="navbar-logo-img" style="width:32px;height:32px;border-radius:8px;object-fit:cover;">
        <?php else: ?>
        <span class="navbar-logo-img inline-flex items-center justify-center bg-[#0284c7] text-white" style="width:32px;height:32px;border-radius:8px;font-size:0.85rem;">
            <i class="fas fa-graduation-cap"></i>
        </span>
        <?php endif; ?>
        <h5 class="mb-0 navbar-company-name hidden" style="font-weight: 700">
            <span class="gradient-text"><?= $__navName ?></span>
        </h5>
    </div>
    <div class="flex gap-3 items-center mt-2 sm:mt-0">
        <button type="button"
                class="relative inline-flex items-center justify-center rounded-full bg-slate-100 hover:bg-sky-50 text-[#082038] transition"
                style="width:40px;height:40px;"
                title="Notifications"
                aria-label="Notifications"
                data-notification-bell="true"
                data-notification-api="<?= e(adminUrl('notifications/api/api.php')) ?>"
                data-notification-csrf="<?= e($__csrfToken) ?>"
                data-notification-history-url="<?= e(adminUrl('notifications/index.php')) ?>">
            <i class="fas fa-bell text-sm"></i>
            <span class="absolute -top-1 -right-1 inline-flex items-center justify-center rounded-full bg-rose-600 text-white text-[10px] font-bold px-1.5 min-w-[18px] h-[18px] <?= $__adminUnread > 0 ? '' : 'hidden' ?>"><?= $__adminUnread > 99 ? '99+' : $__adminUnread ?></span>
        </button>
        <div class="flex gap-3 items-center profile-dropdown-wrap" id="profileWrap">
        <div class="rounded-full flex items-center justify-center"
            style="width:44px;height:44px;background:linear-gradient(135deg,#002d54,#0284c7);border:2px solid rgba(255,255,255,0.5);box-shadow:0 4px 12px rgba(0,45,84,0.25);cursor:pointer;">
            <i class="fas fa-user-astronaut text-white"></i>
        </div>
        <div class="hidden md:block" style="cursor: pointer">
            <div class="font-bold text-sm text-[#082038]"><?= e($_SESSION['admin_name'] ?? 'Admin') ?></div>
            <div class="text-xs text-slate-500"><?= e($_SESSION['admin_role'] ?? 'admin') ?></div>
        </div>
        <div class="profile-dropdown" id="profileDropdown">
            <div class="pd-header">
                <div class="font-bold text-sm text-[#082038]"><?= e($_SESSION['admin_name'] ?? 'Admin') ?></div>
                <div class="text-xs text-slate-500"><?= e($_SESSION['admin_email'] ?? '') ?></div>
            </div>
            <a href="<?= e(adminUrl('change-password.php')) ?>" class="pd-item" style="text-decoration:none;">
                <i class="fas fa-key"></i> My Password
            </a>
            <a href="<?= e(appUrl('')) ?>" target="_blank" rel="noopener" class="pd-item" style="text-decoration:none;">
                <i class="fas fa-globe"></i> View Public Portal
            </a>
            <hr class="gradient-hr m-0" />
            <a href="<?= e(adminUrl('logout.php')) ?>" class="pd-item" style="color: #e11d48; text-decoration:none;">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
        </div>
    </div>
</div>
