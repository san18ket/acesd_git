<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';

$setupCheck = isSetupAvailable();
if (!$setupCheck['allowed']) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    $lockHeading = $setupCheck['reason'] === 'locked' ? '403 &mdash; Setup Locked' : '403 &mdash; Setup Unavailable';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="robots" content="noindex, nofollow">'
       . '<title>' . $lockHeading . ' &mdash; ' . e(APP_NAME) . '</title>'
       . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#0f172a;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px;}'
       . '.card{max-width:460px;width:100%;background:#fff;border-radius:16px;padding:32px;text-align:center;box-shadow:0 20px 50px rgba(0,0,0,.35);}'
       . 'h1{font-size:1.3rem;color:#991b1b;margin:0 0 10px;}p{color:#475569;font-size:.92rem;line-height:1.6;margin:0 0 20px;}'
       . 'a{display:inline-block;padding:10px 22px;background:#002d54;color:#fff;text-decoration:none;border-radius:50px;font-weight:700;font-size:.9rem;}</style></head>'
       . '<body><div class="card"><h1>' . $lockHeading . '</h1>'
       . '<p>' . e($setupCheck['message']) . '</p>'
       . '<a href="' . e(appUrl('login.php')) . '">Go to Admin Login</a></div></body></html>';
    exit;
}

$company  = function_exists('getCompanyDetails') ? getCompanyDetails() : [];
$logoFile = !empty($company['logo']) ? resolveUploadUrl('company', (string)$company['logo']) : '';
$siteName = !empty($company['name']) ? (string)$company['name'] : APP_NAME;

