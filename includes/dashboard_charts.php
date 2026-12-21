<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

/**
 * Zero-dependency, accessible, responsive SVG dashboard chart & filter components.
 * Works cleanly under strict CSP (script-src 'self') and offline/cPanel environments.
 */

function renderDashboardDateFilterBar(array $range, string $actionUrl = 'index.php', string $trailingActionHtml = ''): string
{
    $presets = [
        'today'      => 'Today',
        'this_week'  => 'This Week',
        'this_month' => 'This Month',
        'last_month' => 'Last Month',
        'this_year'  => 'This Year',
        'all_time'   => 'All Time',
        'custom'     => 'Custom Range',
    ];
    $activePreset = (string)($range['preset'] ?? 'this_month');
    $fromVal      = (string)($range['from'] ?? '');
    $toVal        = (string)($range['to'] ?? '');
    $isCustom     = $activePreset === 'custom';

    ob_start();
    ?>
    <form method="GET" action="<?= e($actionUrl) ?>" class="dash-filter-form flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:items-center" id="dashDateFilterForm">
        <div class="flex w-full items-center gap-2 sm:w-auto">
            <label for="dashRangeSelect" class="sr-only">Date range</label>
            <div class="relative min-w-0 flex-1 sm:w-[176px] sm:flex-none">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400" aria-hidden="true">
                    <i class="fas fa-calendar-days text-xs text-[#0284C7]"></i>
                </span>
                <select
                    name="range"
                    id="dashRangeSelect"
                    class="dash-compact-select h-9 w-full cursor-pointer appearance-none rounded-xl border border-slate-200/90 bg-slate-50/90 py-1.5 pr-7 pl-8 font-semibold text-[#0B1F3A] shadow-xs transition hover:border-slate-300 hover:bg-white focus:border-[#0284C7] focus:bg-white focus:ring-2 focus:ring-[#0284C7]/20 focus:outline-none sm:h-10 sm:pl-9 sm:pr-8"
                >
                    <?php foreach ($presets as $val => $lbl): ?>
                        <option value="<?= e($val) ?>" <?= $activePreset === $val ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400" aria-hidden="true">
                    <i class="fas fa-chevron-down text-[10px]"></i>
                </span>
            </div>

            <?php if ($activePreset !== 'this_month'): ?>
                <a
                    href="<?= e($actionUrl) ?>"
                    class="inline-flex h-11 w-11 shrink-0 items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 no-underline shadow-xs transition hover:border-slate-300 hover:bg-slate-50 hover:text-[#0B1F3A] sm:h-10 sm:w-auto sm:px-3"
                    title="Reset to This Month"
                    aria-label="Reset to This Month"
                >
                    <i class="fas fa-rotate-left text-[11px]" aria-hidden="true"></i>
                    <span class="hidden sm:inline">Reset</span>
                </a>
            <?php endif; ?>

            <?= $trailingActionHtml ?>
        </div>

        <div id="dashCustomDates" class="<?= $isCustom ? 'grid sm:flex' : 'hidden' ?> w-full grid-cols-1 items-end gap-2 rounded-xl border border-slate-200/80 bg-slate-50/80 p-2.5 min-[380px]:grid-cols-2 sm:w-auto sm:flex-wrap sm:items-center sm:border-0 sm:bg-transparent sm:p-0">
            <label class="flex min-w-0 flex-col gap-1 sm:flex-row sm:items-center sm:gap-1.5">
                <span class="text-[10.5px] font-bold tracking-wide text-slate-500 uppercase sm:sr-only">From</span>
                <input
                    type="date"
                    name="date_from"
                    value="<?= e($fromVal) ?>"
                    aria-label="From date"
                    class="h-11 w-full rounded-xl border border-slate-200 bg-white px-2.5 text-base font-medium text-[#0B1F3A] focus:border-[#0284C7] focus:ring-2 focus:ring-[#0284C7]/20 focus:outline-none sm:h-10 sm:w-auto sm:text-xs"
                />
            </label>
            <span class="hidden text-xs font-semibold text-slate-400 sm:inline">to</span>
            <label class="flex min-w-0 flex-col gap-1 sm:flex-row sm:items-center sm:gap-1.5">
                <span class="text-[10.5px] font-bold tracking-wide text-slate-500 uppercase sm:sr-only">To</span>
                <input
                    type="date"
                    name="date_to"
                    value="<?= e($toVal) ?>"
                    aria-label="To date"
                    class="h-11 w-full rounded-xl border border-slate-200 bg-white px-2.5 text-base font-medium text-[#0B1F3A] focus:border-[#0284C7] focus:ring-2 focus:ring-[#0284C7]/20 focus:outline-none sm:h-10 sm:w-auto sm:text-xs"
                />
            </label>
            <button
                type="submit"
                class="inline-flex h-11 cursor-pointer items-center justify-center gap-1.5 rounded-xl border-0 bg-[#0B1F3A] px-4 text-xs font-bold text-white shadow-xs transition hover:bg-[#14335c] min-[380px]:col-span-2 sm:col-span-1 sm:h-10"
            >
                <i class="fas fa-check text-[10px]" aria-hidden="true"></i>
                <span>Apply Range</span>
            </button>
        </div>
    </form>
    <script>
    (function() {
        var sel = document.getElementById('dashRangeSelect');
        var box = document.getElementById('dashCustomDates');
        var frm = document.getElementById('dashDateFilterForm');
        if (!sel || !frm) return;
        function syncCustomBox(isCustom) {
            if (!box) return;
            if (isCustom) {
                box.classList.remove('hidden');
                box.classList.add('grid', 'sm:flex');
            } else {
                box.classList.add('hidden');
                box.classList.remove('grid', 'sm:flex');
            }
        }
        sel.addEventListener('change', function() {
            if (sel.value === 'custom') {
                syncCustomBox(true);
            } else {
                syncCustomBox(false);
                frm.submit();
            }
        });
    })();
    </script>
    <?php
    return (string)ob_get_clean();
}

