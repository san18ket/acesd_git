<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

handleStatusToggleEndpoint(
    'getCourseById',
    'toggleCourseStatus',
    'Course not found.',
    'Course status updated.',
    'courses',
    static function (): array {
        $row = getPdo()->query('
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN `status` = 1 THEN 1 ELSE 0 END) AS active_cnt,
                SUM(CASE WHEN `status` = 0 THEN 1 ELSE 0 END) AS hidden_cnt
            FROM `courses`
        ')->fetch(PDO::FETCH_ASSOC) ?: [];
        $total  = (int)($row['total'] ?? 0);
        $active = (int)($row['active_cnt'] ?? 0);
        $hidden = (int)($row['hidden_cnt'] ?? 0);
        return [
            'kpi_counts' => [
                'all'    => $total,
                'active' => $active,
                'hidden' => $hidden,
            ],
            'pill_counts' => [
                'status' => [
                    'all' => $total,
                    '1'   => $active,
                    '0'   => $hidden,
                ],
            ],
        ];
    }
);
