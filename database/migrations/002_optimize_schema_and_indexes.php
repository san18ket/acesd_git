<?php
declare(strict_types=1);

/**
 * Migration 002: Non-destructive schema synchronization & index verification.
 * Preserves ALL original legacy columns and constraints (`student_courses.enrolled_at`,
 * `certificates.course_id`, `courses.students`, `hero_section.btn_text`, `hero_section.btn_link`,
 * and `idx_student_courses_student_id`) while synchronizing `certificate_courses` safely.
 */
return static function (PDO $pdo): void {
    $getColumns = static function (string $table) use ($pdo): array {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `{$table}`");
        $stmt->execute();
        $cols = [];
        foreach ($stmt->fetchAll() as $row) {
            $cols[$row['Field']] = $row;
        }
        return $cols;
    };

    $getIndexes = static function (string $table) use ($pdo): array {
        $stmt = $pdo->prepare("SHOW INDEX FROM `{$table}`");
        $stmt->execute();
        $idx = [];
        foreach ($stmt->fetchAll() as $row) {
            $idx[$row['Key_name']] = true;
        }
        return $idx;
    };

    // 1. Ensure certificate_courses contains all links present in certificates.course_id (additive only)
    $certCols = $getColumns('certificates');
    if (isset($certCols['course_id'])) {
        $migStmt = $pdo->prepare("
            INSERT IGNORE INTO `certificate_courses` (`certificate_id`, `course_id`)
            SELECT c.`id`, c.`course_id`
            FROM `certificates` c
            INNER JOIN `courses` co ON co.`id` = c.`course_id`
            WHERE c.`course_id` IS NOT NULL
              AND NOT EXISTS (
                  SELECT 1
                  FROM `certificate_courses` cc
                  WHERE cc.`certificate_id` = c.`id`
                    AND cc.`course_id` = c.`course_id`
              )
        ");
        $migStmt->execute();
    }

    // 2. Ensure required indexes on certificates and student_courses exist
    $certIdx = $getIndexes('certificates');
    if (!isset($certIdx['idx_certificates_student_id'])) {
        $pdo->exec("ALTER TABLE `certificates` ADD INDEX `idx_certificates_student_id` (`student_id`)");
    }

    $scIdx = $getIndexes('student_courses');
    if (!isset($scIdx['idx_student_courses_student_id'])) {
        $pdo->exec("ALTER TABLE `student_courses` ADD INDEX `idx_student_courses_student_id` (`student_id`)");
    }

    // 3. Clean up redundant leftmost-prefix index only on new student_inquiry_courses table
    $sicIdx = $getIndexes('student_inquiry_courses');
    if (isset($sicIdx['idx_inq_course_inquiry']) && isset($sicIdx['uniq_inq_course'])) {
        $pdo->exec("ALTER TABLE `student_inquiry_courses` DROP INDEX `idx_inq_course_inquiry`");
    }
};
