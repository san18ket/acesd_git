<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';

if (!empty($_SESSION['admin_id'])) {
    redirect(adminUrl('index.php'));
}

$error   = (string)($_SESSION['login_error'] ?? '');
$setupOk = (string)($_SESSION['setup_success'] ?? '');
unset($_SESSION['login_error'], $_SESSION['setup_success']);

if (!hasAnyAdminAccount()) {
    if (isSetupAvailable()['allowed']) {
        redirect(appUrl('setup_admin.php'));
    }
    if ($error === '') {
        $error = 'Administrator access has not been configured. Please contact the system administrator.';
    }
}

$company  = getCompanyDetails();
$compLogo = !empty($company['logo']) ? resolveUploadUrl('company', (string)$company['logo']) : '';
$logoFile = $compLogo !== '' ? $compLogo : appUrl('assets/images/acesd-logo.jpg');
$siteName = !empty($company['name']) ? e($company['name']) : 'ACESD';
$logoSrc  = $logoFile;
$csrf     = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes, viewport-fit=cover" />
  <meta name="robots" content="noindex, nofollow" />
  <title><?= $siteName ?> &middot; Admin Login</title>
  <link rel="icon" href="<?= $logoFile ? e($logoSrc) : 'data:,' ?>" />
  <?= renderViteAssets(['assets/src/css/auth.css']) ?>
</head>
<body class="auth-page auth-page--login">
  <div class="auth-orbs" aria-hidden="true">
    <div class="orb orb1"></div>
    <div class="orb orb2"></div>
    <div class="orb orb3"></div>
  </div>

  <div class="login-container">
    <a href="<?= e(appUrl('')) ?>" class="back-btn"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to Site</a>
    <div class="brand-panel">
      <div class="brand-content">
        <div class="brand-logo-wrapper">
          <?php if ($logoFile): ?>
            <img src="<?= e($logoSrc) ?>" alt="logo" class="brand-logo" onerror="this.style.display='none'">
          <?php else: ?>
            <div class="brand-logo-placeholder"><?= e(mb_substr($siteName, 0, 1)) ?></div>
          <?php endif; ?>
        </div>
        <h1><?= $siteName ?></h1>
        <div class="brand-tagline"><i class="fa-solid fa-circle-check" style="color: #fde68a;" aria-hidden="true"></i> Official Admin Portal</div>
      </div>
    </div>

    <div class="login-panel">
      <div class="login-header">
        <h2>Sign in</h2>
        <i class="fa-solid fa-wand-magic-sparkles sun-icon" aria-hidden="true"></i>
      </div>
      <div class="login-sub">secure access &middot; admin console</div>

      <?php if ($setupOk): ?>
        <div class="success-msg"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> <?= e($setupOk) ?></div>
      <?php endif; ?>
      <?php if ($error): ?>
        <div class="error-msg"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> <?= e($error) ?></div>
      <?php endif; ?>

      <form method="POST" action="<?= e(appUrl('login_action.php')) ?>" data-auth-form>
        <?= csrfField() ?>
        <div class="input-group-custom">
          <label for="login-username"><i class="fa-regular fa-user" aria-hidden="true"></i> Username or Email</label>
          <div class="input-wrapper">
            <i class="fa-regular fa-envelope input-icon" aria-hidden="true"></i>
            <input type="text" id="login-username" name="username" placeholder="admin@acesd.org" required autocomplete="username" />
          </div>
        </div>
        <div class="input-group-custom">
          <label for="login-password"><i class="fa-solid fa-lock" aria-hidden="true"></i> Password</label>
          <div class="input-wrapper has-toggle">
            <i class="fa-solid fa-key input-icon" aria-hidden="true"></i>
            <input type="password" id="login-password" name="password" placeholder="••••••••" required autocomplete="current-password" />
            <button
              type="button"
              class="password-toggle-btn"
              data-password-toggle="login-password"
              data-label-show="Show password"
              data-label-hide="Hide password"
              aria-controls="login-password"
              aria-label="Show password"
              aria-pressed="false"
            >
              <i class="fa-regular fa-eye" aria-hidden="true"></i>
            </button>
          </div>
        </div>
        <button class="btn-glow" type="submit">
          <span>Login</span>
          <i class="fa-regular fa-circle-right" aria-hidden="true"></i>
        </button>
      </form>
      <p class="auth-mobile-footer">&copy; <?= date('Y') ?> <?= $siteName ?> &middot; Authorized Access</p>
    </div>
  </div>
  <?= renderViteAssets(['assets/src/js/auth.js']) ?>
</body>
</html>
