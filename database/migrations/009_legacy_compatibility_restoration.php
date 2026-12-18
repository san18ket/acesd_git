<?php
declare(strict_types=1);

/**
 * Migration 007 — Legacy Database & ACETECH Compatibility Restoration
 *
 * Strictly additive, idempotent, and retry-safe across:
 * - Original `abcoedtech_acesd` upgrades (preserves all 36 `students`, 14 `courses`,
 *   12 `student_courses`, 12 `certificates`, 11 `import_batches`, 8 `hero_section`, and
 *   original `schema_migrations` records intact)
 * - Existing development DB upgrades (restores any legacy columns/indexes previously dropped by old 002)
 * - Partially completed migrations and repeated executions
 */
return static function (PDO $pdo): void {
    $hasTable = static function (string $table) use ($pdo): bool {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t"
        );
        $stmt->execute([':t' => $table]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $getColumns = static function (string $table) use ($pdo): array {
        $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
        $cols = [];
        foreach ($stmt->fetchAll() as $row) {
            $cols[$row['Field']] = $row;
        }
        return $cols;
    };

    $getIndexes = static function (string $table) use ($pdo): array {
        $stmt = $pdo->query("SHOW INDEX FROM `{$table}`");
        $idx  = [];
        foreach ($stmt->fetchAll() as $row) {
            $idx[$row['Key_name']] = true;
        }
        return $idx;
    };

    $hasConstraint = static function (string $table, string $constraintName) use ($pdo): bool {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND CONSTRAINT_NAME = :c"
        );
        $stmt->execute([':t' => $table, ':c' => $constraintName]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $resolveIdType = static function (string $table) use ($pdo): string {
        $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE 'id'");
        if ($stmt && ($col = $stmt->fetch())) {
            if (stripos((string)$col['Type'], 'unsigned') !== false) {
                return 'INT UNSIGNED';
            }
        }
        return 'INT';
    };

    // -------------------------------------------------------------------------
    // 1. Ensure `import_batches` table exists
    // -------------------------------------------------------------------------
    if (!$hasTable('import_batches')) {
        $builder = require __DIR__ . '/../tables/import_batches.php';
        if (is_callable($builder)) {
            $builder($pdo);
        }
    }

    // -------------------------------------------------------------------------
    // 2. Restore / verify all 36 original `students` columns, lengths, & indexes
    // -------------------------------------------------------------------------
    $stuCols      = $getColumns('students');
    $addedStuName = !isset($stuCols['name']);
    $addedStuPfp  = !isset($stuCols['pfp']);
    $stuAdditions = [
        'name'              => "ADD COLUMN `name` VARCHAR(255) NOT NULL DEFAULT '' AFTER `student_id`",
        'pfp'               => "ADD COLUMN `pfp` VARCHAR(255) NOT NULL DEFAULT '' AFTER `name`",
        'age'               => "ADD COLUMN `age` INT DEFAULT NULL AFTER `pfp`",
        'school_name'       => "ADD COLUMN `school_name` VARCHAR(255) DEFAULT NULL AFTER `mobile`",
        'city'              => "ADD COLUMN `city` VARCHAR(100) DEFAULT NULL AFTER `email`",
        'state'             => "ADD COLUMN `state` VARCHAR(100) DEFAULT NULL AFTER `city`",
        'course_name'       => "ADD COLUMN `course_name` VARCHAR(255) DEFAULT NULL AFTER `state`",
        'course_fees'       => "ADD COLUMN `course_fees` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `course_name`",
        'balance_fees'      => "ADD COLUMN `balance_fees` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `course_fees`",
        'aadhar'            => "ADD COLUMN `aadhar` VARCHAR(50) DEFAULT NULL AFTER `balance_fees`",
        'date_of_joining'   => "ADD COLUMN `date_of_joining` DATE DEFAULT NULL AFTER `aadhar`",
        'batch'             => "ADD COLUMN `batch` VARCHAR(100) DEFAULT NULL AFTER `date_of_joining`",
        'CID'               => "ADD COLUMN `CID` VARCHAR(100) NOT NULL DEFAULT '' AFTER `batch`",
        'father_name'       => "ADD COLUMN `father_name` VARCHAR(255) DEFAULT NULL AFTER `profile_photo`",
        'mother_name'       => "ADD COLUMN `mother_name` VARCHAR(255) DEFAULT NULL AFTER `father_name`",
        'alt_mobile'        => "ADD COLUMN `alt_mobile` VARCHAR(50) DEFAULT NULL AFTER `mother_name`",
        'pincode'           => "ADD COLUMN `pincode` VARCHAR(20) DEFAULT NULL AFTER `address`",
        'source_system'     => "ADD COLUMN `source_system` VARCHAR(50) DEFAULT NULL AFTER `status`",
        'source_student_id' => "ADD COLUMN `source_student_id` VARCHAR(100) DEFAULT NULL AFTER `source_system`",
        'import_batch_id'   => "ADD COLUMN `import_batch_id` VARCHAR(100) DEFAULT NULL AFTER `source_student_id`",
        'imported_at'       => "ADD COLUMN `imported_at` DATETIME DEFAULT NULL AFTER `import_batch_id`",
    ];
    foreach ($stuAdditions as $col => $ddl) {
        if (!isset($stuCols[$col])) {
            $pdo->exec("ALTER TABLE `students` {$ddl}");
            $stuCols = $getColumns('students');
        }
    }

    // Ensure students.mobile supports at least 50 characters (original contract)
    if (isset($stuCols['mobile']) && preg_match('/varchar\((\d+)\)/i', (string)$stuCols['mobile']['Type'], $m) && (int)$m[1] < 50) {
        $pdo->exec("ALTER TABLE `students` MODIFY COLUMN `mobile` VARCHAR(50) NOT NULL DEFAULT ''");
    }

    // Populate ONLY newly restored legacy columns on dev DBs; never overwrite existing historical student values
    if ($addedStuName) {
        $pdo->exec("UPDATE `students` SET `name` = `full_name`, `updated_at` = `updated_at` WHERE (`name` = '' OR `name` IS NULL) AND `full_name` <> ''");
    }
    if ($addedStuPfp) {
        $pdo->exec("UPDATE `students` SET `pfp` = `profile_photo`, `updated_at` = `updated_at` WHERE (`pfp` = '' OR `pfp` IS NULL) AND `profile_photo` <> ''");
    }

    $stuIdx = $getIndexes('students');
    $stuIndexDDLs = [
        'uniq_source_student'          => "ADD UNIQUE KEY `uniq_source_student` (`source_system`, `source_student_id`)",
        'idx_students_name'            => "ADD INDEX `idx_students_name` (`name`)",
        'idx_students_cid'             => "ADD INDEX `idx_students_cid` (`CID`)",
        'idx_students_date_of_joining' => "ADD INDEX `idx_students_date_of_joining` (`date_of_joining`)",
        'idx_students_import_batch'    => "ADD INDEX `idx_students_import_batch` (`import_batch_id`)",
        'idx_students_reg_no'          => "ADD INDEX `idx_students_reg_no` (`registration_no`)",
        'idx_students_enroll_no'       => "ADD INDEX `idx_students_enroll_no` (`enrollment_no`)",
        'idx_students_registration_date' => "ADD INDEX `idx_students_registration_date` (`registration_date`)",
    ];
    foreach ($stuIndexDDLs as $idxName => $ddl) {
        if (!isset($stuIdx[$idxName])) {
            $pdo->exec("ALTER TABLE `students` {$ddl}");
        }
    }

    // -------------------------------------------------------------------------
    // 3. Restore / verify `courses` legacy columns, safe defaults, & triggers
    // -------------------------------------------------------------------------
    $courseCols       = $getColumns('courses');
    $addedCourseName  = !isset($courseCols['name']);
    $addedDescription = !isset($courseCols['description']);
    $addedCourseThumb = !isset($courseCols['thumb']);
    if ($addedCourseName) {
        $pdo->exec("ALTER TABLE `courses` ADD COLUMN `name` VARCHAR(255) NOT NULL DEFAULT '' AFTER `title`");
    }
    if ($addedDescription) {
        $pdo->exec("ALTER TABLE `courses` ADD COLUMN `description` TEXT NULL AFTER `short_description`");
    }
    if ($addedCourseThumb) {
        $pdo->exec("ALTER TABLE `courses` ADD COLUMN `thumb` VARCHAR(255) NOT NULL DEFAULT '' AFTER `eligibility`");
    }
    if (!isset($courseCols['students'])) {
        $pdo->exec("ALTER TABLE `courses` ADD COLUMN `students` VARCHAR(100) NOT NULL DEFAULT '' AFTER `thumbnail_path`");
    }
    $addedIsActive = !isset($courseCols['is_active']);
    if ($addedIsActive) {
        $pdo->exec("ALTER TABLE `courses` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `status`");
    }
    if (!isset($courseCols['show_fees'])) {
        $pdo->exec("ALTER TABLE `courses` ADD COLUMN `show_fees` TINYINT(1) NOT NULL DEFAULT 1 AFTER `discount_price`");
    }
    if (!isset($courseCols['roadmap'])) {
        $pdo->exec("ALTER TABLE `courses` ADD COLUMN `roadmap` JSON NULL AFTER `includes`");
    }

    // Ensure legacy INSERTs omitting new fields never fail with Error 1364 or Error 1062
    $pdo->exec("ALTER TABLE `courses` MODIFY COLUMN `course_code` VARCHAR(50) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `courses` MODIFY COLUMN `slug` VARCHAR(220) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `courses` MODIFY COLUMN `title` VARCHAR(255) NOT NULL DEFAULT ''");
    $pdo->exec("ALTER TABLE `courses` MODIFY COLUMN `short_description` VARCHAR(500) NOT NULL DEFAULT ''");
    $pdo->exec("ALTER TABLE `courses` MODIFY COLUMN `duration` VARCHAR(100) NOT NULL DEFAULT ''");

    // Synchronize ONLY newly restored columns on dev DB upgrades or blank new columns; never overwrite historical original columns/timestamps
    if ($addedCourseName) {
        $pdo->exec("UPDATE `courses` SET `name` = `title`, `updated_at` = `updated_at` WHERE (`name` = '' OR `name` IS NULL) AND `title` <> ''");
    }
    $pdo->exec("UPDATE `courses` SET `title` = `name`, `updated_at` = `updated_at` WHERE (`title` = '' OR `title` IS NULL) AND `name` <> ''");
    if ($addedDescription) {
        $pdo->exec("UPDATE `courses` SET `description` = COALESCE(NULLIF(`full_syllabus`, ''), `short_description`), `updated_at` = `updated_at` WHERE (`description` IS NULL OR `description` = '') AND (COALESCE(`full_syllabus`, '') <> '' OR `short_description` <> '')");
    }
    if ($addedCourseThumb) {
        $pdo->exec("UPDATE `courses` SET `thumb` = COALESCE(`thumbnail_path`, ''), `updated_at` = `updated_at` WHERE (`thumb` = '' OR `thumb` IS NULL) AND COALESCE(`thumbnail_path`, '') <> ''");
    }
    $pdo->exec("UPDATE `courses` SET `thumbnail_path` = `thumb`, `updated_at` = `updated_at` WHERE (`thumbnail_path` IS NULL OR `thumbnail_path` = '') AND `thumb` <> ''");
    if ($addedIsActive) {
        $pdo->exec("UPDATE `courses` SET `is_active` = `status`, `updated_at` = `updated_at` WHERE `is_active` <> `status`");
    }

    $courseIdx = $getIndexes('courses');
    if (!isset($courseIdx['idx_courses_is_active'])) {
        $pdo->exec("ALTER TABLE `courses` ADD INDEX `idx_courses_is_active` (`is_active`)");
    }
    if (!isset($courseIdx['idx_courses_name'])) {
        $pdo->exec("ALTER TABLE `courses` ADD INDEX `idx_courses_name` (`name`)");
    }

    if (!ensureCoursesCompatibilityTriggers($pdo)) {
        throw new RuntimeException('Migration 007 failed: courses compatibility triggers could not be verified.');
    }

    // -------------------------------------------------------------------------
    // 4. Restore / verify `student_courses` legacy columns & indexes
    // -------------------------------------------------------------------------
    $scCols = $getColumns('student_courses');
    if (!isset($scCols['batch_code'])) {
        $pdo->exec("ALTER TABLE `student_courses` ADD COLUMN `batch_code` VARCHAR(100) DEFAULT NULL AFTER `enrollment_no`");
    }
    if (!isset($scCols['roll_no'])) {
        $pdo->exec("ALTER TABLE `student_courses` ADD COLUMN `roll_no` VARCHAR(100) DEFAULT NULL AFTER `batch_code`");
    }
    if (!isset($scCols['enrolled_at'])) {
        $pdo->exec("ALTER TABLE `student_courses` ADD COLUMN `enrolled_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP AFTER `roll_no`");
        if (isset($scCols['updated_at'])) {
            $pdo->exec("UPDATE `student_courses` SET `enrolled_at` = `created_at`, `updated_at` = `updated_at` WHERE `created_at` IS NOT NULL");
        } else {
            $pdo->exec("UPDATE `student_courses` SET `enrolled_at` = `created_at` WHERE `created_at` IS NOT NULL");
        }
    }
    if (!isset($scCols['completed_at'])) {
        $pdo->exec("ALTER TABLE `student_courses` ADD COLUMN `completed_at` DATE DEFAULT NULL AFTER `enrolled_at`");
    }

    $scIdx = $getIndexes('student_courses');
    if (!isset($scIdx['idx_student_courses_student_id'])) {
        $pdo->exec("ALTER TABLE `student_courses` ADD INDEX `idx_student_courses_student_id` (`student_id`)");
    }
    if (!isset($scIdx['idx_sc_batch_code'])) {
        $pdo->exec("ALTER TABLE `student_courses` ADD INDEX `idx_sc_batch_code` (`batch_code`)");
    }

    // -------------------------------------------------------------------------
    // 5. Restore / verify `certificates.course_id` & `fk_cert_course`
    // -------------------------------------------------------------------------
    $coursesIdType = $resolveIdType('courses');
    $certCols      = $getColumns('certificates');
    if (!isset($certCols['course_id'])) {
        $pdo->exec("ALTER TABLE `certificates` ADD COLUMN `course_id` {$coursesIdType} DEFAULT NULL AFTER `student_id`");
        // Backfill course_id ONLY for unambiguous single-course certificates
        $pdo->exec("
            UPDATE `certificates` c
            INNER JOIN (
                SELECT `certificate_id`, MIN(`course_id`) AS sole_course_id
                FROM `certificate_courses`
                GROUP BY `certificate_id`
                HAVING COUNT(*) = 1
            ) cc_single ON cc_single.`certificate_id` = c.`id`
            SET c.`course_id` = cc_single.`sole_course_id`,
                c.`updated_at` = c.`updated_at`
            WHERE c.`course_id` IS NULL
        ");
    }

    $certIdx = $getIndexes('certificates');
    if (!isset($certIdx['idx_certificates_course_id'])) {
        $pdo->exec("ALTER TABLE `certificates` ADD INDEX `idx_certificates_course_id` (`course_id`)");
    }
    if (!isset($certIdx['idx_cert_student_course'])) {
        $pdo->exec("ALTER TABLE `certificates` ADD INDEX `idx_cert_student_course` (`student_id`, `course_id`)");
    }
    if (!$hasConstraint('certificates', 'fk_cert_course')) {
        $pdo->exec("ALTER TABLE `certificates` ADD CONSTRAINT `fk_cert_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE SET NULL");
    }

    // -------------------------------------------------------------------------
    // 6. Restore / verify `hero_section.btn_text` & `hero_section.btn_link`
    // -------------------------------------------------------------------------
    $heroCols = $getColumns('hero_section');
    if (!isset($heroCols['btn_text'])) {
        $pdo->exec("ALTER TABLE `hero_section` ADD COLUMN `btn_text` VARCHAR(100) NOT NULL DEFAULT '' AFTER `description`");
    }
    if (!isset($heroCols['btn_link'])) {
        $pdo->exec("ALTER TABLE `hero_section` ADD COLUMN `btn_link` VARCHAR(255) NOT NULL DEFAULT '' AFTER `btn_text`");
    }

    // -------------------------------------------------------------------------
    // 7. Postcondition verification (fail closed if any required legacy field missing)
    // -------------------------------------------------------------------------
    $requiredChecks = [
        'students'        => ['id', 'student_id', 'name', 'pfp', 'age', 'mobile', 'school_name', 'email', 'city', 'state', 'course_name', 'course_fees', 'balance_fees', 'aadhar', 'date_of_joining', 'batch', 'CID', 'registration_no', 'enrollment_no', 'full_name', 'profile_photo', 'father_name', 'mother_name', 'alt_mobile', 'date_of_birth', 'gender', 'address', 'pincode', 'registration_date', 'status', 'source_system', 'source_student_id', 'import_batch_id', 'imported_at', 'created_at', 'updated_at'],
        'courses'         => ['id', 'name', 'description', 'thumb', 'students', 'is_active', 'course_code', 'title', 'slug', 'short_description', 'status'],
        'student_courses' => $hasTable('orders')
            ? ['id', 'student_id', 'course_id', 'registration_no', 'enrollment_no', 'batch_code', 'roll_no', 'enrolled_at', 'completed_at', 'status', 'certification_status', 'enrollment_source', 'order_id', 'created_at', 'updated_at']
            : ['id', 'student_id', 'course_id', 'registration_no', 'enrollment_no', 'batch_code', 'roll_no', 'enrolled_at', 'completed_at', 'status', 'certification_status', 'enrollment_source', 'created_at', 'updated_at'],
        'certificates'    => ['id', 'certificate_id', 'student_id', 'course_id', 'registration_no', 'enrollment_no', 'issue_date', 'status', 'grade', 'issued_by'],
        'hero_section'    => ['id', 'heading', 'subheading', 'description', 'btn_text', 'btn_link', 'image', 'updated_at'],
        'import_batches'  => ['id', 'batch_id', 'source_system', 'status', 'total_records', 'imported_records', 'failed_records', 'log_summary', 'created_by', 'created_at', 'updated_at'],
    ];

    foreach ($requiredChecks as $table => $expectedCols) {
        if (!$hasTable($table)) {
            throw new RuntimeException("Migration 009 postcondition failed: missing table `{$table}`.");
        }
        $actualCols = $getColumns($table);
        foreach ($expectedCols as $col) {
            if (!isset($actualCols[$col])) {
                throw new RuntimeException("Migration 009 postcondition failed: missing column `{$table}`.`{$col}`.");
            }
        }
    }
};