$error   = '';
$oldName = '';
$oldMail = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please refresh and try again.';
    } else {
        $oldName    = trim((string)($_POST['name'] ?? ''));
        $oldMail    = trim((string)($_POST['email'] ?? ''));
        $password   = (string)($_POST['password'] ?? '');
        $confirm    = (string)($_POST['password_confirm'] ?? '');
        $setupToken = (string)($_POST['setup_token'] ?? '');

        if ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $res = createInitialAdmin($oldName, $oldMail, $password, $setupToken);
            if ($res['success']) {
                rotateCsrfToken();
                $_SESSION['setup_success'] = 'Administrator account created. Please sign in.';
                redirect(appUrl('login.php'));
            }
            $error = $res['message'] ?? 'Unable to create administrator.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
  <meta name="robots" content="noindex, nofollow" />
  <title>Initial Administrator Setup &mdash; <?= e($siteName) ?></title>
  <link rel="icon" href="<?= $logoFile !== '' ? e($logoFile) : 'data:,' ?>" />
  <?= renderViteAssets(['assets/src/css/auth.css']) ?>
</head>
<body class="auth-page auth-page--setup">
  <main class="setup-shell" aria-label="First-Time Administrator Setup">
    <header class="setup-header">
      <div class="setup-brand-row">
        <div class="setup-emblem" aria-hidden="true">
          <?php if ($logoFile !== ''): ?>
            <img src="<?= e($logoFile) ?>" alt="<?= e($siteName) ?>" onerror="this.style.display='none'">
          <?php else: ?>
            <div class="setup-emblem-fallback"><?= e(mb_substr($siteName, 0, 1)) ?></div>
          <?php endif; ?>
        </div>
        <div class="setup-header-text">
          <div class="setup-pill">
            <i class="fa-solid fa-shield-halved" style="color: #fde68a;" aria-hidden="true"></i>
            <span>First-Time Installation</span>
          </div>
          <h1>Create Primary Administrator</h1>
          <div class="setup-header-sub"><?= e($siteName) ?> &middot; System Initialization Console</div>
        </div>
      </div>
      <a href="<?= e(appUrl('')) ?>" class="setup-back-link">
        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
        <span>Back to Site</span>
      </a>
    </header>

    <div class="setup-body">
      <?php if ($error): ?>
        <div class="error-msg" role="alert">
          <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
          <span><?= e($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" autocomplete="off" data-password-match-form>
        <?= csrfField() ?>

        <section class="setup-section" aria-labelledby="setup-step-token">
          <div class="setup-section-heading" id="setup-step-token">
            <span class="setup-step-tag">01</span>
            <span>Installation Verification</span>
          </div>
          <div class="input-group-custom">
            <label for="setup-token"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Installation Setup Token</label>
            <div class="input-wrapper">
              <i class="fa-solid fa-file-shield input-icon" aria-hidden="true"></i>
              <input
                type="password"
                id="setup-token"
                name="setup_token"
                required
                autocomplete="one-time-code"
                placeholder="Enter installation setup token"
              />
            </div>
          </div>
        </section>

        <section class="setup-section" aria-labelledby="setup-step-admin">
          <div class="setup-section-heading" id="setup-step-admin">
            <span class="setup-step-tag">02</span>
            <span>Primary Administrator Account</span>
          </div>
          <div class="setup-grid">
            <div class="input-group-custom">
              <label for="setup-name"><i class="fa-regular fa-user" aria-hidden="true"></i> Administrator Name</label>
              <div class="input-wrapper">
                <i class="fa-regular fa-id-badge input-icon" aria-hidden="true"></i>
                <input
                  type="text"
                  id="setup-name"
                  name="name"
                  required
                  value="<?= e($oldName) ?>"
                  placeholder="e.g. Registrar Admin"
                  autocomplete="name"
                />
              </div>
            </div>

            <div class="input-group-custom">
              <label for="setup-email"><i class="fa-regular fa-envelope" aria-hidden="true"></i> Administrator Email</label>
              <div class="input-wrapper">
                <i class="fa-regular fa-envelope input-icon" aria-hidden="true"></i>
                <input
                  type="email"
                  id="setup-email"
                  name="email"
                  required
                  value="<?= e($oldMail) ?>"
                  placeholder="admin@yourdomain.org"
                  autocomplete="email"
                />
              </div>
            </div>

            <div class="input-group-custom">
              <label for="setup-password"><i class="fa-solid fa-lock" aria-hidden="true"></i> Password</label>
              <div class="input-wrapper has-toggle">
                <i class="fa-solid fa-key input-icon" aria-hidden="true"></i>
                <input
                  type="password"
                  id="setup-password"
                  name="password"
                  required
                  minlength="8"
                  placeholder="Minimum 8 characters"
                  autocomplete="new-password"
                />
                <button
                  type="button"
                  class="password-toggle-btn"
                  data-password-toggle="setup-password"
                  data-label-show="Show password"
                  data-label-hide="Hide password"
                  aria-controls="setup-password"
                  aria-label="Show password"
                  aria-pressed="false"
                >
                  <i class="fa-regular fa-eye" aria-hidden="true"></i>
                </button>
              </div>
              <div class="field-hint">Use at least 8 characters.</div>
            </div>

            <div class="input-group-custom">
              <label for="setup-password-confirm"><i class="fa-regular fa-square-check" aria-hidden="true"></i> Confirm Password</label>
              <div class="input-wrapper has-toggle">
                <i class="fa-solid fa-shield-check input-icon" aria-hidden="true"></i>
                <input
                  type="password"
                  id="setup-password-confirm"
                  name="password_confirm"
                  required
                  minlength="8"
                  placeholder="Re-enter password"
                  autocomplete="new-password"
                />
                <button
                  type="button"
                  class="password-toggle-btn"
                  data-password-toggle="setup-password-confirm"
                  data-label-show="Show confirm password"
                  data-label-hide="Hide confirm password"
                  aria-controls="setup-password-confirm"
                  aria-label="Show confirm password"
                  aria-pressed="false"
                >
                  <i class="fa-regular fa-eye" aria-hidden="true"></i>
                </button>
              </div>
              <div class="field-hint" data-match-feedback data-default-text="Re-enter the exact password to confirm.">Re-enter the exact password to confirm.</div>
            </div>
          </div>
        </section>

        <div class="setup-submit-wrap">
          <button type="submit" class="btn-glow">
            <i class="fa-solid fa-user-check" aria-hidden="true"></i>
            <span>Complete Administrator Setup</span>
          </button>
        </div>

        <div class="setup-footer-note">
          <i class="fa-solid fa-lock" aria-hidden="true"></i>
          <span>This setup page locks permanently once an active administrator is created.</span>
        </div>
      </form>
    </div>
  </main>
  <?= renderViteAssets(['assets/src/js/auth.js']) ?>
</body>
</html>
