<?php
declare(strict_types=1);

$requiredPermission = 'dashboard_view';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('notif_error', 'Security token invalid or expired.');
    } else {
        $act = (string)($_POST['action'] ?? '');
        if ($act === 'mark_read') {
            $nid = (int)($_POST['notification_id'] ?? 0);
            if ($nid > 0) {
                markNotificationRead($nid, 'admin', 0);
            }
            flashSet('notif_success', 'Notification marked as read.');
        } elseif ($act === 'mark_all_read') {
            markAllNotificationsRead('admin', 0);
            flashSet('notif_success', 'All notifications marked as read.');
        }
    }
    header('Location: index.php' . (isset($_GET['unread']) ? '?unread=1' : '') . (isset($_GET['category']) ? '&category=' . urlencode($_GET['category']) : '') . (isset($_GET['date_range']) ? '&date_range=' . urlencode($_GET['date_range']) : ''));
    exit;
}

// Parse filters
$search       = trim((string)($_GET['search'] ?? ''));
$category     = trim((string)($_GET['category'] ?? 'all'));
$readStatus   = trim((string)($_GET['read_status'] ?? 'all'));
$dateRange    = trim((string)($_GET['date_range'] ?? 'all'));
$page         = max(1, (int)($_GET['page'] ?? 1));
$limit        = in_array((int)($_GET['limit'] ?? 20), [10, 20, 50], true) ? (int)($_GET['limit'] ?? 20) : 20;
$unreadOnly   = !empty($_GET['unread']);
$offset       = ($page - 1) * $limit;

// Build query with filters
$pdo = getPdo();
$where  = ['n.`recipient_type` = "admin"'];
$params = [];

if ($unreadOnly) {
    $where[] = 'n.`is_read` = 0';
} elseif ($readStatus === 'read') {
    $where[] = 'n.`is_read` = 1';
} elseif ($readStatus === 'unread') {
    $where[] = 'n.`is_read` = 0';
}

if ($category !== 'all') {
    $where[] = 'n.`event_type` = :category';
    $params[':category'] = $category;
}

if ($search !== '') {
    $s = '%' . $search . '%';
    $where[] = '(n.`title` LIKE :s1 OR n.`message` LIKE :s2 OR n.`entity_type` LIKE :s3)';
    $params[':s1'] = $params[':s2'] = $params[':s3'] = $s;
}

// Date range filter
$dateWhere = '';
switch ($dateRange) {
    case 'today':
        $dateWhere = 'DATE(n.`created_at`) = CURDATE()';
        break;
    case 'yesterday':
        $dateWhere = 'DATE(n.`created_at`) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)';
        break;
    case 'last_7_days':
        $dateWhere = 'n.`created_at` >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
        break;
    case 'last_30_days':
        $dateWhere = 'n.`created_at` >= DATE_SUB(NOW(), INTERVAL 30 DAY)';
        break;
    case 'custom':
        if (!empty($_GET['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date_from'])) {
            $dateWhere = 'DATE(n.`created_at`) >= :df';
            $params[':df'] = $_GET['date_from'];
        }
        if (!empty($_GET['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date_to'])) {
            $dateWhere .= ($dateWhere ? ' AND ' : '') . 'DATE(n.`created_at`) <= :dt';
            $params[':dt'] = $_GET['date_to'];
        }
        break;
}
if ($dateWhere) {
    $where[] = $dateWhere;
}

$whereSql = implode(' AND ', $where);

// Get total count for summary cards
$totalStmt = $pdo->prepare("SELECT COUNT(*) FROM `notifications` n WHERE {$whereSql}");
$totalStmt->execute($params);
$totalCount = (int)$totalStmt->fetchColumn();

// Get unread count
$unreadStmt = $pdo->prepare("SELECT COUNT(*) FROM `notifications` n WHERE {$whereSql} AND n.`is_read` = 0");
$unreadStmt->execute($params);
$unreadCount = (int)$unreadStmt->fetchColumn();

// Get read count
$readStmt = $pdo->prepare("SELECT COUNT(*) FROM `notifications` n WHERE {$whereSql} AND n.`is_read` = 1");
$readStmt->execute($params);
$readCount = (int)$readStmt->fetchColumn();

