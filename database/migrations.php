<?php
declare(strict_types=1);

/**
 * Versioned Database Migration Runner
 * Compatible with both legacy (`id`, `migration_name`, `applied_at`, `details`)
 * and versioned (`version`, `name`, `applied_at`) `schema_migrations` schemas.
 */

const LATEST_SCHEMA_VERSION = 23;

function getSchemaMigrationsColumns(PDO $pdo): array
{
    $stmt = $pdo->query("SHOW COLUMNS FROM `schema_migrations`");
    if (!$stmt) {
        return [];
    }
    $cols = [];
    foreach ($stmt->fetchAll() as $row) {
        $cols[$row['Field']] = $row;
    }
    return $cols;
}

function ensureSchemaMigrationsTable(PDO $pdo): void
{
    $tblStmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations'");
    $tblStmt->execute();
    $exists = (int)$tblStmt->fetchColumn() > 0;

    if (!$exists) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `schema_migrations` (
                `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `version` INT UNSIGNED NULL DEFAULT NULL,
                `name` VARCHAR(150) NULL DEFAULT NULL,
                `migration_name` VARCHAR(255) NULL DEFAULT NULL,
                `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `details` TEXT NULL,
                UNIQUE KEY `migration_name` (`migration_name`),
                UNIQUE KEY `uq_schema_migrations_version` (`version`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        return;
    }

    $cols = getSchemaMigrationsColumns($pdo);
    $idxStmt = $pdo->query("SHOW INDEX FROM `schema_migrations`");
    $indexes = [];
    if ($idxStmt) {
        foreach ($idxStmt->fetchAll() as $row) {
            $indexes[$row['Key_name']] = true;
        }
    }

    // Upgrade legacy original `schema_migrations` (`id`, `migration_name`, `applied_at`, `details`)
    // non-destructively while preserving all original rows, IDs, and details.
    if (!isset($cols['version'])) {
        $after = isset($cols['id']) ? ' AFTER `id`' : '';
        $pdo->exec("ALTER TABLE `schema_migrations` ADD COLUMN `version` INT UNSIGNED NULL DEFAULT NULL{$after}");
        $cols = getSchemaMigrationsColumns($pdo);
    }
    if (!isset($cols['name'])) {
        $after = isset($cols['version']) ? ' AFTER `version`' : '';
        $pdo->exec("ALTER TABLE `schema_migrations` ADD COLUMN `name` VARCHAR(150) NULL DEFAULT NULL{$after}");
        $cols = getSchemaMigrationsColumns($pdo);
    }
    if (!isset($indexes['uq_schema_migrations_version']) && (!isset($cols['version']['Key']) || $cols['version']['Key'] !== 'PRI')) {
        $pdo->exec("ALTER TABLE `schema_migrations` ADD UNIQUE KEY `uq_schema_migrations_version` (`version`)");
    }
}

function getCurrentSchemaVersion(PDO $pdo): int
{
    $cols = getSchemaMigrationsColumns($pdo);
    if (!isset($cols['version'])) {
        return 0;
    }
    $stmt = $pdo->query("SELECT COALESCE(MAX(`version`), 0) AS v FROM `schema_migrations`");
    return (int)($stmt->fetchColumn() ?: 0);
}

function recordSchemaMigration(PDO $pdo, int $version, string $name, ?string $details = null): void
{
    $cols = getSchemaMigrationsColumns($pdo);
    if (isset($cols['migration_name']) && isset($cols['details'])) {
        $stmt = $pdo->prepare("
            INSERT IGNORE INTO `schema_migrations` (`version`, `name`, `migration_name`, `details`)
            VALUES (:version, :name, :migration_name, :details)
        ");
        $stmt->execute([
            ':version'        => $version,
            ':name'           => $name,
            ':migration_name' => $name,
            ':details'        => $details,
        ]);
        return;
    }

    $stmt = $pdo->prepare("INSERT IGNORE INTO `schema_migrations` (`version`, `name`) VALUES (:version, :name)");
    $stmt->execute([
        ':version' => $version,
        ':name'    => $name,
    ]);
}

/**
 * Inspect `courses` triggers from information_schema for the active database.
 */
function inspectCoursesCompatibilityTriggers(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT `TRIGGER_NAME`, `EVENT_MANIPULATION`, `ACTION_TIMING`, `ACTION_STATEMENT`
        FROM `information_schema`.`TRIGGERS`
        WHERE `TRIGGER_SCHEMA` = DATABASE()
          AND `EVENT_OBJECT_TABLE` = 'courses'
          AND `TRIGGER_NAME` IN ('trg_courses_bi_compat', 'trg_courses_bu_compat')
    ");
    $out = [];
    if ($stmt) {
        foreach ($stmt->fetchAll() as $row) {
            $out[(string)$row['TRIGGER_NAME']] = $row;
        }
    }
    return $out;
}

/**
 * Verify both compatibility triggers exist with valid BEFORE INSERT / BEFORE UPDATE logic.
 */
function hasValidCoursesCompatibilityTriggers(PDO $pdo): array
{
    $found = inspectCoursesCompatibilityTriggers($pdo);

    $bi = $found['trg_courses_bi_compat'] ?? null;
    $bu = $found['trg_courses_bu_compat'] ?? null;

    $biStmt = strtoupper((string)($bi['ACTION_STATEMENT'] ?? ''));
    $buStmt = strtoupper((string)($bu['ACTION_STATEMENT'] ?? ''));

    $biValid = is_array($bi)
        && strtoupper((string)$bi['ACTION_TIMING']) === 'BEFORE'
        && strtoupper((string)$bi['EVENT_MANIPULATION']) === 'INSERT'
        && str_contains($biStmt, 'COURSE_CODE')
        && str_contains($biStmt, 'SLUG')
        && str_contains($biStmt, 'SHORT_DESCRIPTION')
        && str_contains($biStmt, 'THUMBNAIL_PATH')
        && str_contains($biStmt, 'IS_ACTIVE');

    $buValid = is_array($bu)
        && strtoupper((string)$bu['ACTION_TIMING']) === 'BEFORE'
        && strtoupper((string)$bu['EVENT_MANIPULATION']) === 'UPDATE'
        && str_contains($buStmt, 'COURSE_CODE')
        && str_contains($buStmt, 'SLUG')
        && str_contains($buStmt, 'THUMBNAIL_PATH')
        && str_contains($buStmt, 'IS_ACTIVE')
        && str_contains($buStmt, '<=>');

    $missing = [];
    $invalid = [];
    if (!$bi) {
        $missing[] = 'trg_courses_bi_compat';
    } elseif (!$biValid) {
        $invalid[] = 'trg_courses_bi_compat';
    }
    if (!$bu) {
        $missing[] = 'trg_courses_bu_compat';
    } elseif (!$buValid) {
        $invalid[] = 'trg_courses_bu_compat';
    }

    return [
        'ok'        => $biValid && $buValid,
        'bi_exists' => $bi !== null,
        'bu_exists' => $bu !== null,
        'bi_valid'  => $biValid,
        'bu_valid'  => $buValid,
        'missing'   => $missing,
        'invalid'   => $invalid,
        'triggers'  => $found,
    ];
}

/**
 * Install database-level triggers on `courses` so external direct MySQL writes
 * (e.g. legacy ACETECH course INSERT/UPDATE without PHP) stay compatible with
 * required new fields (`course_code`, `slug`, `title`, `short_description`, `status`).
 * Never drops already-valid triggers unnecessarily and fails loudly if required
 * compatibility triggers cannot be created or verified.
 */
function ensureCoursesCompatibilityTriggers(PDO $pdo): bool
{
    $state = hasValidCoursesCompatibilityTriggers($pdo);
    if ($state['ok']) {
        return true;
    }

    try {
        if (!$state['bi_valid']) {
            if ($state['bi_exists']) {
                $pdo->exec("DROP TRIGGER IF EXISTS `trg_courses_bi_compat`");
            }
            $pdo->exec("
                CREATE TRIGGER `trg_courses_bi_compat` BEFORE INSERT ON `courses`
                FOR EACH ROW
                BEGIN
                    IF TRIM(COALESCE(NEW.`title`, '')) = '' AND TRIM(COALESCE(NEW.`name`, '')) <> '' THEN
                        SET NEW.`title` = LEFT(TRIM(NEW.`name`), 255);
                    ELSEIF TRIM(COALESCE(NEW.`name`, '')) = '' AND TRIM(COALESCE(NEW.`title`, '')) <> '' THEN
                        SET NEW.`name` = LEFT(TRIM(NEW.`title`), 255);
                    END IF;

                    IF NEW.`course_code` IS NULL OR TRIM(NEW.`course_code`) = '' THEN
                        SET NEW.`course_code` = CONCAT('AC-', UPPER(LEFT(REPLACE(UUID(), '-', ''), 12)));
                    END IF;

                    IF NEW.`slug` IS NULL OR TRIM(NEW.`slug`) = '' THEN
                        SET NEW.`slug` = CONCAT('course-', LOWER(LEFT(REPLACE(UUID(), '-', ''), 12)));
                    END IF;

                    IF TRIM(COALESCE(NEW.`short_description`, '')) = '' THEN
                        IF NEW.`description` IS NOT NULL AND TRIM(NEW.`description`) <> '' THEN
                            SET NEW.`short_description` = LEFT(TRIM(NEW.`description`), 500);
                        ELSEIF TRIM(COALESCE(NEW.`title`, '')) <> '' THEN
                            SET NEW.`short_description` = LEFT(TRIM(NEW.`title`), 500);
                        END IF;
                    END IF;

                    IF (NEW.`full_syllabus` IS NULL OR TRIM(NEW.`full_syllabus`) = '') AND NEW.`description` IS NOT NULL AND TRIM(NEW.`description`) <> '' THEN
                        SET NEW.`full_syllabus` = NEW.`description`;
                    END IF;

                    IF (NEW.`thumbnail_path` IS NULL OR TRIM(NEW.`thumbnail_path`) = '') AND TRIM(COALESCE(NEW.`thumb`, '')) <> '' THEN
                        SET NEW.`thumbnail_path` = NEW.`thumb`;
                    ELSEIF TRIM(COALESCE(NEW.`thumb`, '')) = '' AND NEW.`thumbnail_path` IS NOT NULL AND TRIM(NEW.`thumbnail_path`) <> '' THEN
                        SET NEW.`thumb` = NEW.`thumbnail_path`;
                    END IF;

                    IF NEW.`is_active` = 0 AND NEW.`status` = 1 THEN
                        SET NEW.`status` = 0;
                    END IF;
                END
            ");
        }

        if (!$state['bu_valid']) {
            if ($state['bu_exists']) {
                $pdo->exec("DROP TRIGGER IF EXISTS `trg_courses_bu_compat`");
            }
            $pdo->exec("
                CREATE TRIGGER `trg_courses_bu_compat` BEFORE UPDATE ON `courses`
                FOR EACH ROW
                BEGIN
                    IF NOT (NEW.`name` <=> OLD.`name`) AND (NEW.`title` <=> OLD.`title`) THEN
                        SET NEW.`title` = LEFT(TRIM(NEW.`name`), 255);
                    ELSEIF NOT (NEW.`title` <=> OLD.`title`) AND (NEW.`name` <=> OLD.`name`) THEN
                        SET NEW.`name` = LEFT(TRIM(NEW.`title`), 255);
                    END IF;

                    IF NEW.`course_code` IS NULL OR TRIM(NEW.`course_code`) = '' THEN
                        SET NEW.`course_code` = COALESCE(NULLIF(TRIM(OLD.`course_code`), ''), CONCAT('AC-', UPPER(LEFT(REPLACE(UUID(), '-', ''), 12))));
                    END IF;

                    IF NEW.`slug` IS NULL OR TRIM(NEW.`slug`) = '' THEN
                        SET NEW.`slug` = COALESCE(NULLIF(TRIM(OLD.`slug`), ''), CONCAT('course-', LOWER(LEFT(REPLACE(UUID(), '-', ''), 12))));
                    END IF;

                    IF NOT (NEW.`is_active` <=> OLD.`is_active`) AND (NEW.`status` <=> OLD.`status`) THEN
                        SET NEW.`status` = IF(NEW.`is_active` = 1, 1, 0);
                    ELSEIF NOT (NEW.`status` <=> OLD.`status`) AND (NEW.`is_active` <=> OLD.`is_active`) THEN
                        SET NEW.`is_active` = IF(NEW.`status` = 1, 1, 0);
                    END IF;

                    IF NOT (NEW.`thumb` <=> OLD.`thumb`) AND (NEW.`thumbnail_path` <=> OLD.`thumbnail_path`) THEN
                        SET NEW.`thumbnail_path` = NULLIF(NEW.`thumb`, '');
                    ELSEIF NOT (NEW.`thumbnail_path` <=> OLD.`thumbnail_path`) AND (NEW.`thumb` <=> OLD.`thumb`) THEN
                        SET NEW.`thumb` = COALESCE(NEW.`thumbnail_path`, '');
                    END IF;

                    IF NOT (NEW.`description` <=> OLD.`description`) AND (NEW.`short_description` <=> OLD.`short_description`) AND NEW.`description` IS NOT NULL AND TRIM(NEW.`description`) <> '' THEN
                        SET NEW.`short_description` = LEFT(TRIM(NEW.`description`), 500);
                    END IF;

                    IF NOT (NEW.`description` <=> OLD.`description`) AND (NEW.`full_syllabus` <=> OLD.`full_syllabus`) THEN
                        SET NEW.`full_syllabus` = NEW.`description`;
                    END IF;
                END
            ");
        }
    } catch (Throwable $e) {
        if (function_exists('logAppError')) {
            logAppError('Courses compatibility trigger installation failed (check MySQL TRIGGER privilege): ' . $e->getMessage(), 'error');
        }
        throw new RuntimeException(
            'Compatibility triggers on `courses` could not be installed. Grant MySQL TRIGGER privilege to the migration database user and re-run database/migrate.php.',
            0,
            $e
        );
    }

    $after = hasValidCoursesCompatibilityTriggers($pdo);
    if (!$after['ok']) {
        $msg = 'Compatibility trigger postcondition verification failed. Missing: [' . implode(', ', $after['missing']) . '], Invalid: [' . implode(', ', $after['invalid']) . '].';
        if (function_exists('logAppError')) {
            logAppError($msg, 'error');
        }
        throw new RuntimeException($msg);
    }

    return true;
}

/**
 * Inspect versioned records in `schema_migrations` for gaps or duplicates.
 */
function inspectMigrationHistoryIntegrity(PDO $pdo): array
{
    $cols = getSchemaMigrationsColumns($pdo);
    $expected = range(1, LATEST_SCHEMA_VERSION);
    if (!isset($cols['version'])) {
        return [
            'missing_versions'   => $expected,
            'duplicate_versions' => [],
            'applied_versions'   => [],
        ];
    }

    $rows = $pdo->query("SELECT `version`, COUNT(*) AS cnt FROM `schema_migrations` WHERE `version` IS NOT NULL GROUP BY `version`")->fetchAll();
    $appliedMap = [];
    $duplicates = [];
    foreach ($rows as $row) {
        $ver = (int)$row['version'];
        $appliedMap[$ver] = true;
        if ((int)$row['cnt'] > 1) {
            $duplicates[] = $ver;
        }
    }

    $missing = [];
    foreach ($expected as $v) {
        if (!isset($appliedMap[$v])) {
            $missing[] = $v;
        }
    }

    return [
        'missing_versions'   => $missing,
        'duplicate_versions' => $duplicates,
        'applied_versions'   => array_keys($appliedMap),
    ];
}

/**
 * Comprehensive schema, constraint, trigger, and migration history readiness verification.
 */
function verifyDatabaseCompatibility(PDO $pdo, bool $checkMigrationRecords = true): array
{
    $errors = [];

    $tablesStmt = $pdo->query("SELECT `TABLE_NAME` FROM `information_schema`.`TABLES` WHERE `TABLE_SCHEMA` = DATABASE()");
    $existingTables = [];
    if ($tablesStmt) {
        foreach ($tablesStmt->fetchAll() as $row) {
            $existingTables[(string)$row['TABLE_NAME']] = true;
        }
    }

    if (function_exists('requiredDatabaseTables')) {
        foreach (array_keys(requiredDatabaseTables()) as $reqTable) {
            if (!isset($existingTables[$reqTable])) {
                $errors[] = "Missing required table `{$reqTable}`.";
            }
        }
    }

    $migCheck = ['missing_versions' => [], 'duplicate_versions' => [], 'applied_versions' => []];
    if ($checkMigrationRecords && isset($existingTables['schema_migrations'])) {
        $migCheck = inspectMigrationHistoryIntegrity($pdo);
        if (!empty($migCheck['missing_versions'])) {
            $errors[] = 'Missing schema_migrations versions: ' . implode(', ', $migCheck['missing_versions']) . '.';
        }
        if (!empty($migCheck['duplicate_versions'])) {
            $errors[] = 'Duplicate schema_migrations versions: ' . implode(', ', $migCheck['duplicate_versions']) . '.';
        }
    }

    $requiredCols = [
        'students'        => ['id', 'student_id', 'name', 'pfp', 'age', 'mobile', 'school_name', 'email', 'city', 'state', 'course_name', 'course_fees', 'balance_fees', 'aadhar', 'date_of_joining', 'batch', 'CID', 'registration_no', 'enrollment_no', 'full_name', 'profile_photo', 'father_name', 'mother_name', 'alt_mobile', 'date_of_birth', 'gender', 'address', 'pincode', 'registration_date', 'status', 'source_system', 'source_student_id', 'import_batch_id', 'imported_at', 'created_at', 'updated_at'],
        'courses'         => ['id', 'name', 'description', 'thumb', 'students', 'start_date', 'duration', 'original_price', 'discount_price', 'show_fees', 'certification_fee', 'includes', 'roadmap', 'syllabus', 'is_active', 'course_code', 'title', 'slug', 'short_description', 'full_syllabus', 'eligibility', 'thumbnail_path', 'display_order', 'status', 'category_id', 'created_at', 'updated_at'],
        'centres'         => ['id', 'centre_type', 'ownership_type', 'centre_code', 'centre_name', 'auth_status', 'authorization_ref', 'owner_photo', 'status'],
        'student_courses' => ['id', 'student_id', 'course_id', 'centre_id', 'registration_no', 'enrollment_no', 'batch_code', 'roll_no', 'enrolled_at', 'completed_at', 'status', 'certification_status', 'enrollment_source', 'registration_source', 'certification_charge', 'created_at', 'updated_at'],
        'student_inquiries' => ['id', 'application_no', 'centre_id', 'registration_source', 'full_name', 'email', 'mobile', 'status'],
        'certificate_requests' => ['id', 'request_no', 'centre_id', 'student_course_id', 'certification_fee', 'fee_waived', 'waived_amount', 'fee_waived_by', 'fee_waived_at', 'status', 'payment_status', 'student_verified', 'numbers_generated', 'generated_registration_no', 'generated_enrollment_no'],
        'institute_payments' => ['id', 'payment_no', 'centre_id', 'amount', 'payment_method', 'status', 'receipt_no'],
        'certificates'    => ['id', 'certificate_id', 'verification_token', 'student_id', 'course_id', 'registration_no', 'enrollment_no', 'issue_date', 'status', 'delivery_status', 'delivered_at', 'delivered_by', 'grade', 'issued_by', 'template_version_id', 'preview_reviewed', 'shared_with_institute', 'created_at', 'updated_at'],
        'certificate_template_versions' => ['id', 'version_number', 'status', 'settings_json'],
        'certificate_template_assets'   => ['id', 'asset_uuid', 'asset_type', 'storage_filename'],
        'certificate_sharing_logs'      => ['id', 'certificate_id', 'action'],
        'app_settings'    => ['setting_key', 'setting_value'],
        'certificate_courses' => ['id', 'certificate_id', 'course_id', 'created_at'],
        'import_batches'  => ['id', 'batch_id', 'source_system', 'status', 'total_records', 'imported_records', 'failed_records', 'log_summary', 'created_by', 'created_at', 'updated_at'],
        'hero_section'    => ['id', 'heading', 'subheading', 'description', 'btn_text', 'btn_link', 'image', 'updated_at'],
        'schema_migrations' => ['version', 'name', 'applied_at'],
    ];

    foreach ($requiredCols as $tbl => $cols) {
        if (!isset($existingTables[$tbl])) {
            continue;
        }
        $colStmt = $pdo->query("SHOW COLUMNS FROM `{$tbl}`");
        $actual = [];
        foreach ($colStmt->fetchAll() as $cRow) {
            $actual[(string)$cRow['Field']] = $cRow;
        }
        foreach ($cols as $col) {
            if (!isset($actual[$col])) {
                $errors[] = "Missing required column `{$tbl}`.`{$col}`.";
            }
        }
        if ($tbl === 'students' && isset($actual['mobile'])) {
            if (preg_match('/varchar\((\d+)\)/i', (string)$actual['mobile']['Type'], $m) && (int)$m[1] < 50) {
                $errors[] = 'Column `students`.`mobile` length must be at least 50 characters.';
            }
        }
        if ($tbl === 'courses') {
            foreach (['course_code', 'slug'] as $nullableKey) {
                if (isset($actual[$nullableKey]) && strtoupper((string)$actual[$nullableKey]['Null']) !== 'YES') {
                    $errors[] = "Column `courses`.`{$nullableKey}` must allow NULL for legacy course writes.";
                }
            }
        }
    }

    $requiredIndexes = [
        'students'        => [['uniq_source_student'], ['uniq_students_student_id', 'uniq_student_id', 'student_id']],
        'courses'         => [['uq_courses_course_code', 'course_code'], ['uq_courses_slug', 'slug']],
        'student_courses' => [['idx_student_courses_student_id']],
        'certificates'    => [['idx_certificates_course_id'], ['uq_certificates_verification_token']],
    ];
    foreach ($requiredIndexes as $tbl => $groups) {
        if (!isset($existingTables[$tbl])) {
            continue;
        }
        $idxStmt = $pdo->query("SHOW INDEX FROM `{$tbl}`");
        $actualIdx = [];
        foreach ($idxStmt->fetchAll() as $iRow) {
            $actualIdx[(string)$iRow['Key_name']] = true;
        }
        foreach ($groups as $alternatives) {
            $matched = false;
            foreach ($alternatives as $cand) {
                if (isset($actualIdx[$cand])) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                $errors[] = "Missing required index (" . implode(' or ', $alternatives) . ") on `{$tbl}`.";
            }
        }
    }

    if (isset($existingTables['certificates'])) {
        $fkStmt = $pdo->query("
            SELECT COUNT(*) FROM `information_schema`.`TABLE_CONSTRAINTS`
            WHERE `TABLE_SCHEMA` = DATABASE()
              AND `TABLE_NAME` = 'certificates'
              AND `CONSTRAINT_NAME` = 'fk_cert_course'
              AND `CONSTRAINT_TYPE` = 'FOREIGN KEY'
        ");
        if ((int)$fkStmt->fetchColumn() === 0) {
            $errors[] = 'Missing required foreign key `fk_cert_course` on `certificates`.';
        }
    }

    $triggerCheck = ['ok' => false, 'missing' => ['trg_courses_bi_compat', 'trg_courses_bu_compat'], 'invalid' => []];
    if (isset($existingTables['courses'])) {
        $triggerCheck = hasValidCoursesCompatibilityTriggers($pdo);
        if (!$triggerCheck['ok']) {
            $errors[] = 'Missing or invalid course compatibility triggers: '
                . implode(', ', array_merge($triggerCheck['missing'], $triggerCheck['invalid'])) . '.';
        }
    }

    return [
        'ok'                 => empty($errors),
        'errors'             => $errors,
        'missing_versions'   => $migCheck['missing_versions'],
        'duplicate_versions' => $migCheck['duplicate_versions'],
        'triggers'           => $triggerCheck,
    ];
}

function getAvailableMigrations(): array
{
    return [
        1 => [
            'name' => '001_migrate_legacy_courses_and_schema',
            'file' => __DIR__ . '/migrations/001_migrate_legacy_courses_and_schema.php',
        ],
        2 => [
            'name' => '002_optimize_schema_and_indexes',
            'file' => __DIR__ . '/migrations/002_optimize_schema_and_indexes.php',
        ],
        3 => [
            'name' => '003_remove_status_column_comments',
            'file' => __DIR__ . '/migrations/003_remove_status_column_comments.php',
        ],
        4 => [
            'name' => '004_lms_core_schema',
            'file' => __DIR__ . '/migrations/004_lms_core_schema.php',
        ],
        5 => [
            'name' => '005_lms_security_and_concurrency_hardening',
            'file' => __DIR__ . '/migrations/005_lms_security_and_concurrency_hardening.php',
        ],
        6 => [
            'name' => '006_production_readiness_schema',
            'file' => __DIR__ . '/migrations/006_production_readiness_schema.php',
        ],
        7 => [
            'name' => '007_course_roadmap_column',
            'file' => __DIR__ . '/migrations/007_course_roadmap_column.php',
        ],
        8 => [
            'name' => '008_course_show_fees_column',
            'file' => __DIR__ . '/migrations/008_course_show_fees_column.php',
        ],
        9 => [
            'name' => '009_legacy_compatibility_restoration',
            'file' => __DIR__ . '/migrations/009_legacy_compatibility_restoration.php',
        ],
        10 => [
            'name' => '010_authorized_training_partners',
            'file' => __DIR__ . '/migrations/010_authorized_training_partners.php',
        ],
        11 => [
            'name' => '011_certificate_fee_waiver_audit',
            'file' => __DIR__ . '/migrations/011_certificate_fee_waiver_audit.php',
        ],
        12 => [
            'name' => '012_certification_simplification',
            'file' => __DIR__ . '/migrations/012_certification_simplification.php',
        ],
        13 => [
            'name' => '013_remove_unused_lms_schema',
            'file' => __DIR__ . '/migrations/013_remove_unused_lms_schema.php',
        ],
        14 => [
            'name' => '014_finalize_lms_schema_cleanup',
            'file' => __DIR__ . '/migrations/014_finalize_lms_schema_cleanup.php',
        ],
        15 => [
            'name' => '015_certificate_management_system',
            'file' => __DIR__ . '/migrations/015_certificate_management_system.php',
        ],
        16 => [
            'name' => '016_approved_certificate_design_v2',
            'file' => __DIR__ . '/migrations/016_approved_certificate_design_v2.php',
        ],
        17 => [
            'name' => '017_migrate_existing_certificate_snapshots_v2',
            'file' => __DIR__ . '/migrations/017_migrate_existing_certificate_snapshots_v2.php',
        ],
        18 => [
            'name' => '018_student_name_font_cormorant_garamond',
            'file' => __DIR__ . '/migrations/018_student_name_font_cormorant_garamond.php',
        ],
        19 => [
            'name' => '019_numbering_settings_defaults',
            'file' => __DIR__ . '/migrations/019_numbering_settings_defaults.php',
        ],
        20 => [
            'name' => '020_account_management_and_delete_permissions',
            'file' => __DIR__ . '/migrations/020_account_management_and_delete_permissions.php',
        ],
        21 => [
            'name' => '021_expand_delete_permissions_defaults',
            'file' => __DIR__ . '/migrations/021_expand_delete_permissions_defaults.php',
        ],
        22 => [
            'name' => '022_certificate_verification_tokens',
            'file' => __DIR__ . '/migrations/022_certificate_verification_tokens.php',
        ],
        23 => [
            'name' => '023_student_shared_contact_and_face_verification_defaults',
            'file' => __DIR__ . '/migrations/023_student_shared_contact_and_face_verification_defaults.php',
        ],
    ];
}

function runPendingMigrations(PDO $pdo): void
{
    ensureSchemaMigrationsTable($pdo);

    $appliedStmt = $pdo->query("SELECT `version` FROM `schema_migrations` WHERE `version` IS NOT NULL");
    $applied = [];
    foreach ($appliedStmt->fetchAll() as $row) {
        $applied[(int)$row['version']] = true;
    }

    $migrations = getAvailableMigrations();

    foreach ($migrations as $version => $meta) {
        if (isset($applied[$version])) {
            continue;
        }
        if (!is_file($meta['file'])) {
            throw new RuntimeException('Migration file missing: ' . $meta['name']);
        }
        $fn = require $meta['file'];
        if (!is_callable($fn)) {
            throw new RuntimeException('Invalid migration callable: ' . $meta['name']);
        }
        $fn($pdo);
        recordSchemaMigration(
            $pdo,
            (int)$version,
            (string)$meta['name'],
            json_encode(['status' => 'applied', 'version' => (int)$version, 'timestamp' => date('Y-m-d H:i:s')], JSON_UNESCAPED_SLASHES) ?: null
        );
    }
}
