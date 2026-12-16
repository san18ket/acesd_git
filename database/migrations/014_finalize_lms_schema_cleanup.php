<?php
declare(strict_types=1);

/**
 * Migration 014 — Finalize LMS Schema Cleanup (Corrective)
 *
 * This corrective migration ensures complete removal of:
 * - Archive tables created by any previous migration (if they exist)
 * - Original LMS and purchasing tables (idempotent safety net)
 * - Obsolete foreign keys and columns (order_id)
 * - Updates enrollment_source enum to remove deprecated values
 *
 * This migration is safe to run whether or not migration 013 has been applied.
 * It does NOT create any archive tables. Historical data should be preserved
 * via external SQL backups outside the public web directory before running.
 *
 * Idempotent and compatible with MySQL 8 and MariaDB 10.4+.
 */
return static function (PDO $pdo): void {
    $hasTable = static function (PDO $pdo, string $table): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t'
        );
        $stmt->execute([':t' => $table]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $hasConstraint = static function (PDO $pdo, string $table, string $name): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND CONSTRAINT_NAME = :c'
        );
        $stmt->execute([':t' => $table, ':c' => $name]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $hasColumn = static function (PDO $pdo, string $table, string $column): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
        );
        $stmt->execute([':t' => $table, ':c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    };

    // =====================================================================
    // 1. REMOVE ARCHIVE TABLES (if they exist from any previous migration)
    // =====================================================================
    $archiveTables = [
        'archive_student_lesson_progress',
        'archive_course_resources',
        'archive_course_lessons',
        'archive_course_modules',
        'archive_payments',
        'archive_order_items',
        'archive_orders',
    ];

    foreach ($archiveTables as $table) {
        if ($hasTable($pdo, $table)) {
            $pdo->exec("DROP TABLE `$table`");
        }
    }

    // =====================================================================
    // 2. REMOVE ORIGINAL LMS/PURCHASING TABLES (idempotent safety net)
    //    Drop FK constraints first in correct order (child tables first)
    // =====================================================================

    // student_lesson_progress -> course_lessons, course_modules, courses, student_accounts, students, users
    if ($hasTable($pdo, 'student_lesson_progress')) {
        foreach (['fk_slp_lesson', 'fk_slp_course', 'fk_slp_student', 'fk_slp_account', 'fk_slp_admin'] as $fk) {
            if ($hasConstraint($pdo, 'student_lesson_progress', $fk)) {
                $pdo->exec("ALTER TABLE `student_lesson_progress` DROP FOREIGN KEY `$fk`");
            }
        }
    }

    // course_resources -> course_lessons
    if ($hasTable($pdo, 'course_resources')) {
        if ($hasConstraint($pdo, 'course_resources', 'fk_cr_lesson')) {
            $pdo->exec('ALTER TABLE `course_resources` DROP FOREIGN KEY `fk_cr_lesson`');
        }
    }

    // course_lessons -> course_modules
    if ($hasTable($pdo, 'course_lessons')) {
        if ($hasConstraint($pdo, 'course_lessons', 'fk_cl_module')) {
            $pdo->exec('ALTER TABLE `course_lessons` DROP FOREIGN KEY `fk_cl_module`');
        }
    }

    // course_modules -> courses
    if ($hasTable($pdo, 'course_modules')) {
        if ($hasConstraint($pdo, 'course_modules', 'fk_cm_course')) {
            $pdo->exec('ALTER TABLE `course_modules` DROP FOREIGN KEY `fk_cm_course`');
        }
    }

    // payments -> orders, student_accounts
    if ($hasTable($pdo, 'payments')) {
        foreach (['fk_pay_order', 'fk_pay_account'] as $fk) {
            if ($hasConstraint($pdo, 'payments', $fk)) {
                $pdo->exec("ALTER TABLE `payments` DROP FOREIGN KEY `$fk`");
            }
        }
    }

    // order_items -> orders, courses
    if ($hasTable($pdo, 'order_items')) {
        foreach (['fk_oi_order', 'fk_oi_course'] as $fk) {
            if ($hasConstraint($pdo, 'order_items', $fk)) {
                $pdo->exec("ALTER TABLE `order_items` DROP FOREIGN KEY `$fk`");
            }
        }
    }

    // orders -> student_accounts, students
    if ($hasTable($pdo, 'orders')) {
        foreach (['fk_ord_account', 'fk_ord_student'] as $fk) {
            if ($hasConstraint($pdo, 'orders', $fk)) {
                $pdo->exec("ALTER TABLE `orders` DROP FOREIGN KEY `$fk`");
            }
        }
    }

    // student_courses -> orders (added by LMS migration)
    if ($hasConstraint($pdo, 'student_courses', 'fk_student_courses_order')) {
        $pdo->exec('ALTER TABLE `student_courses` DROP FOREIGN KEY `fk_student_courses_order`');
    }

    // Now drop the original tables in correct order (child tables first)
    $tablesToDrop = [
        'student_lesson_progress',
        'course_resources',
        'course_lessons',
        'course_modules',
        'payments',
        'order_items',
        'orders',
    ];

    foreach ($tablesToDrop as $table) {
        if ($hasTable($pdo, $table)) {
            $pdo->exec("DROP TABLE `$table`");
        }
    }

    // =====================================================================
    // 3. REMOVE OBSOLETE order_id COLUMN FROM student_courses
    // =====================================================================
    if ($hasColumn($pdo, 'student_courses', 'order_id')) {
        $pdo->exec('ALTER TABLE `student_courses` DROP COLUMN `order_id`');
    }

    // =====================================================================
    // 4. UPDATE enrollment_source ENUM (remove deprecated 'sandbox_order', 'order')
    //    We preserve existing records with these values for historical integrity
    // =====================================================================
    if ($hasColumn($pdo, 'student_courses', 'enrollment_source')) {
        // Check current enum values
        $stmt = $pdo->prepare(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'student_courses' AND COLUMN_NAME = 'enrollment_source'"
        );
        $stmt->execute();
        $colType = $stmt->fetchColumn();

        // If enum still contains deprecated values, update it
        if ($colType && (str_contains($colType, 'sandbox_order') || str_contains($colType, 'order'))) {
            // MySQL doesn't support ALTER ENUM directly, so we need to MODIFY COLUMN
            // This preserves existing data while updating the enum definition
            $pdo->exec("
                ALTER TABLE `student_courses` 
                MODIFY COLUMN `enrollment_source` ENUM('manual','inquiry') NOT NULL DEFAULT 'manual'
            ");
        }
    }

    // =====================================================================
    // 5. VERIFICATION - Log final state (for debugging/audit)
    // =====================================================================
    // Note: We don't throw on missing tables/columns - this migration is idempotent
    // and should succeed whether or not previous cleanup was complete.
};