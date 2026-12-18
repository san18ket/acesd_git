<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../../functions/notifications.php';

header('Content-Type: application/json');

if (!defined('INSTITUTE_CENTRE_ID')) {
    echo json_encode(['success' => false, 'message' => 'Institute context not available.']);
    exit;
}

$action = $_GET['action'] ?? ($_POST['action'] ?? 'list');
$recipientType = 'institute';
$recipientId = INSTITUTE_CENTRE_ID;

try {
    switch ($action) {
        case 'list':
            $type = $_GET['type'] ?? 'all'; // 'all' or 'unread'
            $limit = min(100, max(1, (int)($_GET['limit'] ?? 20)));
            $unreadOnly = $type === 'unread';

            $notifications = listNotifications($recipientType, $recipientId, $limit, $unreadOnly);
            $unreadCount = getUnreadNotificationCount($recipientType, $recipientId);

            // Format for frontend
            $formatted = [];
            foreach ($notifications as $n) {
                $formatted[] = [
                    'id' => (int)$n['id'],
                    'event_type' => $n['event_type'],
                    'title' => $n['title'],
                    'message' => $n['message'],
                    'link_url' => $n['link_url'],
                    'entity_type' => $n['entity_type'],
                    'entity_id' => $n['entity_id'] ? (int)$n['entity_id'] : null,
                    'is_read' => (int)$n['is_read'],
                    'created_at' => $n['created_at'],
                ];
            }

            echo json_encode([
                'success' => true,
                'notifications' => $formatted,
                'unread_count' => $unreadCount,
            ]);
            break;

        case 'mark_read':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                echo json_encode(['success' => false, 'message' => 'Method not allowed']);
                break;
            }
            if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
                echo json_encode(['success' => false, 'message' => 'Security token invalid or expired.']);
                break;
            }
            $nid = (int)($_POST['notification_id'] ?? 0);
            if ($nid <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid notification ID.']);
                break;
            }
            $ok = markNotificationRead($nid, $recipientType, $recipientId);
            echo json_encode(['success' => $ok, 'message' => $ok ? 'Marked as read.' : 'Failed to mark as read.']);
            break;

        case 'mark_all_read':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                echo json_encode(['success' => false, 'message' => 'Method not allowed']);
                break;
            }
            if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
                echo json_encode(['success' => false, 'message' => 'Security token invalid or expired.']);
                break;
            }
            $ok = markAllNotificationsRead($recipientType, $recipientId);
            echo json_encode(['success' => $ok, 'message' => $ok ? 'All marked as read.' : 'Failed to mark all as read.']);
            break;

        case 'unread_count':
            $count = getUnreadNotificationCount($recipientType, $recipientId);
            echo json_encode(['success' => true, 'unread_count' => $count]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid action.']);
    }
} catch (Throwable $e) {
    logAppError('Institute Notification API error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error.']);
}