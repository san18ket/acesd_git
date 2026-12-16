<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}
$cur = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
$dir = basename(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '')));
?>
<nav class="mv-bottom-nav no-print" aria-label="Institute Mobile Navigation">
    <a href="<?= e(instituteUrl('index.php')) ?>" class="mv-bn-item <?= $dir === 'institute' && $cur === 'index.php' ? 'active' : '' ?>">
        <i class="fas fa-home"></i><span>Home</span>
    </a>
    <a href="<?= e(instituteUrl('students/index.php')) ?>" class="mv-bn-item <?= $dir === 'students' && $cur === 'index.php' ? 'active' : '' ?>">
        <i class="fas fa-user-clock"></i><span>Active Students</span>
    </a>
    <button type="button" class="mv-bn-item mv-bn-fab" id="bottomNavFab" aria-label="Menu">
        <span class="mv-bn-fab-circle"><i class="fas fa-bars"></i></span>
    </button>
    <a href="<?= e(instituteUrl('students/completed.php')) ?>" class="mv-bn-item <?= $dir === 'students' && $cur === 'completed.php' ? 'active' : '' ?>">
        <i class="fas fa-clipboard-check"></i><span>Completed</span>
    </a>
    <a href="<?= e(instituteUrl('certificates/requests.php')) ?>" class="mv-bn-item <?= $dir === 'certificates' ? 'active' : '' ?>">
        <i class="fas fa-certificate"></i><span>Certificates</span>
    </a>
    <a href="<?= e(instituteUrl('payments/index.php')) ?>" class="mv-bn-item <?= $dir === 'payments' ? 'active' : '' ?>">
        <i class="fas fa-rupee-sign"></i><span>Payments</span>
    </a>
</nav>
