<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';

$activePublicPage = 'home';
$publicShell      = getPublicShellState();

$siteName         = $publicShell['siteName'];
$logoAssetUrl     = $publicShell['logoAssetUrl'];
$certAssetUrl     = $publicShell['certAssetUrl'];
$heroRow          = function_exists('getHeroSection') ? getHeroSection() : [];
$heroBadge        = trim((string)($heroRow['heading'] ?? ''));
$heroTitle        = trim((string)($heroRow['subheading'] ?? ''));
$heroDesc         = trim((string)($heroRow['description'] ?? ''));
$activeCourses    = function_exists('getAllActiveCourses') ? getAllActiveCourses() : [];
$activeCategories = function_exists('getCourseCategories') ? getCourseCategories(true) : [];
$courseCount      = count($activeCourses);
$compInfo         = (array)($publicShell['company'] ?? []);
$contactEmail     = trim((string)($compInfo['email'] ?? ''));
$contactMobile    = trim((string)($compInfo['mobile'] ?? ''));
$contactAddress   = trim((string)($compInfo['address'] ?? ''));
$contactSites     = is_array($compInfo['websites'] ?? null) ? $compInfo['websites'] : [];
$activeCentres    = [];
try {
    if (function_exists('getActiveCentres')) {
        $activeCentres = array_slice(getActiveCentres(), 0, 3);
    }
} catch (Throwable $e) {
    $activeCentres = [];
}

$heroStats = [
    'published_courses'  => $courseCount,
    'valid_certificates' => 0,
];
try {
    $heroPdo = getPdo();
    $heroStats['valid_certificates'] = (int)$heroPdo->query("SELECT COUNT(*) FROM `certificates` WHERE `status` = 'valid'")->fetchColumn();
} catch (Throwable $e) {
    // Keep zero fallback safely
}

