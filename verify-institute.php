<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';

$activePublicPage = 'verify-institute';
$publicShell      = getPublicShellState();
$publicConfig     = $publicShell['publicConfig'];

$query = trim((string)($_GET['code'] ?? $_GET['ref'] ?? $_GET['q'] ?? ''));
$result = null;
if ($query !== '') {
    $result = verifyInstitutePublic($query);
}
?>
<!doctype html>
<html lang="en"<?= function_exists('getPublicThemeAttr') ? getPublicThemeAttr() : '' ?>>
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Verify Authorized Training Institute — <?= e($publicShell['siteName']) ?></title>
    <meta
      name="description"
      content="Verify an ACESD Authorized Training Partner using its official Centre Code or Authorization Reference Number."
    />
    <link rel="icon" type="image/jpeg" href="<?= e($publicShell['logoAssetUrl']) ?>" />
    <link rel="canonical" href="<?= e(appFullUrl('verify-institute.php')) ?>" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  </head>
  <body class="min-h-screen bg-[#f8f7f3] text-[#171717]">
    <div class="n3-root n3-bg w-full antialiased text-[#171717]">
      <?php require INCLUDES_PATH . '/public_header.php'; ?>

      <main class="pb-16 sm:pb-24">
        <section class="n3-frame mx-auto max-w-360 pt-6 sm:pt-10">
          <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 text-xs font-medium text-[#74716c] sm:text-sm">
            <a href="<?= e(appUrl('')) ?>" class="transition-colors hover:text-[#1C5973]">Home</a>
            <span aria-hidden="true">/</span>
            <a href="<?= e(appUrl('become-a-partner.php')) ?>" class="transition-colors hover:text-[#1C5973]">Authorized Partners</a>
            <span aria-hidden="true">/</span>
            <span class="font-semibold text-[#171717]" aria-current="page">Verify Institute</span>
          </nav>

          <div class="mx-auto mt-8 max-w-3xl">
            <div class="text-center">
              <p class="inline-flex items-center gap-2 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-3.5 py-1 text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">
                <i data-lucide="shield-check" class="size-3.5"></i>
                Official Partner Verification
              </p>
              <h1 class="mt-3 text-3xl font-medium tracking-[-0.03em] text-[#171717] sm:text-4xl">
                Verify Authorized Training Institute
              </h1>
              <p class="mt-2.5 text-sm leading-relaxed text-[#74716c]">
                Enter an official ACESD Centre Code (for example <code class="rounded bg-white px-1.5 py-0.5 font-mono text-xs text-[#1C5973]">ACESD-ATC-0001</code>) or Authorization Reference Number to inspect its live authorization status.
              </p>
            </div>

            <form method="get" action="<?= e(appUrl('verify-institute.php')) ?>" class="mt-7 flex flex-col gap-3 rounded-3xl border border-[#d9d6d0] bg-white p-4 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.16)] sm:flex-row sm:p-5">
              <div class="relative flex-1">
                <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-[#74716c]"></i>
                <input
                  type="text"
                  name="code"
                  required
                  value="<?= e($query) ?>"
                  placeholder="Enter Centre Code or Authorization Reference..."
                  class="h-12 w-full rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3]/70 pr-4 pl-11 font-mono text-base text-[#171717] focus:border-[#1C5973] focus:bg-white focus:outline-none sm:text-sm"
                />
              </div>
              <button type="submit" class="inline-flex h-12 cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#1C5973] px-7 text-sm font-medium text-white transition hover:bg-[#17485d]">
                Verify Status
                <i data-lucide="arrow-right" class="size-4"></i>
              </button>
            </form>

            <?php if ($result !== null): ?>
              <?php if (empty($result['found'])): ?>
                <div class="mt-6 rounded-3xl border border-red-200 bg-white p-7 text-center shadow-sm">
                  <div class="mx-auto grid size-12 place-items-center rounded-2xl bg-red-50 text-red-600">
                    <i data-lucide="x-circle" class="size-6"></i>
                  </div>
                  <h2 class="mt-3 text-xl font-semibold text-[#171717]">No Partner Record Found</h2>
                  <p class="mt-1.5 text-sm text-[#74716c]">
                    No ACESD Authorized Training Partner matched <span class="font-mono font-semibold text-[#171717]"><?= e($query) ?></span>. Please confirm the code printed on the Authorization Certificate.
                  </p>
                </div>
              <?php else: ?>
                <?php
                $inst       = $result;
                $authStatus = (string)($inst['auth_status'] ?? 'inactive');
                $isActive   = $authStatus === 'active';
                $isSusp     = $authStatus === 'suspended';
                ?>
                <div class="mt-6 rounded-3xl border <?= $isActive ? 'border-emerald-200' : ($isSusp ? 'border-amber-200' : 'border-red-200') ?> bg-white p-6 shadow-sm sm:p-8">
                  <div class="flex flex-wrap items-start justify-between gap-4 border-b border-[#d9d6d0]/70 pb-5">
                    <div>
                      <p class="font-mono text-xs font-semibold tracking-wider text-[#1C5973] uppercase"><?= e($inst['centre_code'] ?? '') ?></p>
                      <h2 class="acesd-wrap-anywhere mt-1 text-xl font-semibold text-[#171717] sm:text-2xl"><?= e($inst['centre_name']) ?></h2>
                      <?php if (!empty($inst['authorization_ref'])): ?>
                        <p class="mt-1 text-xs text-[#74716c]">Authorization Ref: <span class="font-mono font-semibold text-[#171717]"><?= e($inst['authorization_ref']) ?></span></p>
                      <?php endif; ?>
                    </div>
                    <?php if ($isActive): ?>
                      <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-4 py-1.5 text-xs font-semibold text-emerald-700">
                        <i data-lucide="check-circle-2" class="size-4"></i>
                        Active Authorized Partner
                      </span>
                    <?php elseif ($isSusp): ?>
                      <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-4 py-1.5 text-xs font-semibold text-amber-800">
                        <i data-lucide="alert-triangle" class="size-4"></i>
                        Authorization Suspended
                      </span>
                    <?php else: ?>
                      <span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-4 py-1.5 text-xs font-semibold text-red-700">
                        <i data-lucide="ban" class="size-4"></i>
                        Authorization Inactive
                      </span>
                    <?php endif; ?>
                  </div>

                  <?php if (!$isActive): ?>
                    <div class="mt-4 rounded-2xl border <?= $isSusp ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-red-200 bg-red-50 text-red-900' ?> p-4 text-xs leading-relaxed">
                      <strong>Notice:</strong> This institute's authorization is currently marked <strong><?= e(ucfirst($authStatus)) ?></strong>. Previously issued valid student certificates remain verifiable through the ACESD Certificate Verification registry, while new partner operations are disabled.
                    </div>
                  <?php endif; ?>

                  <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                    <div class="rounded-2xl bg-[#f8f7f3] p-4">
                      <dt class="text-[11px] font-semibold tracking-[0.06em] text-[#74716c] uppercase">Institute Type</dt>
                      <dd class="mt-1 font-medium text-[#171717]"><?= e($inst['institute_type'] ?: 'Authorized Training Centre') ?></dd>
                    </div>
                    <div class="rounded-2xl bg-[#f8f7f3] p-4">
                      <dt class="text-[11px] font-semibold tracking-[0.06em] text-[#74716c] uppercase">Authorization Date</dt>
                      <dd class="mt-1 font-medium text-[#171717]"><?= !empty($inst['authorized_at']) ? e(date('d M Y', strtotime((string)$inst['authorized_at']))) : 'Verified Record' ?></dd>
                    </div>
                    <div class="rounded-2xl bg-[#f8f7f3] p-4 sm:col-span-2">
                      <dt class="text-[11px] font-semibold tracking-[0.06em] text-[#74716c] uppercase">Registered Training Location</dt>
                      <dd class="mt-1 font-medium text-[#171717]"><?= e(implode(', ', array_filter([$inst['address_line'] ?? '', $inst['city'] ?? '', $inst['state'] ?? '', $inst['pincode'] ?? '']))) ?: 'India' ?></dd>
                    </div>
                  </dl>

                  <?php if (!empty($result['authorized_courses'])): ?>
                    <div class="mt-5">
                      <p class="text-xs font-semibold tracking-[0.08em] text-[#74716c] uppercase">Authorized Courses</p>
                      <div class="mt-2.5 flex flex-wrap gap-2">
                        <?php foreach ($result['authorized_courses'] as $c): ?>
                          <span class="rounded-xl border border-[#d9d6d0] bg-white px-3 py-1.5 text-xs font-medium text-[#171717]">
                            <?= e($c['title']) ?>
                          </span>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  <?php endif; ?>

                  <?php if ($isActive): ?>
                    <div class="mt-6 flex flex-wrap items-center gap-3 border-t border-[#d9d6d0]/70 pt-5">
                      <a href="<?= e(appUrl('enroll.php?centre_id=' . (int)$inst['id'])) ?>" class="inline-flex h-11 items-center gap-2 rounded-full bg-[#1C5973] px-5 text-sm font-medium text-white">
                        Register at this Institute
                        <i data-lucide="arrow-right" class="size-4"></i>
                      </a>
                      <a href="<?= e(appUrl('become-a-partner.php#authorized-directory')) ?>" class="inline-flex h-11 items-center rounded-full border border-[#d9d6d0] bg-white px-5 text-sm font-medium text-[#171717]">
                        View Full Partner Directory
                      </a>
                    </div>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </section>
      </main>

      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>

    <script id="acesd-public-config" type="application/json"><?= json_encode($publicConfig, JSON_UNESCAPED_SLASHES) ?></script>
  </body>
</html>
