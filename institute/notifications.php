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

    <?php
    $unreadLink = instituteUrl('notifications.php') . (strpos(instituteUrl('notifications.php'), '?') !== false ? '&' : '?') . 'unread=1';
    $instMarkAllHtml = '';
    if ($unreadCnt > 0 && !instituteIsReadOnly()) {
        $instMarkAllHtml = '<form method="POST" class="inline">' . instituteCsrfField() . '<input type="hidden" name="action" value="mark_all_read" /><button type="submit" class="btn-outline-hdr"><i class="fas fa-check-double"></i> Mark All Read</button></form>';
    }
    renderListingPageHeader([
        'kicker'      => 'Institute Alerts',
        'title'       => 'Notifications',
        'description' => (int)$unreadCnt . ' unread institute notification(s).',
        'breadcrumbs' => [
            ['label' => 'Dashboard', 'url' => instituteUrl('index.php')],
            ['label' => 'Notifications'],
        ],
        'actions'     => [
            ['label' => 'All', 'url' => instituteUrl('notifications.php'), 'class' => !$unreadOnly ? 'btn-primary-hdr' : 'btn-outline-hdr'],
            ['label' => 'Unread (' . (int)$unreadCnt . ')', 'url' => $unreadLink, 'class' => $unreadOnly ? 'btn-primary-hdr' : 'btn-outline-hdr'],
        ],
        'extra_html'  => $instMarkAllHtml,
    ]);
    renderListingMobileHeader([
        'title'       => 'Notifications',
        'show_search' => false,
        'show_filter' => false,
        'action_btn'  => $unreadOnly
            ? ['label' => 'All', 'url' => instituteUrl('notifications.php'), 'icon' => 'fa-list']
            : ['label' => 'Unread', 'url' => $unreadLink, 'icon' => 'fa-bell'],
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
