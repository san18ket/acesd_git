<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (INSTITUTE_IS_DELEGATED) {
    flashSet('inst_portal_err', 'Account credentials must be managed by the Institute Account holder directly.');
    header('Location: ' . instituteUrl('index.php'));
    exit;
}

$isForcedFirstLogin = ((int)($__instUser['must_change_password'] ?? 0) === 1);
$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Security token invalid or expired. Please refresh and try again.';
    } else {
        $action = trim((string)($_POST['action'] ?? 'change_password'));

        if ($action === 'change_username' && !$isForcedFirstLogin) {
            $newUsername = (string)($_POST['new_username'] ?? '');
            $currentPwd  = (string)($_POST['current_password_username'] ?? '');
            $res = changeOwnInstituteUsername(INSTITUTE_ACCOUNT_ID, $newUsername, $currentPwd);
            if (!empty($res['success'])) {
                $success    = (string)$res['message'];
                $__instUser = getInstituteAccountById(INSTITUTE_ACCOUNT_ID) ?: $__instUser;
            } else {
                $error = (string)($res['message'] ?? 'Unable to update username.');
            }
        } elseif ($action === 'change_password') {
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
                    $success    = 'Your Institute Portal password has been updated securely.';
                    $__instUser = getInstituteAccountById(INSTITUTE_ACCOUNT_ID) ?: $__instUser;
                } else {
                    $error = (string)($res['message'] ?? 'Unable to update password.');
                }
            }
        } else {
            $error = 'Action is not permitted right now.';
        }
    }
}

$csrf       = ensureCsrfToken();
$centreName = (string)($__instCentre['centre_name'] ?? 'Institute Portal');
$centreCode = (string)($__instCentre['centre_code'] ?? '');
$username   = (string)($__instUser['username'] ?? '');
$fullName   = (string)($__instUser['full_name'] ?? $centreName);
$pwdChanged = !empty($__instUser['password_changed_at']) ? date('d M Y, h:i A', strtotime((string)$__instUser['password_changed_at'])) : 'Not updated yet';
$lastLogin  = !empty($__instUser['last_login_at']) ? date('d M Y, h:i A', strtotime((string)$__instUser['last_login_at'])) : 'Current Session';
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/includes/head.php'; ?>
    <title><?= $isForcedFirstLogin ? 'Set New Password' : 'My Account' ?> — <?= e($centreName) ?></title>
    <style>
        .ipw-input {
            width: 100%;
            min-height: 44px;
            padding: 10px 44px 10px 14px;
            border-radius: 11px;
            border: 1.5px solid #cbd5e1;
            background: #f8fafc;
            color: #0f172a;
            font-size: 0.9rem;
            transition: border-color .16s ease, box-shadow .16s ease, background .16s ease;
        }
        .ipw-input:focus {
            outline: none;
            border-color: #0B1F3A;
            background: #ffffff;
            box-shadow: 0 0 0 3px rgba(11, 31, 58, 0.14);
        }
        .ipw-toggle-btn {
            position: absolute;
            top: 50%;
            right: 4px;
            transform: translateY(-50%);
            width: 36px;
            height: 36px;
            border: 0;
            background: transparent;
            color: #64748b;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .ipw-toggle-btn:hover {
            color: #0B1F3A;
            background: #f1f5f9;
        }
    </style>
