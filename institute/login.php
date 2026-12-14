<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

$nextParam = trim((string)($_GET['next'] ?? $_POST['next'] ?? ''));
// Strict local relative allowlist — prevent open redirects
$safeNextUrl = appUrl('institute/index.php');
if ($nextParam === 'enroll.php?tab=institute' || $nextParam === 'enroll_institute') {
    $safeNextUrl = appUrl('enroll.php?tab=institute');
}

if (!empty($_SESSION['institute_account_id'])) {
    $acc = getInstituteAccountById((int)$_SESSION['institute_account_id']);
    if ($acc && (int)$acc['is_active'] === 1 && ($acc['auth_status'] ?? '') === 'active') {
        if ((int)$acc['must_change_password'] === 1) {
            header('Location: ' . appUrl('institute/change-password.php'));
            exit;
        }
        header('Location: ' . $safeNextUrl);
        exit;
    }
}

$error = flashGet('inst_login_error') ?: '';
$info  = flashGet('inst_login_info') ?: '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Security token invalid or expired. Please refresh the page and try again.';
    } else {
        $identifier = trim((string)($_POST['identifier'] ?? ''));
        $password   = (string)($_POST['password'] ?? '');
        $res        = attemptInstituteLogin($identifier, $password);

        if (!empty($res['success'])) {
            if (!empty($res['must_change_password'])) {
                header('Location: ' . appUrl('institute/change-password.php'));
                exit;
            }
            header('Location: ' . $safeNextUrl);
            exit;
        }
        $error = (string)($res['message'] ?? 'Invalid institute credentials.');
    }
}

$company  = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
$siteName = !empty($company['name']) ? (string)$company['name'] : 'ACESD';
$logoUrl  = !empty($company['logo']) ? resolveUploadUrl('company', (string)$company['logo']) : appUrl('assets/images/acesd-logo.jpg');
$csrf     = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Institute Portal Login — <?= e($siteName) ?></title>
    <link rel="icon" href="<?= e($logoUrl) ?>" />
    <?= renderViteAssets(['assets/src/css/admin.css']) ?>
    <style>
        body {
            min-height: 100vh;
            background: radial-gradient(circle at top right, #e0f2fe 0%, #f8fafc 55%, #f1f5f9 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .login-shell {
            width: 100%;
            max-width: 440px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 24px;
            box-shadow: 0 24px 60px -20px rgba(0, 45, 84, 0.22);
            padding: 2rem;
        }
    </style>
</head>
<body>
    <main class="login-shell">
        <div class="text-center mb-5">
            <img src="<?= e($logoUrl) ?>" alt="Logo" style="width:58px;height:58px;object-fit:contain;border-radius:14px;margin:0 auto 12px;border:1px solid #e2e8f0;" />
            <div class="text-xs font-bold tracking-widest text-[#0284c7] uppercase">Authorized Training Partner</div>
            <h1 class="text-2xl font-extrabold text-[#082038] mt-1 mb-1">Institute Portal Login</h1>
            <p class="text-xs text-slate-500">Sign in using your ACESD-assigned institute username or email address.</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger text-xs rounded-xl py-2.5 px-3 mb-4" role="alert"><?= e($error) ?></div>
        <?php endif; ?>
        <?php if ($info !== ''): ?>
            <div class="alert alert-success text-xs rounded-xl py-2.5 px-3 mb-4" role="status"><?= e($info) ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
            <input type="hidden" name="next" value="<?= e($nextParam) ?>" />

            <div>
                <label for="inst-ident" class="form-label text-xs font-bold text-slate-700">Username or Email Address</label>
                <div class="input-group">
                    <span class="input-group-text bg-slate-50"><i class="fas fa-building text-slate-400"></i></span>
                    <input id="inst-ident" name="identifier" type="text" required autocomplete="username" class="form-control" placeholder="e.g. horizon_0001" value="<?= e((string)($_POST['identifier'] ?? '')) ?>" />
                </div>
            </div>

            <div>
                <label for="inst-pass" class="form-label text-xs font-bold text-slate-700">Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-slate-50"><i class="fas fa-lock text-slate-400"></i></span>
                    <input id="inst-pass" name="password" type="password" required autocomplete="current-password" class="form-control" placeholder="Enter your password" />
                    <button type="button" id="togglePwdBtn" class="btn btn-outline-secondary" aria-label="Show or hide password">
                        <i class="fas fa-eye" id="togglePwdIcon"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-full py-2.5 font-bold" style="background:linear-gradient(135deg,#002d54,#0284c7);border:0;border-radius:12px;">
                <i class="fas fa-sign-in-alt mr-1"></i> Sign In to Institute Portal
            </button>
        </form>

        <div class="mt-5 pt-4 border-t border-slate-100 text-center space-y-2 text-xs text-slate-500">
            <div>Need a password reset? Contact <strong>ACESD Central Administration</strong> for secure temporary password re-issuance.</div>
            <div class="flex justify-center gap-3 pt-1">
                <a href="<?= e(appUrl('')) ?>" class="text-[#0284c7] font-semibold no-underline">&larr; Public Website</a>
                <span>&bull;</span>
                <a href="<?= e(appUrl('become-a-partner.php')) ?>" class="text-[#0284c7] font-semibold no-underline">Become a Partner</a>
                <span>&bull;</span>
                <a href="<?= e(appUrl('student-login.php')) ?>" class="text-slate-600 no-underline">Student Login</a>
            </div>
        </div>
    </main>

    <script>
    document.getElementById('togglePwdBtn')?.addEventListener('click', function() {
        const inp = document.getElementById('inst-pass');
        const ico = document.getElementById('togglePwdIcon');
        if (!inp) return;
        const show = inp.type === 'password';
        inp.type = show ? 'text' : 'password';
        if (ico) ico.className = show ? 'fas fa-eye-slash' : 'fas fa-eye';
    });
    </script>
</body>
</html>
