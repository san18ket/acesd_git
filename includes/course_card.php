<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

if (!function_exists('buildCourseCardItems')) {
    /**
     * Normalizes active course rows into compact view models for public cards.
     */
    function buildCourseCardItems(array $activeCourses): array
    {
        $items = [];
        foreach ($activeCourses as $course) {
            $cid     = (int)$course['id'];
            $pricing = resolveCoursePricing($course);
            $thumb   = !empty($course['thumbnail_path'])
                ? resolveUploadUrl('courses_thumbnails', (string)$course['thumbnail_path'])
                : '';

            $rawIncludes = is_array($course['includes'] ?? null) ? array_values($course['includes']) : [];
            $rawDesc     = trim((string)($course['short_description'] ?? ''));
            if ($rawDesc === '') {
                $rawDesc = trim((string)($course['description'] ?? ''));
            }
            if ($rawDesc === '' && !empty($rawIncludes)) {
                $rawDesc = implode(' • ', array_slice($rawIncludes, 0, 3));
            }
            $cardDesc = trim((string)preg_replace('/\s+/', ' ', strip_tags($rawDesc)));
            if ($cardDesc === '') {
                $cardDesc = 'Structured practical curriculum with live guidance, hands-on assignments, and official ACESD certification.';
            }

            $searchParts = [
                (string)($course['title'] ?? ''),
                (string)($course['course_code'] ?? ''),
                (string)($course['short_description'] ?? ''),
                (string)($course['description'] ?? ''),
                (string)($course['full_syllabus'] ?? ''),
                (string)($course['duration'] ?? ''),
                (string)($course['eligibility'] ?? ''),
                implode(' ', $rawIncludes),
            ];

            $items[] = [
                'id'            => $cid,
                'course_code'   => trim((string)($course['course_code'] ?? '')),
                'title'         => trim((string)($course['title'] ?? '')),
                'category_slug' => (string)($course['category_slug'] ?? ''),
                'category_name' => trim((string)($course['category_name'] ?? '')),
                'duration'      => trim((string)($course['duration'] ?? '')),
                'card_desc'     => $cardDesc,
                'thumb_url'     => $thumb,
                'pricing'       => $pricing,
                'search_blob'   => strtolower(trim(implode(' ', $searchParts))),
            ];
        }
        return $items;
    }
}

