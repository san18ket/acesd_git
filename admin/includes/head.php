<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

if (!isset($__company)) {
    $__company = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
}
$__headName = !empty($__company['name']) ? e($__company['name']) : 'Admin';
$__headIcon = !empty($__company['logo']) ? resolveUploadUrl('company', (string)$__company['logo']) : '';
?>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes, viewport-fit=cover" />
<meta name="csrf-token" content="<?= e(ensureCsrfToken()) ?>" />
<meta name="robots" content="noindex, nofollow" />
<title><?= $__headName ?> | Admin Console</title>
<link rel="icon" href="<?= $__headIcon !== '' ? e($__headIcon) : 'data:,' ?>" />
<?= renderViteAssets(['assets/src/css/admin.css']) ?>
<script src="<?= e(appUrl('assets/js/image-preview.js')) ?>?v=<?= file_exists(ASSETS_PATH . '/js/image-preview.js') ? filemtime(ASSETS_PATH . '/js/image-preview.js') : '1.0' ?>" defer></script>
