<?php
declare(strict_types=1);

/**
 * Shared ACESD Standardized Listing UI Components
 * Mirrors Tours & Travels architecture (page_header, KPI grid, compact filter bar,
 * mobile top/search/filter/pills, modern table, mobile record cards, pagination, empty states).
 */

if (!function_exists('renderListingPageHeader')) {
    function renderListingPageHeader(array $config): string
    {
        $title       = (string)($config['title'] ?? 'Management');
        $description = (string)($config['description'] ?? '');
        $badge       = (string)($config['badge'] ?? '');
        $breadcrumbs = (array)($config['breadcrumbs'] ?? []);
        $actions     = (string)($config['actions'] ?? '');
        $iconClass   = (string)($config['icon'] ?? 'fas fa-graduation-cap');

        ob_start();
        ?>
        <div class="desktop-header-wrapper">
            <div class="travel-page-header db-hero-card">
                <div class="db-hero-image-wrap" aria-hidden="true">
                    <div class="db-hero-emblem">
                        <i class="<?= e($iconClass) ?>"></i>
                    </div>
                </div>
                <div class="db-hero-left">
                    <?php if (!empty($breadcrumbs)): ?>
                    <nav class="travel-header-breadcrumbs" aria-label="Breadcrumb">
                        <?php foreach ($breadcrumbs as $i => $crumb): ?>
                            <?php if ($i > 0): ?>
                                <span class="travel-header-breadcrumb-sep" aria-hidden="true">&rsaquo;</span>
                            <?php endif; ?>
                            <?php if (!empty($crumb['url'])): ?>
                                <a href="<?= e((string)$crumb['url']) ?>" class="travel-header-breadcrumb-link">
                                    <?php if ($i === 0): ?>
                                        <i class="fas fa-home" aria-hidden="true"></i>
                                    <?php endif; ?>
                                    <span><?= e((string)$crumb['label']) ?></span>
                                </a>
                            <?php else: ?>
                                <span class="travel-header-breadcrumb-current"><?= e((string)$crumb['label']) ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </nav>
                    <?php endif; ?>

                    <h1 class="db-hero-greeting">
                        <span><?= e($title) ?></span>
                        <?php if ($badge !== ''): ?>
                            <span class="travel-header-badge">
                                <span class="pulse-indicator"></span>
                                <?= e($badge) ?>
                            </span>
                        <?php endif; ?>
                    </h1>

                    <?php if ($description !== ''): ?>
                        <p class="db-hero-subtitle"><?= e($description) ?></p>
                    <?php endif; ?>

                    <?php if ($actions !== ''): ?>
                        <div class="travel-header-actions">
                            <?= $actions ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}

if (!function_exists('renderListingKpiGrid')) {
    /**
     * @param array<int, array<string, mixed>> $cards
     */
    function renderListingKpiGrid(array $cards, string $gridId = 'listingKpiGrid', string $extraClass = ''): string
    {
        if (empty($cards)) {
            return '';
        }
        ob_start();
        ?>
        <div class="booking-kpi-grid <?= e($extraClass) ?>" id="<?= e($gridId) ?>">
            <?php foreach ($cards as $card):
                $isSelected  = !empty($card['selected']);
                $href        = (string)($card['href'] ?? '');
                $isClickable = !empty($card['clickable']) || $href !== '' || isset($card['filter_key']) || isset($card['status']);
                $tag         = $href !== '' ? 'a' : 'div';
                $tone        = (string)($card['tone'] ?? 'sky');
                $iconBg      = (string)($card['icon_class'] ?? 'icon-sky');
                $icon        = (string)($card['icon'] ?? 'fas fa-chart-simple');
                $label       = (string)($card['label'] ?? '');
                $value       = (string)($card['value'] ?? '0');
                $sub         = (string)($card['sub'] ?? '');
                $pulse       = !empty($card['pulse']);
                $tooltip     = (string)($card['title'] ?? '');
                $kpiKey      = (string)($card['kpi_key'] ?? '');

                $attrs = [];
                if ($href !== '') {
                    $attrs[] = 'href="' . e($href) . '"';
                } elseif ($isClickable) {
                    $attrs[] = 'role="button" tabindex="0"';
                }
                if ($tooltip !== '') {
                    $attrs[] = 'title="' . e($tooltip) . '"';
                }
                if (isset($card['filter_key'])) {
                    $attrs[] = 'data-filter-key="' . e((string)$card['filter_key']) . '"';
                    $attrs[] = 'data-filter-val="' . e((string)($card['filter_val'] ?? '')) . '"';
                }
                if (isset($card['status'])) {
                    $attrs[] = 'data-status="' . e((string)$card['status']) . '"';
                }
                if (isset($card['clear_key'])) {
                    $attrs[] = 'data-clear-key="' . e((string)$card['clear_key']) . '"';
                }
                if (isset($card['secondary_key'])) {
                    $attrs[] = 'data-secondary-key="' . e((string)$card['secondary_key']) . '"';
                    $attrs[] = 'data-secondary-val="' . e((string)($card['secondary_val'] ?? '')) . '"';
                }
                $attrs[] = 'data-tone="' . e($tone) . '"';
            ?>
            <<?= $tag ?> class="booking-kpi-card <?= $isSelected ? 'is-selected' : '' ?> <?= $isClickable ? 'is-clickable' : '' ?>" <?= implode(' ', $attrs) ?>>
                <div class="booking-kpi-top">
                    <span class="booking-kpi-label" title="<?= e($label) ?>"><?= e($label) ?></span>
                    <span class="booking-kpi-icon <?= e($iconBg) ?>">
                        <i class="<?= e($icon) ?>" aria-hidden="true"></i>
                    </span>
                </div>
                <div class="booking-kpi-val-row">
                    <div class="booking-kpi-val" <?= $kpiKey !== '' ? 'data-kpi="' . e($kpiKey) . '"' : '' ?>><?= e($value) ?></div>
                    <?php if ($isClickable): ?>
                        <span class="kpi-filter-tag" aria-hidden="true"><i class="fas fa-arrow-right"></i></span>
                    <?php endif; ?>
                </div>
            </<?= $tag ?>>
            <?php endforeach; ?>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}

if (!function_exists('renderListingMobileHeader')) {
    function renderListingMobileHeader(array $config): string
    {
        $title            = (string)($config['title'] ?? 'Records');
        $backUrl          = (string)($config['back_url'] ?? 'index.php');
        $actionHtml       = (string)($config['action_html'] ?? '');
        $formAction       = (string)($config['form_action'] ?? '');
        $search           = (string)($config['search'] ?? '');
        $searchPlaceholder = (string)($config['search_placeholder'] ?? 'Search records...');
        $filterPanelHtml  = (string)($config['filter_panel_html'] ?? '');
        $activeFilterCnt  = (int)($config['active_filter_count'] ?? 0);
        $pills            = (array)($config['pills'] ?? []);
        $showSearch       = !array_key_exists('show_search', $config) || (bool)$config['show_search'];
        $hiddenInputs     = (string)($config['hidden_inputs'] ?? '');

        ob_start();
        ?>
        <div class="mv-bookings-header">
            <div class="mv-top-bar">
                <div class="mv-top-bar-left">
                    <a href="<?= e($backUrl) ?>" class="mv-back-btn" title="Back" aria-label="Back">
                        <i class="fas fa-arrow-left"></i>
                    </a>
                    <h2 class="mv-page-title"><?= e($title) ?></h2>
                </div>
                <?= $actionHtml ?>
            </div>

            <?php if ($showSearch): ?>
            <div class="mv-search-bar-wrap">
                <form method="GET" action="<?= e($formAction) ?>" class="mv-search-form" id="mvSearchForm">
                    <?= $hiddenInputs ?>
                    <div class="mv-search-input-box">
                        <i class="fas fa-search mv-search-ico" id="mvSearchIcon" aria-hidden="true"></i>
                        <input type="text" name="search" id="mvSearchInput" placeholder="<?= e($searchPlaceholder) ?>" value="<?= e($search) ?>" autocomplete="off" />
                        <button type="button" class="mv-search-clear" id="mvSearchClearBtn" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <?php if ($filterPanelHtml !== ''): ?>
                    <button type="button" class="mv-filter-toggle <?= $activeFilterCnt > 0 ? 'active' : '' ?>" id="mvFilterToggleBtn" onclick="toggleMobileFilter()" title="Filter options" aria-label="Filter options" aria-expanded="false">
                        <i class="fas fa-sliders-h"></i>
                        <?php if ($activeFilterCnt > 0): ?>
                            <span class="mv-filter-badge"><?= $activeFilterCnt ?></span>
                        <?php endif; ?>
                    </button>
                    <?php endif; ?>
                </form>

                <?php if ($filterPanelHtml !== ''): ?>
                <div class="mv-filter-panel" id="mvFilterPanel" style="display: none;">
                    <?= $filterPanelHtml ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($pills)): ?>
            <div class="mv-status-scroll" id="listingMvStatusScroll">
                <?php foreach ($pills as $pill):
                    $pActive = !empty($pill['active']);
                    $pHref   = (string)($pill['href'] ?? '#');
                    $pLabel  = (string)($pill['label'] ?? '');
                    $pCount  = $pill['count'] ?? null;
                    $pAttrs  = [];
                    if (isset($pill['filter_key'])) {
                        $pAttrs[] = 'data-filter-key="' . e((string)$pill['filter_key']) . '"';
                        $pAttrs[] = 'data-filter-val="' . e((string)($pill['filter_val'] ?? '')) . '"';
                    }
                    if (isset($pill['status'])) {
                        $pAttrs[] = 'data-status="' . e((string)$pill['status']) . '"';
                    }
                    if (isset($pill['clear_key'])) {
                        $pAttrs[] = 'data-clear-key="' . e((string)$pill['clear_key']) . '"';
                    }
                    if (isset($pill['secondary_key'])) {
                        $pAttrs[] = 'data-secondary-key="' . e((string)$pill['secondary_key']) . '"';
                        $pAttrs[] = 'data-secondary-val="' . e((string)($pill['secondary_val'] ?? '')) . '"';
                    }
                ?>
                <a href="<?= e($pHref) ?>" class="mv-pill <?= $pActive ? 'active' : '' ?>" <?= implode(' ', $pAttrs) ?>>
                    <span><?= e($pLabel) ?></span>
                    <?php if ($pCount !== null): ?>
                        <span class="mv-pill-cnt"><?= number_format((int)$pCount) ?></span>
                    <?php endif; ?>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}

if (!function_exists('renderListingSectionHeader')) {
    function renderListingSectionHeader(string $title, int $totalRecords, string $pillId = 'totalRecordsPill'): string
    {
        ob_start();
        ?>
        <div class="section-header">
            <h3 class="section-title"><?= e($title) ?></h3>
            <div class="total-records-box">
                <i class="fas fa-layer-group" aria-hidden="true"></i>
                <span class="total-records-label">Total Records:</span>
                <span class="total-records-badge" id="<?= e($pillId) ?>"><?= number_format($totalRecords) ?></span>
            </div>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}

if (!function_exists('renderListingEmptyState')) {
    function renderListingEmptyState(string $title, string $description, string $actionHtml = '', string $icon = 'far fa-folder-open'): string
    {
        ob_start();
        ?>
        <div class="no-data-message">
            <div class="no-data-icon"><i class="<?= e($icon) ?>" aria-hidden="true"></i></div>
            <h4 class="font-bold text-slate-800 text-base mb-1.5"><?= e($title) ?></h4>
            <p class="text-slate-500 text-xs sm:text-sm mb-0"><?= e($description) ?></p>
            <?php if ($actionHtml !== ''): ?>
                <div class="mt-3 flex justify-center gap-2 flex-wrap">
                    <?= $actionHtml ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}

if (!function_exists('renderListingPagination')) {
    function renderListingPagination(
        string $basePath,
        array $queryParams,
        int $currentPage,
        int $totalPages,
        int $totalRecords,
        int $perPage,
        string $wrapperId = 'listingPaginationWrapper',
        string $noun = 'record(s)'
    ): string {
        $from = $totalRecords > 0 ? (($currentPage - 1) * $perPage) + 1 : 0;
        $to   = min($currentPage * $perPage, $totalRecords);

        $buildUrl = static function (int $p) use ($basePath, $queryParams): string {
            $q = array_filter(
                array_merge($queryParams, ['page' => $p]),
                static fn($v) => $v !== null && $v !== ''
            );
            $sep = str_contains($basePath, '?') ? '&' : '?';
            return $basePath . (!empty($q) ? $sep . http_build_query($q) : '');
        };

        ob_start();
        ?>
        <div id="<?= e($wrapperId) ?>" class="no-print">
            <?php if ($totalRecords > 0): ?>
            <div class="pagination-wrapper">
                <div class="pagination-info">
                    Showing <span><?= number_format($from) ?>&ndash;<?= number_format($to) ?></span> of <span><?= number_format($totalRecords) ?></span> <?= e($noun) ?>
                </div>
                <?php if ($totalPages > 1): ?>
                <div class="pagination" role="navigation" aria-label="Pagination">
                    <a href="<?= e($buildUrl(max(1, $currentPage - 1))) ?>" class="<?= $currentPage <= 1 ? 'disabled' : '' ?>" title="Previous Page" aria-label="Previous Page" data-page="<?= max(1, $currentPage - 1) ?>">&#10094;</a>
                    <?php
                        $rangeStart = max(1, $currentPage - 1);
                        $rangeEnd   = min($totalPages, $rangeStart + 2);
                        if ($rangeEnd - $rangeStart < 2 && $rangeStart > 1) {
                            $rangeStart = max(1, $rangeEnd - 2);
                        }
                        if ($rangeStart > 1):
                    ?>
                        <a href="<?= e($buildUrl(1)) ?>" data-page="1">1</a>
                        <?php if ($rangeStart > 2): ?><span class="dots">...</span><?php endif; ?>
                    <?php endif; ?>
                    <?php for ($i = $rangeStart; $i <= $rangeEnd; $i++): ?>
                        <a href="<?= e($buildUrl($i)) ?>" class="<?= $i === $currentPage ? 'active' : '' ?>" data-page="<?= $i ?>" <?= $i === $currentPage ? 'aria-current="page"' : '' ?>><?= $i ?></a>
                    <?php endfor; ?>
                    <?php if ($rangeEnd < $totalPages): ?>
                        <?php if ($rangeEnd < $totalPages - 1): ?><span class="dots">...</span><?php endif; ?>
                        <a href="<?= e($buildUrl($totalPages)) ?>" class="<?= $currentPage === $totalPages ? 'active' : '' ?>" data-page="<?= $totalPages ?>"><?= $totalPages ?></a>
                    <?php endif; ?>
                    <a href="<?= e($buildUrl(min($totalPages, $currentPage + 1))) ?>" class="<?= $currentPage >= $totalPages ? 'disabled' : '' ?>" title="Next Page" aria-label="Next Page" data-page="<?= min($totalPages, $currentPage + 1) ?>">&#10095;</a>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
        return (string)ob_get_clean();
    }
}

if (!function_exists('renderListingStatusPill')) {
    function renderListingStatusPill(string $label, string $variant = 'info'): string
    {
        $cls = match ($variant) {
            'success', 'completed', 'active', 'verified', 'valid', 'issued', 'paid' => 'completed',
            'warning', 'pending', 'partial', 'correction_required' => 'pending',
            'info', 'in-progress', 'under_review', 'approved' => 'in-progress',
            'purple', 'assigned', 'waived' => 'assigned',
            'danger', 'rejected', 'revoked', 'failed', 'unpaid' => 'rejected',
            default => 'cancelled',
        };
        return '<span class="cust-toggle-pill ' . e($cls) . '">'
             . '<span class="toggle-pulse-dot ' . e($cls) . '"></span>'
             . '<span class="toggle-label-text">' . e($label) . '</span>'
             . '</span>';
    }
}

if (!function_exists('renderListingPerPageOptions')) {
    function renderListingPerPageOptions(int $currentLimit, array $options = [10, 15, 20, 25, 50, 100]): string
    {
        if (!in_array($currentLimit, $options, true)) {
            $options[] = $currentLimit;
            sort($options);
        }
        $html = '';
        foreach ($options as $opt) {
            $sel = $currentLimit === $opt ? 'selected' : '';
            $html .= '<option value="' . (int)$opt . '" ' . $sel . '>' . (int)$opt . ' / page</option>';
        }
        return $html;
    }
}

if (!function_exists('renderListingActionMenuWrap')) {
    /**
     * Render a Tours & Travels style single-control Actions dropdown menu wrap.
     */
    function renderListingActionMenuWrap(string $itemsHtml, string $label = 'Actions'): string
    {
        if (trim($itemsHtml) === '') {
            return '<span class="text-xs text-slate-400">&mdash;</span>';
        }
        return '<div class="action-dropdown-wrap">'
             . '<button type="button" class="action-toggle-btn" onclick="toggleActions(this, event)" title="' . e($label) . '" aria-label="' . e($label) . '" aria-expanded="false">'
             . '<i class="fas fa-ellipsis-v" aria-hidden="true"></i> <span>' . e($label) . '</span>'
             . '</button>'
             . '<div class="action-dropdown-menu">' . $itemsHtml . '</div>'
             . '</div>';
    }
}
