<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (INSTITUTE_IS_DELEGATED) {
    flashSet('inst_portal_err', 'Password changes must be performed by the Institute Account holder directly.');
    header('Location: ' . instituteUrl('index.php'));
    exit;
}

$isForcedFirstLogin = ((int)($__instUser['must_change_password'] ?? 0) === 1);
$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Security token invalid or expired.';
    } else {
        $current = (string)($_POST['current_password'] ?? '');
        $newPwd  = (string)($_POST['new_password'] ?? '');
        $confPwd = (string)($_POST['confirm_password'] ?? '');

        if ($newPwd !== $confPwd) {
            $error = 'New password and confirmation do not match.';
        } else {
            $res = changeInstituteAccountPassword(
                INSTITUTE_ACCOUNT_ID,
                $current,
                $newPwd,
                !$isForcedFirstLogin
            );
            if (!empty($res['success'])) {
                if ($isForcedFirstLogin) {
                    flashSet('inst_portal_ok', 'Password updated! Welcome to your Authorized Institute Portal.');
                    header('Location: ' . instituteUrl('index.php'));
                    exit;
                }
                $success = 'Your Institute Portal password has been updated securely.';
            } else {
                $error = (string)($res['message'] ?? 'Unable to update password.');
            }
        }
    }
}

$csrf       = ensureCsrfToken();
$__company  = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
$siteName   = !empty($__company['name']) ? (string)$__company['name'] : 'ACESD';
$logoUrl    = !empty($__company['logo']) ? resolveUploadUrl('company', (string)$__company['logo']) : appUrl('assets/images/acesd-logo.jpg');
$centreName = (string)($__instCentre['centre_name'] ?? 'Institute Portal');
$centreCode = (string)($__instCentre['centre_code'] ?? '');
$username   = (string)($__instUser['username'] ?? '');
$userEmail  = (string)($__instUser['email'] ?? '');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/includes/head.php'; ?>
    <title>Change Password — <?= e($centreName) ?></title>