$courseViewItems = [];
foreach ($activeCourses as $course) {
    $cid     = (int)$course['id'];
    $pricing = resolveCoursePricing($course);
    $thumb   = !empty($course['thumbnail_path'])
        ? resolveUploadUrl('courses_thumbnails', (string)$course['thumbnail_path'])
        : '';

    $rawIncludes = is_array($course['includes'] ?? null) ? array_values($course['includes']) : [];
    $bullets     = array_slice($rawIncludes, 0, 2);
    if (empty($bullets) && !empty($course['short_description'])) {
        $lines = preg_split('/\r\n|\r|\n/', trim((string)$course['short_description'])) ?: [];
        $bullets = array_slice(array_values(array_filter(array_map('trim', $lines), static fn($l) => $l !== '')), 0, 2);
    }

    $modules = [];
    if (function_exists('getCourseOutlineTree')) {
        foreach (getCourseOutlineTree($cid, true) as $mod) {
            if (!empty($mod['title'])) {
                $modules[] = (string)$mod['title'];
            }
        }
    }

    $searchParts = [
        (string)($course['title'] ?? ''),
        (string)($course['course_code'] ?? ''),
        (string)($course['short_description'] ?? ''),
        (string)($course['full_syllabus'] ?? ''),
        (string)($course['duration'] ?? ''),
        (string)($course['eligibility'] ?? ''),
        implode(' ', $rawIncludes),
        implode(' ', $modules),
    ];

    $courseViewItems[] = [
        'id'            => $cid,
        'course_code'   => (string)($course['course_code'] ?? ''),
        'title'         => (string)($course['title'] ?? ''),
        'category_slug' => (string)($course['category_slug'] ?? ''),
        'category_name' => (string)($course['category_name'] ?? ''),
        'duration'      => (string)($course['duration'] ?? ''),
        'eligibility'  => (string)($course['eligibility'] ?? ''),
        'start_date'   => !empty($course['start_date']) ? date('d M Y', strtotime((string)$course['start_date'])) : '',
        'enrolled'     => (int)($course['enrolled_students_count'] ?? 0),
        'thumb_url'    => $thumb,
        'bullets'      => $bullets,
        'pricing'      => $pricing,
        'search_blob'  => strtolower(trim(implode(' ', $searchParts))),
    ];
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" type="image/jpeg" href="<?= e($logoAssetUrl) ?>" />
    <title><?= e($siteName) ?> — CSE Online Tuition &amp; Accredited Certification</title>
    <meta name="description" content="Online Computer Science tuition batches, practical labs, full syllabuses, and verifiable certification from ACESD (Reg. No. E-3864)." />
    <link rel="canonical" href="<?= e(appFullUrl('')) ?>" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  </head>
  <body class="min-h-screen bg-[#f8f7f3] text-[#171717]">
<div class="n3-root relative isolate w-full overflow-x-clip bg-[#f8f7f3] antialiased text-[#171717]" style="--n3-float: 10; --n3-float-seconds: 6.5s;">
  <div aria-hidden="true" class="n3-hero-glow pointer-events-none absolute inset-x-0 top-0 -z-20 h-[100dvh] min-h-[720px]"></div>
  <!-- Floor Spotlight Grid (Whole Index Page) -->
  <div id="hero-floor" aria-hidden="true" data-spot="off" class="n3-floor-wrap pointer-events-none absolute inset-0 -z-10 overflow-hidden">
    <svg class="n3-floor absolute inset-0" width="100%" height="100%">
      <defs>
        <pattern id="n3-floor-cell" width="84" height="48" patternUnits="userSpaceOnUse">
          <path d="M0 24L42 0L84 24M0 24L42 48L84 24" fill="none" stroke="#D3CFC6" stroke-width="0.8" />
        </pattern>
      </defs>
      <rect width="100%" height="100%" fill="url(#n3-floor-cell)" />
    </svg>
    <div id="hero-floor-spot" style="width: 340px; height: 340px;" class="n3-floor-spot">
      <div id="hero-floor-lit" class="n3-floor-lit">
        <svg class="block size-full" width="424" height="388">
          <defs>
            <pattern id="n3-floor-cell-lit" width="84" height="48" patternUnits="userSpaceOnUse">
              <path d="M0 24L42 0L84 24M0 24L42 48L84 24" fill="none" stroke="#FF7A2F" stroke-width="1" />
            </pattern>
          </defs>
          <rect width="100%" height="100%" fill="url(#n3-floor-cell-lit)" />
        </svg>
      </div>
    </div>
  </div>
<?php require INCLUDES_PATH . '/public_header.php'; ?>

  <section id="top" aria-labelledby="n3-title" class="n3-hero relative isolate overflow-x-clip">

    <div class="n3-frame mx-auto grid max-w-360 items-center gap-5 pt-3 pb-8 lg:min-h-[inherit] lg:grid-cols-[minmax(0,0.92fr)_minmax(0,1.08fr)] lg:gap-10 lg:py-4 xl:gap-16 xl:py-5">
      <!-- Hero Copy + Fast-Track Verification (Left) -->
      <div class="flex flex-col justify-center">
        <p class="n3-rise flex items-center gap-2.5 text-[11.5px] font-medium tracking-[0.18em] text-[#74716c] uppercase" style="animation-delay: 0.1s;">
          <span aria-hidden="true" class="n3-dot size-2 rounded-full bg-[#1C5973]"></span>
          <?= e($heroBadge !== '' ? $heroBadge : 'Reg. No. E-3864 · MCA Govt. of India') ?>
        </p>

        <?php if ($heroTitle !== ''):
          $heroWords = preg_split('/\s+/', $heroTitle) ?: [];
          $heroLast  = count($heroWords) > 1 ? array_pop($heroWords) : '';
          $heroLead  = implode(' ', $heroWords);
        ?>
        <h1 id="n3-title" class="n3-rise n3-h1 mt-3.5 font-normal text-[#171717]" style="animation-delay: 0.18s;">
          <?= e($heroLead) ?><?php if ($heroLast !== ''): ?> <span class="text-[#ff7a2f]"><?= e($heroLast) ?></span><?php endif; ?>
        </h1>
        <?php else: ?>
        <h1 id="n3-title" class="n3-rise n3-h1 mt-3.5 font-normal text-[#171717]" style="animation-delay: 0.18s;">
          <span class="block">Master CSE skills,</span>
          <span class="block">crack exams &amp; earn</span>
          <span class="block">accredited <span class="text-[#ff7a2f]">Certificates.</span></span>
        </h1>
        <?php endif; ?>

        <?php if ($heroDesc !== ''): ?>
        <p class="n3-rise mt-3.5 max-w-[32rem] text-[15px] leading-[1.55] text-[#74716c] lg:text-[16.5px]" style="animation-delay: 0.3s;">
          <?= e($heroDesc) ?>
        </p>
        <?php endif; ?>

        <!-- Fast-Track Credential Verification -->
        <aside aria-labelledby="hero-verify-heading" class="n3-rise mt-5 max-w-[33rem]" style="animation-delay: 0.48s;">
          <div class="rounded-2xl border border-[#d9d6d0] bg-white/90 p-3.5 shadow-[0_12px_28px_-18px_rgba(23,23,23,0.18)] backdrop-blur-xs transition-all duration-300 hover:border-[#ff7a2f]/45">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <h2 id="hero-verify-heading" class="inline-flex items-center gap-1.5 text-[11px] font-semibold tracking-[0.07em] text-[#171717] uppercase">
                <i data-lucide="shield-check" class="size-3.5 text-[#1C5973]"></i>
                Fast-Track Credential Verification
              </h2>
              <a href="<?= e(appUrl('verify-certificate.php')) ?>" class="text-[11px] font-semibold text-[#1C5973] transition-colors hover:text-[#ff7a2f]">
                Full Verifier &rarr;
              </a>
            </div>

            <form id="hero-verify-form" method="GET" action="<?= e(appUrl('verify-certificate.php')) ?>" novalidate class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-center">
              <label for="hero-verify-input" class="sr-only">Certificate ID, Student ID, Enrollment No., or Registration No.</label>
              <div class="relative flex-1">
                <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 size-3.5 -translate-y-1/2 text-[#74716c]"></i>
                <input
                  id="hero-verify-input"
                  name="query"
                  type="text"
                  placeholder="Certificate ID, Student ID or Enrollment No."
                  autocomplete="off"
                  required
                  class="h-9.5 w-full rounded-full border border-[#d9d6d0] bg-[#f8f7f3]/80 pr-3.5 pl-9 text-xs text-[#171717] placeholder:text-[#74716c]/80 transition-colors focus:border-[#1C5973] focus:bg-white focus:outline-none"
                />
              </div>
              <button
                type="submit"
                id="hero-verify-submit"
                class="n3-flip inline-flex h-9.5 shrink-0 cursor-pointer items-center justify-center rounded-full bg-[#1C5973] px-4.5 text-xs font-semibold text-white shadow-xs transition-colors hover:bg-[#144257] disabled:cursor-not-allowed disabled:opacity-60"
              >
                <span class="n3-flip-box">
                  <span class="n3-flip-face gap-1.5"><span id="hero-verify-submit-label">Verify Credential</span> <i data-lucide="arrow-right" class="size-3.5"></i></span>
                  <span aria-hidden="true" class="n3-flip-face n3-flip-back gap-1.5">Verify Credential <i data-lucide="arrow-right" class="size-3.5"></i></span>
                </span>
              </button>
            </form>

            <!-- Inline Verification Output -->
            <div id="hero-verify-result" aria-live="polite" class="mt-2 hidden"></div>
          </div>
        </aside>

        <dl class="n3-rise mt-5 grid grid-cols-3 sm:flex sm:items-stretch lg:mt-6" style="animation-delay: 0.58s;">
          <div class="flex flex-col items-start gap-1.5 pr-3 sm:flex-row sm:items-center sm:gap-2.5 sm:pr-6">
            <i data-lucide="users" class="size-6 shrink-0 text-[#1C5973] sm:size-7"></i>
            <div>
              <dd class="text-[13.5px] leading-4 font-semibold text-[#171717] sm:whitespace-nowrap"><?= (int)$heroStats['published_courses'] ?></dd>
              <dt class="text-[12px] leading-4 text-[#74716c] sm:whitespace-nowrap">Published <?= (int)$heroStats['published_courses'] === 1 ? 'Course' : 'Courses' ?></dt>
            </div>
          </div>
          <div class="flex flex-col items-start gap-1.5 border-l border-[#d9d6d0] pr-3 pl-4 sm:flex-row sm:items-center sm:gap-2.5 sm:pr-6 sm:pl-6">
            <i data-lucide="star" class="size-6 shrink-0 text-[#1C5973] sm:size-7"></i>
            <div>
              <dd class="text-[13.5px] leading-4 font-semibold text-[#171717] sm:whitespace-nowrap"><?= number_format((int)$heroStats['valid_certificates']) ?></dd>
              <dt class="text-[12px] leading-4 text-[#74716c] sm:whitespace-nowrap">Verified <?= (int)$heroStats['valid_certificates'] === 1 ? 'Certificate' : 'Certificates' ?></dt>
            </div>
          </div>
          <div class="flex flex-col items-start gap-1.5 border-l border-[#d9d6d0] pr-3 pl-4 sm:flex-row sm:items-center sm:gap-2.5 sm:pr-6 sm:pl-6">
            <i data-lucide="shield-check" class="size-6 shrink-0 text-[#1C5973] sm:size-7"></i>
            <div>
              <dd class="text-[13.5px] leading-4 font-semibold text-[#171717] sm:whitespace-nowrap">Reg. E-3864</dd>
              <dt class="text-[12px] leading-4 text-[#74716c] sm:whitespace-nowrap">ACESD Certified</dt>
            </div>
          </div>
        </dl>
      </div>

      <!-- Interactive Isometric Core Visual (Right, Vertically Centered Only Model) -->
      <div class="min-w-0 lg:flex lg:items-center lg:justify-center">
        <div
          id="core-visual"
          data-open="false"
          class="n3-enter @container relative mx-auto my-0 aspect-square w-full max-w-[440px] sm:max-w-[500px] lg:max-w-[min(560px,calc(100dvh-var(--n3-nav-space)-2.5rem))]"
        >
          <div class="absolute inset-0">
            <div aria-hidden="true" class="n3-halo pointer-events-none absolute inset-[6%]"></div>

            <!-- Orbits -->
            <svg viewBox="0 0 1000 1000" aria-hidden="true" class="n3-core-svg pointer-events-none absolute inset-0 size-full overflow-visible">
              <g fill="none" stroke="#CCC8BE" stroke-width="1.15">
                <ellipse cx="500" cy="500" rx="400" ry="228" opacity="0.85" />
                <ellipse cx="500" cy="500" rx="530" ry="302.1" opacity="0.7" />
              </g>
            </svg>

            <!-- Core Shadow -->
            <svg viewBox="0 0 1000 1000" aria-hidden="true" class="pointer-events-none absolute inset-0 size-full overflow-visible">
              <defs>
                <filter id="n3-blur-lg" x="-30%" y="-30%" width="160%" height="160%"><feGaussianBlur stdDeviation="16" /></filter>
                <filter id="n3-blur-md" x="-30%" y="-30%" width="160%" height="160%"><feGaussianBlur stdDeviation="5.5" /></filter>
              </defs>
              <path d="M546.76 694.00L541.23 696.85L535.19 699.33L528.69 701.40L521.84 703.04L514.72 704.23L507.40 704.94L500.00 705.18L492.60 704.94L485.28 704.23L478.16 703.04L471.31 701.40L464.81 699.33L458.77 696.85L453.24 694.00L231.54 566.00L226.60 562.81L222.31 559.31L218.72 555.57L215.88 551.61L213.83 547.50L212.59 543.28L212.17 539.00L212.59 534.72L213.83 530.50L215.88 526.39L218.72 522.43L222.31 518.69L226.60 515.19L231.54 512.00L453.24 384.00L458.77 381.15L464.81 378.67L471.31 376.60L478.16 374.96L485.28 373.77L492.60 373.06L500.00 372.82L507.40 373.06L514.72 373.77L521.84 374.96L528.69 376.60L535.19 378.67L541.23 381.15L546.76 384.00L768.46 512.00L773.40 515.19L777.69 518.69L781.28 522.43L784.12 526.39L786.17 530.50L787.41 534.72L787.83 539.00L787.41 543.28L786.17 547.50L784.12 551.61L781.28 555.57L777.69 559.31L773.40 562.81L768.46 566.00Z" fill="#8A8377" opacity="0.2" filter="url(#n3-blur-lg)" />
              <path d="M529.44 684.00L525.96 685.80L522.15 687.36L518.07 688.66L513.75 689.69L509.27 690.44L504.66 690.89L500.00 691.04L495.34 690.89L490.73 690.44L486.25 689.69L481.93 688.66L477.85 687.36L474.04 685.80L470.56 684.00L248.86 556.00L245.75 553.99L243.05 551.79L240.79 549.43L239.00 546.94L237.71 544.35L236.93 541.69L236.66 539.00L236.93 536.31L237.71 533.65L239.00 531.06L240.79 528.57L243.05 526.21L245.75 524.01L248.86 522.00L470.56 394.00L474.04 392.20L477.85 390.64L481.93 389.34L486.25 388.31L490.73 387.56L495.34 387.11L500.00 386.96L504.66 387.11L509.27 387.56L513.75 388.31L518.07 389.34L522.15 390.64L525.96 392.20L529.44 394.00L751.14 522.00L754.25 524.01L756.95 526.21L759.21 528.57L761.00 531.06L762.29 533.65L763.07 536.31L763.34 539.00L763.07 541.69L762.29 544.35L761.00 546.94L759.21 549.43L756.95 551.79L754.25 553.99L751.14 556.00Z" fill="#5D574D" opacity="0.22" filter="url(#n3-blur-md)" />
            </svg>

            <div id="core-tilted" class="pointer-events-none absolute inset-0">
              <div id="core-tilt-inner" class="absolute inset-0 transition-transform duration-300 ease-out">
                <div class="n3-float absolute inset-0">
                  <!-- Resting Core -->
                  <svg id="core-rest-svg" viewBox="0 0 1000 1000" role="img" aria-label="ACESD interactive CSE learning stack" class="n3-core-svg absolute inset-0 size-full overflow-visible transition-opacity duration-300">
                    <defs>
                      <linearGradient id="n3-side" x1="0" y1="0" x2="1" y2="0">
                        <stop offset="0" stop-color="#EFECE4" /><stop offset="0.46" stop-color="#E3DFD6" /><stop offset="0.5" stop-color="#CCC6BA" /><stop offset="1" stop-color="#DCD7CD" />
                      </linearGradient>
                      <linearGradient id="n3-side-shade" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0.45" stop-color="#7C7566" stop-opacity="0" /><stop offset="1" stop-color="#7C7566" stop-opacity="0.22" />
                      </linearGradient>
                      <linearGradient id="n3-bevel" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stop-color="#FFFFFF" /><stop offset="1" stop-color="#DDD8CE" />
                      </linearGradient>
                      <linearGradient id="n3-top" x1="0.1" y1="0" x2="0.9" y2="1">
                        <stop offset="0" stop-color="#FFFFFF" /><stop offset="1" stop-color="#F0ECE4" />
                      </linearGradient>
                      <linearGradient id="n3-inlay" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stop-color="#ECE7DF" /><stop offset="1" stop-color="#FFFFFF" />
                      </linearGradient>
                      <linearGradient id="n3-seam" x1="0" y1="0" x2="1" y2="0">
                        <stop offset="0" stop-color="#FFC59F" /><stop offset="0.5" stop-color="#FF7A2F" /><stop offset="1" stop-color="#FFA470" />
                      </linearGradient>
                      <linearGradient id="n3-slot" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stop-color="#544F47" /><stop offset="1" stop-color="#878177" />
                      </linearGradient>
                      <linearGradient id="n3-logo-top" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stop-color="#FFB07C" /><stop offset="0.55" stop-color="#FF8442" /><stop offset="1" stop-color="#FF6E24" />
                      </linearGradient>
                      <clipPath id="n3-mark-clip"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#000" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#000" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#000" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#000" /></clipPath>
                      <radialGradient id="n3-hole" cx="0.5" cy="0.4" r="0.7">
                        <stop offset="0" stop-color="#CFCAC0" /><stop offset="1" stop-color="#F3F1EB" />
                      </radialGradient>
                      <filter id="n3-blur-sm" x="-40%" y="-40%" width="180%" height="180%"><feGaussianBlur stdDeviation="1.6" /></filter>
                      <filter id="n3-blur-glow" x="-40%" y="-40%" width="180%" height="180%"><feGaussianBlur stdDeviation="4.5" /></filter>
                      <filter id="n3-blur-spill" x="-40%" y="-40%" width="180%" height="180%"><feGaussianBlur stdDeviation="8" /></filter>
                    </defs>

                    <path d="M229.32 475.00L229.62 471.83L230.54 468.71L232.06 465.66L234.17 462.73L236.82 459.95L240.00 457.37L243.66 455.00L465.36 327.00L469.46 324.89L473.94 323.05L478.74 321.52L483.82 320.30L489.10 319.42L494.52 318.89L500.00 318.72L505.48 318.89L510.90 319.42L516.18 320.30L521.26 321.52L526.06 323.05L530.54 324.89L534.64 327.00L756.34 455.00L760.00 457.37L763.18 459.95L765.83 462.73L767.94 465.66L769.46 468.71L770.38 471.83L770.68 475.00L770.68 509.00L770.38 512.17L769.46 515.29L767.94 518.34L765.83 521.27L763.18 524.05L760.00 526.63L756.34 529.00L534.64 657.00L530.54 659.11L526.06 660.95L521.26 662.48L516.18 663.70L510.90 664.58L505.48 665.11L500.00 665.28L494.52 665.11L489.10 664.58L483.82 663.70L478.74 662.48L473.94 660.95L469.46 659.11L465.36 657.00L243.66 529.00L240.00 526.63L236.82 524.05L234.17 521.27L232.06 518.34L230.54 515.29L229.62 512.17L229.32 509.00Z" fill="url(#n3-side)" />
                    <path d="M229.32 475.00L229.62 471.83L230.54 468.71L232.06 465.66L234.17 462.73L236.82 459.95L240.00 457.37L243.66 455.00L465.36 327.00L469.46 324.89L473.94 323.05L478.74 321.52L483.82 320.30L489.10 319.42L494.52 318.89L500.00 318.72L505.48 318.89L510.90 319.42L516.18 320.30L521.26 321.52L526.06 323.05L530.54 324.89L534.64 327.00L756.34 455.00L760.00 457.37L763.18 459.95L765.83 462.73L767.94 465.66L769.46 468.71L770.38 471.83L770.68 475.00L770.68 509.00L770.38 512.17L769.46 515.29L767.94 518.34L765.83 521.27L763.18 524.05L760.00 526.63L756.34 529.00L534.64 657.00L530.54 659.11L526.06 660.95L521.26 662.48L516.18 663.70L510.90 664.58L505.48 665.11L500.00 665.28L494.52 665.11L489.10 664.58L483.82 663.70L478.74 662.48L473.94 660.95L469.46 659.11L465.36 657.00L243.66 529.00L240.00 526.63L236.82 524.05L234.17 521.27L232.06 518.34L230.54 515.29L229.62 512.17L229.32 509.00Z" fill="url(#n3-side-shade)" />
                    <path d="M229.32 475.00L229.62 471.83L230.54 468.71L232.06 465.66L234.17 462.73L236.82 459.95L240.00 457.37L243.66 455.00L465.36 327.00L469.46 324.89L473.94 323.05L478.74 321.52L483.82 320.30L489.10 319.42L494.52 318.89L500.00 318.72L505.48 318.89L510.90 319.42L516.18 320.30L521.26 321.52L526.06 323.05L530.54 324.89L534.64 327.00L756.34 455.00L760.00 457.37L763.18 459.95L765.83 462.73L767.94 465.66L769.46 468.71L770.38 471.83L770.68 475.00L770.68 509.00L770.38 512.17L769.46 515.29L767.94 518.34L765.83 521.27L763.18 524.05L760.00 526.63L756.34 529.00L534.64 657.00L530.54 659.11L526.06 660.95L521.26 662.48L516.18 663.70L510.90 664.58L505.48 665.11L500.00 665.28L494.52 665.11L489.10 664.58L483.82 663.70L478.74 662.48L473.94 660.95L469.46 659.11L465.36 657.00L243.66 529.00L240.00 526.63L236.82 524.05L234.17 521.27L232.06 518.34L230.54 515.29L229.62 512.17L229.32 509.00Z" fill="none" stroke="#B9B3A5" stroke-width="1.25" opacity="0.95" />
                    <path d="M534.64 623.00L530.54 625.11L526.06 626.95L521.26 628.48L516.18 629.70L510.90 630.58L505.48 631.11L500.00 631.28L494.52 631.11L489.10 630.58L483.82 629.70L478.74 628.48L473.94 626.95L469.46 625.11L465.36 623.00L243.66 495.00L240.00 492.63L236.82 490.05L234.17 487.27L232.06 484.34L230.54 481.29L229.62 478.17L229.32 475.00L229.62 471.83L230.54 468.71L232.06 465.66L234.17 462.73L236.82 459.95L240.00 457.37L243.66 455.00L465.36 327.00L469.46 324.89L473.94 323.05L478.74 321.52L483.82 320.30L489.10 319.42L494.52 318.89L500.00 318.72L505.48 318.89L510.90 319.42L516.18 320.30L521.26 321.52L526.06 323.05L530.54 324.89L534.64 327.00L756.34 455.00L760.00 457.37L763.18 459.95L765.83 462.73L767.94 465.66L769.46 468.71L770.38 471.83L770.68 475.00L770.38 478.17L769.46 481.29L767.94 484.34L765.83 487.27L763.18 490.05L760.00 492.63L756.34 495.00Z" fill="url(#n3-bevel)" stroke="#C9C3B6" stroke-width="1.2" />
                    <path d="M530.74 620.75L527.11 622.63L523.13 624.25L518.86 625.62L514.36 626.69L509.67 627.47L504.87 627.94L500.00 628.10L495.13 627.94L490.33 627.47L485.64 626.69L481.14 625.62L476.87 624.25L472.89 622.63L469.26 620.75L247.56 492.75L244.31 490.65L241.49 488.36L239.13 485.89L237.27 483.29L235.92 480.59L235.10 477.81L234.83 475.00L235.10 472.19L235.92 469.41L237.27 466.71L239.13 464.11L241.49 461.64L244.31 459.35L247.56 457.25L469.26 329.25L472.89 327.37L476.87 325.75L481.14 324.38L485.64 323.31L490.33 322.53L495.13 322.06L500.00 321.90L504.87 322.06L509.67 322.53L514.36 323.31L518.86 324.38L523.13 325.75L527.11 327.37L530.74 329.25L752.44 457.25L755.69 459.35L758.51 461.64L760.87 464.11L762.73 466.71L764.08 469.41L764.90 472.19L765.17 475.00L764.90 477.81L764.08 480.59L762.73 483.29L760.87 485.89L758.51 488.36L755.69 490.65L752.44 492.75Z" fill="url(#n3-top)" stroke="#fff" stroke-width="1.35" />
                    <path d="M525.98 618.00L522.91 619.59L519.55 620.96L515.94 622.11L512.13 623.02L508.18 623.68L504.11 624.08L500.00 624.21L495.89 624.08L491.82 623.68L487.87 623.02L484.06 622.11L480.45 620.96L477.09 619.59L474.02 618.00L252.32 490.00L249.58 488.23L247.19 486.29L245.20 484.20L243.62 482.01L242.48 479.72L241.79 477.38L241.56 475.00L241.79 472.62L242.48 470.28L243.62 467.99L245.20 465.80L247.19 463.71L249.58 461.77L252.32 460.00L474.02 332.00L477.09 330.41L480.45 329.04L484.06 327.89L487.87 326.98L491.82 326.32L495.89 325.92L500.00 325.79L504.11 325.92L508.18 326.32L512.13 326.98L515.94 327.89L519.55 329.04L522.91 330.41L525.98 332.00L747.68 460.00L750.42 461.77L752.81 463.71L754.80 465.80L756.38 467.99L757.52 470.28L758.21 472.62L758.44 475.00L758.21 477.38L757.52 479.72L756.38 482.01L754.80 484.20L752.81 486.29L750.42 488.23L747.68 490.00Z" fill="none" stroke="#C6C0B4" stroke-width="1.35" />

                    <g class="n3-seam-pulse">
                      <path d="M527.71 606.00L524.43 607.69L520.85 609.16L517.00 610.39L512.94 611.36L508.72 612.06L504.39 612.49L500.00 612.63L495.61 612.49L491.28 612.06L487.06 611.36L483.00 610.39L479.15 609.16L475.57 607.69L472.29 606.00L273.11 491.00L270.18 489.11L267.64 487.04L265.51 484.82L263.83 482.47L262.61 480.04L261.88 477.53L261.63 475.00L261.88 472.47L262.61 469.96L263.83 467.53L265.51 465.18L267.64 462.96L270.18 460.89L273.11 459.00L472.29 344.00L475.57 342.31L479.15 340.84L483.00 339.61L487.06 338.64L491.28 337.94L495.61 337.51L500.00 337.37L504.39 337.51L508.72 337.94L512.94 338.64L517.00 339.61L520.85 340.84L524.43 342.31L527.71 344.00L726.89 459.00L729.82 460.89L732.36 462.96L734.49 465.18L736.17 467.53L737.39 469.96L738.12 472.47L738.37 475.00L738.12 477.53L737.39 480.04L736.17 482.47L734.49 484.82L732.36 487.04L729.82 489.11L726.89 491.00Z" fill="#FF7A2F" opacity="0.14" filter="url(#n3-blur-spill)" />
                      <path d="M259.18 465.00L259.44 462.31L260.22 459.65L261.52 457.06L263.30 454.57L265.56 452.21L268.26 450.01L271.38 448.00L470.56 333.00L474.04 331.20L477.85 329.64L481.93 328.34L486.25 327.31L490.73 326.56L495.34 326.11L500.00 325.96L504.66 326.11L509.27 326.56L513.75 327.31L518.07 328.34L522.15 329.64L525.96 331.20L529.44 333.00L728.62 448.00L731.74 450.01L734.44 452.21L736.70 454.57L738.48 457.06L739.78 459.65L740.56 462.31L740.82 465.00L740.82 475.00L740.56 477.69L739.78 480.35L738.48 482.94L736.70 485.43L734.44 487.79L731.74 489.99L728.62 492.00L529.44 607.00L525.96 608.80L522.15 610.36L518.07 611.66L513.75 612.69L509.27 613.44L504.66 613.89L500.00 614.04L495.34 613.89L490.73 613.44L486.25 612.69L481.93 611.66L477.85 610.36L474.04 608.80L470.56 607.00L271.38 492.00L268.26 489.99L265.56 487.79L263.30 485.43L261.52 482.94L260.22 480.35L259.44 477.69L259.18 475.00Z" fill="#FF7A2F" opacity="0.42" filter="url(#n3-blur-glow)" />
                    </g>
                    <path d="M259.18 465.00L259.44 462.31L260.22 459.65L261.52 457.06L263.30 454.57L265.56 452.21L268.26 450.01L271.38 448.00L470.56 333.00L474.04 331.20L477.85 329.64L481.93 328.34L486.25 327.31L490.73 326.56L495.34 326.11L500.00 325.96L504.66 326.11L509.27 326.56L513.75 327.31L518.07 328.34L522.15 329.64L525.96 331.20L529.44 333.00L728.62 448.00L731.74 450.01L734.44 452.21L736.70 454.57L738.48 457.06L739.78 459.65L740.56 462.31L740.82 465.00L740.82 475.00L740.56 477.69L739.78 480.35L738.48 482.94L736.70 485.43L734.44 487.79L731.74 489.99L728.62 492.00L529.44 607.00L525.96 608.80L522.15 610.36L518.07 611.66L513.75 612.69L509.27 613.44L504.66 613.89L500.00 614.04L495.34 613.89L490.73 613.44L486.25 612.69L481.93 611.66L477.85 610.36L474.04 608.80L470.56 607.00L271.38 492.00L268.26 489.99L265.56 487.79L263.30 485.43L261.52 482.94L260.22 480.35L259.44 477.69L259.18 475.00Z" fill="url(#n3-seam)" />

                    <path d="M256.73 438.00L257.01 435.15L257.84 432.34L259.20 429.59L261.10 426.96L263.49 424.46L266.35 422.13L269.64 420.00L468.82 305.00L472.51 303.10L476.54 301.45L480.87 300.07L485.44 298.97L490.19 298.18L495.06 297.70L500.00 297.54L504.94 297.70L509.81 298.18L514.56 298.97L519.13 300.07L523.46 301.45L527.49 303.10L531.18 305.00L730.36 420.00L733.65 422.13L736.51 424.46L738.90 426.96L740.80 429.59L742.16 432.34L742.99 435.15L743.27 438.00L743.27 466.00L742.99 468.85L742.16 471.66L740.80 474.41L738.90 477.04L736.51 479.54L733.65 481.87L730.36 484.00L531.18 599.00L527.49 600.90L523.46 602.55L519.13 603.93L514.56 605.03L509.81 605.82L504.94 606.30L500.00 606.46L495.06 606.30L490.19 605.82L485.44 605.03L480.87 603.93L476.54 602.55L472.51 600.90L468.82 599.00L269.64 484.00L266.35 481.87L263.49 479.54L261.10 477.04L259.20 474.41L257.84 471.66L257.01 468.85L256.73 466.00Z" fill="url(#n3-side)" />
                    <path d="M256.73 438.00L257.01 435.15L257.84 432.34L259.20 429.59L261.10 426.96L263.49 424.46L266.35 422.13L269.64 420.00L468.82 305.00L472.51 303.10L476.54 301.45L480.87 300.07L485.44 298.97L490.19 298.18L495.06 297.70L500.00 297.54L504.94 297.70L509.81 298.18L514.56 298.97L519.13 300.07L523.46 301.45L527.49 303.10L531.18 305.00L730.36 420.00L733.65 422.13L736.51 424.46L738.90 426.96L740.80 429.59L742.16 432.34L742.99 435.15L743.27 438.00L743.27 466.00L742.99 468.85L742.16 471.66L740.80 474.41L738.90 477.04L736.51 479.54L733.65 481.87L730.36 484.00L531.18 599.00L527.49 600.90L523.46 602.55L519.13 603.93L514.56 605.03L509.81 605.82L504.94 606.30L500.00 606.46L495.06 606.30L490.19 605.82L485.44 605.03L480.87 603.93L476.54 602.55L472.51 600.90L468.82 599.00L269.64 484.00L266.35 481.87L263.49 479.54L261.10 477.04L259.20 474.41L257.84 471.66L257.01 468.85L256.73 466.00Z" fill="url(#n3-side-shade)" />
                    <path d="M256.73 438.00L257.01 435.15L257.84 432.34L259.20 429.59L261.10 426.96L263.49 424.46L266.35 422.13L269.64 420.00L468.82 305.00L472.51 303.10L476.54 301.45L480.87 300.07L485.44 298.97L490.19 298.18L495.06 297.70L500.00 297.54L504.94 297.70L509.81 298.18L514.56 298.97L519.13 300.07L523.46 301.45L527.49 303.10L531.18 305.00L730.36 420.00L733.65 422.13L736.51 424.46L738.90 426.96L740.80 429.59L742.16 432.34L742.99 435.15L743.27 438.00L743.27 466.00L742.99 468.85L742.16 471.66L740.80 474.41L738.90 477.04L736.51 479.54L733.65 481.87L730.36 484.00L531.18 599.00L527.49 600.90L523.46 602.55L519.13 603.93L514.56 605.03L509.81 605.82L504.94 606.30L500.00 606.46L495.06 606.30L490.19 605.82L485.44 605.03L480.87 603.93L476.54 602.55L472.51 600.90L468.82 599.00L269.64 484.00L266.35 481.87L263.49 479.54L261.10 477.04L259.20 474.41L257.84 471.66L257.01 468.85L256.73 466.00Z" fill="none" stroke="#B9B3A5" stroke-width="1.25" opacity="0.95" />
                    <path d="M531.18 571.00L527.49 572.90L523.46 574.55L519.13 575.93L514.56 577.03L509.81 577.82L504.94 578.30L500.00 578.46L495.06 578.30L490.19 577.82L485.44 577.03L480.87 575.93L476.54 574.55L472.51 572.90L468.82 571.00L269.64 456.00L266.35 453.87L263.49 451.54L261.10 449.04L259.20 446.41L257.84 443.66L257.01 440.85L256.73 438.00L257.01 435.15L257.84 432.34L259.20 429.59L261.10 426.96L263.49 424.46L266.35 422.13L269.64 420.00L468.82 305.00L472.51 303.10L476.54 301.45L480.87 300.07L485.44 298.97L490.19 298.18L495.06 297.70L500.00 297.54L504.94 297.70L509.81 298.18L514.56 298.97L519.13 300.07L523.46 301.45L527.49 303.10L531.18 305.00L730.36 420.00L733.65 422.13L736.51 424.46L738.90 426.96L740.80 429.59L742.16 432.34L742.99 435.15L743.27 438.00L742.99 440.85L742.16 443.66L740.80 446.41L738.90 449.04L736.51 451.54L733.65 453.87L730.36 456.00Z" fill="url(#n3-bevel)" stroke="#C9C3B6" stroke-width="1.2" />
                    <path d="M527.28 568.75L524.05 570.41L520.52 571.86L516.74 573.07L512.74 574.02L508.58 574.72L504.32 575.13L500.00 575.27L495.68 575.13L491.42 574.72L487.26 574.02L483.26 573.07L479.48 571.86L475.95 570.41L472.72 568.75L273.54 453.75L270.66 451.89L268.15 449.85L266.06 447.66L264.41 445.36L263.21 442.96L262.48 440.49L262.24 438.00L262.48 435.51L263.21 433.04L264.41 430.64L266.06 428.34L268.15 426.15L270.66 424.11L273.54 422.25L472.72 307.25L475.95 305.59L479.48 304.14L483.26 302.93L487.26 301.98L491.42 301.28L495.68 300.87L500.00 300.73L504.32 300.87L508.58 301.28L512.74 301.98L516.74 302.93L520.52 304.14L524.05 305.59L527.28 307.25L726.46 422.25L729.34 424.11L731.85 426.15L733.94 428.34L735.59 430.64L736.79 433.04L737.52 435.51L737.76 438.00L737.52 440.49L736.79 442.96L735.59 445.36L733.94 447.66L731.85 449.85L729.34 451.89L726.46 453.75Z" fill="url(#n3-top)" stroke="#fff" stroke-width="1.35" />
                    <path d="M521.65 565.50L519.09 566.82L516.29 567.97L513.28 568.93L510.11 569.69L506.81 570.23L503.43 570.57L500.00 570.68L496.57 570.57L493.19 570.23L489.89 569.69L486.72 568.93L483.71 567.97L480.91 566.82L478.35 565.50L279.17 450.50L276.88 449.02L274.90 447.41L273.23 445.67L271.92 443.84L270.97 441.93L270.39 439.98L270.20 438.00L270.39 436.02L270.97 434.07L271.92 432.16L273.23 430.33L274.90 428.59L276.88 426.98L279.17 425.50L478.35 310.50L480.91 309.18L483.71 308.03L486.72 307.07L489.89 306.31L493.19 305.77L496.57 305.43L500.00 305.32L503.43 305.43L506.81 305.77L510.11 306.31L513.28 307.07L516.29 308.03L519.09 309.18L521.65 310.50L720.83 425.50L723.12 426.98L725.10 428.59L726.77 430.33L728.08 432.16L729.03 434.07L729.61 436.02L729.80 438.00L729.61 439.98L729.03 441.93L728.08 443.84L726.77 445.67L725.10 447.41L723.12 449.02L720.83 450.50Z" fill="none" stroke="#C6C0B4" stroke-width="1.35" />

                    <g transform="translate(400.62 543.38) matrix(0.866 0.5 0 1 0 0)"><rect x="-17" y="-3.75" width="34" height="7.5" rx="3.75" fill="url(#n3-slot)" /></g>                    <g transform="translate(327.39 501.10) matrix(0.866 0.5 0 1 0 0)"><rect x="-2.5" y="-2.5" width="5" height="5" rx="2.5" fill="url(#n3-slot)" /></g>                    <g transform="translate(348.31 513.18) matrix(0.866 0.5 0 1 0 0)"><rect x="-2.5" y="-2.5" width="5" height="5" rx="2.5" fill="url(#n3-slot)" /></g>                    <g transform="translate(615.07 534.32) matrix(0.866 -0.5 0 1 0 0)"><rect x="-2.5" y="-2.5" width="5" height="5" rx="2.5" fill="url(#n3-slot)" /></g>                    <g transform="translate(636.00 522.24) matrix(0.866 -0.5 0 1 0 0)"><rect x="-2.5" y="-2.5" width="5" height="5" rx="2.5" fill="url(#n3-slot)" /></g>                    <g transform="translate(677.84 498.08) matrix(0.866 -0.5 0 1 0 0)"><rect x="-11" y="-2.25" width="22" height="4.5" rx="2.25" fill="url(#n3-slot)" /></g>                    <g class="n3-seam-pulse"><g transform="translate(290.77 479.96) matrix(0.866 0.5 0 1 0 0)"><rect x="-5.5" y="-4.3" width="11" height="8.6" rx="2.6" fill="#FF7A2F" filter="url(#n3-blur-sm)" opacity="0.75" /><rect x="-3.5" y="-1.3" width="7" height="2.6" rx="1.3" fill="#FF7A2F" /></g></g>

                    <g transform="translate(606.52 376.50) matrix(0.866 0.5 -0.866 0.5 0 0)"><circle r="6.5" fill="url(#n3-hole)" stroke="#C9C5BB" stroke-width="1" /></g>                    <g transform="translate(393.48 376.50) matrix(0.866 0.5 -0.866 0.5 0 0)"><circle r="6.5" fill="url(#n3-hole)" stroke="#C9C5BB" stroke-width="1" /></g>                    <g transform="translate(606.52 499.50) matrix(0.866 0.5 -0.866 0.5 0 0)"><circle r="6.5" fill="url(#n3-hole)" stroke="#C9C5BB" stroke-width="1" /></g>                    <g transform="translate(393.48 499.50) matrix(0.866 0.5 -0.866 0.5 0 0)"><circle r="6.5" fill="url(#n3-hole)" stroke="#C9C5BB" stroke-width="1" /></g>
                    <path d="M339.27 424.00L339.49 421.78L340.13 419.59L341.20 417.46L342.67 415.41L344.53 413.47L346.75 411.66L349.32 410.00L475.75 337.00L478.62 335.52L481.76 334.24L485.12 333.16L488.67 332.31L492.37 331.70L496.16 331.33L500.00 331.20L503.84 331.33L507.63 331.70L511.33 332.31L514.88 333.16L518.24 334.24L521.38 335.52L524.25 337.00L650.68 410.00L653.25 411.66L655.47 413.47L657.33 415.41L658.80 417.46L659.87 419.59L660.51 421.78L660.73 424.00L660.73 438.00L660.51 440.22L659.87 442.41L658.80 444.54L657.33 446.59L655.47 448.53L653.25 450.34L650.68 452.00L524.25 525.00L521.38 526.48L518.24 527.76L514.88 528.84L511.33 529.69L507.63 530.30L503.84 530.67L500.00 530.80L496.16 530.67L492.37 530.30L488.67 529.69L485.12 528.84L481.76 527.76L478.62 526.48L475.75 525.00L349.32 452.00L346.75 450.34L344.53 448.53L342.67 446.59L341.20 444.54L340.13 442.41L339.49 440.22L339.27 438.00Z" fill="url(#n3-side)" />
                    <path d="M339.27 424.00L339.49 421.78L340.13 419.59L341.20 417.46L342.67 415.41L344.53 413.47L346.75 411.66L349.32 410.00L475.75 337.00L478.62 335.52L481.76 334.24L485.12 333.16L488.67 332.31L492.37 331.70L496.16 331.33L500.00 331.20L503.84 331.33L507.63 331.70L511.33 332.31L514.88 333.16L518.24 334.24L521.38 335.52L524.25 337.00L650.68 410.00L653.25 411.66L655.47 413.47L657.33 415.41L658.80 417.46L659.87 419.59L660.51 421.78L660.73 424.00L660.73 438.00L660.51 440.22L659.87 442.41L658.80 444.54L657.33 446.59L655.47 448.53L653.25 450.34L650.68 452.00L524.25 525.00L521.38 526.48L518.24 527.76L514.88 528.84L511.33 529.69L507.63 530.30L503.84 530.67L500.00 530.80L496.16 530.67L492.37 530.30L488.67 529.69L485.12 528.84L481.76 527.76L478.62 526.48L475.75 525.00L349.32 452.00L346.75 450.34L344.53 448.53L342.67 446.59L341.20 444.54L340.13 442.41L339.49 440.22L339.27 438.00Z" fill="url(#n3-side-shade)" />
                    <path d="M339.27 424.00L339.49 421.78L340.13 419.59L341.20 417.46L342.67 415.41L344.53 413.47L346.75 411.66L349.32 410.00L475.75 337.00L478.62 335.52L481.76 334.24L485.12 333.16L488.67 332.31L492.37 331.70L496.16 331.33L500.00 331.20L503.84 331.33L507.63 331.70L511.33 332.31L514.88 333.16L518.24 334.24L521.38 335.52L524.25 337.00L650.68 410.00L653.25 411.66L655.47 413.47L657.33 415.41L658.80 417.46L659.87 419.59L660.51 421.78L660.73 424.00L660.73 438.00L660.51 440.22L659.87 442.41L658.80 444.54L657.33 446.59L655.47 448.53L653.25 450.34L650.68 452.00L524.25 525.00L521.38 526.48L518.24 527.76L514.88 528.84L511.33 529.69L507.63 530.30L503.84 530.67L500.00 530.80L496.16 530.67L492.37 530.30L488.67 529.69L485.12 528.84L481.76 527.76L478.62 526.48L475.75 525.00L349.32 452.00L346.75 450.34L344.53 448.53L342.67 446.59L341.20 444.54L340.13 442.41L339.49 440.22L339.27 438.00Z" fill="none" stroke="#B9B3A5" stroke-width="1.25" opacity="0.95" />
                    <path d="M524.25 511.00L521.38 512.48L518.24 513.76L514.88 514.84L511.33 515.69L507.63 516.30L503.84 516.67L500.00 516.80L496.16 516.67L492.37 516.30L488.67 515.69L485.12 514.84L481.76 513.76L478.62 512.48L475.75 511.00L349.32 438.00L346.75 436.34L344.53 434.53L342.67 432.59L341.20 430.54L340.13 428.41L339.49 426.22L339.27 424.00L339.49 421.78L340.13 419.59L341.20 417.46L342.67 415.41L344.53 413.47L346.75 411.66L349.32 410.00L475.75 337.00L478.62 335.52L481.76 334.24L485.12 333.16L488.67 332.31L492.37 331.70L496.16 331.33L500.00 331.20L503.84 331.33L507.63 331.70L511.33 332.31L514.88 333.16L518.24 334.24L521.38 335.52L524.25 337.00L650.68 410.00L653.25 411.66L655.47 413.47L657.33 415.41L658.80 417.46L659.87 419.59L660.51 421.78L660.73 424.00L660.51 426.22L659.87 428.41L658.80 430.54L657.33 432.59L655.47 434.53L653.25 436.34L650.68 438.00Z" fill="url(#n3-bevel)" stroke="#C9C3B6" stroke-width="1.2" />
                    <path d="M520.35 508.75L517.94 509.99L515.31 511.07L512.49 511.97L509.51 512.68L506.40 513.20L503.22 513.51L500.00 513.62L496.78 513.51L493.60 513.20L490.49 512.68L487.51 511.97L484.69 511.07L482.06 509.99L479.65 508.75L353.21 435.75L351.06 434.36L349.19 432.84L347.63 431.21L346.40 429.49L345.50 427.70L344.96 425.86L344.78 424.00L344.96 422.14L345.50 420.30L346.40 418.51L347.63 416.79L349.19 415.16L351.06 413.64L353.21 412.25L479.65 339.25L482.06 338.01L484.69 336.93L487.51 336.03L490.49 335.32L493.60 334.80L496.78 334.49L500.00 334.38L503.22 334.49L506.40 334.80L509.51 335.32L512.49 336.03L515.31 336.93L517.94 338.01L520.35 339.25L646.79 412.25L648.94 413.64L650.81 415.16L652.37 416.79L653.60 418.51L654.50 420.30L655.04 422.14L655.22 424.00L655.04 425.86L654.50 427.70L653.60 429.49L652.37 431.21L650.81 432.84L648.94 434.36L646.79 435.75Z" fill="url(#n3-top)" stroke="#fff" stroke-width="1.35" />
                    <path d="M507.79 501.50L506.87 501.98L505.86 502.39L504.78 502.73L503.64 503.01L502.45 503.20L501.23 503.32L500.00 503.36L498.77 503.32L497.55 503.20L496.36 503.01L495.22 502.73L494.14 502.39L493.13 501.98L492.21 501.50L365.77 428.50L364.95 427.97L364.23 427.39L363.63 426.76L363.16 426.10L362.82 425.42L362.61 424.71L362.54 424.00L362.61 423.29L362.82 422.58L363.16 421.90L363.63 421.24L364.23 420.61L364.95 420.03L365.77 419.50L492.21 346.50L493.13 346.02L494.14 345.61L495.22 345.27L496.36 344.99L497.55 344.80L498.77 344.68L500.00 344.64L501.23 344.68L502.45 344.80L503.64 344.99L504.78 345.27L505.86 345.61L506.87 346.02L507.79 346.50L634.23 419.50L635.05 420.03L635.77 420.61L636.37 421.24L636.84 421.90L637.18 422.58L637.39 423.29L637.46 424.00L637.39 424.71L637.18 425.42L636.84 426.10L636.37 426.76L635.77 427.39L635.05 427.97L634.23 428.50Z" fill="url(#n3-inlay)" stroke="#C9C3B7" stroke-width="1.35" />
                    <path d="M506.50 500.75L505.73 501.15L504.89 501.49L503.99 501.78L503.03 502.01L502.04 502.17L501.03 502.27L500.00 502.30L498.97 502.27L497.96 502.17L496.97 502.01L496.01 501.78L495.11 501.49L494.27 501.15L493.50 500.75L367.07 427.75L366.38 427.31L365.79 426.82L365.29 426.30L364.89 425.75L364.61 425.18L364.44 424.59L364.38 424.00L364.44 423.41L364.61 422.82L364.89 422.25L365.29 421.70L365.79 421.18L366.38 420.69L367.07 420.25L493.50 347.25L494.27 346.85L495.11 346.51L496.01 346.22L496.97 345.99L497.96 345.83L498.97 345.73L500.00 345.70L501.03 345.73L502.04 345.83L503.03 345.99L503.99 346.22L504.89 346.51L505.73 346.85L506.50 347.25L632.93 420.25L633.62 420.69L634.21 421.18L634.71 421.70L635.11 422.25L635.39 422.82L635.56 423.41L635.62 424.00L635.56 424.59L635.39 425.18L635.11 425.75L634.71 426.30L634.21 426.82L633.62 427.31L632.93 427.75Z" fill="none" stroke="#fff" stroke-width="1" opacity="0.9" />
                    <g><g transform="translate(500 424) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42) translate(2.4 2.4)" opacity="0.22" filter="url(#n3-blur-sm)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#6E6556" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#6E6556" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#6E6556" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#6E6556" /></g><g transform="translate(500 424) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#B24C19" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#B24C19" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#B24C19" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#B24C19" /></g><g transform="translate(500 423) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#C3531C" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#C3531C" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#C3531C" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#C3531C" /></g><g transform="translate(500 422) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#D15A1F" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#D15A1F" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#D15A1F" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#D15A1F" /></g><g transform="translate(500 421) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#DC6022" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#DC6022" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#DC6022" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#DC6022" /></g><g transform="translate(500 420) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#E46525" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#E46525" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#E46525" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#E46525" /></g><g transform="translate(500 419) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#EA6A28" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#EA6A28" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#EA6A28" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#EA6A28" /></g><g transform="translate(500 418) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><rect x="-27" y="-27" width="54" height="54" fill="url(#n3-logo-top)" clip-path="url(#n3-mark-clip)" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="none" stroke="#FFE4CE" stroke-width="1" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="none" stroke="#FFE4CE" stroke-width="1" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="none" stroke="#FFE4CE" stroke-width="1" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="none" stroke="#FFE4CE" stroke-width="1" /></g></g>                  </svg>

                  <!-- Exploded 5-Plate Stack -->
                  <svg id="core-exploded-svg" viewBox="0 0 1000 1000" aria-hidden="true" class="n3-core-svg pointer-events-none absolute inset-0 size-full overflow-visible opacity-0 transition-opacity duration-300">
                    <g class="core-plate" data-dy="114" data-scale="0.63" style="transform-origin: center center; transition: transform 550ms cubic-bezier(0.22, 1, 0.36, 1);">
                      <path d="M229.32 492.00L229.62 488.83L230.54 485.71L232.06 482.66L234.17 479.73L236.82 476.95L240.00 474.37L243.66 472.00L465.36 344.00L469.46 341.89L473.94 340.05L478.74 338.52L483.82 337.30L489.10 336.42L494.52 335.89L500.00 335.72L505.48 335.89L510.90 336.42L516.18 337.30L521.26 338.52L526.06 340.05L530.54 341.89L534.64 344.00L756.34 472.00L760.00 474.37L763.18 476.95L765.83 479.73L767.94 482.66L769.46 485.71L770.38 488.83L770.68 492.00L770.68 509.00L770.38 512.17L769.46 515.29L767.94 518.34L765.83 521.27L763.18 524.05L760.00 526.63L756.34 529.00L534.64 657.00L530.54 659.11L526.06 660.95L521.26 662.48L516.18 663.70L510.90 664.58L505.48 665.11L500.00 665.28L494.52 665.11L489.10 664.58L483.82 663.70L478.74 662.48L473.94 660.95L469.46 659.11L465.36 657.00L243.66 529.00L240.00 526.63L236.82 524.05L234.17 521.27L232.06 518.34L230.54 515.29L229.62 512.17L229.32 509.00Z" fill="url(#n3-side)" />
                      <path d="M229.32 492.00L229.62 488.83L230.54 485.71L232.06 482.66L234.17 479.73L236.82 476.95L240.00 474.37L243.66 472.00L465.36 344.00L469.46 341.89L473.94 340.05L478.74 338.52L483.82 337.30L489.10 336.42L494.52 335.89L500.00 335.72L505.48 335.89L510.90 336.42L516.18 337.30L521.26 338.52L526.06 340.05L530.54 341.89L534.64 344.00L756.34 472.00L760.00 474.37L763.18 476.95L765.83 479.73L767.94 482.66L769.46 485.71L770.38 488.83L770.68 492.00L770.68 509.00L770.38 512.17L769.46 515.29L767.94 518.34L765.83 521.27L763.18 524.05L760.00 526.63L756.34 529.00L534.64 657.00L530.54 659.11L526.06 660.95L521.26 662.48L516.18 663.70L510.90 664.58L505.48 665.11L500.00 665.28L494.52 665.11L489.10 664.58L483.82 663.70L478.74 662.48L473.94 660.95L469.46 659.11L465.36 657.00L243.66 529.00L240.00 526.63L236.82 524.05L234.17 521.27L232.06 518.34L230.54 515.29L229.62 512.17L229.32 509.00Z" fill="url(#n3-side-shade)" />
                      <path d="M229.32 492.00L229.62 488.83L230.54 485.71L232.06 482.66L234.17 479.73L236.82 476.95L240.00 474.37L243.66 472.00L465.36 344.00L469.46 341.89L473.94 340.05L478.74 338.52L483.82 337.30L489.10 336.42L494.52 335.89L500.00 335.72L505.48 335.89L510.90 336.42L516.18 337.30L521.26 338.52L526.06 340.05L530.54 341.89L534.64 344.00L756.34 472.00L760.00 474.37L763.18 476.95L765.83 479.73L767.94 482.66L769.46 485.71L770.38 488.83L770.68 492.00L770.68 509.00L770.38 512.17L769.46 515.29L767.94 518.34L765.83 521.27L763.18 524.05L760.00 526.63L756.34 529.00L534.64 657.00L530.54 659.11L526.06 660.95L521.26 662.48L516.18 663.70L510.90 664.58L505.48 665.11L500.00 665.28L494.52 665.11L489.10 664.58L483.82 663.70L478.74 662.48L473.94 660.95L469.46 659.11L465.36 657.00L243.66 529.00L240.00 526.63L236.82 524.05L234.17 521.27L232.06 518.34L230.54 515.29L229.62 512.17L229.32 509.00Z" fill="none" stroke="#B9B3A5" stroke-width="1.25" opacity="0.95" />
                      <path d="M534.64 640.00L530.54 642.11L526.06 643.95L521.26 645.48L516.18 646.70L510.90 647.58L505.48 648.11L500.00 648.28L494.52 648.11L489.10 647.58L483.82 646.70L478.74 645.48L473.94 643.95L469.46 642.11L465.36 640.00L243.66 512.00L240.00 509.63L236.82 507.05L234.17 504.27L232.06 501.34L230.54 498.29L229.62 495.17L229.32 492.00L229.62 488.83L230.54 485.71L232.06 482.66L234.17 479.73L236.82 476.95L240.00 474.37L243.66 472.00L465.36 344.00L469.46 341.89L473.94 340.05L478.74 338.52L483.82 337.30L489.10 336.42L494.52 335.89L500.00 335.72L505.48 335.89L510.90 336.42L516.18 337.30L521.26 338.52L526.06 340.05L530.54 341.89L534.64 344.00L756.34 472.00L760.00 474.37L763.18 476.95L765.83 479.73L767.94 482.66L769.46 485.71L770.38 488.83L770.68 492.00L770.38 495.17L769.46 498.29L767.94 501.34L765.83 504.27L763.18 507.05L760.00 509.63L756.34 512.00Z" fill="url(#n3-bevel)" stroke="#C9C3B6" stroke-width="1.2" />
                      <path d="M530.74 637.75L527.11 639.63L523.13 641.25L518.86 642.62L514.36 643.69L509.67 644.47L504.87 644.94L500.00 645.10L495.13 644.94L490.33 644.47L485.64 643.69L481.14 642.62L476.87 641.25L472.89 639.63L469.26 637.75L247.56 509.75L244.31 507.65L241.49 505.36L239.13 502.89L237.27 500.29L235.92 497.59L235.10 494.81L234.83 492.00L235.10 489.19L235.92 486.41L237.27 483.71L239.13 481.11L241.49 478.64L244.31 476.35L247.56 474.25L469.26 346.25L472.89 344.37L476.87 342.75L481.14 341.38L485.64 340.31L490.33 339.53L495.13 339.06L500.00 338.90L504.87 339.06L509.67 339.53L514.36 340.31L518.86 341.38L523.13 342.75L527.11 344.37L530.74 346.25L752.44 474.25L755.69 476.35L758.51 478.64L760.87 481.11L762.73 483.71L764.08 486.41L764.90 489.19L765.17 492.00L764.90 494.81L764.08 497.59L762.73 500.29L760.87 502.89L758.51 505.36L755.69 507.65L752.44 509.75Z" fill="url(#n3-top)" stroke="#fff" stroke-width="1.35" />
                    </g>
                    <g class="core-plate" data-dy="37" data-scale="0.62" style="transform-origin: center center; transition: transform 550ms cubic-bezier(0.22, 1, 0.36, 1);">
                      <path d="M229.32 475.00L229.62 471.83L230.54 468.71L232.06 465.66L234.17 462.73L236.82 459.95L240.00 457.37L243.66 455.00L465.36 327.00L469.46 324.89L473.94 323.05L478.74 321.52L483.82 320.30L489.10 319.42L494.52 318.89L500.00 318.72L505.48 318.89L510.90 319.42L516.18 320.30L521.26 321.52L526.06 323.05L530.54 324.89L534.64 327.00L756.34 455.00L760.00 457.37L763.18 459.95L765.83 462.73L767.94 465.66L769.46 468.71L770.38 471.83L770.68 475.00L770.68 492.00L770.38 495.17L769.46 498.29L767.94 501.34L765.83 504.27L763.18 507.05L760.00 509.63L756.34 512.00L534.64 640.00L530.54 642.11L526.06 643.95L521.26 645.48L516.18 646.70L510.90 647.58L505.48 648.11L500.00 648.28L494.52 648.11L489.10 647.58L483.82 646.70L478.74 645.48L473.94 643.95L469.46 642.11L465.36 640.00L243.66 512.00L240.00 509.63L236.82 507.05L234.17 504.27L232.06 501.34L230.54 498.29L229.62 495.17L229.32 492.00Z" fill="url(#n3-side)" />
                      <path d="M229.32 475.00L229.62 471.83L230.54 468.71L232.06 465.66L234.17 462.73L236.82 459.95L240.00 457.37L243.66 455.00L465.36 327.00L469.46 324.89L473.94 323.05L478.74 321.52L483.82 320.30L489.10 319.42L494.52 318.89L500.00 318.72L505.48 318.89L510.90 319.42L516.18 320.30L521.26 321.52L526.06 323.05L530.54 324.89L534.64 327.00L756.34 455.00L760.00 457.37L763.18 459.95L765.83 462.73L767.94 465.66L769.46 468.71L770.38 471.83L770.68 475.00L770.68 492.00L770.38 495.17L769.46 498.29L767.94 501.34L765.83 504.27L763.18 507.05L760.00 509.63L756.34 512.00L534.64 640.00L530.54 642.11L526.06 643.95L521.26 645.48L516.18 646.70L510.90 647.58L505.48 648.11L500.00 648.28L494.52 648.11L489.10 647.58L483.82 646.70L478.74 645.48L473.94 643.95L469.46 642.11L465.36 640.00L243.66 512.00L240.00 509.63L236.82 507.05L234.17 504.27L232.06 501.34L230.54 498.29L229.62 495.17L229.32 492.00Z" fill="url(#n3-side-shade)" />
                      <path d="M229.32 475.00L229.62 471.83L230.54 468.71L232.06 465.66L234.17 462.73L236.82 459.95L240.00 457.37L243.66 455.00L465.36 327.00L469.46 324.89L473.94 323.05L478.74 321.52L483.82 320.30L489.10 319.42L494.52 318.89L500.00 318.72L505.48 318.89L510.90 319.42L516.18 320.30L521.26 321.52L526.06 323.05L530.54 324.89L534.64 327.00L756.34 455.00L760.00 457.37L763.18 459.95L765.83 462.73L767.94 465.66L769.46 468.71L770.38 471.83L770.68 475.00L770.68 492.00L770.38 495.17L769.46 498.29L767.94 501.34L765.83 504.27L763.18 507.05L760.00 509.63L756.34 512.00L534.64 640.00L530.54 642.11L526.06 643.95L521.26 645.48L516.18 646.70L510.90 647.58L505.48 648.11L500.00 648.28L494.52 648.11L489.10 647.58L483.82 646.70L478.74 645.48L473.94 643.95L469.46 642.11L465.36 640.00L243.66 512.00L240.00 509.63L236.82 507.05L234.17 504.27L232.06 501.34L230.54 498.29L229.62 495.17L229.32 492.00Z" fill="none" stroke="#B9B3A5" stroke-width="1.25" opacity="0.95" />
                      <path d="M534.64 623.00L530.54 625.11L526.06 626.95L521.26 628.48L516.18 629.70L510.90 630.58L505.48 631.11L500.00 631.28L494.52 631.11L489.10 630.58L483.82 629.70L478.74 628.48L473.94 626.95L469.46 625.11L465.36 623.00L243.66 495.00L240.00 492.63L236.82 490.05L234.17 487.27L232.06 484.34L230.54 481.29L229.62 478.17L229.32 475.00L229.62 471.83L230.54 468.71L232.06 465.66L234.17 462.73L236.82 459.95L240.00 457.37L243.66 455.00L465.36 327.00L469.46 324.89L473.94 323.05L478.74 321.52L483.82 320.30L489.10 319.42L494.52 318.89L500.00 318.72L505.48 318.89L510.90 319.42L516.18 320.30L521.26 321.52L526.06 323.05L530.54 324.89L534.64 327.00L756.34 455.00L760.00 457.37L763.18 459.95L765.83 462.73L767.94 465.66L769.46 468.71L770.38 471.83L770.68 475.00L770.38 478.17L769.46 481.29L767.94 484.34L765.83 487.27L763.18 490.05L760.00 492.63L756.34 495.00Z" fill="url(#n3-bevel)" stroke="#C9C3B6" stroke-width="1.2" />
                      <path d="M530.74 620.75L527.11 622.63L523.13 624.25L518.86 625.62L514.36 626.69L509.67 627.47L504.87 627.94L500.00 628.10L495.13 627.94L490.33 627.47L485.64 626.69L481.14 625.62L476.87 624.25L472.89 622.63L469.26 620.75L247.56 492.75L244.31 490.65L241.49 488.36L239.13 485.89L237.27 483.29L235.92 480.59L235.10 477.81L234.83 475.00L235.10 472.19L235.92 469.41L237.27 466.71L239.13 464.11L241.49 461.64L244.31 459.35L247.56 457.25L469.26 329.25L472.89 327.37L476.87 325.75L481.14 324.38L485.64 323.31L490.33 322.53L495.13 322.06L500.00 321.90L504.87 322.06L509.67 322.53L514.36 323.31L518.86 324.38L523.13 325.75L527.11 327.37L530.74 329.25L752.44 457.25L755.69 459.35L758.51 461.64L760.87 464.11L762.73 466.71L764.08 469.41L764.90 472.19L765.17 475.00L764.90 477.81L764.08 480.59L762.73 483.29L760.87 485.89L758.51 488.36L755.69 490.65L752.44 492.75Z" fill="url(#n3-top)" stroke="#fff" stroke-width="1.35" />
                    </g>
                    <g class="core-plate" data-dy="-32" data-scale="0.7" style="transform-origin: center center; transition: transform 550ms cubic-bezier(0.22, 1, 0.36, 1);">
                      <path d="M259.18 465.00L259.44 462.31L260.22 459.65L261.52 457.06L263.30 454.57L265.56 452.21L268.26 450.01L271.38 448.00L470.56 333.00L474.04 331.20L477.85 329.64L481.93 328.34L486.25 327.31L490.73 326.56L495.34 326.11L500.00 325.96L504.66 326.11L509.27 326.56L513.75 327.31L518.07 328.34L522.15 329.64L525.96 331.20L529.44 333.00L728.62 448.00L731.74 450.01L734.44 452.21L736.70 454.57L738.48 457.06L739.78 459.65L740.56 462.31L740.82 465.00L740.82 475.00L740.56 477.69L739.78 480.35L738.48 482.94L736.70 485.43L734.44 487.79L731.74 489.99L728.62 492.00L529.44 607.00L525.96 608.80L522.15 610.36L518.07 611.66L513.75 612.69L509.27 613.44L504.66 613.89L500.00 614.04L495.34 613.89L490.73 613.44L486.25 612.69L481.93 611.66L477.85 610.36L474.04 608.80L470.56 607.00L271.38 492.00L268.26 489.99L265.56 487.79L263.30 485.43L261.52 482.94L260.22 480.35L259.44 477.69L259.18 475.00Z" fill="#FF7A2F" opacity="0.38" filter="url(#n3-blur-glow)" />
                      <path d="M259.18 465.00L259.44 462.31L260.22 459.65L261.52 457.06L263.30 454.57L265.56 452.21L268.26 450.01L271.38 448.00L470.56 333.00L474.04 331.20L477.85 329.64L481.93 328.34L486.25 327.31L490.73 326.56L495.34 326.11L500.00 325.96L504.66 326.11L509.27 326.56L513.75 327.31L518.07 328.34L522.15 329.64L525.96 331.20L529.44 333.00L728.62 448.00L731.74 450.01L734.44 452.21L736.70 454.57L738.48 457.06L739.78 459.65L740.56 462.31L740.82 465.00L740.82 475.00L740.56 477.69L739.78 480.35L738.48 482.94L736.70 485.43L734.44 487.79L731.74 489.99L728.62 492.00L529.44 607.00L525.96 608.80L522.15 610.36L518.07 611.66L513.75 612.69L509.27 613.44L504.66 613.89L500.00 614.04L495.34 613.89L490.73 613.44L486.25 612.69L481.93 611.66L477.85 610.36L474.04 608.80L470.56 607.00L271.38 492.00L268.26 489.99L265.56 487.79L263.30 485.43L261.52 482.94L260.22 480.35L259.44 477.69L259.18 475.00Z" fill="url(#n3-seam)" />
                      <path d="M256.73 438.00L257.01 435.15L257.84 432.34L259.20 429.59L261.10 426.96L263.49 424.46L266.35 422.13L269.64 420.00L468.82 305.00L472.51 303.10L476.54 301.45L480.87 300.07L485.44 298.97L490.19 298.18L495.06 297.70L500.00 297.54L504.94 297.70L509.81 298.18L514.56 298.97L519.13 300.07L523.46 301.45L527.49 303.10L531.18 305.00L730.36 420.00L733.65 422.13L736.51 424.46L738.90 426.96L740.80 429.59L742.16 432.34L742.99 435.15L743.27 438.00L743.27 466.00L742.99 468.85L742.16 471.66L740.80 474.41L738.90 477.04L736.51 479.54L733.65 481.87L730.36 484.00L531.18 599.00L527.49 600.90L523.46 602.55L519.13 603.93L514.56 605.03L509.81 605.82L504.94 606.30L500.00 606.46L495.06 606.30L490.19 605.82L485.44 605.03L480.87 603.93L476.54 602.55L472.51 600.90L468.82 599.00L269.64 484.00L266.35 481.87L263.49 479.54L261.10 477.04L259.20 474.41L257.84 471.66L257.01 468.85L256.73 466.00Z" fill="url(#n3-side)" />
                      <path d="M256.73 438.00L257.01 435.15L257.84 432.34L259.20 429.59L261.10 426.96L263.49 424.46L266.35 422.13L269.64 420.00L468.82 305.00L472.51 303.10L476.54 301.45L480.87 300.07L485.44 298.97L490.19 298.18L495.06 297.70L500.00 297.54L504.94 297.70L509.81 298.18L514.56 298.97L519.13 300.07L523.46 301.45L527.49 303.10L531.18 305.00L730.36 420.00L733.65 422.13L736.51 424.46L738.90 426.96L740.80 429.59L742.16 432.34L742.99 435.15L743.27 438.00L743.27 466.00L742.99 468.85L742.16 471.66L740.80 474.41L738.90 477.04L736.51 479.54L733.65 481.87L730.36 484.00L531.18 599.00L527.49 600.90L523.46 602.55L519.13 603.93L514.56 605.03L509.81 605.82L504.94 606.30L500.00 606.46L495.06 606.30L490.19 605.82L485.44 605.03L480.87 603.93L476.54 602.55L472.51 600.90L468.82 599.00L269.64 484.00L266.35 481.87L263.49 479.54L261.10 477.04L259.20 474.41L257.84 471.66L257.01 468.85L256.73 466.00Z" fill="url(#n3-side-shade)" />
                      <path d="M256.73 438.00L257.01 435.15L257.84 432.34L259.20 429.59L261.10 426.96L263.49 424.46L266.35 422.13L269.64 420.00L468.82 305.00L472.51 303.10L476.54 301.45L480.87 300.07L485.44 298.97L490.19 298.18L495.06 297.70L500.00 297.54L504.94 297.70L509.81 298.18L514.56 298.97L519.13 300.07L523.46 301.45L527.49 303.10L531.18 305.00L730.36 420.00L733.65 422.13L736.51 424.46L738.90 426.96L740.80 429.59L742.16 432.34L742.99 435.15L743.27 438.00L743.27 466.00L742.99 468.85L742.16 471.66L740.80 474.41L738.90 477.04L736.51 479.54L733.65 481.87L730.36 484.00L531.18 599.00L527.49 600.90L523.46 602.55L519.13 603.93L514.56 605.03L509.81 605.82L504.94 606.30L500.00 606.46L495.06 606.30L490.19 605.82L485.44 605.03L480.87 603.93L476.54 602.55L472.51 600.90L468.82 599.00L269.64 484.00L266.35 481.87L263.49 479.54L261.10 477.04L259.20 474.41L257.84 471.66L257.01 468.85L256.73 466.00Z" fill="none" stroke="#B9B3A5" stroke-width="1.25" opacity="0.95" />
                      <path d="M531.18 571.00L527.49 572.90L523.46 574.55L519.13 575.93L514.56 577.03L509.81 577.82L504.94 578.30L500.00 578.46L495.06 578.30L490.19 577.82L485.44 577.03L480.87 575.93L476.54 574.55L472.51 572.90L468.82 571.00L269.64 456.00L266.35 453.87L263.49 451.54L261.10 449.04L259.20 446.41L257.84 443.66L257.01 440.85L256.73 438.00L257.01 435.15L257.84 432.34L259.20 429.59L261.10 426.96L263.49 424.46L266.35 422.13L269.64 420.00L468.82 305.00L472.51 303.10L476.54 301.45L480.87 300.07L485.44 298.97L490.19 298.18L495.06 297.70L500.00 297.54L504.94 297.70L509.81 298.18L514.56 298.97L519.13 300.07L523.46 301.45L527.49 303.10L531.18 305.00L730.36 420.00L733.65 422.13L736.51 424.46L738.90 426.96L740.80 429.59L742.16 432.34L742.99 435.15L743.27 438.00L742.99 440.85L742.16 443.66L740.80 446.41L738.90 449.04L736.51 451.54L733.65 453.87L730.36 456.00Z" fill="url(#n3-bevel)" stroke="#C9C3B6" stroke-width="1.2" />
                      <path d="M527.28 568.75L524.05 570.41L520.52 571.86L516.74 573.07L512.74 574.02L508.58 574.72L504.32 575.13L500.00 575.27L495.68 575.13L491.42 574.72L487.26 574.02L483.26 573.07L479.48 571.86L475.95 570.41L472.72 568.75L273.54 453.75L270.66 451.89L268.15 449.85L266.06 447.66L264.41 445.36L263.21 442.96L262.48 440.49L262.24 438.00L262.48 435.51L263.21 433.04L264.41 430.64L266.06 428.34L268.15 426.15L270.66 424.11L273.54 422.25L472.72 307.25L475.95 305.59L479.48 304.14L483.26 302.93L487.26 301.98L491.42 301.28L495.68 300.87L500.00 300.73L504.32 300.87L508.58 301.28L512.74 301.98L516.74 302.93L520.52 304.14L524.05 305.59L527.28 307.25L726.46 422.25L729.34 424.11L731.85 426.15L733.94 428.34L735.59 430.64L736.79 433.04L737.52 435.51L737.76 438.00L737.52 440.49L736.79 442.96L735.59 445.36L733.94 447.66L731.85 449.85L729.34 451.89L726.46 453.75Z" fill="url(#n3-top)" stroke="#fff" stroke-width="1.35" />
                    </g>
                    <g class="core-plate" data-dy="-107" data-scale="1.07" style="transform-origin: center center; transition: transform 550ms cubic-bezier(0.22, 1, 0.36, 1);">
                      <path d="M339.27 431.00L339.49 428.78L340.13 426.59L341.20 424.46L342.67 422.41L344.53 420.47L346.75 418.66L349.32 417.00L475.75 344.00L478.62 342.52L481.76 341.24L485.12 340.16L488.67 339.31L492.37 338.70L496.16 338.33L500.00 338.20L503.84 338.33L507.63 338.70L511.33 339.31L514.88 340.16L518.24 341.24L521.38 342.52L524.25 344.00L650.68 417.00L653.25 418.66L655.47 420.47L657.33 422.41L658.80 424.46L659.87 426.59L660.51 428.78L660.73 431.00L660.73 438.00L660.51 440.22L659.87 442.41L658.80 444.54L657.33 446.59L655.47 448.53L653.25 450.34L650.68 452.00L524.25 525.00L521.38 526.48L518.24 527.76L514.88 528.84L511.33 529.69L507.63 530.30L503.84 530.67L500.00 530.80L496.16 530.67L492.37 530.30L488.67 529.69L485.12 528.84L481.76 527.76L478.62 526.48L475.75 525.00L349.32 452.00L346.75 450.34L344.53 448.53L342.67 446.59L341.20 444.54L340.13 442.41L339.49 440.22L339.27 438.00Z" fill="url(#n3-side)" />
                      <path d="M339.27 431.00L339.49 428.78L340.13 426.59L341.20 424.46L342.67 422.41L344.53 420.47L346.75 418.66L349.32 417.00L475.75 344.00L478.62 342.52L481.76 341.24L485.12 340.16L488.67 339.31L492.37 338.70L496.16 338.33L500.00 338.20L503.84 338.33L507.63 338.70L511.33 339.31L514.88 340.16L518.24 341.24L521.38 342.52L524.25 344.00L650.68 417.00L653.25 418.66L655.47 420.47L657.33 422.41L658.80 424.46L659.87 426.59L660.51 428.78L660.73 431.00L660.73 438.00L660.51 440.22L659.87 442.41L658.80 444.54L657.33 446.59L655.47 448.53L653.25 450.34L650.68 452.00L524.25 525.00L521.38 526.48L518.24 527.76L514.88 528.84L511.33 529.69L507.63 530.30L503.84 530.67L500.00 530.80L496.16 530.67L492.37 530.30L488.67 529.69L485.12 528.84L481.76 527.76L478.62 526.48L475.75 525.00L349.32 452.00L346.75 450.34L344.53 448.53L342.67 446.59L341.20 444.54L340.13 442.41L339.49 440.22L339.27 438.00Z" fill="url(#n3-side-shade)" />
                      <path d="M339.27 431.00L339.49 428.78L340.13 426.59L341.20 424.46L342.67 422.41L344.53 420.47L346.75 418.66L349.32 417.00L475.75 344.00L478.62 342.52L481.76 341.24L485.12 340.16L488.67 339.31L492.37 338.70L496.16 338.33L500.00 338.20L503.84 338.33L507.63 338.70L511.33 339.31L514.88 340.16L518.24 341.24L521.38 342.52L524.25 344.00L650.68 417.00L653.25 418.66L655.47 420.47L657.33 422.41L658.80 424.46L659.87 426.59L660.51 428.78L660.73 431.00L660.73 438.00L660.51 440.22L659.87 442.41L658.80 444.54L657.33 446.59L655.47 448.53L653.25 450.34L650.68 452.00L524.25 525.00L521.38 526.48L518.24 527.76L514.88 528.84L511.33 529.69L507.63 530.30L503.84 530.67L500.00 530.80L496.16 530.67L492.37 530.30L488.67 529.69L485.12 528.84L481.76 527.76L478.62 526.48L475.75 525.00L349.32 452.00L346.75 450.34L344.53 448.53L342.67 446.59L341.20 444.54L340.13 442.41L339.49 440.22L339.27 438.00Z" fill="none" stroke="#B9B3A5" stroke-width="1.25" opacity="0.95" />
                      <path d="M524.25 518.00L521.38 519.48L518.24 520.76L514.88 521.84L511.33 522.69L507.63 523.30L503.84 523.67L500.00 523.80L496.16 523.67L492.37 523.30L488.67 522.69L485.12 521.84L481.76 520.76L478.62 519.48L475.75 518.00L349.32 445.00L346.75 443.34L344.53 441.53L342.67 439.59L341.20 437.54L340.13 435.41L339.49 433.22L339.27 431.00L339.49 428.78L340.13 426.59L341.20 424.46L342.67 422.41L344.53 420.47L346.75 418.66L349.32 417.00L475.75 344.00L478.62 342.52L481.76 341.24L485.12 340.16L488.67 339.31L492.37 338.70L496.16 338.33L500.00 338.20L503.84 338.33L507.63 338.70L511.33 339.31L514.88 340.16L518.24 341.24L521.38 342.52L524.25 344.00L650.68 417.00L653.25 418.66L655.47 420.47L657.33 422.41L658.80 424.46L659.87 426.59L660.51 428.78L660.73 431.00L660.51 433.22L659.87 435.41L658.80 437.54L657.33 439.59L655.47 441.53L653.25 443.34L650.68 445.00Z" fill="url(#n3-bevel)" stroke="#C9C3B6" stroke-width="1.2" />
                      <path d="M520.35 515.75L517.94 516.99L515.31 518.07L512.49 518.97L509.51 519.68L506.40 520.20L503.22 520.51L500.00 520.62L496.78 520.51L493.60 520.20L490.49 519.68L487.51 518.97L484.69 518.07L482.06 516.99L479.65 515.75L353.21 442.75L351.06 441.36L349.19 439.84L347.63 438.21L346.40 436.49L345.50 434.70L344.96 432.86L344.78 431.00L344.96 429.14L345.50 427.30L346.40 425.51L347.63 423.79L349.19 422.16L351.06 420.64L353.21 419.25L479.65 346.25L482.06 345.01L484.69 343.93L487.51 343.03L490.49 342.32L493.60 341.80L496.78 341.49L500.00 341.38L503.22 341.49L506.40 341.80L509.51 342.32L512.49 343.03L515.31 343.93L517.94 345.01L520.35 346.25L646.79 419.25L648.94 420.64L650.81 422.16L652.37 423.79L653.60 425.51L654.50 427.30L655.04 429.14L655.22 431.00L655.04 432.86L654.50 434.70L653.60 436.49L652.37 438.21L650.81 439.84L648.94 441.36L646.79 442.75Z" fill="url(#n3-top)" stroke="#fff" stroke-width="1.35" />
                      <path d="M507.79 508.50L506.87 508.98L505.86 509.39L504.78 509.73L503.64 510.01L502.45 510.20L501.23 510.32L500.00 510.36L498.77 510.32L497.55 510.20L496.36 510.01L495.22 509.73L494.14 509.39L493.13 508.98L492.21 508.50L365.77 435.50L364.95 434.97L364.23 434.39L363.63 433.76L363.16 433.10L362.82 432.42L362.61 431.71L362.54 431.00L362.61 430.29L362.82 429.58L363.16 428.90L363.63 428.24L364.23 427.61L364.95 427.03L365.77 426.50L492.21 353.50L493.13 353.02L494.14 352.61L495.22 352.27L496.36 351.99L497.55 351.80L498.77 351.68L500.00 351.64L501.23 351.68L502.45 351.80L503.64 351.99L504.78 352.27L505.86 352.61L506.87 353.02L507.79 353.50L634.23 426.50L635.05 427.03L635.77 427.61L636.37 428.24L636.84 428.90L637.18 429.58L637.39 430.29L637.46 431.00L637.39 431.71L637.18 432.42L636.84 433.10L636.37 433.76L635.77 434.39L635.05 434.97L634.23 435.50Z" fill="url(#n3-inlay)" stroke="#C9C3B7" stroke-width="1.35" />
                    </g>
                    <g class="core-plate" data-dy="-194" data-scale="1.06" style="transform-origin: center center; transition: transform 550ms cubic-bezier(0.22, 1, 0.36, 1);">
                      <path d="M339.27 424.00L339.49 421.78L340.13 419.59L341.20 417.46L342.67 415.41L344.53 413.47L346.75 411.66L349.32 410.00L475.75 337.00L478.62 335.52L481.76 334.24L485.12 333.16L488.67 332.31L492.37 331.70L496.16 331.33L500.00 331.20L503.84 331.33L507.63 331.70L511.33 332.31L514.88 333.16L518.24 334.24L521.38 335.52L524.25 337.00L650.68 410.00L653.25 411.66L655.47 413.47L657.33 415.41L658.80 417.46L659.87 419.59L660.51 421.78L660.73 424.00L660.73 431.00L660.51 433.22L659.87 435.41L658.80 437.54L657.33 439.59L655.47 441.53L653.25 443.34L650.68 445.00L524.25 518.00L521.38 519.48L518.24 520.76L514.88 521.84L511.33 522.69L507.63 523.30L503.84 523.67L500.00 523.80L496.16 523.67L492.37 523.30L488.67 522.69L485.12 521.84L481.76 520.76L478.62 519.48L475.75 518.00L349.32 445.00L346.75 443.34L344.53 441.53L342.67 439.59L341.20 437.54L340.13 435.41L339.49 433.22L339.27 431.00Z" fill="url(#n3-side)" />
                      <path d="M339.27 424.00L339.49 421.78L340.13 419.59L341.20 417.46L342.67 415.41L344.53 413.47L346.75 411.66L349.32 410.00L475.75 337.00L478.62 335.52L481.76 334.24L485.12 333.16L488.67 332.31L492.37 331.70L496.16 331.33L500.00 331.20L503.84 331.33L507.63 331.70L511.33 332.31L514.88 333.16L518.24 334.24L521.38 335.52L524.25 337.00L650.68 410.00L653.25 411.66L655.47 413.47L657.33 415.41L658.80 417.46L659.87 419.59L660.51 421.78L660.73 424.00L660.73 431.00L660.51 433.22L659.87 435.41L658.80 437.54L657.33 439.59L655.47 441.53L653.25 443.34L650.68 445.00L524.25 518.00L521.38 519.48L518.24 520.76L514.88 521.84L511.33 522.69L507.63 523.30L503.84 523.67L500.00 523.80L496.16 523.67L492.37 523.30L488.67 522.69L485.12 521.84L481.76 520.76L478.62 519.48L475.75 518.00L349.32 445.00L346.75 443.34L344.53 441.53L342.67 439.59L341.20 437.54L340.13 435.41L339.49 433.22L339.27 431.00Z" fill="url(#n3-side-shade)" />
                      <path d="M339.27 424.00L339.49 421.78L340.13 419.59L341.20 417.46L342.67 415.41L344.53 413.47L346.75 411.66L349.32 410.00L475.75 337.00L478.62 335.52L481.76 334.24L485.12 333.16L488.67 332.31L492.37 331.70L496.16 331.33L500.00 331.20L503.84 331.33L507.63 331.70L511.33 332.31L514.88 333.16L518.24 334.24L521.38 335.52L524.25 337.00L650.68 410.00L653.25 411.66L655.47 413.47L657.33 415.41L658.80 417.46L659.87 419.59L660.51 421.78L660.73 424.00L660.73 431.00L660.51 433.22L659.87 435.41L658.80 437.54L657.33 439.59L655.47 441.53L653.25 443.34L650.68 445.00L524.25 518.00L521.38 519.48L518.24 520.76L514.88 521.84L511.33 522.69L507.63 523.30L503.84 523.67L500.00 523.80L496.16 523.67L492.37 523.30L488.67 522.69L485.12 521.84L481.76 520.76L478.62 519.48L475.75 518.00L349.32 445.00L346.75 443.34L344.53 441.53L342.67 439.59L341.20 437.54L340.13 435.41L339.49 433.22L339.27 431.00Z" fill="none" stroke="#B9B3A5" stroke-width="1.25" opacity="0.95" />
                      <path d="M524.25 511.00L521.38 512.48L518.24 513.76L514.88 514.84L511.33 515.69L507.63 516.30L503.84 516.67L500.00 516.80L496.16 516.67L492.37 516.30L488.67 515.69L485.12 514.84L481.76 513.76L478.62 512.48L475.75 511.00L349.32 438.00L346.75 436.34L344.53 434.53L342.67 432.59L341.20 430.54L340.13 428.41L339.49 426.22L339.27 424.00L339.49 421.78L340.13 419.59L341.20 417.46L342.67 415.41L344.53 413.47L346.75 411.66L349.32 410.00L475.75 337.00L478.62 335.52L481.76 334.24L485.12 333.16L488.67 332.31L492.37 331.70L496.16 331.33L500.00 331.20L503.84 331.33L507.63 331.70L511.33 332.31L514.88 333.16L518.24 334.24L521.38 335.52L524.25 337.00L650.68 410.00L653.25 411.66L655.47 413.47L657.33 415.41L658.80 417.46L659.87 419.59L660.51 421.78L660.73 424.00L660.51 426.22L659.87 428.41L658.80 430.54L657.33 432.59L655.47 434.53L653.25 436.34L650.68 438.00Z" fill="url(#n3-bevel)" stroke="#C9C3B6" stroke-width="1.2" />
                      <path d="M520.35 508.75L517.94 509.99L515.31 511.07L512.49 511.97L509.51 512.68L506.40 513.20L503.22 513.51L500.00 513.62L496.78 513.51L493.60 513.20L490.49 512.68L487.51 511.97L484.69 511.07L482.06 509.99L479.65 508.75L353.21 435.75L351.06 434.36L349.19 432.84L347.63 431.21L346.40 429.49L345.50 427.70L344.96 425.86L344.78 424.00L344.96 422.14L345.50 420.30L346.40 418.51L347.63 416.79L349.19 415.16L351.06 413.64L353.21 412.25L479.65 339.25L482.06 338.01L484.69 336.93L487.51 336.03L490.49 335.32L493.60 334.80L496.78 334.49L500.00 334.38L503.22 334.49L506.40 334.80L509.51 335.32L512.49 336.03L515.31 336.93L517.94 338.01L520.35 339.25L646.79 412.25L648.94 413.64L650.81 415.16L652.37 416.79L653.60 418.51L654.50 420.30L655.04 422.14L655.22 424.00L655.04 425.86L654.50 427.70L653.60 429.49L652.37 431.21L650.81 432.84L648.94 434.36L646.79 435.75Z" fill="url(#n3-top)" stroke="#fff" stroke-width="1.35" />
                      <path d="M507.79 501.50L506.87 501.98L505.86 502.39L504.78 502.73L503.64 503.01L502.45 503.20L501.23 503.32L500.00 503.36L498.77 503.32L497.55 503.20L496.36 503.01L495.22 502.73L494.14 502.39L493.13 501.98L492.21 501.50L365.77 428.50L364.95 427.97L364.23 427.39L363.63 426.76L363.16 426.10L362.82 425.42L362.61 424.71L362.54 424.00L362.61 423.29L362.82 422.58L363.16 421.90L363.63 421.24L364.23 420.61L364.95 420.03L365.77 419.50L492.21 346.50L493.13 346.02L494.14 345.61L495.22 345.27L496.36 344.99L497.55 344.80L498.77 344.68L500.00 344.64L501.23 344.68L502.45 344.80L503.64 344.99L504.78 345.27L505.86 345.61L506.87 346.02L507.79 346.50L634.23 419.50L635.05 420.03L635.77 420.61L636.37 421.24L636.84 421.90L637.18 422.58L637.39 423.29L637.46 424.00L637.39 424.71L637.18 425.42L636.84 426.10L636.37 426.76L635.77 427.39L635.05 427.97L634.23 428.50Z" fill="url(#n3-inlay)" stroke="#C9C3B7" stroke-width="1.35" />
                      <g><g transform="translate(500 424) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42) translate(2.4 2.4)" opacity="0.22" filter="url(#n3-blur-sm)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#6E6556" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#6E6556" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#6E6556" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#6E6556" /></g><g transform="translate(500 424) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#B24C19" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#B24C19" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#B24C19" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#B24C19" /></g><g transform="translate(500 423) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#C3531C" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#C3531C" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#C3531C" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#C3531C" /></g><g transform="translate(500 422) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#D15A1F" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#D15A1F" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#D15A1F" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#D15A1F" /></g><g transform="translate(500 421) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#DC6022" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#DC6022" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#DC6022" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#DC6022" /></g><g transform="translate(500 420) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#E46525" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#E46525" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#E46525" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#E46525" /></g><g transform="translate(500 419) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="#EA6A28" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="#EA6A28" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="#EA6A28" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="#EA6A28" /></g><g transform="translate(500 418) matrix(0.866 0.5 -0.866 0.5 0 0) scale(1.42)"><rect x="-27" y="-27" width="54" height="54" fill="url(#n3-logo-top)" clip-path="url(#n3-mark-clip)" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(0) translate(-25 -25)" fill="none" stroke="#FFE4CE" stroke-width="1" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(90) translate(-25 -25)" fill="none" stroke="#FFE4CE" stroke-width="1" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(180) translate(-25 -25)" fill="none" stroke="#FFE4CE" stroke-width="1" /><path d="M11 0H19A3 3 0 0 1 22 3V11A11 11 0 0 1 11 22H3A3 3 0 0 1 0 19V11A11 11 0 0 1 11 0Z" transform="rotate(270) translate(-25 -25)" fill="none" stroke="#FFE4CE" stroke-width="1" /></g></g>
                    </g>
                  </svg>
                </div>
              </div>
            </div>

            <!-- Floating Stage Cards (Desktop + Mobile Orbit, Revealed On Hover/Tap) -->
            <ul id="stage-cards" aria-label="How ACESD CSE tuition works" class="pointer-events-none absolute inset-0 m-0 block list-none p-0 text-[clamp(11px,3.2cqw,12.5px)] opacity-0 transition-opacity duration-400 sm:text-[clamp(10px,1.7cqw,14px)]">
              <li class="absolute top-[79%] right-0 w-[47%] -translate-y-1/2 sm:top-[61.45%] sm:right-auto sm:left-[71%] sm:w-[29%]">
                <div class="n3-stage-card pointer-events-auto cursor-pointer px-[0.85em] py-[0.7em] leading-tight sm:px-[0.9em] sm:py-[0.8em]" data-stage="0">
                  <div class="flex items-baseline justify-between gap-2">
                    <span class="text-[0.8em] font-medium text-[#74716c] tabular-nums">01</span>
                    <p class="flex-1 text-[1.02em] font-semibold text-[#171717]">CSE Core Foundation</p>
                  </div>
                  <p class="mt-1 text-[0.86em] text-[#74716c]">C / C++ · Data Structures · OOP &amp; DBMS</p>
                </div>
              </li>
              <li class="absolute top-[62%] left-0 w-[47%] -translate-y-1/2 sm:top-[52.05%] sm:left-[-2%] sm:w-[31%]">
                <div class="n3-stage-card pointer-events-auto cursor-pointer px-[0.85em] py-[0.7em] leading-tight sm:px-[0.9em] sm:py-[0.8em]" data-stage="1">
                  <div class="flex items-baseline justify-between gap-2">
                    <span class="text-[0.8em] font-medium text-[#74716c] tabular-nums">02</span>
                    <p class="flex-1 text-[1.02em] font-semibold text-[#171717]">Live &amp; Recorded Tuition</p>
                  </div>
                  <p class="mt-1 text-[0.86em] text-[#74716c]">Daily Doubt Labs · Notes · University Prep</p>
                </div>
              </li>
              <li class="absolute top-[45%] right-0 w-[47%] -translate-y-1/2 sm:top-[42%] sm:right-auto sm:left-[71%] sm:w-[29%]">
                <div class="n3-stage-card pointer-events-auto cursor-pointer px-[0.85em] py-[0.7em] leading-tight sm:px-[0.9em] sm:py-[0.8em]" data-stage="2">
                  <div class="flex items-baseline justify-between gap-2">
                    <span class="text-[0.8em] font-medium text-[#74716c] tabular-nums">03</span>
                    <p class="flex-1 text-[1.02em] font-semibold text-[#171717]">Practical Coding Lab</p>
                    <span class="text-[0.7em] font-semibold tracking-[0.12em] text-[#ff7a2f] uppercase">Core Lab</span>
                  </div>
                  <p class="mt-1 text-[0.86em] text-[#74716c]">DSA Sheets · Full-Stack Apps · AI Workflows</p>
                </div>
              </li>
              <li class="absolute top-[29%] left-0 w-[47%] -translate-y-1/2 sm:top-[32.75%] sm:left-[-2%] sm:w-[31%]">
                <div class="n3-stage-card pointer-events-auto cursor-pointer px-[0.85em] py-[0.7em] leading-tight sm:px-[0.9em] sm:py-[0.8em]" data-stage="3">
                  <div class="flex items-baseline justify-between gap-2">
                    <span class="text-[0.8em] font-medium text-[#74716c] tabular-nums">04</span>
                    <p class="flex-1 text-[1.02em] font-semibold text-[#171717]">Exams &amp; Evaluation</p>
                  </div>
                  <p class="mt-1 text-[0.86em] text-[#74716c]">Proctored Tests · Capstone Viva · A+/A Grades</p>
                </div>
              </li>
              <li class="absolute top-[13%] right-0 w-[47%] -translate-y-1/2 sm:top-[23.35%] sm:right-auto sm:left-[71%] sm:w-[29%]">
                <div class="n3-stage-card pointer-events-auto cursor-pointer px-[0.85em] py-[0.7em] leading-tight sm:px-[0.9em] sm:py-[0.8em]" data-stage="4">
                  <div class="flex items-baseline justify-between gap-2">
                    <span class="text-[0.8em] font-medium text-[#74716c] tabular-nums">05</span>
                    <p class="flex-1 text-[1.02em] font-semibold text-[#171717]">ACESD Certificate</p>
                  </div>
                  <p class="mt-1 text-[0.86em] text-[#74716c]">Reg. E-3864 · Director Signed · Verified ID</p>
                </div>
              </li>
            </ul>
          </div>

          <p id="core-hint" aria-hidden="true" class="pointer-events-none absolute top-[91%] left-1/2 m-0 flex max-w-[92%] -translate-x-1/2 items-center justify-center gap-1.5 text-center text-[12px] leading-snug text-[#74716c] transition-opacity duration-300 sm:top-[84%] sm:text-[12.5px] sm:whitespace-nowrap">
            <i data-lucide="mouse-pointer-2" class="size-3.5 shrink-0 text-[#ff7a2f]"></i>
            <span id="core-hint-text">Hover or tap stack to explore ACESD 5-step CSE pathway</span>
          </p>

          <button
            type="button"
            id="core-trigger"
            aria-expanded="false"
            aria-label="Explore ACESD 5-step CSE learning pathway"
            class="absolute top-[24%] left-[16%] h-[54%] w-[68%] cursor-pointer rounded-[3rem] focus-visible:outline-2 focus-visible:outline-offset-4 lg:top-[30%] lg:left-[22%] lg:h-[44%] lg:w-[56%]"
          ></button>
        </div>
      </div>
    </div>
  </section>
<main>
<section id="courses" class="border-t border-[#d9d6d0] py-14 sm:py-20">
  <div class="mx-auto max-w-360 px-5 sm:px-8 lg:px-14">
    <div class="flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
      <div class="max-w-2xl">
        <p class="inline-flex items-center gap-2 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-3.5 py-1 text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">
          <i data-lucide="book-open" class="size-3.5"></i>
          CSE Online Tuition Batches
        </p>
        <h2 class="mt-3 text-3xl font-medium tracking-[-0.03em] text-[#171717] sm:text-4xl">
          Courses built for CSE semesters, placements &amp; certified mastery
        </h2>
        <p class="mt-2.5 text-sm leading-relaxed text-[#74716c] sm:text-base">
          Every batch includes live interactive classes, lifetime HD recordings, practical coding assignments, and the official ACESD Diploma/Certificate upon assessment.
        </p>
      </div>

      <div class="relative w-full lg:w-76">
        <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-[#74716c]"></i>
        <input
          id="course-search"
          type="search"
          placeholder="Search courses..."
          aria-label="Search CSE courses"
          class="h-10 w-full rounded-full border border-[#d9d6d0] bg-white pr-4 pl-10 text-sm text-[#171717] placeholder:text-[#74716c] focus:border-[#1C5973] focus:outline-none"
        />
      </div>
    </div>

    <div class="mt-6 flex flex-wrap items-center justify-between gap-4">
      <div id="course-categories" class="flex flex-wrap gap-2">
        <button
          type="button"
          data-category="All Courses"
          class="course-cat-btn inline-flex min-h-[38px] cursor-pointer items-center rounded-full border px-3.5 py-1.5 text-xs font-medium transition-colors sm:text-sm border-[#1C5973] bg-[#1C5973] text-white"
        >
          All Courses
        </button>
        <?php foreach ($activeCategories as $cat): ?>
          <button
            type="button"
            data-category="<?= e((string)$cat['slug']) ?>"
            class="course-cat-btn inline-flex min-h-[38px] cursor-pointer items-center rounded-full border px-3.5 py-1.5 text-xs font-medium transition-colors sm:text-sm border-[#d9d6d0] bg-white/80 text-[#171717] hover:border-[#1C5973]/50 hover:bg-white"
          >
            <?= e((string)$cat['name']) ?>
          </button>
        <?php endforeach; ?>
      </div>

      <div class="flex items-center gap-2">
        <span id="course-count-label" class="mr-1 text-xs font-medium text-[#74716c]">
          <?= $courseCount ?> <?= $courseCount === 1 ? 'course' : 'courses' ?>
        </span>
        <button
          type="button"
          id="carousel-prev"
          aria-label="Previous courses"
          class="grid size-9 cursor-pointer place-items-center rounded-full border border-[#d9d6d0] bg-white text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973] disabled:cursor-not-allowed disabled:opacity-40"
        >
          <i data-lucide="chevron-left" class="size-4"></i>
        </button>
        <button
          type="button"
          id="carousel-next"
          aria-label="Next courses"
          class="grid size-9 cursor-pointer place-items-center rounded-full border border-[#d9d6d0] bg-white text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973] disabled:cursor-not-allowed disabled:opacity-40"
        >
          <i data-lucide="chevron-right" class="size-4"></i>
        </button>
      </div>
    </div>

    <div id="courses-empty" class="mt-8 <?= $courseCount > 0 ? 'hidden' : '' ?> rounded-2xl border border-[#d9d6d0] bg-white p-8 text-center">
      <p id="courses-empty-msg" class="text-sm font-medium text-[#171717]">
        <?= $courseCount === 0 ? 'No published courses are currently available.' : 'No courses matched your search.' ?>
      </p>
      <button type="button" id="courses-reset" class="mt-3 <?= $courseCount === 0 ? 'hidden' : '' ?> cursor-pointer rounded-full bg-[#1C5973] px-4 py-2 text-xs font-medium text-white">
        Reset Filters
      </button>
    </div>

    <!-- Responsive Horizontal Carousel (Mobile, Tablet & Desktop) -->
    <div id="courses-carousel" class="mt-7 <?= $courseCount === 0 ? 'hidden' : 'flex gap-4 snap-x snap-mandatory overflow-x-auto pb-3' ?> [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
      <?php foreach ($courseViewItems as $item): ?>
        <article
          data-course-card
          data-category="<?= e($item['category_slug']) ?>"
          data-search="<?= e($item['search_blob']) ?>"
          class="group grid w-[82vw] max-w-[310px] shrink-0 snap-start grid-rows-2 overflow-hidden rounded-2xl border border-[#d9d6d0] bg-white/92 backdrop-blur-xs shadow-[0_4px_16px_-12px_rgba(23,23,23,0.18)] transition-all duration-300 hover:-translate-y-0.5 hover:border-[#1C5973]/45 hover:shadow-[0_14px_28px_-14px_rgba(28,89,115,0.22)] sm:w-[290px] lg:w-[285px]"
        >
          <div class="relative flex h-full min-h-[188px] items-center justify-center overflow-hidden bg-[#142630] p-2">
            <?php if ($item['thumb_url'] !== ''): ?>
              <img
                src="<?= e($item['thumb_url']) ?>"
                alt="<?= e($item['title']) ?>"
                loading="lazy"
                class="size-full object-contain transition-transform duration-500 group-hover:scale-105"
              />
            <?php endif; ?>
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/45 via-transparent to-black/15"></div>
            <?php if ($item['course_code'] !== ''): ?>
              <span class="absolute top-2.5 left-2.5 rounded-full bg-white/92 px-2.5 py-0.5 text-[11px] font-semibold text-[#171717] backdrop-blur-xs">
                <?= e($item['course_code']) ?>
              </span>
            <?php endif; ?>
            <div class="absolute right-2.5 bottom-2 left-2.5 flex items-center justify-between text-[11px] font-medium text-white">
              <span class="inline-flex items-center gap-1 rounded-full bg-[#1C5973]/90 px-2 py-0.5">
                <i data-lucide="award" class="size-3 text-[#ffb07c]"></i>
                Certified
              </span>
            </div>
          </div>

          <div class="flex h-full flex-col justify-between p-3.5">
            <div>
              <div class="flex items-center justify-between gap-2 text-[11px] font-medium text-[#74716c]">
                <span class="truncate"><?= e($item['eligibility'] !== '' ? 'Eligibility: ' . $item['eligibility'] : 'Open Eligibility') ?></span>
                <span class="inline-flex shrink-0 items-center gap-1">
                  <i data-lucide="clock" class="size-3 text-[#ff7a2f]"></i>
                  <?= e($item['duration'] !== '' ? $item['duration'] : 'Flexible') ?>
                </span>
              </div>

              <h3 class="mt-1 line-clamp-2 min-h-[2.4rem] text-sm leading-snug font-semibold text-[#171717]">
                <?= e($item['title']) ?>
              </h3>

              <ul class="mt-1.5 space-y-1 text-xs text-[#4a4845]">
                <?php foreach ($item['bullets'] as $bullet): ?>
                  <li class="flex items-start gap-1.5">
                    <i data-lucide="check-circle-2" class="mt-0.5 size-3.5 shrink-0 text-[#1C5973]"></i>
                    <span class="line-clamp-1"><?= e($bullet) ?></span>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>

            <div>
              <div class="mt-2 flex items-center justify-between border-t border-[#efede7] pt-2 text-[11px] text-[#74716c]">
                <span class="inline-flex items-center gap-1">
                  <i data-lucide="users" class="size-3 text-[#1C5973]"></i>
                  <?= $item['enrolled'] ?> enrolled
                </span>
                <span class="truncate pl-2"><?= e($item['start_date'] !== '' ? $item['start_date'] : 'Active Course') ?></span>
              </div>

              <?php $showCardFees = !empty($item['pricing']['show_fees']); ?>
              <div class="mt-2.5 flex items-center <?= $showCardFees ? 'justify-between' : 'justify-end' ?> gap-2">
                <?php if ($showCardFees): ?>
                <div class="leading-none">
                  <span class="text-base font-semibold tracking-tight text-[#171717] sm:text-lg"><?= e($item['pricing']['payable_formatted']) ?></span>
                  <?php if (!empty($item['pricing']['has_valid_discount']) && $item['pricing']['original_formatted'] !== ''): ?>
                    <span class="ml-1 text-[11px] text-[#74716c] line-through"><?= e($item['pricing']['original_formatted']) ?></span>
                  <?php endif; ?>
                </div>
                <?php endif; ?>
                <div class="flex items-center gap-1.5 <?= $showCardFees ? '' : 'w-full [&>a]:flex-1' ?>">
                  <a
                    href="<?= e(appUrl('syllabus.php?id=' . $item['id'])) ?>"
                    class="inline-flex min-h-[34px] items-center justify-center rounded-full border border-[#d9d6d0] px-3 py-1.5 text-[11px] font-medium text-[#171717] transition-colors hover:border-[#171717]"
                  >
                    Syllabus
                  </a>
                  <a
                    href="<?= e(appUrl('enroll.php?id=' . $item['id'])) ?>"
                    class="inline-flex min-h-[34px] items-center justify-center rounded-full bg-[#ff7a2f] px-3.5 py-1.5 text-[11px] font-semibold text-white transition-colors hover:bg-[#e86920]"
                  >
                    Enroll
                  </a>
                </div>
              </div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<section id="how-it-works" class="border-t border-[#d9d6d0] py-16 sm:py-20">
  <div class="mx-auto max-w-360 px-5 sm:px-8 lg:px-14">
    <div class="max-w-2xl">
      <p class="text-xs font-semibold tracking-[0.14em] text-[#ff7a2f] uppercase">Simple 4-Step Pathway</p>
      <h2 class="mt-2 text-3xl font-medium tracking-[-0.03em] text-[#171717] sm:text-4xl">
        From first line of code to certified CSE graduate
      </h2>
    </div>

    <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
      <div class="flex flex-col justify-between rounded-3xl border border-[#d9d6d0] bg-white/90 p-6 shadow-xs backdrop-blur-xs transition-all duration-300 hover:-translate-y-0.5 hover:border-[#ff7a2f]/50 hover:shadow-[0_14px_28px_-14px_rgba(255,122,47,0.18)]">
        <div>
          <div class="flex items-center justify-between">
            <span class="grid size-11 place-items-center rounded-2xl bg-[#1C5973]/10 text-[#1C5973]">
              <i data-lucide="laptop" class="size-5"></i>
            </span>
            <span class="text-sm font-semibold text-[#74716c] tabular-nums">01</span>
          </div>
          <h3 class="mt-5 text-lg font-semibold text-[#171717]">Choose Your CSE Course &amp; Batch</h3>
          <p class="mt-2 text-sm leading-relaxed text-[#74716c]">Pick from DSA, Full-Stack MERN, Core CSE (OS/DBMS/CN), Python ML, or C/Java tuition with morning or evening live timings.</p>
        </div>
      </div>
      <div class="flex flex-col justify-between rounded-3xl border border-[#d9d6d0] bg-white/90 p-6 shadow-xs backdrop-blur-xs transition-all duration-300 hover:-translate-y-0.5 hover:border-[#ff7a2f]/50 hover:shadow-[0_14px_28px_-14px_rgba(255,122,47,0.18)]">
        <div>
          <div class="flex items-center justify-between">
            <span class="grid size-11 place-items-center rounded-2xl bg-[#1C5973]/10 text-[#1C5973]">
              <i data-lucide="code-2" class="size-5"></i>
            </span>
            <span class="text-sm font-semibold text-[#74716c] tabular-nums">02</span>
          </div>
          <h3 class="mt-5 text-lg font-semibold text-[#171717]">Attend Live Classes &amp; Doubt Labs</h3>
          <p class="mt-2 text-sm leading-relaxed text-[#74716c]">Learn concepts from first principles with live coding, downloadable notes, recorded backups, and 1-on-1 doubt resolution.</p>
        </div>
      </div>
      <div class="flex flex-col justify-between rounded-3xl border border-[#d9d6d0] bg-white/90 p-6 shadow-xs backdrop-blur-xs transition-all duration-300 hover:-translate-y-0.5 hover:border-[#ff7a2f]/50 hover:shadow-[0_14px_28px_-14px_rgba(255,122,47,0.18)]">
        <div>
          <div class="flex items-center justify-between">
            <span class="grid size-11 place-items-center rounded-2xl bg-[#1C5973]/10 text-[#1C5973]">
              <i data-lucide="shield-check" class="size-5"></i>
            </span>
            <span class="text-sm font-semibold text-[#74716c] tabular-nums">03</span>
          </div>
          <h3 class="mt-5 text-lg font-semibold text-[#171717]">Complete Projects &amp; Exam Assessment</h3>
          <p class="mt-2 text-sm leading-relaxed text-[#74716c]">Submit practical assignments, build your capstone project, and take the proctored ACESD evaluation test.</p>
        </div>
      </div>
      <div class="flex flex-col justify-between rounded-3xl border border-[#d9d6d0] bg-white/90 p-6 shadow-xs backdrop-blur-xs transition-all duration-300 hover:-translate-y-0.5 hover:border-[#ff7a2f]/50 hover:shadow-[0_14px_28px_-14px_rgba(255,122,47,0.18)]">
        <div>
          <div class="flex items-center justify-between">
            <span class="grid size-11 place-items-center rounded-2xl bg-[#1C5973]/10 text-[#1C5973]">
              <i data-lucide="award" class="size-5"></i>
            </span>
            <span class="text-sm font-semibold text-[#74716c] tabular-nums">04</span>
          </div>
          <h3 class="mt-5 text-lg font-semibold text-[#171717]">Earn Your ACESD Diploma/Certificate</h3>
          <p class="mt-2 text-sm leading-relaxed text-[#74716c]">Receive your graded (A+/A/B+) certificate issued under Reg. No. E-3864 with a verifiable enrollment number.</p>
        </div>
      </div>
    </div>
  </div>
</section>
<section id="certificate" class="border-t border-[#d9d6d0] bg-white/55 py-10 sm:py-14">
  <div class="mx-auto max-w-360 px-5 sm:px-8 lg:px-14">
    <div class="grid items-center gap-7 lg:grid-cols-[minmax(0,0.82fr)_minmax(0,1.18fr)]">
      <!-- Left: Compact Specimen + Live Name Preview -->
      <div class="mx-auto w-full max-w-[400px] lg:mx-0">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
          <div class="inline-flex rounded-full border border-[#d9d6d0] bg-[#f8f7f3] p-0.5">
            <button
              type="button"
              data-cert-tab="specimen"
              class="cert-tab-btn inline-flex cursor-pointer items-center gap-1 rounded-full bg-[#1C5973] px-3 py-1 text-[11px] font-semibold text-white transition-colors"
            >
              <i data-lucide="file-badge" class="size-3.5"></i>
              Specimen
            </button>
            <button
              type="button"
              data-cert-tab="interactive"
              class="cert-tab-btn inline-flex cursor-pointer items-center gap-1 rounded-full px-3 py-1 text-[11px] font-semibold text-[#171717] transition-colors hover:bg-white"
            >
              <i data-lucide="sparkles" class="size-3.5"></i>
              Try Your Name
            </button>
          </div>
          <span class="text-[11px] font-medium text-[#74716c]">Reg. No.: E-3864</span>
        </div>

        <div id="cert-panel-specimen" class="overflow-hidden rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-2.5 shadow-[0_12px_32px_-20px_rgba(23,23,23,0.28)]">
          <div class="overflow-hidden rounded-xl border border-[#c7d4d8] bg-white">
            <img
              src="<?= e($certAssetUrl) ?>"
              alt="Official ACESD Accreditation Diploma and Certificate Specimen"
              class="mx-auto block max-h-[380px] w-full object-contain"
            />
          </div>
          <div class="mt-2 flex items-center justify-between gap-2 px-1 text-[11px] text-[#74716c]">
            <span class="inline-flex items-center gap-1 font-medium text-[#1C5973]">
              <i data-lucide="badge-check" class="size-3.5"></i>
              Official ACESD Format
            </span>
            <button
              type="button"
              data-cert-tab="interactive"
              class="inline-flex cursor-pointer items-center gap-1 font-semibold text-[#ff7a2f] hover:underline"
            >
              <i data-lucide="eye" class="size-3"></i>
              Preview yours
            </button>
          </div>
        </div>

        <div id="cert-panel-interactive" class="hidden rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-3 shadow-[0_12px_32px_-20px_rgba(23,23,23,0.25)]">
          <div class="mb-3 grid grid-cols-1 gap-2 sm:grid-cols-3">
            <input
              id="cert-name-input"
              type="text"
              value="Aarav Sharma"
              placeholder="Your name"
              aria-label="Student Name"
              class="h-8 w-full rounded-lg border border-[#d9d6d0] bg-white px-2.5 text-xs text-[#171717] focus:border-[#1C5973] focus:outline-none"
            />
            <select
              id="cert-course-select"
              aria-label="CSE Course"
              class="h-8 w-full rounded-lg border border-[#d9d6d0] bg-white px-2 text-xs text-[#171717] focus:border-[#1C5973] focus:outline-none"
            >
              <?php if (!empty($courseViewItems)): ?>
                <?php foreach ($courseViewItems as $ci): ?>
                  <option value="<?= e($ci['title']) ?>"><?= e($ci['title']) ?></option>
                <?php endforeach; ?>
              <?php else: ?>
                <option value="ACESD Certified Course">ACESD Certified Course</option>
              <?php endif; ?>
            </select>
            <select
              id="cert-grade-select"
              aria-label="Grade"
              class="h-8 w-full rounded-lg border border-[#d9d6d0] bg-white px-2 text-xs text-[#171717] focus:border-[#1C5973] focus:outline-none"
            >
              <option value="A+">A+ Grade</option>
              <option value="A">A Grade</option>
              <option value="B+">B+ Grade</option>
            </select>
          </div>

          <div class="relative overflow-hidden rounded-xl border-4 border-double border-[#1c5973] bg-white p-4 text-center shadow-inner">
            <div aria-hidden="true" class="pointer-events-none absolute inset-0 flex items-center justify-center opacity-[0.07]">
              <img src="<?= e($logoAssetUrl) ?>" alt="" class="w-40 object-contain" />
            </div>
            <div class="relative">
              <img src="<?= e($logoAssetUrl) ?>" alt="ACESD Logo" class="mx-auto size-10 object-contain mix-blend-multiply" />
              <div class="mt-1.5 bg-[#1c5973] px-2.5 py-1 text-[11px] font-semibold text-white">
                Association for Computer Education and Skill Development
              </div>
              <p class="mt-1 text-[10px] font-semibold text-[#171717]">संगणक शिक्षा एवं कौशल विकास समिति</p>
              <p class="mt-0.5 text-[9px] leading-tight text-[#4a4845]">
                Registered under Indian Trust Act 1950 Art. 29 · MCA Govt. of India
              </p>
              <div class="mt-2.5 flex justify-between border-y border-[#e5e2dc] py-1.5 text-left text-[10px] font-medium text-[#171717]">
                <span>Reg: E-3864 · Sample Preview</span>
                <span>Nagpur, MH</span>
              </div>
              <p class="mt-2.5 text-sm font-bold tracking-[0.14em] text-[#171717] uppercase">Accreditation</p>
              <p class="mt-1 text-[11px] text-[#3f3e3b]">The Training Institute ACESD has Examined</p>
              <p id="cert-preview-name" class="mt-1 text-lg font-bold tracking-wide text-[#1C5973] uppercase">AARAV SHARMA</p>
              <p class="mt-1 text-[11px] leading-snug text-[#3f3e3b]">
                completed <span id="cert-preview-course" class="font-semibold text-[#171717]"><?= e(!empty($courseViewItems) ? $courseViewItems[0]['title'] : 'ACESD Certified Course') ?></span> with
                <span id="cert-preview-grade" class="font-semibold text-[#1C5973]">A+ Grade</span>.
              </p>
              <div class="mt-3 flex items-center justify-between border-t border-[#e5e2dc] pt-2 text-[10px]">
                <span class="text-[#74716c]">Verified Seal</span>
                <span class="font-semibold text-[#171717]">Director of ACESD</span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Right: Compact Credentials & PHP Record Lookup -->
      <div class="flex flex-col justify-center">
        <p class="inline-flex w-fit items-center gap-1.5 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-3 py-0.5 text-[11px] font-semibold tracking-[0.12em] text-[#1C5973] uppercase">
          <i data-lucide="award" class="size-3.5"></i>
          Accredited Diploma &amp; Certificate
        </p>
        <h2 class="mt-3 text-2xl font-medium tracking-[-0.03em] text-[#171717] sm:text-3xl">
          Recognized CSE certification backed by ACESD
        </h2>
        <p class="mt-2 text-sm leading-relaxed text-[#74716c]">
          Complete your CSE online tuition batch and clear the practical assessment to earn an official graded ACESD Diploma/Certificate with a unique enrollment number.
        </p>

        <div class="mt-4 grid gap-2.5 sm:grid-cols-2">
          <div class="flex items-start gap-2.5 rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/85 p-3 backdrop-blur-xs transition-all duration-300 hover:border-[#ff7a2f]/45 hover:bg-white">
            <i data-lucide="shield-check" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
            <div>
              <h3 class="text-xs font-semibold text-[#171717]">Govt. Registered Trust</h3>
              <p class="mt-0.5 text-[11px] leading-snug text-[#74716c]">Registered under Indian Trust Act 1950 Art. 29 &amp; MCA Govt. of India.</p>
            </div>
          </div>
          <div class="flex items-start gap-2.5 rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/85 p-3 backdrop-blur-xs transition-all duration-300 hover:border-[#ff7a2f]/45 hover:bg-white">
            <i data-lucide="badge-check" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
            <div>
              <h3 class="text-xs font-semibold text-[#171717]">Performance Grading</h3>
              <p class="mt-0.5 text-[11px] leading-snug text-[#74716c]">Evaluated on A+, A, B+, B, C+, C scale via exams &amp; viva.</p>
            </div>
          </div>
          <div class="flex items-start gap-2.5 rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/85 p-3 backdrop-blur-xs transition-all duration-300 hover:border-[#ff7a2f]/45 hover:bg-white">
            <i data-lucide="map-pin" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
            <div>
              <h3 class="text-xs font-semibold text-[#171717]">Nagpur Headquartered</h3>
              <p class="mt-0.5 text-[11px] leading-snug text-[#74716c]">Official examination &amp; issuance from Nagpur, Maharashtra.</p>
            </div>
          </div>
          <div class="flex items-start gap-2.5 rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/85 p-3 backdrop-blur-xs transition-all duration-300 hover:border-[#ff7a2f]/45 hover:bg-white">
            <i data-lucide="check-circle-2" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
            <div>
              <h3 class="text-xs font-semibold text-[#171717]">Placement Ready</h3>
              <p class="mt-0.5 text-[11px] leading-snug text-[#74716c]">Valid for B.Tech/BCA internship credits &amp; technical resumes.</p>
            </div>
          </div>
        </div>

        <div id="verify" class="mt-4 flex flex-col gap-3 rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3] p-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h3 class="text-sm font-semibold text-[#171717]">Verify an Issued ACESD Certificate</h3>
            <p class="mt-0.5 text-xs text-[#74716c]">
              Authenticate official certificates by Certificate ID, Student ID, Enrollment No., or Registration No.
            </p>
          </div>
          <a
            href="<?= e(appUrl('verify-certificate.php')) ?>"
            class="n3-flip inline-flex h-10 shrink-0 items-center justify-center rounded-full bg-[#1C5973] px-5 text-xs font-semibold text-white transition-colors hover:bg-[#144257]"
          >
            <span class="n3-flip-box">
              <span class="n3-flip-face gap-2">Verify Certificate <i data-lucide="arrow-right" class="size-3.5"></i></span>
              <span aria-hidden="true" class="n3-flip-face n3-flip-back gap-2">Verify Certificate <i data-lucide="arrow-right" class="size-3.5"></i></span>
            </span>
          </a>
        </div>
      </div>
    </div>
  </div>
</section>

<section id="governance" aria-labelledby="governance-title" class="border-t border-[#d9d6d0] py-8 sm:py-12">
  <div class="mx-auto max-w-360 px-5 sm:px-8 lg:px-14">

    <!-- Section Masthead: Title + Institutional Identity -->
    <div class="flex flex-col gap-3 border-b border-[#d9d6d0] pb-5 lg:flex-row lg:items-end lg:justify-between lg:gap-10">
      <div class="max-w-2xl">
        <p class="inline-flex items-center gap-2 text-[11px] font-semibold tracking-[0.16em] text-[#1C5973] uppercase">
          <span aria-hidden="true" class="h-px w-7 bg-[#ff7a2f]"></span>
          <i data-lucide="building-2" class="size-3.5"></i>
          Academic Heritage &amp; Institutional Governance
        </p>
        <h2 id="governance-title" class="mt-2 text-2xl leading-tight font-medium tracking-[-0.02em] text-[#171717] sm:text-3xl">
          Statutory trust governance &amp; rigorous engineering standards
        </h2>
      </div>
      <p class="max-w-xl text-[13px] leading-relaxed text-[#74716c] sm:text-sm lg:border-l lg:border-[#d9d6d0] lg:pl-6">
        Association for Computer Education and Skill Development (<span class="font-medium text-[#171717]">संगणक शिक्षा एवं कौशल विकास समिति</span>) is governed as a registered educational trust dedicated to structured, verifiable Computer Science &amp; Engineering education.
      </p>
    </div>

    <!-- Institutional Pillars: Single Divided Strip -->
    <div class="mt-4 grid divide-y divide-[#e9e6de] overflow-hidden rounded-2xl border border-[#d9d6d0] bg-white/90 shadow-xs backdrop-blur-xs sm:grid-cols-3 sm:divide-x sm:divide-y-0">
      <div class="flex items-start gap-3 p-3.5 transition-colors duration-300 hover:bg-[#f8f7f3] sm:p-4">
        <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#1C5973]/10 text-[#1C5973]">
          <i data-lucide="shield-check" class="size-4.5"></i>
        </span>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <h3 class="text-sm font-semibold text-[#171717]">Statutory Trust Mandate</h3>
            <span class="hidden rounded-full bg-[#1C5973]/8 px-2 py-px text-[10px] font-semibold whitespace-nowrap text-[#1C5973] min-[480px]:inline-flex">Reg. No. E-3864</span>
          </div>
          <p class="mt-1 text-xs leading-snug text-[#74716c]">
            Registered under the Indian Trust Act 1950 (Article 29) and incorporated under the Ministry of Corporate Affairs (MCA), Govt. of India.
          </p>
        </div>
      </div>

      <div class="flex items-start gap-3 p-3.5 transition-colors duration-300 hover:bg-[#f8f7f3] sm:p-4">
        <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#ff7a2f]/12 text-[#ff7a2f]">
          <i data-lucide="map-pin" class="size-4.5"></i>
        </span>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <h3 class="text-sm font-semibold text-[#171717]">Centralised Heritage &amp; Reach</h3>
            <span class="hidden rounded-full bg-[#f8f7f3] px-2 py-px text-[10px] font-semibold whitespace-nowrap text-[#74716c] min-[480px]:inline-flex">Nagpur, MH</span>
          </div>
          <p class="mt-1 text-xs leading-snug text-[#74716c]">
            Headquartered in Nagpur, Maharashtra, governing live nationwide online CSE tuition cohorts alongside authorised regional offices and centres.
          </p>
        </div>
      </div>

      <div class="flex items-start gap-3 p-3.5 transition-colors duration-300 hover:bg-[#f8f7f3] sm:p-4">
        <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#1C5973]/10 text-[#1C5973]">
          <i data-lucide="badge-check" class="size-4.5"></i>
        </span>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <h3 class="text-sm font-semibold text-[#171717]">Accountable Credential Audit</h3>
            <span class="hidden rounded-full bg-[#f8f7f3] px-2 py-px text-[10px] font-semibold whitespace-nowrap text-[#1C5973] min-[480px]:inline-flex">Public Registry</span>
          </div>
          <p class="mt-1 text-xs leading-snug text-[#74716c]">
            Every diploma and certificate binds a permanent Registration No., Enrollment No., Student ID, and QR-linked Certificate ID in our verification ledger.
          </p>
        </div>
      </div>
    </div>

    <!-- Central Academic Directorate & Academic & Industry Standards -->
    <div class="mt-4 grid gap-4 lg:grid-cols-2">
      <!-- Central Academic Directorate -->
      <article class="rounded-2xl border border-[#d9d6d0] bg-white/90 p-4 shadow-xs backdrop-blur-xs transition-colors duration-300 hover:border-[#1C5973]/45 sm:p-5">
        <div class="flex items-center gap-3 border-b border-[#efede7] pb-3.5">
          <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-[#1C5973] text-white shadow-xs">
            <i data-lucide="book-open" class="size-4.5"></i>
          </span>
          <div class="min-w-0 flex-1">
            <p class="text-[10px] font-semibold tracking-[0.12em] text-[#1C5973] uppercase">Academic Governance</p>
            <h3 class="text-base font-semibold text-[#171717] sm:text-lg">Central Academic Directorate</h3>
          </div>
          <span class="hidden shrink-0 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-2.5 py-0.5 text-[10px] font-semibold whitespace-nowrap text-[#1C5973] sm:inline-flex">
            Directorate Oversight
          </span>
        </div>

        <p class="mt-3 text-xs leading-relaxed text-[#74716c] sm:text-[13px]">
          The Central Academic Directorate sets curriculum policy, mentor review protocols, examination scheduling, and official credential authentication across every <?= e($siteName) ?> batch.
        </p>

        <ul class="mt-3 grid gap-2 text-xs leading-snug text-[#4a4845] sm:text-[13px]">
          <li class="flex items-start gap-2">
            <i data-lucide="check-circle-2" class="mt-px size-4 shrink-0 text-[#1C5973]"></i>
            <span><strong class="font-semibold text-[#171717]">Curriculum &amp; Syllabus Board:</strong> Standardises structured module outlines, coding assignments, and downloadable official syllabuses per track.</span>
          </li>
          <li class="flex items-start gap-2">
            <i data-lucide="check-circle-2" class="mt-px size-4 shrink-0 text-[#1C5973]"></i>
            <span><strong class="font-semibold text-[#171717]">Examination &amp; Evaluation Cell:</strong> Conducts proctored assessments, practical evaluations, and viva grading strictly on the <strong class="font-semibold text-[#171717]">A+ to C</strong> performance scale.</span>
          </li>
          <li class="flex items-start gap-2">
            <i data-lucide="check-circle-2" class="mt-px size-4 shrink-0 text-[#1C5973]"></i>
            <span><strong class="font-semibold text-[#171717]">Signatory &amp; Issuance Control:</strong> Validates final student progress before issuing sealed transcripts endorsed by the Director of ACESD.</span>
          </li>
        </ul>
      </article>

      <!-- Academic & Industry Standards -->
      <article class="rounded-2xl border border-[#d9d6d0] bg-white/90 p-4 shadow-xs backdrop-blur-xs transition-colors duration-300 hover:border-[#ff7a2f]/45 sm:p-5">
        <div class="flex items-center gap-3 border-b border-[#efede7] pb-3.5">
          <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-[#ff7a2f] text-white shadow-xs">
            <i data-lucide="code-2" class="size-4.5"></i>
          </span>
          <div class="min-w-0 flex-1">
            <p class="text-[10px] font-semibold tracking-[0.12em] text-[#c25418] uppercase">Benchmark &amp; Outcomes</p>
            <h3 class="text-base font-semibold text-[#171717] sm:text-lg">Academic &amp; Industry Standards</h3>
          </div>
          <span class="hidden shrink-0 rounded-full border border-[#ff7a2f]/25 bg-[#ff7a2f]/10 px-2.5 py-0.5 text-[10px] font-semibold whitespace-nowrap text-[#c25418] sm:inline-flex">
            Engineering Aligned
          </span>
        </div>

        <p class="mt-3 text-xs leading-relaxed text-[#74716c] sm:text-[13px]">
          Every course aligns university semester theory for B.Tech, BCA, MCA &amp; Diploma students with hands-on software engineering expectations.
        </p>

        <ul class="mt-3 grid gap-2 text-xs leading-snug text-[#4a4845] sm:text-[13px]">
          <li class="flex items-start gap-2">
            <i data-lucide="check-circle-2" class="mt-px size-4 shrink-0 text-[#ff7a2f]"></i>
            <span><strong class="font-semibold text-[#171717]">Core CSE Depth:</strong> Balances Operating Systems, DBMS, Computer Networks, and OOP alongside Data Structures, Algorithms, Java, C++, and Python.</span>
          </li>
          <li class="flex items-start gap-2">
            <i data-lucide="check-circle-2" class="mt-px size-4 shrink-0 text-[#ff7a2f]"></i>
            <span><strong class="font-semibold text-[#171717]">Practical &amp; Capstone Rigour:</strong> Mandates supervised lab coding, code-quality checkpoints, and applied system builds instead of rote theory alone.</span>
          </li>
          <li class="flex items-start gap-2">
            <i data-lucide="check-circle-2" class="mt-px size-4 shrink-0 text-[#ff7a2f]"></i>
            <span><strong class="font-semibold text-[#171717]">Employer &amp; Academic Portability:</strong> Produces clean technical portfolios and publicly verifiable ACESD credentials accepted for internships and placements.</span>
          </li>
        </ul>
      </article>
    </div>

    <!-- Key Institutional Facts: Single-Line Assurance Strip -->
    <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 rounded-2xl border border-[#d9d6d0] bg-[#1C5973] px-4 py-3.5 text-white shadow-xs sm:px-5 lg:flex lg:flex-wrap lg:items-center lg:gap-x-6 lg:gap-y-2">
      <div class="flex items-start gap-2">
        <i data-lucide="shield-check" class="mt-px size-4 shrink-0 text-[#ffb07c]"></i>
        <div class="min-w-0">
          <dt class="text-[10px] font-medium tracking-wide text-white/70 uppercase">Registration</dt>
          <dd class="text-xs leading-tight font-semibold lg:whitespace-nowrap">Reg. No. E-3864</dd>
        </div>
      </div>
      <div class="flex items-start gap-2">
        <i data-lucide="file-text" class="mt-px size-4 shrink-0 text-[#ffb07c]"></i>
        <div class="min-w-0">
          <dt class="text-[10px] font-medium tracking-wide text-white/70 uppercase">Legal Framework</dt>
          <dd class="text-xs leading-tight font-semibold lg:whitespace-nowrap">Indian Trust Act 1950 · Art. 29</dd>
        </div>
      </div>
      <div class="flex items-start gap-2">
        <i data-lucide="building-2" class="mt-px size-4 shrink-0 text-[#ffb07c]"></i>
        <div class="min-w-0">
          <dt class="text-[10px] font-medium tracking-wide text-white/70 uppercase">Incorporated</dt>
          <dd class="text-xs leading-tight font-semibold lg:whitespace-nowrap">MCA, Govt. of India</dd>
        </div>
      </div>
      <div class="flex items-start gap-2">
        <i data-lucide="map-pin" class="mt-px size-4 shrink-0 text-[#ffb07c]"></i>
        <div class="min-w-0">
          <dt class="text-[10px] font-medium tracking-wide text-white/70 uppercase">Headquarters</dt>
          <dd class="text-xs leading-tight font-semibold lg:whitespace-nowrap">Nagpur, Maharashtra</dd>
        </div>
      </div>
      <div class="flex items-start gap-2">
        <i data-lucide="file-badge" class="mt-px size-4 shrink-0 text-[#ffb07c]"></i>
        <div class="min-w-0">
          <dt class="text-[10px] font-medium tracking-wide text-white/70 uppercase">Credentials</dt>
          <dd class="text-xs leading-tight font-semibold lg:whitespace-nowrap">QR-Verified Registry</dd>
        </div>
      </div>
      <a href="<?= e(appUrl('verify-certificate.php')) ?>" class="col-span-2 inline-flex items-center justify-center gap-1.5 rounded-full bg-white/12 px-3.5 py-1.5 text-xs font-semibold whitespace-nowrap text-white transition-colors hover:bg-white/20 lg:col-span-1 lg:ml-auto lg:justify-start">
        Verify Certificate <i data-lucide="arrow-right" class="size-3.5"></i>
      </a>
    </dl>
  </div>
</section>

<section id="contact" aria-labelledby="contact-title" class="border-t border-[#d9d6d0] py-8 sm:py-12">
  <div class="mx-auto max-w-360 px-5 sm:px-8 lg:px-14">

    <!-- Section Masthead: Title + Admissions Summary -->
    <div class="flex flex-col gap-3 border-b border-[#d9d6d0] pb-5 lg:flex-row lg:items-end lg:justify-between lg:gap-10">
      <div class="max-w-2xl">
        <p class="inline-flex items-center gap-2 text-[11px] font-semibold tracking-[0.16em] text-[#c25418] uppercase">
          <span aria-hidden="true" class="h-px w-7 bg-[#ff7a2f]"></span>
          <i data-lucide="phone" class="size-3.5"></i>
          Contact &amp; Admissions Desk
        </p>
        <h2 id="contact-title" class="mt-2 text-2xl leading-tight font-medium tracking-[-0.02em] text-[#171717] sm:text-3xl">
          Questions about CSE batches, syllabus, or centres?
        </h2>
      </div>
      <p class="max-w-xl text-[13px] leading-relaxed text-[#74716c] sm:text-sm lg:border-l lg:border-[#d9d6d0] lg:pl-6">
        Connect directly with the <?= e($siteName) ?> academic desk for batch timings, fee details, or authorised examination centre guidance.
      </p>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,0.92fr)_minmax(0,1.08fr)]">
      <!-- Left: Official Contact Details & Centres -->
      <div class="flex flex-col gap-4">
        <div class="rounded-2xl border border-[#d9d6d0] bg-white/90 p-4 shadow-xs backdrop-blur-xs transition-colors duration-300 hover:border-[#ff7a2f]/45 sm:p-5">
          <div class="flex items-center gap-3 border-b border-[#efede7] pb-3.5">
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#1C5973]/10 text-[#1C5973] sm:size-10">
              <i data-lucide="building-2" class="size-4.5"></i>
            </span>
            <div class="min-w-0 flex-1">
              <h3 class="text-base font-semibold text-[#171717]"><?= e($siteName) ?> Head Office</h3>
              <p class="text-[11px] text-[#74716c]">Official Academic &amp; Examination Desk</p>
            </div>
            <span class="hidden shrink-0 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-2.5 py-0.5 text-[10px] font-semibold whitespace-nowrap text-[#1C5973] min-[480px]:inline-flex">
              Reg. E-3864
            </span>
          </div>

          <dl class="mt-3 grid gap-2.5 text-[13px] sm:grid-cols-2">
            <div class="flex items-start gap-2.5 sm:col-span-2">
              <i data-lucide="map-pin" class="mt-px size-4 shrink-0 text-[#ff7a2f]"></i>
              <div class="min-w-0">
                <dt class="text-[11px] font-medium text-[#74716c]">Address</dt>
                <dd class="mt-px leading-snug text-[#171717]">
                  <?= e($contactAddress !== '' ? $contactAddress : 'Nagpur, Maharashtra · Registered under Indian Trust Act 1950 Art. 29 & MCA Govt. of India') ?>
                </dd>
              </div>
            </div>

            <?php if ($contactMobile !== ''): ?>
            <div class="flex items-start gap-2.5">
              <i data-lucide="phone" class="mt-px size-4 shrink-0 text-[#1C5973]"></i>
              <div class="min-w-0">
                <dt class="text-[11px] font-medium text-[#74716c]">Phone / Helpline</dt>
                <dd class="mt-px">
                  <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $contactMobile)) ?>" class="font-medium text-[#171717] transition-colors hover:text-[#1C5973]">
                    <?= e($contactMobile) ?>
                  </a>
                </dd>
              </div>
            </div>
            <?php endif; ?>

            <?php if ($contactEmail !== ''): ?>
            <div class="flex items-start gap-2.5">
              <i data-lucide="mail" class="mt-px size-4 shrink-0 text-[#1C5973]"></i>
              <div class="min-w-0">
                <dt class="text-[11px] font-medium text-[#74716c]">Official Email</dt>
                <dd class="mt-px">
                  <a href="mailto:<?= e($contactEmail) ?>" class="font-medium break-all text-[#171717] transition-colors hover:text-[#1C5973]">
                    <?= e($contactEmail) ?>
                  </a>
                </dd>
              </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($contactSites)): ?>
            <div class="flex items-start gap-2.5">
              <i data-lucide="globe" class="mt-px size-4 shrink-0 text-[#1C5973]"></i>
              <div class="min-w-0">
                <dt class="text-[11px] font-medium text-[#74716c]">Official Portal</dt>
                <dd class="mt-px flex flex-wrap gap-x-3 gap-y-1">
                  <?php foreach ($contactSites as $siteUrl): ?>
                    <a href="<?= e($siteUrl) ?>" target="_blank" rel="noopener noreferrer" class="font-medium text-[#1C5973] underline-offset-2 hover:underline">
                      <?= e(preg_replace('#^https?://#i', '', $siteUrl)) ?>
                    </a>
                  <?php endforeach; ?>
                </dd>
              </div>
            </div>
            <?php endif; ?>

            <div class="flex items-start gap-2.5">
              <i data-lucide="clock" class="mt-px size-4 shrink-0 text-[#ff7a2f]"></i>
              <div class="min-w-0">
                <dt class="text-[11px] font-medium text-[#74716c]">Counselling Hours</dt>
                <dd class="mt-px leading-snug text-[#171717]">Mon – Sat · 10:00 AM – 7:00 PM IST</dd>
              </div>
            </div>
          </dl>
        </div>

        <?php if (!empty($activeCentres)): ?>
        <div class="rounded-2xl border border-[#d9d6d0] bg-white/90 p-4 shadow-xs backdrop-blur-xs">
          <div class="mb-2.5 flex items-center justify-between gap-2">
            <h3 class="text-sm font-semibold text-[#171717]">Official Offices &amp; Authorised Centres</h3>
            <span class="shrink-0 rounded-full bg-[#f8f7f3] px-2 py-px text-[10px] font-semibold whitespace-nowrap text-[#74716c]"><?= count($activeCentres) ?> active</span>
          </div>
          <div class="grid gap-2 sm:grid-cols-2">
            <?php foreach ($activeCentres as $ce):
              $isOffice = ($ce['centre_type'] ?? '') === 'enrollment_office';
            ?>
            <div class="rounded-xl border border-[#e5e2dc] bg-[#f8f7f3]/80 p-3 transition-colors hover:border-[#1C5973]/40 hover:bg-white">
              <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                <p class="text-xs font-semibold text-[#171717]"><?= e((string)$ce['centre_name']) ?></p>
                <span class="rounded-full px-1.5 py-px text-[10px] font-semibold whitespace-nowrap <?= $isOffice ? 'bg-[#1C5973]/10 text-[#1C5973]' : 'bg-[#ff7a2f]/12 text-[#c25418]' ?>">
                  <?= $isOffice ? 'Enrollment Office' : 'Authorised Centre' ?>
                </span>
              </div>
              <p class="mt-1 text-[11px] leading-snug text-[#74716c]">
                <?= e((string)$ce['address_line']) ?>, <?= e((string)$ce['city']) ?>, <?= e((string)$ce['state']) ?> – <?= e((string)$ce['pincode']) ?>
              </p>
              <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px]">
                <?php if (!empty($ce['phone'])): ?>
                  <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string)$ce['phone'])) ?>" class="inline-flex items-center gap-1 font-medium text-[#1C5973] hover:underline">
                    <i data-lucide="phone" class="size-3"></i>
                    <?= e((string)$ce['phone']) ?>
                  </a>
                <?php endif; ?>
                <?php if (!empty($ce['google_map_url'])): ?>
                  <a href="<?= e((string)$ce['google_map_url']) ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 font-medium text-[#ff7a2f] hover:underline">
                    <i data-lucide="map-pin" class="size-3"></i>
                    View Map
                  </a>
                <?php endif; ?>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php else: ?>
        <div class="flex flex-col justify-between gap-3 rounded-2xl border border-[#d9d6d0] bg-white/90 p-4 shadow-xs backdrop-blur-xs sm:flex-row sm:items-center">
          <div class="flex items-start gap-3">
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#ff7a2f]/12 text-[#ff7a2f]">
              <i data-lucide="laptop" class="size-4.5"></i>
            </span>
            <div>
              <h3 class="text-sm font-semibold text-[#171717]">Live Online CSE Batches Across India</h3>
              <p class="mt-0.5 text-xs leading-snug text-[#74716c]">Attend live coding tuition &amp; proctored assessments from anywhere.</p>
            </div>
          </div>
          <a
            href="<?= e(appUrl('enroll.php')) ?>"
            class="inline-flex shrink-0 items-center gap-1.5 self-start rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 py-1.5 text-xs font-semibold whitespace-nowrap text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973] sm:self-center"
          >
            Direct Enroll <i data-lucide="arrow-right" class="size-3.5"></i>
          </a>
        </div>
        <?php endif; ?>
      </div>

      <!-- Right: Quick Inquiry / Callback Form -->
      <div class="rounded-2xl border border-[#d9d6d0] bg-white/92 p-4 shadow-xs backdrop-blur-xs sm:p-5">
        <div class="flex items-start justify-between gap-3 border-b border-[#efede7] pb-3.5">
          <div class="min-w-0">
            <h3 class="text-base font-semibold text-[#171717] sm:text-lg">Request a Callback or Batch Inquiry</h3>
            <p class="mt-1 text-xs leading-snug text-[#74716c]">Submit your details and our admissions team will share batch schedules &amp; syllabus info.</p>
          </div>
          <span class="hidden shrink-0 rounded-full bg-[#f8f7f3] px-2.5 py-0.5 text-[10px] font-semibold whitespace-nowrap text-[#74716c] sm:inline-flex">
            Fast Response
          </span>
        </div>

        <?php if (!empty($courseViewItems)): ?>
        <form id="contact-inquiry-form" novalidate class="mt-4 space-y-3.5">
          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label for="contact-full-name" class="block text-xs font-semibold text-[#171717]">Full Name <span class="text-[#ff7a2f]">*</span></label>
              <input
                id="contact-full-name"
                type="text"
                required
                autocomplete="name"
                placeholder="e.g. Aarav Sharma"
                class="mt-1.5 h-10 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/70 px-3.5 text-sm text-[#171717] placeholder:text-[#74716c]/70 focus:border-[#1C5973] focus:bg-white focus:outline-none"
              />
            </div>
            <div>
              <label for="contact-mobile" class="block text-xs font-semibold text-[#171717]">Mobile Number <span class="text-[#ff7a2f]">*</span></label>
              <input
                id="contact-mobile"
                type="tel"
                required
                autocomplete="tel"
                inputmode="numeric"
                placeholder="10-digit mobile number"
                class="mt-1.5 h-10 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/70 px-3.5 text-sm text-[#171717] placeholder:text-[#74716c]/70 focus:border-[#1C5973] focus:bg-white focus:outline-none"
              />
            </div>
          </div>

          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label for="contact-email" class="block text-xs font-semibold text-[#171717]">Email Address <span class="text-[#ff7a2f]">*</span></label>
              <input
                id="contact-email"
                type="email"
                required
                autocomplete="email"
                placeholder="student@college.edu"
                class="mt-1.5 h-10 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/70 px-3.5 text-sm text-[#171717] placeholder:text-[#74716c]/70 focus:border-[#1C5973] focus:bg-white focus:outline-none"
              />
            </div>
            <div>
              <label for="contact-course-id" class="block text-xs font-semibold text-[#171717]">Course / Batch Interest <span class="text-[#ff7a2f]">*</span></label>
              <select
                id="contact-course-id"
                required
                class="mt-1.5 h-10 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/70 px-3 text-sm text-[#171717] focus:border-[#1C5973] focus:bg-white focus:outline-none"
              >
                <?php foreach ($courseViewItems as $ci): ?>
                  <option value="<?= (int)$ci['id'] ?>"><?= e($ci['title']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div>
            <label for="contact-message" class="block text-xs font-semibold text-[#171717]">City &amp; Question / Preferred Batch Timing</label>
            <textarea
              id="contact-message"
              rows="3"
              maxlength="480"
              placeholder="Share your city, college/semester, preferred morning or evening batch, or any question..."
              class="mt-1.5 w-full rounded-xl border border-[#d9d6d0] bg-[#f8f7f3]/70 px-3.5 py-2 text-sm text-[#171717] placeholder:text-[#74716c]/70 focus:border-[#1C5973] focus:bg-white focus:outline-none"
            ></textarea>
          </div>

          <p id="contact-form-status" role="alert" class="hidden rounded-xl bg-[#f8f7f3] px-3.5 py-2 text-xs font-medium"></p>

          <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-[11px] leading-snug text-[#74716c]">Generates an official admissions reference ID immediately.</p>
            <button
              type="submit"
              id="contact-submit-btn"
              class="n3-flip inline-flex h-10 cursor-pointer items-center justify-center rounded-full bg-[#1C5973] px-5 text-[13px] font-medium text-white shadow-xs transition-colors hover:bg-[#144257] disabled:cursor-not-allowed disabled:opacity-60"
            >
              <span class="n3-flip-box">
                <span class="n3-flip-face gap-2"><span id="contact-submit-label">Send Inquiry</span> <i data-lucide="arrow-right" class="size-4"></i></span>
                <span aria-hidden="true" class="n3-flip-face n3-flip-back gap-2">Send Inquiry <i data-lucide="arrow-right" class="size-4"></i></span>
              </span>
            </button>
          </div>
        </form>

        <div id="contact-success-box" class="mt-4 hidden rounded-2xl border border-[#1C5973]/25 bg-[#f8f7f3] p-4 text-center">
          <span class="mx-auto grid size-10 place-items-center rounded-full bg-[#1C5973]/10 text-[#1C5973]">
            <i data-lucide="check-circle-2" class="size-5"></i>
          </span>
          <h4 class="mt-2 text-sm font-semibold text-[#171717] sm:text-base">Inquiry Received</h4>
          <p class="mt-1 text-xs text-[#74716c]">
            Your admissions reference number is
            <strong id="contact-success-ref" class="font-mono text-[#1C5973]"></strong>.
            Our team will follow up shortly.
          </p>
          <button
            type="button"
            id="contact-reset-btn"
            class="mt-3 inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-white px-4 py-1.5 text-xs font-semibold text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]"
          >
            Send Another Inquiry
          </button>
        </div>
        <?php else: ?>
        <div class="mt-4 rounded-xl border border-dashed border-[#d9d6d0] bg-[#f8f7f3] p-4 text-[13px] leading-relaxed text-[#74716c]">
          Course inquiry submissions open automatically as soon as batches are published. In the meantime, please reach out using the official head office details on the left.
        </div>
        <?php endif; ?>
      </div>
    </div>

    <?php
      $mapQuery    = $contactAddress !== '' ? $contactAddress : 'Nagpur, Maharashtra, India';
      $mapEmbedUrl = 'https://www.google.com/maps?q=' . rawurlencode($mapQuery) . '&output=embed';
      $mapExtUrl   = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($mapQuery);
    ?>
    <div class="mt-4 rounded-2xl border border-[#d9d6d0] bg-white/92 p-3.5 shadow-xs backdrop-blur-xs sm:p-4">
      <div class="mb-2.5 flex flex-wrap items-center justify-between gap-2.5 px-0.5 sm:px-1">
        <div class="flex min-w-0 items-center gap-2.5">
          <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#ff7a2f]/12 text-[#ff7a2f]">
            <i data-lucide="map-pin" class="size-4.5"></i>
          </span>
          <div class="min-w-0">
            <h3 class="text-sm leading-tight font-semibold text-[#171717] sm:text-base"><?= e($siteName) ?> Head Office &amp; Jurisdiction Map</h3>
            <p class="text-[11px] leading-tight text-[#74716c]"><?= e($mapQuery) ?></p>
          </div>
        </div>
        <a
          href="<?= e($mapExtUrl) ?>"
          target="_blank"
          rel="noopener noreferrer"
          class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-3 py-1.5 text-[11px] font-semibold whitespace-nowrap text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]"
        >
          <i data-lucide="globe" class="size-3 text-[#1C5973]"></i>
          Open in Google Maps
          <i data-lucide="arrow-right" class="size-3"></i>
        </a>
      </div>

      <div class="overflow-hidden rounded-xl border border-[#d9d6d0] bg-[#efede7]">
        <iframe
          title="<?= e($siteName) ?> Head Office Map — <?= e($mapQuery) ?>"
          src="<?= e($mapEmbedUrl) ?>"
          loading="lazy"
          referrerpolicy="no-referrer-when-downgrade"
          allowfullscreen
          class="block h-[220px] w-full border-0 sm:h-[260px] lg:h-[280px]"
        ></iframe>
      </div>
    </div>
  </div>
</section>

</main>
</div>
<?php require INCLUDES_PATH . '/public_footer.php'; ?>
  </body>
</html>
