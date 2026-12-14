<?php
declare(strict_types=1);

/**
 * LMS, Student Accounts, Orders, Sandbox Payments, Progress & Admin Activity Schema Builder
 * Shared safely by both fresh installations and migration 004_lms_core_schema.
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

    // 1. Admin Activity Logs (Phase 06)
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

    // 2. Student Accounts (Phase 07 — strictly separate from admin users)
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

    // 3. Single-use Hashed Student Account Tokens (Phase 07)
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

    // 4. Course Modules (Phase 09)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `course_modules` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `course_id` {$coursesIdType} NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `description` TEXT NULL,
            `sort_order` INT UNSIGNED NOT NULL DEFAULT 1,
            `status` ENUM('draft','published','archived') NOT NULL DEFAULT 'published',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_cm_course_order` (`course_id`, `sort_order`),
            KEY `idx_cm_status` (`status`),
            CONSTRAINT `fk_cm_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 5. Course Lessons (Phase 09)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `course_lessons` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `module_id` INT UNSIGNED NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `content_type` ENUM('text','video','document','resource_only') NOT NULL DEFAULT 'text',
            `summary` TEXT NULL,
            `lesson_body` MEDIUMTEXT NULL,
            `duration_minutes` INT UNSIGNED DEFAULT NULL,
            `sort_order` INT UNSIGNED NOT NULL DEFAULT 1,
            `is_required` TINYINT(1) NOT NULL DEFAULT 1,
            `status` ENUM('draft','published','archived') NOT NULL DEFAULT 'published',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_cl_module_order` (`module_id`, `sort_order`),
            KEY `idx_cl_status` (`status`),
            CONSTRAINT `fk_cl_module` FOREIGN KEY (`module_id`) REFERENCES `course_modules` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 6. Private Course Learning Resources (Phase 09)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `course_resources` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `lesson_id` INT UNSIGNED NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `resource_type` ENUM('pdf','document','image','video','archive','code','external_link') NOT NULL,
            `stored_filename` VARCHAR(255) DEFAULT NULL,
            `original_filename` VARCHAR(255) DEFAULT NULL,
            `mime_type` VARCHAR(120) DEFAULT NULL,
            `file_size` BIGINT UNSIGNED DEFAULT NULL,
            `external_url` VARCHAR(500) DEFAULT NULL,
            `sort_order` INT UNSIGNED NOT NULL DEFAULT 1,
            `status` ENUM('active','archived') NOT NULL DEFAULT 'active',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_cr_lesson_order` (`lesson_id`, `sort_order`),
            KEY `idx_cr_status` (`status`),
            CONSTRAINT `fk_cr_lesson` FOREIGN KEY (`lesson_id`) REFERENCES `course_lessons` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 7. Purchase Orders (Phase 10 — immutable financial history)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `orders` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `order_ref` VARCHAR(40) NOT NULL UNIQUE,
            `account_id` INT UNSIGNED NOT NULL,
            `student_id` {$studentsIdType} DEFAULT NULL,
            `currency` CHAR(3) NOT NULL DEFAULT 'INR',
            `subtotal_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `discount_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `total_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `status` ENUM('pending','paid','failed','cancelled','expired','refunded') NOT NULL DEFAULT 'pending',
            `is_sandbox` TINYINT(1) NOT NULL DEFAULT 1,
            `fulfilled_at` DATETIME DEFAULT NULL,
            `notes` VARCHAR(500) NOT NULL DEFAULT '',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_ord_account` (`account_id`),
            KEY `idx_ord_acc_status` (`account_id`, `status`),
            KEY `idx_ord_student` (`student_id`),
            KEY `idx_ord_status_sandbox` (`status`, `is_sandbox`),
            KEY `idx_ord_created` (`created_at`),
            CONSTRAINT `fk_ord_account` FOREIGN KEY (`account_id`) REFERENCES `student_accounts` (`id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_ord_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 8. Order Items with Immutable Price Snapshots (Phase 08 / 10)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `order_items` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `order_id` INT UNSIGNED NOT NULL,
            `course_id` {$coursesIdType} NOT NULL,
            `course_title_snapshot` VARCHAR(255) NOT NULL,
            `course_code_snapshot` VARCHAR(60) NOT NULL DEFAULT '',
            `original_price_snapshot` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `unit_price_snapshot` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_order_course` (`order_id`, `course_id`),
            KEY `idx_oi_course` (`course_id`),
            CONSTRAINT `fk_oi_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_oi_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 9. Payments & Sandbox Transaction Attempts (Phase 10)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `payments` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `transaction_ref` VARCHAR(64) NOT NULL UNIQUE,
            `idempotency_key` VARCHAR(64) DEFAULT NULL UNIQUE,
            `request_fingerprint` CHAR(64) DEFAULT NULL,
            `order_id` INT UNSIGNED NOT NULL,
            `account_id` INT UNSIGNED NOT NULL,
            `provider` VARCHAR(40) NOT NULL DEFAULT 'sandbox',
            `payment_mode` VARCHAR(30) NOT NULL DEFAULT 'test',
            `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `currency` CHAR(3) NOT NULL DEFAULT 'INR',
            `status` ENUM('pending','succeeded','failed','cancelled','expired','refunded') NOT NULL DEFAULT 'pending',
            `is_sandbox` TINYINT(1) NOT NULL DEFAULT 1,
            `gateway_payload` TEXT NULL,
            `failure_reason` VARCHAR(255) NOT NULL DEFAULT '',
            `verified_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_pay_order` (`order_id`),
            KEY `idx_pay_account` (`account_id`),
            KEY `idx_pay_acct_order_idem` (`account_id`, `order_id`, `idempotency_key`),
            KEY `idx_pay_status_sandbox` (`status`, `is_sandbox`),
            CONSTRAINT `fk_pay_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_pay_account` FOREIGN KEY (`account_id`) REFERENCES `student_accounts` (`id`) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 10. Student Lesson Progress Tracking (Phase 12)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `student_lesson_progress` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `account_id` INT UNSIGNED NOT NULL,
            `student_id` {$studentsIdType} DEFAULT NULL,
            `course_id` {$coursesIdType} NOT NULL,
            `lesson_id` INT UNSIGNED NOT NULL,
            `status` ENUM('started','completed') NOT NULL DEFAULT 'started',
            `started_at` DATETIME DEFAULT NULL,
            `completed_at` DATETIME DEFAULT NULL,
            `last_accessed_at` DATETIME DEFAULT NULL,
            `updated_by_admin_id` {$usersIdType} DEFAULT NULL,
            UNIQUE KEY `uniq_account_lesson` (`account_id`, `lesson_id`),
            KEY `idx_slp_student_course` (`student_id`, `course_id`),
            KEY `idx_slp_course` (`course_id`),
            CONSTRAINT `fk_slp_account` FOREIGN KEY (`account_id`) REFERENCES `student_accounts` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_slp_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_slp_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_slp_lesson` FOREIGN KEY (`lesson_id`) REFERENCES `course_lessons` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_slp_admin` FOREIGN KEY (`updated_by_admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Non-destructive enrichment on existing authoritative `student_courses` enrollment table
    if (!$hasColumn($pdo, 'student_courses', 'enrollment_source')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD COLUMN `enrollment_source` ENUM('manual','inquiry','sandbox_order','order') NOT NULL DEFAULT 'manual' AFTER `status`");
    }
    if (!$hasColumn($pdo, 'student_courses', 'order_id')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD COLUMN `order_id` INT UNSIGNED DEFAULT NULL AFTER `enrollment_source`");
    }
    if (!$hasColumn($pdo, 'student_courses', 'updated_at')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`");
    }
    if (!$hasIndexOrConstraint($pdo, 'student_courses', 'fk_student_courses_order')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD CONSTRAINT `fk_student_courses_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL");
    }
};
