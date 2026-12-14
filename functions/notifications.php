<?php
declare(strict_types=1);

/**
 * Unified Notification & Safe Email Alert Service
 * Supports both Central ACESD Admin ('admin') and Institute Portal ('institute').
 */

function createNotification(
    string $recipientType,
    ?int $recipientId,
    string $eventType,
    string $title,
    string $message,
    ?string $linkUrl = null,
    ?string $entityType = null,
    ?int $entityId = null
): void {
    if (!in_array($recipientType, ['admin', 'institute'], true)) {
        return;
    }
    try {
        $pdo  = getPdo();
        $stmt = $pdo->prepare('
            INSERT INTO `notifications`
            (`recipient_type`, `recipient_id`, `event_type`, `title`, `message`, `link_url`, `entity_type`, `entity_id`)
            VALUES
            (:rtype, :rid, :etype, :title, :msg, :link, :ent_type, :ent_id)
        ');
        $stmt->execute([
            ':rtype'    => $recipientType,
            ':rid'      => ($recipientId !== null && $recipientId > 0) ? $recipientId : null,
            ':etype'    => mb_substr(trim($eventType), 0, 80),
            ':title'    => mb_substr(redactSensitiveLogData(trim($title)), 0, 200),
            ':msg'      => mb_substr(redactSensitiveLogData(trim($message)), 0, 500),
            ':link'     => ($linkUrl !== null && trim($linkUrl) !== '') ? mb_substr(trim($linkUrl), 0, 255) : null,
            ':ent_type' => ($entityType !== null && trim($entityType) !== '') ? mb_substr(trim($entityType), 0, 60) : null,
            ':ent_id'   => ($entityId !== null && $entityId > 0) ? $entityId : null,
        ]);
    } catch (Throwable $e) {
        if (function_exists('logAppError')) {
            logAppError('Notification write skipped: ' . $e->getMessage(), 'warning');
        }
    }
}

function getUnreadNotificationCount(string $recipientType, ?int $recipientId = null): int
{
    if (!in_array($recipientType, ['admin', 'institute'], true)) {
        return 0;
    }
    try {
        $pdo = getPdo();
        if ($recipientType === 'admin') {
            if ($recipientId !== null && $recipientId > 0) {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM `notifications` WHERE `recipient_type` = 'admin' AND (`recipient_id` IS NULL OR `recipient_id` = :rid) AND `is_read` = 0");
                $stmt->execute([':rid' => $recipientId]);
            } else {
                $stmt = $pdo->query("SELECT COUNT(*) FROM `notifications` WHERE `recipient_type` = 'admin' AND `is_read` = 0");
            }
        } else {
            if ($recipientId === null || $recipientId <= 0) {
                return 0;
            }
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM `notifications` WHERE `recipient_type` = 'institute' AND `recipient_id` = :rid AND `is_read` = 0");
            $stmt->execute([':rid' => $recipientId]);
        }
        return $stmt ? (int)$stmt->fetchColumn() : 0;
    } catch (Throwable $e) {
        return 0;
    }
}

function listNotifications(string $recipientType, ?int $recipientId = null, int $limit = 30, bool $unreadOnly = false): array
{
    if (!in_array($recipientType, ['admin', 'institute'], true)) {
        return [];
    }
    $limit = max(1, min(100, $limit));
    try {
        $pdo    = getPdo();
        $where  = ['`recipient_type` = :rtype'];
        $params = [':rtype' => $recipientType];

        if ($recipientType === 'admin') {
            if ($recipientId !== null && $recipientId > 0) {
                $where[]        = '(`recipient_id` IS NULL OR `recipient_id` = :rid)';
                $params[':rid'] = $recipientId;
            }
        } else {
            if ($recipientId === null || $recipientId <= 0) {
                return [];
            }
            $where[]        = '`recipient_id` = :rid';
            $params[':rid'] = $recipientId;
        }

        if ($unreadOnly) {
            $where[] = '`is_read` = 0';
        }

        $whereSql = implode(' AND ', $where);
        $stmt     = $pdo->prepare("SELECT * FROM `notifications` WHERE {$whereSql} ORDER BY `is_read` ASC, `id` DESC LIMIT :lim");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function markNotificationRead(int $notificationId, string $recipientType, ?int $recipientId = null): bool
{
    if ($notificationId <= 0 || !in_array($recipientType, ['admin', 'institute'], true)) {
        return false;
    }
    try {
        $pdo = getPdo();
        if ($recipientType === 'admin') {
            $stmt = $pdo->prepare("UPDATE `notifications` SET `is_read` = 1, `read_at` = COALESCE(`read_at`, NOW()) WHERE `id` = :id AND `recipient_type` = 'admin' AND (`recipient_id` IS NULL OR `recipient_id` = :rid)");
            return $stmt->execute([':id' => $notificationId, ':rid' => (int)($recipientId ?? 0)]);
        }
        if ($recipientId === null || $recipientId <= 0) {
            return false;
        }
        $stmt = $pdo->prepare("UPDATE `notifications` SET `is_read` = 1, `read_at` = COALESCE(`read_at`, NOW()) WHERE `id` = :id AND `recipient_type` = 'institute' AND `recipient_id` = :rid");
        return $stmt->execute([':id' => $notificationId, ':rid' => $recipientId]);
    } catch (Throwable $e) {
        return false;
    }
}

function markAllNotificationsRead(string $recipientType, ?int $recipientId = null): bool
{
    if (!in_array($recipientType, ['admin', 'institute'], true)) {
        return false;
    }
    try {
        $pdo = getPdo();
        if ($recipientType === 'admin') {
            if ($recipientId !== null && $recipientId > 0) {
                $stmt = $pdo->prepare("UPDATE `notifications` SET `is_read` = 1, `read_at` = COALESCE(`read_at`, NOW()) WHERE `recipient_type` = 'admin' AND (`recipient_id` IS NULL OR `recipient_id` = :rid) AND `is_read` = 0");
                return $stmt->execute([':rid' => $recipientId]);
            }
            return $pdo->exec("UPDATE `notifications` SET `is_read` = 1, `read_at` = COALESCE(`read_at`, NOW()) WHERE `recipient_type` = 'admin' AND `is_read` = 0") !== false;
        }
        if ($recipientId === null || $recipientId <= 0) {
            return false;
        }
        $stmt = $pdo->prepare("UPDATE `notifications` SET `is_read` = 1, `read_at` = COALESCE(`read_at`, NOW()) WHERE `recipient_type` = 'institute' AND `recipient_id` = :rid AND `is_read` = 0");
        return $stmt->execute([':rid' => $recipientId]);
    } catch (Throwable $e) {
        return false;
    }
}

function safeSendNotificationMail(string $toEmail, string $subject, string $bodyText): void
{
    $toEmail = trim($toEmail);
    if ($toEmail === '' || !validateEmail($toEmail)) {
        return;
    }
    if (!function_exists('sendSystemMail') || !defined('MAIL_DRIVER') || MAIL_DRIVER === 'disabled') {
        return;
    }
    try {
        sendSystemMail($toEmail, $subject, $bodyText);
    } catch (Throwable $e) {
        if (function_exists('logAppError')) {
            logAppError('Notification email failed: ' . $e->getMessage(), 'warning');
        }
    }
}
