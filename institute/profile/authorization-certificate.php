<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$company  = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
$siteName = !empty($company['name']) ? (string)$company['name'] : 'ACESD';
$logoUrl  = !empty($company['logo']) ? resolveUploadUrl('company', (string)$company['logo']) : appUrl('assets/images/acesd-logo.jpg');

$centreCode = (string)($__instCentre['centre_code'] ?? '');
$authRef    = (string)($__instCentre['authorization_ref'] ?: $centreCode);
$verifyUrl  = appFullUrl('verify-institute.php?code=' . urlencode($centreCode !== '' ? $centreCode : $authRef));
$qrSvg    = function_exists('renderLocalCertificateQrSvg')
    ? renderLocalCertificateQrSvg($verifyUrl, '0', '0', '78', '78', '#111111', '#ffffff')
    : '';
$authCourses = getInstituteAuthorizedCourses(INSTITUTE_CENTRE_ID, true);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Authorization Certificate — <?= e($__instCentre['centre_name'] ?? '') ?></title>
    <?= renderViteAssets(['assets/src/css/admin.css']) ?>
    <style>
        @media print { .no-print { display: none !important; } body { background: #fff !important; } }
        .auth-cert-sheet {
            border: 10px double #1C5973;
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            border-radius: 20px;
        }
    </style>
</head>
<body class="bg-slate-100 p-4 sm:p-8 text-slate-900">
    <div class="max-w-4xl mx-auto mb-4 flex flex-wrap justify-between gap-2 no-print">
        <a href="<?= e(instituteUrl('index.php')) ?>" class="btn btn-sm btn-outline-secondary">&larr; Back to Institute Portal</a>
        <div class="flex gap-2">
            <a href="<?= e($verifyUrl) ?>" target="_blank" class="btn btn-sm btn-outline-primary">Open Public Partner Verification</a>
            <button type="button" onclick="window.print()" class="btn btn-sm btn-primary" style="background:#1C5973;border-color:#1C5973;">Print / Download PDF</button>
        </div>
    </div>

    <div class="max-w-4xl mx-auto auth-cert-sheet p-6 sm:p-12 shadow-lg">
        <div class="flex flex-wrap justify-between items-center border-b border-slate-200 pb-6 gap-4">
            <div class="flex items-center gap-3">
                <img src="<?= e($logoUrl) ?>" alt="ACESD Logo" style="width:68px;height:68px;object-fit:contain;border-radius:14px;" />
                <div>
                    <div class="text-xs font-bold tracking-widest text-[#1C5973] uppercase"><?= e($siteName) ?></div>
                    <h1 class="text-2xl font-extrabold text-slate-900 mb-0">Authorized Training Partner Certificate</h1>
                    <?php if (!empty($company['address'])): ?>
                        <div class="text-xs text-slate-500"><?= e($company['address']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="text-end">
                <div class="text-xs text-slate-500 uppercase font-semibold">Official Centre Code</div>
                <div class="font-mono text-lg font-extrabold text-[#1C5973]"><?= e($centreCode) ?></div>
                <div class="font-mono text-xs text-slate-600">Ref: <?= e($authRef) ?></div>
            </div>
        </div>

        <div class="text-center my-8">
            <p class="text-xs uppercase tracking-[0.2em] text-slate-500 font-semibold">Certificate of Institute Authorization</p>
            <p class="mt-3 text-sm text-slate-700">This certifies that the training institution</p>
            <h2 class="text-3xl font-extrabold text-[#082038] mt-2 mb-1"><?= e($__instCentre['centre_name']) ?></h2>
            <p class="text-xs text-slate-600">
                located at <?= e(implode(', ', array_filter([$__instCentre['address_line'] ?? '', $__instCentre['city'] ?? '', $__instCentre['state'] ?? '', $__instCentre['pincode'] ?? '']))) ?>
            </p>
            <p class="mt-4 text-sm text-slate-700 max-w-2xl mx-auto">
                is recognized by <strong><?= e($siteName) ?></strong> as an <strong>Authorized Training Partner</strong> permitted to conduct training and submit student certification requests strictly for the authorized courses listed below in accordance with ACESD partner guidelines.
            </p>
        </div>

        <?php if (!empty($authCourses)): ?>
        <div class="max-w-2xl mx-auto mb-8">
            <div class="text-xs font-bold uppercase text-slate-500 mb-2 text-center">Authorized Training Programs</div>
            <div class="flex flex-wrap justify-center gap-2">
                <?php foreach ($authCourses as $ac): ?>
                    <span class="badge bg-sky-50 border border-sky-200 text-sky-900 px-3 py-1.5 text-xs"><?= e($ac['title']) ?> (<?= e($ac['course_code']) ?>)</span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="flex flex-wrap justify-between items-end pt-6 border-t border-slate-200 gap-4 text-xs">
            <div class="flex items-center gap-3">
                <?php if ($qrSvg !== ''): ?>
                    <div style="width:86px;height:86px;border:1px solid #cbd5e1;border-radius:8px;padding:4px;background:#fff;overflow:hidden;"><?= $qrSvg ?></div>
                <?php endif; ?>
                <div>
                    <div class="font-bold text-slate-900">Authorization Status: <span class="text-emerald-700"><?= e(strtoupper((string)($__instCentre['auth_status'] ?? 'active'))) ?></span></div>
                    <div class="text-slate-600">Authorized On: <strong><?= !empty($__instCentre['authorized_at']) ? e(date('d M Y', strtotime((string)$__instCentre['authorized_at']))) : 'Verified Record' ?></strong></div>
                    <div class="text-slate-500 mt-1">Verify live status at:<br><a href="<?= e($verifyUrl) ?>" target="_blank" class="font-mono text-[#1C5973]"><?= e($verifyUrl) ?></a></div>
                </div>
            </div>
            <div class="text-end">
                <div class="font-bold text-slate-900"><?= e($siteName) ?></div>
                <div class="text-slate-500">Partner Authorization Office</div>
                <?php if (!empty($company['email'])): ?>
                    <div class="text-slate-500"><?= e($company['email']) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
