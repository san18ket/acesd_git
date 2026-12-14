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
            <div class="nav-label">Admin Core</div>

            <a href="<?= e(adminUrl('index.php')) ?>" class="nav-item" id="navDashboard">
                <i class="fas fa-tachometer-alt"></i><span>Dashboard</span>
            </a>

            <div class="nav-item nav-item-has-sub" id="frontendToggle">
                <i class="fas fa-layer-group"></i><span>Website Content</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="frontendSubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(adminUrl('frontend/company_details.php')) ?>" class="nav-sub-item" id="navCompany"><span class="sub-icon sub-icon-1"><i class="fas fa-building"></i></span><span class="sub-label">Website Information</span></a>
                    <a href="<?= e(adminUrl('frontend/hero_section.php')) ?>" class="nav-sub-item" id="navHero"><span class="sub-icon sub-icon-2"><i class="fas fa-wand-magic-sparkles"></i></span><span class="sub-label">Hero Section</span></a>
                    <a href="<?= e(adminUrl('newsletter/index.php')) ?>" class="nav-sub-item" id="navNewsletter"><span class="sub-icon sub-icon-3"><i class="fas fa-envelope-open-text"></i></span><span class="sub-label">Newsletter Subscribers</span></a>
                </div>
            </div>

            <div class="nav-item nav-item-has-sub" id="courseToggle">
                <i class="fas fa-chalkboard-user"></i><span>Courses Management</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="courseSubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(adminUrl('courses/add.php')) ?>" class="nav-sub-item" id="navAddCourse"><span class="sub-icon sub-icon-1"><i class="fas fa-plus"></i></span><span class="sub-label">Add Course</span></a>
                    <a href="<?= e(adminUrl('courses/index.php')) ?>" class="nav-sub-item" id="navCourses"><span class="sub-icon sub-icon-2"><i class="fas fa-list"></i></span><span class="sub-label">All Courses</span></a>
                    <a href="<?= e(adminUrl('courses/roadmap.php')) ?>" class="nav-sub-item" id="navCourseRoadmap"><span class="sub-icon sub-icon-3"><i class="fas fa-sitemap"></i></span><span class="sub-label">Roadmap Flowchart</span></a>
                    <a href="<?= e(adminUrl('categories/index.php')) ?>" class="nav-sub-item" id="navCategories"><span class="sub-icon sub-icon-4"><i class="fas fa-tags"></i></span><span class="sub-label">Categories</span></a>
                    <?php if (userCanAccess('lms_content_manage')): ?>
                    <a href="<?= e(adminUrl('course-content/index.php')) ?>" class="nav-sub-item" id="navLmsContent"><span class="sub-icon sub-icon-3"><i class="fas fa-layer-group"></i></span><span class="sub-label">Course Content (LMS)</span></a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="nav-item nav-item-has-sub" id="centreToggle">
                <i class="fas fa-map-marked-alt"></i><span>Centres Management</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="centreSubmenu">
                <div class="nav-submenu-inner">
                    <?php if (userCanAccess('institute_applications_manage')): ?>
                    <a href="<?= e(adminUrl('centres/applications.php')) ?>" class="nav-sub-item" id="navCentreApplications"><span class="sub-icon sub-icon-1"><i class="fas fa-file-signature"></i></span><span class="sub-label">Institute Applications</span></a>
                    <?php endif; ?>
                    <a href="<?= e(adminUrl('centres/index.php?type=authorised_centre')) ?>" class="nav-sub-item" id="navCentresAuth"><span class="sub-icon sub-icon-4"><i class="fas fa-building"></i></span><span class="sub-label">Authorised Centres</span></a>
                    <?php if (userCanAccess('institute_applications_manage')): ?>
                    <a href="<?= e(adminUrl('centres/accounts.php')) ?>" class="nav-sub-item" id="navInstituteAccounts"><span class="sub-icon sub-icon-2"><i class="fas fa-user-lock"></i></span><span class="sub-label">Institute Accounts</span></a>
                    <?php endif; ?>
                    <a href="<?= e(adminUrl('centres/add.php')) ?>" class="nav-sub-item" id="navAddCentre"><span class="sub-icon sub-icon-1"><i class="fas fa-plus-circle"></i></span><span class="sub-label">Add Office / Centre</span></a>
                    <a href="<?= e(adminUrl('centres/index.php')) ?>" class="nav-sub-item" id="navCentresAll"><span class="sub-icon sub-icon-2"><i class="fas fa-globe"></i></span><span class="sub-label">All Locations</span></a>
                    <a href="<?= e(adminUrl('centres/index.php?type=enrollment_office')) ?>" class="nav-sub-item" id="navCentresOffices"><span class="sub-icon sub-icon-3"><i class="fas fa-landmark"></i></span><span class="sub-label">Official Enrollment Offices</span></a>
                </div>
            </div>

            <div class="nav-item nav-item-has-sub" id="certMgmtToggle">
                <i class="fas fa-award"></i><span>Certificate Management</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="certMgmtSubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(adminUrl('certificates/requests.php')) ?>" class="nav-sub-item" id="navCertRequests"><span class="sub-icon sub-icon-1"><i class="fas fa-inbox"></i></span><span class="sub-label">Certificate Requests</span></a>
                    <a href="<?= e(adminUrl('certificates/requests.php?filter=payment_pending')) ?>" class="nav-sub-item" id="navCertPaymentPending"><span class="sub-icon sub-icon-2"><i class="fas fa-hourglass-half"></i></span><span class="sub-label">Payment Pending</span></a>
                    <a href="<?= e(adminUrl('certificates/requests.php?status=under_review')) ?>" class="nav-sub-item" id="navCertUnderReview"><span class="sub-icon sub-icon-3"><i class="fas fa-search"></i></span><span class="sub-label">Under Review</span></a>
                    <a href="<?= e(adminUrl('certificates/requests.php?status=approved')) ?>" class="nav-sub-item" id="navCertApproved"><span class="sub-icon sub-icon-4"><i class="fas fa-check-double"></i></span><span class="sub-label">Approved Requests</span></a>
                    <a href="<?= e(adminUrl('certificates/index.php')) ?>" class="nav-sub-item" id="navCertIssued"><span class="sub-icon sub-icon-1"><i class="fas fa-certificate"></i></span><span class="sub-label">Issued Certificates</span></a>
                    <a href="<?= e(adminUrl('certificates/requests.php?status=rejected')) ?>" class="nav-sub-item" id="navCertRejected"><span class="sub-icon sub-icon-2"><i class="fas fa-times-circle"></i></span><span class="sub-label">Rejected Requests</span></a>
                    <a href="<?= e(adminUrl('certificates/requests.php?status=correction_required')) ?>" class="nav-sub-item" id="navCertCorrection"><span class="sub-icon sub-icon-3"><i class="fas fa-edit"></i></span><span class="sub-label">Correction Required</span></a>
                    <a href="<?= e(adminUrl('certificates/fees.php')) ?>" class="nav-sub-item" id="navCertFees"><span class="sub-icon sub-icon-4"><i class="fas fa-rupee-sign"></i></span><span class="sub-label">Certification Fees</span></a>
                </div>
            </div>

            <?php if (userCanAccess('institute_payments_manage')): ?>
            <div class="nav-item nav-item-has-sub" id="instPayToggle">
                <i class="fas fa-file-invoice-dollar"></i><span>Institute Payments</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="instPaySubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(adminUrl('institute-payments/index.php')) ?>" class="nav-sub-item" id="navInstPayOverview"><span class="sub-icon sub-icon-1"><i class="fas fa-chart-pie"></i></span><span class="sub-label">Payment Overview</span></a>
                    <a href="<?= e(adminUrl('institute-payments/index.php?status=pending')) ?>" class="nav-sub-item" id="navInstPayPending"><span class="sub-icon sub-icon-2"><i class="fas fa-clock"></i></span><span class="sub-label">Pending Verification</span></a>
                    <a href="<?= e(adminUrl('institute-payments/index.php?status=verified')) ?>" class="nav-sub-item" id="navInstPayVerified"><span class="sub-icon sub-icon-3"><i class="fas fa-check-circle"></i></span><span class="sub-label">Verified Payments</span></a>
                    <a href="<?= e(adminUrl('institute-payments/index.php?status=rejected')) ?>" class="nav-sub-item" id="navInstPayRejected"><span class="sub-icon sub-icon-4"><i class="fas fa-ban"></i></span><span class="sub-label">Rejected Payments</span></a>
                    <a href="<?= e(adminUrl('institute-payments/index.php?view=outstanding')) ?>" class="nav-sub-item" id="navInstPayOutstanding"><span class="sub-icon sub-icon-1"><i class="fas fa-exclamation-triangle"></i></span><span class="sub-label">Outstanding Payments</span></a>
                    <a href="<?= e(adminUrl('institute-payments/index.php?view=receipts')) ?>" class="nav-sub-item" id="navInstPayReceipts"><span class="sub-icon sub-icon-2"><i class="fas fa-receipt"></i></span><span class="sub-label">Payment Receipts</span></a>
                    <a href="<?= e(adminUrl('institute-payments/index.php?view=history')) ?>" class="nav-sub-item" id="navInstPayHistory"><span class="sub-icon sub-icon-3"><i class="fas fa-history"></i></span><span class="sub-label">Institute Payment History</span></a>
                </div>
            </div>
            <?php endif; ?>

            <div class="nav-item nav-item-has-sub" id="studentToggle">
                <i class="fas fa-user-graduate"></i><span>Student Management</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="studentSubmenu">
                <div class="nav-submenu-inner">
                    <a href="<?= e(adminUrl('students/index.php')) ?>" class="nav-sub-item" id="navStudents"><span class="sub-icon sub-icon-1"><i class="fas fa-list"></i></span><span class="sub-label">All Students</span></a>
                    <a href="<?= e(adminUrl('students/add.php')) ?>" class="nav-sub-item" id="navAddStudent"><span class="sub-icon sub-icon-2"><i class="fas fa-user-plus"></i></span><span class="sub-label">Add Student</span></a>
                    <a href="<?= e(adminUrl('students/inquiries.php')) ?>" class="nav-sub-item" id="navInquiries"><span class="sub-icon sub-icon-3"><i class="fas fa-inbox"></i></span><span class="sub-label">Student Inquiries</span></a>
                    <a href="<?= e(adminUrl('students/rejected.php')) ?>" class="nav-sub-item" id="navRejectedStudents"><span class="sub-icon sub-icon-4"><i class="fas fa-user-times"></i></span><span class="sub-label">Rejected Students</span></a>
                    <a href="<?= e(adminUrl('certificates/index.php')) ?>" class="nav-sub-item" id="navCertifiedStudents"><span class="sub-icon sub-icon-4"><i class="fas fa-certificate"></i></span><span class="sub-label">Certified Students</span></a>
                    <?php if (userCanAccess('student_accounts_manage')): ?>
                    <a href="<?= e(adminUrl('student-accounts/index.php')) ?>" class="nav-sub-item" id="navStudentAccounts"><span class="sub-icon sub-icon-1"><i class="fas fa-user-shield"></i></span><span class="sub-label">Student Accounts</span></a>
                    <?php endif; ?>
                    <?php if (userCanAccess('enrollments_manage')): ?>
                    <a href="<?= e(adminUrl('enrollments/index.php')) ?>" class="nav-sub-item" id="navEnrollments"><span class="sub-icon sub-icon-2"><i class="fas fa-user-check"></i></span><span class="sub-label">Enrollments</span></a>
                    <?php endif; ?>
                    <?php if (userCanAccess('progress_manage')): ?>
                    <a href="<?= e(adminUrl('progress/index.php')) ?>" class="nav-sub-item" id="navProgress"><span class="sub-icon sub-icon-3"><i class="fas fa-tasks"></i></span><span class="sub-label">Learning Progress</span></a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (userCanAccess('orders_view') || userCanAccess('reports_view') || userCanAccess('settings_manage') || userCanAccess('logs_view')): ?>
            <div class="nav-label mt-3">Commerce, Reports &amp; System</div>
            <?php endif; ?>

            <?php if (userCanAccess('orders_view') || userCanAccess('sandbox_test')): ?>
            <div class="nav-item nav-item-has-sub" id="commerceToggle">
                <i class="fas fa-receipt"></i><span>Orders &amp; Payments</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="commerceSubmenu">
                <div class="nav-submenu-inner">
                    <?php if (userCanAccess('orders_view')): ?>
                    <a href="<?= e(adminUrl('orders/index.php')) ?>" class="nav-sub-item" id="navOrders"><span class="sub-icon sub-icon-1"><i class="fas fa-shopping-bag"></i></span><span class="sub-label">Orders</span></a>
                    <a href="<?= e(adminUrl('payments/index.php')) ?>" class="nav-sub-item" id="navPayments"><span class="sub-icon sub-icon-2"><i class="fas fa-credit-card"></i></span><span class="sub-label">Transactions</span></a>
                    <?php endif; ?>
                    <?php if (userCanAccess('sandbox_test')): ?>
                    <a href="<?= e(adminUrl('payments/sandbox.php')) ?>" class="nav-sub-item" id="navSandbox"><span class="sub-icon sub-icon-3"><i class="fas fa-flask"></i></span><span class="sub-label">Sandbox Tester</span></a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (userCanAccess('reports_view')): ?>
            <a href="<?= e(adminUrl('reports/index.php')) ?>" class="nav-item" id="navReports">
                <i class="fas fa-chart-bar"></i><span>Reports &amp; Exports</span>
            </a>
            <?php endif; ?>

            <a href="<?= e(adminUrl('notifications/index.php')) ?>" class="nav-item" id="navNotifications">
                <i class="fas fa-bell"></i><span>Notifications</span>
            </a>

            <?php if (userCanAccess('settings_manage') || userCanAccess('logs_view')): ?>
            <div class="nav-item nav-item-has-sub" id="settingsToggle">
                <i class="fas fa-sliders-h"></i><span>System &amp; Audit</span>
                <i class="fas fa-chevron-down nav-arrow"></i>
            </div>
            <div class="nav-submenu" id="settingsSubmenu">
                <div class="nav-submenu-inner">
                    <?php if (userCanAccess('settings_manage')): ?>
                    <a href="<?= e(adminUrl('settings/index.php')) ?>" class="nav-sub-item" id="navSettings"><span class="sub-icon sub-icon-1"><i class="fas fa-cogs"></i></span><span class="sub-label">Runtime Settings</span></a>
                    <?php endif; ?>
                    <?php if (userCanAccess('logs_view')): ?>
                    <a href="<?= e(adminUrl('settings/activity_logs.php')) ?>" class="nav-sub-item" id="navActivityLogs"><span class="sub-icon sub-icon-2"><i class="fas fa-history"></i></span><span class="sub-label">Activity Logs</span></a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <a href="<?= e(adminUrl('logout.php')) ?>" class="nav-item mt-2" id="navLogout" style="color: #e11d48;">
                <i class="fas fa-sign-out-alt"></i><span>Logout</span>
            </a>
        </div>
    </div><!-- /sidebar-scroll-body -->
</div>
