<?php
declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `students` (
            `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `student_id` VARCHAR(50) NOT NULL DEFAULT '',
            `name` VARCHAR(255) NOT NULL DEFAULT '',
            `pfp` VARCHAR(255) NOT NULL DEFAULT '',
            `age` INT DEFAULT NULL,
            `mobile` VARCHAR(50) NOT NULL DEFAULT '',
            `school_name` VARCHAR(255) DEFAULT NULL,
            `email` VARCHAR(255) NOT NULL DEFAULT '',
            `city` VARCHAR(100) DEFAULT NULL,
            `state` VARCHAR(100) DEFAULT NULL,
            `course_name` VARCHAR(255) DEFAULT NULL,
            `course_fees` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `balance_fees` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `aadhar` VARCHAR(50) DEFAULT NULL,
            `date_of_joining` DATE DEFAULT NULL,
            `batch` VARCHAR(100) DEFAULT NULL,
            `CID` VARCHAR(100) NOT NULL DEFAULT '',
            `registration_no` VARCHAR(100) NOT NULL DEFAULT '',
            `enrollment_no` VARCHAR(100) NOT NULL DEFAULT '',
            `full_name` VARCHAR(255) NOT NULL DEFAULT '',
            `profile_photo` VARCHAR(255) NOT NULL DEFAULT '',
            `father_name` VARCHAR(255) DEFAULT NULL,
            `mother_name` VARCHAR(255) DEFAULT NULL,
            `alt_mobile` VARCHAR(50) DEFAULT NULL,
            `date_of_birth` DATE DEFAULT NULL,
            `gender` VARCHAR(20) DEFAULT NULL,
            `address` TEXT NULL,
            `pincode` VARCHAR(20) DEFAULT NULL,
            `registration_date` DATE DEFAULT NULL,
            `status` VARCHAR(50) NOT NULL DEFAULT 'Not Certified',
            `source_system` VARCHAR(50) DEFAULT NULL,
            `source_student_id` VARCHAR(100) DEFAULT NULL,
            `import_batch_id` VARCHAR(100) DEFAULT NULL,
            `imported_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_students_student_id` (`student_id`),
            UNIQUE KEY `uniq_source_student` (`source_system`, `source_student_id`),
            KEY `idx_students_email` (`email`),
            KEY `idx_students_mobile` (`mobile`),
            KEY `idx_students_name` (`name`),
            KEY `idx_students_cid` (`CID`),
            KEY `idx_students_status` (`status`),
            KEY `idx_students_date_of_joining` (`date_of_joining`),
            KEY `idx_students_import_batch` (`import_batch_id`),
            KEY `idx_students_registration_date` (`registration_date`),
            KEY `idx_students_reg_no` (`registration_no`),
            KEY `idx_students_enroll_no` (`enrollment_no`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Match existing courses.id and students.id signedness so FKs succeed on both fresh and legacy DBs
    $coursesIdType = 'INT';
    $colStmt = $pdo->query("SHOW COLUMNS FROM `courses` LIKE 'id'");
    if ($colStmt && ($col = $colStmt->fetch())) {
        if (stripos((string)$col['Type'], 'unsigned') !== false) {
            $coursesIdType = 'INT UNSIGNED';
        }
    }

    $stuIdType = 'INT';
    $sColStmt = $pdo->query("SHOW COLUMNS FROM `students` LIKE 'id'");
    if ($sColStmt && ($sCol = $sColStmt->fetch())) {
        if (stripos((string)$sCol['Type'], 'unsigned') !== false) {
            $stuIdType = 'INT UNSIGNED';
        }
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `student_courses` (
            `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `student_id` {$stuIdType} NOT NULL,
            `course_id` {$coursesIdType} NOT NULL,
            `registration_no` VARCHAR(100) NOT NULL DEFAULT '',
            `enrollment_no` VARCHAR(100) NOT NULL DEFAULT '',
            `batch_code` VARCHAR(100) DEFAULT NULL,
            `roll_no` VARCHAR(100) DEFAULT NULL,
            `enrolled_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `completed_at` DATE DEFAULT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'active',
            `certification_status` VARCHAR(20) NOT NULL DEFAULT 'not_certified',
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_student_course` (`student_id`, `course_id`),
            KEY `idx_student_courses_student_id` (`student_id`),
            KEY `idx_student_courses_course_id` (`course_id`),
            KEY `idx_sc_reg_no` (`registration_no`),
            KEY `idx_sc_enroll_no` (`enrollment_no`),
            KEY `idx_sc_batch_code` (`batch_code`),
            CONSTRAINT `fk_student_courses_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_student_courses_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
