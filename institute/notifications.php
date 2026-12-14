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

    <div class="page-header flex flex-wrap justify-between items-center gap-3">
        <div>
            <div class="text-xs font-semibold text-slate-500 uppercase">Institute Alerts</div>
            <h1 class="page-title">Notifications (<?= (int)$unreadCnt ?> unread)</h1>
        </div>
        <div class="flex gap-2">
            <a href="<?= e(instituteUrl('notifications.php')) ?>" class="btn btn-sm <?= !$unreadOnly ? 'btn-primary' : 'btn-outline-secondary' ?>">All</a>
            <a href="<?= e(instituteUrl('notifications.php') . (strpos(instituteUrl('notifications.php'), '?') !== false ? '&' : '?') . 'unread=1') ?>" class="btn btn-sm <?= $unreadOnly ? 'btn-primary' : 'btn-outline-secondary' ?>">Unread</a>
            <?php if ($unreadCnt > 0 && !instituteIsReadOnly()): ?>
            <form method="POST" class="inline">
                <?= instituteCsrfField() ?>
                <input type="hidden" name="action" value="mark_all_read" />
                <button type="submit" class="btn btn-sm btn-outline-primary">Mark All Read</button>
            </form>
            <?php endif; ?>
        </div>
    </div>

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
