<?php
declare(strict_types=1);

/**
 * Migration 002: Remove verified unnecessary/redundant columns and indexes
 * while preserving all data, timestamps, certificate-course links, and required FKs.
 *
 * Strictly idempotent & retry-safe in case of mid-migration interruption:
 * 1. student_courses.enrolled_at -> preserved into created_at if earlier, then dropped
 * 2. certificates.course_id -> migrated into certificate_courses (verified), FK & course indexes dropped, column dropped
 *    (explicitly preserves idx_certificates_student_id needed by fk_certificate_student)
 * 3. Drop redundant leftmost-prefix indexes: student_courses.idx_student_courses_student_id, student_inquiry_courses.idx_inq_course_inquiry
 * 4. Drop legacy static label courses.students (replaced by dynamic enrollment counts)
 * 5. Drop unused hero_section.btn_text and hero_section.btn_link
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

    $getColumnForeignKeys = static function (string $table, string $column) use ($pdo): array {
        $stmt = $pdo->prepare("
            SELECT DISTINCT `CONSTRAINT_NAME`
            FROM `information_schema`.`KEY_COLUMN_USAGE`
            WHERE `TABLE_SCHEMA` = DATABASE()
              AND `TABLE_NAME` = :tbl
              AND `COLUMN_NAME` = :col
              AND `REFERENCED_TABLE_NAME` IS NOT NULL
        ");
        $stmt->execute([':tbl' => $table, ':col' => $column]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    };

    // 1. Preserve original student_courses.enrolled_at into created_at when earlier, then drop enrolled_at
    $scCols = $getColumns('student_courses');
    if (isset($scCols['enrolled_at'])) {
        if (isset($scCols['created_at'])) {
            $updHist = $pdo->prepare("
                UPDATE `student_courses`
                SET `created_at` = `enrolled_at`
                WHERE `enrolled_at` IS NOT NULL
                  AND (`created_at` IS NULL OR `enrolled_at` < `created_at`)
            ");
            $updHist->execute();
        }
        $pdo->exec("ALTER TABLE `student_courses` DROP COLUMN `enrolled_at`");
    }

    // Drop redundant student_id index only when uniq_student_course exists as leftmost prefix for fk_student_courses_student
    $scIdx = $getIndexes('student_courses');
    if (isset($scIdx['idx_student_courses_student_id']) && isset($scIdx['uniq_student_course'])) {
        $pdo->exec("ALTER TABLE `student_courses` DROP INDEX `idx_student_courses_student_id`");
    }

    // 2. Migrate certificates.course_id into certificate_courses cleanly before dropping FK, indexes & column
    $certCols = $getColumns('certificates');
    if (isset($certCols['course_id'])) {
        $migStmt = $pdo->prepare("
            INSERT IGNORE INTO `certificate_courses` (`certificate_id`, `course_id`)
            SELECT c.`id`, c.`course_id`
            FROM `certificates` c
            INNER JOIN `courses` co ON co.`id` = c.`course_id`
            WHERE c.`course_id` IS NOT NULL
        ");
        $migStmt->execute();

        // Fail closed if any valid (certificates.id, certificates.course_id) pair failed to migrate
        $verifyStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM `certificates` c
            INNER JOIN `courses` co ON co.`id` = c.`course_id`
            LEFT JOIN `certificate_courses` cc
                   ON cc.`certificate_id` = c.`id`
                  AND cc.`course_id` = c.`course_id`
            WHERE c.`course_id` IS NOT NULL
              AND cc.`id` IS NULL
        ");
        $verifyStmt->execute();
        $missingLinks = (int)$verifyStmt->fetchColumn();
        if ($missingLinks > 0) {
            throw new RuntimeException("Migration 002 aborted: {$missingLinks} certificate-course link(s) could not be verified in certificate_courses.");
        }

        // Drop all FKs on certificates.course_id dynamically before dropping indexes/column
        foreach ($getColumnForeignKeys('certificates', 'course_id') as $fkName) {
            if (preg_match('/^[A-Za-z0-9_]+$/', (string)$fkName)) {
                $pdo->exec("ALTER TABLE `certificates` DROP FOREIGN KEY `{$fkName}`");
            }
        }

        // Strictly retain idx_certificates_student_id so fk_certificate_student stays indexed
        $certIdx = $getIndexes('certificates');
        if (!isset($certIdx['idx_certificates_student_id'])) {
            $pdo->exec("ALTER TABLE `certificates` ADD INDEX `idx_certificates_student_id` (`student_id`)");
        }
        if (isset($certIdx['idx_cert_student_course'])) {
            $pdo->exec("ALTER TABLE `certificates` DROP INDEX `idx_cert_student_course`");
        }
        if (isset($certIdx['idx_certificates_course_id'])) {
            $pdo->exec("ALTER TABLE `certificates` DROP INDEX `idx_certificates_course_id`");
        }

        $pdo->exec("ALTER TABLE `certificates` DROP COLUMN `course_id`");
    } else {
        // Still clean up leftover indexes if interrupted after dropping column
        $certIdx = $getIndexes('certificates');
        if (!isset($certIdx['idx_certificates_student_id'])) {
            $pdo->exec("ALTER TABLE `certificates` ADD INDEX `idx_certificates_student_id` (`student_id`)");
        }
        if (isset($certIdx['idx_cert_student_course'])) {
            $pdo->exec("ALTER TABLE `certificates` DROP INDEX `idx_cert_student_course`");
        }
        if (isset($certIdx['idx_certificates_course_id'])) {
            $pdo->exec("ALTER TABLE `certificates` DROP INDEX `idx_certificates_course_id`");
        }
    }

    // 3. Drop redundant leftmost-prefix index on student_inquiry_courses
    $sicIdx = $getIndexes('student_inquiry_courses');
    if (isset($sicIdx['idx_inq_course_inquiry']) && isset($sicIdx['uniq_inq_course'])) {
        $pdo->exec("ALTER TABLE `student_inquiry_courses` DROP INDEX `idx_inq_course_inquiry`");
    }

    // 4. Drop obsolete courses.students column
    $courseCols = $getColumns('courses');
    if (isset($courseCols['students'])) {
        $pdo->exec("ALTER TABLE `courses` DROP COLUMN `students`");
    }

    // 5. Drop unused hero_section.btn_text & hero_section.btn_link columns
    $heroCols = $getColumns('hero_section');
    if (isset($heroCols['btn_text'])) {
        $pdo->exec("ALTER TABLE `hero_section` DROP COLUMN `btn_text`");
    }
    if (isset($heroCols['btn_link'])) {
        $pdo->exec("ALTER TABLE `hero_section` DROP COLUMN `btn_link`");
    }
};
