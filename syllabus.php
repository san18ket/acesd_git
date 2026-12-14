<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once INCLUDES_PATH . '/public_shell.php';

/**
 * Parse formatted full_syllabus text safely into module blocks or plain lines
 * without truncating content or requiring separate DB tables.
 *
 * @return array{mode: string, sections: array<int, array{title: string, items: array<int, string>, paragraphs: array<int, string>}>}
 */
function parseFormattedSyllabus(string $raw): array
{
    $normalized = str_replace(["\r\n", "\r"], "\n", trim($raw));
    if ($normalized === '') {
        return ['mode' => 'empty', 'sections' => []];
    }

    $lines    = explode("\n", $normalized);
    $sections = [];
    $current  = null;

    foreach ($lines as $lineRaw) {
        $line = trim($lineRaw);
        if ($line === '') {
            continue;
        }

        $isHeading = false;
        $heading   = '';
        if (preg_match('/^(?:#{1,3}\s+)(.+)$/', $line, $m)) {
            $isHeading = true;
            $heading   = trim($m[1]);
        } elseif (preg_match('/^(?:Module|Unit|Chapter|Week|Part|Section)\s*\d+\s*[:\-–—]?\s*(.*)$/i', $line, $m)) {
            $isHeading = true;
            $heading   = $line;
        }

        if ($isHeading) {
            if ($current !== null) {
                $sections[] = $current;
            }
            $current = [
                'title'      => $heading,
                'items'      => [],
                'paragraphs' => [],
            ];
            continue;
        }

        if ($current === null) {
            $current = [
                'title'      => 'Detailed Curriculum',
                'items'      => [],
                'paragraphs' => [],
            ];
        }

        if (preg_match('/^(?:[-*•]|(?:\d+[\.\)]))\s+(.+)$/', $line, $bm)) {
            $current['items'][] = trim($bm[1]);
        } else {
            $current['paragraphs'][] = $line;
        }
    }

    if ($current !== null) {
        $sections[] = $current;
    }

    $hasStructuredModules = count($sections) > 1
        || (count($sections) === 1 && $sections[0]['title'] !== 'Detailed Curriculum');

    return [
        'mode'     => $hasStructuredModules ? 'modules' : 'plain',
        'sections' => $sections,
    ];
}

$rawId    = $_GET['id'] ?? '';
$courseId = (is_string($rawId) && ctype_digit($rawId) && (int)$rawId > 0) ? (int)$rawId : 0;
$course   = $courseId > 0 ? getActiveCourseBySlugOrId('', $courseId) : null;

$activePublicPage = 'syllabus';
$publicShell      = getPublicShellState($course ? $courseId : null);
$siteName         = $publicShell['siteName'];

