<?php
$requiredPermission = 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';

handleStatusToggleEndpoint(
    'getCentreById',
    'toggleCentreStatus',
    'Location not found.',
    'Location status updated.',
    'centres',
    static function (): array {
        $counts = getCentreCountsByType();
        $row = getPdo()->query('
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN `status` = 1 THEN 1 ELSE 0 END) AS active_cnt,
                SUM(CASE WHEN `status` = 0 THEN 1 ELSE 0 END) AS inactive_cnt
            FROM `centres`
        ')->fetch(PDO::FETCH_ASSOC) ?: [];
        $total    = (int)($row['total'] ?? ($counts['all'] ?? 0));
        $active   = (int)($row['active_cnt'] ?? 0);
        $inactive = (int)($row['inactive_cnt'] ?? max(0, $total - $active));
        return [
            'kpi_counts' => [
                'public'     => $active,
                'office'     => (int)($counts['enrollment_office'] ?? 0),
                'authorised' => (int)($counts['authorised_centre'] ?? 0),
            ],
            'pill_counts' => [
                'status' => [
                    'all' => $total,
                    '1'   => $active,
                    '0'   => $inactive,
                ],
            ],
        ];
    }
);
