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
                'course_code'   => (string)($course['course_code'] ?? ''),
                'title'         => (string)($course['title'] ?? ''),
                'category_slug' => (string)($course['category_slug'] ?? ''),
                'category_name' => (string)($course['category_name'] ?? ''),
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
     * Renders a single public ACESD course card.
     */
    function renderCourseCard(array $item): void
    {
        ?>
        <article
          data-course-card
          data-category="<?= e($item['category_slug']) ?>"
          data-search="<?= e($item['search_blob']) ?>"
          class="course-grid-card group relative flex shrink-0 flex-col overflow-hidden rounded-[22px] border border-[#e4e1d9] bg-white transition-all duration-300 ease-out hover:-translate-y-1 hover:border-[#1C5973]/35"
        >
          <span aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-0 z-10 h-[3px] origin-left scale-x-0 bg-gradient-to-r from-[#1C5973] via-[#2a7b9c] to-[#ff7a2f] transition-transform duration-300 ease-out group-hover:scale-x-100"></span>

          <div class="p-2.5 pb-0">
            <div class="relative flex aspect-[16/10] w-full items-center justify-center overflow-hidden rounded-[14px] bg-gradient-to-br from-[#0f2430] via-[#153546] to-[#1C5973]">
              <div aria-hidden="true" class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_30%_20%,rgba(255,255,255,0.12),transparent_55%),radial-gradient(circle_at_85%_85%,rgba(255,122,47,0.18),transparent_50%)]"></div>
              <?php if ($item['thumb_url'] !== ''): ?>
                <img
                  src="<?= e($item['thumb_url']) ?>"
                  alt="<?= e($item['title']) ?>"
                  loading="lazy"
                  class="relative z-[1] size-full object-cover object-center transition-transform duration-500 ease-out group-hover:scale-[1.04]"
                />
              <?php else: ?>
                <div class="relative z-[1] flex size-14 items-center justify-center rounded-2xl border border-white/15 bg-white/10 text-white/85 backdrop-blur-xs">
                  <i data-lucide="book-open" class="size-6"></i>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <div class="flex flex-1 flex-col p-5 pt-4">
            <h3
              title="<?= e($item['title']) ?>"
              class="line-clamp-2 min-h-[2.65em] text-[16.5px] leading-[1.32] font-semibold tracking-[-0.02em] text-[#171717] transition-colors duration-200 group-hover:text-[#1C5973]"
            >
              <?= e($item['title']) ?>
            </h3>

            <p class="mt-2.5 line-clamp-3 min-h-[4.8em] text-[13.5px] leading-[1.6] text-[#5e5b56]">
              <?= e($item['card_desc']) ?>
            </p>

            <div class="mt-auto pt-5">
              <div class="flex items-center gap-2.5 border-t border-[#efede7] pt-4">
                <a
                  href="<?= e(appUrl('syllabus.php?id=' . $item['id'])) ?>"
                  class="inline-flex h-10 flex-1 items-center justify-center gap-1.5 rounded-xl border border-[#d9d6d0] bg-[#faf9f6] px-3 text-[13px] font-semibold text-[#171717] transition-all duration-200 hover:border-[#1C5973] hover:bg-[#1C5973]/6 hover:text-[#1C5973] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1C5973]"
                >
                  <i data-lucide="file-text" class="size-3.5 opacity-75"></i>
                  <span>Syllabus</span>
                </a>
                <a
                  href="<?= e(appUrl('enroll.php?id=' . $item['id'])) ?>"
                  class="group/btn inline-flex h-10 flex-1 items-center justify-center gap-1.5 rounded-xl bg-[#ff7a2f] px-3 text-[13px] font-semibold text-white shadow-[0_6px_16px_-6px_rgba(255,122,47,0.55)] transition-all duration-200 hover:bg-[#e86920] hover:shadow-[0_10px_20px_-8px_rgba(255,122,47,0.68)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#ff7a2f]"
                >
                  <span>Enroll</span>
                  <i data-lucide="arrow-right" class="size-3.5 transition-transform duration-200 group-hover/btn:translate-x-0.5"></i>
                </a>
              </div>
            </div>
          </div>
        </article>
        <?php
    }
}
