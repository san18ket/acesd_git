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
                $__instUser = getPdo()->query('SELECT * FROM `institute_accounts` WHERE `id` = ' . (int)INSTITUTE_ACCOUNT_ID . ' LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: $__instUser;
            } else {
                $error = (string)($res['message'] ?? 'Unable to update password.');
            }
        }
    }
}

$csrf       = ensureCsrfToken();
$__company  = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
$siteName   = !empty($__company['name']) ? (string)$__company['name'] : 'ACESD';
$centreName = (string)($__instCentre['centre_name'] ?? 'Institute Portal');
$centreCode = (string)($__instCentre['centre_code'] ?? '');
$username   = (string)($__instUser['username'] ?? '');
$fullName   = (string)($__instUser['full_name'] ?? $centreName);
$userEmail  = (string)($__instUser['email'] ?? ($__instCentre['email'] ?? ''));
$pwdChanged = !empty($__instUser['password_changed_at']) ? date('d M Y, h:i A', strtotime((string)$__instUser['password_changed_at'])) : 'Not updated yet';
$lastLogin  = !empty($__instUser['last_login_at']) ? date('d M Y, h:i A', strtotime((string)$__instUser['last_login_at'])) : 'Current Session';
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/includes/head.php'; ?>
    <title>Change Password — <?= e($centreName) ?></title>
    <style>
        .ipw-input-wrap {
            position: relative;
        }
        .ipw-input-icon {
            position: absolute;
            top: 50%;
            left: 14px;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.85rem;
            pointer-events: none;
        }
        .ipw-input {
            width: 100%;
            padding: 11px 44px 11px 40px;
            border-radius: 11px;
            border: 1.5px solid #cbd5e1;
            background: #f8fafc;
            color: #0f172a;
            font-size: 0.9rem;
            font-weight: 500;
            transition: border-color .16s ease, box-shadow .16s ease, background .16s ease;
        }
        .ipw-input:hover {
            border-color: #94a3b8;
            background: #ffffff;
        }
        .ipw-input:focus {
            outline: none;
            border-color: #0284c7;
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(2, 132, 199, 0.14);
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
            transition: color .15s, background .15s;
        }
        .ipw-toggle-btn:hover {
            color: #002d54;
            background: #f1f5f9;
        }
        .ipw-req-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 9px 12px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            font-size: 0.82rem;
            color: #475569;
            transition: all .16s ease;
        }
        .ipw-req-item.is-met {
            border-color: #a7f3d0;
            background: #ecfdf5;
            color: #065f46;
            font-weight: 600;
        }
        .ipw-req-dot {
            width: 22px;
            height: 22px;
            border-radius: 999px;
            background: #e2e8f0;
            color: #64748b;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.65rem;
            flex-shrink: 0;
            transition: all .16s ease;
        }
        .ipw-req-item.is-met .ipw-req-dot {
            background: #059669;
            color: #ffffff;
        }
        .ipw-submit-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 11px 24px;
            border-radius: 11px;
            border: 0;
            background: linear-gradient(135deg, #002d54 0%, #0369a1 100%);
            color: #ffffff;
            font-size: 0.9rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 8px 20px -5px rgba(0, 45, 84, 0.35);
            transition: transform .15s ease, filter .15s ease;
        }
        .ipw-submit-btn:hover {
            filter: brightness(1.08);
            transform: translateY(-1px);
        }
        .ipw-submit-btn:disabled {
            opacity: 0.65;
            cursor: not-allowed;
            transform: none;
        }
    </style>
