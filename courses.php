<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';
require_once INCLUDES_PATH . '/course_card.php';

$activePublicPage = 'courses';
$publicShell      = getPublicShellState();

$siteName         = $publicShell['siteName'];
$logoAssetUrl     = $publicShell['logoAssetUrl'];
$activeCourses    = function_exists('getAllActiveCourses') ? getAllActiveCourses() : [];
$activeCategories = function_exists('getCourseCategories') ? getCourseCategories(true) : [];
$courseViewItems  = buildCourseCardItems($activeCourses);
$courseCount      = count($courseViewItems);
$categoryCount    = count($activeCategories);

$requestedCat = isset($_GET['category']) ? trim((string)$_GET['category']) : '';
$validSlugs   = array_map(static fn($c) => (string)($c['slug'] ?? ''), $activeCategories);
$initialCat   = ($requestedCat !== '' && in_array($requestedCat, $validSlugs, true)) ? $requestedCat : 'All Courses';
?>
<!doctype html>
<html lang="en"<?= function_exists('getPublicThemeAttr') ? getPublicThemeAttr() : '' ?>>
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" type="image/jpeg" href="<?= e($logoAssetUrl) ?>" />
    <title>Courses — <?= e($siteName) ?> CSE Online Tuition &amp; Accredited Certification</title>
    <meta name="description" content="Explore all published CSE online tuition courses, practical coding batches, complete syllabuses, and verifiable certification programs from ACESD (Reg. No. E-3864)." />
    <link rel="canonical" href="<?= e(appFullUrl('courses.php')) ?>" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  </head>
  <body class="min-h-screen bg-[#f8f7f3] text-[#171717]">
    <div class="n3-root relative isolate w-full overflow-x-clip bg-[#f8f7f3] antialiased text-[#171717]">
      <div aria-hidden="true" class="n3-hero-glow pointer-events-none absolute inset-x-0 top-0 -z-20 h-[520px]"></div>

      <!-- Subtle Architectural Grid Backdrop -->
      <div id="hero-floor" aria-hidden="true" data-spot="off" class="n3-floor-wrap pointer-events-none absolute inset-0 -z-10 overflow-hidden">
        <svg class="n3-floor absolute inset-0" width="100%" height="100%">
          <defs>
            <pattern id="n3-floor-cell" width="84" height="48" patternUnits="userSpaceOnUse">
              <path d="M0 24L42 0L84 24M0 24L42 48L84 24" fill="none" stroke="#D3CFC6" stroke-width="0.8" />
            </pattern>
          </defs>
          <rect width="100%" height="100%" fill="url(#n3-floor-cell)" />
        </svg>
      </div>

      <?php require INCLUDES_PATH . '/public_header.php'; ?>

      <main class="pb-16 sm:pb-24">
        <!-- Courses Page Hero -->
        <section class="n3-frame mx-auto max-w-360 pt-7 pb-6 sm:pt-10 sm:pb-8">
          <div class="flex flex-wrap items-center justify-between gap-4">
            <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 text-xs font-medium text-[#74716c] sm:text-sm">
              <a href="<?= e(appUrl('')) ?>" class="transition-colors hover:text-[#1C5973]">Home</a>
              <span aria-hidden="true">/</span>
              <span class="font-semibold text-[#171717]" aria-current="page">Courses</span>
            </nav>

            <a
              href="<?= e(appUrl('')) ?>"
              class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-white/80 px-3.5 py-1.5 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]"
            >
              <i data-lucide="arrow-left" class="size-3.5"></i>
              Back to Home
            </a>
          </div>

          <div class="mt-6 flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
            <div class="max-w-3xl">
              <p class="inline-flex items-center gap-2 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-3.5 py-1 text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">
                <i data-lucide="book-open" class="size-3.5"></i>
                CSE Course Catalog
              </p>
              <h1 class="mt-3.5 text-3xl leading-[1.1] font-medium tracking-[-0.03em] text-[#171717] sm:text-4xl lg:text-[2.75rem]">
                Courses built for CSE semesters, placements &amp; certified mastery
              </h1>
              <p class="mt-3 max-w-2xl text-sm leading-relaxed text-[#74716c] sm:text-base">
                Browse every active <?= e($siteName) ?> course. Inspect complete syllabuses or enroll directly in live batches with practical assessments and verifiable certification.
              </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 lg:justify-end">
              <div class="inline-flex items-center gap-2 rounded-2xl border border-[#d9d6d0] bg-white/85 px-4 py-2.5 shadow-xs backdrop-blur-xs">
                <i data-lucide="graduation-cap" class="size-4.5 text-[#1C5973]"></i>
                <div>
                  <p class="text-sm leading-none font-semibold text-[#171717]"><?= $courseCount ?></p>
                  <p class="mt-0.5 text-[10.5px] leading-none text-[#74716c]"><?= $courseCount === 1 ? 'Course' : 'Courses' ?></p>
                </div>
              </div>
              <div class="inline-flex items-center gap-2 rounded-2xl border border-[#d9d6d0] bg-white/85 px-4 py-2.5 shadow-xs backdrop-blur-xs">
                <i data-lucide="layout-dashboard" class="size-4.5 text-[#ff7a2f]"></i>
                <div>
                  <p class="text-sm leading-none font-semibold text-[#171717]"><?= $categoryCount ?></p>
                  <p class="mt-0.5 text-[10.5px] leading-none text-[#74716c]"><?= $categoryCount === 1 ? 'Category' : 'Categories' ?></p>
                </div>
              </div>
              <div class="inline-flex items-center gap-2 rounded-2xl border border-[#d9d6d0] bg-white/85 px-4 py-2.5 shadow-xs backdrop-blur-xs">
                <i data-lucide="award" class="size-4.5 text-[#1C5973]"></i>
                <div>
                  <p class="text-sm leading-none font-semibold text-[#171717]">E-3864</p>
                  <p class="mt-0.5 text-[10.5px] leading-none text-[#74716c]">Certified</p>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- Catalog Filter & Cards -->
        <section id="courses" aria-label="Course catalog" class="n3-frame mx-auto max-w-360">
          <!-- Search & Categories Control Bar -->
          <div class="rounded-2xl border border-[#d9d6d0] bg-white/85 p-4 shadow-xs backdrop-blur-xs sm:p-5">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
              <div id="course-categories" class="flex flex-wrap gap-2">
                <button
                  type="button"
                  data-category="All Courses"
                  class="course-cat-btn inline-flex min-h-[38px] cursor-pointer items-center rounded-full border px-3.5 py-1.5 text-xs font-medium transition-colors sm:text-sm <?= $initialCat === 'All Courses' ? 'border-[#1C5973] bg-[#1C5973] text-white' : 'border-[#d9d6d0] bg-white/80 text-[#171717] hover:border-[#1C5973]/50 hover:bg-white' ?>"
                >
                  All Courses
                </button>
                <?php foreach ($activeCategories as $cat):
                  $catSlug = (string)$cat['slug'];
                  $isCatActive = $initialCat === $catSlug;
                ?>
                  <button
                    type="button"
                    data-category="<?= e($catSlug) ?>"
                    class="course-cat-btn inline-flex min-h-[38px] cursor-pointer items-center rounded-full border px-3.5 py-1.5 text-xs font-medium transition-colors sm:text-sm <?= $isCatActive ? 'border-[#1C5973] bg-[#1C5973] text-white' : 'border-[#d9d6d0] bg-white/80 text-[#171717] hover:border-[#1C5973]/50 hover:bg-white' ?>"
                  >
                    <?= e((string)$cat['name']) ?>
                  </button>
                <?php endforeach; ?>
              </div>

              <div class="flex flex-wrap items-center gap-3 lg:shrink-0">
                <div class="relative w-full sm:w-72">
                  <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-[#74716c]"></i>
                  <input
                    id="course-search"
                    type="search"
                    placeholder="Search courses..."
                    aria-label="Search CSE courses"
                    class="h-10 w-full rounded-full border border-[#d9d6d0] bg-[#f8f7f3]/80 pr-4 pl-10 text-sm text-[#171717] placeholder:text-[#74716c] focus:border-[#1C5973] focus:bg-white focus:outline-none"
                  />
                </div>
                <span id="course-count-label" class="shrink-0 rounded-full border border-[#d9d6d0] bg-[#f8f7f3]/80 px-3 py-1 text-xs font-medium text-[#74716c]">
                  <?= $courseCount ?> <?= $courseCount === 1 ? 'course' : 'courses' ?>
                </span>
              </div>
            </div>
          </div>

          <div id="courses-empty" class="mt-8 <?= $courseCount > 0 ? 'hidden' : '' ?> rounded-2xl border border-[#d9d6d0] bg-white p-10 text-center">
            <p id="courses-empty-msg" class="text-sm font-medium text-[#171717]">
              <?= $courseCount === 0 ? 'No published courses are currently available.' : 'No courses matched your search.' ?>
            </p>
            <button type="button" id="courses-reset" class="mt-3 <?= $courseCount === 0 ? 'hidden' : '' ?> cursor-pointer rounded-full bg-[#1C5973] px-4 py-2 text-xs font-medium text-white">
              Reset Filters
            </button>
          </div>

          <!-- Centered Full Catalog Grid -->
          <div
            id="courses-grid"
            data-show-all="true"
            data-initial-category="<?= e($initialCat) ?>"
            class="mt-8 <?= $courseCount === 0 ? 'hidden' : 'flex flex-wrap justify-center gap-3 sm:gap-6' ?>"
          >
            <?php foreach ($courseViewItems as $item): ?>
              <?php renderCourseCard($item); ?>
            <?php endforeach; ?>
          </div>
        </section>

        <!-- Bottom Guidance CTA Strip -->
        <section class="n3-frame mx-auto mt-14 max-w-360">
          <div class="flex flex-col items-start justify-between gap-5 rounded-3xl border border-[#d9d6d0] bg-white/90 p-6 shadow-xs backdrop-blur-xs sm:flex-row sm:items-center sm:p-8">
            <div class="max-w-xl">
              <p class="inline-flex items-center gap-1.5 text-[11px] font-semibold tracking-[0.14em] text-[#ff7a2f] uppercase">
                <i data-lucide="sparkles" class="size-3.5"></i>
                Ready to Start?
              </p>
              <h2 class="mt-1.5 text-xl font-medium tracking-[-0.02em] text-[#171717] sm:text-2xl">
                Enroll today or verify an existing ACESD credential
              </h2>
              <p class="mt-1.5 text-sm leading-relaxed text-[#74716c]">
                Register online in minutes to join upcoming batches, or check any issued diploma/certificate in the public verification registry.
              </p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
              <a
                href="<?= e(appUrl('verify-certificate.php')) ?>"
                class="inline-flex h-11 items-center gap-2 rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-5 text-sm font-semibold text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]"
              >
                <i data-lucide="shield-check" class="size-4 text-[#1C5973]"></i>
                Verify Certificate
              </a>
              <a
                href="<?= e(appUrl('enroll.php')) ?>"
                class="n3-flip inline-flex h-11 items-center rounded-full bg-[#ff7a2f] px-6 text-sm font-semibold text-white shadow-[0_6px_16px_-6px_rgba(255,122,47,0.55)] transition-colors hover:bg-[#e86920]"
              >
                <span class="n3-flip-box">
                  <span class="n3-flip-face gap-1.5">Register Student <i data-lucide="arrow-right" class="size-4"></i></span>
                  <span aria-hidden="true" class="n3-flip-face n3-flip-back gap-1.5">Register Student <i data-lucide="arrow-right" class="size-4"></i></span>
                </span>
              </a>
            </div>
          </div>
        </section>
      </main>

      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>
  </body>
</html>
