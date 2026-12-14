<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$action = trim((string)($_GET['action'] ?? 'metrics'));

switch ($action) {
    case 'metrics':
        echo json_encode([
            'success' => true,
            'data'    => [
                'centre_id'   => INSTITUTE_CENTRE_ID,
                'centre_code' => (string)($__instCentre['centre_code'] ?? ''),
                'metrics'     => getInstituteDashboardMetrics(INSTITUTE_CENTRE_ID),
            ],
        ]);
        exit;

    case 'notifications':
        echo json_encode([
            'success' => true,
            'data'    => [
                'unread'        => getUnreadNotificationCount('institute', INSTITUTE_CENTRE_ID),
                'notifications' => listNotifications('institute', INSTITUTE_CENTRE_ID, 20, false),
            ],
        ]);
        exit;

    case 'authorized_courses':
        echo json_encode([
            'success' => true,
            'data'    => getInstituteAuthorizedCourses(INSTITUTE_CENTRE_ID, true),
        ]);
        exit;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown institute API action.']);
        exit;
}