</head>
<body class="<?= $isForcedFirstLogin ? 'min-h-screen bg-gradient-to-br from-slate-100 via-sky-50/70 to-slate-100 text-slate-900 antialiased' : '' ?>">
    <?php if (!$isForcedFirstLogin): ?>
        <?php include __DIR__ . '/includes/header.php'; ?>
        <div class="bookings-page-view">
            <?= renderListingMobileHeader([
                'title'       => 'Change Password',
                'back_url'    => instituteUrl('index.php'),
                'show_search' => false,
            ]) ?>
            <?= renderListingPageHeader([
                'title'       => 'Change Portal Password',
                'description' => 'Update your Authorized Institute Portal account credentials.',
                'icon'        => 'fas fa-key',
                'breadcrumbs' => [
                    ['label' => 'Institute Portal', 'url' => instituteUrl('index.php')],
                    ['label' => 'Change Password'],
                ],
                'actions'     => '<a href="' . e(instituteUrl('index.php')) . '" class="btn btn-outline"><i class="fas fa-arrow-left"></i><span>Back to Dashboard</span></a>',
            ]) ?>
    <?php else: ?>
        <div class="relative flex min-h-screen items-center justify-center overflow-hidden px-4 py-8 sm:px-6 lg:px-8">
            <div class="pointer-events-none absolute -top-24 -right-24 size-96 rounded-full bg-sky-200/40 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-24 -left-24 size-96 rounded-full bg-[#002d54]/10 blur-3xl"></div>
            <main class="relative z-10 w-full max-w-4xl">
    <?php endif; ?>

        <!-- Unified Executive Split-Panel Security Card -->
        <div class="<?= $isForcedFirstLogin ? '' : 'max-w-5xl ' ?>grid grid-cols-1 overflow-hidden rounded-3xl border border-slate-200/90 bg-white shadow-[0_28px_70px_-20px_rgba(0,45,84,0.20)] lg:grid-cols-12">

            <!-- Left Dark Navy Security & Checklist Panel -->
            <section class="relative flex flex-col justify-between overflow-hidden bg-gradient-to-br from-[#021424] via-[#002d54] to-[#0369a1] p-7 text-white sm:p-9 lg:col-span-5">
                <div class="pointer-events-none absolute -right-12 -bottom-12 size-56 rounded-full bg-sky-400/15 blur-2xl"></div>
                <div class="pointer-events-none absolute top-10 -left-12 size-40 rounded-full bg-emerald-400/10 blur-2xl"></div>

                <div class="relative z-10">
                    <!-- Brand Header -->
                    <div class="flex items-center gap-3.5">
                        <div class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-white/20 bg-white/95 p-1.5 shadow-md">
                            <img src="<?= e($logoUrl) ?>" alt="<?= e($siteName) ?> Logo" class="size-full object-contain" />
                        </div>
                        <div class="min-w-0">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-400/15 px-2.5 py-0.5 text-[10px] font-bold tracking-[0.12em] text-emerald-200 uppercase ring-1 ring-emerald-300/25">
                                <span class="size-1.5 rounded-full bg-emerald-300"></span>
                                Credential Security
                            </span>
                            <h2 class="mt-1 truncate text-sm font-extrabold tracking-tight text-white">
                                <?= e($siteName) ?>
                            </h2>
                        </div>
                    </div>

                    <!-- Active Institute Account Summary -->
                    <div class="mt-6 rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-sm">
                        <p class="text-[10px] font-bold tracking-[0.14em] text-sky-200 uppercase">Authorized Institute</p>
                        <p class="mt-1 truncate text-sm font-bold text-white"><?= e($centreName) ?></p>
                        <div class="mt-2.5 flex flex-wrap items-center gap-2 text-[11px]">
                            <?php if ($centreCode !== ''): ?>
                                <span class="rounded-lg bg-white/15 px-2 py-0.5 font-mono font-semibold text-sky-100">
                                    <?= e($centreCode) ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($username !== ''): ?>
                                <span class="inline-flex items-center gap-1 text-sky-100/90">
                                    <i class="fas fa-user text-[10px] text-sky-300"></i>
                                    <?= e($username) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <?php if ($userEmail !== ''): ?>
                            <p class="mt-1.5 truncate text-[11px] text-sky-200/80"><?= e($userEmail) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Live Password Requirements Checklist -->
                    <div class="mt-6">
                        <p class="text-[11px] font-bold tracking-[0.12em] text-sky-200 uppercase">
                            Password Standards
                        </p>
                        <ul class="mt-3 space-y-2.5 text-xs text-sky-100/90">
                            <li id="req-len" class="flex items-center gap-2.5 transition-colors">
                                <span class="inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-white/10 text-sky-200">
                                    <i class="fas fa-circle text-[6px]"></i>
                                </span>
                                <span>At least <strong class="text-white">10 characters</strong> long</span>
                            </li>
                            <li id="req-case" class="flex items-center gap-2.5 transition-colors">
                                <span class="inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-white/10 text-sky-200">
                                    <i class="fas fa-circle text-[6px]"></i>
                                </span>
                                <span>Mix of uppercase &amp; lowercase letters</span>
                            </li>
                            <li id="req-num" class="flex items-center gap-2.5 transition-colors">
                                <span class="inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-white/10 text-sky-200">
                                    <i class="fas fa-circle text-[6px]"></i>
                                </span>
                                <span>Includes a number or special character</span>
                            </li>
                            <li id="req-match" class="flex items-center gap-2.5 transition-colors">
                                <span class="inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-white/10 text-sky-200">
                                    <i class="fas fa-circle text-[6px]"></i>
                                </span>
                                <span>New password &amp; confirmation match</span>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="relative z-10 mt-7 border-t border-white/15 pt-4 text-[11px] leading-relaxed text-sky-200/80 flex items-center gap-2">
                    <i class="fas fa-shield-halved shrink-0 text-sky-300"></i>
                    <span>All password updates are encrypted and recorded in ACESD security audit logs.</span>
                </div>
            </section>

            <!-- Right Form Panel -->
            <section class="flex flex-col justify-center bg-white p-7 sm:p-10 lg:col-span-7">
                <div>
                    <?php if ($isForcedFirstLogin): ?>
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-[11px] font-bold tracking-[0.12em] text-amber-700 uppercase">
                            <i class="fas fa-shield-halved text-[10px]"></i>
                            First-Login Security Step
                        </span>
                    <?php else: ?>
                        <p class="text-[11px] font-bold tracking-[0.14em] text-sky-600 uppercase">
                            Account Security
                        </p>
                    <?php endif; ?>

                    <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-[#002d54]">
                        <?= $isForcedFirstLogin ? 'Set Your New Institute Password' : 'Update Portal Password' ?>
                    </h1>
                    <p class="mt-1 text-xs leading-relaxed text-slate-500 sm:text-sm">
                        <?= $isForcedFirstLogin
                            ? 'You signed in with a temporary administrator password. Create a personal password before accessing your Institute Portal.'
                            : 'Choose a strong, unique password to keep your Authorized Institute Portal account protected.' ?>
                    </p>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="mt-5 flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-xs font-medium text-rose-800" role="alert">
                        <i class="fas fa-circle-exclamation mt-0.5 shrink-0 text-rose-600"></i>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($success !== ''): ?>
                    <div class="mt-5 flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-xs font-medium text-emerald-800" role="status">
                        <i class="fas fa-circle-check mt-0.5 shrink-0 text-emerald-600"></i>
                        <span><?= e($success) ?></span>
                    </div>
                <?php endif; ?>

                <form id="changePwdForm" method="POST" class="mt-6 space-y-5">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />

                    <?php if (!$isForcedFirstLogin): ?>
                        <div>
                            <label for="current_password" class="mb-1.5 block text-xs font-bold tracking-wider text-slate-700 uppercase">
                                Current Password <span class="text-rose-600">*</span>
                            </label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                                    <i class="fas fa-key text-xs"></i>
                                </span>
                                <input
                                    id="current_password"
                                    type="password"
                                    name="current_password"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Enter your current password"
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50/70 py-3 pl-10 pr-11 text-sm text-slate-900 placeholder:text-slate-400 transition hover:border-slate-300 hover:bg-white focus:border-sky-600 focus:bg-white focus:ring-4 focus:ring-sky-500/15 focus:outline-none"
                                />
                                <button
                                    type="button"
                                    data-pwd-toggle="current_password"
                                    aria-label="Show current password"
                                    class="absolute inset-y-0 right-0 flex cursor-pointer items-center px-3.5 text-slate-400 transition hover:text-sky-600 focus:outline-none"
                                >
                                    <i class="fas fa-eye text-sm"></i>
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div>
                        <label for="new_password" class="mb-1.5 block text-xs font-bold tracking-wider text-slate-700 uppercase">
                            New Password <span class="ml-1 text-[11px] font-normal normal-case text-slate-400">(minimum 10 characters)</span> <span class="text-rose-600">*</span>
                        </label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                                <i class="fas fa-lock text-xs"></i>
                            </span>
                            <input
                                id="new_password"
                                type="password"
                                name="new_password"
                                required
                                minlength="10"
                                autocomplete="new-password"
                                placeholder="Create a strong personal password"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50/70 py-3 pl-10 pr-11 text-sm text-slate-900 placeholder:text-slate-400 transition hover:border-slate-300 hover:bg-white focus:border-sky-600 focus:bg-white focus:ring-4 focus:ring-sky-500/15 focus:outline-none"
                            />
                            <button
                                type="button"
                                data-pwd-toggle="new_password"
                                aria-label="Show new password"
                                class="absolute inset-y-0 right-0 flex cursor-pointer items-center px-3.5 text-slate-400 transition hover:text-sky-600 focus:outline-none"
                            >
                                <i class="fas fa-eye text-sm"></i>
                            </button>
                        </div>

                        <!-- Live Strength Meter -->
                        <div class="mt-2.5 space-y-1.5">
                            <div class="flex items-center justify-between text-[11px]">
                                <span class="font-semibold text-slate-500">Password Strength</span>
                                <span id="pwdStrengthLabel" class="font-bold text-slate-400">Not entered</span>
                            </div>
                            <div class="grid grid-cols-4 gap-1.5">
                                <span data-strength-bar="1" class="h-1.5 rounded-full bg-slate-200 transition-colors"></span>
                                <span data-strength-bar="2" class="h-1.5 rounded-full bg-slate-200 transition-colors"></span>
                                <span data-strength-bar="3" class="h-1.5 rounded-full bg-slate-200 transition-colors"></span>
                                <span data-strength-bar="4" class="h-1.5 rounded-full bg-slate-200 transition-colors"></span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="confirm_password" class="mb-1.5 block text-xs font-bold tracking-wider text-slate-700 uppercase">
                            Confirm New Password <span class="text-rose-600">*</span>
                        </label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                                <i class="fas fa-check-double text-xs"></i>
                            </span>
                            <input
                                id="confirm_password"
                                type="password"
                                name="confirm_password"
                                required
                                minlength="10"
                                autocomplete="new-password"
                                placeholder="Re-enter your new password"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50/70 py-3 pl-10 pr-11 text-sm text-slate-900 placeholder:text-slate-400 transition hover:border-slate-300 hover:bg-white focus:border-sky-600 focus:bg-white focus:ring-4 focus:ring-sky-500/15 focus:outline-none"
                            />
                            <button
                                type="button"
                                data-pwd-toggle="confirm_password"
                                aria-label="Show confirm password"
                                class="absolute inset-y-0 right-0 flex cursor-pointer items-center px-3.5 text-slate-400 transition hover:text-sky-600 focus:outline-none"
                            >
                                <i class="fas fa-eye text-sm"></i>
                            </button>
                        </div>
                        <p id="pwdMatchHint" class="mt-1.5 hidden items-center gap-1.5 text-xs font-medium"></p>
                    </div>

                    <div class="flex flex-col-reverse gap-2.5 border-t border-slate-100 pt-5 sm:flex-row sm:items-center sm:justify-between">
                        <?php if ($isForcedFirstLogin): ?>
                            <a
                                href="logout.php"
                                class="inline-flex h-11 items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-5 text-sm font-semibold text-slate-700 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900"
                            >
                                <i class="fas fa-right-from-bracket text-xs"></i>
                                <span>Sign Out</span>
                            </a>
                        <?php else: ?>
                            <a
                                href="<?= e(instituteUrl('index.php')) ?>"
                                class="inline-flex h-11 items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-5 text-sm font-semibold text-slate-700 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900"
                            >
                                <i class="fas fa-arrow-left text-xs"></i>
                                <span>Back to Dashboard</span>
                            </a>
                        <?php endif; ?>

                        <button
                            id="updatePwdBtn"
                            type="submit"
                            class="inline-flex h-11 cursor-pointer items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#002d54] via-[#005a9c] to-[#0284c7] px-6 text-sm font-bold text-white shadow-lg shadow-sky-900/20 transition duration-150 hover:brightness-110 hover:-translate-y-0.5 active:translate-y-0 disabled:cursor-not-allowed disabled:opacity-65"
                        >
                            <i class="fas fa-check text-xs"></i>
                            <span><?= $isForcedFirstLogin ? 'Save Password & Enter Portal' : 'Update Password' ?></span>
                        </button>
                    </div>
                </form>

                <?php if ($isForcedFirstLogin): ?>
                    <div class="mt-6 flex flex-wrap items-center justify-center gap-x-4 gap-y-2 border-t border-slate-100 pt-4 text-xs">
                        <a href="<?= e(appUrl('')) ?>" class="inline-flex items-center gap-1.5 font-semibold text-sky-700 transition hover:text-[#002d54]">
                            <i class="fas fa-arrow-left text-[11px]"></i>
                            <span>Public Website</span>
                        </a>
                        <span class="text-slate-300" aria-hidden="true">&bull;</span>
                        <span class="text-slate-500">Need help? Contact <strong class="font-semibold text-slate-700">ACESD Administration</strong></span>
                    </div>
                <?php endif; ?>
            </section>
        </div>

    <?php if (!$isForcedFirstLogin): ?>
        </div>
        <?php include __DIR__ . '/includes/footer.php'; ?>
    <?php else: ?>
            </main>
        </div>
    <?php endif; ?>

    <script>
    (function () {
        document.querySelectorAll('[data-pwd-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const targetId = btn.getAttribute('data-pwd-toggle');
                const input = targetId ? document.getElementById(targetId) : null;
                const icon  = btn.querySelector('i');
                if (!input) return;
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                if (icon) {
                    icon.className = show ? 'fas fa-eye-slash text-sm' : 'fas fa-eye text-sm';
                }
            });
        });

        const newPwd    = document.getElementById('new_password');
        const confPwd   = document.getElementById('confirm_password');
        const label     = document.getElementById('pwdStrengthLabel');
        const matchHint = document.getElementById('pwdMatchHint');
        const bars      = [1, 2, 3, 4].map(function (i) {
            return document.querySelector('[data-strength-bar="' + i + '"]');
        });

        const setReq = function (id, ok) {
            const el = document.getElementById(id);
            if (!el) return;
            const badge = el.querySelector('span');
            const ico   = el.querySelector('i');
            if (ok) {
                el.classList.remove('text-sky-100/90');
                el.classList.add('text-emerald-200', 'font-semibold');
                if (badge) badge.className = 'inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-emerald-400/25 text-emerald-300';
                if (ico) ico.className = 'fas fa-check text-[10px]';
            } else {
                el.classList.remove('text-emerald-200', 'font-semibold');
                el.classList.add('text-sky-100/90');
                if (badge) badge.className = 'inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-white/10 text-sky-200';
                if (ico) ico.className = 'fas fa-circle text-[6px]';
            }
        };

        const evaluate = function () {
            const val  = newPwd ? newPwd.value : '';
            const cval = confPwd ? confPwd.value : '';

            const hasLen  = val.length >= 10;
            const hasCase = /[a-z]/.test(val) && /[A-Z]/.test(val);
            const hasNum  = /[0-9!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(val);
            const matches = val.length > 0 && val === cval;

            setReq('req-len', hasLen);
            setReq('req-case', hasCase);
            setReq('req-num', hasNum);
            setReq('req-match', matches);

            let score = 0;
            if (val.length >= 8) score++;
            if (hasLen) score++;
            if (hasCase) score++;
            if (hasNum) score++;

            const palette = {
                0: { text: 'Not entered', color: 'text-slate-400', bar: 'bg-slate-200' },
                1: { text: 'Weak', color: 'text-rose-600', bar: 'bg-rose-500' },
                2: { text: 'Fair', color: 'text-amber-600', bar: 'bg-amber-500' },
                3: { text: 'Good', color: 'text-sky-600', bar: 'bg-sky-500' },
                4: { text: 'Strong', color: 'text-emerald-600', bar: 'bg-emerald-500' }
            };
            const cfg = palette[val.length === 0 ? 0 : Math.max(1, score)];

            if (label) {
                label.textContent = cfg.text;
                label.className = 'font-bold ' + cfg.color;
            }
            bars.forEach(function (b, idx) {
                if (!b) return;
                b.className = 'h-1.5 rounded-full transition-colors ' + (val.length > 0 && idx < Math.max(1, score) ? cfg.bar : 'bg-slate-200');
            });

            if (matchHint) {
                if (cval.length === 0) {
                    matchHint.classList.add('hidden');
                    matchHint.classList.remove('flex');
                } else if (matches) {
                    matchHint.classList.remove('hidden', 'text-rose-600');
                    matchHint.classList.add('flex', 'text-emerald-600');
                    matchHint.innerHTML = '<i class="fas fa-circle-check text-[11px]"></i><span>Passwords match</span>';
                } else {
                    matchHint.classList.remove('hidden', 'text-emerald-600');
                    matchHint.classList.add('flex', 'text-rose-600');
                    matchHint.innerHTML = '<i class="fas fa-circle-exclamation text-[11px]"></i><span>Passwords do not match yet</span>';
                }
            }
        };

        if (newPwd) newPwd.addEventListener('input', evaluate);
        if (confPwd) confPwd.addEventListener('input', evaluate);

        const form = document.getElementById('changePwdForm');
        if (form) {
            form.addEventListener('submit', function () {
                const btn = document.getElementById('updatePwdBtn');
                if (btn) {
                    btn.disabled = true;
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i><span>Updating Password...</span>';
                }
            });
        }
    })();
    </script>
</body>
</html>
