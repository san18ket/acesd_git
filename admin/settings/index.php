<?php
$requiredPermission = 'settings_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$pdo           = getPdo();
$schemaVersion = getCurrentSchemaVersion($pdo);
$mailConfig    = getMailConfigurationStatus();
$sandboxOn     = false;

$requiredExtensions = ['pdo', 'pdo_mysql', 'mbstring', 'fileinfo', 'json', 'openssl'];
$extensionStates    = [];
foreach ($requiredExtensions as $ext) {
    $extensionStates[$ext] = extension_loaded($ext);
}

$storageReady  = is_dir(PRIVATE_RESOURCES_PATH) ? is_writable(PRIVATE_RESOURCES_PATH) : is_writable(dirname(PRIVATE_RESOURCES_PATH));
$manifestReady = !empty(getViteManifest());

$faceMsg = '';
$faceMsgTone = 'info';
$faceSettings = function_exists('getFaceVerificationSettings') ? getFaceVerificationSettings() : [
    'enabled'             => false,
    'provider'            => 'none',
    'approval_status'     => 'pending_approval',
    'provider_configured' => false,
    'is_operational'      => false,
    'reason_code'         => 'pending_approval',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_face_verification_settings'])) {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $faceMsg = 'Security token expired. Please refresh and try again.';
        $faceMsgTone = 'danger';
    } else {
        $wantEnabled = !empty($_POST['face_verification_enabled']);
        if ($wantEnabled && ($faceSettings['approval_status'] !== 'approved' || !$faceSettings['provider_configured'])) {
            setAppSettingValue(FACE_VERIFICATION_SETTING_ENABLED, '0');
            $faceMsg = 'Face verification cannot be enabled until a managed biometric provider is explicitly approved and configured securely in .env.';
            $faceMsgTone = 'warning';
        } else {
            setAppSettingValue(FACE_VERIFICATION_SETTING_ENABLED, $wantEnabled ? '1' : '0');
            if (function_exists('logAdminActivity')) {
                logAdminActivity('face_verification_toggle', 'settings', null, 'Set face_verification_enabled=' . ($wantEnabled ? '1' : '0'));
            }
            $faceMsg = $wantEnabled ? 'Face verification enabled.' : 'Face verification remains disabled.';
            $faceMsgTone = 'success';
        }
        $faceSettings = getFaceVerificationSettings();
    }
}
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
                <div class="flex justify-between py-1"><span class="text-slate-500">Certificate Storage</span><span class="badge <?= $storageReady ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' ?>"><?= $storageReady ? 'Protected & Writable' : 'Check Permissions' ?></span></div>
            </div>
        </div>

        <div class="lg:col-span-6">
            <div class="glass-card h-full text-sm space-y-2.5">
                <h6 class="font-bold text-sm text-[#082038] mb-3"><i class="fas fa-shield-alt mr-2 text-[#0284c7]"></i> Mail, Payment Sandbox &amp; Secrets Hygiene</h6>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Mail Driver</span><strong><?= e($mailConfig['driver']) ?></strong></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Mail From</span><span><?= e($mailConfig['from_address']) ?></span></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Mail Delivery Ready</span><span class="badge <?= $mailConfig['configured'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' ?>"><?= $mailConfig['configured'] ? 'SMTP / Mail Configured' : 'Local Log Mode (No Live Emails)' ?></span></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Certification Payment Mode</span><strong>Manual Proof Verification (INR)</strong></div>
                <div class="flex justify-between py-1"><span class="text-slate-500">Environment Secrets</span><span class="text-xs text-slate-400 italic">Protected in `.env` (Never Exposed)</span></div>
            </div>
        </div>
    </div>

    <div class="glass-card mb-6">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h6 class="font-bold text-sm text-[#082038] mb-0"><i class="fas fa-user-shield mr-2 text-[#0284c7]"></i> Certificate Holder Face Verification (Optional)</h6>
            <span class="badge <?= $faceSettings['is_operational'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' ?>">
                <?= $faceSettings['is_operational'] ? 'Active' : 'Disabled — Pending Approval' ?>
            </span>
        </div>

        <?php if ($faceMsg !== ''): ?>
            <div class="mb-3 rounded-xl px-3.5 py-2.5 text-xs font-semibold <?= $faceMsgTone === 'danger' ? 'bg-rose-50 text-rose-800 border border-rose-200' : ($faceMsgTone === 'warning' ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-emerald-50 text-emerald-800 border border-emerald-200') ?>" role="alert">
                <?= e($faceMsg) ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
            <div class="space-y-2">
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Approval Status</span><strong><?= e(ucwords(str_replace('_', ' ', (string)$faceSettings['approval_status']))) ?></strong></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Managed Provider</span><strong><?= $faceSettings['provider'] === 'none' ? 'Not Selected' : e(strtoupper(str_replace('_', ' ', (string)$faceSettings['provider']))) ?></strong></div>
                <div class="flex justify-between py-1 border-b border-slate-100"><span class="text-slate-500">Credentials Configured</span><span class="badge <?= $faceSettings['provider_configured'] ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' ?>"><?= $faceSettings['provider_configured'] ? 'Present in .env (Hidden)' : 'Not Configured' ?></span></div>
                <div class="flex justify-between py-1"><span class="text-slate-500">Liveness Check Policy</span><strong class="text-emerald-700">Mandatory (Cannot Be Bypassed)</strong></div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 text-xs leading-relaxed text-slate-600 space-y-2">
                <p class="m-0 font-semibold text-[#0B1F3A]">Privacy &amp; Compliance Safeguards</p>
                <p class="m-0">Automated biometric processing remains strictly disabled until an approved managed provider (with evaluated liveness detection) is configured server-side. Uploading a student registration photo does not count as biometric consent.</p>
                <p class="m-0">When ineligible, missing a valid photo, revoked, or disabled, the entire verification section is completely hidden on public certificate pages.</p>

                <form method="POST" class="pt-2 flex flex-wrap items-center justify-between gap-2">
                    <?= csrfField() ?>
                    <input type="hidden" name="save_face_verification_settings" value="1" />
                    <label class="inline-flex items-center gap-2 font-semibold text-slate-700">
                        <input type="checkbox" name="face_verification_enabled" value="1" <?= $faceSettings['enabled'] ? 'checked' : '' ?> <?= (!$faceSettings['is_operational'] && ($faceSettings['approval_status'] !== 'approved' || !$faceSettings['provider_configured'])) ? 'disabled' : '' ?> class="size-4 accent-[#0B1F3A]" />
                        <span>Enable Face Verification</span>
                    </label>
                    <button type="submit" class="btn btn-sm btn-outline" <?= ($faceSettings['approval_status'] !== 'approved' || !$faceSettings['provider_configured']) ? 'disabled' : '' ?>>
                        Save Setting
                    </button>
                </form>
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