</head>
<body class="<?= $isForcedFirstLogin ? 'min-h-screen bg-slate-100 text-slate-900 antialiased' : '' ?>">
    <?php if (!$isForcedFirstLogin): ?>
        <?php include __DIR__ . '/includes/header.php'; ?>
        <div class="bookings-page-view">
            <?= renderListingMobileHeader([
                'title'       => 'Change Password',
                'back_url'    => instituteUrl('index.php'),
                'show_search' => false,
            ]) ?>
    <?php else: ?>
        <div class="max-w-5xl mx-auto px-4 py-8 sm:px-6 lg:px-8">
    <?php endif; ?>

            <div class="vapp-pms-wrap">
                <!-- Executive Navy Hero Header Banner -->
                <div class="client-header">
                    <div class="header-content">
                        <div class="header-with-actions">
                            <div class="header-title-section">
                                <div class="client-title-row">
                                    <h1 class="client-title"><?= $isForcedFirstLogin ? 'Set Your New Portal Password' : 'Account Security & Password' ?></h1>
                                    <span class="header-status-pill <?= $isForcedFirstLogin ? 'is-warning' : 'is-success' ?>">
                                        <?= $isForcedFirstLogin ? 'First-Login Required' : 'Account Protected' ?>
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
                                    <span class="client-meta-item">
                                        <i class="fa-solid fa-clock-rotate-left"></i>
                                        <span>Updated: <?= e($pwdChanged) ?></span>
                                    </span>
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
                                        <span>My Institute</span>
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
                    <div class="alert alert-danger flex items-center gap-2.5 rounded-2xl mb-4" role="alert">
                        <i class="fas fa-circle-exclamation shrink-0"></i>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($success !== ''): ?>
                    <div class="alert alert-success flex items-center gap-2.5 rounded-2xl mb-4" role="status">
                        <i class="fas fa-circle-check shrink-0"></i>
                        <span><?= e($success) ?></span>
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
                    <!-- Left Column: Account Profile & Security Standards -->
                    <div class="xl:col-span-5 space-y-5">
                        <div class="info-card">
                            <div class="card-header-modern">
                                <div class="card-title-section">
                                    <div class="card-icon-modern client"><i class="fa-solid fa-user-shield"></i></div>
                                    <h3 class="card-title-modern">Portal Account Details</h3>
                                </div>
                                <span class="card-badge">Active</span>
                            </div>
                            <div class="card-body-modern space-y-2.5 text-xs">
                                <div class="flex justify-between gap-3 border-b border-dashed border-slate-200 pb-2">
                                    <span class="text-slate-500 font-medium">Account Holder</span>
                                    <strong class="text-slate-900 text-right"><?= e($fullName) ?></strong>
                                </div>
                                <div class="flex justify-between gap-3 border-b border-dashed border-slate-200 pb-2">
                                    <span class="text-slate-500 font-medium">Institute</span>
                                    <strong class="text-slate-900 text-right"><?= e($centreName) ?></strong>
                                </div>
                                <div class="flex justify-between gap-3 border-b border-dashed border-slate-200 pb-2">
                                    <span class="text-slate-500 font-medium">Username</span>
                                    <strong class="font-mono text-[#002d54] text-right"><?= e($username !== '' ? $username : '—') ?></strong>
                                </div>
                                <div class="flex justify-between gap-3 border-b border-dashed border-slate-200 pb-2">
                                    <span class="text-slate-500 font-medium">Registered Email</span>
                                    <strong class="text-slate-700 text-right break-all"><?= e($userEmail !== '' ? $userEmail : '—') ?></strong>
                                </div>
                                <div class="flex justify-between gap-3 border-b border-dashed border-slate-200 pb-2">
                                    <span class="text-slate-500 font-medium">Last Password Change</span>
                                    <strong class="text-slate-800 text-right"><?= e($pwdChanged) ?></strong>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <span class="text-slate-500 font-medium">Last Sign-In</span>
                                    <strong class="text-slate-800 text-right"><?= e($lastLogin) ?></strong>
                                </div>
                            </div>
                        </div>

                        <div class="info-card !mb-0">
                            <div class="card-header-modern">
                                <div class="card-title-section">
                                    <div class="card-icon-modern creds"><i class="fa-solid fa-shield-halved"></i></div>
                                    <h3 class="card-title-modern">Password Standards</h3>
                                </div>
                                <span class="card-badge">Live Check</span>
                            </div>
                            <div class="card-body-modern space-y-2.5">
                                <div id="req-len" class="ipw-req-item">
                                    <span class="ipw-req-dot"><i class="fas fa-circle text-[6px]"></i></span>
                                    <span>At least <strong>8 characters</strong> (10+ recommended)</span>
                                </div>
                                <div id="req-case" class="ipw-req-item">
                                    <span class="ipw-req-dot"><i class="fas fa-circle text-[6px]"></i></span>
                                    <span>Both <strong>uppercase &amp; lowercase</strong> letters</span>
                                </div>
                                <div id="req-num" class="ipw-req-item">
                                    <span class="ipw-req-dot"><i class="fas fa-circle text-[6px]"></i></span>
                                    <span>Includes a <strong>number or special symbol</strong></span>
                                </div>
                                <div id="req-match" class="ipw-req-item">
                                    <span class="ipw-req-dot"><i class="fas fa-circle text-[6px]"></i></span>
                                    <span>New password &amp; confirmation match</span>
                                </div>

                                <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-[11px] leading-relaxed text-slate-600 flex items-start gap-2">
                                    <i class="fa-solid fa-lock text-[#002d54] mt-0.5 shrink-0"></i>
                                    <span>All credential updates are salted, bcrypt-hashed, and logged in ACESD security audit trails.</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column: Change Password Form -->
                    <div class="xl:col-span-7">
                        <div class="info-card !mb-0">
                            <div class="card-header-modern">
                                <div class="card-title-section">
                                    <div class="card-icon-modern contact"><i class="fa-solid fa-key"></i></div>
                                    <h3 class="card-title-modern"><?= $isForcedFirstLogin ? 'Create Personal Password' : 'Update Portal Password' ?></h3>
                                </div>
                                <span class="card-badge shrink-0">Bcrypt Secured</span>
                            </div>

                            <div class="card-body-modern">
                                <p class="text-xs text-slate-500 mb-4">
                                    <?= $isForcedFirstLogin
                                        ? 'Replace the temporary administrator password to unlock your Institute Portal.'
                                        : 'Enter your current password and choose a strong, unique replacement.' ?>
                                </p>
                                <form id="changePwdForm" method="POST" class="space-y-5">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />

                                    <?php if (!$isForcedFirstLogin): ?>
                                        <div>
                                            <label for="current_password" class="mb-1.5 block text-xs font-bold tracking-wide text-slate-700 uppercase">
                                                Current Password <span class="text-rose-600">*</span>
                                            </label>
                                            <div class="ipw-input-wrap">
                                                <i class="fas fa-key ipw-input-icon"></i>
                                                <input
                                                    id="current_password"
                                                    type="password"
                                                    name="current_password"
                                                    required
                                                    autocomplete="current-password"
                                                    placeholder="Enter your current password"
                                                    class="ipw-input"
                                                />
                                                <button type="button" data-pwd-toggle="current_password" aria-label="Show current password" class="ipw-toggle-btn">
                                                    <i class="fas fa-eye text-sm"></i>
                                                </button>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                    <div>
                                        <label for="new_password" class="mb-1.5 block text-xs font-bold tracking-wide text-slate-700 uppercase">
                                            New Password <span class="text-[11px] font-normal normal-case text-slate-400">(minimum 8 characters)</span> <span class="text-rose-600">*</span>
                                        </label>
                                        <div class="ipw-input-wrap">
                                            <i class="fas fa-lock ipw-input-icon"></i>
                                            <input
                                                id="new_password"
                                                type="password"
                                                name="new_password"
                                                required
                                                minlength="8"
                                                autocomplete="new-password"
                                                placeholder="Create a strong personal password"
                                                class="ipw-input"
                                            />
                                            <button type="button" data-pwd-toggle="new_password" aria-label="Show new password" class="ipw-toggle-btn">
                                                <i class="fas fa-eye text-sm"></i>
                                            </button>
                                        </div>

                                        <!-- Live Strength Meter -->
                                        <div class="mt-3 rounded-xl border border-slate-100 bg-slate-50/80 px-3.5 py-2.5 space-y-1.5">
                                            <div class="flex items-center justify-between text-xs">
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
                                        <label for="confirm_password" class="mb-1.5 block text-xs font-bold tracking-wide text-slate-700 uppercase">
                                            Confirm New Password <span class="text-rose-600">*</span>
                                        </label>
                                        <div class="ipw-input-wrap">
                                            <i class="fas fa-check-double ipw-input-icon"></i>
                                            <input
                                                id="confirm_password"
                                                type="password"
                                                name="confirm_password"
                                                required
                                                minlength="8"
                                                autocomplete="new-password"
                                                placeholder="Re-enter your new password"
                                                class="ipw-input"
                                            />
                                            <button type="button" data-pwd-toggle="confirm_password" aria-label="Show confirm password" class="ipw-toggle-btn">
                                                <i class="fas fa-eye text-sm"></i>
                                            </button>
                                        </div>
                                        <p id="pwdMatchHint" class="mt-2 mb-0 hidden items-center gap-1.5 text-xs font-semibold"></p>
                                    </div>

                                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                                        <p class="text-xs text-slate-500 mb-0">
                                            <i class="fa-solid fa-circle-info text-sky-600 mr-1"></i>
                                            Choose a password different from your current one.
                                        </p>
                                        <button id="updatePwdBtn" type="submit" class="ipw-submit-btn">
                                            <i class="fas fa-shield-check"></i>
                                            <span><?= $isForcedFirstLogin ? 'Save Password & Enter Portal' : 'Update Password' ?></span>
                                        </button>
                                    </div>
                                </form>
                            </div>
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
            const ico = el.querySelector('.ipw-req-dot i');
            el.classList.toggle('is-met', Boolean(ok));
            if (ico) {
                ico.className = ok ? 'fas fa-check text-[10px]' : 'fas fa-circle text-[6px]';
            }
        };

        const evaluate = function () {
            const val  = newPwd ? newPwd.value : '';
            const cval = confPwd ? confPwd.value : '';

            const hasMin  = val.length >= 8;
            const hasRec  = val.length >= 10;
            const hasCase = /[a-z]/.test(val) && /[A-Z]/.test(val);
            const hasNum  = /[0-9!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(val);
            const matches = val.length > 0 && val === cval;

            setReq('req-len', hasMin);
            setReq('req-case', hasCase);
            setReq('req-num', hasNum);
            setReq('req-match', matches);

            let score = 0;
            if (hasMin) score++;
            if (hasRec) score++;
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
                    matchHint.innerHTML = '<i class="fas fa-circle-check"></i><span>Passwords match</span>';
                } else {
                    matchHint.classList.remove('hidden', 'text-emerald-600');
                    matchHint.classList.add('flex', 'text-rose-600');
                    matchHint.innerHTML = '<i class="fas fa-circle-exclamation"></i><span>Passwords do not match yet</span>';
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
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span>Updating Password...</span>';
                }
            });
        }
    })();
    </script>
</body>
</html>
