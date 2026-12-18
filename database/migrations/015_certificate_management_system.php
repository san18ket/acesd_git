<?php
declare(strict_types=1);

/**
 * Migration 015 — Complete Certificate Management, Template Versioning,
 * Transaction-Safe Number Allocation, Immutable Snapshots & Digital Sharing.
 *
 * Strictly additive and safe on existing / legacy records.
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

    $hasIndex = static function (string $table, string $indexName) use ($pdo): bool {
        $stmt = $pdo->prepare('
            SELECT COUNT(*) FROM `information_schema`.`STATISTICS`
            WHERE `TABLE_SCHEMA` = DATABASE()
              AND `TABLE_NAME` = :t
              AND `INDEX_NAME` = :i
        ');
        $stmt->execute([':t' => $table, ':i' => $indexName]);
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

    $colType = static function (string $table, string $column = 'id') use ($pdo): string {
        $row = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'")->fetch();
        return (isset($row['Type']) && stripos((string)$row['Type'], 'unsigned') !== false)
            ? 'INT UNSIGNED'
            : 'INT';
    };

    $usersIdType = $colType('users');
    $centresIdType = $colType('centres');
    $scIdType = $colType('student_courses');
    $creqIdType = $colType('certificate_requests');
    $certIdType = $colType('certificates');

    // 1. Versioned Certificate Template Assets (logos, borders, watermarks, private signatures)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `certificate_template_assets` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `asset_uuid` CHAR(36) NOT NULL,
            `asset_type` ENUM('header_logo','watermark_logo','border','signature') NOT NULL,
            `original_name` VARCHAR(255) NOT NULL DEFAULT '',
            `storage_filename` VARCHAR(255) NOT NULL,
            `mime_type` VARCHAR(80) NOT NULL,
            `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
            `width` INT UNSIGNED NOT NULL DEFAULT 0,
            `height` INT UNSIGNED NOT NULL DEFAULT 0,
            `sha256` CHAR(64) NOT NULL DEFAULT '',
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `uploaded_by` {$usersIdType} NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_cert_tpl_asset_uuid` (`asset_uuid`),
            KEY `idx_cert_tpl_asset_type` (`asset_type`, `is_active`),
            CONSTRAINT `fk_cert_tpl_asset_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 2. Certificate Template Versions (Drafts, Published Versions, History & Rollback)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `certificate_template_versions` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `version_number` INT UNSIGNED NOT NULL,
            `version_label` VARCHAR(150) NOT NULL DEFAULT '',
            `status` ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
            `base_design` VARCHAR(64) NOT NULL DEFAULT 'original_certificate_html_v1',
            `settings_json` LONGTEXT NOT NULL,
            `notes` VARCHAR(500) NULL DEFAULT NULL,
            `created_by` {$usersIdType} NULL DEFAULT NULL,
            `published_by` {$usersIdType} NULL DEFAULT NULL,
            `published_at` DATETIME NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_cert_tpl_version_num` (`version_number`),
            KEY `idx_cert_tpl_status` (`status`, `id`),
            CONSTRAINT `fk_cert_tpl_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_cert_tpl_publisher` FOREIGN KEY (`published_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 3. Staged Verification & Number Allocation Columns on `certificate_requests`
    if (!$hasCol('certificate_requests', 'student_verified')) {
        $pdo->exec("ALTER TABLE `certificate_requests` ADD COLUMN `student_verified` TINYINT(1) NOT NULL DEFAULT 0 AFTER `payment_status`");
    }
    if (!$hasCol('certificate_requests', 'student_verified_by')) {
        $pdo->exec("ALTER TABLE `certificate_requests` ADD COLUMN `student_verified_by` {$usersIdType} NULL DEFAULT NULL AFTER `student_verified`");
    }
    if (!$hasCol('certificate_requests', 'student_verified_at')) {
        $pdo->exec("ALTER TABLE `certificate_requests` ADD COLUMN `student_verified_at` DATETIME NULL DEFAULT NULL AFTER `student_verified_by`");
    }
    if (!$hasCol('certificate_requests', 'student_verification_notes')) {
        $pdo->exec("ALTER TABLE `certificate_requests` ADD COLUMN `student_verification_notes` VARCHAR(500) NULL DEFAULT NULL AFTER `student_verified_at`");
    }
    if (!$hasCol('certificate_requests', 'numbers_generated')) {
        $pdo->exec("ALTER TABLE `certificate_requests` ADD COLUMN `numbers_generated` TINYINT(1) NOT NULL DEFAULT 0 AFTER `student_verification_notes`");
    }
    if (!$hasCol('certificate_requests', 'numbers_generated_by')) {
        $pdo->exec("ALTER TABLE `certificate_requests` ADD COLUMN `numbers_generated_by` {$usersIdType} NULL DEFAULT NULL AFTER `numbers_generated`");
    }
    if (!$hasCol('certificate_requests', 'numbers_generated_at')) {
        $pdo->exec("ALTER TABLE `certificate_requests` ADD COLUMN `numbers_generated_at` DATETIME NULL DEFAULT NULL AFTER `numbers_generated_by`");
    }
    if (!$hasCol('certificate_requests', 'generated_registration_no')) {
        $pdo->exec("ALTER TABLE `certificate_requests` ADD COLUMN `generated_registration_no` VARCHAR(100) NULL DEFAULT NULL AFTER `numbers_generated_at`");
    }
    if (!$hasCol('certificate_requests', 'generated_enrollment_no')) {
        $pdo->exec("ALTER TABLE `certificate_requests` ADD COLUMN `generated_enrollment_no` VARCHAR(100) NULL DEFAULT NULL AFTER `generated_registration_no`");
    }
    if (!$hasConstraint('certificate_requests', 'fk_creq_verified_by')) {
        $pdo->exec("ALTER TABLE `certificate_requests` ADD CONSTRAINT `fk_creq_verified_by` FOREIGN KEY (`student_verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL");
    }
    if (!$hasConstraint('certificate_requests', 'fk_creq_numbers_by')) {
        $pdo->exec("ALTER TABLE `certificate_requests` ADD CONSTRAINT `fk_creq_numbers_by` FOREIGN KEY (`numbers_generated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL");
    }

    // Backfill existing already-issued requests as verified + numbered cleanly
    $pdo->exec("
        UPDATE `certificate_requests` cr
        INNER JOIN `student_courses` sc ON sc.`id` = cr.`student_course_id`
        INNER JOIN `students` s ON s.`id` = cr.`student_id`
        SET cr.`student_verified` = 1,
            cr.`student_verified_at` = COALESCE(cr.`reviewed_at`, cr.`issued_at`, cr.`updated_at`),
            cr.`student_verified_by` = COALESCE(cr.`reviewed_by`, cr.`student_verified_by`),
            cr.`numbers_generated` = CASE WHEN (COALESCE(NULLIF(sc.`registration_no`, ''), NULLIF(s.`registration_no`, '')) IS NOT NULL AND COALESCE(NULLIF(sc.`enrollment_no`, ''), NULLIF(s.`enrollment_no`, '')) IS NOT NULL) THEN 1 ELSE 0 END,
            cr.`numbers_generated_at` = COALESCE(cr.`issued_at`, cr.`updated_at`),
            cr.`generated_registration_no` = COALESCE(NULLIF(sc.`registration_no`, ''), NULLIF(s.`registration_no`, '')),
            cr.`generated_enrollment_no` = COALESCE(NULLIF(sc.`enrollment_no`, ''), NULLIF(s.`enrollment_no`, ''))
        WHERE cr.`status` = 'issued' AND cr.`student_verified` = 0
    ");

    // 4. DB-level Uniqueness Guard Columns (non-destructive for legacy duplicate fixtures)
    if (!$hasCol('students', 'reg_no_unique')) {
        $pdo->exec("ALTER TABLE `students` ADD COLUMN `reg_no_unique` VARCHAR(100) NULL DEFAULT NULL AFTER `registration_no`");
    }
    if (!$hasIndex('students', 'uq_students_reg_no_unique')) {
        $pdo->exec("ALTER TABLE `students` ADD UNIQUE KEY `uq_students_reg_no_unique` (`reg_no_unique`)");
    }
    $pdo->exec("
        UPDATE `students` s
        INNER JOIN (
            SELECT TRIM(`registration_no`) AS rno, MIN(`id`) AS min_id, COUNT(*) AS cnt
            FROM `students`
            WHERE TRIM(COALESCE(`registration_no`, '')) != ''
            GROUP BY TRIM(`registration_no`)
            HAVING cnt = 1
        ) uniq_r ON uniq_r.`min_id` = s.`id`
        SET s.`reg_no_unique` = uniq_r.`rno`
        WHERE s.`reg_no_unique` IS NULL
    ");

    if (!$hasCol('student_courses', 'enr_no_unique')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD COLUMN `enr_no_unique` VARCHAR(100) NULL DEFAULT NULL AFTER `enrollment_no`");
    }
    if (!$hasIndex('student_courses', 'uq_sc_enr_no_unique')) {
        $pdo->exec("ALTER TABLE `student_courses` ADD UNIQUE KEY `uq_sc_enr_no_unique` (`enr_no_unique`)");
    }
    $pdo->exec("
        UPDATE `student_courses` sc
        INNER JOIN (
            SELECT TRIM(`enrollment_no`) AS eno, MIN(`id`) AS min_id, COUNT(*) AS cnt
            FROM `student_courses`
            WHERE TRIM(COALESCE(`enrollment_no`, '')) != ''
            GROUP BY TRIM(`enrollment_no`)
            HAVING cnt = 1
        ) uniq_e ON uniq_e.`min_id` = sc.`id`
        SET sc.`enr_no_unique` = uniq_e.`eno`
        WHERE sc.`enr_no_unique` IS NULL
    ");

    // 5. `certificates` Immutable Snapshots, Review Confirmation, Sharing & Revocation Metadata
    // Note: Institute ownership is authoritatively derived from `certificate_requests` & `student_courses` (no redundant `centre_id` on `certificates`).
    if (!$hasCol('certificates', 'student_course_id')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `student_course_id` {$scIdType} NULL DEFAULT NULL AFTER `course_id`");
    }
    if (!$hasCol('certificates', 'certificate_request_id')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `certificate_request_id` {$creqIdType} NULL DEFAULT NULL AFTER `student_course_id`");
    }
    if (!$hasCol('certificates', 'template_version_id')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `template_version_id` INT UNSIGNED NULL DEFAULT NULL AFTER `certificate_request_id`");
    }
    if (!$hasCol('certificates', 'template_version_no')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `template_version_no` INT UNSIGNED NULL DEFAULT NULL AFTER `template_version_id`");
    }
    if (!$hasCol('certificates', 'content_snapshot_json')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `content_snapshot_json` LONGTEXT NULL DEFAULT NULL AFTER `template_version_no`");
    }
    if (!$hasCol('certificates', 'template_snapshot_json')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `template_snapshot_json` LONGTEXT NULL DEFAULT NULL AFTER `content_snapshot_json`");
    }
    if (!$hasCol('certificates', 'preview_reviewed')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `preview_reviewed` TINYINT(1) NOT NULL DEFAULT 0 AFTER `delivered_by`");
    }
    if (!$hasCol('certificates', 'preview_reviewed_at')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `preview_reviewed_at` DATETIME NULL DEFAULT NULL AFTER `preview_reviewed`");
    }
    if (!$hasCol('certificates', 'preview_reviewed_by')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `preview_reviewed_by` {$usersIdType} NULL DEFAULT NULL AFTER `preview_reviewed_at`");
    }
    if (!$hasCol('certificates', 'shared_with_institute')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `shared_with_institute` TINYINT(1) NOT NULL DEFAULT 0 AFTER `preview_reviewed_by`");
    }
    if (!$hasCol('certificates', 'shared_centre_id')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `shared_centre_id` {$centresIdType} NULL DEFAULT NULL AFTER `shared_with_institute`");
    }
    if (!$hasCol('certificates', 'shared_at')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `shared_at` DATETIME NULL DEFAULT NULL AFTER `shared_centre_id`");
    }
    if (!$hasCol('certificates', 'shared_by')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `shared_by` {$usersIdType} NULL DEFAULT NULL AFTER `shared_at`");
    }
    if (!$hasCol('certificates', 'revoked_at')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `revoked_at` DATETIME NULL DEFAULT NULL AFTER `shared_by`");
    }
    if (!$hasCol('certificates', 'revoked_by')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `revoked_by` {$usersIdType} NULL DEFAULT NULL AFTER `revoked_at`");
    }
    if (!$hasCol('certificates', 'revocation_reason')) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `revocation_reason` VARCHAR(500) NULL DEFAULT NULL AFTER `revoked_by`");
    }

    if (!$hasIndex('certificates', 'idx_cert_shared_centre')) {
        $pdo->exec("ALTER TABLE `certificates` ADD INDEX `idx_cert_shared_centre` (`shared_with_institute`, `shared_centre_id`, `status`)");
    }
    if (!$hasIndex('certificates', 'idx_cert_sc_id')) {
        $pdo->exec("ALTER TABLE `certificates` ADD INDEX `idx_cert_sc_id` (`student_course_id`)");
    }
    if (!$hasConstraint('certificates', 'fk_cert_tpl_version')) {
        $pdo->exec("ALTER TABLE `certificates` ADD CONSTRAINT `fk_cert_tpl_version` FOREIGN KEY (`template_version_id`) REFERENCES `certificate_template_versions` (`id`) ON DELETE SET NULL");
    }
    if (!$hasConstraint('certificates', 'fk_cert_reviewed_by')) {
        $pdo->exec("ALTER TABLE `certificates` ADD CONSTRAINT `fk_cert_reviewed_by` FOREIGN KEY (`preview_reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL");
    }
    if (!$hasConstraint('certificates', 'fk_cert_shared_by')) {
        $pdo->exec("ALTER TABLE `certificates` ADD CONSTRAINT `fk_cert_shared_by` FOREIGN KEY (`shared_by`) REFERENCES `users` (`id`) ON DELETE SET NULL");
    }
    if (!$hasConstraint('certificates', 'fk_cert_revoked_by')) {
        $pdo->exec("ALTER TABLE `certificates` ADD CONSTRAINT `fk_cert_revoked_by` FOREIGN KEY (`revoked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL");
    }

    // Safely backfill student_course_id / certificate_request_id on existing historical certificates
    $pdo->exec("
        UPDATE `certificates` c
        INNER JOIN `certificate_requests` cr ON cr.`certificate_id` = c.`id`
        SET c.`student_course_id` = COALESCE(c.`student_course_id`, cr.`student_course_id`),
            c.`certificate_request_id` = COALESCE(c.`certificate_request_id`, cr.`id`)
        WHERE c.`student_course_id` IS NULL OR c.`certificate_request_id` IS NULL
    ");
    $pdo->exec("
        UPDATE `certificates` c
        INNER JOIN `student_courses` sc ON sc.`student_id` = c.`student_id` AND sc.`course_id` = c.`course_id`
        SET c.`student_course_id` = COALESCE(c.`student_course_id`, sc.`id`)
        WHERE c.`student_course_id` IS NULL
    ");

    // 6. Certificate Sharing & Review Audit History
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `certificate_sharing_logs` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `certificate_id` {$certIdType} NOT NULL,
            `centre_id` {$centresIdType} NULL DEFAULT NULL,
            `action` ENUM('preview_reviewed','shared','resent','revoked') NOT NULL,
            `acted_by` {$usersIdType} NULL DEFAULT NULL,
            `notes` VARCHAR(500) NULL DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_cert_share_cert` (`certificate_id`, `id`),
            CONSTRAINT `fk_cert_share_cert` FOREIGN KEY (`certificate_id`) REFERENCES `certificates` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_cert_share_centre` FOREIGN KEY (`centre_id`) REFERENCES `centres` (`id`) ON DELETE SET NULL,
            CONSTRAINT `fk_cert_share_user` FOREIGN KEY (`acted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 7. Seed Default Published Template Version (Version 1 — Original Approved Design) if absent
    $cnt = (int)$pdo->query("SELECT COUNT(*) FROM `certificate_template_versions`")->fetchColumn();
    if ($cnt === 0) {
        $defaults = function_exists('getDefaultCertificateTemplateSettings')
            ? getDefaultCertificateTemplateSettings()
            : [
                'header_logo_asset' => 'builtin',
                'header_logo_visible' => true,
                'header_logo_x' => '92.250',
                'header_logo_y' => '20.5',
                'header_logo_width' => '25.5',
                'header_logo_height' => '20.053',
                'org_name_english' => 'Association for Computer Education and Skill Development',
                'org_name_hindi' => 'संगणक शिक्षा एवं कौशल विकास समिती',
                'org_ribbon_bg' => '#0070A3',
                'org_ribbon_text_color' => '#ffffff',
                'org_heading_font_size' => '5.5',
                'org_hindi_font_size' => '5.15',
                'org_hindi_color' => '#0070A3',
                'org_reg_line_1' => 'An autonomous technical training institute registered under Indian trust act 1950 article 29.',
                'org_reg_line_2' => 'Incorporated under the Ministry of Corporate Affairs, Govt. of India.',
                'org_reg_color' => '#00638e',
                'org_reg_font_size' => '3.85',
                'text_watermark_enabled' => true,
                'text_watermark_text' => 'ACESD',
                'text_watermark_font_family' => 'Arial, sans-serif',
                'text_watermark_font_size' => '2.05',
                'text_watermark_font_weight' => '700',
                'text_watermark_color' => '#536c65',
                'text_watermark_opacity' => '0.09',
                'text_watermark_spacing_x' => '9.5',
                'text_watermark_spacing_y' => '2.65',
                'text_watermark_pos_x' => '17',
                'text_watermark_pos_y' => '17',
                'logo_watermark_asset' => 'builtin',
                'logo_watermark_enabled' => true,
                'logo_watermark_width' => '108',
                'logo_watermark_height' => '87.882',
                'logo_watermark_opacity' => '0.13',
                'logo_watermark_pos_x' => '51.0',
                'logo_watermark_pos_y' => '104.559',
                'logo_watermark_grayscale' => false,
                'label_reg_no' => 'Reg No. :',
                'label_enroll_no' => 'Enroll. No. :',
                'label_date' => 'Date :',
                'label_place' => 'Place :',
                'default_place' => 'Nagpur, Maharashtra',
                'date_format' => 'd F Y',
                'accreditation_heading' => 'ACCREDITATION',
                'intro_sentence' => 'The Training Institute ACESD has Examined',
                'student_name_tpl' => '{{student_name}}',
                'course_completion_line' => 'has completed training in {{course_name}} and passed with',
                'grade_line' => '{{grade}} Grade.',
                'award_wording_line_1' => 'Hereby, The Association of Computer Education and Skill',
                'award_wording_line_2' => 'Development awards this Diploma/Certificate to the ward.',
                'qr_label' => 'Verify Student Details',
                'director_designation' => 'Director of ACESD',
                'grading_footer_text' => 'A+, A indicates excellent performance. B+, B indicates good performance. C+, C indicates satisfactory performance.',
                'body_font_family' => "'Times New Roman', Georgia, serif",
                'hindi_font_family' => "'Nirmala UI', 'Mangal', 'Noto Sans Devanagari', sans-serif",
                'accreditation_font_size' => '8.2',
                'accreditation_color' => '#454545',
                'intro_font_size' => '5.1',
                'intro_color' => '#111111',
                'student_name_font_family' => "'ACESDMedievalSharp', 'MedievalSharp', Georgia, serif",
                'student_name_font_size' => '11.2',
                'student_name_font_weight' => '700',
                'student_name_color' => '#2c2c2c',
                'student_name_align' => 'middle',
                'student_name_y' => '146.5',
                'course_font_size' => '5.4',
                'course_color' => '#111111',
                'meta_font_size' => '4.1',
                'meta_color' => '#111111',
                'signature_asset' => '',
                'signature_enabled' => true,
                'signature_x' => '142',
                'signature_y' => '232',
                'signature_width' => '36',
                'signature_height' => '17',
                'signature_line_color' => '#454545',
                'border_asset' => 'builtin',
                'border_visible' => true,
                'inner_border_visible' => true,
                'inner_border_color' => '#0070A3',
                'inner_border_width' => '.48',
                'inner_border_dash' => '.05 1.05',
                'footer_divider_width' => '120',
                'footer_divider_thickness' => '1',
                'footer_divider_color' => '#454545',
                'qr_x' => '24',
                'qr_y' => '222',
                'qr_size' => '31',
                'layout_locked' => true,
            ];
        $json = json_encode($defaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $pdo->prepare("
            INSERT INTO `certificate_template_versions`
            (`version_number`, `version_label`, `status`, `base_design`, `settings_json`, `notes`, `published_at`)
            VALUES
            (1, 'Original Approved ACESD Design', 'published', 'original_certificate_html_v1', :json, 'Default approved design preserved from certificate.html', NOW())
        ")->execute([':json' => $json]);
    }
};