/**
 * Responsive grouped bar chart (e.g. Monthly Enrollments vs Valid Certificates Issued).
 */
function renderGroupedBarChartSvg(array $months, array $seriesA, array $seriesB, string $labelA = 'Enrollments', string $labelB = 'Certificates Issued'): string
{
    $count = count($months);
    if ($count === 0) {
        return '<div class="text-center py-8 text-xs text-slate-400">No monthly data available.</div>';
    }
    $allVals = array_merge($seriesA, $seriesB, [0]);
    $maxRaw  = max($allVals);
    $hasData = $maxRaw > 0;
    $yMax    = $hasData ? (int)(ceil($maxRaw / 4) * 4) : 4;
    if ($yMax < 4) $yMax = 4;

    $w = 560; $h = 230;
    $padL = 36; $padR = 14; $padT = 18; $padB = 42;
    $plotW = $w - $padL - $padR;
    $plotH = $h - $padT - $padB;
    $groupW = $plotW / $count;
    $barW   = min(24, max(10, ($groupW * 0.32)));
    $gap    = 5;

    // Detect if months cross calendar years
    $years = array_unique(array_map(static fn($m) => (string)($m['year'] ?? ''), $months));
    $crossYear = count($years) > 1;

    ob_start();
    ?>
    <div class="w-full">
        <div class="flex flex-wrap items-center gap-4 text-[11px] font-semibold text-slate-600 mb-2">
            <span class="inline-flex items-center gap-1.5"><span class="inline-block size-2.5 rounded-sm" style="background:#0B1F3A;"></span> <?= e($labelA) ?></span>
            <span class="inline-flex items-center gap-1.5"><span class="inline-block size-2.5 rounded-sm" style="background:#0284C7;"></span> <?= e($labelB) ?></span>
        </div>
        <div class="w-full overflow-hidden">
            <svg viewBox="0 0 <?= $w ?> <?= $h ?>" class="w-full h-auto block" role="img" aria-label="<?= e($labelA . ' and ' . $labelB . ' monthly comparison chart') ?>">
                <?php for ($g = 0; $g <= 4; $g++):
                    $tickVal = (int)round(($yMax / 4) * $g);
                    $gy = $padT + $plotH - (($plotH / 4) * $g);
                ?>
                    <line x1="<?= $padL ?>" y1="<?= $gy ?>" x2="<?= $w - $padR ?>" y2="<?= $gy ?>" stroke="<?= $g === 0 ? '#cbd5e1' : '#e2e8f0' ?>" stroke-width="1" />
                    <text x="<?= $padL - 8 ?>" y="<?= $gy + 4 ?>" text-anchor="end" font-size="10" fill="#64748b" font-family="Inter, sans-serif"><?= $tickVal ?></text>
                <?php endfor; ?>

                <?php foreach ($months as $i => $m):
                    $valA = (int)($seriesA[$i] ?? 0);
                    $valB = (int)($seriesB[$i] ?? 0);
                    $cx   = $padL + ($i * $groupW) + ($groupW / 2);
                    $hA   = $hasData ? max($valA > 0 ? 3 : 0, ($valA / $yMax) * $plotH) : 0;
                    $hB   = $hasData ? max($valB > 0 ? 3 : 0, ($valB / $yMax) * $plotH) : 0;
                    $xA   = $cx - $gap / 2 - $barW;
                    $xB   = $cx + $gap / 2;
                    $yA   = $padT + $plotH - $hA;
                    $yB   = $padT + $plotH - $hB;
                    $mLbl = $crossYear ? (string)$m['label'] : (string)$m['short'];
                ?>
                    <g>
                        <rect x="<?= round($xA, 1) ?>" y="<?= round($yA, 1) ?>" width="<?= round($barW, 1) ?>" height="<?= round($hA, 1) ?>" rx="4" fill="#0B1F3A">
                            <title><?= e($m['label'] . ' — ' . $labelA . ': ' . number_format($valA)) ?></title>
                        </rect>
                        <?php if ($valA > 0): ?>
                            <text x="<?= round($xA + $barW / 2, 1) ?>" y="<?= round($yA - 4, 1) ?>" text-anchor="middle" font-size="9" font-weight="700" fill="#0B1F3A"><?= $valA ?></text>
                        <?php endif; ?>
                    </g>
                    <g>
                        <rect x="<?= round($xB, 1) ?>" y="<?= round($yB, 1) ?>" width="<?= round($barW, 1) ?>" height="<?= round($hB, 1) ?>" rx="4" fill="#0284C7">
                            <title><?= e($m['label'] . ' — ' . $labelB . ': ' . number_format($valB)) ?></title>
                        </rect>
                        <?php if ($valB > 0): ?>
                            <text x="<?= round($xB + $barW / 2, 1) ?>" y="<?= round($yB - 4, 1) ?>" text-anchor="middle" font-size="9" font-weight="700" fill="#0284C7"><?= $valB ?></text>
                        <?php endif; ?>
                    </g>
                    <text x="<?= round($cx, 1) ?>" y="<?= $padT + $plotH + 18 ?>" text-anchor="middle" font-size="10.5" font-weight="600" fill="#475569"><?= e($mLbl) ?></text>
                <?php endforeach; ?>
            </svg>
        </div>
        <?php if (!$hasData): ?>
            <p class="text-center text-xs text-slate-400 mt-1 mb-0">No enrollments or certificates recorded during the last 6 months yet.</p>
        <?php endif; ?>
    </div>
    <?php
    return (string)ob_get_clean();
}

