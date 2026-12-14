<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `student_inquiries` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `application_no` VARCHAR(30) NOT NULL UNIQUE,
            `idempotency_key` VARCHAR(64) DEFAULT NULL,
            `full_name` VARCHAR(255) NOT NULL DEFAULT '',
            `email` VARCHAR(255) NOT NULL DEFAULT '',
            `mobile` VARCHAR(30) NOT NULL DEFAULT '',
            `date_of_birth` DATE DEFAULT NULL,
            `gender` VARCHAR(20) DEFAULT NULL,
            `address` TEXT NULL,
            `profile_photo` VARCHAR(255) NOT NULL DEFAULT '',
            `registration_date` DATE DEFAULT NULL,
            `status` ENUM('Pending','Accepted','Rejected') NOT NULL DEFAULT 'Pending',
            `admin_notes` TEXT NULL,
            `reviewed_by` INT DEFAULT NULL,
            `reviewed_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_inq_idempotency` (`idempotency_key`),
            KEY `idx_inq_status` (`status`),
            KEY `idx_inq_status_email` (`status`, `email`(191)),
            KEY `idx_inq_status_mobile` (`status`, `mobile`),
            KEY `idx_inq_email` (`email`),
            KEY `idx_inq_mobile` (`mobile`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $inqIdType = 'INT UNSIGNED';
    $iColStmt = $pdo->query("SHOW COLUMNS FROM `student_inquiries` LIKE 'id'");
    if ($iColStmt && ($iCol = $iColStmt->fetch())) {
        if (stripos((string)$iCol['Type'], 'unsigned') === false) {
            $inqIdType = 'INT(11)';
        }
    }

    $coursesIdType = 'INT UNSIGNED';
    $cColStmt = $pdo->query("SHOW COLUMNS FROM `courses` LIKE 'id'");
    if ($cColStmt && ($cCol = $cColStmt->fetch())) {
        if (stripos((string)$cCol['Type'], 'unsigned') === false) {
            $coursesIdType = 'INT(11)';
        }
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `student_inquiry_courses` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `inquiry_id` {$inqIdType} NOT NULL,
            `course_id` {$coursesIdType} NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_inq_course` (`inquiry_id`, `course_id`),
            KEY `idx_inq_course_course` (`course_id`),
            CONSTRAINT `fk_inq_course_inquiry` FOREIGN KEY (`inquiry_id`) REFERENCES `student_inquiries` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_inq_course_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
