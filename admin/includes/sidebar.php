<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

if (!isset($__company)) {
    $__company = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
}
$__logoUrl  = !empty($__company['logo']) ? resolveUploadUrl('company', (string)$__company['logo']) : '';
$__compName = !empty($__company['name']) ? e($__company['name']) : 'Admin Portal';
$__logoSrc  = $__logoUrl;
?>
<div class="sidebar" id="sidebar">
    <!-- Fixed Logo Header -->
    <div class="sidebar-logo-fixed">
        <div class="logo-area">
            <div class="logo-inner-pad">
                <div class="logo-img-wrap">
                    <?php if ($__logoSrc !== ''): ?>
                    <img src="<?= e($__logoSrc) ?>" alt="<?= $__compName ?> Logo" class="sidebar-logo-img">
                    <?php else: ?>
                    <span class="sidebar-logo-img inline-flex items-center justify-center bg-[#0284c7] text-white shrink-0" style="width:40px;height:40px;border-radius:10px;">
                        <i class="fas fa-graduation-cap"></i>
                    </span>
                    <?php endif; ?>
                    <div class="logo-info">
                        <span class="logo-text"><?= $__compName ?></span>
                        <div class="logo-sub-wrap">
                            <span class="logo-sub-dot"></span>
                            <p class="logo-sub">Admin Portal</p>
                        </div>
                    </div>
                    <button type="button" class="sidebar-close-btn" id="sidebarCloseBtn" aria-label="Close navigation menu">&times;</button>
                </div>
            </div>
            <div class="logo-badge">
                <span class="logo-badge-tag">Admin Console</span>
                <span class="logo-badge-pill">v<?= e(APP_VERSION) ?></span>
            </div>
        </div>
        <div class="sidebar-divider"></div>
    </div>

    <!-- Scrollable Nav Body -->
    <div class="sidebar-scroll-body">
        <div class="nav-section">
            <div class="nav-label">Certification System</div>

            <a href="<?= e(adminUrl('index.php')) ?>" class="nav-item" id="navDashboard">
                <i class="fas fa-tachometer-alt"></i><span>Dashboard</span>
            </a>

            <div class="nav-item nav-item-has-sub" id="centreToggle">
                <i class="fas fa-building"></i><span>Institutes</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="centreSubmenu">
                <div class="nav-submenu-inner">
                    <?php if (userCanAccess('institute_applications_manage')): ?>
                    <a href="<?= e(adminUrl('centres/applications.php')) ?>" class="nav-sub-item" id="navCentreApplications"><span class="sub-icon sub-icon-1"><i class="fas fa-file-signature"></i></span><span class="sub-label">Applications</span></a>
                    <?php endif; ?>
                    <a href="<?= e(adminUrl('centres/index.php?type=authorised_centre')) ?>" class="nav-sub-item" id="navCentresAuth"><span class="sub-icon sub-icon-4"><i class="fas fa-building"></i></span><span class="sub-label">Authorized Institutes</span></a>
                </div>
            </div>

            <div class="nav-item nav-item-has-sub" id="studentToggle">
                <i class="fas fa-user-graduate"></i><span>Students</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="studentSubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(adminUrl('students/inquiries.php')) ?>" class="nav-sub-item" id="navInquiries"><span class="sub-icon sub-icon-3"><i class="fas fa-inbox"></i></span><span class="sub-label">Inquiries</span></a>
                    <a href="<?= e(adminUrl('students/index.php')) ?>" class="nav-sub-item" id="navStudents"><span class="sub-icon sub-icon-1"><i class="fas fa-users"></i></span><span class="sub-label">All Students</span></a>
                </div>
            </div>

            <div class="nav-item nav-item-has-sub" id="courseToggle">
                <i class="fas fa-book-open"></i><span>Courses</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="courseSubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(adminUrl('courses/index.php')) ?>" class="nav-sub-item" id="navCourses"><span class="sub-icon sub-icon-2"><i class="fas fa-list"></i></span><span class="sub-label">Courses</span></a>
                    <a href="<?= e(adminUrl('categories/index.php')) ?>" class="nav-sub-item" id="navCategories"><span class="sub-icon sub-icon-4"><i class="fas fa-tags"></i></span><span class="sub-label">Categories</span></a>
                </div>
            </div>

            <div class="nav-item nav-item-has-sub" id="certMgmtToggle">
                <i class="fas fa-award"></i><span>Certificates</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="certMgmtSubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(adminUrl('certificates/requests.php')) ?>" class="nav-sub-item" id="navCertRequests"><span class="sub-icon sub-icon-1"><i class="fas fa-inbox"></i></span><span class="sub-label">Certificate Requests</span></a>
                    <a href="<?= e(adminUrl('certificates/index.php')) ?>" class="nav-sub-item" id="navCertIssued"><span class="sub-icon sub-icon-4"><i class="fas fa-certificate"></i></span><span class="sub-label">Issued Certificates</span></a>
                    <?php if (userCanAccess('certificate_manage')): ?>
                    <a href="<?= e(adminUrl('certificates/template.php')) ?>" class="nav-sub-item" id="navCertTemplate"><span class="sub-icon sub-icon-2"><i class="fas fa-palette"></i></span><span class="sub-label">Certificate Template</span></a>
                    <a href="<?= e(adminUrl('certificates/number-settings.php')) ?>" class="nav-sub-item" id="navCertNumberSettings"><span class="sub-icon sub-icon-3"><i class="fas fa-hashtag"></i></span><span class="sub-label">Number Settings</span></a>
                    <a href="<?= e(adminUrl('certificates/signature.php')) ?>" class="nav-sub-item" id="navCertSignature"><span class="sub-icon sub-icon-1"><i class="fas fa-signature"></i></span><span class="sub-label">Director Signature</span></a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="nav-item nav-item-has-sub" id="financeToggle">
                <i class="fas fa-indian-rupee-sign"></i><span>Finance</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="financeSubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(adminUrl('certificates/fees.php')) ?>" class="nav-sub-item" id="navCertFees"><span class="sub-icon sub-icon-1"><i class="fas fa-rupee-sign"></i></span><span class="sub-label">Certification Charge</span></a>
                    <?php if (userCanAccess('institute_payments_manage')): ?>
                    <a href="<?= e(adminUrl('institute-payments/index.php')) ?>" class="nav-sub-item" id="navInstPayOverview"><span class="sub-icon sub-icon-2"><i class="fas fa-file-invoice-dollar"></i></span><span class="sub-label">Certificate Payments</span></a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="nav-item nav-item-has-sub" id="frontendToggle">
                <i class="fas fa-globe"></i><span>Website Management</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="frontendSubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(adminUrl('frontend/company_details.php')) ?>" class="nav-sub-item" id="navCompany"><span class="sub-icon sub-icon-1"><i class="fas fa-building"></i></span><span class="sub-label">Website Information</span></a>
                    <a href="<?= e(adminUrl('frontend/hero_section.php')) ?>" class="nav-sub-item" id="navHero"><span class="sub-icon sub-icon-2"><i class="fas fa-wand-magic-sparkles"></i></span><span class="sub-label">Hero Section</span></a>
                    <a href="<?= e(adminUrl('newsletter/index.php')) ?>" class="nav-sub-item" id="navNewsletter"><span class="sub-icon sub-icon-3"><i class="fas fa-envelope-open-text"></i></span><span class="sub-label">Newsletter Subscribers</span></a>
                </div>
            </div>

            <?php if (userCanAccess('reports_view')): ?>
            <a href="<?= e(adminUrl('reports/index.php')) ?>" class="nav-item" id="navReports">
                <i class="fas fa-chart-bar"></i><span>Reports</span>
            </a>
            <?php endif; ?>

            <?php if (userCanAccess('settings_manage') || userCanAccess('logs_view')): ?>
            <div class="nav-item nav-item-has-sub" id="settingsToggle">
                <i class="fas fa-sliders-h"></i><span>Settings</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="settingsSubmenu">
                <div class="nav-submenu-inner">
                    <?php if (userCanAccess('settings_manage')): ?>
                    <a href="<?= e(adminUrl('settings/index.php')) ?>" class="nav-sub-item" id="navSettings"><span class="sub-icon sub-icon-1"><i class="fas fa-cogs"></i></span><span class="sub-label">Runtime Settings</span></a>
                    <?php endif; ?>
                    <?php if (userCanAccess('users_manage')): ?>
                    <a href="<?= e(adminUrl('settings/account-management.php')) ?>" class="nav-sub-item" id="navAccountMgmt"><span class="sub-icon sub-icon-4"><i class="fas fa-user-shield"></i></span><span class="sub-label">Account Management</span></a>
                    <?php endif; ?>
                    <?php if (userCanAccess('settings_manage')): ?>
                    <a href="<?= e(adminUrl('settings/delete-permissions.php')) ?>" class="nav-sub-item" id="navDeletePerms"><span class="sub-icon sub-icon-1"><i class="fas fa-shield-halved"></i></span><span class="sub-label">Delete Permissions</span></a>
                    <?php endif; ?>
                    <?php if (userCanAccess('logs_view')): ?>
                    <a href="<?= e(adminUrl('settings/activity_logs.php')) ?>" class="nav-sub-item" id="navActivityLogs"><span class="sub-icon sub-icon-2"><i class="fas fa-history"></i></span><span class="sub-label">Activity Logs</span></a>
                    <?php endif; ?>
                    <a href="<?= e(adminUrl('notifications/index.php')) ?>" class="nav-sub-item" id="navNotifications"><span class="sub-icon sub-icon-3"><i class="fas fa-bell"></i></span><span class="sub-label">Notifications</span></a>
                </div>
            </div>
            <?php endif; ?>

            <a href="<?= e(adminUrl('logout.php')) ?>" class="nav-item mt-2" id="navLogout" style="color: #e11d48;">
                <i class="fas fa-sign-out-alt"></i><span>Logout</span>
            </a>
        </div>
    </div><!-- /sidebar-scroll-body -->
</div>
