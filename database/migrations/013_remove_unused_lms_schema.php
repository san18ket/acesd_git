<?php
declare(strict_types=1);

/**
 * Migration 013 — Remove Unused LMS & Online Course Purchasing Schema
 *
 * Safely removes tables belonging to discontinued LMS and online course purchasing functionality:
 * - course_modules
 * - course_lessons
 * - course_resources
 * - student_lesson_progress
 * - orders
 * - order_items
 * - payments
 *
 * Preserves all certification-related functionality and ACETECH integration.
 * Does NOT remove: student_accounts, student_account_tokens, admin_activity_logs,
 * institute_payments, institute_payment_allocations (certification payments).
 *
 * Idempotent and compatible with MySQL 8 and MariaDB 10.4+.
 * Note: Historical data preservation is handled via external SQL backups (outside public web directory).
 * This migration does NOT create archive tables in the active database.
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

    // Drop foreign key constraints in correct order (child tables first)
    // 1. student_lesson_progress -> course_lessons, course_modules, courses, student_accounts, students, users
    if ($hasConstraint($pdo, 'student_lesson_progress', 'fk_slp_lesson')) {
        $pdo->exec('ALTER TABLE `student_lesson_progress` DROP FOREIGN KEY `fk_slp_lesson`');
    }
    if ($hasConstraint($pdo, 'student_lesson_progress', 'fk_slp_course')) {
        $pdo->exec('ALTER TABLE `student_lesson_progress` DROP FOREIGN KEY `fk_slp_course`');
    }
    if ($hasConstraint($pdo, 'student_lesson_progress', 'fk_slp_student')) {
        $pdo->exec('ALTER TABLE `student_lesson_progress` DROP FOREIGN KEY `fk_slp_student`');
    }
    if ($hasConstraint($pdo, 'student_lesson_progress', 'fk_slp_account')) {
        $pdo->exec('ALTER TABLE `student_lesson_progress` DROP FOREIGN KEY `fk_slp_account`');
    }
    if ($hasConstraint($pdo, 'student_lesson_progress', 'fk_slp_admin')) {
        $pdo->exec('ALTER TABLE `student_lesson_progress` DROP FOREIGN KEY `fk_slp_admin`');
    }

    // 2. course_resources -> course_lessons
    if ($hasConstraint($pdo, 'course_resources', 'fk_cr_lesson')) {
        $pdo->exec('ALTER TABLE `course_resources` DROP FOREIGN KEY `fk_cr_lesson`');
    }

    // 3. course_lessons -> course_modules
    if ($hasConstraint($pdo, 'course_lessons', 'fk_cl_module')) {
        $pdo->exec('ALTER TABLE `course_lessons` DROP FOREIGN KEY `fk_cl_module`');
    }

    // 4. course_modules -> courses
    if ($hasConstraint($pdo, 'course_modules', 'fk_cm_course')) {
        $pdo->exec('ALTER TABLE `course_modules` DROP FOREIGN KEY `fk_cm_course`');
    }

    // 5. payments -> orders, student_accounts
    if ($hasConstraint($pdo, 'payments', 'fk_pay_order')) {
        $pdo->exec('ALTER TABLE `payments` DROP FOREIGN KEY `fk_pay_order`');
    }
    if ($hasConstraint($pdo, 'payments', 'fk_pay_account')) {
        $pdo->exec('ALTER TABLE `payments` DROP FOREIGN KEY `fk_pay_account`');
    }

    // 6. order_items -> orders, courses
    if ($hasConstraint($pdo, 'order_items', 'fk_oi_order')) {
        $pdo->exec('ALTER TABLE `order_items` DROP FOREIGN KEY `fk_oi_order`');
    }
    if ($hasConstraint($pdo, 'order_items', 'fk_oi_course')) {
        $pdo->exec('ALTER TABLE `order_items` DROP FOREIGN KEY `fk_oi_course`');
    }

    // 7. orders -> student_accounts, students
    if ($hasConstraint($pdo, 'orders', 'fk_ord_account')) {
        $pdo->exec('ALTER TABLE `orders` DROP FOREIGN KEY `fk_ord_account`');
    }
    if ($hasConstraint($pdo, 'orders', 'fk_ord_student')) {
        $pdo->exec('ALTER TABLE `orders` DROP FOREIGN KEY `fk_ord_student`');
    }

    // 8. student_courses -> orders (added by LMS migration)
    if ($hasConstraint($pdo, 'student_courses', 'fk_student_courses_order')) {
        $pdo->exec('ALTER TABLE `student_courses` DROP FOREIGN KEY `fk_student_courses_order`');
    }

    // Now drop the tables in correct order (child tables first)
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

    // Remove the order_id column from student_courses since it's no longer needed
    $hasColumn = static function (PDO $pdo, string $table, string $column): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
        );
        $stmt->execute([':t' => $table, ':c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    };

    if ($hasColumn($pdo, 'student_courses', 'order_id')) {
        $pdo->exec('ALTER TABLE `student_courses` DROP COLUMN `order_id`');
    }

    // Remove enrollment_source values related to orders (sandbox_order, order)
    // Note: We keep the column but the values 'sandbox_order' and 'order' will no longer be used
    // Existing records with these values remain for historical integrity
};
