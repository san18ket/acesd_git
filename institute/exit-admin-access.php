<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . instituteUrl('index.php'));
    exit;
}

if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
    http_response_code(403);
    exit('Invalid security token.');
}

$centreName = (string)($__instCentre['centre_name'] ?? 'Institute');
if (INSTITUTE_IS_DELEGATED && defined('INSTITUTE_ACTIVE_CONTEXT')) {
    revokeDelegatedInstituteContext(INSTITUTE_ACTIVE_CONTEXT);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Exited Institute View — ACESD</title>
    <?= renderViteAssets(['assets/src/css/admin.css']) ?>
</head>
<body class="bg-slate-100 min-h-screen flex items-center justify-center p-4">
    <div class="bg-white border border-slate-200 rounded-2xl p-8 max-w-md w-full text-center shadow-sm">
        <div class="mx-auto mb-3 inline-flex items-center justify-center rounded-full bg-emerald-100 text-emerald-700" style="width:52px;height:52px;">
            <i class="fas fa-check text-xl"></i>
        </div>
        <h1 class="text-xl font-bold text-slate-900">Delegated Institute View Ended</h1>
        <p class="text-sm text-slate-600 mt-2">
            Your ACESD Administrator view session for <strong><?= e($centreName) ?></strong> has been closed. Your main Admin Panel session and any other open institute tabs remain unaffected.
        </p>
        <div class="mt-5 flex justify-center gap-2">
            <a href="<?= e(adminUrl('centres/index.php?type=authorised_centre')) ?>" class="btn btn-primary" style="background:#002d54;border-color:#002d54;">
                Return to Authorised Centres
            </a>
        </div>
    </div>
</body>
</html>
