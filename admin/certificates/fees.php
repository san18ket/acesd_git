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
    <style>
        .fees-charge-display {
            background: linear-gradient(135deg, #002d54 0%, #005a9c 60%, #0284c7 100%);
            border-radius: 20px;
            padding: 28px 28px 24px;
            color: #fff;
            position: relative;
            overflow: hidden;
        }
        .fees-charge-display::before {
            content: '';
            position: absolute;
            top: -40px; right: -40px;
            width: 160px; height: 160px;
            border-radius: 50%;
            background: rgba(255,255,255,.06);
        }
        .fees-charge-display::after {
            content: '';
            position: absolute;
            bottom: -30px; left: -20px;
            width: 120px; height: 120px;
            border-radius: 50%;
            background: rgba(255,255,255,.04);
        }
        .fees-amount {
            font-size: 2.8rem;
            font-weight: 900;
            font-family: 'Courier New', monospace;
            letter-spacing: -1px;
            line-height: 1;
        }
        .fees-active-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: rgba(16,185,129,.25);
            border: 1px solid rgba(16,185,129,.4);
            color: #6ee7b7;
            border-radius: 999px;
            padding: 3px 10px;
            font-size: .68rem;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
        }
        .fees-impact-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 10px 0;
            border-bottom: 1px dashed #e2e8f0;
            font-size: .82rem;
        }
        .fees-impact-item:last-child { border-bottom: 0; }
        .fees-impact-icon {
            width: 30px; height: 30px;
            border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            font-size: .72rem;
            flex-shrink: 0;
            margin-top: 1px;
        }
        .fees-audit-row {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            border-radius: 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            font-size: .78rem;
        }
    </style>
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
                ['label' => 'Certificates', 'url' => adminUrl('certificates/index.php')],
                ['label' => 'Certification Charge'],
            ],
            'actions'     => '<a href="../institute-payments/index.php" class="btn btn-outline"><i class="fas fa-receipt"></i><span>Certificate Payments</span></a>'
                           . '<a href="requests.php" class="btn btn-primary"><i class="fas fa-inbox"></i><span>Certificate Requests</span></a>',
        ]) ?>

        <?php if ($flashOk): ?>
        <div class="alert alert-success rounded-2xl mb-5">
            <i class="fas fa-check-circle mr-1.5"></i><?= e($flashOk) ?>
        </div>
        <?php endif; ?>
        <?php if ($flashErr): ?>
        <div class="alert alert-danger rounded-2xl mb-5">
            <i class="fas fa-exclamation-triangle mr-1.5"></i><?= e($flashErr) ?>
        </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

            <!-- Left column: Current charge display + audit + impact -->
            <div class="lg:col-span-5 flex flex-col gap-4">

                <!-- Hero charge card -->
                <div class="fees-charge-display">
                    <div class="flex items-start justify-between gap-3 mb-4 relative z-10">
                        <div>
                            <p class="text-[11px] font-bold tracking-[.12em] uppercase text-sky-200 mb-1">Active Global Rate</p>
                            <div class="fees-amount">&#8377;<?= number_format((float)$currentCharge, 2) ?></div>
                            <p class="text-sky-200 text-xs mt-1.5">Per student · Per course certificate</p>
                        </div>
                        <span class="fees-active-badge flex-shrink-0 mt-1">
                            <i class="fas fa-circle" style="font-size:.45rem;"></i> Live
                        </span>
                    </div>
                    <?php if (!empty($settingMeta['updated_at'])): ?>
                    <div class="relative z-10 pt-3 border-t border-white/15 flex items-center gap-2 text-[11px] text-sky-200">
                        <i class="fas fa-clock-rotate-left opacity-70"></i>
                        <span>Last updated <strong class="text-white"><?= e(date('d M Y, h:i A', strtotime((string)$settingMeta['updated_at']))) ?></strong><?= !empty($settingMeta['updated_by_name']) ? ' by <strong class="text-white">' . e((string)$settingMeta['updated_by_name']) . '</strong>' : '' ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Impact & scope info -->
                <div class="glass-card">
                    <h6 class="font-bold text-sm text-[#082038] mb-3 flex items-center gap-2">
                        <span class="inline-flex items-center justify-center w-6 h-6 rounded-lg bg-sky-100 text-sky-700 text-xs"><i class="fas fa-circle-info"></i></span>
                        How This Charge Works
                    </h6>
                    <div>
                        <div class="fees-impact-item">
                            <span class="fees-impact-icon bg-emerald-50 text-emerald-600"><i class="fas fa-bolt"></i></span>
                            <div>
                                <div class="font-semibold text-slate-800">Auto-assigned on approval</div>
                                <div class="text-slate-500 text-xs mt-0.5">Applied automatically when an institute approves a student inquiry for certification.</div>
                            </div>
                        </div>
                        <div class="fees-impact-item">
                            <span class="fees-impact-icon bg-amber-50 text-amber-600"><i class="fas fa-lock"></i></span>
                            <div>
                                <div class="font-semibold text-slate-800">Existing enrollments unaffected</div>
                                <div class="text-slate-500 text-xs mt-0.5">Students already enrolled retain the charge set at their approval time. Only new approvals use the updated rate.</div>
                            </div>
                        </div>
                        <div class="fees-impact-item">
                            <span class="fees-impact-icon bg-purple-50 text-purple-600"><i class="fas fa-shield-halved"></i></span>
                            <div>
                                <div class="font-semibold text-slate-800">Override via special authorization</div>
                                <div class="text-slate-500 text-xs mt-0.5">Admins can waive or partially waive fees per request using the Authorize &amp; Issue workflow.</div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Right column: Update form -->
            <div class="lg:col-span-7">
                <div class="glass-card">
                    <div class="flex items-center gap-3 mb-1">
                        <span class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-[#002d54]/10 text-[#002d54] text-sm flex-shrink-0">
                            <i class="fas fa-pen-to-square"></i>
                        </span>
                        <div>
                            <h5 class="font-bold text-sm text-[#082038] mb-0">Update Certification Charge</h5>
                            <p class="text-xs text-slate-500 mb-0">Changes apply to newly approved enrollments only.</p>
                        </div>
                    </div>

                    <div class="border-t border-slate-100 mt-4 pt-4">
                        <form method="POST" class="space-y-5">
                            <?= csrfField() ?>

                            <div>
                                <label for="globalCertChargeInput" class="form-label text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">
                                    Certification Charge (&#8377;) <span class="text-rose-500">*</span>
                                </label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 font-mono text-base font-bold text-slate-400 select-none">&#8377;</span>
                                    <input
                                        id="globalCertChargeInput"
                                        name="global_certification_charge"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        required
                                        value="<?= e(number_format((float)$currentCharge, 2, '.', '')) ?>"
                                        class="form-control font-mono font-bold text-lg pl-8"
                                        style="height:48px;"
                                        placeholder="0.00"
                                    />
                                </div>
                                <p class="text-xs text-slate-400 mt-1.5">Enter the amount in Indian Rupees (INR). Use <code class="bg-slate-100 px-1 rounded text-slate-600">0.00</code> to set a zero charge.</p>
                            </div>

                            <!-- Preview of change -->
                            <div id="chargePreview" class="rounded-xl border border-sky-200 bg-sky-50/60 px-4 py-3 hidden">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="text-slate-500 font-medium">Current rate</span>
                                    <span class="font-mono font-bold text-slate-700">&#8377;<?= e(number_format((float)$currentCharge, 2)) ?></span>
                                </div>
                                <div class="flex items-center justify-between text-xs mt-1.5">
                                    <span class="text-sky-700 font-semibold">New rate</span>
                                    <span class="font-mono font-bold text-sky-800" id="previewNewRate">—</span>
                                </div>
                            </div>

                            <div class="flex items-center gap-3 pt-1">
                                <button type="submit" class="btn btn-primary px-5" style="background:#002d54;border-color:#002d54;height:42px;">
                                    <i class="fas fa-save mr-1.5"></i> Save Certification Charge
                                </button>
                                <a href="requests.php" class="btn btn-outline" style="height:42px;">
                                    Cancel
                                </a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Quick links -->
                <div class="glass-card mt-4">
                    <h6 class="font-bold text-xs text-slate-500 uppercase tracking-wider mb-3">Related Actions</h6>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <a href="requests.php" class="fees-audit-row hover:border-sky-300 hover:bg-sky-50 transition-colors group no-underline">
                            <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg bg-[#002d54]/10 text-[#002d54] text-xs flex-shrink-0 group-hover:bg-sky-100 group-hover:text-sky-700 transition-colors">
                                <i class="fas fa-inbox"></i>
                            </span>
                            <div class="min-w-0">
                                <div class="font-semibold text-slate-800 text-xs">Certificate Requests</div>
                                <div class="text-slate-400 text-[11px]">Review &amp; issue pending requests</div>
                            </div>
                            <i class="fas fa-chevron-right text-slate-300 text-xs ml-auto flex-shrink-0"></i>
                        </a>
                        <a href="../institute-payments/index.php" class="fees-audit-row hover:border-emerald-300 hover:bg-emerald-50 transition-colors group no-underline">
                            <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 text-xs flex-shrink-0 group-hover:bg-emerald-100 transition-colors">
                                <i class="fas fa-receipt"></i>
                            </span>
                            <div class="min-w-0">
                                <div class="font-semibold text-slate-800 text-xs">Certificate Payments</div>
                                <div class="text-slate-400 text-[11px]">Verify institute payment submissions</div>
                            </div>
                            <i class="fas fa-chevron-right text-slate-300 text-xs ml-auto flex-shrink-0"></i>
                        </a>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
    (() => {
        const input   = document.getElementById('globalCertChargeInput');
        const preview = document.getElementById('chargePreview');
        const newRate = document.getElementById('previewNewRate');
        const current = <?= json_encode(number_format((float)$currentCharge, 2)) ?>;

        input?.addEventListener('input', () => {
            const val = parseFloat(input.value);
            if (!isNaN(val) && input.value.trim() !== '' && input.value.trim() !== current) {
                newRate.textContent = '₹' + val.toFixed(2);
                preview.classList.remove('hidden');
            } else {
                preview.classList.add('hidden');
            }
        });
    })();
    </script>
</body>
</html>
