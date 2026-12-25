<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    header('Pragma: no-cache');
}

$activePublicPage = 'student-login';
$publicShell      = getPublicShellState();
$siteName         = $publicShell['siteName'];
$studentMe        = $publicShell['publicConfig']['studentMe'] ?? null;
$isLoggedIn       = !empty($publicShell['publicConfig']['isAuthenticated']) && is_array($studentMe);
?>
<!doctype html>
<html lang="en"<?= function_exists('getPublicThemeAttr') ? getPublicThemeAttr() : '' ?>>
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <link rel="icon" type="image/jpeg" href="<?= e($publicShell['logoAssetUrl']) ?>" />
    <title>Student Login — <?= e($siteName) ?></title>
    <meta name="description" content="Sign in to your <?= e($siteName) ?> student account to view active course enrollments, learning progress, and official certificates." />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  </head>
  <body class="min-h-screen bg-[#f8f7f3] text-[#171717]">
    <div class="n3-root n3-bg flex min-h-screen w-full flex-col antialiased text-[#171717]">
      <?php require INCLUDES_PATH . '/public_header.php'; ?>

      <main class="mx-auto w-full max-w-360 flex-1 px-5 py-10 sm:px-8 sm:py-14 lg:px-14">
        <!-- Authenticated Student Dashboard View -->
        <section id="student-dashboard-section" class="<?= $isLoggedIn ? '' : 'hidden ' ?>mx-auto max-w-4xl">
          <div class="rounded-3xl border border-[#d9d6d0] bg-white p-6 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)] sm:p-8">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-[#efede7] pb-5">
              <div class="flex items-center gap-3.5">
                <div class="acesd-logo-badge flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-1">
                  <img src="<?= e($publicShell['logoAssetUrl']) ?>" alt="<?= e($siteName) ?> Logo" class="size-full object-contain mix-blend-multiply" />
                </div>
                <div>
                  <p class="inline-flex items-center gap-1.5 text-xs font-semibold tracking-[0.1em] text-[#1C5973] uppercase">
                    <i data-lucide="check-circle-2" class="size-3.5"></i>
                    Student Portal
                  </p>
                  <h1 class="text-xl font-semibold tracking-[-0.02em] text-[#171717] sm:text-2xl">
                    Welcome, <span id="dash-student-name"><?= $isLoggedIn ? e((string)($studentMe['account']['full_name'] ?? 'Student')) : '' ?></span>
                  </h1>
                  <p class="text-xs text-[#74716c]">
                    Account Code: <span id="dash-account-code" class="font-semibold text-[#1C5973]"><?= $isLoggedIn ? e((string)($studentMe['account']['account_code'] ?? '')) : '' ?></span>
                    <span id="dash-account-email-wrap" class="<?= ($isLoggedIn && !empty($studentMe['account']['email'])) ? '' : 'hidden' ?>">
                      &middot; <span id="dash-account-email"><?= $isLoggedIn ? e((string)($studentMe['account']['email'] ?? '')) : '' ?></span>
                    </span>
                  </p>
                </div>
              </div>

              <div class="flex items-center gap-2.5">
                <a
                  href="<?= e(appUrl('verify-certificate.php')) ?>"
                  class="inline-flex h-10 items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-4 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]"
                >
                  <i data-lucide="award" class="size-3.5"></i>
                  Verify Certificate
                </a>
                <button
                  type="button"
                  id="logout-btn"
                  class="inline-flex h-10 cursor-pointer items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-white px-4 text-xs font-semibold text-[#171717] transition-colors hover:border-[#b45309] hover:text-[#b45309] disabled:opacity-60"
                >
                  <i data-lucide="log-out" class="size-3.5"></i>
                  Log out
                </button>
              </div>
            </div>

            <div class="mt-6 grid gap-6 md:grid-cols-2">
              <!-- Active Enrollments -->
              <div class="rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-5">
                <div class="flex items-center justify-between gap-2">
                  <h2 class="inline-flex items-center gap-2 text-sm font-semibold text-[#171717]">
                    <i data-lucide="book-open" class="size-4 text-[#1C5973]"></i>
                    Course Enrollments
                  </h2>
                  <span id="dash-enrollment-count" class="rounded-full bg-white px-2.5 py-0.5 text-[11px] font-semibold text-[#1C5973] border border-[#d9d6d0]">
                    <?= $isLoggedIn ? count((array)($studentMe['enrollments'] ?? [])) : 0 ?>
                  </span>
                </div>
                <div id="dash-enrollments-list" class="mt-4 space-y-2.5">
                  <?php if ($isLoggedIn && !empty($studentMe['enrollments'])): ?>
                    <?php foreach ($studentMe['enrollments'] as $enr): ?>
                      <div class="flex items-center justify-between gap-3 rounded-xl border border-[#d9d6d0] bg-white px-3.5 py-3 text-xs">
                        <div class="min-w-0">
                          <p class="truncate font-semibold text-[#171717]"><?= e((string)($enr['course_name'] ?? 'Course')) ?></p>
                          <?php if (!empty($enr['enrollment_no'])): ?>
                            <p class="mt-0.5 font-mono text-[11px] text-[#74716c]">Enroll No: <?= e((string)$enr['enrollment_no']) ?></p>
                          <?php endif; ?>
                        </div>
                        <span class="shrink-0 rounded-full bg-[#1C5973]/10 px-2.5 py-0.5 text-[11px] font-semibold text-[#1C5973]">
                          <?= e(ucfirst((string)($enr['sc_status'] ?? 'active'))) ?>
                        </span>
                      </div>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <p class="rounded-xl border border-dashed border-[#d9d6d0] bg-white/70 px-3.5 py-4 text-xs text-[#74716c]">
                      No active course enrollments linked to this account yet.
                    </p>
                  <?php endif; ?>
                </div>
              </div>

              <!-- Issued Certificates -->
              <div class="rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-5">
                <div class="flex items-center justify-between gap-2">
                  <h2 class="inline-flex items-center gap-2 text-sm font-semibold text-[#171717]">
                    <i data-lucide="award" class="size-4 text-[#1C5973]"></i>
                    ACESD Certificates
                  </h2>
                  <span id="dash-cert-count" class="rounded-full bg-white px-2.5 py-0.5 text-[11px] font-semibold text-[#1C5973] border border-[#d9d6d0]">
                    <?= $isLoggedIn ? count((array)($studentMe['certificates'] ?? [])) : 0 ?>
                  </span>
                </div>
                <div id="dash-certs-list" class="mt-4 space-y-2.5">
                  <?php if ($isLoggedIn && !empty($studentMe['certificates'])): ?>
                    <?php foreach ($studentMe['certificates'] as $cert): ?>
                      <div class="flex items-center justify-between gap-3 rounded-xl border border-[#d9d6d0] bg-white px-3.5 py-3 text-xs">
                        <div class="min-w-0">
                          <p class="truncate font-semibold text-[#171717]"><?= e((string)($cert['course_name'] ?? 'Certified Course')) ?></p>
                          <p class="mt-0.5 font-mono text-[11px] text-[#74716c]">
                            <?= e((string)($cert['certificate_id'] ?? '')) ?>
                            <?php if (!empty($cert['grade'])): ?>
                              &middot; Grade <?= e((string)$cert['grade']) ?>
                            <?php endif; ?>
                          </p>
                        </div>
                        <a
                          href="<?= e(appUrl('verify-certificate.php?query=' . urlencode((string)($cert['certificate_id'] ?? '')))) ?>"
                          class="shrink-0 rounded-full bg-[#1C5973] px-3 py-1 text-[11px] font-semibold text-white hover:bg-[#144257]"
                        >
                          Verify
                        </a>
                      </div>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <p class="rounded-xl border border-dashed border-[#d9d6d0] bg-white/70 px-3.5 py-4 text-xs text-[#74716c]">
                      No issued certificates on record yet.
                    </p>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- Student Sign-In & Supported Account Recovery -->
        <section id="student-login-section" class="<?= $isLoggedIn ? 'hidden ' : '' ?>mx-auto max-w-md">
          <div class="rounded-3xl border border-[#d9d6d0] bg-white p-6 shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)] sm:p-8">
            <div class="flex items-center gap-3.5 border-b border-[#efede7] pb-5">
              <div class="acesd-logo-badge flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-1">
                <img src="<?= e($publicShell['logoAssetUrl']) ?>" alt="<?= e($siteName) ?> Logo" class="size-full object-contain mix-blend-multiply" />
              </div>
              <div>
                <p class="text-[11px] font-semibold tracking-[0.12em] text-[#1C5973] uppercase"><?= e($siteName) ?></p>
                <h1 id="student-login-title" class="text-xl font-semibold tracking-[-0.02em] text-[#171717] sm:text-2xl">Student Login</h1>
              </div>
            </div>

            <p class="mt-4 text-xs leading-relaxed text-[#74716c]">
              Sign in with your unique Account Code (e.g. <code>ACC-2026-0001</code>), Student ID, or registered email address to view your course enrollments and certificates. If multiple student accounts share a parent email, use your Account Code or Student ID.
            </p>

            <!-- Login Form -->
            <form id="student-login-form" class="mt-5 space-y-4" novalidate>
              <div>
                <label for="login-email" class="mb-1.5 block text-xs font-semibold text-[#171717]">Account Code, Student ID, or Email</label>
                <div class="relative">
                  <i data-lucide="mail" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-[#74716c]"></i>
                  <input
                    id="login-email"
                    name="email"
                    type="text"
                    required
                    autocomplete="username"
                    placeholder="ACC-2026-0001 or student@example.com"
                    class="h-12 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3] pr-3.5 pl-10 text-base text-[#171717] transition-colors focus:border-[#1C5973] focus:bg-white focus:outline-none"
                  />
                </div>
              </div>

              <div>
                <div class="mb-1.5 flex items-center justify-between gap-2">
                  <label for="login-password" class="block text-xs font-semibold text-[#171717]">Password</label>
                  <button
                    type="button"
                    id="toggle-recovery-btn"
                    class="cursor-pointer text-xs font-medium text-[#1C5973] hover:underline"
                  >
                    Reset password?
                  </button>
                </div>
                <div class="relative">
                  <i data-lucide="lock" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-[#74716c]"></i>
                  <input
                    id="login-password"
                    name="password"
                    type="password"
                    required
                    autocomplete="current-password"
                    placeholder="Enter your password"
                    class="h-12 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3] pr-12 pl-10 text-base text-[#171717] transition-colors focus:border-[#1C5973] focus:bg-white focus:outline-none"
                  />
                  <button
                    type="button"
                    id="login-password-toggle"
                    aria-label="Show password"
                    aria-pressed="false"
                    class="absolute top-1/2 right-1 grid size-11 -translate-y-1/2 cursor-pointer place-items-center rounded-lg text-[#74716c] transition-colors hover:bg-[#efede7] hover:text-[#171717]"
                  >
                    <i data-lucide="eye" data-eye-show class="size-4"></i>
                    <i data-lucide="eye-off" data-eye-hide class="hidden size-4"></i>
                  </button>
                </div>
              </div>

              <div id="login-error" role="alert" class="hidden rounded-xl border border-[#b45309]/25 bg-[#fffbeb] px-3.5 py-2.5 text-xs font-medium text-[#b45309]"></div>

              <button
                type="submit"
                id="login-submit-btn"
                class="inline-flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-[#1C5973] px-6 text-sm font-semibold text-white transition-colors hover:bg-[#144257] disabled:cursor-not-allowed disabled:opacity-60"
              >
                <i data-lucide="log-in" class="size-4"></i>
                <span id="login-submit-label">Student Login</span>
              </button>
            </form>

            <!-- Supported Password Recovery Workflow (uses student_request_reset & student_complete_reset) -->
            <div id="student-recovery-panel" class="mt-5 hidden space-y-4 border-t border-[#efede7] pt-5">
              <div class="flex items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-[#171717]">Account Password Recovery</h2>
                <button type="button" id="close-recovery-btn" class="cursor-pointer text-xs font-medium text-[#74716c] hover:text-[#171717]">
                  Back to Login
                </button>
              </div>

              <form id="recovery-request-form" class="space-y-3" novalidate>
                <p class="text-xs text-[#74716c]">Enter your unique Account Code, Student ID, or registered email address to request a single-use password reset token.</p>
                <div>
                  <label for="recovery-email" class="mb-1 block text-xs font-semibold text-[#171717]">Account Code, Student ID, or Email</label>
                  <input
                    id="recovery-email"
                    name="email"
                    type="text"
                    required
                    autocomplete="username"
                    placeholder="ACC-2026-0001 or student@example.com"
                    class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 text-base text-[#171717] focus:border-[#1C5973] focus:bg-white focus:outline-none"
                  />
                </div>
                <p id="recovery-request-status" role="status" class="hidden text-xs font-medium"></p>
                <button
                  type="submit"
                  id="recovery-request-btn"
                  class="inline-flex h-10 w-full cursor-pointer items-center justify-center rounded-full border border-[#1C5973] bg-white px-5 text-xs font-semibold text-[#1C5973] transition-colors hover:bg-[#1C5973] hover:text-white disabled:opacity-60"
                >
                  Request Reset Instructions
                </button>
              </form>

              <form id="recovery-complete-form" class="space-y-3 border-t border-[#efede7] pt-4" novalidate>
                <p class="text-xs text-[#74716c]">Already have a single-use reset token? Enter it below with your new password.</p>
                <div>
                  <label for="recovery-token" class="mb-1 block text-xs font-semibold text-[#171717]">Reset Token</label>
                  <input
                    id="recovery-token"
                    name="token"
                    type="text"
                    required
                    placeholder="64-character reset token"
                    class="h-10 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 font-mono text-xs text-[#171717] focus:border-[#1C5973] focus:bg-white focus:outline-none"
                  />
                </div>
                <div>
                  <label for="recovery-new-password" class="mb-1 block text-xs font-semibold text-[#171717]">New Password (min 8 chars)</label>
                  <input
                    id="recovery-new-password"
                    name="password"
                    type="password"
                    required
                    minlength="8"
                    autocomplete="new-password"
                    placeholder="Enter new password"
                    class="h-11 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 text-base text-[#171717] focus:border-[#1C5973] focus:bg-white focus:outline-none"
                  />
                </div>
                <p id="recovery-complete-status" role="status" class="hidden text-xs font-medium"></p>
                <button
                  type="submit"
                  id="recovery-complete-btn"
                  class="inline-flex h-10 w-full cursor-pointer items-center justify-center rounded-full bg-[#1C5973] px-5 text-xs font-semibold text-white transition-colors hover:bg-[#144257] disabled:opacity-60"
                >
                  Update Password
                </button>
              </form>
            </div>

            <div class="mt-6 border-t border-[#efede7] pt-4 text-center text-xs text-[#74716c]">
              New to <?= e($siteName) ?>?
              <a href="<?= e(appUrl('enroll.php')) ?>" class="font-semibold text-[#1C5973] hover:underline">Submit an enrollment inquiry &rarr;</a>
            </div>
          </div>
        </section>
      </main>

      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>
  </body>
</html>
