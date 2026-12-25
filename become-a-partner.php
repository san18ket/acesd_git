<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';
require_once INCLUDES_PATH . '/institute_registration_form.php';
require_once INCLUDES_PATH . '/success_modal.php';

$activePublicPage = 'become-a-partner';
$publicShell      = getPublicShellState();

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
        $inqNo = (string)$res['inquiry_no'];
        $handoffToken = bin2hex(random_bytes(16));
        $_SESSION['partner_submission_flash'] = [
            'inquiry_no'     => $inqNo,
            'handoff_token'  => $handoffToken,
            'institute_name' => (string)$res['institute_name'],
            'contact_person' => (string)($res['contact_person'] ?? ''),
        ];
        $_SESSION['track_handoff_token'] = $handoffToken;
        $_SESSION['track_handoff_ref']   = $inqNo;
        $_SESSION['last_app_ack'] = [
            'reference_no'   => $inqNo,
            'app_type'       => 'institute',
            'type_label'     => 'Institute Partner Application',
            'applicant_name' => (string)($res['contact_person'] ?? ''),
            'institute_name' => (string)$res['institute_name'],
            'submitted_to'   => 'ACESD Authorization Review Team',
            'submitted_at'   => date('d M Y, h:i A'),
            'status_text'    => 'Pending Review',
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

      <main class="relative flex-1 py-4 sm:py-6 lg:py-8">
        <div aria-hidden="true" class="acesd-partner-mesh pointer-events-none absolute inset-0 -z-10"></div>

        <section id="partner-apply-section" class="mx-auto w-full max-w-6xl px-3 sm:px-5 lg:px-7">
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

          <!-- Full-Width Registration Card (NO informational sidebar) -->
          <div id="partner-form-card" class="acesd-partner-card overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-[0_24px_60px_-28px_rgba(11,31,58,0.24)] sm:rounded-3xl">
            <div aria-hidden="true" class="h-1 w-full bg-gradient-to-r from-[#0B1F3A] via-[#1C5973] to-[#2B82A4]"></div>

            <!-- Page Heading Header -->
            <div class="acesd-partner-header flex flex-col gap-4 border-b border-slate-200/90 px-4 py-4.5 sm:flex-row sm:items-center sm:justify-between sm:px-7 sm:py-5">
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

              <div class="hidden shrink-0 items-center gap-2 sm:flex">
                <a
                  href="<?= e(appUrl('track-application.php')) ?>"
                  class="acesd-partner-pill-secondary inline-flex min-h-9.5 items-center gap-1.5 rounded-xl border border-slate-300/90 bg-white px-3.5 text-xs font-semibold whitespace-nowrap text-[#0B1F3A] shadow-2xs transition hover:border-[#1C5973] hover:text-[#1C5973]"
                >
                  <i data-lucide="radar" class="size-3.5 text-[#1C5973]"></i>
                  <span>Already applied? Track Application</span>
                </a>
              </div>
            </div>

            <!-- Full-Width Spacious Form Workspace -->
            <div class="p-3.5 sm:p-6 lg:p-7">
              <?= renderInstituteRegistrationForm([
                  'action_url'   => appUrl('become-a-partner.php'),
                  'csrf_token'   => $publicConfig['csrfToken'],
                  'values'       => $formValues,
                  'errors'       => $fieldErrors,
                  'form_error'   => $formError,
                  'context'      => 'public',
                  'submit_label' => 'Submit Application',
              ]) ?>
            </div>
          </div>

          <!-- Compact Mobile Secondary Links -->
          <div class="mt-4 flex flex-col items-center justify-between gap-2 rounded-2xl border border-slate-200/80 bg-white/85 px-4 py-3 text-center text-xs text-slate-600 backdrop-blur-xs sm:hidden">
            <p class="m-0">
              Already applied?
              <a href="<?= e(appUrl('track-application.php')) ?>" class="font-bold text-[#1C5973] hover:underline">Track Application &rarr;</a>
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
      </main>

      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>

    <?php
      $partnerAckRefSafe = preg_replace('/[^A-Za-z0-9\-]/', '', (string)($submissionResult['inquiry_no'] ?? '')) ?: 'Application';
      echo renderRegistrationSuccessModal([
          'id'               => 'partner-success-modal',
          'open'             => is_array($submissionResult),
          'wide'             => true,
          'kicker'           => 'Application Received',
          'title'            => 'Application Submitted Successfully!',
          'message'          => $submissionResult
              ? ('Your partnership application for ' . (string)$submissionResult['institute_name'] . ' has been queued for review.')
              : '',
          'ref_label'        => 'Application Reference No.',
          'ref_value'        => (string)($submissionResult['inquiry_no'] ?? ''),
          'status_text'      => 'Pending Review',
          'status_tone'      => 'amber',
          'details'          => $submissionResult ? [
              ['label' => 'Institute Name', 'value' => (string)($submissionResult['institute_name'] ?? '')],
              ['label' => 'Owner / Director', 'value' => (string)($submissionResult['contact_person'] ?? '')],
          ] : [],
          'note'             => 'Save your Application Reference Number to check your application status anytime. Submitting this application does not automatically authorize an institute; our team reviews every application before issuing a Centre Code.',
          'ack_download_url' => appUrl('application-acknowledgement.php?download=1'),
          'ack_print_url'    => appUrl('application-acknowledgement.php?print=1'),
          'ack_filename'     => 'ACESD-Acknowledgement-' . $partnerAckRefSafe . '.pdf',
          'actions'          => [
              [
                  'label'         => 'Track Application',
                  'post_url'      => appUrl('track-application.php'),
                  'variant'       => 'secondary',
                  'hidden_fields' => [
                      'action'        => 'prefill_from_modal',
                      'csrf_token'    => $publicConfig['csrfToken'],
                      'handoff_token' => (string)($submissionResult['handoff_token'] ?? ''),
                  ],
              ],
              ['label' => 'Done', 'variant' => 'primary', 'close' => true],
          ],
      ]);
    ?>

    <script id="acesd-public-config" type="application/json"><?= json_encode($publicConfig, JSON_UNESCAPED_SLASHES) ?></script>
  </body>
</html>
