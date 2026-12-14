<?php
declare(strict_types=1);

/**
 * Authorized Training Partner (ATP) & Certification Management Schema Builder
 * Shared safely by fresh installations and migration 010_authorized_training_partners.
 * Strictly additive, idempotent, and compatible with MySQL 8.0+ & MariaDB 10.4+.
 */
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

    $hasColumn = static function (string $table, string $column) use ($pdo): bool {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c"
        );
        $stmt->execute([':t' => $table, ':c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $hasIndex = static function (string $table, string $indexName) use ($pdo): bool {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i"
        );
        $stmt->execute([':t' => $table, ':i' => $indexName]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $hasConstraint = static function (string $table, string $constraintName) use ($pdo): bool {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND CONSTRAINT_NAME = :c"
        );
        $stmt->execute([':t' => $table, ':c' => $constraintName]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $usersIdType    = $resolveIdType('users');
    $centresIdType  = $resolveIdType('centres');
    $coursesIdType  = $resolveIdType('courses');
    $studentsIdType = $resolveIdType('students');
    $scIdType       = $resolveIdType('student_courses');
    $certIdType     = $resolveIdType('certificates');

    // -------------------------------------------------------------------------
    // 1. Safely extend `centres`
    // -------------------------------------------------------------------------
    $centreCols = [
        'ownership_type'    => "ADD COLUMN `ownership_type` ENUM('acesd_office','external_partner','acetech_internal') NOT NULL DEFAULT 'external_partner' AFTER `centre_type`",
        'institute_type'    => "ADD COLUMN `institute_type` VARCHAR(80) NULL DEFAULT NULL AFTER `centre_name`",
        'registration_no'   => "ADD COLUMN `registration_no` VARCHAR(100) NULL DEFAULT NULL AFTER `institute_type`",
        'website'           => "ADD COLUMN `website` VARCHAR(255) NULL DEFAULT NULL AFTER `email`",
        'auth_status'       => "ADD COLUMN `auth_status` ENUM('active','suspended','inactive') NOT NULL DEFAULT 'active' AFTER `status`",
        'authorization_ref' => "ADD COLUMN `authorization_ref` VARCHAR(60) NULL DEFAULT NULL AFTER `auth_status`",
        'authorized_at'     => "ADD COLUMN `authorized_at` DATE NULL DEFAULT NULL AFTER `authorization_ref`",
        'authorized_by'     => "ADD COLUMN `authorized_by` {$usersIdType} NULL DEFAULT NULL AFTER `authorized_at`",
        'is_public_listed'  => "ADD COLUMN `is_public_listed` TINYINT(1) NOT NULL DEFAULT 1 AFTER `authorized_by`",
        'suspension_reason' => "ADD COLUMN `suspension_reason` VARCHAR(500) NULL DEFAULT NULL AFTER `is_public_listed`",
        'suspended_at'      => "ADD COLUMN `suspended_at` DATETIME NULL DEFAULT NULL AFTER `suspension_reason`",
        'suspended_by'      => "ADD COLUMN `suspended_by` {$usersIdType} NULL DEFAULT NULL AFTER `suspended_at`",
    ];
    foreach ($centreCols as $col => $ddl) {
        if (!$hasColumn('centres', $col)) {
            $pdo->exec("ALTER TABLE `centres` {$ddl}");
        }
    }
    if (!$hasIndex('centres', 'uq_centres_auth_ref')) {
        $pdo->exec("ALTER TABLE `centres` ADD UNIQUE KEY `uq_centres_auth_ref` (`authorization_ref`)");
    }
    if (!$hasIndex('centres', 'idx_centres_auth_status')) {
        $pdo->exec("ALTER TABLE `centres` ADD INDEX `idx_centres_auth_status` (`centre_type`, `auth_status`, `is_public_listed`)");
    }
    // Sync existing enrollment_office rows to acesd_office & inactive rows to inactive auth_status
    $pdo->exec("UPDATE `centres` SET `ownership_type` = 'acesd_office' WHERE `centre_type` = 'enrollment_office' AND `ownership_type` = 'external_partner'");
    $pdo->exec("UPDATE `centres` SET `auth_status` = 'inactive' WHERE `status` = 0 AND `auth_status` = 'active'");

    // -------------------------------------------------------------------------
    // 2. Safely extend `courses` with certification_fee
    // -------------------------------------------------------------------------
    if (!$hasColumn('courses', 'certification_fee')) {
        $pdo->exec("ALTER TABLE `courses` ADD COLUMN `certification_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00");
    }

    // -------------------------------------------------------------------------
    // 3. `institute_inquiries`
    // -------------------------------------------------------------------------
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `institute_inquiries` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `inquiry_no` VARCHAR(40) NOT NULL,
            `idempotency_key` VARCHAR(64) NULL DEFAULT NULL,
            `institute_name` VARCHAR(200) NOT NULL,
            `institute_type` VARCHAR(80) NOT NULL,
            `registration_no` VARCHAR(100) NULL DEFAULT NULL,
            `contact_person` VARCHAR(150) NOT NULL,
            `mobile` VARCHAR(30) NOT NULL,
            `email` VARCHAR(191) NOT NULL,
            `address` TEXT NOT NULL,
            `city` VARCHAR(100) NOT NULL,
            `state` VARCHAR(100) NOT NULL,
            `pincode` VARCHAR(20) NOT NULL,
            `website` VARCHAR(255) NULL DEFAULT NULL,
            `message` TEXT NULL,
            `consent_given` TINYINT(1) NOT NULL DEFAULT 1,
            `status` ENUM('pending','under_review','approved','rejected') NOT NULL DEFAULT 'pending',
            `centre_id` {$centresIdType} NULL DEFAULT NULL,
            `reviewed_by` {$usersIdType} NULL DEFAULT NULL,
            `reviewed_at` DATETIME NULL DEFAULT NULL,
            `review_notes` TEXT NULL,
            `rejection_reason` TEXT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_inst_inq_no` (`inquiry_no`),
            UNIQUE KEY `uq_inst_inq_idem` (`idempotency_key`),
            KEY `idx_inst_inq_status` (`status`),
            KEY `idx_inst_inq_email` (`email`),
            KEY `idx_inst_inq_mobile` (`mobile`),
            KEY `idx_inst_inq_centre` (`centre_id`),
            CONSTRAINT `fk_inst_inq_centre` FOREIGN KEY (`centre_id`) REFERENCES `centres` (`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_inst_inq_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -------------------------------------------------------------------------
    // 4. `institute_accounts`
    // -------------------------------------------------------------------------
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `institute_accounts` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `centre_id` {$centresIdType} NOT NULL,
            `full_name` VARCHAR(150) NOT NULL,
            `username` VARCHAR(80) NOT NULL,
            `email` VARCHAR(191) NOT NULL,
            `password_hash` VARCHAR(255) NOT NULL,
            `must_change_password` TINYINT(1) NOT NULL DEFAULT 1,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `last_login_at` DATETIME NULL DEFAULT NULL,
            `password_changed_at` DATETIME NULL DEFAULT NULL,
            `created_by` {$usersIdType} NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_inst_acc_username` (`username`),
            UNIQUE KEY `uq_inst_acc_email` (`email`),
            KEY `idx_inst_acc_centre` (`centre_id`),
            KEY `idx_inst_acc_active` (`is_active`),
            CONSTRAINT `fk_inst_acc_centre` FOREIGN KEY (`centre_id`) REFERENCES `centres` (`id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_inst_acc_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -------------------------------------------------------------------------
    // 5. `institute_courses`
    // -------------------------------------------------------------------------
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `institute_courses` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `centre_id` {$centresIdType} NOT NULL,
            `course_id` {$coursesIdType} NOT NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `authorized_by` {$usersIdType} NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_inst_course` (`centre_id`, `course_id`),
            KEY `idx_ic_course` (`course_id`),
            KEY `idx_ic_active` (`centre_id`, `is_active`),
            CONSTRAINT `fk_ic_centre` FOREIGN KEY (`centre_id`) REFERENCES `centres` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_ic_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_ic_auth_by` FOREIGN KEY (`authorized_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -------------------------------------------------------------------------
    // 6. Safely extend `student_inquiries`
    // -------------------------------------------------------------------------
    $siCols = [
        'centre_id'                 => "ADD COLUMN `centre_id` {$centresIdType} NULL DEFAULT NULL AFTER `application_no`",
        'registration_source'       => "ADD COLUMN `registration_source` ENUM('self','institute','acetech','legacy') NOT NULL DEFAULT 'self' AFTER `centre_id`",
        'submitted_by_institute_id' => "ADD COLUMN `submitted_by_institute_id` INT UNSIGNED NULL DEFAULT NULL AFTER `registration_source`",
        'reviewed_by_institute_id'  => "ADD COLUMN `reviewed_by_institute_id` INT UNSIGNED NULL DEFAULT NULL AFTER `reviewed_by`",
        'approved_student_id'       => "ADD COLUMN `approved_student_id` {$studentsIdType} NULL DEFAULT NULL AFTER `reviewed_by_institute_id`",
        'city'                      => "ADD COLUMN `city` VARCHAR(100) NULL DEFAULT NULL AFTER `address`",
        'state'                     => "ADD COLUMN `state` VARCHAR(100) NULL DEFAULT NULL AFTER `city`",
        'pincode'                   => "ADD COLUMN `pincode` VARCHAR(20) NULL DEFAULT NULL AFTER `state`",
    ];
    foreach ($siCols as $col => $ddl) {
        if (!$hasColumn('student_inquiries', $col)) {
            $pdo->exec("ALTER TABLE `student_inquiries` {$ddl}");
        }
    }
    if (!$hasIndex('student_inquiries', 'idx_si_centre')) {
        $pdo->exec("ALTER TABLE `student_inquiries` ADD INDEX `idx_si_centre` (`centre_id`, `status`)");
    }
    if (!$hasIndex('student_inquiries', 'idx_si_reg_source')) {
        $pdo->exec("ALTER TABLE `student_inquiries` ADD INDEX `idx_si_reg_source` (`registration_source`)");
    }
    if (!$hasConstraint('student_inquiries', 'fk_si_centre')) {
        $pdo->exec("ALTER TABLE `student_inquiries` ADD CONSTRAINT `fk_si_centre` FOREIGN KEY (`centre_id`) REFERENCES `centres` (`id`) ON DELETE SET NULL");
    }
    if (!$hasConstraint('student_inquiries', 'fk_si_sub_inst')) {
        $pdo->exec("ALTER TABLE `student_inquiries` ADD CONSTRAINT `fk_si_sub_inst` FOREIGN KEY (`submitted_by_institute_id`) REFERENCES `institute_accounts` (`id`) ON DELETE SET NULL");
    }
    if (!$hasConstraint('student_inquiries', 'fk_si_rev_inst')) {
        $pdo->exec("ALTER TABLE `student_inquiries` ADD CONSTRAINT `fk_si_rev_inst` FOREIGN KEY (`reviewed_by_institute_id`) REFERENCES `institute_accounts` (`id`) ON DELETE SET NULL");
    }
    if (!$hasConstraint('student_inquiries', 'fk_si_approved_student')) {
        $pdo->exec("ALTER TABLE `student_inquiries` ADD CONSTRAINT `fk_si_approved_student` FOREIGN KEY (`approved_student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL");
    }

    // -------------------------------------------------------------------------
    // 7. Safely extend `student_courses` (preserve nullable defaults for ACETECH)
    // -------------------------------------------------------------------------
    $scCols = [
        'centre_id'                  => "ADD COLUMN `centre_id` {$centresIdType} NULL DEFAULT NULL AFTER `course_id`",
        'registration_source'        => "ADD COLUMN `registration_source` ENUM('self','institute','acetech','legacy') NULL DEFAULT NULL AFTER `enrollment_source`",
        'registered_by_institute_id' => "ADD COLUMN `registered_by_institute_id` INT UNSIGNED NULL DEFAULT NULL AFTER `registration_source`",
        'expected_completion_date'   => "ADD COLUMN `expected_completion_date` DATE NULL DEFAULT NULL AFTER `enrolled_at`",
        'completion_grade'           => "ADD COLUMN `completion_grade` VARCHAR(15) NULL DEFAULT NULL AFTER `completed_at`",
        'completion_remarks'         => "ADD COLUMN `completion_remarks` VARCHAR(500) NULL DEFAULT NULL AFTER `completion_grade`",
        'completed_by_institute_id'  => "ADD COLUMN `completed_by_institute_id` INT UNSIGNED NULL DEFAULT NULL AFTER `completion_remarks`",
        'completion_recorded_at'     => "ADD COLUMN `completion_recorded_at` DATETIME NULL DEFAULT NULL AFTER `completed_by_institute_id`",
    ];
    foreach ($scCols as $col => $ddl) {
        if (!$hasColumn('student_courses', $col)) {
            $pdo->exec("ALTER TABLE `student_courses` {$ddl}");
        }
    }
    if (!$hasIndex('student_courses', 'idx_sc_centre_status')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD INDEX `idx_sc_centre_status` (`centre_id`, `status`, `certification_status`)");
    }
    if (!$hasIndex('student_courses', 'idx_sc_reg_source')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD INDEX `idx_sc_reg_source` (`registration_source`)");
    }
    if (!$hasConstraint('student_courses', 'fk_sc_centre')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD CONSTRAINT `fk_sc_centre` FOREIGN KEY (`centre_id`) REFERENCES `centres` (`id`) ON DELETE SET NULL");
    }
    if (!$hasConstraint('student_courses', 'fk_sc_reg_inst')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD CONSTRAINT `fk_sc_reg_inst` FOREIGN KEY (`registered_by_institute_id`) REFERENCES `institute_accounts` (`id`) ON DELETE SET NULL");
    }
    if (!$hasConstraint('student_courses', 'fk_sc_comp_inst')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD CONSTRAINT `fk_sc_comp_inst` FOREIGN KEY (`completed_by_institute_id`) REFERENCES `institute_accounts` (`id`) ON DELETE SET NULL");
    }

    // -------------------------------------------------------------------------
    // 8. `certificate_requests`
    // -------------------------------------------------------------------------
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `certificate_requests` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `request_no` VARCHAR(40) NOT NULL,
            `centre_id` {$centresIdType} NOT NULL,
            `student_course_id` {$scIdType} NOT NULL,
            `active_student_course_id` {$scIdType} NULL DEFAULT NULL,
            `student_id` {$studentsIdType} NOT NULL,
            `course_id` {$coursesIdType} NOT NULL,
            `requested_by` INT UNSIGNED NULL DEFAULT NULL,
            `requested_by_admin_id` {$usersIdType} NULL DEFAULT NULL,
            `completion_date` DATE NOT NULL,
            `grade` VARCHAR(15) NULL DEFAULT NULL,
            `remarks` TEXT NULL,
            `certification_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `fee_waived` TINYINT(1) NOT NULL DEFAULT 0,
            `waived_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `fee_waiver_reason` VARCHAR(255) NULL DEFAULT NULL,
            `fee_waived_by` {$usersIdType} NULL DEFAULT NULL,
            `fee_waived_at` DATETIME NULL DEFAULT NULL,
            `status` ENUM('pending','under_review','correction_required','approved','rejected','issued') NOT NULL DEFAULT 'pending',
            `payment_status` ENUM('unpaid','payment_submitted','partially_paid','verified_paid','rejected_payment','fee_waived') NOT NULL DEFAULT 'unpaid',
            `certificate_id` {$certIdType} NULL DEFAULT NULL,
            `reviewed_by` {$usersIdType} NULL DEFAULT NULL,
            `reviewed_at` DATETIME NULL DEFAULT NULL,
            `correction_notes` TEXT NULL,
            `rejection_reason` TEXT NULL,
            `issued_at` DATETIME NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_cert_req_no` (`request_no`),
            UNIQUE KEY `uq_cert_req_active_sc` (`active_student_course_id`),
            KEY `idx_cert_req_centre` (`centre_id`, `status`, `payment_status`),
            KEY `idx_cert_req_sc` (`student_course_id`),
            KEY `idx_cert_req_student` (`student_id`),
            KEY `idx_cert_req_cert` (`certificate_id`),
            CONSTRAINT `fk_creq_centre` FOREIGN KEY (`centre_id`) REFERENCES `centres` (`id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_creq_sc` FOREIGN KEY (`student_course_id`) REFERENCES `student_courses` (`id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_creq_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_creq_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_creq_req_by` FOREIGN KEY (`requested_by`) REFERENCES `institute_accounts` (`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_creq_req_admin` FOREIGN KEY (`requested_by_admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_creq_cert` FOREIGN KEY (`certificate_id`) REFERENCES `certificates` (`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_creq_rev_by` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_creq_waived_by` FOREIGN KEY (`fee_waived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    if (!$hasColumn('certificate_requests', 'waived_amount')) {
        $pdo->exec('ALTER TABLE `certificate_requests` ADD COLUMN `waived_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `fee_waived`');
    }
    if (!$hasColumn('certificate_requests', 'fee_waived_by')) {
        $pdo->exec("ALTER TABLE `certificate_requests` ADD COLUMN `fee_waived_by` {$usersIdType} NULL DEFAULT NULL AFTER `fee_waiver_reason`");
    }
    if (!$hasColumn('certificate_requests', 'fee_waived_at')) {
        $pdo->exec('ALTER TABLE `certificate_requests` ADD COLUMN `fee_waived_at` DATETIME NULL DEFAULT NULL AFTER `fee_waived_by`');
    }
    if (!$hasConstraint('certificate_requests', 'fk_creq_waived_by')) {
        $pdo->exec('ALTER TABLE `certificate_requests` ADD CONSTRAINT `fk_creq_waived_by` FOREIGN KEY (`fee_waived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL');
    }

    // -------------------------------------------------------------------------
    // 9. `institute_payments`
    // -------------------------------------------------------------------------
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `institute_payments` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `payment_no` VARCHAR(40) NOT NULL,
            `centre_id` {$centresIdType} NOT NULL,
            `amount` DECIMAL(10,2) NOT NULL,
            `payment_method` ENUM('upi','bank_transfer','cash','other') NOT NULL DEFAULT 'bank_transfer',
            `transaction_reference` VARCHAR(120) NOT NULL DEFAULT '',
            `active_txn_ref` VARCHAR(160) NULL DEFAULT NULL,
            `payment_date` DATE NOT NULL,
            `proof_path` VARCHAR(255) NULL DEFAULT NULL,
            `status` ENUM('pending_verification','verified','rejected','reversed') NOT NULL DEFAULT 'pending_verification',
            `submitted_by` INT UNSIGNED NULL DEFAULT NULL,
            `submitted_by_admin_id` {$usersIdType} NULL DEFAULT NULL,
            `verified_by` {$usersIdType} NULL DEFAULT NULL,
            `verified_at` DATETIME NULL DEFAULT NULL,
            `rejection_reason` TEXT NULL,
            `reversal_reason` TEXT NULL,
            `receipt_no` VARCHAR(40) NULL DEFAULT NULL,
            `remarks` TEXT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_inst_pay_no` (`payment_no`),
            UNIQUE KEY `uq_inst_pay_receipt` (`receipt_no`),
            UNIQUE KEY `uq_inst_pay_active_txn` (`active_txn_ref`),
            KEY `idx_inst_pay_centre` (`centre_id`, `status`),
            KEY `idx_inst_pay_date` (`payment_date`),
            CONSTRAINT `fk_ipay_centre` FOREIGN KEY (`centre_id`) REFERENCES `centres` (`id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_ipay_sub_by` FOREIGN KEY (`submitted_by`) REFERENCES `institute_accounts` (`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_ipay_sub_admin` FOREIGN KEY (`submitted_by_admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_ipay_ver_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -------------------------------------------------------------------------
    // 10. `institute_payment_allocations`
    // -------------------------------------------------------------------------
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `institute_payment_allocations` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `payment_id` INT UNSIGNED NOT NULL,
            `certificate_request_id` INT UNSIGNED NOT NULL,
            `allocated_amount` DECIMAL(10,2) NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_pay_req` (`payment_id`, `certificate_request_id`),
            KEY `idx_ipa_req` (`certificate_request_id`),
            CONSTRAINT `fk_ipa_payment` FOREIGN KEY (`payment_id`) REFERENCES `institute_payments` (`id`) ON DELETE RESTRICT,
            CONSTRAINT `fk_ipa_req` FOREIGN KEY (`certificate_request_id`) REFERENCES `certificate_requests` (`id`) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -------------------------------------------------------------------------
    // 11. `notifications`
    // -------------------------------------------------------------------------
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `notifications` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `recipient_type` ENUM('admin','institute') NOT NULL,
            `recipient_id` INT UNSIGNED NULL DEFAULT NULL,
            `event_type` VARCHAR(80) NOT NULL,
            `title` VARCHAR(200) NOT NULL,
            `message` VARCHAR(500) NOT NULL,
            `link_url` VARCHAR(255) NULL DEFAULT NULL,
            `entity_type` VARCHAR(60) NULL DEFAULT NULL,
            `entity_id` BIGINT UNSIGNED NULL DEFAULT NULL,
            `is_read` TINYINT(1) NOT NULL DEFAULT 0,
            `read_at` DATETIME NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_notif_recipient` (`recipient_type`, `recipient_id`, `is_read`, `created_at`),
            KEY `idx_notif_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // -------------------------------------------------------------------------
    // 12. Delegated Admin -> Institute Portal Access Grants & Tab Sessions
    // -------------------------------------------------------------------------
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `admin_institute_access_grants` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `token_hash` CHAR(64) NOT NULL,
            `admin_id` {$usersIdType} NOT NULL,
            `admin_session_hash` CHAR(64) NOT NULL,
            `centre_id` {$centresIdType} NOT NULL,
            `access_mode` ENUM('view','manage') NOT NULL DEFAULT 'view',
            `expires_at` DATETIME NOT NULL,
            `used_at` DATETIME NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_aiag_token` (`token_hash`),
            KEY `idx_aiag_expires` (`expires_at`),
            CONSTRAINT `fk_aiag_admin` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_aiag_centre` FOREIGN KEY (`centre_id`) REFERENCES `centres` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `admin_institute_sessions` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `context_hash` CHAR(64) NOT NULL,
            `admin_id` {$usersIdType} NOT NULL,
            `admin_session_hash` CHAR(64) NOT NULL,
            `centre_id` {$centresIdType} NOT NULL,
            `access_mode` ENUM('view','manage') NOT NULL DEFAULT 'view',
            `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
            `last_activity_at` DATETIME NOT NULL,
            `expires_at` DATETIME NOT NULL,
            `revoked_at` DATETIME NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_ais_context` (`context_hash`),
            KEY `idx_ais_admin_sess` (`admin_session_hash`, `revoked_at`),
            KEY `idx_ais_centre` (`centre_id`),
            CONSTRAINT `fk_ais_admin` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_ais_centre` FOREIGN KEY (`centre_id`) REFERENCES `centres` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
};
