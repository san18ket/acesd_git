<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    instituteAssertWritable(instituteUrl('notifications.php'));
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        flashSet('inst_portal_err', 'Security token invalid or expired.');
    } else {
        $act = (string)($_POST['action'] ?? '');
        if ($act === 'mark_read') {
            $nid = (int)($_POST['notification_id'] ?? 0);
            if ($nid > 0) {
                markNotificationRead($nid, 'institute', INSTITUTE_CENTRE_ID);
            }
        } elseif ($act === 'mark_all_read') {
            markAllNotificationsRead('institute', INSTITUTE_CENTRE_ID);
        }
    }
    header('Location: ' . instituteUrl('notifications.php'));
    exit;
}

$unreadOnly = !empty($_GET['unread']);
$rows       = listNotifications('institute', INSTITUTE_CENTRE_ID, 60, $unreadOnly);
$unreadCnt  = getUnreadNotificationCount('institute', INSTITUTE_CENTRE_ID);
$flashOk    = flashGet('inst_portal_ok');
$flashErr   = flashGet('inst_portal_err');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/includes/head.php'; ?>
    <title>Notifications — Institute Portal</title>
</head>
<body>
    <?php include __DIR__ . '/includes/header.php'; ?>

    <div class="bookings-page-view">
    <?php
    $unreadLink = instituteUrl('notifications.php') . (strpos(instituteUrl('notifications.php'), '?') !== false ? '&' : '?') . 'unread=1';
    $instNotifActions = '<a href="' . e(instituteUrl('notifications.php')) . '" class="btn ' . (!$unreadOnly ? 'btn-primary' : 'btn-outline') . '"><i class="fas fa-list"></i><span>All</span></a>'
                      . '<a href="' . e($unreadLink) . '" class="btn ' . ($unreadOnly ? 'btn-primary' : 'btn-outline') . '"><i class="fas fa-bell"></i><span>Unread (' . (int)$unreadCnt . ')</span></a>';
    if ($unreadCnt > 0 && !instituteIsReadOnly()) {
        $instNotifActions .= '<form method="POST" class="inline">' . instituteCsrfField() . '<input type="hidden" name="action" value="mark_all_read" /><button type="submit" class="btn btn-outline"><i class="fas fa-check-double"></i><span>Mark All Read</span></button></form>';
    }
    echo renderListingPageHeader([
        'title'       => 'Notifications',
        'description' => (int)$unreadCnt . ' unread institute notification(s).',
        'icon'        => 'fas fa-bell',
        'breadcrumbs' => [
            ['label' => 'Institute Portal', 'url' => instituteUrl('index.php')],
            ['label' => 'Notifications'],
        ],
        'actions'     => $instNotifActions,
    ]);
    echo renderListingMobileHeader([
        'title'       => 'Notifications',
        'back_url'    => instituteUrl('index.php'),
        'show_search' => false,
        'action_html' => $unreadOnly
            ? '<a href="' . e(instituteUrl('notifications.php')) . '" class="mv-add-btn"><i class="fas fa-list"></i><span>All</span></a>'
            : '<a href="' . e($unreadLink) . '" class="mv-add-btn"><i class="fas fa-bell"></i><span>Unread</span></a>',
    ]);
    ?>

    <?php if ($flashOk): ?><div class="alert alert-success rounded-2xl"><?= e($flashOk) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert alert-danger rounded-2xl"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="glass-card">
        <?php if (empty($rows)): ?>
            <div class="py-10 text-center text-slate-500">No notifications found.</div>
        <?php else: ?>
            <div class="divide-y divide-slate-200">
                <?php foreach ($rows as $n): ?>
                <div class="py-3 flex flex-wrap justify-between gap-2 <?= empty($n['is_read']) ? 'bg-sky-50/70 px-3 rounded-xl' : '' ?>">
                    <div>
                        <div class="text-sm font-bold"><?= e($n['title']) ?> <span class="text-xs font-normal text-slate-400"><?= e(date('d M Y, h:i A', strtotime((string)$n['created_at']))) ?></span></div>
                        <div class="text-xs text-slate-700 mt-1"><?= e($n['message']) ?></div>
                    </div>
                    <?php if (empty($n['is_read']) && !instituteIsReadOnly()): ?>
                    <form method="POST" class="inline">
                        <?= instituteCsrfField() ?>
                        <input type="hidden" name="action" value="mark_read" />
                        <input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>" />
                        <button type="submit" class="btn btn-sm btn-outline-secondary">Mark Read</button>
                    </form>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
