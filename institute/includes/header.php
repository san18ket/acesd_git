<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}
?>
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="overlay" id="overlay"></div>
<div class="main-content" id="mainContent">
<?php include __DIR__ . '/navbar.php'; ?>
<?php if (defined('INSTITUTE_IS_DELEGATED') && INSTITUTE_IS_DELEGATED): ?>
<div class="inst-admin-banner flex flex-wrap items-center justify-between gap-3 no-print" role="region" aria-label="ACESD Administrator Delegated Access">
    <div class="flex flex-wrap items-center gap-2 text-xs sm:text-sm">
        <span class="badge bg-amber-400 text-slate-900 font-bold"><i class="fas fa-user-shield mr-1"></i> ACESD Administrator Access</span>
        <span>Viewing as: <strong><?= e($__instCentre['centre_name'] ?? 'Institute') ?></strong></span>
        <span class="font-mono bg-white/15 px-2 py-0.5 rounded text-xs"><?= e($__instCentre['centre_code'] ?? '') ?></span>
        <?php if (INSTITUTE_ACCESS_MODE === 'manage'): ?>
            <span class="badge bg-rose-500 text-white font-bold">Manage Mode (Audited)</span>
        <?php else: ?>
            <span class="badge bg-sky-500 text-white font-bold">View Mode (Read-Only)</span>
        <?php endif; ?>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <?php if (userCanAccess('institute_portal_manage')): ?>
        <form method="POST" action="<?= e(instituteUrl('switch-mode.php')) ?>" class="inline">
            <?= instituteCsrfField() ?>
            <input type="hidden" name="target_mode" value="<?= INSTITUTE_ACCESS_MODE === 'manage' ? 'view' : 'manage' ?>" />
            <button type="submit" class="btn btn-sm <?= INSTITUTE_ACCESS_MODE === 'manage' ? 'btn-outline-light' : 'btn-warning font-bold' ?>">
                <?= INSTITUTE_ACCESS_MODE === 'manage' ? 'Switch to View Mode' : 'Enable Manage Mode' ?>
            </button>
        </form>
        <?php endif; ?>
        <form method="POST" action="<?= e(instituteUrl('exit-admin-access.php')) ?>" class="inline">
            <?= instituteCsrfField() ?>
            <button type="submit" class="btn btn-sm btn-danger font-bold">
                <i class="fas fa-sign-out-alt mr-1"></i> Exit View
            </button>
        </form>
    </div>
</div>
<?php endif; ?>
