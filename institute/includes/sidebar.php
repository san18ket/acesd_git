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
            <div class="nav-label">Institute Workspace</div>

            <a href="<?= e(instituteUrl('index.php')) ?>" class="nav-item" id="instNavDashboard">
                <i class="fas fa-tachometer-alt"></i><span>Dashboard</span>
            </a>

            <div class="nav-item nav-item-has-sub" id="instStuToggle">
                <i class="fas fa-user-graduate"></i><span>Student Management</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="instStuSubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(instituteUrl('students/inquiries.php')) ?>" class="nav-sub-item" id="instNavInquiries"><span class="sub-icon sub-icon-1"><i class="fas fa-inbox"></i></span><span class="sub-label">Student Inquiries</span></a>
                    <a href="<?= e(instituteUrl('students/register.php')) ?>" class="nav-sub-item" id="instNavReg"><span class="sub-icon sub-icon-2"><i class="fas fa-user-plus"></i></span><span class="sub-label">Register Student</span></a>
                    <a href="<?= e(instituteUrl('students/bulk-register.php')) ?>" class="nav-sub-item" id="instNavBulk"><span class="sub-icon sub-icon-3"><i class="fas fa-file-csv"></i></span><span class="sub-label">Bulk Registration</span></a>
                    <a href="<?= e(instituteUrl('students/index.php')) ?>" class="nav-sub-item" id="instNavStuAll"><span class="sub-icon sub-icon-4"><i class="fas fa-users"></i></span><span class="sub-label">All Students</span></a>
                    <a href="<?= e(instituteUrl('students/index.php?status=active')) ?>" class="nav-sub-item" id="instNavStuActive"><span class="sub-icon sub-icon-1"><i class="fas fa-user-clock"></i></span><span class="sub-label">Active Students</span></a>
                    <a href="<?= e(instituteUrl('students/index.php?status=completed')) ?>" class="nav-sub-item" id="instNavStuComp"><span class="sub-icon sub-icon-2"><i class="fas fa-check-circle"></i></span><span class="sub-label">Completed Students</span></a>
                    <a href="<?= e(instituteUrl('students/rejected.php')) ?>" class="nav-sub-item" id="instNavStuRejected"><span class="sub-icon sub-icon-3"><i class="fas fa-user-times"></i></span><span class="sub-label">Rejected Students</span></a>
                </div>
            </div>

            <div class="nav-item nav-item-has-sub" id="instCourseToggle">
                <i class="fas fa-book-open"></i><span>Course Management</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="instCourseSubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(instituteUrl('courses/index.php')) ?>" class="nav-sub-item" id="instNavCourses"><span class="sub-icon sub-icon-1"><i class="fas fa-list"></i></span><span class="sub-label">Authorized Courses</span></a>
                    <a href="<?= e(instituteUrl('courses/enrollments.php')) ?>" class="nav-sub-item" id="instNavEnrollments"><span class="sub-icon sub-icon-2"><i class="fas fa-user-check"></i></span><span class="sub-label">Course Enrollments</span></a>
                    <a href="<?= e(instituteUrl('courses/completion.php')) ?>" class="nav-sub-item" id="instNavCompletion"><span class="sub-icon sub-icon-3"><i class="fas fa-flag-checkered"></i></span><span class="sub-label">Course Completion</span></a>
                </div>
            </div>

            <div class="nav-item nav-item-has-sub" id="instCertToggle">
                <i class="fas fa-award"></i><span>Certificate Management</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="instCertSubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(instituteUrl('certificates/request.php')) ?>" class="nav-sub-item" id="instNavCertReq"><span class="sub-icon sub-icon-1"><i class="fas fa-paper-plane"></i></span><span class="sub-label">Request Certificate</span></a>
                    <a href="<?= e(instituteUrl('certificates/requests.php')) ?>" class="nav-sub-item" id="instNavCertReqs"><span class="sub-icon sub-icon-2"><i class="fas fa-list-alt"></i></span><span class="sub-label">Certificate Requests</span></a>
                    <a href="<?= e(instituteUrl('certificates/requests.php?status=approved')) ?>" class="nav-sub-item" id="instNavCertAppr"><span class="sub-icon sub-icon-3"><i class="fas fa-check-double"></i></span><span class="sub-label">Approved Requests</span></a>
                    <a href="<?= e(instituteUrl('certificates/requests.php?status=issued')) ?>" class="nav-sub-item" id="instNavCertIss"><span class="sub-icon sub-icon-4"><i class="fas fa-award"></i></span><span class="sub-label">Issued Certificates</span></a>
                    <a href="<?= e(instituteUrl('certificates/requests.php?status=rejected_or_returned')) ?>" class="nav-sub-item" id="instNavCertRej"><span class="sub-icon sub-icon-1"><i class="fas fa-undo"></i></span><span class="sub-label">Rejected / Returned</span></a>
                </div>
            </div>

            <div class="nav-item nav-item-has-sub" id="instPayToggle">
                <i class="fas fa-file-invoice-dollar"></i><span>Payments</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="instPaySubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(instituteUrl('payments/index.php')) ?>" class="nav-sub-item" id="instNavPayOver"><span class="sub-icon sub-icon-1"><i class="fas fa-chart-pie"></i></span><span class="sub-label">Payment Overview</span></a>
                    <a href="<?= e(instituteUrl('payments/submit.php')) ?>" class="nav-sub-item" id="instNavPaySub"><span class="sub-icon sub-icon-2"><i class="fas fa-upload"></i></span><span class="sub-label">Submit Payment</span></a>
                    <a href="<?= e(instituteUrl('payments/index.php?view=history')) ?>" class="nav-sub-item" id="instNavPayHist"><span class="sub-icon sub-icon-3"><i class="fas fa-history"></i></span><span class="sub-label">Payment History</span></a>
                    <a href="<?= e(instituteUrl('payments/index.php?view=outstanding')) ?>" class="nav-sub-item" id="instNavPayOut"><span class="sub-icon sub-icon-4"><i class="fas fa-clock"></i></span><span class="sub-label">Outstanding Fees</span></a>
                    <a href="<?= e(instituteUrl('payments/index.php?view=receipts')) ?>" class="nav-sub-item" id="instNavPayRec"><span class="sub-icon sub-icon-1"><i class="fas fa-receipt"></i></span><span class="sub-label">Payment Receipts</span></a>
                </div>
            </div>

            <a href="<?= e(instituteUrl('reports/index.php')) ?>" class="nav-item" id="instNavReports">
                <i class="fas fa-chart-bar"></i><span>Reports</span>
            </a>

            <div class="nav-label mt-3">Account &amp; Authorization</div>
            <a href="<?= e(instituteUrl('profile/index.php')) ?>" class="nav-item" id="instNavProfile">
                <i class="fas fa-building"></i><span>Institute Profile</span>
            </a>
            <a href="<?= e(instituteUrl('profile/authorization-certificate.php')) ?>" class="nav-item" id="instNavAuthCert">
                <i class="fas fa-file-contract"></i><span>Authorization Certificate</span>
            </a>
            <a href="<?= e(instituteUrl('notifications.php')) ?>" class="nav-item" id="instNavNotifications">
                <i class="fas fa-bell"></i><span>Notifications</span>
            </a>
            <?php if (!defined('INSTITUTE_IS_DELEGATED') || !INSTITUTE_IS_DELEGATED): ?>
            <a href="<?= e(instituteUrl('change-password.php')) ?>" class="nav-item" id="instNavPwd">
                <i class="fas fa-key"></i><span>Change Password</span>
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
