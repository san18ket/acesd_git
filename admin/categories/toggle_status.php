<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

handleStatusToggleEndpoint(
    'getCourseCategoryById',
    'toggleCourseCategoryStatus',
    'Category not found.',
    'Category status updated.',
    'categories',
    static function (): array {
        $row = getPdo()->query('
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN `status` = 1 THEN 1 ELSE 0 END) AS active_cnt,
                SUM(CASE WHEN `status` = 0 THEN 1 ELSE 0 END) AS inactive_cnt
            FROM `course_categories`
        ')->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'kpi_counts' => [
                'total'    => (int)($row['total'] ?? 0),
                'active'   => (int)($row['active_cnt'] ?? 0),
                'inactive' => (int)($row['inactive_cnt'] ?? 0),
            ],
        ];
    }
);
