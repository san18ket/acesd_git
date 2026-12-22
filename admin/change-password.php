<?php
declare(strict_types=1);

$requiredPermission = 'content_manage';
require_once __DIR__ . '/includes/auth_check.php';

$isForced = ((int)($currentAdmin['must_change_password'] ?? 0) === 1);
$error    = '';
$success  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Security token expired. Please refresh the page and try again.';
    } else {
        $cur  = (string)($_POST['current_password'] ?? '');
        $new  = (string)($_POST['new_password'] ?? '');
        $conf = (string)($_POST['confirm_password'] ?? '');
        $res  = changeOwnAdminPassword((int)$currentAdmin['id'], $cur, $new, $conf, $isForced);
        if (!empty($res['success'])) {
            if ($isForced) {
                flashSet('admin_pwd_changed_ok', 'Password updated securely! Welcome back to the Admin Console.');
                redirect(adminUrl('index.php'));
            }
            $success = (string)$res['message'];
            $currentAdmin = getCurrentAdmin() ?: $currentAdmin;
        } else {
            $error = (string)($res['message'] ?? 'Unable to update password.');
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/includes/head.php'; ?>
    <title><?= $isForced ? 'Change Temporary Password' : 'My Password' ?> — ACESD Admin Console</title>
</head>
<body class="<?= $isForced ? 'min-h-screen bg-slate-100 text-slate-900 antialiased' : '' ?>">
    <?php if (!$isForced): ?>
        <?php include __DIR__ . '/includes/header.php'; ?>
        <div class="bookings-page-view pb-24 lg:pb-8">
            <?= renderListingMobileHeader([
                'title'       => 'My Password',
                'back_url'    => adminUrl('index.php'),
                'show_search' => false,
            ]) ?>
            <?= renderListingPageHeader([
                'title'       => 'My Password',
                'description' => 'Update your administrator login password securely.',
                'icon'        => 'fas fa-key',
                'breadcrumbs' => [
                    ['label' => 'Admin', 'url' => adminUrl('index.php')],
                    ['label' => 'My Password'],
                ],
            ]) ?>
    <?php else: ?>
        <div class="max-w-lg mx-auto px-4 py-12">
    <?php endif; ?>

            <div class="max-w-lg <?= $isForced ? 'mx-auto' : '' ?> rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-4 mb-5">
                    <div>
                        <h1 class="text-lg font-extrabold text-[#0B1F3A] mb-1">
                            <?= $isForced ? 'Set Your New Password' : 'Update Your Password' ?>
                        </h1>
                        <p class="text-xs text-slate-500 mb-0">
                            <?= $isForced
                                ? 'For security, you must replace your temporary password before accessing the Admin Console.'
                                : 'Account: ' . e((string)($currentAdmin['username'] ?? $currentAdmin['email'] ?? '')) ?>
                        </p>
                    </div>
                    <?php if ($isForced): ?>
                        <a href="<?= e(adminUrl('logout.php')) ?>" class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-rose-700 hover:bg-rose-50 shrink-0">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </a>
                    <?php endif; ?>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-800" role="alert">
                        <i class="fas fa-circle-exclamation mr-1.5"></i><?= e($error) ?>
                    </div>
                <?php endif; ?>
                <?php if ($success !== ''): ?>
                    <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-semibold text-emerald-800" role="status">
                        <i class="fas fa-circle-check mr-1.5"></i><?= e($success) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" class="space-y-4">
                    <?= csrfField() ?>
                    <?php if (!$isForced): ?>
                    <div>
                        <label for="cur_pwd" class="mb-1 block text-xs font-bold text-slate-700">Current Password</label>
                        <div class="relative">
                            <input type="password" id="cur_pwd" name="current_password" required autocomplete="current-password" class="w-full min-h-11 rounded-xl border border-slate-300 pl-3.5 pr-11 text-sm focus:border-[#0B1F3A] focus:outline-none focus:ring-2 focus:ring-[#0B1F3A]/15" />
                            <button type="button" class="absolute inset-y-0 right-0 flex w-10 items-center justify-center border-0 bg-transparent text-slate-400 cursor-pointer" data-pwd-eye="cur_pwd" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div>
                        <label for="new_pwd" class="mb-1 block text-xs font-bold text-slate-700">New Password <span class="font-normal text-slate-400">(minimum 15 characters)</span></label>
                        <div class="relative">
                            <input type="password" id="new_pwd" name="new_password" required minlength="15" autocomplete="new-password" placeholder="Enter a long password or passphrase" class="w-full min-h-11 rounded-xl border border-slate-300 pl-3.5 pr-11 text-sm focus:border-[#0B1F3A] focus:outline-none focus:ring-2 focus:ring-[#0B1F3A]/15" />
                            <button type="button" class="absolute inset-y-0 right-0 flex w-10 items-center justify-center border-0 bg-transparent text-slate-400 cursor-pointer" data-pwd-eye="new_pwd" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
                        </div>
                    </div>

                    <div>
                        <label for="conf_pwd" class="mb-1 block text-xs font-bold text-slate-700">Confirm New Password</label>
                        <div class="relative">
                            <input type="password" id="conf_pwd" name="confirm_password" required minlength="15" autocomplete="new-password" placeholder="Re-enter your new password" class="w-full min-h-11 rounded-xl border border-slate-300 pl-3.5 pr-11 text-sm focus:border-[#0B1F3A] focus:outline-none focus:ring-2 focus:ring-[#0B1F3A]/15" />
                            <button type="button" class="absolute inset-y-0 right-0 flex w-10 items-center justify-center border-0 bg-transparent text-slate-400 cursor-pointer" data-pwd-eye="conf_pwd" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
                        </div>
                    </div>

                    <button type="submit" class="w-full min-h-11 rounded-xl bg-[#0B1F3A] px-5 text-sm font-bold text-white hover:bg-[#13325b] cursor-pointer border-0">
                        <i class="fas fa-shield-halved mr-1.5"></i> <?= $isForced ? 'Save Password & Continue' : 'Save New Password' ?>
                    </button>
                </form>
            </div>

    <?php if (!$isForced): ?>
        </div>
        <?php include __DIR__ . '/includes/footer.php'; ?>
    <?php else: ?>
        </div>
    <?php endif; ?>

    <script>
    document.querySelectorAll('[data-pwd-eye]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const el = document.getElementById(btn.getAttribute('data-pwd-eye'));
            if (!el) return;
            const show = el.type === 'password';
            el.type = show ? 'text' : 'password';
            const ico = btn.querySelector('i');
            if (ico) ico.className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
        });
    });
    </script>
</body>
</html>
