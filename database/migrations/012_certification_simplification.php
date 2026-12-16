<?php
declare(strict_types=1);

/**
 * Migration 012 — Certification Management Simplification
 *
 * Strictly additive, idempotent, and compatible with legacy ACETECH data:
 * - `app_settings` table for global certification charge (`global_certification_charge`, default 500.00)
 * - `centres.owner_photo` and `institute_inquiries.owner_photo`
 * - `student_courses.certification_charge` (stores assigned charge on enrollment/approval)
 * - `certificates.delivery_status` ('issued' | 'delivered'), `delivered_at`, `delivered_by`
 */
return static function (PDO $pdo): void {
    $hasCol = static function (string $table, string $column) use ($pdo): bool {
        $stmt = $pdo->prepare('
            SELECT COUNT(*) FROM `information_schema`.`COLUMNS`
            WHERE `TABLE_SCHEMA` = DATABASE()
              AND `TABLE_NAME` = :t
              AND `COLUMN_NAME` = :c
        ');
        $stmt->execute([':t' => $table, ':c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $hasConstraint = static function (string $table, string $name) use ($pdo): bool {
        $stmt = $pdo->prepare('
            SELECT COUNT(*) FROM `information_schema`.`TABLE_CONSTRAINTS`
            WHERE `TABLE_SCHEMA` = DATABASE()
              AND `TABLE_NAME` = :t
              AND `CONSTRAINT_NAME` = :c
        ');
        $stmt->execute([':t' => $table, ':c' => $name]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $usersIdCol = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'id'")->fetch();
    $usersIdType = (isset($usersIdCol['Type']) && stripos((string)$usersIdCol['Type'], 'unsigned') !== false)
        ? 'INT UNSIGNED'
        : 'INT';

    // 1. Global settings table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `app_settings` (
            `setting_key` VARCHAR(100) NOT NULL PRIMARY KEY,
            `setting_value` TEXT NOT NULL,
            `updated_by` {$usersIdType} NULL DEFAULT NULL,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT `fk_app_settings_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->prepare("INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`) VALUES ('global_certification_charge', '500.00')")->execute();

    // 2. Institute owner photo
    if (!$hasCol('institute_inquiries', 'owner_photo')) {
        $pdo->exec("ALTER TABLE `institute_inquiries` ADD COLUMN `owner_photo` VARCHAR(255) NULL DEFAULT NULL AFTER `contact_person`");
    }
    if (!$hasCol('centres', 'owner_photo')) {
        $pdo->exec("ALTER TABLE `centres` ADD COLUMN `owner_photo` VARCHAR(255) NULL DEFAULT NULL AFTER `contact_person`");
    }

    // 3. Enrollment-level certification charge snapshot
    if (!$hasCol('student_courses', 'certification_charge')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD COLUMN `certification_charge` DECIMAL(10,2) NULL DEFAULT NULL AFTER `certification_status`");
    }

    // 4. Physical certificate delivery status
    if (!$hasCol('certificates', 'delivery_status')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `delivery_status` ENUM('issued','delivered') NOT NULL DEFAULT 'issued' AFTER `status`");
    }
    if (!$hasCol('certificates', 'delivered_at')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `delivered_at` DATETIME NULL DEFAULT NULL AFTER `delivery_status`");
    }
    if (!$hasCol('certificates', 'delivered_by')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `delivered_by` {$usersIdType} NULL DEFAULT NULL AFTER `delivered_at`");
    }
    if (!$hasConstraint('certificates', 'fk_cert_delivered_by')) {
        $pdo->exec("ALTER TABLE `certificates` ADD CONSTRAINT `fk_cert_delivered_by` FOREIGN KEY (`delivered_by`) REFERENCES `users` (`id`) ON DELETE SET NULL");
    }
};
