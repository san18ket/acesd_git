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
$compLogo = !empty($company['logo']) ? resolveUploadUrl('company', (string)$company['logo']) : '';
$logoUrl  = $compLogo !== '' ? $compLogo : appUrl('assets/images/acesd-logo.jpg');
$csrf     = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <title>Institute Portal Login — <?= e($siteName) ?></title>
    <link rel="icon" href="<?= e($logoUrl) ?>" />
    <?= renderViteAssets(['assets/src/css/admin.css']) ?>
</head>
<body class="min-h-screen bg-gradient-to-br from-slate-100 via-sky-50/70 to-slate-100 text-slate-900 antialiased" style="min-height:100dvh;">
    <div class="pointer-events-none fixed inset-0 overflow-hidden" aria-hidden="true">
        <div class="absolute -top-24 -right-24 size-96 rounded-full bg-sky-200/40 blur-3xl"></div>
        <div class="absolute -bottom-24 -left-24 size-96 rounded-full bg-[#002d54]/10 blur-3xl"></div>
    </div>
    <div class="relative flex min-h-screen items-center justify-center px-4 py-6 sm:px-6 sm:py-8 lg:px-8" style="min-height:100dvh;">

        <main class="relative z-10 w-full max-w-4xl">
            <div class="mb-3 lg:hidden">
                <a href="<?= e(appUrl('')) ?>" class="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-slate-200 bg-white/90 px-3.5 text-xs font-semibold text-[#0B1F3A] shadow-xs">
                    <i class="fas fa-arrow-left text-[11px]"></i>
                    <span>Back to Website</span>
                </a>
            </div>
            <div class="grid grid-cols-1 overflow-hidden rounded-3xl border border-slate-200/90 bg-white shadow-[0_28px_70px_-20px_rgba(0,45,84,0.22)] lg:grid-cols-12">

                <!-- Left Brand & Partner Portal Overview -->
                <section class="relative flex flex-col justify-between overflow-hidden bg-gradient-to-br from-[#021424] via-[#002d54] to-[#005a9c] p-5 text-white sm:p-8 lg:col-span-5 lg:p-9">
                    <div class="pointer-events-none absolute -right-12 -bottom-12 size-56 rounded-full bg-sky-400/15 blur-2xl"></div>

                    <div class="relative z-10">
                        <div class="flex items-center gap-3.5">
                            <div class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-white/20 bg-white/95 p-1.5 shadow-md lg:size-13">
                                <img src="<?= e($logoUrl) ?>" alt="<?= e($siteName) ?> Logo" class="size-full object-contain" />
                            </div>
                            <div class="min-w-0">
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-sky-400/15 px-2.5 py-0.5 text-[10px] font-bold tracking-[0.12em] text-sky-200 uppercase ring-1 ring-sky-300/25">
                                    <span class="size-1.5 rounded-full bg-sky-300"></span>
                                    Authorized Partner
                                </span>
                                <h2 class="mt-1 truncate text-base font-extrabold tracking-tight text-white">
                                    <?= e($siteName) ?>
                                </h2>
                            </div>
                        </div>

                        <div class="mt-6 hidden lg:block">
                            <h1 class="text-2xl font-extrabold tracking-tight text-white sm:text-[1.65rem]">
                                Authorized Institute Portal
                            </h1>
                            <p class="mt-2.5 text-sm leading-relaxed text-sky-100/85">
                                Manage student enrollments, submit certification fee requests, and access official authorization records from one secure console.
                            </p>
                        </div>

                        <ul class="mt-7 hidden space-y-3 text-xs text-sky-100/90 lg:block">
                            <li class="flex items-start gap-2.5">
                                <span class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-sky-400/20 text-sky-200">
                                    <i class="fas fa-check text-[10px]"></i>
                                </span>
                                <span>Register candidates &amp; track batch progress across authorized courses.</span>
                            </li>
                            <li class="flex items-start gap-2.5">
                                <span class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-sky-400/20 text-sky-200">
                                    <i class="fas fa-check text-[10px]"></i>
                                </span>
                                <span>Submit certification requests &amp; download verified fee receipts.</span>
                            </li>
                            <li class="flex items-start gap-2.5">
                                <span class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-sky-400/20 text-sky-200">
                                    <i class="fas fa-check text-[10px]"></i>
                                </span>
                                <span>Download official centre authorization certificates anytime.</span>
                            </li>
                        </ul>
                    </div>

                    <div class="relative z-10 mt-8 hidden items-center justify-between gap-2 border-t border-white/15 pt-4 text-[11px] text-sky-200/80 lg:flex">
                        <span class="inline-flex items-center gap-1.5">
                            <i class="fas fa-shield-halved text-sky-300"></i>
                            ACESD Secure Access
                        </span>
                        <a href="<?= e(appUrl('verify-institute.php')) ?>" class="font-semibold text-white/90 hover:text-sky-200 transition-colors">
                            Verify Centre &rarr;
                        </a>
                    </div>
                </section>

                <!-- Right Sign-In Form -->
                <section class="flex flex-col justify-center bg-white p-6 sm:p-9 lg:col-span-7 lg:p-10">
                    <div>
                        <p class="text-[11px] font-bold tracking-[0.14em] text-sky-600 uppercase">
                            Partner Authentication
                        </p>
                        <h2 class="mt-1 text-2xl font-extrabold tracking-tight text-[#002d54]">
                            Institute Portal Login
                        </h2>
                        <p class="mt-1 text-xs text-slate-500 sm:text-sm">
                            Sign in using your ACESD-assigned institute username or email address.
                        </p>
                    </div>

                    <?php if ($error !== ''): ?>
                        <div class="mt-5 flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-xs font-medium text-rose-800" role="alert">
                            <i class="fas fa-circle-exclamation mt-0.5 shrink-0 text-rose-600"></i>
                            <span><?= e($error) ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($info !== ''): ?>
                        <div class="mt-5 flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-xs font-medium text-emerald-800" role="status">
                            <i class="fas fa-circle-check mt-0.5 shrink-0 text-emerald-600"></i>
                            <span><?= e($info) ?></span>
                        </div>
                    <?php endif; ?>

                    <form id="instLoginForm" method="POST" action="login.php" class="mt-6 space-y-5">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                        <input type="hidden" name="next" value="<?= e($nextParam) ?>" />

                        <div>
                            <label for="inst-ident" class="mb-1.5 block text-xs font-bold tracking-wider text-slate-700 uppercase">
                                Username or Email Address
                            </label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                                    <i class="fas fa-building text-xs"></i>
                                </span>
                                <input
                                    id="inst-ident"
                                    name="identifier"
                                    type="text"
                                    required
                                    autocomplete="username"
                                    placeholder="e.g. horizon_0001 or director@institute.in"
                                    value="<?= e((string)($_POST['identifier'] ?? '')) ?>"
                                    class="min-h-12 w-full rounded-xl border border-slate-200 bg-slate-50/70 py-3 pl-10 pr-4 text-base text-slate-900 placeholder:text-slate-400 transition hover:border-slate-300 hover:bg-white focus:border-sky-600 focus:bg-white focus:ring-4 focus:ring-sky-500/15 focus:outline-none"
                                />
                            </div>
                        </div>

                        <div>
                            <label for="inst-pass" class="mb-1.5 block text-xs font-bold tracking-wider text-slate-700 uppercase">
                                Password
                            </label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                                    <i class="fas fa-lock text-xs"></i>
                                </span>
                                <input
                                    id="inst-pass"
                                    name="password"
                                    type="password"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Enter your password"
                                    class="min-h-12 w-full rounded-xl border border-slate-200 bg-slate-50/70 py-3 pl-10 pr-12 text-base text-slate-900 placeholder:text-slate-400 transition hover:border-slate-300 hover:bg-white focus:border-sky-600 focus:bg-white focus:ring-4 focus:ring-sky-500/15 focus:outline-none"
                                />
                                <button
                                    type="button"
                                    id="togglePwdBtn"
                                    aria-label="Show password"
                                    aria-pressed="false"
                                    class="absolute inset-y-0 right-0 flex w-11 cursor-pointer items-center justify-center text-slate-400 transition hover:text-sky-600 focus:outline-none"
                                >
                                    <i class="fas fa-eye text-sm" id="togglePwdIcon"></i>
                                </button>
                            </div>
                        </div>

                        <button
                            id="instLoginBtn"
                            type="submit"
                            class="inline-flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#002d54] via-[#005a9c] to-[#0284c7] px-6 text-sm font-bold text-white shadow-lg shadow-sky-900/20 transition duration-150 hover:brightness-110 hover:-translate-y-0.5 active:translate-y-0 disabled:cursor-not-allowed disabled:opacity-65"
                        >
                            <i class="fas fa-right-to-bracket text-xs"></i>
                            <span>Sign In to Institute Portal</span>
                        </button>
                    </form>

                    <div class="mt-6 rounded-xl border border-slate-200/80 bg-slate-50/80 px-4 py-3 text-xs leading-relaxed text-slate-600">
                        <i class="fas fa-circle-info mr-1.5 text-sky-600"></i>
                        Need a password reset? Contact <strong class="font-semibold text-slate-800">ACESD Central Administration</strong> for secure temporary password re-issuance.
                    </div>

                    <div class="mt-5 flex flex-wrap items-center justify-center gap-x-4 gap-y-2 border-t border-slate-100 pt-5 text-xs">
                        <a href="<?= e(appUrl('')) ?>" class="inline-flex items-center gap-1.5 font-semibold text-sky-700 transition hover:text-[#002d54]">
                            <i class="fas fa-arrow-left text-[11px]"></i>
                            <span>Public Website</span>
                        </a>
                        <span class="text-slate-300" aria-hidden="true">&bull;</span>
                        <a href="<?= e(appUrl('become-a-partner.php')) ?>" class="font-semibold text-sky-700 transition hover:text-[#002d54]">
                            Become a Partner
                        </a>
                        <span class="text-slate-300" aria-hidden="true">&bull;</span>
                        <a href="<?= e(appUrl('student-login.php')) ?>" class="font-medium text-slate-600 transition hover:text-slate-900">
                            Student Login
                        </a>
                    </div>
                </section>
            </div>
        </main>
    </div>

    <script>
    (function () {
        const toggleBtn = document.getElementById('togglePwdBtn');
        const pwdInput  = document.getElementById('inst-pass');
        const pwdIcon   = document.getElementById('togglePwdIcon');
        if (toggleBtn && pwdInput) {
            toggleBtn.addEventListener('click', function () {
                const show = pwdInput.type === 'password';
                pwdInput.type = show ? 'text' : 'password';
                toggleBtn.setAttribute('aria-pressed', show ? 'true' : 'false');
                toggleBtn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                if (pwdIcon) {
                    pwdIcon.className = show ? 'fas fa-eye-slash text-sm' : 'fas fa-eye text-sm';
                }
            });
        }

        const form = document.getElementById('instLoginForm');
        if (form) {
            form.addEventListener('submit', function () {
                const btn = document.getElementById('instLoginBtn');
                if (btn) {
                    btn.disabled = true;
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i><span>Signing In...</span>';
                }
            });
        }
    })();
    </script>
</body>
</html>