if (!$course) {
    http_response_code(404);
    $pageTitle       = 'Course Syllabus Not Found — ' . $siteName;
    $metaDescription = 'The requested course syllabus is unavailable or unpublished.';
} else {
    $pricing         = resolveCoursePricing($course);
    $thumbUrl        = !empty($course['thumbnail_path'])
        ? resolveUploadUrl('courses_thumbnails', (string)$course['thumbnail_path'])
        : '';
    $lmsModules      = function_exists('getCourseOutlineTree') ? getCourseOutlineTree($courseId, true) : [];
    $rawIncludes     = is_array($course['includes'] ?? null) ? array_values($course['includes']) : [];
    $fullSylRaw      = trim((string)($course['full_syllabus'] ?? ''));
    $shortDescRaw    = trim((string)($course['short_description'] ?? ''));
    $parsedSyllabus  = parseFormattedSyllabus($fullSylRaw);
    $hasSyllabusPdf  = !empty($course['syllabus'])
        && is_file(uploadDiskDir('courses_syllabus') . DIRECTORY_SEPARATOR . basename((string)$course['syllabus']));
    $startDateText   = !empty($course['start_date']) ? date('d M Y', strtotime((string)$course['start_date'])) : '';
    $enrolledCount   = (int)($course['enrolled_students_count'] ?? 0);
    $downloadUrl     = appUrl('download_syllabus.php?id=' . $courseId);
    $enrollUrl       = appUrl('enroll.php?id=' . $courseId);

    $pageTitle       = $course['title'] . ' Syllabus — ' . $siteName;
    $metaDescription = $shortDescRaw !== ''
        ? mb_substr(preg_replace('/\s+/', ' ', $shortDescRaw) ?? '', 0, 155)
        : ('View the complete syllabus, duration, fee details, and curriculum for ' . $course['title'] . ' at ' . $siteName . '.');
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" type="image/jpeg" href="<?= e($publicShell['logoAssetUrl']) ?>" />
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($metaDescription) ?>" />
    <?php if ($course): ?>
      <link rel="canonical" href="<?= e(appFullUrl('syllabus.php?id=' . $courseId)) ?>" />
    <?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <?= renderViteAssets(['assets/src/css/public.css', 'assets/src/js/public.js']) ?>
  </head>
  <body class="min-h-screen bg-[#f8f7f3] text-[#171717]">
    <div class="n3-root n3-bg w-full antialiased text-[#171717]">
      <?php require INCLUDES_PATH . '/public_header.php'; ?>

      <main class="pb-16 sm:pb-24">
        <?php if (!$course): ?>
          <section class="n3-frame mx-auto max-w-360 pt-10 pb-16 sm:pt-14">
            <div class="mx-auto max-w-xl rounded-3xl border border-[#d9d6d0] bg-white p-8 text-center shadow-[0_14px_34px_-18px_rgba(23,23,23,0.18)] sm:p-10">
              <div class="mx-auto grid size-14 place-items-center rounded-2xl bg-[#1C5973]/10 text-[#1C5973]">
                <i data-lucide="alert-circle" class="size-7"></i>
              </div>
              <h1 class="mt-5 text-2xl font-medium tracking-[-0.02em] text-[#171717] sm:text-3xl">
                Course Syllabus Not Found
              </h1>
              <p class="mt-3 text-sm leading-relaxed text-[#74716c]">
                The requested course syllabus is unavailable, unpublished, or the link is invalid. Please browse our active courses to view available syllabuses.
              </p>
              <div class="mt-7 flex flex-wrap items-center justify-center gap-3">
                <a href="<?= e(appUrl('#courses')) ?>" class="n3-flip inline-flex h-12 items-center rounded-full bg-[#1C5973] px-6 text-sm font-medium text-white">
                  <span class="n3-flip-box">
                    <span class="n3-flip-face gap-2"><i data-lucide="arrow-left" class="size-4"></i> Back to Courses</span>
                    <span aria-hidden="true" class="n3-flip-face n3-flip-back gap-2"><i data-lucide="arrow-left" class="size-4"></i> Back to Courses</span>
                  </span>
                </a>
                <a href="<?= e(appUrl('')) ?>" class="inline-flex h-12 items-center rounded-full border border-[#d9d6d0] bg-white px-6 text-sm font-medium text-[#171717] transition-colors hover:border-[#171717]">
                  Return to Homepage
                </a>
              </div>
            </div>
          </section>
        <?php else: ?>
          <!-- Breadcrumb & Top Course Header -->
          <section class="n3-frame mx-auto max-w-360 pt-6 pb-8 sm:pt-10 sm:pb-10">
            <div class="flex flex-wrap items-center justify-between gap-4">
              <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 text-xs font-medium text-[#74716c] sm:text-sm">
                <a href="<?= e(appUrl('')) ?>" class="transition-colors hover:text-[#1C5973]">Home</a>
                <span aria-hidden="true">/</span>
                <a href="<?= e(appUrl('#courses')) ?>" class="transition-colors hover:text-[#1C5973]">Courses</a>
                <span aria-hidden="true">/</span>
                <span class="font-semibold text-[#171717]" aria-current="page"><?= e($course['title']) ?></span>
              </nav>

              <a
                href="<?= e(appUrl('#courses')) ?>"
                class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-white/80 px-3.5 py-1.5 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]"
              >
                <i data-lucide="arrow-left" class="size-3.5"></i>
                Back to Courses
              </a>
            </div>

            <div class="mt-6 grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_360px] xl:grid-cols-[minmax(0,1fr)_390px] xl:gap-12">
              <!-- Left Column: Hero + Complete Syllabus -->
              <div class="min-w-0 space-y-8">
                <!-- Course Hero -->
                <div class="rounded-3xl border border-[#d9d6d0] bg-white p-6 shadow-[0_10px_30px_-20px_rgba(23,23,23,0.18)] sm:p-8">
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-[#1C5973]/20 bg-[#1C5973]/8 px-3 py-1 text-xs font-semibold tracking-[0.1em] text-[#1C5973] uppercase">
                      <i data-lucide="book-open" class="size-3.5"></i>
                      Official Syllabus
                    </span>
                    <?php if (!empty($course['course_code'])): ?>
                      <span class="inline-flex items-center rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-3 py-1 text-xs font-semibold text-[#171717]">
                        <?= e((string)$course['course_code']) ?>
                      </span>
                    <?php endif; ?>
                    <?php if (!empty($course['category_name'])): ?>
                      <span class="inline-flex items-center rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-3 py-1 text-xs font-medium text-[#4a4845]">
                        <?= e((string)$course['category_name']) ?>
                      </span>
                    <?php endif; ?>
                    <span class="inline-flex items-center gap-1 rounded-full bg-[#1C5973] px-3 py-1 text-xs font-medium text-white">
                      <i data-lucide="award" class="size-3.5 text-[#ffb07c]"></i>
                      ACESD Certified
                    </span>
                  </div>

                  <h1 class="mt-4 text-3xl leading-[1.12] font-medium tracking-[-0.03em] text-[#171717] sm:text-4xl lg:text-[2.65rem]">
                    <?= e((string)$course['title']) ?>
                  </h1>

                  <?php if ($shortDescRaw !== ''): ?>
                    <p class="mt-4 text-base leading-relaxed text-[#4a4845] sm:text-[17px]">
                      <?= nl2br(e($shortDescRaw)) ?>
                    </p>
                  <?php endif; ?>

                  <div class="mt-6 flex flex-wrap gap-2.5 border-t border-[#efede7] pt-5 text-xs font-medium text-[#171717]">
                    <?php if (!empty($course['duration'])): ?>
                      <span class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 py-1.5">
                        <i data-lucide="clock" class="size-3.5 text-[#ff7a2f]"></i>
                        Duration: <?= e((string)$course['duration']) ?>
                      </span>
                    <?php endif; ?>
                    <?php if (!empty($course['eligibility'])): ?>
                      <span class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 py-1.5">
                        <i data-lucide="graduation-cap" class="size-3.5 text-[#1C5973]"></i>
                        Eligibility: <?= e((string)$course['eligibility']) ?>
                      </span>
                    <?php endif; ?>
                    <?php if ($startDateText !== ''): ?>
                      <span class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 py-1.5">
                        <i data-lucide="calendar" class="size-3.5 text-[#1C5973]"></i>
                        Batch Starts: <?= e($startDateText) ?>
                      </span>
                    <?php endif; ?>
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 py-1.5">
                      <i data-lucide="users" class="size-3.5 text-[#1C5973]"></i>
                      <?= $enrolledCount ?> enrolled
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 py-1.5">
                      <i data-lucide="shield-check" class="size-3.5 text-[#1C5973]"></i>
                      Reg. No. E-3864 Credential
                    </span>
                  </div>
                </div>

                <!-- Structured LMS Modules (when managed in Admin -> Course Content) -->
                <?php if (!empty($lmsModules)): ?>
                  <section aria-labelledby="lms-curriculum-heading" class="rounded-3xl border border-[#d9d6d0] bg-white p-6 shadow-[0_10px_30px_-20px_rgba(23,23,23,0.14)] sm:p-8" data-accordion-group>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                      <div>
                        <p class="text-xs font-semibold tracking-[0.12em] text-[#ff7a2f] uppercase">Structured Curriculum</p>
                        <h2 id="lms-curriculum-heading" class="mt-1 text-xl font-medium tracking-[-0.02em] text-[#171717] sm:text-2xl">
                          Course Modules &amp; Lessons (<?= count($lmsModules) ?>)
                        </h2>
                      </div>
                      <?php if (count($lmsModules) > 1): ?>
                        <div class="flex items-center gap-2">
                          <button type="button" data-accordion-expand-all class="cursor-pointer rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 py-1.5 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]">
                            Expand All
                          </button>
                          <button type="button" data-accordion-collapse-all class="cursor-pointer rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 py-1.5 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]">
                            Collapse All
                          </button>
                        </div>
                      <?php endif; ?>
                    </div>

                    <div class="mt-5 space-y-3">
                      <?php foreach ($lmsModules as $idx => $mod):
                        $panelId = 'lms-mod-panel-' . (int)$mod['id'];
                        $isOpen  = $idx === 0;
                        $lessons = (array)($mod['lessons'] ?? []);
                      ?>
                        <div class="overflow-hidden rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3]">
                          <h3>
                            <button
                              type="button"
                              data-accordion-toggle
                              aria-expanded="<?= $isOpen ? 'true' : 'false' ?>"
                              aria-controls="<?= e($panelId) ?>"
                              class="flex w-full cursor-pointer items-center justify-between gap-4 px-5 py-4 text-left transition-colors hover:bg-white/60 focus-visible:outline-2 focus-visible:outline-offset-[-2px]"
                            >
                              <span class="flex items-center gap-3 min-w-0">
                                <span class="grid size-7 shrink-0 place-items-center rounded-full bg-[#1C5973] text-xs font-semibold text-white tabular-nums">
                                  <?= str_pad((string)($idx + 1), 2, '0', STR_PAD_LEFT) ?>
                                </span>
                                <span class="truncate text-sm font-semibold text-[#171717] sm:text-base"><?= e((string)$mod['title']) ?></span>
                              </span>
                              <span class="flex shrink-0 items-center gap-2.5 text-xs text-[#74716c]">
                                <span><?= count($lessons) ?> <?= count($lessons) === 1 ? 'lesson' : 'lessons' ?></span>
                                <i data-lucide="chevron-down" class="n3-accordion-chevron size-4 text-[#171717]"></i>
                              </span>
                            </button>
                          </h3>
                          <div id="<?= e($panelId) ?>" class="n3-accordion-panel" data-open="<?= $isOpen ? 'true' : 'false' ?>">
                            <div class="n3-accordion-inner">
                              <div class="border-t border-[#d9d6d0] bg-white px-5 py-4">
                                <?php if (!empty($mod['description'])): ?>
                                  <p class="mb-3 text-sm leading-relaxed text-[#74716c]"><?= nl2br(e((string)$mod['description'])) ?></p>
                                <?php endif; ?>
                                <?php if (!empty($lessons)): ?>
                                  <ul class="space-y-2.5">
                                    <?php foreach ($lessons as $lesson): ?>
                                      <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-[#efede7] bg-[#f8f7f3]/70 px-3.5 py-2.5 text-sm">
                                        <span class="flex items-center gap-2.5 font-medium text-[#171717]">
                                          <i data-lucide="check-circle-2" class="size-4 shrink-0 text-[#1C5973]"></i>
                                          <span><?= e((string)$lesson['title']) ?></span>
                                        </span>
                                        <span class="flex items-center gap-2 text-xs text-[#74716c]">
                                          <?php if (!empty($lesson['duration_minutes'])): ?>
                                            <span><?= (int)$lesson['duration_minutes'] ?> min</span>
                                          <?php endif; ?>
                                          <?php if (!empty($lesson['content_type'])): ?>
                                            <span class="rounded-full border border-[#d9d6d0] bg-white px-2 py-0.5 text-[11px] font-medium text-[#171717] uppercase">
                                              <?= e((string)$lesson['content_type']) ?>
                                            </span>
                                          <?php endif; ?>
                                        </span>
                                      </li>
                                    <?php endforeach; ?>
                                  </ul>
                                <?php else: ?>
                                  <p class="text-xs text-[#74716c]">Module overview included in live and recorded sessions.</p>
                                <?php endif; ?>
                              </div>
                            </div>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </section>
                <?php endif; ?>

                <!-- Complete Full Syllabus Text (courses.full_syllabus) -->
                <?php if ($fullSylRaw !== ''): ?>
                  <section aria-labelledby="detailed-syllabus-heading" class="rounded-3xl border border-[#d9d6d0] bg-white p-6 shadow-[0_10px_30px_-20px_rgba(23,23,23,0.14)] sm:p-8" data-accordion-group>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                      <div>
                        <p class="text-xs font-semibold tracking-[0.12em] text-[#ff7a2f] uppercase">Complete Curriculum</p>
                        <h2 id="detailed-syllabus-heading" class="mt-1 text-xl font-medium tracking-[-0.02em] text-[#171717] sm:text-2xl">
                          Detailed Syllabus
                        </h2>
                      </div>
                      <?php if ($parsedSyllabus['mode'] === 'modules' && count($parsedSyllabus['sections']) > 1): ?>
                        <div class="flex items-center gap-2">
                          <button type="button" data-accordion-expand-all class="cursor-pointer rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 py-1.5 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]">
                            Expand All
                          </button>
                          <button type="button" data-accordion-collapse-all class="cursor-pointer rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-3.5 py-1.5 text-xs font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:text-[#1C5973]">
                            Collapse All
                          </button>
                        </div>
                      <?php endif; ?>
                    </div>

                    <?php if ($parsedSyllabus['mode'] === 'modules'): ?>
                      <div class="mt-5 space-y-3">
                        <?php foreach ($parsedSyllabus['sections'] as $sIdx => $sec):
                          $secPanelId = 'text-syl-panel-' . $sIdx;
                          $isOpen     = $sIdx === 0;
                        ?>
                          <div class="overflow-hidden rounded-2xl border border-[#d9d6d0] bg-[#f8f7f3]">
                            <h3>
                              <button
                                type="button"
                                data-accordion-toggle
                                aria-expanded="<?= $isOpen ? 'true' : 'false' ?>"
                                aria-controls="<?= e($secPanelId) ?>"
                                class="flex w-full cursor-pointer items-center justify-between gap-4 px-5 py-4 text-left transition-colors hover:bg-white/60"
                              >
                                <span class="flex items-center gap-3 min-w-0">
                                  <span class="grid size-7 shrink-0 place-items-center rounded-full bg-[#ff7a2f]/15 text-xs font-semibold text-[#ff7a2f] tabular-nums">
                                    <?= str_pad((string)($sIdx + 1), 2, '0', STR_PAD_LEFT) ?>
                                  </span>
                                  <span class="text-sm font-semibold text-[#171717] sm:text-base"><?= e($sec['title']) ?></span>
                                </span>
                                <i data-lucide="chevron-down" class="n3-accordion-chevron size-4 shrink-0 text-[#171717]"></i>
                              </button>
                            </h3>
                            <div id="<?= e($secPanelId) ?>" class="n3-accordion-panel" data-open="<?= $isOpen ? 'true' : 'false' ?>">
                              <div class="n3-accordion-inner">
                                <div class="space-y-3 border-t border-[#d9d6d0] bg-white px-5 py-4 text-sm leading-relaxed text-[#4a4845]">
                                  <?php foreach ($sec['paragraphs'] as $p): ?>
                                    <p><?= e($p) ?></p>
                                  <?php endforeach; ?>
                                  <?php if (!empty($sec['items'])): ?>
                                    <ul class="space-y-2">
                                      <?php foreach ($sec['items'] as $li): ?>
                                        <li class="flex items-start gap-2.5">
                                          <i data-lucide="check-circle-2" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                                          <span><?= e($li) ?></span>
                                        </li>
                                      <?php endforeach; ?>
                                    </ul>
                                  <?php endif; ?>
                                </div>
                              </div>
                            </div>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    <?php else: ?>
                      <div class="mt-5 rounded-2xl border border-[#efede7] bg-[#f8f7f3] p-5 text-sm leading-relaxed text-[#171717] sm:p-6">
                        <?php foreach ($parsedSyllabus['sections'] as $sec): ?>
                          <?php if (!empty($sec['paragraphs'])): ?>
                            <div class="space-y-3">
                              <?php foreach ($sec['paragraphs'] as $p): ?>
                                <p class="whitespace-pre-line text-[#3f3e3b]"><?= e($p) ?></p>
                              <?php endforeach; ?>
                            </div>
                          <?php endif; ?>
                          <?php if (!empty($sec['items'])): ?>
                            <ul class="<?= !empty($sec['paragraphs']) ? 'mt-4 ' : '' ?>space-y-2.5">
                              <?php foreach ($sec['items'] as $li): ?>
                                <li class="flex items-start gap-2.5 text-[#3f3e3b]">
                                  <i data-lucide="check-circle-2" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                                  <span><?= e($li) ?></span>
                                </li>
                              <?php endforeach; ?>
                            </ul>
                          <?php endif; ?>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </section>
                <?php elseif (empty($lmsModules)): ?>
                  <section class="rounded-3xl border border-[#d9d6d0] bg-white p-6 shadow-[0_10px_30px_-20px_rgba(23,23,23,0.14)] sm:p-8">
                    <p class="text-xs font-semibold tracking-[0.12em] text-[#ff7a2f] uppercase">Curriculum</p>
                    <h2 class="mt-1 text-xl font-medium tracking-[-0.02em] text-[#171717]">Syllabus Details</h2>
                    <p class="mt-3 text-sm leading-relaxed text-[#74716c]">
                      Detailed topic modules are provided upon enrollment inquiry or via the printable syllabus summary.
                    </p>
                  </section>
                <?php endif; ?>

                <!-- Key Learning Outcomes / Course Includes -->
                <?php if (!empty($rawIncludes)): ?>
                  <section aria-labelledby="outcomes-heading" class="rounded-3xl border border-[#d9d6d0] bg-white p-6 shadow-[0_10px_30px_-20px_rgba(23,23,23,0.14)] sm:p-8">
                    <p class="text-xs font-semibold tracking-[0.12em] text-[#1C5973] uppercase">What You Will Gain</p>
                    <h2 id="outcomes-heading" class="mt-1 text-xl font-medium tracking-[-0.02em] text-[#171717] sm:text-2xl">
                      Program Highlights &amp; Outcomes
                    </h2>
                    <ul class="mt-5 grid gap-3 sm:grid-cols-2">
                      <?php foreach ($rawIncludes as $inc): ?>
                        <li class="flex items-start gap-2.5 rounded-2xl border border-[#efede7] bg-[#f8f7f3] p-3.5 text-sm text-[#171717]">
                          <i data-lucide="check-circle-2" class="mt-0.5 size-4 shrink-0 text-[#1C5973]"></i>
                          <span><?= e((string)$inc) ?></span>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                  </section>
                <?php endif; ?>
              </div>

              <!-- Right Column: Sticky Course Summary Card -->
              <aside class="lg:sticky lg:top-28">
                <div class="overflow-hidden rounded-3xl border border-[#d9d6d0] bg-white shadow-[0_14px_34px_-18px_rgba(23,23,23,0.22)]">
                  <div class="relative h-44 overflow-hidden bg-[#142630]">
                    <?php if ($thumbUrl !== ''): ?>
                      <img
                        src="<?= e($thumbUrl) ?>"
                        alt="<?= e((string)$course['title']) ?>"
                        class="size-full object-cover"
                      />
                    <?php endif; ?>
                    <div class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/20 to-transparent"></div>
                    <?php if (!empty($course['course_code'])): ?>
                      <span class="absolute top-3 left-3 rounded-full bg-white/92 px-3 py-1 text-xs font-semibold text-[#171717]">
                        <?= e((string)$course['course_code']) ?>
                      </span>
                    <?php endif; ?>
                    <span class="absolute bottom-3 left-3 inline-flex items-center gap-1.5 rounded-full bg-[#1C5973]/95 px-3 py-1 text-xs font-medium text-white">
                      <i data-lucide="award" class="size-3.5 text-[#ffb07c]"></i>
                      ACESD Accredited
                    </span>
                  </div>

                  <div class="p-6">
                    <h2 class="text-lg leading-snug font-semibold text-[#171717]">
                      <?= e((string)$course['title']) ?>
                    </h2>

                    <div class="mt-4 flex flex-wrap items-baseline justify-between gap-2 border-b border-[#efede7] pb-4">
                      <div class="flex flex-wrap items-baseline gap-2">
                        <span class="text-3xl font-semibold tracking-tight text-[#171717]">
                          <?= e($pricing['payable_formatted']) ?>
                        </span>
                        <?php if (!empty($pricing['has_valid_discount']) && $pricing['original_formatted'] !== ''): ?>
                          <span class="text-sm text-[#74716c] line-through">
                            <?= e($pricing['original_formatted']) ?>
                          </span>
                        <?php endif; ?>
                      </div>
                      <?php if (!empty($pricing['has_valid_discount']) && (int)$pricing['discount_percent'] > 0): ?>
                        <span class="rounded-full bg-[#ff7a2f]/15 px-2.5 py-1 text-xs font-semibold text-[#ff7a2f]">
                          Save <?= (int)$pricing['discount_percent'] ?>%
                        </span>
                      <?php endif; ?>
                    </div>

                    <dl class="mt-4 space-y-2.5 text-sm">
                      <?php if (!empty($course['duration'])): ?>
                        <div class="flex items-center justify-between gap-3">
                          <dt class="text-[#74716c]">Duration</dt>
                          <dd class="font-medium text-[#171717]"><?= e((string)$course['duration']) ?></dd>
                        </div>
                      <?php endif; ?>
                      <?php if (!empty($course['eligibility'])): ?>
                        <div class="flex items-center justify-between gap-3">
                          <dt class="text-[#74716c]">Eligibility</dt>
                          <dd class="font-medium text-[#171717]"><?= e((string)$course['eligibility']) ?></dd>
                        </div>
                      <?php endif; ?>
                      <?php if ($startDateText !== ''): ?>
                        <div class="flex items-center justify-between gap-3">
                          <dt class="text-[#74716c]">Batch Start</dt>
                          <dd class="font-medium text-[#171717]"><?= e($startDateText) ?></dd>
                        </div>
                      <?php endif; ?>
                      <div class="flex items-center justify-between gap-3">
                        <dt class="text-[#74716c]">Certification</dt>
                        <dd class="font-medium text-[#1C5973]">ACESD Graded Credential</dd>
                      </div>
                    </dl>

                    <div class="mt-6 space-y-2.5">
                      <a
                        href="<?= e($enrollUrl) ?>"
                        class="n3-flip flex h-12 w-full items-center justify-center rounded-full bg-[#ff7a2f] px-6 text-sm font-semibold text-white transition-colors hover:bg-[#e86920]"
                      >
                        <span class="n3-flip-box">
                          <span class="n3-flip-face gap-2">Enroll Now <i data-lucide="arrow-right" class="size-4"></i></span>
                          <span aria-hidden="true" class="n3-flip-face n3-flip-back gap-2">Enroll Now <i data-lucide="arrow-right" class="size-4"></i></span>
                        </span>
                      </a>

                      <a
                        href="<?= e($downloadUrl) ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="flex h-11 w-full items-center justify-center gap-2 rounded-full border border-[#d9d6d0] bg-[#f8f7f3] px-5 text-sm font-medium text-[#171717] transition-colors hover:border-[#1C5973] hover:bg-white hover:text-[#1C5973]"
                      >
                        <i data-lucide="<?= $hasSyllabusPdf ? 'download' : 'file-text' ?>" class="size-4"></i>
                        <?= $hasSyllabusPdf ? 'Download Syllabus PDF' : 'Download / Print Syllabus' ?>
                      </a>
                    </div>
                  </div>
                </div>
              </aside>
            </div>
          </section>
        <?php endif; ?>
      </main>

      <?php require INCLUDES_PATH . '/public_footer.php'; ?>
    </div>
  </body>
</html>
