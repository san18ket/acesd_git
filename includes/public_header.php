<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

$activePage   = (string)($activePublicPage ?? 'home');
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
  <header id="acesd-header" class="n3-drop sticky top-0 z-50">
    <div id="acesd-navbar-bar" class="n3-nav-bar">
      <nav aria-label="Primary" class="n3-frame mx-auto flex h-18 max-w-360 items-center justify-between gap-3 lg:h-22">
        <a href="<?= e($topHref) ?>" aria-label="<?= e($headerSite) ?> home" class="flex shrink-0 items-center gap-2.5 text-[#171717]">
          <div class="acesd-logo-badge flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-[#d9d6d0] bg-[#f8f7f3] p-0.5 shadow-xs sm:size-11">
            <img src="<?= e($headerLogo) ?>" alt="<?= e($headerSite) ?> Official Logo" class="size-full object-contain mix-blend-multiply" />
          </div>
          <div class="flex flex-col">
            <span class="text-[18px] leading-none font-semibold tracking-[-0.03em] text-[#1C5973] sm:text-[20px]"><?= e($headerSite) ?></span>
            <span class="hidden text-[10px] font-medium tracking-[0.04em] text-[#74716c] 2xl:block">CSE Tuition &amp; Certification</span>
          </div>
        </a>

        <ul class="hidden items-center gap-3.5 lg:flex xl:gap-5">
          <li>
            <a
              href="<?= e($topHref) ?>"
              <?= $isHomePage ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center whitespace-nowrap py-2 text-[13.5px] xl:text-[14px] transition-colors duration-200 <?= $isHomePage ? 'font-semibold text-[#1C5973]' : 'font-medium text-[#171717] hover:text-[#1C5973]' ?>"
            >Home</a>
          </li>
          <li>
            <a
              href="<?= e($coursesHref) ?>"
              <?= $isCoursesActive ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center whitespace-nowrap py-2 text-[13.5px] xl:text-[14px] transition-colors duration-200 <?= $isCoursesActive ? 'font-semibold text-[#1C5973]' : 'font-medium text-[#171717] hover:text-[#1C5973]' ?>"
            >Courses</a>
          </li>
          <li>
            <a
              href="<?= e($certHref) ?>"
              class="inline-flex items-center whitespace-nowrap py-2 text-[13.5px] xl:text-[14px] font-medium text-[#171717] transition-colors duration-200 hover:text-[#1C5973]"
            >Certificate</a>
          </li>
          <li>
            <a
              href="<?= e($verifyHref) ?>"
              <?= $isVerifyActive ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center whitespace-nowrap py-2 text-[13.5px] xl:text-[14px] transition-colors duration-200 <?= $isVerifyActive ? 'font-semibold text-[#1C5973]' : 'font-medium text-[#171717] hover:text-[#1C5973]' ?>"
            >Verify Certificate</a>
          </li>
          <li>
            <a
              href="<?= e($partnerHref) ?>"
              <?= $isPartnerActive ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center whitespace-nowrap py-2 text-[13.5px] xl:text-[14px] transition-colors duration-200 <?= $isPartnerActive ? 'font-semibold text-[#1C5973]' : 'font-medium text-[#171717] hover:text-[#1C5973]' ?>"
            >Become a Partner</a>
          </li>
          <li>
            <a
              href="<?= e($contactHref) ?>"
              class="inline-flex items-center whitespace-nowrap py-2 text-[13.5px] xl:text-[14px] font-medium text-[#171717] transition-colors duration-200 hover:text-[#1C5973]"
            >Contact</a>
          </li>
        </ul>

        <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
          <button
            type="button"
            id="theme-toggle-btn"
            aria-label="Switch to dark mode"
            aria-pressed="false"
            title="Switch to dark mode"
            class="theme-toggle-btn relative grid size-9.5 shrink-0 cursor-pointer place-items-center overflow-hidden rounded-full border border-[#d9d6d0] bg-white/90 text-[#171717] shadow-xs transition-all duration-200 hover:-translate-y-0.5 hover:border-[#1C5973]/50 hover:text-[#1C5973] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1C5973] sm:size-10"
          >
            <span class="theme-icon theme-icon-moon inline-flex items-center justify-center">
              <i data-lucide="moon" class="size-[17px]"></i>
            </span>
            <span class="theme-icon theme-icon-sun inline-flex items-center justify-center">
              <i data-lucide="sun" class="size-[17px]"></i>
            </span>
          </button>

          <a
            href="<?= e($instLoginHref) ?>"
            class="hidden h-9.5 items-center gap-1.5 whitespace-nowrap rounded-full border border-[#1C5973]/25 bg-[#1C5973]/8 px-3 text-[12.5px] xl:text-[13px] font-medium text-[#1C5973] transition-colors duration-200 hover:bg-[#1C5973] hover:text-white md:inline-flex"
          >
            <i data-lucide="building-2" class="size-3.5"></i>
            <span>Institute Login</span>
          </a>

          <a
            href="<?= e($headerEnroll) ?>"
            <?= $isEnrollActive ? 'aria-current="page"' : '' ?>
            class="n3-flip inline-flex h-9.5 cursor-pointer items-center whitespace-nowrap rounded-full px-3 text-[12.5px] font-medium text-white focus-visible:outline-2 focus-visible:outline-offset-2 sm:h-10 sm:px-4 xl:text-[13px] <?= $isEnrollActive ? 'bg-[#1C5973]' : 'bg-[#171717]' ?>"
          >
            <span class="n3-flip-box">
              <span class="n3-flip-face gap-1.5">Register Student <i data-lucide="arrow-right" class="size-3.5"></i></span>
              <span aria-hidden="true" class="n3-flip-face n3-flip-back gap-1.5">Register Student <i data-lucide="arrow-right" class="size-3.5"></i></span>
            </span>
          </a>

          <button
            type="button"
            id="mobile-menu-toggle"
            aria-label="Open menu"
            aria-expanded="false"
            aria-controls="n3-mobile-menu"
            class="grid size-10 cursor-pointer place-items-center rounded-full text-[#171717] lg:hidden"
          >
            <i data-lucide="menu" class="size-5"></i>
          </button>
        </div>
      </nav>

      <div id="n3-mobile-menu" data-open="false" aria-hidden="true" class="n3-mobile-menu n3-frame lg:hidden">
        <div class="n3-mobile-menu-inner">
        <ul class="flex flex-col border-t border-[#171717]/10 pt-2 text-center">
          <li>
            <a
              href="<?= e($topHref) ?>"
              <?= $isHomePage ? 'aria-current="page"' : '' ?>
              class="mobile-nav-link flex h-11 items-center justify-center text-[15.5px] <?= $isHomePage ? 'font-semibold text-[#1C5973]' : 'text-[#171717]' ?>"
            >Home</a>
          </li>
          <li>
            <a
              href="<?= e($coursesHref) ?>"
              <?= $isCoursesActive ? 'aria-current="page"' : '' ?>
              class="mobile-nav-link flex h-11 items-center justify-center text-[15.5px] <?= $isCoursesActive ? 'font-semibold text-[#1C5973]' : 'text-[#171717]' ?>"
            >Courses</a>
          </li>
          <li>
            <a
              href="<?= e($certHref) ?>"
              class="mobile-nav-link flex h-11 items-center justify-center text-[15.5px] text-[#171717]"
            >Certificate</a>
          </li>
          <li>
            <a
              href="<?= e($verifyHref) ?>"
              <?= $isVerifyActive ? 'aria-current="page"' : '' ?>
              class="mobile-nav-link flex h-11 items-center justify-center text-[15.5px] <?= $isVerifyActive ? 'font-semibold text-[#1C5973]' : 'text-[#171717]' ?>"
            >Verify Certificate</a>
          </li>
          <li>
            <a
              href="<?= e($partnerHref) ?>"
              <?= $isPartnerActive ? 'aria-current="page"' : '' ?>
              class="mobile-nav-link flex h-11 items-center justify-center text-[15.5px] <?= $isPartnerActive ? 'font-semibold text-[#1C5973]' : 'text-[#171717]' ?>"
            >Become a Partner</a>
          </li>
          <li>
            <a
              href="<?= e($contactHref) ?>"
              class="mobile-nav-link flex h-11 items-center justify-center text-[15.5px] text-[#171717]"
            >Contact</a>
          </li>
          <li class="mt-2 grid grid-cols-1 gap-2 border-t border-[#171717]/10 pt-3 sm:grid-cols-2">
            <a
              href="<?= e($instLoginHref) ?>"
              class="mobile-nav-link flex h-11 items-center justify-center gap-1.5 rounded-xl border border-[#1C5973]/30 bg-[#1C5973]/10 px-4 text-[14.5px] font-semibold text-[#1C5973]"
            >
              <i data-lucide="building-2" class="size-4"></i>
              <span>Institute Login</span>
            </a>
            <a
              href="<?= e($headerEnroll) ?>"
              class="mobile-nav-link flex h-11 items-center justify-center rounded-xl bg-[#171717] px-4 text-[14.5px] font-medium text-white"
            >Register Student</a>
          </li>
        </ul>
        </div>
      </div>
    </div>
  </header>
