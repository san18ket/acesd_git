<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $stuIdType = 'INT UNSIGNED';
    $sColStmt = $pdo->query("SHOW COLUMNS FROM `students` LIKE 'id'");
    if ($sColStmt && ($sCol = $sColStmt->fetch())) {
        if (stripos((string)$sCol['Type'], 'unsigned') === false) {
            $stuIdType = 'INT(11)';
        }
    }

    $coursesIdType = 'INT UNSIGNED';
    $cColStmt = $pdo->query("SHOW COLUMNS FROM `courses` LIKE 'id'");
    if ($cColStmt && ($cCol = $cColStmt->fetch())) {
        if (stripos((string)$cCol['Type'], 'unsigned') === false) {
            $coursesIdType = 'INT(11)';
        }
    }

    $usersIdType = 'INT UNSIGNED';
    $uColStmt = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'id'");
    if ($uColStmt && ($uCol = $uColStmt->fetch())) {
        if (stripos((string)$uCol['Type'], 'unsigned') === false) {
            $usersIdType = 'INT(11)';
        }
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `certificates` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `certificate_id` VARCHAR(80) NOT NULL UNIQUE,
            `student_id` {$stuIdType} NOT NULL,
            `registration_no` VARCHAR(100) NOT NULL DEFAULT '',
            `enrollment_no` VARCHAR(100) NOT NULL DEFAULT '',
            `issue_date` DATE DEFAULT NULL,
            `status` VARCHAR(30) NOT NULL DEFAULT 'valid',
            `grade` VARCHAR(10) DEFAULT NULL,
            `issued_by` {$usersIdType} DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_certificates_student_id` (`student_id`),
            KEY `idx_certificates_status` (`status`),
            KEY `idx_certificates_issue_date` (`issue_date`),
            KEY `idx_cert_reg_no` (`registration_no`),
            KEY `idx_cert_enroll_no` (`enrollment_no`),
            CONSTRAINT `fk_certificate_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_certificate_issuer` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $certIdType = 'INT UNSIGNED';
    $certColStmt = $pdo->query("SHOW COLUMNS FROM `certificates` LIKE 'id'");
    if ($certColStmt && ($certCol = $certColStmt->fetch())) {
        if (stripos((string)$certCol['Type'], 'unsigned') === false) {
            $certIdType = 'INT(11)';
        }
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `certificate_courses` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `certificate_id` {$certIdType} NOT NULL,
            `course_id` {$coursesIdType} NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_certificate_course` (`certificate_id`, `course_id`),
            KEY `idx_certificate_course_course` (`course_id`),
            CONSTRAINT `fk_certificate_course_cert` FOREIGN KEY (`certificate_id`) REFERENCES `certificates` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_certificate_course_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
