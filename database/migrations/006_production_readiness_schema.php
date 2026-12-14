<?php
declare(strict_types=1);

/**
 * Migration 006 — Production Readiness Schema Extensions
 * - reference_sequences: atomic concurrency-safe reference counters (APP-YYYY-N+, STU-YYYY-N+, ACC-YYYY-N+, CERT)
 * - course_categories + courses.category_id: dynamic course category filtering with safe FK ON DELETE SET NULL
 * - student_inquiries.idempotency_key + composite pending indexes: transactional duplicate & retry protection
 * - newsletter_subscribers: DB-backed newsletter subscriptions with consent & secure unsubscribe token
 * Strictly additive and idempotent; preserves all existing records and historical migrations.
 */
return static function (PDO $pdo): void {
    $hasColumn = static function (PDO $pdo, string $table, string $column): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
        );
        $stmt->execute([':t' => $table, ':c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $hasIndex = static function (PDO $pdo, string $table, string $indexName): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i'
        );
        $stmt->execute([':t' => $table, ':i' => $indexName]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $hasConstraint = static function (PDO $pdo, string $table, string $constraintName): bool {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND CONSTRAINT_NAME = :c'
        );
        $stmt->execute([':t' => $table, ':c' => $constraintName]);
        return (int)$stmt->fetchColumn() > 0;
    };

    // 1. Atomic reference sequence table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `reference_sequences` (
            `sequence_key` VARCHAR(64) NOT NULL PRIMARY KEY,
            `current_value` BIGINT UNSIGNED NOT NULL DEFAULT 0,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 2. Course Categories table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `course_categories` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(120) NOT NULL,
            `slug` VARCHAR(140) NOT NULL UNIQUE,
            `display_order` INT NOT NULL DEFAULT 0,
            `status` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_cc_status_order` (`status`, `display_order`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 3. Link courses.category_id -> course_categories.id
    if (!$hasColumn($pdo, 'courses', 'category_id')) {
        $pdo->exec('ALTER TABLE `courses` ADD COLUMN `category_id` INT UNSIGNED DEFAULT NULL AFTER `title`');
    }
    if (!$hasIndex($pdo, 'courses', 'idx_courses_status_cat_order')) {
        $pdo->exec('CREATE INDEX `idx_courses_status_cat_order` ON `courses` (`status`, `category_id`, `display_order`)');
    }
    if (!$hasConstraint($pdo, 'courses', 'fk_courses_category')) {
        $pdo->exec('ALTER TABLE `courses` ADD CONSTRAINT `fk_courses_category` FOREIGN KEY (`category_id`) REFERENCES `course_categories` (`id`) ON DELETE SET NULL');
    }

    // 4. Student inquiries idempotency key & query indexes
    if (!$hasColumn($pdo, 'student_inquiries', 'idempotency_key')) {
        $pdo->exec('ALTER TABLE `student_inquiries` ADD COLUMN `idempotency_key` VARCHAR(64) DEFAULT NULL AFTER `application_no`');
    }
    if (!$hasIndex($pdo, 'student_inquiries', 'uniq_inq_idempotency')) {
        $pdo->exec('CREATE UNIQUE INDEX `uniq_inq_idempotency` ON `student_inquiries` (`idempotency_key`)');
    }
    if (!$hasIndex($pdo, 'student_inquiries', 'idx_inq_status_email')) {
        $pdo->exec('CREATE INDEX `idx_inq_status_email` ON `student_inquiries` (`status`, `email`(191))');
    }
    if (!$hasIndex($pdo, 'student_inquiries', 'idx_inq_status_mobile')) {
        $pdo->exec('CREATE INDEX `idx_inq_status_mobile` ON `student_inquiries` (`status`, `mobile`)');
    }

    // 5. Newsletter Subscribers table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `newsletter_subscribers` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `email` VARCHAR(191) NOT NULL UNIQUE,
            `status` ENUM('subscribed','unsubscribed') NOT NULL DEFAULT 'subscribed',
            `unsubscribe_token` CHAR(64) NOT NULL UNIQUE,
            `consent_given` TINYINT(1) NOT NULL DEFAULT 1,
            `consent_text` VARCHAR(255) NOT NULL DEFAULT '',
            `consent_source` VARCHAR(80) NOT NULL DEFAULT 'footer_form',
            `ip_hash` CHAR(64) NOT NULL DEFAULT '',
            `subscribed_at` DATETIME DEFAULT NULL,
            `unsubscribed_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_ns_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
