<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

$activePage      = (string)($activePublicPage ?? 'home');
$isHomePage      = $activePage === 'home';
$homeBase        = $isHomePage ? '' : appUrl('');
$topHref         = $isHomePage ? '#top' : appUrl('');
$coursesHref     = appUrl('courses.php');
$certHref        = $homeBase . '#certificate';
$contactHref     = $homeBase . '#contact';
$verifyHref      = appUrl('verify-certificate.php');
$partnerHref     = appUrl('become-a-partner.php');
$instLoginHref   = function_exists('instituteUrl') ? instituteUrl('login.php') : appUrl('institute/login.php');
$headerSite      = (string)($publicShell['siteName'] ?? 'ACESD');
$headerLogo      = (string)($publicShell['logoAssetUrl'] ?? appUrl('assets/images/acesd-logo.jpg'));
$headerEnroll    = (string)($publicShell['enrollHref'] ?? appUrl('enroll.php'));

$isCoursesActive = in_array($activePage, ['courses', 'syllabus'], true);
$isVerifyActive  = $activePage === 'verify-certificate';
$isPartnerActive = $activePage === 'become-a-partner';
$isEnrollActive  = $activePage === 'enroll';
?>
  <header id="acesd-header" class="acesd-header n3-drop sticky top-0 z-50">
    <!-- Slim Top Brand Accent Hairline -->
    <div aria-hidden="true" class="h-[2.5px] w-full bg-gradient-to-r from-[#0B1F3A] via-[#1C5973] to-[#2B82A4]"></div>

    <div id="acesd-navbar-bar" class="n3-nav-bar acesd-nav-bar">
      <!-- Closed mobile/tablet navbar (< 1280px) strictly contains ONLY: [Logo] [Company Name] [Hamburger] -->
      <nav aria-label="Primary" class="n3-frame mx-auto flex h-16 max-w-360 items-center justify-between gap-3 sm:h-17 xl:h-19">
        <a href="<?= e($topHref) ?>" aria-label="<?= e($headerSite) ?> home" class="acesd-brand-link group flex min-w-0 items-center gap-2.5 text-[#0B1F3A] xl:shrink-0">
          <div class="acesd-logo-badge flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-slate-200/90 bg-white p-1 shadow-xs transition-all duration-300 group-hover:scale-[1.05] group-hover:border-[#1C5973]/45 group-hover:shadow-[0_6px_16px_-6px_rgba(28,89,115,0.45)] sm:size-10.5">
            <img src="<?= e($headerLogo) ?>" alt="<?= e($headerSite) ?> Official Logo" width="44" height="44" class="size-full object-contain mix-blend-multiply" />
          </div>
          <span class="flex min-w-0 flex-col">
            <span class="acesd-brand-title truncate text-[clamp(1.02rem,0.92rem+0.35vw,1.22rem)] leading-tight font-bold tracking-[-0.025em] text-[#0B1F3A] transition-colors duration-200 group-hover:text-[#1C5973]"><?= e($headerSite) ?></span>
            <span class="acesd-brand-sub hidden text-[10px] font-semibold tracking-[0.06em] text-slate-500 uppercase 2xl:block">CSE Tuition &amp; Certification</span>
          </span>
        </a>

        <!-- Desktop Centered Floating Pill Navigation (>= 1280px) -->
        <ul class="acesd-nav-capsule hidden items-center gap-0.5 rounded-full border border-slate-200/90 bg-slate-100/80 p-1 shadow-[inset_0_1px_2px_rgba(11,31,58,0.04)] xl:flex" role="list">
          <li>
            <a
              href="<?= e($topHref) ?>"
              <?= $isHomePage ? 'aria-current="page"' : '' ?>
              class="acesd-nav-link <?= $isHomePage ? 'is-active' : '' ?>"
            ><span>Home</span></a>
          </li>
          <li>
            <a
              href="<?= e($coursesHref) ?>"
              <?= $isCoursesActive ? 'aria-current="page"' : '' ?>
              class="acesd-nav-link <?= $isCoursesActive ? 'is-active' : '' ?>"
            ><span>Courses</span></a>
          </li>
          <li>
            <a
              href="<?= e($certHref) ?>"
              class="acesd-nav-link"
            ><span>Certificate</span></a>
          </li>
          <li>
            <a
              href="<?= e($verifyHref) ?>"
              <?= $isVerifyActive ? 'aria-current="page"' : '' ?>
              class="acesd-nav-link <?= $isVerifyActive ? 'is-active' : '' ?>"
            ><span>Verify Certificate</span></a>
          </li>
          <li>
            <a
              href="<?= e($partnerHref) ?>"
              <?= $isPartnerActive ? 'aria-current="page"' : '' ?>
              class="acesd-nav-link <?= $isPartnerActive ? 'is-active' : '' ?>"
            ><span>Become a Partner</span></a>
          </li>
          <li>
            <a
              href="<?= e($contactHref) ?>"
              class="acesd-nav-link"
            ><span>Contact</span></a>
          </li>
        </ul>

        <!-- Desktop Action Controls (>= 1280px) -->
        <div class="hidden shrink-0 items-center gap-2 xl:flex">
          <button
            type="button"
            id="theme-toggle-btn"
            aria-label="Switch to dark mode"
            aria-pressed="false"
            title="Switch to dark mode"
            class="theme-toggle-btn acesd-nav-icon-btn relative grid size-10 shrink-0 cursor-pointer place-items-center overflow-hidden rounded-full border border-slate-200/90 bg-white text-[#0B1F3A] shadow-2xs transition-all duration-300 hover:-translate-y-0.5 hover:border-[#1C5973]/45 hover:text-[#1C5973] hover:shadow-[0_6px_16px_-6px_rgba(28,89,115,0.35)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1C5973]"
          >
            <span class="theme-icon theme-icon-moon inline-flex items-center justify-center transition-transform duration-300">
              <i data-lucide="moon" class="size-[17px]"></i>
            </span>
            <span class="theme-icon theme-icon-sun inline-flex items-center justify-center transition-transform duration-300">
              <i data-lucide="sun" class="size-[17px]"></i>
            </span>
          </button>

          <a
            href="<?= e($instLoginHref) ?>"
            class="acesd-nav-cta-secondary group inline-flex h-10 items-center gap-1.5 whitespace-nowrap rounded-full border border-[#1C5973]/28 bg-[#eef6f9] px-3.5 text-[13px] font-semibold text-[#1C5973] transition-all duration-250 hover:-translate-y-0.5 hover:border-[#1C5973] hover:bg-[#1C5973] hover:text-white hover:shadow-[0_8px_20px_-8px_rgba(28,89,115,0.55)] 2xl:px-4 2xl:text-[13.5px]"
          >
            <i data-lucide="building-2" class="size-3.5 transition-transform duration-250 group-hover:scale-110"></i>
            <span>Institute Login</span>
          </a>

          <a
            href="<?= e($headerEnroll) ?>"
            <?= $isEnrollActive ? 'aria-current="page"' : '' ?>
            class="acesd-nav-cta-primary group inline-flex h-10 cursor-pointer items-center gap-1.5 whitespace-nowrap rounded-full bg-gradient-to-r from-[#1C5973] to-[#2B82A4] px-4 text-[13px] font-semibold text-white shadow-[0_8px_20px_-8px_rgba(28,89,115,0.55)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1C5973] 2xl:px-4.5 2xl:text-[13.5px]"
          >
            <span>Register Student</span>
            <i data-lucide="arrow-right" class="size-3.5 transition-transform duration-250 group-hover:translate-x-1"></i>
          </a>
        </div>

        <!-- Mobile / Tablet Hamburger Menu Button (ONLY right-side item below 1280px) -->
        <button
          type="button"
          id="mobile-menu-toggle"
          aria-label="Open menu"
          aria-expanded="false"
          aria-controls="n3-mobile-menu"
          class="acesd-mobile-menu-btn grid size-10.5 shrink-0 cursor-pointer place-items-center rounded-xl border border-slate-200/90 bg-white text-[#0B1F3A] shadow-2xs transition-all duration-200 hover:border-[#1C5973]/45 hover:bg-[#eef6f9] hover:text-[#1C5973] active:scale-95 xl:hidden"
        >
          <span class="menu-icon-bars inline-flex items-center justify-center">
            <i data-lucide="menu" class="size-5"></i>
          </span>
          <span class="menu-icon-close hidden items-center justify-center">
            <i data-lucide="x" class="size-5"></i>
          </span>
        </button>
      </nav>

      <!-- Mobile / Tablet Overlay Navigation Drawer (< 1280px) -->
      <div id="n3-mobile-menu" data-open="false" aria-hidden="true" class="n3-mobile-menu n3-frame xl:hidden">
        <div class="n3-mobile-menu-inner">
          <div class="mx-auto max-w-360 border-t border-slate-200/80 pt-3 pb-3">
            <ul class="grid grid-cols-1 gap-1.5 sm:grid-cols-2" role="list">
              <li>
                <a
                  href="<?= e($topHref) ?>"
                  <?= $isHomePage ? 'aria-current="page"' : '' ?>
                  class="mobile-nav-link acesd-drawer-link group flex min-h-11.5 items-center justify-between rounded-xl px-3 py-2 text-[14.5px] transition-all duration-200 <?= $isHomePage ? 'is-active' : '' ?>"
                >
                  <span class="flex items-center gap-2.5">
                    <span class="acesd-drawer-icon grid size-8 shrink-0 place-items-center rounded-lg bg-[#1C5973]/10 text-[#1C5973]">
                      <i data-lucide="globe" class="size-4"></i>
                    </span>
                    <span>Home</span>
                  </span>
                  <i data-lucide="chevron-right" class="size-4 opacity-40 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:opacity-80"></i>
                </a>
              </li>
              <li>
                <a
                  href="<?= e($coursesHref) ?>"
                  <?= $isCoursesActive ? 'aria-current="page"' : '' ?>
                  class="mobile-nav-link acesd-drawer-link group flex min-h-11.5 items-center justify-between rounded-xl px-3 py-2 text-[14.5px] transition-all duration-200 <?= $isCoursesActive ? 'is-active' : '' ?>"
                >
                  <span class="flex items-center gap-2.5">
                    <span class="acesd-drawer-icon grid size-8 shrink-0 place-items-center rounded-lg bg-[#1C5973]/10 text-[#1C5973]">
                      <i data-lucide="book-open" class="size-4"></i>
                    </span>
                    <span>Courses</span>
                  </span>
                  <i data-lucide="chevron-right" class="size-4 opacity-40 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:opacity-80"></i>
                </a>
              </li>
              <li>
                <a
                  href="<?= e($certHref) ?>"
                  class="mobile-nav-link acesd-drawer-link group flex min-h-11.5 items-center justify-between rounded-xl px-3 py-2 text-[14.5px] transition-all duration-200"
                >
                  <span class="flex items-center gap-2.5">
                    <span class="acesd-drawer-icon grid size-8 shrink-0 place-items-center rounded-lg bg-[#ff7a2f]/10 text-[#ff7a2f]">
                      <i data-lucide="award" class="size-4"></i>
                    </span>
                    <span>Certificate</span>
                  </span>
                  <i data-lucide="chevron-right" class="size-4 opacity-40 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:opacity-80"></i>
                </a>
              </li>
              <li>
                <a
                  href="<?= e($verifyHref) ?>"
                  <?= $isVerifyActive ? 'aria-current="page"' : '' ?>
                  class="mobile-nav-link acesd-drawer-link group flex min-h-11.5 items-center justify-between rounded-xl px-3 py-2 text-[14.5px] transition-all duration-200 <?= $isVerifyActive ? 'is-active' : '' ?>"
                >
                  <span class="flex items-center gap-2.5">
                    <span class="acesd-drawer-icon grid size-8 shrink-0 place-items-center rounded-lg bg-emerald-500/12 text-[#16A34A]">
                      <i data-lucide="shield-check" class="size-4"></i>
                    </span>
                    <span>Verify Certificate</span>
                  </span>
                  <i data-lucide="chevron-right" class="size-4 opacity-40 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:opacity-80"></i>
                </a>
              </li>
              <li>
                <a
                  href="<?= e($partnerHref) ?>"
                  <?= $isPartnerActive ? 'aria-current="page"' : '' ?>
                  class="mobile-nav-link acesd-drawer-link group flex min-h-11.5 items-center justify-between rounded-xl px-3 py-2 text-[14.5px] transition-all duration-200 <?= $isPartnerActive ? 'is-active' : '' ?>"
                >
                  <span class="flex items-center gap-2.5">
                    <span class="acesd-drawer-icon grid size-8 shrink-0 place-items-center rounded-lg bg-[#1C5973]/10 text-[#1C5973]">
                      <i data-lucide="building-2" class="size-4"></i>
                    </span>
                    <span>Become a Partner</span>
                  </span>
                  <i data-lucide="chevron-right" class="size-4 opacity-40 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:opacity-80"></i>
                </a>
              </li>
              <li>
                <a
                  href="<?= e($contactHref) ?>"
                  class="mobile-nav-link acesd-drawer-link group flex min-h-11.5 items-center justify-between rounded-xl px-3 py-2 text-[14.5px] transition-all duration-200"
                >
                  <span class="flex items-center gap-2.5">
                    <span class="acesd-drawer-icon grid size-8 shrink-0 place-items-center rounded-lg bg-slate-500/10 text-slate-600">
                      <i data-lucide="mail" class="size-4"></i>
                    </span>
                    <span>Contact Us</span>
                  </span>
                  <i data-lucide="chevron-right" class="size-4 opacity-40 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:opacity-80"></i>
                </a>
              </li>
            </ul>

            <div class="mt-3 grid grid-cols-1 gap-2 border-t border-slate-200/80 pt-3 sm:grid-cols-2">
              <a
                href="<?= e($instLoginHref) ?>"
                class="mobile-nav-link acesd-nav-cta-secondary flex min-h-11.5 items-center justify-center gap-2 rounded-xl border border-[#1C5973]/28 bg-[#eef6f9] px-4 text-[14.5px] font-semibold text-[#1C5973] transition-colors hover:bg-[#1C5973] hover:text-white"
              >
                <i data-lucide="building-2" class="size-4"></i>
                <span>Institute Login</span>
              </a>
              <a
                href="<?= e($headerEnroll) ?>"
                <?= $isEnrollActive ? 'aria-current="page"' : '' ?>
                class="mobile-nav-link acesd-nav-cta-primary flex min-h-11.5 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#1C5973] to-[#2B82A4] px-4 text-[14.5px] font-semibold text-white shadow-sm"
              >
                <span>Register Student</span>
                <i data-lucide="arrow-right" class="size-4"></i>
              </a>
            </div>

            <div class="acesd-drawer-theme mt-3 flex items-center justify-between rounded-xl border border-slate-200/90 bg-slate-50/90 px-3.5 py-2">
              <span class="text-[13.5px] font-semibold text-[#0B1F3A]">Appearance</span>
              <button
                type="button"
                data-theme-toggle
                aria-label="Switch to dark mode"
                aria-pressed="false"
                class="theme-toggle-btn inline-flex h-9.5 cursor-pointer items-center gap-2 rounded-full border border-slate-200 bg-white px-3.5 text-[13px] font-semibold text-[#0B1F3A] shadow-2xs transition hover:border-[#1C5973]/45 hover:text-[#1C5973]"
              >
                <span class="relative inline-flex size-4 items-center justify-center">
                  <span class="theme-icon theme-icon-moon inline-flex items-center justify-center"><i data-lucide="moon" class="size-4"></i></span>
                  <span class="theme-icon theme-icon-sun inline-flex items-center justify-center"><i data-lucide="sun" class="size-4"></i></span>
                </span>
                <span class="theme-toggle-label">Dark mode</span>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </header>
  <div id="n3-mobile-backdrop" aria-hidden="true" class="n3-mobile-backdrop xl:hidden"></div>
