<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

$isHomePage    = ($activePublicPage ?? 'home') === 'home';
$homeBase      = $isHomePage ? '' : appUrl('');
$topHref       = $isHomePage ? '#top' : appUrl('');
$coursesHref   = appUrl('courses.php');
$certHref      = $homeBase . '#certificate';
$howHref       = $homeBase . '#how-it-works';
$contactHref   = $homeBase . '#contact';
$verifyHref    = appUrl('verify-certificate.php');
$loginHref     = appUrl('student-login.php');
$footerSite    = (string)($publicShell['siteName'] ?? 'ACESD');
$footerLogo    = (string)($publicShell['logoAssetUrl'] ?? appUrl('assets/images/acesd-logo.jpg'));
$compInfo      = (array)($publicShell['company'] ?? []);
$footerEmail   = trim((string)($compInfo['email'] ?? ''));
$footerMobile  = trim((string)($compInfo['mobile'] ?? ''));
$footerAddress = trim((string)($compInfo['address'] ?? ''));
$footerSites   = is_array($compInfo['websites'] ?? null) ? $compInfo['websites'] : [];
?>
<footer class="acesd-footer relative overflow-hidden border-t border-slate-200/90 text-slate-900" style="--df-accent: #1C5973;">
  <!-- Slim Top Brand Accent Bar -->
  <div aria-hidden="true" class="h-[3px] w-full bg-gradient-to-r from-[#0B1F3A] via-[#1C5973] to-[#2B82A4]"></div>

  <div class="n3-frame mx-auto max-w-360 pt-7 pb-6 sm:pt-10 sm:pb-8 md:pt-12 md:pb-10">
    <div class="grid grid-cols-1 gap-6 md:grid-cols-[minmax(0,1.55fr)_repeat(3,minmax(0,1fr))] md:gap-8 lg:gap-10">

      <!-- Column 1: Brand, Trust Badge, Touch-Friendly Contact Chips & Compact Newsletter -->
      <div class="min-w-0">
        <div class="flex flex-wrap items-center justify-between gap-2.5">
          <a href="<?= e($topHref) ?>" class="inline-flex items-center gap-2.5 rounded-sm text-base font-bold tracking-tight text-[#0B1F3A]">
            <span class="acesd-logo-badge flex size-10 items-center justify-center overflow-hidden rounded-xl border border-slate-200/90 bg-white p-1 shadow-xs">
              <img src="<?= e($footerLogo) ?>" alt="<?= e($footerSite) ?> Official Logo" class="size-full object-contain mix-blend-multiply" />
            </span>
            <span class="text-lg font-bold tracking-[-0.02em]"><?= e($footerSite) ?></span>
          </a>
          <span class="acesd-footer-badge inline-flex items-center gap-1.5 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-2.5 py-1 text-[10.5px] font-bold tracking-[0.06em] text-[#1C5973] uppercase">
            <span class="size-1.5 rounded-full bg-[#16A34A]" aria-hidden="true"></span>
            Reg. E-3864
          </span>
        </div>

        <p class="mt-3 max-w-md text-[13px] leading-relaxed text-slate-600 sm:text-sm">
          Association for Computer Education and Skill Development (संगणक शिक्षा एवं कौशल विकास समिति). Registered under Indian Trust Act 1950 Art. 29 &amp; MCA Govt. of India.
        </p>

        <?php if ($footerEmail !== '' || $footerMobile !== '' || $footerAddress !== '' || !empty($footerSites)): ?>
        <div class="mt-3.5 flex flex-wrap gap-2">
          <?php if ($footerMobile !== ''): ?>
            <a
              href="tel:<?= e(preg_replace('/[^0-9+]/', '', $footerMobile)) ?>"
              class="acesd-footer-chip inline-flex min-h-9.5 items-center gap-1.5 rounded-xl border border-slate-200/90 bg-white px-3 text-xs font-semibold text-[#0B1F3A] shadow-2xs transition hover:border-[#1C5973] hover:text-[#1C5973]"
            >
              <i data-lucide="phone" class="size-3.5 shrink-0 text-[#1C5973]"></i>
              <span><?= e($footerMobile) ?></span>
            </a>
          <?php endif; ?>
          <?php if ($footerEmail !== ''): ?>
            <a
              href="mailto:<?= e($footerEmail) ?>"
              class="acesd-footer-chip inline-flex min-h-9.5 max-w-full items-center gap-1.5 rounded-xl border border-slate-200/90 bg-white px-3 text-xs font-semibold text-[#0B1F3A] shadow-2xs transition hover:border-[#1C5973] hover:text-[#1C5973]"
            >
              <i data-lucide="mail" class="size-3.5 shrink-0 text-[#1C5973]"></i>
              <span class="truncate"><?= e($footerEmail) ?></span>
            </a>
          <?php endif; ?>
          <?php foreach ($footerSites as $siteUrl): ?>
            <a
              href="<?= e($siteUrl) ?>"
              target="_blank"
              rel="noopener noreferrer"
              class="acesd-footer-chip inline-flex min-h-9.5 items-center gap-1.5 rounded-xl border border-slate-200/90 bg-white px-3 text-xs font-semibold text-[#0B1F3A] shadow-2xs transition hover:border-[#1C5973] hover:text-[#1C5973]"
            >
              <i data-lucide="globe" class="size-3.5 shrink-0 text-[#1C5973]"></i>
              <span><?= e(preg_replace('#^https?://#i', '', $siteUrl)) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
        <?php if ($footerAddress !== ''): ?>
          <p class="mt-2.5 flex items-start gap-1.5 text-xs leading-snug text-slate-500">
            <i data-lucide="map-pin" class="mt-0.5 size-3.5 shrink-0 text-[#ff7a2f]"></i>
            <span><?= e($footerAddress) ?></span>
          </p>
        <?php endif; ?>
        <?php endif; ?>
      </div>

      <!-- Mobile Card Accordions (< 768px) / Open Executive Columns (>= 768px) -->
      <div class="grid grid-cols-1 gap-2.5 md:col-span-3 md:grid-cols-3 md:gap-8">
        <nav aria-label="CSE Courses" class="min-w-0">
          <details class="footer-acc acesd-footer-acc-card rounded-2xl border border-slate-200/90 bg-white md:rounded-none md:border-0 md:bg-transparent" data-footer-acc>
            <summary class="flex min-h-12 cursor-pointer items-center justify-between px-4 py-2.5 text-sm font-bold text-[#0B1F3A] select-none md:min-h-0 md:px-0 md:pb-3">
              <span class="flex items-center gap-2">
                <i data-lucide="book-open" class="size-4 text-[#1C5973] md:hidden" aria-hidden="true"></i>
                <span>CSE Courses</span>
              </span>
              <i data-lucide="chevron-down" class="footer-acc-chevron size-4 shrink-0 text-slate-400" aria-hidden="true"></i>
            </summary>
            <ul class="grid grid-cols-2 gap-x-3 gap-y-0.5 border-t border-slate-100 px-4 py-2.5 md:block md:space-y-2.5 md:border-0 md:px-0 md:py-0">
              <li>
                <a href="<?= e($coursesHref) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  All Courses
                </a>
              </li>
              <li>
                <a href="<?= e($coursesHref) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  DSA &amp; Coding
                </a>
              </li>
              <li>
                <a href="<?= e($coursesHref) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  Full-Stack Dev
                </a>
              </li>
              <li>
                <a href="<?= e($coursesHref) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  Core CSE &amp; AI
                </a>
              </li>
            </ul>
          </details>
        </nav>

        <nav aria-label="Certification" class="min-w-0">
          <details class="footer-acc acesd-footer-acc-card rounded-2xl border border-slate-200/90 bg-white md:rounded-none md:border-0 md:bg-transparent" data-footer-acc>
            <summary class="flex min-h-12 cursor-pointer items-center justify-between px-4 py-2.5 text-sm font-bold text-[#0B1F3A] select-none md:min-h-0 md:px-0 md:pb-3">
              <span class="flex items-center gap-2">
                <i data-lucide="shield-check" class="size-4 text-[#16A34A] md:hidden" aria-hidden="true"></i>
                <span>Certification</span>
              </span>
              <i data-lucide="chevron-down" class="footer-acc-chevron size-4 shrink-0 text-slate-400" aria-hidden="true"></i>
            </summary>
            <ul class="grid grid-cols-2 gap-x-3 gap-y-0.5 border-t border-slate-100 px-4 py-2.5 md:block md:space-y-2.5 md:border-0 md:px-0 md:py-0">
              <li>
                <a href="<?= e($certHref) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  Sample Certificate
                </a>
              </li>
              <li>
                <a href="<?= e($howHref) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  4-Step Pathway
                </a>
              </li>
              <li>
                <a href="<?= e($certHref) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  Grading Scale
                </a>
              </li>
              <li>
                <a href="<?= e($verifyHref) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  Verify Certificate
                </a>
              </li>
            </ul>
          </details>
        </nav>

        <nav aria-label="ACESD Partners and Portals" class="min-w-0">
          <details class="footer-acc acesd-footer-acc-card rounded-2xl border border-slate-200/90 bg-white md:rounded-none md:border-0 md:bg-transparent" data-footer-acc>
            <summary class="flex min-h-12 cursor-pointer items-center justify-between px-4 py-2.5 text-sm font-bold text-[#0B1F3A] select-none md:min-h-0 md:px-0 md:pb-3">
              <span class="flex items-center gap-2">
                <i data-lucide="building-2" class="size-4 text-[#ff7a2f] md:hidden" aria-hidden="true"></i>
                <span>Partners &amp; Portals</span>
              </span>
              <i data-lucide="chevron-down" class="footer-acc-chevron size-4 shrink-0 text-slate-400" aria-hidden="true"></i>
            </summary>
            <ul class="grid grid-cols-2 gap-x-3 gap-y-0.5 border-t border-slate-100 px-4 py-2.5 md:block md:space-y-2.5 md:border-0 md:px-0 md:py-0">
              <li>
                <a href="<?= e($loginHref) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  Student Login
                </a>
              </li>
              <li>
                <a href="<?= e(function_exists('instituteUrl') ? instituteUrl('login.php') : appUrl('institute/login.php')) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  Institute Login
                </a>
              </li>
              <li>
                <a href="<?= e(appUrl('become-a-partner.php')) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  Become a Partner
                </a>
              </li>
              <li>
                <a href="<?= e(appUrl('verify-institute.php')) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  Verify Institute
                </a>
              </li>
              <li>
                <a href="<?= e(appUrl('enroll.php')) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  Register Student
                </a>
              </li>
              <li>
                <a href="<?= e(appUrl('track-application.php')) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  Track Application
                </a>
              </li>
              <li>
                <a href="<?= e(appUrl('studentverification.php')) ?>" class="inline-flex min-h-9.5 items-center text-[13px] font-medium text-slate-600 transition-colors hover:text-[#1C5973] md:min-h-0 md:text-sm">
                  Student Verify
                </a>
              </li>
            </ul>
          </details>
        </nav>
      </div>
    </div>
  </div>

  <!-- Compact Dithered ACESD Watermark Band -->
  <div id="df-band" aria-hidden="true" class="df-band relative h-18 overflow-hidden sm:h-28 md:h-36">
    <div id="df-field" class="df-field">
      <div class="df-dots"></div>
    </div>
    <p class="df-mark pointer-events-none absolute inset-x-0 -bottom-[0.06em] text-center select-none text-[clamp(3.25rem,18vw,10.5rem)] leading-[0.8] font-bold tracking-[-0.06em]">
      <?= e($footerSite) ?>
    </p>
  </div>

  <!-- Clean Bottom Legal & Actions Bar -->
  <div class="acesd-footer-bottom border-t border-slate-200/80 bg-white/80">
    <div class="n3-frame mx-auto flex max-w-360 flex-col items-center gap-3 py-4 text-center text-xs text-slate-500 sm:flex-row sm:items-center sm:justify-between sm:py-4.5 sm:text-left sm:text-[13px]">
      <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 sm:justify-start">
        <p class="font-medium text-slate-600">&copy; <?= date('Y') ?> <?= e($footerSite) ?>. All rights reserved.</p>
        <span aria-hidden="true" class="hidden text-slate-300 sm:inline">&bull;</span>
        <span class="flex items-center gap-x-2">
          <a href="<?= e($certHref) ?>" class="rounded-sm transition-colors hover:text-[#1C5973]">Reg. No. E-3864</a>
          <span aria-hidden="true" class="text-slate-300">&bull;</span>
          <a href="<?= e($certHref) ?>" class="rounded-sm transition-colors hover:text-[#1C5973]">Nagpur, Maharashtra</a>
        </span>
      </div>

      <div class="flex w-full items-center justify-between gap-2 sm:w-auto sm:justify-end">
        <div class="flex items-center gap-1">
          <a href="<?= e($topHref) ?>" aria-label="Website" class="acesd-footer-icon-btn grid size-10 place-items-center rounded-xl border border-slate-200/80 bg-white text-slate-600 transition-colors hover:border-[#1C5973] hover:text-[#1C5973] sm:size-9"><i data-lucide="globe" class="size-4"></i></a>
          <a href="<?= e($coursesHref) ?>" aria-label="CSE Courses" class="acesd-footer-icon-btn grid size-10 place-items-center rounded-xl border border-slate-200/80 bg-white text-slate-600 transition-colors hover:border-[#1C5973] hover:text-[#1C5973] sm:size-9"><i data-lucide="code-2" class="size-4"></i></a>
          <a href="<?= e($certHref) ?>" aria-label="Certification" class="acesd-footer-icon-btn grid size-10 place-items-center rounded-xl border border-slate-200/80 bg-white text-slate-600 transition-colors hover:border-[#1C5973] hover:text-[#1C5973] sm:size-9"><i data-lucide="graduation-cap" class="size-4"></i></a>
          <a href="<?= e($contactHref) ?>" aria-label="Contact" class="acesd-footer-icon-btn grid size-10 place-items-center rounded-xl border border-slate-200/80 bg-white text-slate-600 transition-colors hover:border-[#1C5973] hover:text-[#1C5973] sm:size-9"><i data-lucide="mail" class="size-4"></i></a>
        </div>
        <button
          type="button"
          id="back-to-top-btn"
          class="acesd-footer-top-btn inline-flex min-h-10 cursor-pointer items-center gap-1.5 rounded-xl border border-slate-200/90 bg-white px-3.5 text-xs font-semibold text-[#0B1F3A] shadow-2xs transition-colors hover:border-[#1C5973] hover:text-[#1C5973] sm:min-h-9"
        >
          <span>Top</span>
          <i data-lucide="arrow-up" class="size-3.5 text-[#1C5973]"></i>
        </button>
      </div>
    </div>
  </div>
</footer>
<script type="application/json" id="acesd-public-config"><?= json_encode($publicShell['publicConfig'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
