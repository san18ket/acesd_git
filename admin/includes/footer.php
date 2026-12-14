<?php
if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}
?>
<div class="text-center mt-10 text-xs text-slate-500/60 admin-footer-copy no-print">
    <i class="fas fa-shield-alt mr-1"></i> ASESD / ACESD Admin Console &mdash; Secure Registry
</div>
<?php include __DIR__ . '/mobile_bottom_nav.php'; ?>
<?= renderViteAssets(['assets/src/js/admin.js']) ?>
<script src="<?= e(adminUrl('assets/js/sidebar_navbar.js')) ?>"></script>
