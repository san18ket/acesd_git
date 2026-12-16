<?php
declare(strict_types=1);

$requiredPermission = 'certificate_requests_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$adminId = (int)($_SESSION['admin_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('cert_fees_err', 'Security token invalid or expired.');
    } else {
        $rawCharge = trim((string)($_POST['global_certification_charge'] ?? ''));
        $res = updateGlobalCertificationCharge($rawCharge, $adminId);
        flashSet(!empty($res['success']) ? 'cert_fees_ok' : 'cert_fees_err', (string)($res['message'] ?? 'Updated.'));
    }
    header('Location: fees.php');
    exit;
}

$currentCharge = getGlobalCertificationCharge();
$pdo = getPdo();
$settingMeta = $pdo->query("
    SELECT s.`updated_at`, u.`name` AS updated_by_name
    FROM `app_settings` s
    LEFT JOIN `users` u ON u.`id` = s.`updated_by`
    WHERE s.`setting_key` = 'global_certification_charge'
    LIMIT 1
")->fetch() ?: [];

$flashOk  = flashGet('cert_fees_ok');
$flashErr = flashGet('cert_fees_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Certification Charge — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
        <?= renderListingMobileHeader([
            'title'       => 'Certification Charge',
            'back_url'    => adminUrl('certificates/requests.php'),
            'action_html' => '<a href="requests.php" class="mv-add-btn"><i class="fa-solid fa-arrow-left"></i><span>Requests</span></a>',
            'show_search' => false,
        ]) ?>

        <?= renderListingPageHeader([
            'title'       => 'Global Certification Charge',
            'description' => 'Configure the standard certification charge assigned automatically when a student inquiry is approved.',
            'icon'        => 'fas fa-indian-rupee-sign',
            'breadcrumbs' => [
                ['label' => 'Dashboard', 'url' => adminUrl('index.php')],
                ['label' => 'Finance'],
                ['label' => 'Certification Charge'],
            ],
            'actions'     => '<a href="../institute-payments/index.php" class="btn btn-outline"><i class="fas fa-receipt"></i><span>Certificate Payments</span></a>'
                           . '<a href="requests.php" class="btn btn-primary"><i class="fas fa-inbox"></i><span>Certificate Requests</span></a>',
        ]) ?>

        <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl mb-4"><i class="fas fa-check-circle mr-1.5"></i><?= e($flashOk) ?></div><?php endif; ?>
        <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl mb-4"><i class="fas fa-exclamation-triangle mr-1.5"></i><?= e($flashErr) ?></div><?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <div class="lg:col-span-5">
                <div class="glass-card border border-sky-200/80 bg-gradient-to-br from-white via-sky-50/40 to-emerald-50/30">
                    <div class="flex items-center justify-between gap-3 mb-3">
                        <span class="text-xs font-extrabold tracking-[0.1em] text-[#002d54] uppercase">Current Global Charge</span>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">Active Rate</span>
                    </div>
                    <div class="text-3xl sm:text-4xl font-extrabold font-mono text-[#002d54] tracking-tight">
                        &#8377;<?= number_format((float)$currentCharge, 2) ?>
                    </div>
                    <p class="mt-1.5 text-xs text-slate-600 mb-0">Per student per course certificate</p>

                    <div class="mt-4 pt-3 border-t border-slate-200/70 text-xs text-slate-500 space-y-1">
                        <div>Applies automatically when an institute approves a student inquiry.</div>
                        <?php if (!empty($settingMeta['updated_at'])): ?>
                            <div>Last updated: <strong class="text-slate-700"><?= e(date('d M Y, h:i A', strtotime((string)$settingMeta['updated_at']))) ?></strong><?= !empty($settingMeta['updated_by_name']) ? ' by ' . e((string)$settingMeta['updated_by_name']) : '' ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-7">
                <div class="glass-card">
                    <h5 class="font-bold text-sm text-[#002d54] mb-1">Update Certification Charge</h5>
                    <p class="text-xs text-slate-500 mb-4">
                        Updating this charge applies only to newly approved student enrollments. Existing enrolled students retain the charge assigned at their approval time.
                    </p>

                    <form method="POST" class="space-y-4 max-w-md">
                        <?= csrfField() ?>
                        <div>
                            <label for="globalCertChargeInput" class="form-label text-xs font-bold text-slate-700 uppercase tracking-wider">
                                Certification Charge (&#8377;) <span class="text-rose-600">*</span>
                            </label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 font-mono text-sm font-bold text-slate-500">&#8377;</span>
                                <input
                                    id="globalCertChargeInput"
                                    name="global_certification_charge"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    required
                                    value="<?= e(number_format((float)$currentCharge, 2, '.', '')) ?>"
                                    class="form-control font-mono font-bold text-base pl-8"
                                />
                            </div>
                        </div>

                        <div class="flex items-center gap-3">
                            <button type="submit" class="btn btn-primary" style="background:#002d54;border-color:#002d54;">
                                <i class="fas fa-save mr-1.5"></i> Save Certification Charge
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
