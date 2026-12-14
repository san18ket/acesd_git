<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

$__currUriPath = strtolower((string)(parse_url($_SERVER['REQUEST_URI'] ?? ($_SERVER['SCRIPT_NAME'] ?? ''), PHP_URL_PATH) ?? ''));
$__currUriPath = str_replace('\\', '/', $__currUriPath);

$__isDashRoute = (str_ends_with($__currUriPath, '/admin/index.php') || str_ends_with($__currUriPath, '/admin/') || str_ends_with($__currUriPath, '/admin'));
$__isCourseRoute = (
    str_contains($__currUriPath, '/admin/courses/')
    || str_contains($__currUriPath, '/admin/categories/')
    || str_contains($__currUriPath, '/admin/course-content/')
);
$__isInqRoute = str_contains($__currUriPath, '/admin/students/inquiries.php');
$__isStudentRoute = (
    (str_contains($__currUriPath, '/admin/students/') && !$__isInqRoute)
    || str_contains($__currUriPath, '/admin/certificates/')
    || str_contains($__currUriPath, '/admin/student-accounts/')
    || str_contains($__currUriPath, '/admin/enrollments/')
    || str_contains($__currUriPath, '/admin/progress/')
);

$__pendingInqCount = 0;
if (function_exists('getPdo') && function_exists('userCanAccess') && userCanAccess('students_view')) {
    try {
        $__inqStmt = getPdo()->query("SELECT COUNT(*) FROM `student_inquiries` WHERE `status` = 'Pending'");
        $__pendingInqCount = $__inqStmt ? (int)$__inqStmt->fetchColumn() : 0;
    } catch (Throwable $e) {
        $__pendingInqCount = 0;
    }
}
$__pendingInqBadge = $__pendingInqCount > 99 ? '99+' : (string)$__pendingInqCount;

$__canCourses  = function_exists('userCanAccess') ? userCanAccess('courses_manage') : true;
$__canStudents = function_exists('userCanAccess') ? userCanAccess('students_view') : true;
?>
<!-- Curved-Notch Mobile App Bottom Navigation (< 992px, Tours & Travels Reference Architecture) -->
<nav class="bottom-nav notched-bottom-nav no-print" id="acesdBottomNav" aria-label="Mobile Admin Bottom Navigation">
    <div class="notched-nav-bg" aria-hidden="true">
        <svg viewBox="0 0 375 64" preserveAspectRatio="none">
            <path d="M 0,0 L 142,0 C 153,0 159,8 165,19 C 172,32 179,35 187.5,35 C 196,35 203,32 210,19 C 216,8 222,0 233,0 L 375,0 L 375,64 L 0,64 Z" fill="#ffffff" />
        </svg>
    </div>

    <button
        type="button"
        id="bottomNavFab"
        class="bottom-nav-fab-btn"
        aria-label="Open Navigation Menu"
        aria-expanded="false"
        aria-controls="sidebar"
        title="Menu"
    >
        <i class="fas fa-bars fab-icon-bars" aria-hidden="true"></i>
        <i class="fas fa-times fab-icon-close" aria-hidden="true"></i>
    </button>

    <div class="bottom-nav-inner">
        <a href="<?= e(adminUrl('index.php')) ?>" class="bottom-nav-item <?= $__isDashRoute ? 'active' : '' ?>" <?= $__isDashRoute ? 'aria-current="page"' : '' ?>>
            <i class="fas fa-home" aria-hidden="true"></i>
            <span>Home</span>
        </a>

        <?php if ($__canCourses): ?>
        <a href="<?= e(adminUrl('courses/index.php')) ?>" class="bottom-nav-item <?= $__isCourseRoute ? 'active' : '' ?>" <?= $__isCourseRoute ? 'aria-current="page"' : '' ?>>
            <i class="fas fa-book-open" aria-hidden="true"></i>
            <span>Courses</span>
        </a>
        <?php else: ?>
        <a href="<?= e(adminUrl('settings/index.php')) ?>" class="bottom-nav-item <?= str_contains($__currUriPath, '/admin/settings/') ? 'active' : '' ?>">
            <i class="fas fa-sliders-h" aria-hidden="true"></i>
            <span>Settings</span>
        </a>
        <?php endif; ?>

        <div class="bottom-nav-center-slot" aria-hidden="true"></div>

        <?php if ($__canStudents): ?>
        <a href="<?= e(adminUrl('students/index.php')) ?>" class="bottom-nav-item <?= $__isStudentRoute ? 'active' : '' ?>" <?= $__isStudentRoute ? 'aria-current="page"' : '' ?>>
            <i class="fas fa-user-graduate" aria-hidden="true"></i>
            <span>Students</span>
        </a>

        <a href="<?= e(adminUrl('students/inquiries.php')) ?>" class="bottom-nav-item <?= $__isInqRoute ? 'active' : '' ?>" <?= $__isInqRoute ? 'aria-current="page"' : '' ?>>
            <span class="notif-badge-target">
                <i class="fas fa-inbox" aria-hidden="true"></i>
                <?php if ($__pendingInqCount > 0): ?>
                    <span class="nav-badge-pill" id="mobileInqBadge" title="<?= (int)$__pendingInqCount ?> pending inquiries"><?= e($__pendingInqBadge) ?></span>
                <?php endif; ?>
            </span>
            <span>Inquiries</span>
        </a>
        <?php else: ?>
        <a href="<?= e(adminUrl('centres/index.php')) ?>" class="bottom-nav-item <?= str_contains($__currUriPath, '/admin/centres/') ? 'active' : '' ?>">
            <i class="fas fa-map-marked-alt" aria-hidden="true"></i>
            <span>Centres</span>
        </a>
        <a href="<?= e(adminUrl('reports/index.php')) ?>" class="bottom-nav-item <?= str_contains($__currUriPath, '/admin/reports/') ? 'active' : '' ?>">
            <i class="fas fa-chart-bar" aria-hidden="true"></i>
            <span>Reports</span>
        </a>
        <?php endif; ?>
    </div>
</nav>