</head>
<body class="<?= $isForcedFirstLogin ? 'min-h-screen bg-slate-100 text-slate-900 antialiased' : '' ?>">
    <?php if (!$isForcedFirstLogin): ?>
        <?php include __DIR__ . '/includes/header.php'; ?>
        <div class="bookings-page-view pb-24 lg:pb-8">
            <?= renderListingMobileHeader([
                'title'       => 'My Account',
                'back_url'    => instituteUrl('index.php'),
                'show_search' => false,
            ]) ?>
    <?php else: ?>
        <div class="max-w-3xl mx-auto px-4 py-8 sm:px-6 lg:px-8">
    <?php endif; ?>

            <div class="vapp-pms-wrap">
                <!-- Header Banner -->
                <div class="client-header">
                    <div class="header-content">
                        <div class="header-with-actions">
                            <div class="header-title-section">
                                <div class="client-title-row">
                                    <h1 class="client-title"><?= $isForcedFirstLogin ? 'Set Your New Portal Password' : 'My Account' ?></h1>
                                    <span class="header-status-pill <?= $isForcedFirstLogin ? 'is-warning' : 'is-success' ?>">
                                        <?= $isForcedFirstLogin ? 'Password Change Required' : 'Active Partner' ?>
                                    </span>
                                    <?php if ($centreCode !== ''): ?>
                                        <span class="header-status-pill font-mono"><?= e($centreCode) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="client-meta">
                                    <span class="client-meta-item">
                                        <i class="fa-solid fa-building-columns"></i>
                                        <span><?= e($centreName) ?></span>
                                    </span>
                                    <?php if ($username !== ''): ?>
                                    <span class="client-meta-item">
                                        <i class="fa-solid fa-user-shield"></i>
                                        <span class="font-mono"><?= e($username) ?></span>
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="action-buttons">
                                <?php if ($isForcedFirstLogin): ?>
                                    <a href="logout.php" class="vapp-btn-action">
                                        <i class="fa-solid fa-right-from-bracket"></i>
                                        <span>Sign Out</span>
                                    </a>
                                <?php else: ?>
                                    <a href="<?= e(instituteUrl('profile/index.php')) ?>" class="vapp-btn-action">
                                        <i class="fa-solid fa-building"></i>
                                        <span>Institute Profile</span>
                                    </a>
                                    <a href="<?= e(instituteUrl('index.php')) ?>" class="vapp-btn-action">
                                        <i class="fa-solid fa-arrow-left"></i>
                                        <span>Dashboard</span>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="mb-4 flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800" role="alert">
                        <i class="fas fa-circle-exclamation mt-0.5 shrink-0 text-rose-600"></i>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($success !== ''): ?>
                    <div class="mb-4 flex items-start gap-2.5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800" role="status">
                        <i class="fas fa-circle-check mt-0.5 shrink-0 text-emerald-600"></i>
                        <span><?= e($success) ?></span>
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-1 <?= $isForcedFirstLogin ? '' : 'xl:grid-cols-12' ?> gap-5 items-start">
                    <?php if (!$isForcedFirstLogin): ?>
                    <!-- Left: My Account Overview + Change Username -->
                    <div class="xl:col-span-5 space-y-5">
                        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3 mb-4">
                                <h2 class="text-sm font-bold text-[#0B1F3A] mb-0"><i class="fa-solid fa-id-badge text-sky-600 mr-2"></i>Login Details</h2>
                                <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 ring-1 ring-emerald-200">Verified</span>
                            </div>
                            <div class="space-y-3 text-xs">
                                <div class="flex items-start justify-between gap-3 border-b border-dashed border-slate-200 pb-2.5">
                                    <span class="text-slate-500 font-medium">Institute Name</span>
                                    <strong class="text-slate-900 text-right break-words"><?= e($centreName) ?></strong>
                                </div>
                                <div class="flex items-center justify-between gap-3 border-b border-dashed border-slate-200 pb-2.5">
                                    <span class="text-slate-500 font-medium">Center Code</span>
                                    <code class="font-mono font-bold text-slate-800"><?= e($centreCode) ?></code>
                                </div>
                                <div class="flex items-center justify-between gap-3 border-b border-dashed border-slate-200 pb-2.5">
                                    <span class="text-slate-500 font-medium">Account Holder</span>
                                    <strong class="text-slate-900 text-right"><?= e($fullName) ?></strong>
                                </div>
                                <div class="flex items-center justify-between gap-3 border-b border-dashed border-slate-200 pb-2.5">
                                    <span class="text-slate-500 font-medium">Current Username</span>
                                    <div class="flex items-center gap-2">
                                        <code id="myUsernameCode" class="rounded-lg bg-slate-100 px-2 py-0.5 font-mono font-bold text-[#0B1F3A] break-all"><?= e($username) ?></code>
                                        <button type="button" id="copyUsernameBtn" class="inline-flex min-h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
                                            <i class="fa-regular fa-copy"></i> Copy
                                        </button>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between gap-3 border-b border-dashed border-slate-200 pb-2.5">
                                    <span class="text-slate-500 font-medium">Last Password Update</span>
                                    <strong class="text-slate-700 text-right"><?= e($pwdChanged) ?></strong>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-slate-500 font-medium">Last Sign-In</span>
                                    <strong class="text-slate-700 text-right"><?= e($lastLogin) ?></strong>
                                </div>
                            </div>

                            <div class="mt-4 flex flex-wrap gap-2">
                                <button type="button" id="toggleChangeUserBtn" class="min-h-10 flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl border border-[#0B1F3A]/20 bg-slate-50 px-3 text-xs font-bold text-[#0B1F3A] hover:bg-slate-100 cursor-pointer">
                                    <i class="fas fa-user-pen"></i> Change Username
                                </button>
                                <a href="#changePwdCard" class="min-h-10 flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#0B1F3A] px-3 text-xs font-bold text-white hover:bg-[#13325b] no-underline">
                                    <i class="fas fa-key"></i> Change Password
                                </a>
                            </div>
                        </div>

                        <!-- Change Username Form (own account only) -->
                        <div id="changeUsernameCard" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h3 class="text-sm font-bold text-[#0B1F3A] mb-1"><i class="fas fa-user-pen text-sky-600 mr-2"></i>Change Username</h3>
                            <p class="text-xs text-slate-500 mb-4">You may only update your own portal username. Confirm with your current password.</p>
                            <form method="POST" class="space-y-3.5">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="change_username" />
                                <div>
                                    <label class="mb-1 block text-xs font-bold text-slate-700">Current Username</label>
                                    <input type="text" readonly value="<?= e($username) ?>" class="w-full min-h-10 rounded-xl border border-slate-200 bg-slate-100 px-3.5 font-mono text-sm text-slate-600" />
                                </div>
                                <div>
                                    <label for="new_username_self" class="mb-1 block text-xs font-bold text-slate-700">New Username <span class="text-rose-600">*</span></label>
                                    <input type="text" id="new_username_self" name="new_username" required minlength="4" maxlength="60" pattern="[a-zA-Z0-9_.\-]{4,60}" autocomplete="off" placeholder="e.g. myinstitute_2026" class="w-full min-h-11 rounded-xl border border-slate-300 bg-white px-3.5 font-mono text-sm text-slate-900 focus:border-[#0B1F3A] focus:outline-none focus:ring-2 focus:ring-[#0B1F3A]/15" />
                                </div>
                                <div>
                                    <label for="cur_pwd_user" class="mb-1 block text-xs font-bold text-slate-700">Current Password <span class="text-rose-600">*</span></label>
                                    <div class="relative">
                                        <input type="password" id="cur_pwd_user" name="current_password_username" required autocomplete="current-password" placeholder="Verify your current password" class="ipw-input" />
                                        <button type="button" data-pwd-toggle="cur_pwd_user" aria-label="Show password" class="ipw-toggle-btn"><i class="fas fa-eye text-sm"></i></button>
                                    </div>
                                </div>
                                <button type="submit" class="w-full min-h-11 rounded-xl bg-[#0B1F3A] px-4 text-sm font-bold text-white hover:bg-[#13325b] cursor-pointer border-0">
                                    Save Changes
                                </button>
                            </form>
                        </div>

                        <div class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600 flex items-start gap-2.5">
                            <i class="fas fa-circle-info text-[#0B1F3A] mt-0.5 shrink-0"></i>
                            <span>Forgot your password and cannot sign in? Contact the authorized <strong>ACESD Main Administrator</strong> for verified credential recovery.</span>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Right: Change Password Form -->
                    <div class="<?= $isForcedFirstLogin ? '' : 'xl:col-span-7' ?>">
                        <div id="changePwdCard" class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6 shadow-xs">
                            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3 mb-4">
                                <div>
                                    <h2 class="text-base font-bold text-[#0B1F3A] mb-0.5">
                                        <i class="fa-solid fa-key text-amber-600 mr-2"></i><?= $isForcedFirstLogin ? 'Create Your Personal Password' : 'Change Password' ?>
                                    </h2>
                                    <p class="text-xs text-slate-500 mb-0">
                                        <?= $isForcedFirstLogin
                                            ? 'Replace your administrator-issued temporary password to unlock the Institute Portal.'
                                            : 'Use at least 15 characters. Long passwords and memorable passphrases are supported.' ?>
                                    </p>
                                </div>
                            </div>

                            <form id="changePwdForm" method="POST" class="space-y-4">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="change_password" />

                                <?php if (!$isForcedFirstLogin): ?>
                                    <div>
                                        <label for="current_password" class="mb-1 block text-xs font-bold text-slate-700">
                                            Current Password <span class="text-rose-600">*</span>
                                        </label>
                                        <div class="relative">
                                            <input id="current_password" type="password" name="current_password" required autocomplete="current-password" placeholder="Enter your current password" class="ipw-input" />
                                            <button type="button" data-pwd-toggle="current_password" aria-label="Show current password" class="ipw-toggle-btn">
                                                <i class="fas fa-eye text-sm"></i>
                                            </button>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <div>
                                    <label for="new_password" class="mb-1 block text-xs font-bold text-slate-700">
                                        New Password <span class="font-normal text-slate-400">(minimum 15 characters)</span> <span class="text-rose-600">*</span>
                                    </label>
                                    <div class="relative">
                                        <input id="new_password" type="password" name="new_password" required minlength="15" autocomplete="new-password" placeholder="Enter a strong password or passphrase" class="ipw-input" />
                                        <button type="button" data-pwd-toggle="new_password" aria-label="Show new password" class="ipw-toggle-btn">
                                            <i class="fas fa-eye text-sm"></i>
                                        </button>
                                    </div>
                                    <div class="mt-2 flex items-center justify-between text-[11px] text-slate-500">
                                        <span id="pwdLenInfo">0 / 15 characters minimum</span>
                                        <span id="pwdStrengthLabel" class="font-bold text-slate-400">Not entered</span>
                                    </div>
                                </div>

                                <div>
                                    <label for="confirm_password" class="mb-1 block text-xs font-bold text-slate-700">
                                        Confirm New Password <span class="text-rose-600">*</span>
                                    </label>
                                    <div class="relative">
                                        <input id="confirm_password" type="password" name="confirm_password" required minlength="15" autocomplete="new-password" placeholder="Re-enter your new password" class="ipw-input" />
                                        <button type="button" data-pwd-toggle="confirm_password" aria-label="Show confirm password" class="ipw-toggle-btn">
                                            <i class="fas fa-eye text-sm"></i>
                                        </button>
                                    </div>
                                    <p id="pwdMatchHint" class="mt-1.5 mb-0 hidden text-xs font-semibold"></p>
                                </div>

                                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-t border-slate-100 pt-4">
                                    <span class="text-xs text-slate-500">Choose a password different from your previous password.</span>
                                    <button id="updatePwdBtn" type="submit" class="min-h-11 shrink-0 whitespace-nowrap inline-flex items-center justify-center gap-2 rounded-xl bg-[#0B1F3A] px-6 text-sm font-bold text-white hover:bg-[#13325b] cursor-pointer border-0">
                                        <i class="fas fa-shield-halved"></i>
                                        <span><?= $isForcedFirstLogin ? 'Save Password & Enter Portal' : 'Save Changes' ?></span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

    <?php if (!$isForcedFirstLogin): ?>
        </div>
        <?php include __DIR__ . '/includes/footer.php'; ?>
    <?php else: ?>
        </div>
    <?php endif; ?>

    <script>
    (function () {
        document.querySelectorAll('[data-pwd-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const input = document.getElementById(btn.getAttribute('data-pwd-toggle'));
                const icon  = btn.querySelector('i');
                if (!input) return;
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                if (icon) icon.className = show ? 'fas fa-eye-slash text-sm' : 'fas fa-eye text-sm';
            });
        });

        document.getElementById('copyUsernameBtn')?.addEventListener('click', function () {
            const val = document.getElementById('myUsernameCode')?.textContent?.trim() || '';
            if (!val) return;
            const done = () => {
                if (typeof adminShowToast === 'function') adminShowToast('success', 'Username copied to clipboard.');
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(val).then(done).catch(() => {});
            } else {
                const ta = document.createElement('textarea');
                ta.value = val;
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); done(); } catch (e) {}
                ta.remove();
            }
        });

        document.getElementById('toggleChangeUserBtn')?.addEventListener('click', function () {
            const card = document.getElementById('changeUsernameCard');
            if (card) {
                card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                document.getElementById('new_username_self')?.focus();
            }
        });

        const newPwd    = document.getElementById('new_password');
        const confPwd   = document.getElementById('confirm_password');
        const lenInfo   = document.getElementById('pwdLenInfo');
        const label     = document.getElementById('pwdStrengthLabel');
        const matchHint = document.getElementById('pwdMatchHint');

        const evaluate = function () {
            const val  = newPwd ? newPwd.value : '';
            const cval = confPwd ? confPwd.value : '';
            if (lenInfo) {
                lenInfo.textContent = val.length + ' / 15 characters minimum';
                lenInfo.className = val.length >= 15 ? 'font-semibold text-emerald-700' : 'text-slate-500';
            }
            if (label) {
                if (val.length === 0) { label.textContent = 'Not entered'; label.className = 'font-bold text-slate-400'; }
                else if (val.length < 15) { label.textContent = 'Too short'; label.className = 'font-bold text-rose-600'; }
                else if (val.length < 20) { label.textContent = 'Good'; label.className = 'font-bold text-sky-700'; }
                else { label.textContent = 'Strong'; label.className = 'font-bold text-emerald-700'; }
            }
            if (matchHint) {
                if (!cval) { matchHint.classList.add('hidden'); }
                else if (val === cval) {
                    matchHint.className = 'mt-1.5 mb-0 text-xs font-semibold text-emerald-700';
                    matchHint.textContent = 'Passwords match.';
                } else {
                    matchHint.className = 'mt-1.5 mb-0 text-xs font-semibold text-rose-600';
                    matchHint.textContent = 'Passwords do not match.';
                }
            }
        };

        newPwd?.addEventListener('input', evaluate);
        confPwd?.addEventListener('input', evaluate);
    })();
    </script>
</body>
</html>
