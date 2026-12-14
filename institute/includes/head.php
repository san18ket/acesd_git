<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

if (!isset($__company)) {
    $__company = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
}
$__headName = !empty($__company['name']) ? e($__company['name']) : 'ACESD';
$__headIcon = !empty($__company['logo']) ? resolveUploadUrl('company', (string)$__company['logo']) : '';
$__instTitle = isset($__instCentre['centre_name']) ? e($__instCentre['centre_name']) . ' — Institute Portal' : 'Institute Portal';
?>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes, viewport-fit=cover" />
<meta name="csrf-token" content="<?= e(ensureCsrfToken()) ?>" />
<meta name="robots" content="noindex, nofollow" />
<title><?= $__instTitle ?> | <?= $__headName ?></title>
<link rel="icon" href="<?= $__headIcon !== '' ? e($__headIcon) : 'data:,' ?>" />
<?= renderViteAssets(['assets/src/css/admin.css']) ?>
<style>
    .inst-admin-banner {
        background: linear-gradient(135deg, #0f172a, #1e3a8a);
        color: #fff;
        border-radius: 14px;
        padding: 10px 16px;
        margin-bottom: 14px;
        box-shadow: 0 6px 20px rgba(15, 23, 42, 0.22);
    }
</style>