/**
 * Responsive single-series vertical bar chart (Institute Monthly Enrollment Growth).
 */
function renderSingleBarChartSvg(array $months, array $values, string $seriesLabel = 'Enrollments'): string
{
    $count   = count($months);
    $maxRaw  = empty($values) ? 0 : max($values);
    $hasData = $maxRaw > 0;
    $yMax    = $hasData ? (int)(ceil($maxRaw / 4) * 4) : 4;
    if ($yMax < 4) $yMax = 4;

    $w = 520; $h = 215;
    $padL = 34; $padR = 14; $padT = 18; $padB = 38;
    $plotW  = $w - $padL - $padR;
    $plotH  = $h - $padT - $padB;
    $groupW = $count > 0 ? ($plotW / $count) : $plotW;
    $barW   = min(38, max(16, $groupW * 0.52));

    $years     = array_unique(array_map(static fn($m) => (string)($m['year'] ?? ''), $months));
    $crossYear = count($years) > 1;

    ob_start();
    ?>
    <div class="w-full overflow-hidden">
        <svg viewBox="0 0 <?= $w ?> <?= $h ?>" class="w-full h-auto block" role="img" aria-label="<?= e($seriesLabel . ' monthly bar chart') ?>">
            <?php for ($g = 0; $g <= 4; $g++):
                $tickVal = (int)round(($yMax / 4) * $g);
                $gy = $padT + $plotH - (($plotH / 4) * $g);
            ?>
                <line x1="<?= $padL ?>" y1="<?= $gy ?>" x2="<?= $w - $padR ?>" y2="<?= $gy ?>" stroke="<?= $g === 0 ? '#cbd5e1' : '#e2e8f0' ?>" stroke-width="1" />
                <text x="<?= $padL - 8 ?>" y="<?= $gy + 4 ?>" text-anchor="end" font-size="10" fill="#64748b"><?= $tickVal ?></text>
            <?php endfor; ?>

            <?php foreach ($months as $i => $m):
                $val  = (int)($values[$i] ?? 0);
                $cx   = $padL + ($i * $groupW) + ($groupW / 2);
                $bh   = $hasData ? max($val > 0 ? 4 : 0, ($val / $yMax) * $plotH) : 0;
                $bx   = $cx - ($barW / 2);
                $by   = $padT + $plotH - $bh;
                $mLbl = $crossYear ? (string)$m['label'] : (string)$m['short'];
            ?>
                <g>
                    <rect x="<?= round($bx, 1) ?>" y="<?= round($by, 1) ?>" width="<?= round($barW, 1) ?>" height="<?= round($bh, 1) ?>" rx="5" fill="#0B1F3A">
                        <title><?= e($m['label'] . ' — ' . $seriesLabel . ': ' . number_format($val)) ?></title>
                    </rect>
                    <?php if ($val > 0): ?>
                        <text x="<?= round($cx, 1) ?>" y="<?= round($by - 5, 1) ?>" text-anchor="middle" font-size="10" font-weight="700" fill="#0B1F3A"><?= $val ?></text>
                    <?php endif; ?>
                    <text x="<?= round($cx, 1) ?>" y="<?= $padT + $plotH + 18 ?>" text-anchor="middle" font-size="10.5" font-weight="600" fill="#475569"><?= e($mLbl) ?></text>
                </g>
            <?php endforeach; ?>
        </svg>
        <?php if (!$hasData): ?>
            <p class="text-center text-xs text-slate-400 mt-1 mb-0">No enrollments recorded in the last 6 months yet.</p>
        <?php endif; ?>
    </div>
    <?php
    return (string)ob_get_clean();
}

