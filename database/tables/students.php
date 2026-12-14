<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `students` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `student_id` VARCHAR(50) NOT NULL UNIQUE,
            `registration_no` VARCHAR(100) NOT NULL DEFAULT '',
            `enrollment_no` VARCHAR(100) NOT NULL DEFAULT '',
            `full_name` VARCHAR(255) NOT NULL DEFAULT '',
            `email` VARCHAR(255) NOT NULL DEFAULT '',
            `mobile` VARCHAR(30) NOT NULL DEFAULT '',
            `date_of_birth` DATE DEFAULT NULL,
            `gender` VARCHAR(20) DEFAULT NULL,
            `address` TEXT NULL,
            `profile_photo` VARCHAR(255) NOT NULL DEFAULT '',
            `registration_date` DATE DEFAULT NULL,
            `status` VARCHAR(50) NOT NULL DEFAULT 'Not Certified',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_students_email` (`email`),
            KEY `idx_students_mobile` (`mobile`),
            KEY `idx_students_status` (`status`),
            KEY `idx_students_registration_date` (`registration_date`),
            KEY `idx_students_reg_no` (`registration_no`),
            KEY `idx_students_enroll_no` (`enrollment_no`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Match existing courses.id column type so FKs succeed on both fresh UNSIGNED and legacy SIGNED DBs
    $coursesIdType = 'INT UNSIGNED';
    $colStmt = $pdo->query("SHOW COLUMNS FROM `courses` LIKE 'id'");
    if ($colStmt && ($col = $colStmt->fetch())) {
        if (stripos((string)$col['Type'], 'unsigned') === false) {
            $coursesIdType = 'INT(11)';
        }
    }

    $stuIdType = 'INT UNSIGNED';
    $sColStmt = $pdo->query("SHOW COLUMNS FROM `students` LIKE 'id'");
    if ($sColStmt && ($sCol = $sColStmt->fetch())) {
        if (stripos((string)$sCol['Type'], 'unsigned') === false) {
            $stuIdType = 'INT(11)';
        }
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `student_courses` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `student_id` {$stuIdType} NOT NULL,
            `course_id` {$coursesIdType} NOT NULL,
            `registration_no` VARCHAR(100) NOT NULL DEFAULT '',
            `enrollment_no` VARCHAR(100) NOT NULL DEFAULT '',
            `status` VARCHAR(20) NOT NULL DEFAULT 'active',
            `certification_status` VARCHAR(20) NOT NULL DEFAULT 'not_certified',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_student_course` (`student_id`, `course_id`),
            KEY `idx_student_courses_course_id` (`course_id`),
            KEY `idx_sc_reg_no` (`registration_no`),
            KEY `idx_sc_enroll_no` (`enrollment_no`),
            CONSTRAINT `fk_student_courses_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_student_courses_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
