<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';
require_once INCLUDES_PATH . '/course_card.php';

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

$courseViewItems = buildCourseCardItems($activeCourses);
?>
<!doctype html>
<html lang="en"<?= function_exists('getPublicThemeAttr') ? getPublicThemeAttr() : '' ?>>
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" type="image/jpeg" href="<?= e($logoAssetUrl) ?>" />
    <title><?= e($siteName) ?> — CSE Online Tuition &amp; Accredited Certification</title>
    <meta name="description" content="Online Computer Science tuition batches, practical labs, full syllabuses, and verifiable certification from ACESD (Reg. No. E-3864)." />
    <link rel="canonical" href="<?= e(appFullUrl('')) ?>" />
    <meta name="theme-color" content="#0B1F3A" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  </head>
  <body class="min-h-screen bg-[#f4f7fb] text-[#0f172a] antialiased">
    <div class="n3-root acesd-home-shell relative isolate w-full overflow-x-clip">
      <?php require INCLUDES_PATH . '/public_header.php'; ?>

      <!-- ══════════════════════════════════════════════════════════════
           HERO — Modern Executive Authority + Embedded Digital Verifier
           ══════════════════════════════════════════════════════════════ -->
      <section id="top" aria-labelledby="n3-title" class="acesd-hero-modern relative overflow-x-clip border-b border-slate-200/80">
        <div aria-hidden="true" class="acesd-hero-mesh pointer-events-none absolute inset-0 -z-10"></div>

        <div class="n3-frame mx-auto max-w-360 py-6 sm:py-10 lg:py-14 xl:py-16">
          <div class="grid items-center gap-6 lg:grid-cols-12 lg:gap-10 xl:gap-14">

            <!-- Left Column: Brand Authority, Headline, CTAs & Live Stats -->
            <div class="min-w-0 lg:col-span-7">
              <p class="inline-flex max-w-full items-center gap-2 rounded-full border border-[#0B1F3A]/12 bg-white/90 px-3 py-1 text-[11px] font-semibold tracking-[0.08em] text-[#0B1F3A] uppercase shadow-2xs sm:px-3.5 sm:text-xs">
                <span aria-hidden="true" class="size-2 shrink-0 rounded-full bg-[#16A34A] shadow-[0_0_0_3px_rgba(22,163,74,0.18)]"></span>
                <span class="truncate"><?= e($heroBadge !== '' ? $heroBadge : 'Reg. No. E-3864 · MCA Govt. of India') ?></span>
              </p>

              <?php if ($heroTitle !== ''):
                $heroWords = preg_split('/\s+/', $heroTitle) ?: [];
                $heroLast  = count($heroWords) > 1 ? array_pop($heroWords) : '';
                $heroLead  = implode(' ', $heroWords);
              ?>
                <h1 id="n3-title" class="acesd-hero-title mt-4 font-bold tracking-[-0.035em] text-[#0B1F3A]">
                  <?= e($heroLead) ?><?php if ($heroLast !== ''): ?> <span class="text-[#ff7a2f]"><?= e($heroLast) ?></span><?php endif; ?>
                </h1>
              <?php else: ?>
                <h1 id="n3-title" class="acesd-hero-title mt-4 font-bold tracking-[-0.035em] text-[#0B1F3A]">
                  Master CSE skills, crack exams &amp; earn accredited <span class="text-[#ff7a2f]">Certificates.</span>
                </h1>
              <?php endif; ?>

              <p class="mt-3.5 max-w-2xl text-[15px] leading-[1.6] text-slate-600 sm:text-[17px]">
                <?= e($heroDesc !== '' ? $heroDesc : 'Live interactive Computer Science tuition, hands-on coding labs, structured syllabuses, and QR-verifiable certificates issued under official ACESD records.') ?>
              </p>

              <p class="mt-4 text-xs font-bold tracking-[0.08em] text-[#1C5973] uppercase">
                Start Your Learning Journey
              </p>
              <p class="mt-1 max-w-2xl text-sm leading-relaxed text-slate-600">
                Register for your preferred course and take the next step towards professional certification.
              </p>

              <!-- Primary & Secondary Actions -->
              <div class="mt-4 flex flex-col gap-2.5 min-[420px]:flex-row min-[420px]:flex-wrap sm:mt-5 sm:gap-3">
                <a
                  href="<?= e(appUrl('enroll.php')) ?>"
                  class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-[#0B1F3A] px-6 text-sm font-semibold text-white shadow-[0_10px_24px_-10px_rgba(11,31,58,0.52)] transition-all duration-200 hover:-translate-y-0.5 hover:bg-[#1C5973] min-[420px]:w-auto sm:text-[15px]"
                >
                  <i data-lucide="user-plus" class="size-4"></i>
                  <span>Register Student</span>
                </a>
                <a
                  href="<?= e(appUrl('courses.php')) ?>"
                  class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-6 text-sm font-semibold text-[#0B1F3A] shadow-2xs transition-all duration-200 hover:-translate-y-0.5 hover:border-[#1C5973] hover:text-[#1C5973] min-[420px]:w-auto sm:text-[15px]"
                >
                  <span>Explore Courses</span>
                  <i data-lucide="arrow-right" class="size-4"></i>
                </a>
              </div>

              <!-- Live Platform Stats (2-col mobile + spanned 3rd, 3-col on sm+) -->
              <dl class="mt-6 grid grid-cols-2 gap-2.5 sm:mt-7 sm:grid-cols-3 sm:gap-3.5 lg:max-w-2xl">
                <div class="acesd-stat-card flex items-center gap-2.5 rounded-2xl border border-slate-200/90 bg-white/95 p-3 shadow-[0_4px_14px_-8px_rgba(11,31,58,0.12)] sm:gap-3 sm:p-3.5">
                  <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#1C5973]/10 text-[#1C5973] sm:size-10">
                    <i data-lucide="book-open" class="size-4.5 sm:size-5"></i>
                  </span>
                  <div class="min-w-0">
                    <dd class="text-lg leading-none font-bold text-[#0B1F3A] tabular-nums sm:text-xl"><?= (int)$heroStats['published_courses'] ?></dd>
                    <dt class="mt-1 text-[11px] font-medium text-slate-500 sm:text-xs">Live <?= (int)$heroStats['published_courses'] === 1 ? 'Course' : 'Courses' ?></dt>
                  </div>
                </div>

                <div class="acesd-stat-card flex items-center gap-2.5 rounded-2xl border border-slate-200/90 bg-white/95 p-3 shadow-[0_4px_14px_-8px_rgba(11,31,58,0.12)] sm:gap-3 sm:p-3.5">
                  <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-emerald-50 text-[#16A34A] sm:size-10">
                    <i data-lucide="shield-check" class="size-4.5 sm:size-5"></i>
                  </span>
                  <div class="min-w-0">
                    <dd class="text-lg leading-none font-bold text-[#0B1F3A] tabular-nums sm:text-xl"><?= number_format((int)$heroStats['valid_certificates']) ?></dd>
                    <dt class="mt-1 text-[11px] font-medium text-slate-500 sm:text-xs">Verified <?= (int)$heroStats['valid_certificates'] === 1 ? 'Cert' : 'Certs' ?></dt>
                  </div>
                </div>

                <div class="acesd-stat-card col-span-2 flex items-center gap-2.5 rounded-2xl border border-slate-200/90 bg-white/95 p-3 shadow-[0_4px_14px_-8px_rgba(11,31,58,0.12)] sm:col-span-1 sm:gap-3 sm:p-3.5">
                  <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#ff7a2f]/10 text-[#ff7a2f] sm:size-10">
                    <i data-lucide="award" class="size-4.5 sm:size-5"></i>
                  </span>
                  <div class="min-w-0">
                    <dd class="text-base leading-none font-bold text-[#0B1F3A] sm:text-lg">E-3864</dd>
                    <dt class="mt-1 text-[11px] font-medium text-slate-500 sm:text-xs">ACESD Certified</dt>
                  </div>
                </div>
              </dl>
            </div>

            <!-- Right Column: Flagship Fast-Track Verification Card + 5-Step Pathway Switcher -->
            <div class="min-w-0 lg:col-span-5">
              <aside aria-labelledby="hero-verify-heading" class="acesd-verify-card overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-[0_24px_60px_-28px_rgba(11,31,58,0.22)]">
                <!-- Slim Top Brand Accent Bar -->
                <div aria-hidden="true" class="h-1 w-full bg-gradient-to-r from-[#1C5973] via-[#2B82A4] to-[#ff7a2f]"></div>

                <!-- Light Theme-Matching Header Band -->
                <div class="acesd-partner-header border-b border-slate-200/90 px-5 py-4 sm:px-6">
                  <div class="flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                      <span class="acesd-verify-icon-badge grid size-10 shrink-0 place-items-center rounded-xl border border-[#1C5973]/20 bg-white text-[#1C5973] shadow-xs">
                        <i data-lucide="shield-check" class="size-5"></i>
                      </span>
                      <div class="min-w-0">
                        <p class="acesd-verify-eyebrow text-[10.5px] font-bold tracking-[0.1em] text-[#1C5973] uppercase">Official Digital Registry</p>
                        <h2 id="hero-verify-heading" class="truncate text-base font-bold text-[#0B1F3A] sm:text-[17px]">Verify a Certificate</h2>
                      </div>
                    </div>
                    <a
                      href="<?= e(appUrl('verify-certificate.php')) ?>"
                      class="acesd-partner-pill-secondary shrink-0 rounded-full border border-slate-300/90 bg-white px-3 py-1.5 text-[11px] font-semibold whitespace-nowrap text-[#0B1F3A] shadow-2xs transition-colors hover:border-[#1C5973] hover:text-[#1C5973]"
                    >
                      Full Verifier &rarr;
                    </a>
                  </div>
                </div>

                <!-- Verification Form (Direct POST + CSRF to verify-certificate.php) -->
                <div class="p-5 sm:p-6">
                  <form id="hero-verify-form" method="POST" action="<?= e(appUrl('verify-certificate.php')) ?>" novalidate class="space-y-3">
                    <input type="hidden" name="csrf_token" value="<?= e(ensureCsrfToken()) ?>" />
                    <div>
                      <label for="hero-verify-input" class="mb-1.5 block text-xs font-bold tracking-[0.04em] text-[#0B1F3A] uppercase">Enrollment Number</label>
                      <div class="relative">
                        <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-slate-400"></i>
                        <input
                          id="hero-verify-input"
                          name="enrollment_no"
                          type="text"
                          placeholder="Enter Enrollment Number"
                          autocomplete="off"
                          autocorrect="off"
                          autocapitalize="characters"
                          spellcheck="false"
                          enterkeyhint="go"
                          maxlength="100"
                          required
                          class="h-12 w-full rounded-xl border border-slate-300 bg-slate-50 pr-4 pl-10 font-mono text-base text-slate-900 placeholder:font-sans placeholder:text-slate-400 transition-colors focus:border-[#0B1F3A] focus:bg-white focus:outline-none sm:text-sm"
                        />
                      </div>
                      <p class="mt-1.5 flex items-center gap-1.5 text-[11.5px] text-slate-500">
                        <span>Example:</span>
                        <code class="rounded border border-slate-200 bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-[#0B1F3A]">ACE/2026/FULL/1</code>
                      </p>
                    </div>

                    <button
                      type="submit"
                      id="hero-verify-submit"
                      class="inline-flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#1C5973] px-5 text-sm font-bold text-white shadow-[0_8px_20px_-8px_rgba(28,89,115,0.6)] transition-all duration-200 hover:bg-[#144257] disabled:cursor-not-allowed disabled:opacity-65"
                    >
                      <i data-lucide="badge-check" class="size-4"></i>
                      <span id="hero-verify-submit-label">Verify Credential</span>
                      <i data-lucide="arrow-right" class="size-4"></i>
                    </button>
                  </form>

                  <!-- Inline Validation Feedback -->
                  <div id="hero-verify-result" role="alert" aria-live="polite" class="mt-2.5 hidden"></div>

                  <p class="mt-3 flex items-center gap-2 rounded-xl border border-slate-200/80 bg-slate-50 px-3 py-2 text-[11.5px] text-slate-600">
                    <i data-lucide="check-circle-2" class="size-4 shrink-0 text-[#16A34A]"></i>
                    <span>Secure token redirect — enrollment numbers never appear in verification URLs.</span>
                  </p>

                  <!-- Compact Interactive 5-Step CSE Pathway Switcher (All Screen Sizes) -->
                  <div id="mobile-pathway-panel" class="mt-4 border-t border-slate-200/80 pt-4" aria-label="Explore ACESD 5-step CSE pathway">
                    <div class="mb-2 flex items-center justify-between gap-2">
                      <p class="text-[10.5px] font-bold tracking-[0.1em] text-slate-500 uppercase">5-Step Certified Pathway</p>
                      <span class="text-[10.5px] font-medium text-[#ff7a2f]">Tap step</span>
                    </div>
                    <div id="mobile-pathway-tabs" role="tablist" aria-label="CSE pathway steps" class="acesd-scroll-pills flex gap-1.5 overflow-x-auto pb-1">
                      <button type="button" role="tab" aria-selected="true" data-mp-step="0" class="mobile-pathway-tab is-active inline-flex min-h-9 shrink-0 cursor-pointer items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2.5 text-[11.5px] font-semibold text-slate-700">
                        <span class="mp-num tabular-nums text-slate-400">01</span>
                        <span>Core</span>
                      </button>
                      <button type="button" role="tab" aria-selected="false" data-mp-step="1" class="mobile-pathway-tab inline-flex min-h-9 shrink-0 cursor-pointer items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2.5 text-[11.5px] font-semibold text-slate-700">
                        <span class="mp-num tabular-nums text-slate-400">02</span>
                        <span>Live</span>
                      </button>
                      <button type="button" role="tab" aria-selected="false" data-mp-step="2" class="mobile-pathway-tab inline-flex min-h-9 shrink-0 cursor-pointer items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2.5 text-[11.5px] font-semibold text-slate-700">
                        <span class="mp-num tabular-nums text-slate-400">03</span>
                        <span>Lab</span>
                      </button>
                      <button type="button" role="tab" aria-selected="false" data-mp-step="3" class="mobile-pathway-tab inline-flex min-h-9 shrink-0 cursor-pointer items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2.5 text-[11.5px] font-semibold text-slate-700">
                        <span class="mp-num tabular-nums text-slate-400">04</span>
                        <span>Exam</span>
                      </button>
                      <button type="button" role="tab" aria-selected="false" data-mp-step="4" class="mobile-pathway-tab inline-flex min-h-9 shrink-0 cursor-pointer items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2.5 text-[11.5px] font-semibold text-slate-700">
                        <span class="mp-num tabular-nums text-slate-400">05</span>
                        <span>Cert</span>
                      </button>
                    </div>
                    <div id="mobile-pathway-detail" role="tabpanel" aria-live="polite" class="mt-2 rounded-xl border border-slate-200/80 bg-slate-50/90 px-3.5 py-2.5">
                      <div class="flex items-center justify-between gap-2">
                        <div class="flex min-w-0 items-center gap-2">
                          <span id="mp-detail-num" class="grid size-6 shrink-0 place-items-center rounded-lg bg-[#1C5973] text-[10.5px] font-bold text-white tabular-nums">01</span>
                          <p id="mp-detail-title" class="truncate text-xs font-bold text-[#0B1F3A] sm:text-[13px]">CSE Core Foundation</p>
                        </div>
                        <span id="mp-detail-badge" class="hidden shrink-0 rounded-full bg-[#ff7a2f]/12 px-2 py-0.5 text-[10px] font-semibold tracking-wider text-[#c25418] uppercase">Core Lab</span>
                      </div>
                      <p id="mp-detail-desc" class="mt-1 text-[11.5px] leading-snug text-slate-600">C / C++ · Data Structures · OOP &amp; DBMS</p>
                    </div>
                  </div>
                </div>
              </aside>
            </div>

          </div>
        </div>
      </section>

      <!-- Trust Highlights Strip -->
      <section aria-label="Key program highlights" class="border-b border-slate-200/80 bg-white">
        <div class="n3-frame mx-auto grid max-w-360 grid-cols-2 gap-3 py-4 sm:py-5 lg:grid-cols-4 lg:gap-6">
          <div class="flex items-center gap-2.5 sm:gap-3">
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#0B1F3A]/6 text-[#0B1F3A] sm:size-10">
              <i data-lucide="laptop" class="size-4.5 sm:size-5"></i>
            </span>
            <div class="min-w-0">
              <p class="truncate text-xs font-bold text-[#0B1F3A] sm:text-sm">Live Classes</p>
              <p class="truncate text-[11px] text-slate-500 sm:text-xs">HD recordings &amp; notes</p>
            </div>
          </div>
          <div class="flex items-center gap-2.5 sm:gap-3">
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#1C5973]/10 text-[#1C5973] sm:size-10">
              <i data-lucide="code-2" class="size-4.5 sm:size-5"></i>
            </span>
            <div class="min-w-0">
              <p class="truncate text-xs font-bold text-[#0B1F3A] sm:text-sm">Coding Labs</p>
              <p class="truncate text-[11px] text-slate-500 sm:text-xs">Hands-on projects</p>
            </div>
          </div>
          <div class="flex items-center gap-2.5 sm:gap-3">
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#ff7a2f]/10 text-[#ff7a2f] sm:size-10">
              <i data-lucide="file-badge" class="size-4.5 sm:size-5"></i>
            </span>
            <div class="min-w-0">
              <p class="truncate text-xs font-bold text-[#0B1F3A] sm:text-sm">Graded Exams</p>
              <p class="truncate text-[11px] text-slate-500 sm:text-xs">A+ to C evaluation</p>
            </div>
          </div>
          <div class="flex items-center gap-2.5 sm:gap-3">
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-emerald-50 text-[#16A34A] sm:size-10">
              <i data-lucide="shield-check" class="size-4.5 sm:size-5"></i>
            </span>
            <div class="min-w-0">
              <p class="truncate text-xs font-bold text-[#0B1F3A] sm:text-sm">QR Verified</p>
              <p class="truncate text-[11px] text-slate-500 sm:text-xs">Instant authenticity</p>
            </div>
          </div>
        </div>
      </section>

      <main>
        <!-- ══════════════════════════════════════════════════════════════
             COURSES CATALOG (Mandatory 2-col Mobile, 3-col Tablet, 4-col Desktop)
             ══════════════════════════════════════════════════════════════ -->
        <section id="courses" class="py-10 sm:py-16 lg:py-20">
          <div class="n3-frame mx-auto max-w-360">
            <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
              <div class="max-w-2xl">
                <p class="inline-flex items-center gap-1.5 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-3 py-1 text-[11px] font-bold tracking-[0.1em] text-[#1C5973] uppercase">
                  <i data-lucide="book-open" class="size-3.5"></i>
                  CSE Course Catalog
                </p>
                <h2 class="mt-2.5 text-[var(--fs-section)] leading-tight font-bold tracking-[-0.03em] text-[#0B1F3A]">
                  Courses built for semesters, placements &amp; certified mastery
                </h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-600 sm:text-[15.5px]">
                  Structured practical batches with downloadable syllabuses, mentor guidance, and official ACESD diplomas/certificates.
                </p>
              </div>

              <div class="relative w-full lg:w-76">
                <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-slate-400"></i>
                <input
                  id="course-search"
                  type="search"
                  placeholder="Search courses..."
                  aria-label="Search CSE courses"
                  class="h-11 w-full rounded-xl border border-slate-300 bg-white pr-4 pl-10 text-base text-slate-900 placeholder:text-slate-400 shadow-2xs focus:border-[#0B1F3A] focus:outline-none sm:h-10.5 sm:text-sm"
                />
              </div>
            </div>

            <div class="mt-5 flex flex-col gap-3 sm:mt-6 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
              <div id="course-categories" class="acesd-scroll-pills flex flex-nowrap gap-2 overflow-x-auto pb-1 sm:flex-wrap sm:overflow-visible sm:pb-0">
                <button
                  type="button"
                  data-category="All Courses"
                  class="course-cat-btn inline-flex min-h-10 shrink-0 cursor-pointer items-center whitespace-nowrap rounded-full border border-[#1C5973] bg-[#1C5973] px-4 py-1.5 text-xs font-semibold text-white transition-colors sm:text-sm"
                >
                  All Courses
                </button>
                <?php foreach ($activeCategories as $cat): ?>
                  <button
                    type="button"
                    data-category="<?= e((string)$cat['slug']) ?>"
                    class="course-cat-btn inline-flex min-h-10 shrink-0 cursor-pointer items-center whitespace-nowrap rounded-full border border-[#d9d6d0] bg-white/80 px-4 py-1.5 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973]/50 hover:bg-white sm:text-sm"
                  >
                    <?= e((string)$cat['name']) ?>
                  </button>
                <?php endforeach; ?>
              </div>

              <div class="flex items-center gap-2">
                <span id="course-count-label" class="rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-semibold text-slate-600">
                  <?= $courseCount ?> <?= $courseCount === 1 ? 'course' : 'courses' ?>
                </span>
              </div>
            </div>

            <div id="courses-empty" class="mt-6 <?= $courseCount > 0 ? 'hidden' : '' ?> rounded-2xl border border-slate-200 bg-white p-8 text-center sm:mt-8">
              <p id="courses-empty-msg" class="text-sm font-semibold text-[#0B1F3A]">
                <?= $courseCount === 0 ? 'No published courses are currently available.' : 'No courses matched your search.' ?>
              </p>
              <button type="button" id="courses-reset" class="mt-3 <?= $courseCount === 0 ? 'hidden' : '' ?> min-h-10 cursor-pointer rounded-xl bg-[#1C5973] px-5 py-2 text-xs font-semibold text-white hover:bg-[#144257]">
                Reset Filters
              </button>
            </div>

            <!-- Mandatory 2-col mobile grid -->
            <div id="courses-grid" class="mt-5 <?= $courseCount === 0 ? 'hidden' : 'grid grid-cols-2 gap-2.5 sm:mt-7 sm:grid-cols-3 sm:gap-4 lg:grid-cols-4 lg:gap-5' ?>">
              <?php foreach ($courseViewItems as $item): ?>
                <?php renderCourseCard($item); ?>
              <?php endforeach; ?>
            </div>

            <div id="courses-more-wrap" class="mt-8 hidden flex-col items-center justify-center gap-2">
              <a
                href="<?= e(appUrl('courses.php')) ?>"
                id="courses-toggle-btn"
                class="group inline-flex min-h-11 cursor-pointer items-center gap-2.5 rounded-xl border border-[#0B1F3A]/20 bg-white px-6 py-2.5 text-sm font-bold text-[#0B1F3A] shadow-xs transition-all duration-200 hover:-translate-y-0.5 hover:bg-[#0B1F3A] hover:text-white"
              >
                <span id="courses-toggle-label">View All Courses</span>
                <span id="courses-toggle-badge" class="inline-flex items-center rounded-full bg-[#1C5973]/10 px-2 py-0.5 text-xs font-bold text-[#1C5973] transition-colors group-hover:bg-white/20 group-hover:text-white"></span>
                <span id="courses-toggle-icon" class="inline-flex items-center transition-transform duration-200 group-hover:translate-x-0.5">
                  <i data-lucide="arrow-right" class="size-4"></i>
                </span>
              </a>
              <p id="courses-showing-meta" class="text-xs font-medium text-slate-500"></p>
            </div>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════
             SIMPLE 4-STEP PATHWAY
             ══════════════════════════════════════════════════════════════ -->
        <section id="how-it-works" class="border-y border-slate-200/80 bg-white py-10 sm:py-16 lg:py-20">
          <div class="n3-frame mx-auto max-w-360">
            <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
              <div class="max-w-2xl">
                <p class="text-[11px] font-bold tracking-[0.14em] text-[#ff7a2f] uppercase">Simple 4-Step Journey</p>
                <h2 class="mt-1.5 text-[var(--fs-section)] leading-tight font-bold tracking-[-0.03em] text-[#0B1F3A]">
                  From first line of code to certified graduate
                </h2>
              </div>
              <a href="<?= e(appUrl('enroll.php')) ?>" class="inline-flex items-center gap-1.5 text-sm font-bold text-[#1C5973] hover:text-[#ff7a2f]">
                <span>Start enrollment</span>
                <i data-lucide="arrow-right" class="size-4"></i>
              </a>
            </div>

            <div class="mt-6 grid gap-3.5 sm:mt-10 sm:grid-cols-2 sm:gap-5 lg:grid-cols-4">
              <article class="acesd-step-card group flex flex-col rounded-2xl border border-slate-200/90 bg-slate-50/70 p-5 transition-all duration-200 hover:-translate-y-0.5 hover:border-[#1C5973]/40 hover:bg-white hover:shadow-[0_14px_30px_-18px_rgba(28,89,115,0.22)]">
                <div class="flex items-center justify-between">
                  <span class="acesd-step-icon grid size-11 place-items-center rounded-xl border border-[#1C5973]/20 bg-[#e8f4f8] text-[#1C5973] transition-colors group-hover:bg-[#1C5973] group-hover:text-white">
                    <i data-lucide="laptop" class="size-5"></i>
                  </span>
                  <span class="font-mono text-sm font-bold text-slate-400 tabular-nums">01</span>
                </div>
                <h3 class="mt-4 text-base font-bold text-[#0B1F3A]">Choose Course &amp; Batch</h3>
                <p class="mt-1.5 text-sm leading-relaxed text-slate-600">Select from DSA, Full-Stack MERN, Core CSE, Python ML, or programming batches with flexible schedules.</p>
              </article>

              <article class="acesd-step-card group flex flex-col rounded-2xl border border-slate-200/90 bg-slate-50/70 p-5 transition-all duration-200 hover:-translate-y-0.5 hover:border-[#1C5973]/40 hover:bg-white hover:shadow-[0_14px_30px_-18px_rgba(28,89,115,0.22)]">
                <div class="flex items-center justify-between">
                  <span class="acesd-step-icon grid size-11 place-items-center rounded-xl border border-[#1C5973]/20 bg-[#e8f4f8] text-[#1C5973] transition-colors group-hover:bg-[#1C5973] group-hover:text-white">
                    <i data-lucide="code-2" class="size-5"></i>
                  </span>
                  <span class="font-mono text-sm font-bold text-slate-400 tabular-nums">02</span>
                </div>
                <h3 class="mt-4 text-base font-bold text-[#0B1F3A]">Attend Live Classes &amp; Labs</h3>
                <p class="mt-1.5 text-sm leading-relaxed text-slate-600">Master fundamentals with live coding, downloadable notes, recorded backups, and mentor doubt clearing.</p>
              </article>

              <article class="acesd-step-card group flex flex-col rounded-2xl border border-slate-200/90 bg-slate-50/70 p-5 transition-all duration-200 hover:-translate-y-0.5 hover:border-[#1C5973]/40 hover:bg-white hover:shadow-[0_14px_30px_-18px_rgba(28,89,115,0.22)]">
                <div class="flex items-center justify-between">
                  <span class="acesd-step-icon grid size-11 place-items-center rounded-xl border border-[#1C5973]/20 bg-[#e8f4f8] text-[#1C5973] transition-colors group-hover:bg-[#1C5973] group-hover:text-white">
                    <i data-lucide="shield-check" class="size-5"></i>
                  </span>
                  <span class="font-mono text-sm font-bold text-slate-400 tabular-nums">03</span>
                </div>
                <h3 class="mt-4 text-base font-bold text-[#0B1F3A]">Projects &amp; Assessment</h3>
                <p class="mt-1.5 text-sm leading-relaxed text-slate-600">Submit practical assignments, complete your capstone project, and take the ACESD evaluation exam.</p>
              </article>

              <article class="acesd-step-card group flex flex-col rounded-2xl border border-slate-200/90 bg-slate-50/70 p-5 transition-all duration-200 hover:-translate-y-0.5 hover:border-[#ff7a2f]/50 hover:bg-white hover:shadow-[0_14px_30px_-18px_rgba(255,122,47,0.18)]">
                <div class="flex items-center justify-between">
                  <span class="acesd-step-icon--accent grid size-11 place-items-center rounded-xl border border-[#ff7a2f]/25 bg-[#fff3ec] text-[#ff7a2f] transition-colors group-hover:bg-[#ff7a2f] group-hover:text-white">
                    <i data-lucide="award" class="size-5"></i>
                  </span>
                  <span class="font-mono text-sm font-bold text-[#ff7a2f] tabular-nums">04</span>
                </div>
                <h3 class="mt-4 text-base font-bold text-[#0B1F3A]">Earn Verified Certificate</h3>
                <p class="mt-1.5 text-sm leading-relaxed text-slate-600">Receive your graded (A+/A/B+) credential under Reg. No. E-3864 with secure QR digital verification.</p>
              </article>
            </div>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════
             OFFICIAL CERTIFICATE SHOWCASE
             ══════════════════════════════════════════════════════════════ -->
        <section id="certificate" class="py-10 sm:py-16 lg:py-20">
          <div class="n3-frame mx-auto max-w-360">
            <div class="rounded-3xl border border-slate-200/90 bg-white p-4 shadow-[0_18px_46px_-26px_rgba(11,31,58,0.2)] sm:p-8 lg:p-10">
              <div class="grid items-center gap-8 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)] lg:gap-12">
                <!-- Left: Specimen / Try Your Name -->
                <div class="mx-auto w-full max-w-[340px] lg:justify-self-center">
                  <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div class="inline-flex rounded-full border border-slate-200 bg-slate-100 p-0.5">
                      <button
                        type="button"
                        data-cert-tab="specimen"
                        class="cert-tab-btn inline-flex min-h-8 cursor-pointer items-center gap-1 rounded-full bg-[#1C5973] px-3 py-1 text-[11.5px] font-semibold text-white transition-colors"
                      >
                        <i data-lucide="file-badge" class="size-3.5"></i>
                        Specimen
                      </button>
                      <button
                        type="button"
                        data-cert-tab="interactive"
                        class="cert-tab-btn inline-flex min-h-8 cursor-pointer items-center gap-1 rounded-full px-3 py-1 text-[11.5px] font-semibold text-[#171717] transition-colors hover:bg-white"
                      >
                        <i data-lucide="sparkles" class="size-3.5"></i>
                        Try Your Name
                      </button>
                    </div>
                    <span class="text-[11px] font-semibold text-slate-500">Reg. E-3864</span>
                  </div>

                  <div id="cert-panel-specimen" class="mx-auto w-full overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 p-2.5 shadow-sm">
                    <div class="acesd-keep-light aspect-[723/1024] w-full overflow-hidden rounded-xl border border-[#c7d4d8] bg-white">
                      <img
                        src="<?= e($certAssetUrl) ?>"
                        alt="Official ACESD Accreditation Diploma and Certificate Specimen"
                        loading="lazy"
                        class="block size-full object-cover object-center"
                      />
                    </div>
                    <div class="mt-2.5 flex items-center justify-between gap-2 px-1 text-[11px] text-slate-500">
                      <span class="inline-flex items-center gap-1 font-semibold text-[#1C5973]">
                        <i data-lucide="badge-check" class="size-3.5"></i>
                        Official Format
                      </span>
                      <button
                        type="button"
                        data-cert-tab="interactive"
                        class="inline-flex cursor-pointer items-center gap-1 font-bold text-[#ff7a2f] hover:underline"
                      >
                        <i data-lucide="eye" class="size-3"></i>
                        Preview yours
                      </button>
                    </div>
                  </div>

                  <div id="cert-panel-interactive" class="hidden w-full rounded-2xl border border-slate-200 bg-slate-50 p-3 shadow-sm">
                    <div class="mb-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                      <input
                        id="cert-name-input"
                        type="text"
                        value="Aarav Sharma"
                        placeholder="Your name"
                        aria-label="Student Name"
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-base text-slate-900 focus:border-[#0B1F3A] focus:outline-none sm:col-span-2 sm:h-9 sm:text-xs"
                      />
                      <select
                        id="cert-course-select"
                        aria-label="CSE Course"
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-2 text-base text-slate-900 focus:border-[#0B1F3A] focus:outline-none sm:h-9 sm:text-xs"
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
                        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-2 text-base text-slate-900 focus:border-[#0B1F3A] focus:outline-none sm:h-9 sm:text-xs"
                      >
                        <option value="A+">A+ Grade</option>
                        <option value="A">A Grade</option>
                        <option value="B+">B+ Grade</option>
                      </select>
                    </div>

                    <div class="acesd-keep-light relative overflow-hidden rounded-xl border-4 border-double border-[#1c5973] bg-white p-4 text-center shadow-inner">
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

                <!-- Right: Trust Pillars + Verify CTA -->
                <div class="flex flex-col justify-center">
                  <p class="inline-flex w-fit items-center gap-1.5 rounded-full border border-[#D4A843]/40 bg-[#FFFBEB] px-3 py-1 text-[11px] font-bold tracking-[0.1em] text-[#92400E] uppercase">
                    <i data-lucide="award" class="size-3.5"></i>
                    Accredited Diploma &amp; Certificate
                  </p>
                  <h2 class="mt-3 text-[var(--fs-section)] leading-tight font-bold tracking-[-0.03em] text-[#0B1F3A]">
                    Recognized CSE certification backed by official records
                  </h2>
                  <p class="mt-2.5 text-sm leading-relaxed text-slate-600 sm:text-[15.5px]">
                    Clear your practical assessment to earn an official graded ACESD Diploma/Certificate with a permanent secure QR verification link.
                  </p>

                  <div class="mt-5 grid gap-3 sm:grid-cols-2">
                    <div class="flex items-start gap-3 rounded-2xl border border-slate-200/90 bg-slate-50/75 p-3.5">
                      <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#0B1F3A]/8 text-[#0B1F3A]">
                        <i data-lucide="shield-check" class="size-4.5"></i>
                      </span>
                      <div>
                        <h3 class="text-xs font-bold text-[#0B1F3A] sm:text-[13px]">Govt. Registered Trust</h3>
                        <p class="mt-0.5 text-[11.5px] leading-snug text-slate-600">Indian Trust Act 1950 Art. 29 &amp; MCA Govt. of India.</p>
                      </div>
                    </div>
                    <div class="flex items-start gap-3 rounded-2xl border border-slate-200/90 bg-slate-50/75 p-3.5">
                      <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#1C5973]/10 text-[#1C5973]">
                        <i data-lucide="badge-check" class="size-4.5"></i>
                      </span>
                      <div>
                        <h3 class="text-xs font-bold text-[#0B1F3A] sm:text-[13px]">Performance Grading</h3>
                        <p class="mt-0.5 text-[11.5px] leading-snug text-slate-600">Evaluated on A+, A, B+, B, C+, C scale via exams &amp; viva.</p>
                      </div>
                    </div>
                    <div class="flex items-start gap-3 rounded-2xl border border-slate-200/90 bg-slate-50/75 p-3.5">
                      <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#ff7a2f]/10 text-[#ff7a2f]">
                        <i data-lucide="map-pin" class="size-4.5"></i>
                      </span>
                      <div>
                        <h3 class="text-xs font-bold text-[#0B1F3A] sm:text-[13px]">Nagpur Headquartered</h3>
                        <p class="mt-0.5 text-[11.5px] leading-snug text-slate-600">Official examination &amp; issuance from Nagpur, Maharashtra.</p>
                      </div>
                    </div>
                    <div class="flex items-start gap-3 rounded-2xl border border-slate-200/90 bg-slate-50/75 p-3.5">
                      <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-emerald-50 text-[#16A34A]">
                        <i data-lucide="check-circle-2" class="size-4.5"></i>
                      </span>
                      <div>
                        <h3 class="text-xs font-bold text-[#0B1F3A] sm:text-[13px]">Career &amp; Resume Ready</h3>
                        <p class="mt-0.5 text-[11.5px] leading-snug text-slate-600">Instant mobile QR check for employers &amp; universities.</p>
                      </div>
                    </div>
                  </div>

                  <div id="verify" class="acesd-verify-callout mt-5 flex flex-col gap-3 rounded-2xl border border-[#1C5973]/20 border-l-4 border-l-[#1C5973] p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
                    <div>
                      <h3 class="text-sm font-bold text-[#0B1F3A] sm:text-[15px]">Already have an ACESD Certificate?</h3>
                      <p class="mt-0.5 text-xs text-slate-600">Verify authenticity instantly using your enrollment number or QR code.</p>
                    </div>
                    <a
                      href="<?= e(appUrl('verify-certificate.php')) ?>"
                      class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-[#1C5973] px-5 text-xs font-bold text-white shadow-xs transition-colors hover:bg-[#144257] sm:text-sm"
                    >
                      <span>Verify Certificate</span>
                      <i data-lucide="arrow-right" class="size-4"></i>
                    </a>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════
             BECOME A PARTNER BANNER
             ══════════════════════════════════════════════════════════════ -->
        <section aria-label="Authorized Training Partner Program" class="pb-10 sm:pb-16">
          <div class="n3-frame mx-auto max-w-360">
            <div class="acesd-partner-banner relative overflow-hidden rounded-3xl border border-slate-200 shadow-[0_20px_50px_-28px_rgba(28,89,115,0.22)]">
              <div aria-hidden="true" class="h-1 w-full bg-gradient-to-r from-[#1C5973] via-[#2B82A4] to-[#ff7a2f]"></div>
              <div class="relative z-10 flex flex-col justify-between gap-6 p-6 sm:p-10 lg:flex-row lg:items-center">
                <div class="max-w-2xl">
                  <p class="acesd-partner-eyebrow inline-flex items-center gap-1.5 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-3 py-1 text-[11px] font-semibold tracking-[0.1em] text-[#1C5973] uppercase">
                    <i data-lucide="building-2" class="size-3.5"></i>
                    Authorized Partner Network
                  </p>
                  <h2 class="mt-3 text-2xl leading-tight font-bold tracking-[-0.02em] text-[#0B1F3A] sm:text-3xl">
                    Run a computer training institute? Partner with <?= e($siteName) ?>
                  </h2>
                  <p class="mt-2 text-sm leading-relaxed text-slate-600 sm:text-[15px]">
                    Get an official Centre Code, dedicated Institute Admin Portal, authorized course catalog, and centralized QR-verifiable student certification.
                  </p>
                </div>
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center lg:shrink-0">
                  <a
                    href="<?= e(appUrl('become-a-partner.php')) ?>"
                    class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#1C5973] to-[#2B82A4] px-6 text-sm font-bold text-white shadow-[0_10px_24px_-10px_rgba(28,89,115,0.48)] transition-all duration-200 hover:-translate-y-0.5 hover:opacity-95"
                  >
                    <span>Become a Partner</span>
                    <i data-lucide="arrow-right" class="size-4"></i>
                  </a>
                  <a
                    href="<?= e(appUrl('verify-institute.php')) ?>"
                    class="acesd-partner-pill-secondary inline-flex min-h-12 items-center justify-center gap-2 rounded-xl border border-slate-300/90 bg-white px-5 text-sm font-semibold text-[#0B1F3A] shadow-2xs transition-colors hover:border-[#1C5973] hover:text-[#1C5973]"
                  >
                    <i data-lucide="shield-check" class="size-4 text-[#16A34A]"></i>
                    <span>Verify Institute</span>
                  </a>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════
             HEAD OFFICE, AUTHORISED CENTRES & INTERACTIVE MAP
             ══════════════════════════════════════════════════════════════ -->
        <section id="contact" aria-labelledby="contact-title" class="border-t border-slate-200/80 bg-white py-10 sm:py-16">
          <div class="n3-frame mx-auto max-w-360">
            <div class="flex flex-col gap-3 border-b border-slate-200 pb-5 lg:flex-row lg:items-end lg:justify-between lg:gap-10">
              <div class="max-w-2xl">
                <p class="inline-flex items-center gap-2 text-[11px] font-bold tracking-[0.14em] text-[#c25418] uppercase">
                  <i data-lucide="map-pin" class="size-3.5"></i>
                  Head Office &amp; Location
                </p>
                <h2 id="contact-title" class="mt-1.5 text-[var(--fs-section)] leading-tight font-bold tracking-[-0.025em] text-[#0B1F3A]">
                  Visit our headquarters &amp; connect with us
                </h2>
              </div>
              <p class="max-w-xl text-sm leading-relaxed text-slate-600 lg:border-l lg:border-slate-200 lg:pl-6">
                Official <?= e($siteName) ?> office details, counselling hours, authorised centres, and live directions on the map.
              </p>
            </div>

            <div class="mt-5 grid items-stretch gap-5 lg:grid-cols-[minmax(0,0.88fr)_minmax(0,1.12fr)]">
              <div class="flex flex-col gap-4">
                <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 sm:p-5">
                  <div class="flex items-center gap-3 border-b border-slate-200/80 pb-3.5">
                    <span class="acesd-step-icon grid size-10 shrink-0 place-items-center rounded-xl border border-[#1C5973]/20 bg-[#e8f4f8] text-[#1C5973]">
                      <i data-lucide="building-2" class="size-5"></i>
                    </span>
                    <div class="min-w-0 flex-1">
                      <h3 class="text-base font-bold text-[#0B1F3A]"><?= e($siteName) ?> Head Office</h3>
                      <p class="text-xs text-slate-500">Official Academic &amp; Examination Desk</p>
                    </div>
                    <span class="hidden shrink-0 rounded-full border border-[#1C5973]/25 bg-[#1C5973]/8 px-2.5 py-0.5 text-[10.5px] font-bold whitespace-nowrap text-[#1C5973] min-[480px]:inline-flex">
                      Reg. E-3864
                    </span>
                  </div>

                  <dl class="mt-3.5 grid gap-3 text-sm sm:grid-cols-2">
                    <div class="flex items-start gap-2.5 sm:col-span-2">
                      <i data-lucide="map-pin" class="mt-0.5 size-4 shrink-0 text-[#ff7a2f]"></i>
                      <div class="min-w-0">
                        <dt class="text-[11px] font-semibold text-slate-500 uppercase">Address</dt>
                        <dd class="mt-0.5 leading-snug text-slate-800">
                          <?= e($contactAddress !== '' ? $contactAddress : 'Nagpur, Maharashtra · Registered under Indian Trust Act 1950 Art. 29 & MCA Govt. of India') ?>
                        </dd>
                      </div>
                    </div>

                    <?php if ($contactMobile !== ''): ?>
                    <div class="flex items-start gap-2.5">
                      <i data-lucide="phone" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                      <div class="min-w-0">
                        <dt class="text-[11px] font-semibold text-slate-500 uppercase">Phone</dt>
                        <dd class="mt-0.5">
                          <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $contactMobile)) ?>" class="inline-block py-0.5 font-semibold text-[#0B1F3A] transition-colors hover:text-[#1C5973]">
                            <?= e($contactMobile) ?>
                          </a>
                        </dd>
                      </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($contactEmail !== ''): ?>
                    <div class="flex items-start gap-2.5">
                      <i data-lucide="mail" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                      <div class="min-w-0">
                        <dt class="text-[11px] font-semibold text-slate-500 uppercase">Email</dt>
                        <dd class="mt-0.5">
                          <a href="mailto:<?= e($contactEmail) ?>" class="inline-block py-0.5 font-semibold break-all text-[#0B1F3A] transition-colors hover:text-[#1C5973]">
                            <?= e($contactEmail) ?>
                          </a>
                        </dd>
                      </div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($contactSites)): ?>
                    <div class="flex items-start gap-2.5">
                      <i data-lucide="globe" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                      <div class="min-w-0">
                        <dt class="text-[11px] font-semibold text-slate-500 uppercase">Portal</dt>
                        <dd class="mt-0.5 flex flex-wrap gap-x-3 gap-y-1">
                          <?php foreach ($contactSites as $siteUrl): ?>
                            <a href="<?= e($siteUrl) ?>" target="_blank" rel="noopener noreferrer" class="font-semibold text-[#1C5973] underline-offset-2 hover:underline">
                              <?= e(preg_replace('#^https?://#i', '', $siteUrl)) ?>
                            </a>
                          <?php endforeach; ?>
                        </dd>
                      </div>
                    </div>
                    <?php endif; ?>

                    <div class="flex items-start gap-2.5">
                      <i data-lucide="clock" class="mt-0.5 size-4 shrink-0 text-[#ff7a2f]"></i>
                      <div class="min-w-0">
                        <dt class="text-[11px] font-semibold text-slate-500 uppercase">Hours</dt>
                        <dd class="mt-0.5 leading-snug text-slate-800">Mon – Sat · 10 AM – 7 PM IST</dd>
                      </div>
                    </div>
                  </dl>
                </div>

                <?php if (!empty($activeCentres)): ?>
                <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 sm:p-5">
                  <div class="mb-3 flex items-center justify-between gap-2">
                    <h3 class="text-sm font-bold text-[#0B1F3A]">Authorised Centres</h3>
                    <span class="shrink-0 rounded-full bg-white px-2.5 py-0.5 text-[10.5px] font-semibold text-slate-600 border border-slate-200"><?= count($activeCentres) ?> active</span>
                  </div>
                  <div class="grid gap-2.5 sm:grid-cols-2">
                    <?php foreach ($activeCentres as $ce):
                      $isOffice = ($ce['centre_type'] ?? '') === 'enrollment_office';
                    ?>
                    <div class="rounded-xl border border-slate-200/80 bg-white p-3 transition-colors hover:border-[#1C5973]/40">
                      <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                        <p class="text-xs font-bold text-[#0B1F3A]"><?= e((string)$ce['centre_name']) ?></p>
                        <span class="rounded-full px-1.5 py-px text-[10px] font-semibold whitespace-nowrap <?= $isOffice ? 'bg-[#1C5973]/10 text-[#1C5973]' : 'bg-[#ff7a2f]/12 text-[#c25418]' ?>">
                          <?= $isOffice ? 'Office' : 'Authorised' ?>
                        </span>
                      </div>
                      <p class="mt-1 text-[11px] leading-snug text-slate-500">
                        <?= e((string)$ce['address_line']) ?>, <?= e((string)$ce['city']) ?>, <?= e((string)$ce['state']) ?> – <?= e((string)$ce['pincode']) ?>
                      </p>
                      <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px]">
                        <?php if (!empty($ce['phone'])): ?>
                          <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string)$ce['phone'])) ?>" class="inline-flex items-center gap-1 font-semibold text-[#1C5973] hover:underline">
                            <i data-lucide="phone" class="size-3"></i>
                            <?= e((string)$ce['phone']) ?>
                          </a>
                        <?php endif; ?>
                        <?php if (!empty($ce['google_map_url'])): ?>
                          <a href="<?= e((string)$ce['google_map_url']) ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 font-semibold text-[#ff7a2f] hover:underline">
                            <i data-lucide="map-pin" class="size-3"></i>
                            Map
                          </a>
                        <?php endif; ?>
                      </div>
                    </div>
                    <?php endforeach; ?>
                  </div>
                </div>
                <?php endif; ?>
              </div>

              <?php
                $mapQuery    = $contactAddress !== '' ? $contactAddress : 'Nagpur, Maharashtra, India';
                $mapEmbedUrl = 'https://www.google.com/maps?q=' . rawurlencode($mapQuery) . '&output=embed';
                $mapExtUrl   = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($mapQuery);
                $mapDirUrl   = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($mapQuery);
              ?>
              <div class="acesd-map-card flex h-full flex-col overflow-hidden rounded-2xl border border-slate-200 bg-slate-50/70 p-3 sm:p-4">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/80 px-1 pb-3">
                  <div class="flex min-w-0 items-center gap-2.5">
                    <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-[#1C5973]/10 text-[#1C5973]">
                      <i data-lucide="map-pin" class="size-4.5"></i>
                    </span>
                    <div class="min-w-0">
                      <h3 class="truncate text-sm font-bold text-[#0B1F3A] sm:text-base"><?= e($siteName) ?> Location Map</h3>
                      <p class="truncate text-[11px] text-slate-500"><?= e($mapQuery) ?></p>
                    </div>
                  </div>
                  <a
                    href="<?= e($mapDirUrl) ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex min-h-10 shrink-0 items-center gap-1.5 rounded-xl bg-[#1C5973] px-4 text-xs font-bold text-white transition-colors hover:bg-[#144257]"
                  >
                    <span>Directions</span>
                    <i data-lucide="arrow-right" class="size-3.5"></i>
                  </a>
                </div>

                <div class="relative mt-3 min-h-[250px] flex-1 overflow-hidden rounded-xl border border-slate-200 bg-slate-200 sm:min-h-[340px]">
                  <iframe
                    title="<?= e($siteName) ?> Head Office Map — <?= e($mapQuery) ?>"
                    src="<?= e($mapEmbedUrl) ?>"
                    loading="lazy"
                    referrerpolicy="no-referrer-when-downgrade"
                    allowfullscreen
                    class="acesd-map-iframe absolute inset-0 block size-full border-0"
                  ></iframe>
                  <div class="acesd-map-overlay pointer-events-none absolute inset-x-3 bottom-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white/92 px-3.5 py-2.5 shadow-md backdrop-blur-md">
                    <div class="flex min-w-0 items-center gap-2">
                      <span class="size-2 shrink-0 rounded-full bg-[#ff7a2f]"></span>
                      <div class="min-w-0">
                        <p class="truncate text-xs font-bold text-[#0B1F3A]"><?= e($siteName) ?> Head Office</p>
                        <p class="truncate text-[10.5px] text-slate-500"><?= e($mapQuery) ?></p>
                      </div>
                    </div>
                    <a
                      href="<?= e($mapExtUrl) ?>"
                      target="_blank"
                      rel="noopener noreferrer"
                      class="pointer-events-auto inline-flex shrink-0 items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-[11px] font-semibold text-[#0B1F3A] hover:border-[#1C5973] hover:text-[#1C5973]"
                    >
                      <i data-lucide="globe" class="size-3 text-[#1C5973]"></i>
                      Open Maps
                    </a>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>
      </main>
      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>
  </body>
</html>