if (!function_exists('renderCourseCard')) {
    /**
     * Renders a modern, executive ACESD course card.
     * Always sits inside CSS Grid: 2 cols mobile (<640px), 3 tablet (640-1023px), 4 desktop (>=1024px).
     */
    function renderCourseCard(array $item): void
    {
        $showFee   = !empty($item['pricing']['show_fees']) && (int)($item['pricing']['payable_minor'] ?? 0) > 0;
        $feeText   = $showFee ? (string)($item['pricing']['payable_formatted'] ?? '') : '';
        $hasDisc   = $showFee && !empty($item['pricing']['has_valid_discount']) && !empty($item['pricing']['original_formatted']);
        $discPct   = (int)($item['pricing']['discount_percent'] ?? 0);
        $hasCat    = $item['category_name'] !== '';
        $hasDur    = $item['duration'] !== '';
        $catLabel  = $hasCat ? ucwords(strtolower($item['category_name'])) : '';
        $codeLabel = $item['course_code'];
        $monogram  = $codeLabel !== ''
            ? strtoupper(mb_substr($codeLabel, 0, 4))
            : strtoupper(mb_substr(preg_replace('/[^A-Za-z0-9]/', '', $item['title']) ?? 'AC', 0, 2));

        // Curated architectural cover variants for courses without an uploaded thumbnail
        $variants = [
            'course-cover--navy',
            'course-cover--teal',
            'course-cover--slate',
            'course-cover--indigo',
        ];
        $coverVariant = $variants[abs((int)$item['id']) % count($variants)];
        ?>
        <article
          data-course-card
          data-category="<?= e($item['category_slug']) ?>"
          data-search="<?= e($item['search_blob']) ?>"
          class="course-grid-card course-card-pro group relative flex min-w-0 flex-col overflow-hidden rounded-2xl border border-slate-200/90 bg-white transition-all duration-300 ease-out hover:-translate-y-1 hover:border-[#1C5973]/45"
        >
          <!-- Edge-to-Edge Visual Cover (16:10) -->
          <a
            href="<?= e(appUrl('syllabus.php?id=' . $item['id'])) ?>"
            aria-label="View <?= e($item['title']) ?> syllabus"
            class="course-cover <?= e($coverVariant) ?> relative block aspect-[16/10] w-full shrink-0 overflow-hidden focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[#D4A843]"
          >
            <?php if ($item['thumb_url'] !== ''): ?>
              <img
                src="<?= e($item['thumb_url']) ?>"
                alt="<?= e($item['title']) ?>"
                loading="lazy"
                class="relative z-[1] size-full object-cover object-center transition-transform duration-500 ease-out group-hover:scale-105"
              />
              <div aria-hidden="true" class="pointer-events-none absolute inset-0 z-[2] bg-gradient-to-t from-[#0B1F3A]/65 via-[#0B1F3A]/10 to-transparent"></div>
            <?php else: ?>
              <!-- Subtle Architectural Diagonal Check Pattern & Monogram Watermark -->
              <div aria-hidden="true" class="course-cover-pattern pointer-events-none absolute inset-0 z-[1]"></div>
              <span aria-hidden="true" class="pointer-events-none absolute -right-1 -bottom-2 z-[1] font-mono text-[2.4rem] leading-none font-black tracking-tighter text-white/[0.09] select-none sm:text-[3.4rem]">
                <?= e($monogram) ?>
              </span>
              <div class="relative z-[2] flex size-full items-center justify-center">
                <span class="flex size-10 items-center justify-center rounded-xl border border-white/20 bg-white/12 text-white shadow-sm backdrop-blur-sm transition-transform duration-300 group-hover:scale-105 sm:size-12 sm:rounded-2xl">
                  <i data-lucide="book-open" class="size-4.5 sm:size-5.5"></i>
                </span>
              </div>
            <?php endif; ?>

            <!-- Top Badges Row -->
            <div class="pointer-events-none absolute inset-x-2 top-2 z-[3] flex items-start justify-between gap-1.5 sm:inset-x-2.5 sm:top-2.5">
              <?php if ($hasCat): ?>
                <span class="course-cat-pill max-w-full truncate rounded-full border border-white/25 bg-[#0B1F3A]/72 px-2 py-0.5 text-[9.5px] leading-tight font-semibold tracking-[0.01em] text-white backdrop-blur-md sm:px-2.5 sm:py-1 sm:text-[10.5px]">
                  <?= e($catLabel) ?>
                </span>
              <?php endif; ?>
              <?php if ($codeLabel !== ''): ?>
                <span class="hidden shrink-0 rounded-md border border-white/20 bg-white/16 px-1.5 py-0.5 font-mono text-[9.5px] font-bold text-white backdrop-blur-md min-[420px]:inline-flex sm:text-[10px]">
                  <?= e($codeLabel) ?>
                </span>
              <?php endif; ?>
            </div>
          </a>

          <!-- Card Body -->
          <div class="flex min-w-0 flex-1 flex-col p-2.5 sm:p-4">
            <h3
              title="<?= e($item['title']) ?>"
              class="acesd-wrap-anywhere line-clamp-2 min-h-[2.55em] text-[13px] leading-[1.28] font-bold tracking-[-0.015em] text-[#0B1F3A] transition-colors duration-200 group-hover:text-[#1C5973] sm:text-[15.5px]"
            >
              <a href="<?= e(appUrl('syllabus.php?id=' . $item['id'])) ?>" class="focus:outline-none">
                <?= e($item['title']) ?>
              </a>
            </h3>

            <!-- Compact Meta Chips -->
            <div class="mt-2 flex flex-wrap items-center gap-1 text-[10px] font-semibold sm:gap-1.5 sm:text-[11px]">
              <?php if ($hasDur): ?>
                <span class="course-meta-chip inline-flex min-w-0 items-center gap-1 rounded-md bg-slate-100 px-1.5 py-0.5 text-slate-600 sm:px-2 sm:py-1">
                  <i data-lucide="clock" class="size-2.5 shrink-0 text-[#ff7a2f] sm:size-3" aria-hidden="true"></i>
                  <span class="truncate"><?= e($item['duration']) ?></span>
                </span>
              <?php endif; ?>
              <span class="course-meta-chip--cert inline-flex min-w-0 items-center gap-1 rounded-md bg-[#1C5973]/10 px-1.5 py-0.5 text-[#1C5973] sm:px-2 sm:py-1">
                <i data-lucide="badge-check" class="size-2.5 shrink-0 sm:size-3" aria-hidden="true"></i>
                <span class="truncate">Certified</span>
              </span>
            </div>

            <!-- Desktop Summary -->
            <p class="mt-2.5 hidden line-clamp-2 text-[12.5px] leading-[1.55] text-slate-600 sm:block">
              <?= e($item['card_desc']) ?>
            </p>

            <!-- Conditional Course Fee (only when enabled & > 0) -->
            <?php if ($feeText !== ''): ?>
              <div class="mt-2 flex flex-wrap items-baseline gap-1.5 sm:mt-2.5">
                <span class="text-[12.5px] font-extrabold text-[#0B1F3A] tabular-nums sm:text-[14.5px]"><?= e($feeText) ?></span>
                <?php if ($hasDisc): ?>
                  <span class="text-[10px] text-slate-400 line-through tabular-nums sm:text-[11px]"><?= e((string)$item['pricing']['original_formatted']) ?></span>
                  <?php if ($discPct > 0): ?>
                    <span class="rounded bg-emerald-50 px-1 py-px text-[9.5px] font-bold text-emerald-700 sm:text-[10px]"><?= $discPct ?>% OFF</span>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
            <?php endif; ?>

            <!-- Bottom-Aligned Matching Action Pair (Device-Scaled Sizing) -->
            <div class="mt-auto pt-2.5 sm:pt-3.5">
              <div class="course-card-actions grid grid-cols-1 gap-1.5 border-t border-slate-100 pt-2.5 sm:grid-cols-2 sm:gap-2 sm:pt-3">
                <a
                  href="<?= e(appUrl('syllabus.php?id=' . $item['id'])) ?>"
                  class="course-btn course-btn-syllabus order-2 inline-flex min-h-[34px] w-full items-center justify-center gap-1 rounded-lg px-2 text-[11px] font-semibold tracking-[-0.005em] whitespace-nowrap transition-all duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1C5973] min-[380px]:min-h-[36px] min-[380px]:text-[11.5px] sm:order-1 sm:min-h-[38px] sm:rounded-xl sm:px-2.5 sm:text-[12px] lg:min-h-[40px] lg:text-[12.5px]"
                >
                  <i data-lucide="file-text" class="size-3 shrink-0 opacity-80 sm:size-3.5" aria-hidden="true"></i>
                  <span>Syllabus</span>
                </a>
                <a
                  href="<?= e(appUrl('enroll.php?id=' . $item['id'])) ?>"
                  class="course-btn course-btn-enroll group/btn order-1 inline-flex min-h-[34px] w-full items-center justify-center gap-1 rounded-lg px-2 text-[11px] font-semibold tracking-[-0.005em] whitespace-nowrap text-white transition-all duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0B1F3A] min-[380px]:min-h-[36px] min-[380px]:text-[11.5px] sm:order-2 sm:min-h-[38px] sm:rounded-xl sm:px-2.5 sm:text-[12px] lg:min-h-[40px] lg:text-[12.5px]"
                >
                  <span>Enroll</span>
                  <i data-lucide="arrow-right" class="size-3 shrink-0 transition-transform duration-200 group-hover/btn:translate-x-0.5 sm:size-3.5" aria-hidden="true"></i>
                </a>
              </div>
            </div>
          </div>

          <!-- Top Gold-Teal Accent Reveal Bar -->
          <span aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-0 z-10 h-[3px] origin-left scale-x-0 bg-gradient-to-r from-[#0B1F3A] via-[#1C5973] to-[#ff7a2f] transition-transform duration-300 ease-out group-hover:scale-x-100"></span>
        </article>
        <?php
    }
}
