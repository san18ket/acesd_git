<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';
require_once INCLUDES_PATH . '/institute_registration_form.php';

$activePublicPage = 'become-a-partner';
$publicShell      = getPublicShellState();

// Shared institute registration handler (PRG with one-time session flash)
$formValues       = defaultInstituteFormValues();
$fieldErrors      = [];
$formError        = '';
$submissionResult = null;

if (isset($_SESSION['partner_submission_flash']) && is_array($_SESSION['partner_submission_flash'])) {
    $submissionResult = $_SESSION['partner_submission_flash'];
    unset($_SESSION['partner_submission_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['partner_apply_fallback'])) {
    $res = handleInstituteRegistrationSubmit($_POST, $_FILES, 'public');
    if (!empty($res['success'])) {
        $_SESSION['partner_submission_flash'] = [
            'inquiry_no'     => (string)$res['inquiry_no'],
            'institute_name' => (string)$res['institute_name'],
        ];
        header('Location: ' . appUrl('become-a-partner.php'), true, 303);
        exit;
    } else {
        $formValues = (array)($res['values'] ?? $formValues);
        $code = (int)($res['code'] ?? 422);
        if ($code === 429 && !empty($res['retry_after'])) {
            header('Retry-After: ' . (int)$res['retry_after']);
        }
        http_response_code($code);
        $fieldErrors = (array)($res['errors'] ?? []);
        $formError   = (string)($res['message'] ?? 'Unable to submit partner application.');
    }
}

$publicConfig = $publicShell['publicConfig'];
$publicConfig['partnerApiUrl'] = appUrl('api/partner.php');
?>
<!doctype html>
<html lang="en"<?= function_exists('getPublicThemeAttr') ? getPublicThemeAttr() : '' ?>>
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Become a Partner — <?= e($publicShell['siteName']) ?></title>
    <meta
      name="description"
      content="Apply to become an ACESD Authorized Training Partner using the official institute authorization application form."
    />
    <meta name="theme-color" content="#0B1F3A" />
    <link rel="icon" type="image/jpeg" href="<?= e($publicShell['logoAssetUrl']) ?>" />
    <link rel="canonical" href="<?= e(appFullUrl('become-a-partner.php')) ?>" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  </head>
  <body class="min-h-screen bg-[#f4f7fb] text-[#0f172a] antialiased">
    <div class="n3-root acesd-home-shell acesd-partner-shell relative isolate flex min-h-screen w-full flex-col overflow-x-clip">
      <?php require INCLUDES_PATH . '/public_header.php'; ?>

      <main class="relative flex-1 py-4 sm:py-6 lg:py-7">
        <div aria-hidden="true" class="acesd-partner-mesh pointer-events-none absolute inset-0 -z-10"></div>

        <section id="partner-apply-section" class="mx-auto w-full max-w-360 px-3 sm:px-5 lg:px-7">
          <!-- Compact Breadcrumb Row -->
          <div class="mb-3.5 flex items-center justify-between gap-2 sm:mb-4">
            <nav aria-label="Breadcrumb" class="flex min-w-0 items-center gap-1.5 text-xs font-medium text-slate-500 sm:text-[13px]">
              <a href="<?= e(appUrl('')) ?>" class="shrink-0 transition-colors hover:text-[#1C5973]">Home</a>
              <span aria-hidden="true">/</span>
              <span class="truncate font-semibold text-[#0B1F3A]" aria-current="page">Become a Partner</span>
            </nav>

            <a
              href="<?= e(appUrl('')) ?>"
              class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-full border border-slate-200 bg-white/90 px-3.5 text-xs font-semibold text-[#0B1F3A] shadow-2xs transition-colors hover:border-[#1C5973] hover:text-[#1C5973]"
            >
              <i data-lucide="arrow-left" class="size-3.5"></i>
              <span>Back to Home</span>
            </a>
          </div>

          <!-- Clean Full-Width Form Card (NO Sidebar — Balanced Top Header + Wide 2-Column Laptop Grid) -->
          <div id="partner-form-card" class="acesd-partner-card overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-[0_24px_60px_-28px_rgba(11,31,58,0.28)] sm:rounded-3xl">

            <!-- Slim Top Brand Accent Bar -->
            <div aria-hidden="true" class="h-1 w-full bg-gradient-to-r from-[#0B1F3A] via-[#1C5973] to-[#2B82A4]"></div>

            <!-- Light Theme-Matching Header Band -->
            <div class="acesd-partner-header flex flex-col gap-4 border-b border-slate-200/90 px-4 py-4.5 sm:flex-row sm:items-center sm:justify-between sm:px-7 sm:py-5 lg:px-8">
              <div class="flex items-start gap-3.5 sm:items-center">
                <div class="acesd-logo-badge flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-slate-200/90 bg-white p-1 shadow-xs sm:size-12">
                  <img src="<?= e($publicShell['logoAssetUrl']) ?>" alt="<?= e($publicShell['siteName']) ?> Logo" class="size-full object-contain mix-blend-multiply" />
                </div>
                <div class="min-w-0">
                  <p class="acesd-partner-eyebrow inline-flex items-center gap-1.5 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-2.5 py-0.5 text-[10.5px] font-semibold tracking-[0.09em] text-[#1C5973] uppercase">
                    <span class="size-1.5 rounded-full bg-[#1C5973]" aria-hidden="true"></span>
                    Authorized Partner Application
                  </p>
                  <h1 class="mt-1 text-xl leading-tight font-bold tracking-[-0.025em] text-[#0B1F3A] sm:text-2xl">
                    Become a Partner
                  </h1>
                  <p class="mt-0.5 text-xs text-slate-600 sm:text-[13px]">
                    Submit your institute details below for official <?= e($publicShell['siteName']) ?> authorization review.
                  </p>
                </div>
              </div>

              <!-- Compact Existing-Partner Pills (Desktop/Tablet Right Side) -->
              <div class="hidden shrink-0 items-center gap-2 sm:flex">
                <a
                  href="<?= e(appUrl('verify-institute.php')) ?>"
                  class="acesd-partner-pill-secondary inline-flex min-h-9.5 items-center gap-1.5 rounded-xl border border-slate-300/90 bg-white px-3.5 text-xs font-semibold whitespace-nowrap text-[#0B1F3A] shadow-2xs transition hover:border-[#1C5973] hover:text-[#1C5973]"
                >
                  <i data-lucide="shield-check" class="size-3.5 text-[#16A34A]"></i>
                  <span>Verify Code</span>
                </a>
                <a
                  href="<?= e(instituteUrl('login.php')) ?>"
                  class="acesd-partner-pill-primary inline-flex min-h-9.5 items-center gap-1.5 rounded-xl bg-gradient-to-r from-[#0B1F3A] to-[#1C5973] px-3.5 text-xs font-semibold whitespace-nowrap text-white shadow-xs transition hover:opacity-95"
                >
                  <i data-lucide="building-2" class="size-3.5"></i>
                  <span>Institute Login</span>
                </a>
              </div>
            </div>

            <!-- Thin Horizontal 4-Section Indicator Strip (Laptop & Tablet Only) -->
            <div class="acesd-partner-steps hidden grid-cols-4 border-b border-slate-200/80 bg-slate-50/80 px-7 py-3 md:grid lg:px-8" aria-hidden="true">
              <div class="flex items-center gap-2 text-xs font-semibold text-[#0B1F3A]">
                <span class="grid size-6 shrink-0 place-items-center rounded-full bg-[#0B1F3A] font-mono text-[10.5px] font-bold text-white">01</span>
                <span class="truncate">Institute Info</span>
              </div>
              <div class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                <span class="grid size-6 shrink-0 place-items-center rounded-full bg-[#1C5973]/12 font-mono text-[10.5px] font-bold text-[#1C5973]">02</span>
                <span class="truncate">Owner &amp; Photo</span>
              </div>
              <div class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                <span class="grid size-6 shrink-0 place-items-center rounded-full bg-[#1C5973]/12 font-mono text-[10.5px] font-bold text-[#1C5973]">03</span>
                <span class="truncate">Location &amp; Address</span>
              </div>
              <div class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                <span class="grid size-6 shrink-0 place-items-center rounded-full bg-[#1C5973]/12 font-mono text-[10.5px] font-bold text-[#1C5973]">04</span>
                <span class="truncate">Declaration &amp; Submit</span>
              </div>
            </div>

            <!-- Full-Width Spacious Form Workspace -->
            <div class="partner-wide-form p-3.5 sm:p-6 lg:p-7 xl:p-8">
              <?= renderInstituteRegistrationForm([
                  'action_url'   => appUrl('become-a-partner.php'),
                  'csrf_token'   => $publicConfig['csrfToken'],
                  'values'       => $formValues,
                  'errors'       => $fieldErrors,
                  'form_error'   => $formError,
                  'context'      => 'public',
                  'submit_label' => 'Submit Partner Application',
              ]) ?>
            </div>
          </div>

          <!-- Compact Secondary Links Below Form (Mobile Only — moved to Header Band on sm+) -->
          <div class="mt-4 flex flex-col items-center justify-between gap-2 rounded-2xl border border-slate-200/80 bg-white/85 px-4 py-3 text-center text-xs text-slate-600 backdrop-blur-xs sm:hidden">
            <p class="m-0">
              Already an authorized institute?
              <a href="<?= e(instituteUrl('login.php')) ?>" class="font-bold text-[#1C5973] hover:underline">Institute Login &rarr;</a>
            </p>
            <a
              href="<?= e(appUrl('verify-institute.php')) ?>"
              class="inline-flex min-h-9 items-center gap-1.5 font-semibold text-[#0B1F3A] transition-colors hover:text-[#1C5973]"
            >
              <i data-lucide="shield-check" class="size-3.5 text-[#16A34A]"></i>
              <span>Verify a Centre Code</span>
            </a>
          </div>
        </section>

        <!-- Centered Professional Application Success Modal -->
        <div
          id="partner-success-modal"
          class="<?= $submissionResult ? 'flex ' : 'hidden ' ?>fixed inset-0 z-50 items-center justify-center bg-[#0B1F3A]/65 p-4 backdrop-blur-sm"
          role="dialog"
          aria-modal="true"
          aria-labelledby="partner-modal-title"
        >
          <div class="relative w-full max-w-lg overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-[0_28px_64px_-20px_rgba(11,31,58,0.5)]">
            <div class="relative border-b-[3px] border-[#D4A843] bg-[#0B1F3A] px-5 py-5 text-white sm:px-7 sm:py-6">
              <button
                type="button"
                data-close-partner-modal
                aria-label="Close confirmation dialog"
                class="absolute top-4 right-4 grid size-9 cursor-pointer place-items-center rounded-full bg-white/15 text-white transition hover:bg-white/25"
              >
                <i data-lucide="x" class="size-4"></i>
              </button>
              <div class="flex items-center gap-3.5 pr-10">
                <div class="grid size-11 shrink-0 place-items-center rounded-2xl bg-white/12 text-[#86efac] ring-1 ring-white/20 sm:size-12">
                  <i data-lucide="check-circle-2" class="size-6"></i>
                </div>
                <div>
                  <p class="text-[10.5px] font-semibold tracking-[0.14em] text-slate-300 uppercase">Application Received</p>
                  <h2 id="partner-modal-title" class="mt-0.5 text-lg font-bold tracking-[-0.015em] text-white sm:text-xl">
                    Partner Application Submitted
                  </h2>
                </div>
              </div>
            </div>

            <div class="space-y-4 p-5 sm:space-y-5 sm:p-7">
              <p id="partner-modal-message" class="text-sm leading-relaxed text-slate-600">
                <?php if ($submissionResult): ?>
                  Thank you. Your authorization application for <strong class="text-[#0B1F3A]"><?= e($submissionResult['institute_name']) ?></strong> has been received and queued for review by the <?= e($publicShell['siteName']) ?> Administration team.
                <?php endif; ?>
              </p>

              <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <p class="text-[10.5px] font-bold tracking-[0.08em] text-slate-500 uppercase">Application Reference No.</p>
                    <p id="partner-modal-ref" class="mt-1 font-mono text-lg font-bold tracking-wide text-[#0B1F3A]">
                      <?= e($submissionResult['inquiry_no'] ?? 'INST-XXXX') ?>
                    </p>
                  </div>
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">
                      <span class="size-1.5 rounded-full bg-amber-600"></span>
                      Pending Review
                    </span>
                    <button
                      type="button"
                      id="partner-modal-copy-btn"
                      class="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3 text-xs font-semibold text-[#0B1F3A] transition hover:border-[#1C5973] hover:text-[#1C5973]"
                    >
                      <i data-lucide="copy" class="size-3.5"></i>
                      <span>Copy Ref</span>
                    </button>
                  </div>
                </div>
              </div>

              <div class="flex items-start gap-2.5 rounded-xl border border-[#1C5973]/18 bg-[#1C5973]/6 px-4 py-3 text-xs leading-relaxed text-slate-600">
                <i data-lucide="shield-check" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                <span>
                  Please save your Reference No. Submitting this form does not automatically authorize an institute; once verified, <?= e($publicShell['siteName']) ?> will activate your Centre Code and Institute Portal credentials.
                </span>
              </div>

              <div class="flex flex-col-reverse gap-2.5 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-end">
                <a
                  href="<?= e(appUrl('')) ?>"
                  class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 px-5 text-sm font-semibold text-[#0B1F3A] transition hover:border-[#1C5973] hover:text-[#1C5973]"
                >
                  Homepage
                </a>
                <button
                  type="button"
                  data-close-partner-modal
                  class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-[#0B1F3A] px-6 text-sm font-bold text-white transition hover:bg-[#1C5973]"
                >
                  <span>Done</span>
                  <i data-lucide="check" class="size-4"></i>
                </button>
              </div>
            </div>
          </div>
        </div>
      </main>

      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>

    <script id="acesd-public-config" type="application/json"><?= json_encode($publicConfig, JSON_UNESCAPED_SLASHES) ?></script>
  </body>
</html>
