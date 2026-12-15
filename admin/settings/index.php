<?php
$requiredPermission = 'settings_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$pdo           = getPdo();
$schemaVersion = getCurrentSchemaVersion($pdo);
$mailConfig    = getMailConfigurationStatus();
$sandboxOn     = isSandboxPaymentsEnabled();

$requiredExtensions = ['pdo', 'pdo_mysql', 'mbstring', 'fileinfo', 'json', 'openssl'];
$extensionStates    = [];
foreach ($requiredExtensions as $ext) {
    $extensionStates[$ext] = extension_loaded($ext);
}

$storageReady  = is_dir(PRIVATE_RESOURCES_PATH) ? is_writable(PRIVATE_RESOURCES_PATH) : is_writable(dirname(PRIVATE_RESOURCES_PATH));
$manifestReady = !empty(getViteManifest());
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <?= renderListingPageHeader([
        'title'       => 'Runtime Configuration & Diagnostics',
        'description' => 'Read-only inspection of environment security, database schema version, storage, and payment setup.',
        'icon'        => 'fas fa-gear',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Settings'],
        ],
        'actions'     => '<a href="activity_logs.php" class="btn btn-outline"><i class="fas fa-history"></i><span>Activity Logs</span></a>',
    ]) ?>
    <?= renderListingMobileHeader([
        'title'       => 'Settings',
        'back_url'    => adminUrl('index.php'),
        'show_search' => false,
        'action_html' => '<a href="activity_logs.php" class="mv-add-btn"><i class="fas fa-history"></i><span>Logs</span></a>',
    ]) ?>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6">
        <div class="lg:col-span-6">
            <div class="glass-card h-full text-sm space-y-2.5">
                <h6 class="font-bold text-sm text-[#082038] mb-3"><i class="fas fa-server mr-2 text-[#0284c7]"></i> Application &amp; Database Environment</h6>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Environment (`APP_ENV`)</span><strong class="uppercase"><?= e(defined('APP_ENV') ? APP_ENV : 'local') ?></strong></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Application Version</span><strong><?= e(APP_VERSION) ?></strong></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">PHP Version</span><strong><?= e(PHP_VERSION) ?></strong></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Database Schema Version</span><strong>v<?= (int)$schemaVersion ?> / v<?= (int)LATEST_SCHEMA_VERSION ?></strong></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Vite Production Manifest</span><span class="badge <?= $manifestReady ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700' ?>"><?= $manifestReady ? 'Compiled Ready' : 'Missing Build' ?></span></div>
                <div class="flex justify-between py-1"><span class="text-slate-500">Private LMS Resource Storage</span><span class="badge <?= $storageReady ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' ?>"><?= $storageReady ? 'Protected & Writable' : 'Check Permissions' ?></span></div>
            </div>
        </div>

        <div class="lg:col-span-6">
            <div class="glass-card h-full text-sm space-y-2.5">
                <h6 class="font-bold text-sm text-[#082038] mb-3"><i class="fas fa-shield-alt mr-2 text-[#0284c7]"></i> Mail, Payment Sandbox &amp; Secrets Hygiene</h6>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Mail Driver</span><strong><?= e($mailConfig['driver']) ?></strong></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Mail From</span><span><?= e($mailConfig['from_address']) ?></span></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Mail Delivery Ready</span><span class="badge <?= $mailConfig['configured'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' ?>"><?= $mailConfig['configured'] ? 'SMTP / Mail Configured' : 'Local Log Mode (No Live Emails)' ?></span></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Payment Mode (`PAYMENT_MODE`)</span><strong><?= e(defined('PAYMENT_MODE') ? PAYMENT_MODE : 'disabled') ?> (<?= e(defined('PAYMENT_CURRENCY') ? PAYMENT_CURRENCY : 'INR') ?>)</strong></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Sandbox Test Execution</span><span class="badge <?= $sandboxOn ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700' ?>"><?= $sandboxOn ? 'TEST MODE ACTIVE' : 'DISABLED' ?></span></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Online Checkout Policy</span><strong><?= isCheckoutAvailable() ? 'Sandbox Only (Test Env)' : 'Fail-Closed Disabled (No Live Provider)' ?></strong></div>
                <div class="flex justify-between py-1"><span class="text-slate-500">Environment Secrets</span><span class="text-xs text-slate-400 italic">Protected in `.env` (Never Exposed)</span></div>
            </div>
        </div>
    </div>

    <div class="glass-card">
        <h6 class="font-bold text-sm text-[#082038] mb-3">PHP Extension Verification</h6>
        <div class="flex flex-wrap gap-2">
            <?php foreach ($extensionStates as $ext => $loaded): ?>
                <span class="badge <?= $loaded ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700' ?> px-3 py-1.5">
                    <i class="fas <?= $loaded ? 'fa-check-circle' : 'fa-times-circle' ?> mr-1"></i> <?= e($ext) ?>
                </span>
            <?php endforeach; ?>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    </div>
</body>
</html>