/**
 * Responsive SVG Donut Chart with exact counts & percentages (Registration Sources).
 *
 * @param array<int, array{label:string,value:int,color:string}> $segments
 */
function renderDonutChartSvg(array $segments, int $total, string $centerLabel = 'Students'): string
{
    if ($total <= 0) {
        ob_start();
        ?>
        <div class="flex flex-col items-center justify-center py-6 text-center">
            <div class="size-24 rounded-full border-[10px] border-slate-100 flex items-center justify-center mb-3">
                <span class="text-lg font-extrabold text-slate-400">0</span>
            </div>
            <div class="text-xs font-semibold text-slate-600">No students registered yet</div>
            <div class="text-[11px] text-slate-400 mt-0.5">Source breakdown appears once students are added.</div>
        </div>
        <?php
        return (string)ob_get_clean();
    }

    $r = 60;
    $cx = 80; $cy = 80;
    $circ = 2 * M_PI * $r;
    $offset = 0.0;

    ob_start();
    ?>
    <div class="flex flex-col sm:flex-row items-center gap-5">
        <svg viewBox="0 0 160 160" class="w-36 h-36 sm:w-40 sm:h-40 shrink-0" role="img" aria-label="Registration sources donut chart">
            <circle cx="<?= $cx ?>" cy="<?= $cy ?>" r="<?= $r ?>" fill="none" stroke="#f1f5f9" stroke-width="22" />
            <?php foreach ($segments as $seg):
                $val = max(0, (int)($seg['value'] ?? 0));
                if ($val === 0) continue;
                $dash = ($val / $total) * $circ;
                $pct  = round(($val / $total) * 100, 1);
            ?>
                <circle
                    cx="<?= $cx ?>" cy="<?= $cy ?>" r="<?= $r ?>"
                    fill="none"
                    stroke="<?= e($seg['color']) ?>"
                    stroke-width="22"
                    stroke-dasharray="<?= round($dash, 2) ?> <?= round($circ, 2) ?>"
                    stroke-dashoffset="<?= round(-$offset, 2) ?>"
                    transform="rotate(-90 <?= $cx ?> <?= $cy ?>)"
                >
                    <title><?= e($seg['label'] . ': ' . number_format($val) . ' (' . $pct . '%)') ?></title>
                </circle>
            <?php
                $offset += $dash;
            endforeach; ?>
            <text x="<?= $cx ?>" y="<?= $cy - 2 ?>" text-anchor="middle" font-size="22" font-weight="800" fill="#0B1F3A"><?= number_format($total) ?></text>
            <text x="<?= $cx ?>" y="<?= $cy + 14 ?>" text-anchor="middle" font-size="9" font-weight="700" fill="#64748b" letter-spacing="0.06em"><?= e(strtoupper($centerLabel)) ?></text>
        </svg>

        <div class="w-full min-w-0 space-y-2.5">
            <?php foreach ($segments as $seg):
                $val = max(0, (int)($seg['value'] ?? 0));
                $pct = $total > 0 ? round(($val / $total) * 100, 1) : 0.0;
            ?>
                <div class="flex items-center justify-between gap-2 text-xs">
                    <span class="inline-flex items-center gap-2 min-w-0">
                        <span class="inline-block size-3 rounded-full shrink-0" style="background:<?= e($seg['color']) ?>;"></span>
                        <span class="font-semibold text-slate-700 truncate"><?= e($seg['label']) ?></span>
                    </span>
                    <span class="shrink-0 font-mono text-slate-600">
                        <strong class="text-[#0B1F3A]"><?= number_format($val) ?></strong>
                        <span class="text-slate-400 ml-1">(<?= number_format($pct, 1) ?>%)</span>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
    return (string)ob_get_clean();
}
