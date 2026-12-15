<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (INSTITUTE_IS_DELEGATED) {
    flashSet('inst_portal_err', 'Password changes must be performed by the Institute Account holder directly.');
    header('Location: ' . instituteUrl('index.php'));
    exit;
}

$isForcedFirstLogin = ((int)($__instUser['must_change_password'] ?? 0) === 1);
$error = '';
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

$csrf = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/includes/head.php'; ?>
    <title>Change Password — <?= e($__instCentre['centre_name'] ?? 'Institute Portal') ?></title>
</head>
<body>
    <?php if (!$isForcedFirstLogin): ?>
        <?php include __DIR__ . '/includes/header.php'; ?>
    <?php else: ?>
        <div class="container py-5" style="max-width:520px;">
    <?php endif; ?>

    <?= renderListingPageHeader([
        'title'       => $isForcedFirstLogin ? 'Set Your New Institute Password' : 'Change Portal Password',
        'description' => 'Update your Authorized Institute Portal account credentials.',
        'icon'        => 'fas fa-key',
        'breadcrumbs' => $isForcedFirstLogin ? [] : [
            ['label' => 'Institute Portal', 'url' => instituteUrl('index.php')],
            ['label' => 'Change Password'],
        ],
    ]) ?>
    <?php if (!$isForcedFirstLogin): ?>
        <?= renderListingMobileHeader([
            'title'       => 'Change Password',
            'back_url'    => instituteUrl('index.php'),
            'show_search' => false,
        ]) ?>
    <?php endif; ?>

    <?php if ($isForcedFirstLogin): ?>
    <div class="alert alert-warning rounded-2xl text-xs mb-4">
        <strong>First-Login Security Step:</strong> You signed in with a temporary administrator-issued password. Please choose a strong personal password (10+ characters) before accessing your Institute Portal.
    </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?><div class="alert alert-danger rounded-2xl"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success !== ''): ?><div class="alert alert-success rounded-2xl"><?= e($success) ?></div><?php endif; ?>

    <div class="glass-card max-w-lg">
        <form method="POST" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />

            <?php if (!$isForcedFirstLogin): ?>
            <div>
                <label class="form-label text-xs font-bold">Current Password *</label>
                <input type="password" name="current_password" required class="form-control" autocomplete="current-password" />
            </div>
            <?php endif; ?>

            <div>
                <label class="form-label text-xs font-bold">New Password (minimum 10 characters) *</label>
                <input type="password" name="new_password" required minlength="10" class="form-control" autocomplete="new-password" />
            </div>

            <div>
                <label class="form-label text-xs font-bold">Confirm New Password *</label>
                <input type="password" name="confirm_password" required minlength="10" class="form-control" autocomplete="new-password" />
            </div>

            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary" style="background:#002d54;border-color:#002d54;">Update Password</button>
                <?php if ($isForcedFirstLogin): ?>
                    <a href="logout.php" class="btn btn-outline-secondary">Sign Out</a>
                <?php else: ?>
                    <a href="<?= e(instituteUrl('index.php')) ?>" class="btn btn-outline-secondary">Back to Dashboard</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if (!$isForcedFirstLogin): ?>
        <?php include __DIR__ . '/includes/footer.php'; ?>
    <?php else: ?>
        </div>
    <?php endif; ?>
</body>
</html>
