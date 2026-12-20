<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';

$token = trim((string)($_REQUEST['token'] ?? ''));
$rl    = consumeRateLimit('newsletter_unsub', 20, 300, '', 0, true);
if (!empty($rl['limited'])) {
    emitRateLimitHeaderAndRespond((int)$rl['retry_after'], false, 'Too many requests. Please wait a few minutes.');
}

$activePublicPage = 'unsubscribe';
$publicShell      = getPublicShellState();
$siteName         = $publicShell['siteName'];

$statusMessage = '';
$statusSuccess = false;
$tokenValid    = preg_match('/^[a-f0-9]{64}$/i', $token) === 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        $statusMessage = 'Security token expired or invalid. Please reload the unsubscribe link and try again.';
    } else {
        $res           = unsubscribeNewsletterByToken($token);
        $statusSuccess = !empty($res['success']);
        $statusMessage = (string)($res['message'] ?? 'Unable to process unsubscribe request.');
    }
} elseif (!$tokenValid) {
    http_response_code(400);
    $statusMessage = 'This unsubscribe link is missing or malformed.';
}
?>
<!doctype html>
<html lang="en"<?= function_exists('getPublicThemeAttr') ? getPublicThemeAttr() : '' ?>>
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <link rel="icon" type="image/jpeg" href="<?= e($publicShell['logoAssetUrl']) ?>" />
    <title>Unsubscribe — <?= e($siteName) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  </head>
  <body class="min-h-screen bg-[#f8f7f3] text-[#171717]">
    <div class="n3-root n3-bg flex min-h-screen w-full flex-col antialiased text-[#171717]">
      <?php require INCLUDES_PATH . '/public_header.php'; ?>

      <main class="mx-auto flex w-full max-w-360 flex-1 items-center justify-center px-5 py-16 sm:px-8 lg:px-14">
        <div class="w-full max-w-lg rounded-3xl border border-[#d9d6d0] bg-white p-8 text-center shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)]">
          <?php if ($statusMessage !== ''): ?>
            <div class="mx-auto grid size-14 place-items-center rounded-2xl <?= $statusSuccess ? 'bg-[#1C5973]/10 text-[#1C5973]' : 'bg-[#ff7a2f]/10 text-[#ff7a2f]' ?>">
              <i data-lucide="<?= $statusSuccess ? 'check-circle-2' : 'alert-circle' ?>" class="size-7"></i>
            </div>
            <h1 class="mt-4 text-2xl font-medium tracking-[-0.02em] text-[#171717]">
              <?= $statusSuccess ? 'Unsubscribed Successfully' : 'Unsubscribe Error' ?>
            </h1>
            <p class="mt-2.5 text-sm leading-relaxed text-[#74716c]"><?= e($statusMessage) ?></p>
            <a href="<?= e(appUrl('')) ?>" class="mt-6 inline-flex h-11 items-center gap-2 rounded-full bg-[#1C5973] px-6 text-sm font-semibold text-white hover:bg-[#144257]">
              <i data-lucide="arrow-left" class="size-4"></i>
              Return to Homepage
            </a>
          <?php else: ?>
            <div class="mx-auto grid size-14 place-items-center rounded-2xl bg-[#1C5973]/10 text-[#1C5973]">
              <i data-lucide="mail" class="size-7"></i>
            </div>
            <h1 class="mt-4 text-2xl font-medium tracking-[-0.02em] text-[#171717]">Confirm Unsubscribe</h1>
            <p class="mt-2.5 text-sm leading-relaxed text-[#74716c]">
              Click below to stop receiving ACESD batch and exam notification emails.
            </p>
            <form method="POST" class="mt-6 flex flex-col gap-3">
              <?= csrfField() ?>
              <input type="hidden" name="token" value="<?= e($token) ?>" />
              <button type="submit" class="h-11 w-full cursor-pointer rounded-full bg-[#1C5973] px-6 text-sm font-semibold text-white transition-colors hover:bg-[#144257]">
                Confirm Unsubscribe
              </button>
              <a href="<?= e(appUrl('')) ?>" class="inline-flex h-11 w-full items-center justify-center rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-6 text-sm font-medium text-[#171717] hover:border-[#171717]">
                Cancel &amp; Keep Subscription
              </a>
            </form>
          <?php endif; ?>
        </div>
      </main>

      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>
  </body>
</html>
