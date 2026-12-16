<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

http_response_code(403);
$backHref = instituteUrl('certificates/requests.php?status=issued');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Physical Certificates Only — Institute Portal</title>
</head>
<body class="bg-slate-100 p-6">
    <div class="max-w-lg mx-auto mt-10 glass-card text-center space-y-4">
        <div class="mx-auto size-12 rounded-2xl bg-amber-100 text-amber-800 flex items-center justify-center">
            <i class="fas fa-award text-lg"></i>
        </div>
        <h4 class="font-bold text-slate-900 mb-0">Physical Certificates Only</h4>
        <p class="text-xs text-slate-600 mb-0">
            ACESD issues physical certificates only. Digital certificate preview, PDF download, and printing are disabled.
        </p>
        <div class="flex flex-wrap justify-center gap-2 pt-2">
            <a href="<?= e($backHref) ?>" class="btn btn-sm btn-primary" style="background:#002d54;border-color:#002d54;">Back to Issued Certificates</a>
            <a href="<?= e(appUrl('verify-certificate.php')) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">Public Verification</a>
        </div>
    </div>
</body>
</html>
