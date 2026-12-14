<?php
declare(strict_types=1);

/**
 * Versioned Database Migration Runner
 * Tracks applied schema migrations in `schema_migrations`.
 */

const LATEST_SCHEMA_VERSION = 8;

function ensureSchemaMigrationsTable(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `schema_migrations` (
            `version` INT UNSIGNED NOT NULL PRIMARY KEY,
            `name` VARCHAR(150) NOT NULL,
            `applied_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function getCurrentSchemaVersion(PDO $pdo): int
{
    $stmt = $pdo->query("SELECT COALESCE(MAX(`version`), 0) AS v FROM `schema_migrations`");
    return (int)($stmt->fetchColumn() ?: 0);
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
    ];
}

function runPendingMigrations(PDO $pdo): void
{
    ensureSchemaMigrationsTable($pdo);

    $appliedStmt = $pdo->query("SELECT `version` FROM `schema_migrations`");
    $applied = [];
    foreach ($appliedStmt->fetchAll() as $row) {
        $applied[(int)$row['version']] = true;
    }

    $migrations = getAvailableMigrations();

    $insertStmt = $pdo->prepare("INSERT IGNORE INTO `schema_migrations` (`version`, `name`) VALUES (:version, :name)");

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
        $insertStmt->execute([
            ':version' => $version,
            ':name'    => $meta['name'],
        ]);
    }
}
