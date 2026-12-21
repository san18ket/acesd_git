<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

$cur = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
$dir = basename(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '')));

$isHome     = ($dir === 'institute' && $cur === 'index.php');
$isStudents = ($dir === 'students');
$isCerts    = ($dir === 'certificates');
$isPayments = ($dir === 'payments');
?>
<!-- Curved-Notch Mobile App Bottom Navigation (< 992px, matches Main Admin architecture) -->
<nav class="bottom-nav notched-bottom-nav no-print" id="instBottomNav" aria-label="Institute Mobile Navigation">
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
        <a href="<?= e(instituteUrl('index.php')) ?>" class="bottom-nav-item <?= $isHome ? 'active' : '' ?>" <?= $isHome ? 'aria-current="page"' : '' ?>>
            <i class="fas fa-home" aria-hidden="true"></i>
            <span>Home</span>
        </a>

        <a href="<?= e(instituteUrl('students/index.php')) ?>" class="bottom-nav-item <?= $isStudents ? 'active' : '' ?>" <?= $isStudents ? 'aria-current="page"' : '' ?>>
            <i class="fas fa-user-graduate" aria-hidden="true"></i>
            <span>Students</span>
        </a>

        <div class="bottom-nav-center-slot" aria-hidden="true"></div>

        <a href="<?= e(instituteUrl('certificates/requests.php')) ?>" class="bottom-nav-item <?= $isCerts ? 'active' : '' ?>" <?= $isCerts ? 'aria-current="page"' : '' ?>>
            <i class="fas fa-certificate" aria-hidden="true"></i>
            <span>Certificates</span>
        </a>

        <a href="<?= e(instituteUrl('payments/index.php')) ?>" class="bottom-nav-item <?= $isPayments ? 'active' : '' ?>" <?= $isPayments ? 'aria-current="page"' : '' ?>>
            <i class="fas fa-indian-rupee-sign" aria-hidden="true"></i>
            <span>Payments</span>
        </a>
    </div>
</nav>
