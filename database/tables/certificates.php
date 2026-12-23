<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $resolveIdType = static function (string $table) use ($pdo): string {
        $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE 'id'");
        if ($stmt && ($col = $stmt->fetch())) {
            if (stripos((string)$col['Type'], 'unsigned') !== false) {
                return 'INT UNSIGNED';
            }
        }
        return 'INT';
    };

    $stuIdType     = $resolveIdType('students');
    $coursesIdType = $resolveIdType('courses');
    $usersIdType   = $resolveIdType('users');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `certificates` (
            `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `certificate_id` VARCHAR(80) NOT NULL,
            `verification_token` VARCHAR(64) NULL DEFAULT NULL,
            `student_id` {$stuIdType} NOT NULL,
            `course_id` {$coursesIdType} DEFAULT NULL,
            `registration_no` VARCHAR(100) NOT NULL DEFAULT '',
            `enrollment_no` VARCHAR(100) NOT NULL DEFAULT '',
            `issue_date` DATE DEFAULT NULL,
            `status` VARCHAR(30) NOT NULL DEFAULT 'valid',
            `delivery_status` ENUM('issued','delivered') NOT NULL DEFAULT 'issued',
            `delivered_at` DATETIME NULL DEFAULT NULL,
            `delivered_by` {$usersIdType} NULL DEFAULT NULL,
            `grade` VARCHAR(10) DEFAULT NULL,
            `issued_by` {$usersIdType} DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `certificate_id` (`certificate_id`),
            UNIQUE KEY `uq_certificates_verification_token` (`verification_token`),
            KEY `idx_certificates_student_id` (`student_id`),
            KEY `idx_certificates_course_id` (`course_id`),
            KEY `idx_certificates_status` (`status`),
            KEY `idx_certificates_issue_date` (`issue_date`),
            KEY `idx_cert_student_course` (`student_id`, `course_id`),
            KEY `idx_cert_reg_no` (`registration_no`),
            KEY `idx_cert_enroll_no` (`enrollment_no`),
            CONSTRAINT `fk_cert_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_certificate_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_certificate_issuer` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $certIdType = $resolveIdType('certificates');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `certificate_courses` (
            `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `certificate_id` {$certIdType} NOT NULL,
            `course_id` {$coursesIdType} NOT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_certificate_course` (`certificate_id`, `course_id`),
            KEY `idx_certificate_course_course` (`course_id`),
            CONSTRAINT `fk_certificate_course_cert` FOREIGN KEY (`certificate_id`) REFERENCES `certificates` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_certificate_course_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
