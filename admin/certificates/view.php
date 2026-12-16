<?php
declare(strict_types=1);

$requiredPermission = 'students_view';
require_once __DIR__ . '/../includes/auth_check.php';

http_response_code(403);
$certCode = trim((string)($_GET['certificate_id'] ?? ''));
$backHref = adminUrl('certificates/index.php' . ($certCode !== '' ? ('?search=' . urlencode($certCode)) : ''));
$verifyHref = $certCode !== '' ? appUrl('verify-certificate.php?id=' . urlencode($certCode)) : appUrl('verify-certificate.php');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Physical Certificates Only — ACESD</title>
</head>
<body class="bg-slate-100 p-6">
    <div class="max-w-lg mx-auto mt-10 glass-card text-center space-y-4">
        <div class="mx-auto size-12 rounded-2xl bg-amber-100 text-amber-800 flex items-center justify-center">
            <i class="fas fa-award text-lg"></i>
        </div>
        <h4 class="font-bold text-slate-900 mb-0">Physical Certificates Only</h4>
        <p class="text-xs text-slate-600 mb-0">
            ACESD issues official physical certificates only. Digital certificate download, preview, and printing are disabled.
        </p>
        <div class="flex flex-wrap justify-center gap-2 pt-2">
            <a href="<?= e($backHref) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">Issued Certificates</a>
            <a href="<?= e($verifyHref) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">Public Verification</a>
        </div>
    </div>
</body>
</html>
