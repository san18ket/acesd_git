<?php
declare(strict_types=1);

/**
 * Student Accounts, Admin Activity Logs & Tokens Schema Builder
 * Shared safely by both fresh installations and migration.
 * LMS tables (course_modules, course_lessons, course_resources, orders, order_items, payments, student_lesson_progress)
 * have been removed in migration 013.
 * Matches existing primary key column signedness dynamically so FKs succeed on all installs.
 */
return static function (PDO $pdo): void {
    $resolveIdColumnType = static function (PDO $pdo, string $table): string {
        $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE 'id'");
        if ($stmt && ($col = $stmt->fetch())) {
            if (stripos((string)$col['Type'], 'unsigned') === false) {
                return 'INT(11)';
            }
        }
        return 'INT UNSIGNED';
    };

    $hasColumn = static function (PDO $pdo, string $table, string $column): bool {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c"
        );
        $stmt->execute([':t' => $table, ':c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $hasIndexOrConstraint = static function (PDO $pdo, string $table, string $name): bool {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND CONSTRAINT_NAME = :c"
        );
        $stmt->execute([':t' => $table, ':c' => $name]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $usersIdType    = $resolveIdColumnType($pdo, 'users');
    $coursesIdType  = $resolveIdColumnType($pdo, 'courses');
    $studentsIdType = $resolveIdColumnType($pdo, 'students');

    // 1. Admin Activity Logs
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `admin_activity_logs` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `admin_id` {$usersIdType} DEFAULT NULL,
            `admin_name` VARCHAR(150) NOT NULL DEFAULT '',
            `action` VARCHAR(80) NOT NULL,
            `entity_type` VARCHAR(60) NOT NULL DEFAULT 'system',
            `entity_id` BIGINT UNSIGNED DEFAULT NULL,
            `summary` VARCHAR(500) NOT NULL DEFAULT '',
            `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_aal_admin` (`admin_id`),
            KEY `idx_aal_action` (`action`),
            KEY `idx_aal_entity` (`entity_type`, `entity_id`),
            KEY `idx_aal_created` (`created_at`),
            CONSTRAINT `fk_aal_admin` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 2. Student Accounts (strictly separate from admin users)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `student_accounts` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `account_code` VARCHAR(30) NOT NULL UNIQUE,
            `student_id` {$studentsIdType} DEFAULT NULL UNIQUE,
            `full_name` VARCHAR(255) NOT NULL,
            `email` VARCHAR(191) NOT NULL UNIQUE,
            `mobile` VARCHAR(30) NOT NULL DEFAULT '',
            `password_hash` VARCHAR(255) NOT NULL,
            `status` ENUM('pending_verification','active','suspended') NOT NULL DEFAULT 'pending_verification',
            `email_verified_at` DATETIME DEFAULT NULL,
            `last_login_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_sa_status` (`status`),
            KEY `idx_sa_mobile` (`mobile`),
            CONSTRAINT `fk_sa_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 3. Single-use Hashed Student Account Tokens
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `student_account_tokens` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `account_id` INT UNSIGNED NOT NULL,
            `token_type` ENUM('email_verify','password_reset') NOT NULL,
            `token_hash` CHAR(64) NOT NULL UNIQUE,
            `expires_at` DATETIME NOT NULL,
            `used_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_sat_account_type` (`account_id`, `token_type`),
            KEY `idx_sat_expires` (`expires_at`),
            CONSTRAINT `fk_sat_account` FOREIGN KEY (`account_id`) REFERENCES `student_accounts` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Non-destructive enrichment on existing authoritative `student_courses` enrollment table
    // enrollment_source values: 'manual', 'inquiry' (LMS 'sandbox_order' and 'order' values removed in migration 013)
    if (!$hasColumn($pdo, 'student_courses', 'enrollment_source')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD COLUMN `enrollment_source` ENUM('manual','inquiry') NOT NULL DEFAULT 'manual' AFTER `status`");
    }
    if (!$hasColumn($pdo, 'student_courses', 'updated_at')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`");
    }
};