// Get today count
$todayStmt = $pdo->prepare("SELECT COUNT(*) FROM `notifications` n WHERE {$whereSql} AND DATE(n.`created_at`) = CURDATE()");
$todayStmt->execute($params);
$todayCount = (int)$todayStmt->fetchColumn();

// Get paginated list
$listStmt = $pdo->prepare("
    SELECT n.* FROM `notifications` n
    WHERE {$whereSql}
    ORDER BY n.`is_read` ASC, n.`id` DESC
    LIMIT :lim OFFSET :off
");
foreach ($params as $k => $v) {
    $listStmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$listStmt->bindValue(':lim', $limit, PDO::PARAM_INT);
$listStmt->bindValue(':off', $offset, PDO::PARAM_INT);
$listStmt->execute();
$list = $listStmt->fetchAll();

// Get available categories for filter
$catStmt = $pdo->query("SELECT DISTINCT `event_type` FROM `notifications` WHERE `recipient_type` = 'admin' ORDER BY `event_type`");
$categories = array_column($catStmt->fetchAll(), 'event_type');

$totalPages = max(1, (int)ceil($totalCount / $limit));

$flashSuccess = flashGet('notif_success');
$flashError   = flashGet('notif_error');
$csrf         = ensureCsrfToken();

// Category display names
$categoryLabels = [
    'certificate_request' => 'Certificate Requests',
    'certificate_request_correction' => 'Corrections Required',
    'certificate_request_rejected' => 'Rejections',
    'certificate_request_approved' => 'Approvals',
    'certificate_issued' => 'Certificates Issued',
    'certificate_fee_waived' => 'Fee Waivers',
    'certificate_delivered' => 'Deliveries',
    'institute_payment_submitted' => 'Payments Submitted',
    'institute_payment_verified' => 'Payments Verified',
    'institute_payment_rejected' => 'Payments Rejected',
    'institute_payment_reversed' => 'Payments Reversed',
    'certificate_delivered' => 'Deliveries',
    'institute_application_submitted' => 'Institute Applications',
    'institute_approved' => 'Institute Approvals',
    'institute_status_suspended' => 'Suspensions',
    'institute_status_active' => 'Reactivations',
    'institute_status_inactive' => 'Deactivations',
    'student_inquiry_received' => 'Student Inquiries',
    'student_inquiry_accepted' => 'Student Approvals',
    'institute_payment_reversed' => 'Payments Reversed',
];
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Notification Centre — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">

    <?php if ($flashSuccess): ?>
    <script>
      document.addEventListener('DOMContentLoaded', function() {
        if (window.AcesdToast) {
          AcesdToast.success('Success', <?= json_encode($flashSuccess, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
        }
      });
    </script>
    <?php endif; ?>
    <?php if ($flashError): ?>
    <script>
      document.addEventListener('DOMContentLoaded', function() {
        if (window.AcesdToast) {
          AcesdToast.error('Error', <?= json_encode($flashError, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
        }
      });
    </script>
    <?php endif; ?>

    <!-- Page Header -->
    <?= renderListingPageHeader([
        'title'       => 'Notification Centre',
        'description' => 'Manage all your notifications and important updates.',
        'icon'        => 'fas fa-bell',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Notification Centre'],
        ],
        'actions'     => '',
    ]) ?>

    <!-- Summary Cards -->
    <?= renderListingKpiGrid([
        ['kpi_key' => 'total', 'label' => 'Total Notifications', 'value' => number_format($totalCount), 'sub' => 'All time', 'icon' => 'fas fa-bell', 'icon_class' => 'icon-navy', 'tone' => 'navy'],
        ['kpi_key' => 'unread', 'label' => 'Unread', 'value' => number_format($unreadCount), 'sub' => 'Requires attention', 'icon' => 'fas fa-bell', 'icon_class' => 'icon-sky', 'tone' => 'sky'],
        ['kpi_key' => 'read', 'label' => 'Read', 'value' => number_format($readCount), 'sub' => 'Previously viewed', 'icon' => 'fas fa-check-circle', 'icon_class' => 'icon-emerald', 'tone' => 'emerald'],
        ['kpi_key' => 'today', 'label' => 'Today', 'value' => number_format($todayCount), 'sub' => 'New since midnight', 'icon' => 'fas fa-calendar-day', 'icon_class' => 'icon-amber', 'tone' => 'amber'],
    ], 'notifKpiGrid') ?>

    <!-- Filter Bar -->
    <form method="GET" action="index.php" id="notifFilterForm" class="filter-bar-compact mb-4">
        <div class="fbc-search" style="flex: 1; min-width: 200px;">
            <i class="fa-solid fa-magnifying-glass fbc-search-icon"></i>
            <input type="text" name="search" id="desktopSearchInput" value="<?= e($search) ?>" placeholder="Search title, message, reference…" autocomplete="off">
            <button type="button" id="searchClearBtn" class="fbc-clear-x" style="<?= $search === '' ? 'display:none;' : '' ?>" title="Clear search" aria-label="Clear search">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <select name="category" class="fbc-select" title="Category" style="min-width: 160px;">
            <option value="all" <?= $category === 'all' ? 'selected' : '' ?>>All Categories</option>
            <?php foreach ($categories as $cat): ?>
            <option value="<?= e($cat) ?>" <?= $category === $cat ? 'selected' : '' ?>>
                <?= e($categoryLabels[$cat] ?? $cat) ?>
            </option>
            <?php endforeach; ?>
        </select>

        <select name="read_status" class="fbc-select" title="Read Status">
            <option value="all" <?= $readStatus === 'all' ? 'selected' : '' ?>>All</option>
            <option value="unread" <?= $readStatus === 'unread' ? 'selected' : '' ?>>Unread</option>
            <option value="read" <?= $readStatus === 'read' ? 'selected' : '' ?>>Read</option>
        </select>

        <select name="date_range" class="fbc-select" id="dateRangeSelect" title="Date Range">
            <option value="all" <?= $dateRange === 'all' ? 'selected' : '' ?>>All Time</option>
            <option value="today" <?= $dateRange === 'today' ? 'selected' : '' ?>>Today</option>
            <option value="yesterday" <?= $dateRange === 'yesterday' ? 'selected' : '' ?>>Yesterday</option>
            <option value="last_7_days" <?= $dateRange === 'last_7_days' ? 'selected' : '' ?>>Last 7 Days</option>
            <option value="last_30_days" <?= $dateRange === 'last_30_days' ? 'selected' : '' ?>>Last 30 Days</option>
            <option value="custom" <?= $dateRange === 'custom' ? 'selected' : '' ?>>Custom Range</option>
        </select>

        <div class="fbc-date-range hidden" id="customDateRange">
            <input type="date" name="date_from" class="fbc-select fbc-date" value="<?= e($_GET['date_from'] ?? '') ?>" title="From Date" style="min-width: 140px;">
            <input type="date" name="date_to" class="fbc-select fbc-date" value="<?= e($_GET['date_to'] ?? '') ?>" title="To Date" style="min-width: 140px;">
        </div>

        <select name="limit" class="fbc-select fbc-select--limit" data-default="20" title="Records per page">
            <?= renderListingPerPageOptions($limit, [10, 20, 50]) ?>
        </select>

        <div class="fbc-actions">
            <button type="button" id="refreshBtn" class="fbc-btn" title="Refresh Listing">
                <i class="fa-solid fa-rotate-right"></i>
            </button>
            <?php
            $activeFilterCount = ($search !== '' ? 1 : 0) + ($category !== 'all' ? 1 : 0) + ($readStatus !== 'all' ? 1 : 0) + ($dateRange !== 'all' ? 1 : 0);
            ?>
            <div id="fbcClearWrapper" style="<?= $activeFilterCount > 0 ? '' : 'display:none;' ?>">
                <button type="button" id="filterClearBtn" class="fbc-btn fbc-btn--clear" title="Clear All Filters">
                    <i class="fa-solid fa-filter-circle-xmark"></i>
                    <span>Clear (<?= $activeFilterCount ?>)</span>
                </button>
            </div>
        </div>

        <!-- Preserve filters in hidden inputs for pagination -->
        <input type="hidden" name="page" value="1" data-preserve="1" />
    </form>

    <!-- Notifications List -->
    <section class="table-card">
        <?= renderListingSectionHeader('Notifications', $totalCount, 'notifTotal') ?>

        <?php if (empty($list)): ?>
            <?= renderListingEmptyState(
                'You\'re all caught up.',
                'No notifications to display.',
                '',
                'fas fa-bell-slash'
            ) ?>
        <?php else: ?>
            <div class="divide-y divide-slate-200">
                <?php
                $currentDateGroup = '';
                foreach ($list as $n):
                    $isUnread = empty($n['is_read']);
                    $link = trim((string)($n['link_url'] ?? ''));
                    $createdAt = strtotime((string)$n['created_at']);
                    $dateGroup = date('Y-m-d', $createdAt);
                    $dateLabel = '';
                    if ($dateGroup === date('Y-m-d')) {
                        $dateLabel = 'Today';
                    } elseif ($dateGroup === date('Y-m-d', strtotime('-1 day'))) {
                        $dateLabel = 'Yesterday';
                    } else {
                        $dateLabel = date('l, j F Y', $createdAt);
                    }
                    $showDateHeader = $dateGroup !== $currentDateGroup;
                    $currentDateGroup = $dateGroup;
                ?>
                <?php if ($showDateHeader): ?>
                <div class="nc-date-header px-4 py-2 bg-slate-50 border-b border-slate-200 font-semibold text-xs text-slate-600 uppercase tracking-wide">
                    <?= e($dateLabel) ?>
                </div>
                <?php endif; ?>
                <div class="nc-item-row py-4 px-4 flex flex-wrap items-start justify-between gap-3 <?= $isUnread ? 'bg-sky-50/60' : '' ?> hover:bg-slate-50/50 transition-colors">
                    <div class="nc-item-content min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap mb-1">
                            <?php if ($isUnread): ?>
                            <span class="badge bg-sky-600 text-white text-xs">New</span>
                            <?php else: ?>
                            <span class="badge bg-slate-200 text-slate-600 text-xs">Read</span>
                            <?php endif; ?>
                            <?php
                            $style = $categoryStyles[$n['event_type']] ?? $categoryStyles['default'];
                            ?>
                            <span class="nc-category-badge inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium <?= $style['bg'] ?> <?= $style['color'] ?>">
                                <i class="fas <?= $style['icon'] ?> mr-1"></i> <?= $style['label'] ?>
                            </span>
                            <strong class="text-slate-900 text-sm"><?= e($n['title']) ?></strong>
                            <span class="text-xs text-slate-500"><?= e(date('d M Y, h:i A', $createdAt)) ?></span>
                        </div>
                        <p class="text-slate-700 text-sm mt-1 mb-0"><?= e($n['message']) ?></p>
                        <?php if (!empty($n['entity_type']) && $n['entity_id']): ?>
                        <div class="text-xs text-slate-400 mt-1 font-mono">
                            Ref: <?= e($n['entity_type']) ?> #<?= e($n['entity_id']) ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="nc-item-actions flex items-center gap-2 shrink-0">
                        <?php if ($link !== ''): ?>
                        <a href="<?= e(appUrl(ltrim($link, '/'))) ?>" class="btn btn-xs btn-outline-primary" title="Open related record">
                            <i class="fas fa-external-link-alt mr-1"></i> View
                        </a>
                        <?php endif; ?>
                        <?php if ($isUnread): ?>
                        <form method="POST" class="inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="mark_read" />
                            <input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>" />
                            <button type="submit" class="btn btn-xs btn-outline-secondary" title="Mark as read">
                                <i class="fas fa-check mr-1"></i> Read
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Pagination -->
    <?php
    $queryParams = [
        'search' => $search,
        'category' => $category,
        'read_status' => $readStatus,
        'date_range' => $dateRange,
        'date_from' => $_GET['date_from'] ?? '',
        'date_to' => $_GET['date_to'] ?? '',
        'limit' => $limit,
        'unread' => $unreadOnly ? '1' : '',
    ];
    ?>
    <?= renderListingPagination('index.php', $queryParams, $page, $totalPages, $totalCount, $limit, 'notifPaginationWrapper', 'notification(s)') ?>

    <script>
    // Toggle custom date range
    document.addEventListener('DOMContentLoaded', function() {
        const dateRangeSelect = document.getElementById('dateRangeSelect');
        const customDateRange = document.getElementById('customDateRange');
        if (dateRangeSelect && customDateRange) {
            dateRangeSelect.addEventListener('change', function() {
                customDateRange.classList.toggle('hidden', this.value !== 'custom');
            });
            // Initial state
            customDateRange.classList.toggle('hidden', dateRangeSelect.value !== 'custom');
        }

        // Auto-submit filters on change
        const filterForm = document.getElementById('notifFilterForm');
        const autoSubmitSelects = filterForm?.querySelectorAll('select:not([name="limit"])');
        autoSubmitSelects?.forEach(select => {
            select.addEventListener('change', () => {
                document.getElementById('notifFilterForm')?.querySelector('[name="page"]')?.value = '1';
                filterForm?.submit();
            });
        });
    });
    </script>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
<?php
// Category styles helper
$categoryStyles = [
    'certificate_request' => ['icon' => 'fa-certificate', 'color' => 'text-sky-600', 'bg' => 'bg-sky-50', 'label' => 'Certificate Request'],
    'certificate_request_correction' => ['icon' => 'fa-exclamation-triangle', 'color' => 'text-amber-600', 'bg' => 'bg-amber-50', 'label' => 'Correction Required'],
    'certificate_request_rejected' => ['icon' => 'fa-ban', 'color' => 'text-rose-600', 'bg' => 'bg-rose-50', 'label' => 'Rejected'],
    'certificate_request_approved' => ['icon' => 'fa-check-double', 'color' => 'text-indigo-600', 'bg' => 'bg-indigo-50', 'label' => 'Approved'],
    'certificate_issued' => ['icon' => 'fa-award', 'color' => 'text-emerald-600', 'bg' => 'bg-emerald-50', 'label' => 'Certificate Issued'],
    'certificate_fee_waived' => ['icon' => 'fa-tags', 'color' => 'text-purple-600', 'bg' => 'bg-purple-50', 'label' => 'Fee Waived'],
    'certificate_delivered' => ['icon' => 'fa-truck', 'color' => 'text-blue-600', 'bg' => 'bg-blue-50', 'label' => 'Delivered'],
    'institute_payment_submitted' => ['icon' => 'fa-money-check-dollar', 'color' => 'text-sky-600', 'bg' => 'bg-sky-50', 'label' => 'Payment Submitted'],
    'institute_payment_verified' => ['icon' => 'fa-check-circle', 'color' => 'text-emerald-600', 'bg' => 'bg-emerald-50', 'label' => 'Payment Verified'],
    'institute_payment_rejected' => ['icon' => 'fa-times-circle', 'color' => 'text-rose-600', 'bg' => 'bg-rose-50', 'label' => 'Payment Rejected'],
    'institute_payment_reversed' => ['icon' => 'fa-undo', 'color' => 'text-amber-600', 'bg' => 'bg-amber-50', 'label' => 'Payment Reversed'],
    'certificate_delivered' => ['icon' => 'fa-truck', 'color' => 'text-blue-600', 'bg' => 'bg-blue-50', 'label' => 'Delivered'],
    'institute_application_submitted' => ['icon' => 'fa-building', 'color' => 'text-sky-600', 'bg' => 'bg-sky-50', 'label' => 'Institute Application'],
    'institute_approved' => ['icon' => 'fa-check-circle', 'color' => 'text-emerald-600', 'bg' => 'bg-emerald-50', 'label' => 'Institute Approved'],
    'institute_status_suspended' => ['icon' => 'fa-ban', 'color' => 'text-rose-600', 'bg' => 'bg-rose-50', 'label' => 'Suspended'],
    'institute_status_active' => ['icon' => 'fa-check-circle', 'color' => 'text-emerald-600', 'bg' => 'bg-emerald-50', 'label' => 'Reactivated'],
    'institute_status_inactive' => ['icon' => 'fa-archive', 'color' => 'text-slate-600', 'bg' => 'bg-slate-50', 'label' => 'Deactivated'],
    'student_inquiry_received' => ['icon' => 'fa-user-graduate', 'color' => 'text-sky-600', 'bg' => 'bg-sky-50', 'label' => 'Student Inquiry'],
    'student_inquiry_accepted' => ['icon' => 'fa-user-check', 'color' => 'text-emerald-600', 'bg' => 'bg-emerald-50', 'label' => 'Student Approved'],
    'institute_payment_reversed' => ['icon' => 'fa-undo', 'color' => 'text-amber-600', 'bg' => 'bg-amber-50', 'label' => 'Payment Reversed'],
    'default' => ['icon' => 'fa-bell', 'color' => 'text-slate-600', 'bg' => 'bg-slate-50', 'label' => 'Notification'],
];