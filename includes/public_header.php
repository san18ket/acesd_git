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
$studentLoginHref = appUrl('student-login.php');
$instLoginHref   = function_exists('instituteUrl') ? instituteUrl('login.php') : appUrl('institute/login.php');
$headerSite      = (string)($publicShell['siteName'] ?? 'ACESD');
$headerLogo      = (string)($publicShell['logoAssetUrl'] ?? appUrl('assets/images/acesd-logo.jpg'));
$headerEnroll    = (string)($publicShell['enrollHref'] ?? appUrl('enroll.php'));

$isCoursesActive = in_array($activePage, ['courses', 'syllabus'], true);
$isVerifyActive  = $activePage === 'verify-certificate';
$isPartnerActive = $activePage === 'become-a-partner';
$isEnrollActive  = $activePage === 'enroll';
$isStuLoginActive = $activePage === 'student-login';
?>
  <header id="acesd-header" class="n3-drop sticky top-0 z-50">
    <div id="acesd-navbar-bar" class="n3-nav-bar">
      <!-- Closed mobile/tablet navbar (< 1280px) strictly contains ONLY: [Logo] [Company Name] [Hamburger] -->
      <nav aria-label="Primary" class="n3-frame mx-auto flex h-16 max-w-360 items-center justify-between gap-3 sm:h-18 xl:h-22">
        <a href="<?= e($topHref) ?>" aria-label="<?= e($headerSite) ?> home" class="flex min-w-0 items-center gap-2.5 text-[#171717] xl:shrink-0">
          <div class="acesd-logo-badge flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-[#d9d6d0] bg-[#f8f7f3] p-0.5 shadow-xs sm:size-11">
            <img src="<?= e($headerLogo) ?>" alt="<?= e($headerSite) ?> Official Logo" width="44" height="44" class="size-full object-contain mix-blend-multiply" />
          </div>
          <span class="flex min-w-0 flex-col">
            <span class="truncate text-[clamp(1rem,0.92rem+0.35vw,1.25rem)] leading-tight font-semibold tracking-[-0.025em] text-[#1C5973]"><?= e($headerSite) ?></span>
            <span class="hidden text-[10px] font-medium tracking-[0.04em] text-[#74716c] 2xl:block">CSE Tuition &amp; Certification</span>
          </span>
        </a>

        <!-- Desktop Horizontal Navigation (>= 1280px) -->
        <ul class="hidden items-center gap-4 xl:flex 2xl:gap-5">
          <li>
            <a
              href="<?= e($topHref) ?>"
              <?= $isHomePage ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center whitespace-nowrap py-2 text-[15px] transition-colors duration-200 <?= $isHomePage ? 'font-semibold text-[#1C5973]' : 'font-medium text-[#171717] hover:text-[#1C5973]' ?>"
            >Home</a>
          </li>
          <li>
            <a
              href="<?= e($coursesHref) ?>"
              <?= $isCoursesActive ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center whitespace-nowrap py-2 text-[15px] transition-colors duration-200 <?= $isCoursesActive ? 'font-semibold text-[#1C5973]' : 'font-medium text-[#171717] hover:text-[#1C5973]' ?>"
            >Courses</a>
          </li>
          <li>
            <a
              href="<?= e($certHref) ?>"
              class="inline-flex items-center whitespace-nowrap py-2 text-[15px] font-medium text-[#171717] transition-colors duration-200 hover:text-[#1C5973]"
            >Certificate</a>
          </li>
          <li>
            <a
              href="<?= e($verifyHref) ?>"
              <?= $isVerifyActive ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center whitespace-nowrap py-2 text-[15px] transition-colors duration-200 <?= $isVerifyActive ? 'font-semibold text-[#1C5973]' : 'font-medium text-[#171717] hover:text-[#1C5973]' ?>"
            >Verify Certificate</a>
          </li>
          <li>
            <a
              href="<?= e($partnerHref) ?>"
              <?= $isPartnerActive ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center whitespace-nowrap py-2 text-[15px] transition-colors duration-200 <?= $isPartnerActive ? 'font-semibold text-[#1C5973]' : 'font-medium text-[#171717] hover:text-[#1C5973]' ?>"
            >Become a Partner</a>
          </li>
          <li>
            <a
              href="<?= e($contactHref) ?>"
              class="inline-flex items-center whitespace-nowrap py-2 text-[15px] font-medium text-[#171717] transition-colors duration-200 hover:text-[#1C5973]"
            >Contact</a>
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
            class="theme-toggle-btn relative grid size-10 shrink-0 cursor-pointer place-items-center overflow-hidden rounded-full border border-[#d9d6d0] bg-white/90 text-[#171717] shadow-xs transition-all duration-200 hover:-translate-y-0.5 hover:border-[#1C5973]/50 hover:text-[#1C5973] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1C5973]"
          >
            <span class="theme-icon theme-icon-moon inline-flex items-center justify-center">
              <i data-lucide="moon" class="size-[17px]"></i>
            </span>
            <span class="theme-icon theme-icon-sun inline-flex items-center justify-center">
              <i data-lucide="sun" class="size-[17px]"></i>
            </span>
          </button>

          <a
            href="<?= e($studentLoginHref) ?>"
            <?= $isStuLoginActive ? 'aria-current="page"' : '' ?>
            class="inline-flex h-10 items-center gap-1.5 whitespace-nowrap rounded-full border border-[#d9d6d0] bg-white/90 px-3.5 text-[14px] font-medium text-[#171717] transition-colors duration-200 hover:border-[#1C5973]/40 hover:text-[#1C5973] <?= $isStuLoginActive ? 'border-[#1C5973] text-[#1C5973]' : '' ?>"
          >
            <i data-lucide="user" class="size-3.5"></i>
            <span>Student Login</span>
          </a>

          <a
            href="<?= e($instLoginHref) ?>"
            class="inline-flex h-10 items-center gap-1.5 whitespace-nowrap rounded-full border border-[#1C5973]/25 bg-[#1C5973]/8 px-3.5 text-[14px] font-medium text-[#1C5973] transition-colors duration-200 hover:bg-[#1C5973] hover:text-white"
          >
            <i data-lucide="building-2" class="size-3.5"></i>
            <span>Institute Login</span>
          </a>

          <a
            href="<?= e($headerEnroll) ?>"
            <?= $isEnrollActive ? 'aria-current="page"' : '' ?>
            class="n3-flip inline-flex h-10 cursor-pointer items-center whitespace-nowrap rounded-full px-4 text-[14px] font-medium text-white focus-visible:outline-2 focus-visible:outline-offset-2 <?= $isEnrollActive ? 'bg-[#1C5973]' : 'bg-[#171717]' ?>"
          >
            <span class="n3-flip-box">
              <span class="n3-flip-face gap-1.5">Register Student <i data-lucide="arrow-right" class="size-3.5"></i></span>
              <span aria-hidden="true" class="n3-flip-face n3-flip-back gap-1.5">Register Student <i data-lucide="arrow-right" class="size-3.5"></i></span>
            </span>
          </a>
        </div>

        <!-- Mobile / Tablet Hamburger Menu Button (ONLY right-side item below 1280px) -->
        <button
          type="button"
          id="mobile-menu-toggle"
          aria-label="Open menu"
          aria-expanded="false"
          aria-controls="n3-mobile-menu"
          class="grid size-11 shrink-0 cursor-pointer place-items-center rounded-xl border border-[#d9d6d0] bg-white/90 text-[#0B1F3A] shadow-xs transition-colors hover:border-[#1C5973]/50 hover:text-[#1C5973] xl:hidden"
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
          <div class="mx-auto max-w-360 border-t border-[#171717]/10 pt-3 pb-2">
            <ul class="flex flex-col gap-1" role="list">
              <li>
                <a
                  href="<?= e($topHref) ?>"
                  <?= $isHomePage ? 'aria-current="page"' : '' ?>
                  class="mobile-nav-link flex min-h-11 items-center justify-between rounded-xl px-3.5 py-2.5 text-[15.5px] transition-colors <?= $isHomePage ? 'bg-[#1C5973]/10 font-semibold text-[#1C5973]' : 'font-medium text-[#171717] hover:bg-[#171717]/5' ?>"
                >
                  <span>Home</span>
                  <i data-lucide="chevron-right" class="size-4 opacity-50"></i>
                </a>
              </li>
              <li>
                <a
                  href="<?= e($coursesHref) ?>"
                  <?= $isCoursesActive ? 'aria-current="page"' : '' ?>
                  class="mobile-nav-link flex min-h-11 items-center justify-between rounded-xl px-3.5 py-2.5 text-[15.5px] transition-colors <?= $isCoursesActive ? 'bg-[#1C5973]/10 font-semibold text-[#1C5973]' : 'font-medium text-[#171717] hover:bg-[#171717]/5' ?>"
                >
                  <span>Courses</span>
                  <i data-lucide="chevron-right" class="size-4 opacity-50"></i>
                </a>
              </li>
              <li>
                <a
                  href="<?= e($certHref) ?>"
                  class="mobile-nav-link flex min-h-11 items-center justify-between rounded-xl px-3.5 py-2.5 text-[15.5px] font-medium text-[#171717] transition-colors hover:bg-[#171717]/5"
                >
                  <span>Certificate</span>
                  <i data-lucide="chevron-right" class="size-4 opacity-50"></i>
                </a>
              </li>
              <li>
                <a
                  href="<?= e($verifyHref) ?>"
                  <?= $isVerifyActive ? 'aria-current="page"' : '' ?>
                  class="mobile-nav-link flex min-h-11 items-center justify-between rounded-xl px-3.5 py-2.5 text-[15.5px] transition-colors <?= $isVerifyActive ? 'bg-[#1C5973]/10 font-semibold text-[#1C5973]' : 'font-medium text-[#171717] hover:bg-[#171717]/5' ?>"
                >
                  <span>Verify Certificate</span>
                  <i data-lucide="chevron-right" class="size-4 opacity-50"></i>
                </a>
              </li>
              <li>
                <a
                  href="<?= e($partnerHref) ?>"
                  <?= $isPartnerActive ? 'aria-current="page"' : '' ?>
                  class="mobile-nav-link flex min-h-11 items-center justify-between rounded-xl px-3.5 py-2.5 text-[15.5px] transition-colors <?= $isPartnerActive ? 'bg-[#1C5973]/10 font-semibold text-[#1C5973]' : 'font-medium text-[#171717] hover:bg-[#171717]/5' ?>"
                >
                  <span>Become a Partner</span>
                  <i data-lucide="chevron-right" class="size-4 opacity-50"></i>
                </a>
              </li>
              <li>
                <a
                  href="<?= e($contactHref) ?>"
                  class="mobile-nav-link flex min-h-11 items-center justify-between rounded-xl px-3.5 py-2.5 text-[15.5px] font-medium text-[#171717] transition-colors hover:bg-[#171717]/5"
                >
                  <span>Contact Us</span>
                  <i data-lucide="chevron-right" class="size-4 opacity-50"></i>
                </a>
              </li>
            </ul>

            <div class="mt-3 grid grid-cols-1 gap-2 border-t border-[#171717]/10 pt-3 sm:grid-cols-2">
              <a
                href="<?= e($instLoginHref) ?>"
                class="mobile-nav-link flex min-h-11 items-center justify-center gap-2 rounded-xl border border-[#1C5973]/30 bg-[#1C5973]/10 px-4 text-[15px] font-semibold text-[#1C5973]"
              >
                <i data-lucide="building-2" class="size-4"></i>
                <span>Institute Login</span>
              </a>
              <a
                href="<?= e($studentLoginHref) ?>"
                <?= $isStuLoginActive ? 'aria-current="page"' : '' ?>
                class="mobile-nav-link flex min-h-11 items-center justify-center gap-2 rounded-xl border border-[#d9d6d0] bg-white px-4 text-[15px] font-semibold text-[#0B1F3A]"
              >
                <i data-lucide="user" class="size-4"></i>
                <span>Student Login</span>
              </a>
              <a
                href="<?= e($headerEnroll) ?>"
                <?= $isEnrollActive ? 'aria-current="page"' : '' ?>
                class="mobile-nav-link flex min-h-11 items-center justify-center gap-2 rounded-xl bg-[#0B1F3A] px-4 text-[15px] font-semibold text-white sm:col-span-2"
              >
                <span>Register Student</span>
                <i data-lucide="arrow-right" class="size-4"></i>
              </a>
            </div>

            <div class="mt-3 flex items-center justify-between rounded-xl border border-[#d9d6d0]/80 bg-white/75 px-3.5 py-2">
              <span class="text-[14px] font-medium text-[#171717]">Appearance</span>
              <button
                type="button"
                data-theme-toggle
                aria-label="Switch to dark mode"
                aria-pressed="false"
                class="theme-toggle-btn inline-flex h-10 cursor-pointer items-center gap-2 rounded-full border border-[#d9d6d0] bg-white px-3.5 text-[13.5px] font-semibold text-[#171717]"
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
