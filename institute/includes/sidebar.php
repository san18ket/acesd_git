<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

if (!isset($__company)) {
    $__company = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
}
$__brandLogo = !empty($__company['logo']) ? resolveUploadUrl('company', (string)$__company['logo']) : '';
$__instCode  = (string)($__instCentre['centre_code'] ?? 'ATP');
$__instTitle = (string)($__instCentre['centre_name'] ?? 'Institute Portal');
?>
<div class="sidebar" id="sidebar">
    <!-- Fixed Logo Header (matches Admin Console design) -->
    <div class="sidebar-logo-fixed">
        <div class="logo-area">
            <div class="logo-inner-pad">
                <div class="logo-img-wrap">
                    <a href="<?= e(instituteUrl('index.php')) ?>" class="inline-flex items-center gap-3 text-white no-underline min-w-0 flex-1">
                        <?php if ($__brandLogo !== ''): ?>
                        <img src="<?= e($__brandLogo) ?>" alt="<?= e($__instTitle) ?> Logo" class="sidebar-logo-img">
                        <?php else: ?>
                        <span class="sidebar-logo-img inline-flex items-center justify-center bg-[#0284c7] text-white shrink-0" style="width:40px;height:40px;border-radius:10px;">
                            <i class="fas fa-building"></i>
                        </span>
                        <?php endif; ?>
                        <div class="logo-info">
                            <span class="logo-text"><?= e(mb_strimwidth($__instTitle, 0, 22, '...')) ?></span>
                            <div class="logo-sub-wrap">
                                <span class="logo-sub-dot"></span>
                                <p class="logo-sub">Institute Portal</p>
                            </div>
                        </div>
                    </a>
                    <button type="button" class="sidebar-close-btn" id="sidebarCloseBtn" aria-label="Close navigation menu">&times;</button>
                </div>
            </div>
            <div class="logo-badge">
                <span class="logo-badge-tag">Partner Console</span>
                <span class="logo-badge-pill"><?= e($__instCode) ?></span>
            </div>
        </div>
        <div class="sidebar-divider"></div>
    </div>

    <!-- Scrollable Nav Body -->
    <div class="sidebar-scroll-body">
        <div class="nav-section">
            <div class="nav-label">Institute Portal</div>

            <a href="<?= e(instituteUrl('index.php')) ?>" class="nav-item" id="instNavDashboard">
                <i class="fas fa-tachometer-alt"></i><span>Dashboard</span>
            </a>

            <a href="<?= e(instituteUrl('students/inquiries.php')) ?>" class="nav-item" id="instNavInquiries">
                <i class="fas fa-inbox"></i><span>Student Inquiries</span>
            </a>

            <a href="<?= e(instituteUrl('students/index.php')) ?>" class="nav-item" id="instNavStuActive">
                <i class="fas fa-user-clock"></i><span>Active Students</span>
            </a>

            <a href="<?= e(instituteUrl('students/completed.php')) ?>" class="nav-item" id="instNavStuCompleted">
                <i class="fas fa-clipboard-check"></i><span>Completed Students</span>
            </a>

            <a href="<?= e(instituteUrl('courses/index.php')) ?>" class="nav-item" id="instNavCourses">
                <i class="fas fa-book-open"></i><span>Authorized Courses</span>
            </a>

            <a href="<?= e(instituteUrl('certificates/requests.php')) ?>" class="nav-item" id="instNavCertReqs">
                <i class="fas fa-file-signature"></i><span>Certificate Requests</span>
            </a>

            <a href="<?= e(instituteUrl('certificates/requests.php?status=issued')) ?>" class="nav-item" id="instNavCertIss">
                <i class="fas fa-certificate"></i><span>Issued Certificates</span>
            </a>

            <a href="<?= e(instituteUrl('payments/index.php')) ?>" class="nav-item" id="instNavPayOver">
                <i class="fas fa-indian-rupee-sign"></i><span>Certificate Payments</span>
            </a>

            <a href="<?= e(instituteUrl('profile/index.php')) ?>" class="nav-item" id="instNavProfile">
                <i class="fas fa-building"></i><span>My Institute</span>
            </a>

            <div class="nav-label mt-3">Account</div>
            <a href="<?= e(instituteUrl('notifications.php')) ?>" class="nav-item" id="instNavNotifications">
                <i class="fas fa-bell"></i><span>Notifications</span>
            </a>
            <?php if (!defined('INSTITUTE_IS_DELEGATED') || !INSTITUTE_IS_DELEGATED): ?>
            <a href="<?= e(instituteUrl('change-password.php')) ?>" class="nav-item" id="instNavPwd">
                <i class="fas fa-user-cog"></i><span>My Account</span>
            </a>
            <a href="<?= e(instituteUrl('logout.php')) ?>" class="nav-item mt-2" style="color:#e11d48;">
                <i class="fas fa-sign-out-alt"></i><span>Logout</span>
            </a>
            <?php else: ?>
            <form method="POST" action="<?= e(instituteUrl('exit-admin-access.php')) ?>" class="mt-2">
                <?= instituteCsrfField() ?>
                <button type="submit" class="nav-item w-full text-left border-0 bg-transparent" style="color:#e11d48;">
                    <i class="fas fa-sign-out-alt"></i><span>Exit Admin View</span>
                </button>
            </form>
            <?php endif; ?>
        </div>
    </div><!-- /sidebar-scroll-body -->
</div>
