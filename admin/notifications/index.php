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
    header('Location: index.php' . (isset($_GET['unread']) ? '?unread=1' : ''));
    exit;
}

$unreadOnly = !empty($_GET['unread']);
$list       = listNotifications('admin', 0, 80, $unreadOnly);
$unreadCnt  = getUnreadNotificationCount('admin', 0);

$flashSuccess = flashGet('notif_success');
$flashError   = flashGet('notif_error');
$csrf         = ensureCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../includes/head.php'; ?>
    <title>Notifications — ACESD Admin</title>
</head>
<body>
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="bookings-page-view">
    <?php
    $notifActions = '<a href="index.php" class="btn ' . (!$unreadOnly ? 'btn-primary' : 'btn-outline') . '"><i class="fas fa-list"></i><span>All</span></a>'
                  . '<a href="index.php?unread=1" class="btn ' . ($unreadOnly ? 'btn-primary' : 'btn-outline') . '"><i class="fas fa-bell"></i><span>Unread (' . (int)$unreadCnt . ')</span></a>';
    if ($unreadCnt > 0) {
        $notifActions .= '<form method="POST" class="inline"><input type="hidden" name="csrf_token" value="' . e($csrf) . '" /><input type="hidden" name="action" value="mark_all_read" /><button type="submit" class="btn btn-outline"><i class="fas fa-check-double"></i><span>Mark All Read</span></button></form>';
    }
    echo renderListingPageHeader([
        'title'       => 'Notifications',
        'description' => (int)$unreadCnt . ' unread notification(s) across ACESD admin workflows.',
        'icon'        => 'fas fa-bell',
        'breadcrumbs' => [
            ['label' => 'Admin', 'url' => adminUrl('index.php')],
            ['label' => 'Notifications'],
        ],
        'actions'     => $notifActions,
    ]);
    echo renderListingMobileHeader([
        'title'       => 'Notifications',
        'back_url'    => adminUrl('index.php'),
        'show_search' => false,
        'action_html' => $unreadOnly
            ? '<a href="index.php" class="mv-add-btn"><i class="fas fa-list"></i><span>All</span></a>'
            : '<a href="index.php?unread=1" class="mv-add-btn"><i class="fas fa-bell"></i><span>Unread (' . (int)$unreadCnt . ')</span></a>',
    ]);
    ?>

    <?php if ($flashSuccess): ?><div class="alert alert-success rounded-2xl"><?= e($flashSuccess) ?></div><?php endif; ?>
    <?php if ($flashError): ?><div class="alert alert-danger rounded-2xl"><?= e($flashError) ?></div><?php endif; ?>

    <div class="glass-card">
        <?php if (empty($list)): ?>
            <div class="py-10 text-center text-slate-500">
                <i class="fas fa-bell-slash fa-2x mb-2 opacity-40"></i>
                <p class="mb-0">No notifications to display.</p>
            </div>
        <?php else: ?>
            <div class="divide-y divide-slate-200">
                <?php foreach ($list as $n):
                    $isUnread = empty($n['is_read']);
                    $link = trim((string)($n['link_url'] ?? ''));
                ?>
                <div class="py-4 px-2 flex flex-wrap items-start justify-between gap-3 <?= $isUnread ? 'bg-sky-50/60 rounded-xl px-4' : '' ?>">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <?php if ($isUnread): ?>
                                <span class="badge bg-sky-600 text-white">New</span>
                            <?php else: ?>
                                <span class="badge bg-slate-200 text-slate-600">Read</span>
                            <?php endif; ?>
                            <strong class="text-slate-900"><?= e($n['title']) ?></strong>
                            <span class="text-xs text-slate-500"><?= e(date('d M Y, h:i A', strtotime((string)$n['created_at']))) ?></span>
                        </div>
                        <p class="text-sm text-slate-700 mt-1 mb-0"><?= e($n['message']) ?></p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <?php if ($link !== ''): ?>
                            <a href="<?= e(appUrl(ltrim($link, '/'))) ?>" class="btn btn-sm btn-outline-primary">Open</a>
                        <?php endif; ?>
                        <?php if ($isUnread): ?>
                            <form method="POST" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                                <input type="hidden" name="action" value="mark_read" />
                                <input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>" />
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Mark Read</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
