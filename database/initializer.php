<?php
declare(strict_types=1);

require_once __DIR__ . '/migrations.php';

/**
 * Required application tables in foreign-key dependency order.
 */
function requiredDatabaseTables(): array
{
    return [
        'users'                   => __DIR__ . '/tables/users.php',
        'import_batches'          => __DIR__ . '/tables/import_batches.php',
        'company_details'         => __DIR__ . '/tables/frontend.php',
        'hero_section'            => __DIR__ . '/tables/frontend.php',
        'about'                   => __DIR__ . '/tables/frontend.php',
        'gallery'                 => __DIR__ . '/tables/frontend.php',
        'course_categories'       => __DIR__ . '/tables/courses.php',
        'courses'                 => __DIR__ . '/tables/courses.php',
        'centres'                 => __DIR__ . '/tables/centres.php',
        'students'                => __DIR__ . '/tables/students.php',
        'student_courses'         => __DIR__ . '/tables/students.php',
        'certificates'            => __DIR__ . '/tables/certificates.php',
        'certificate_courses'     => __DIR__ . '/tables/certificates.php',
        'student_inquiries'       => __DIR__ . '/tables/inquiries.php',
        'student_inquiry_courses' => __DIR__ . '/tables/inquiries.php',
        'admin_activity_logs'     => __DIR__ . '/tables/lms.php',
        'student_accounts'        => __DIR__ . '/tables/lms.php',
        'student_account_tokens'  => __DIR__ . '/tables/lms.php',
        'course_modules'          => __DIR__ . '/tables/lms.php',
        'course_lessons'          => __DIR__ . '/tables/lms.php',
        'course_resources'        => __DIR__ . '/tables/lms.php',
        'orders'                  => __DIR__ . '/tables/lms.php',
        'order_items'             => __DIR__ . '/tables/lms.php',
        'payments'                => __DIR__ . '/tables/lms.php',
        'student_lesson_progress' => __DIR__ . '/tables/lms.php',
        'reference_sequences'            => __DIR__ . '/tables/extensions.php',
        'newsletter_subscribers'         => __DIR__ . '/tables/extensions.php',
        'institute_inquiries'            => __DIR__ . '/tables/partners.php',
        'institute_accounts'             => __DIR__ . '/tables/partners.php',
        'institute_courses'              => __DIR__ . '/tables/partners.php',
        'certificate_requests'           => __DIR__ . '/tables/partners.php',
        'institute_payments'             => __DIR__ . '/tables/partners.php',
        'institute_payment_allocations'  => __DIR__ . '/tables/partners.php',
        'notifications'                  => __DIR__ . '/tables/partners.php',
        'admin_institute_access_grants'  => __DIR__ . '/tables/partners.php',
        'admin_institute_sessions'       => __DIR__ . '/tables/partners.php',
        'schema_migrations'              => null,
    ];
}

/**
 * Lightweight check for existing tables and current schema version.
 */
function inspectSchemaState(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = :db");
    $stmt->execute([':db' => DB_NAME]);
    $existing = [];
    foreach ($stmt->fetchAll() as $row) {
        $existing[$row['TABLE_NAME']] = true;
    }

    $required = array_keys(requiredDatabaseTables());
    $missing  = [];
    foreach ($required as $tbl) {
        if (!isset($existing[$tbl])) {
            $missing[] = $tbl;
        }
    }

    $version         = 0;
    $missingVersions = range(1, LATEST_SCHEMA_VERSION);
    if (isset($existing['schema_migrations'])) {
        $version         = getCurrentSchemaVersion($pdo);
        $migIntegrity    = inspectMigrationHistoryIntegrity($pdo);
        $missingVersions = $migIntegrity['missing_versions'];
    }

    return [
        'missing_tables'   => $missing,
        'version'          => $version,
        'missing_versions' => $missingVersions,
    ];
}

/**
 * Create the configured database safely when DB_AUTO_CREATE is permitted.
 */
function ensureDatabaseCreatedIfAllowed(): void
{
    if (!defined('DB_AUTO_CREATE') || !DB_AUTO_CREATE) {
        throw new RuntimeException('Configured database does not exist and automatic database creation (DB_AUTO_CREATE) is disabled.');
    }

    $dbName    = trustedDbIdentifier(DB_NAME);
    $serverPdo = getServerPdo(true);
    $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
}

/**
 * Idempotent, lock-protected automatic database, table, and migration initializer.
 */
function ensureDatabaseInitialized(bool $forceCliMigration = false): void
{
    static $initializedThisRequest = false;
    if ($initializedThisRequest && !$forceCliMigration) {
        return;
    }

    $canCreateDb = defined('DB_AUTO_CREATE') && DB_AUTO_CREATE;
    $canAutoMig  = $forceCliMigration || (defined('DB_AUTO_MIGRATE') && DB_AUTO_MIGRATE);
    $pdo         = null;

    try {
        $pdo = getPdo();
    } catch (PDOException $e) {
        $msg  = $e->getMessage();
        $code = (string)$e->getCode();
        $isUnknownDb = ($code === '1049' || stripos($msg, 'Unknown database') !== false);

        if (!$isUnknownDb) {
            throw $e;
        }

        if (!$canCreateDb) {
            throw new RuntimeException('Configured database does not exist and DB_AUTO_CREATE is disabled.');
        }

        withInitializationLock(static function (): void {
            ensureDatabaseCreatedIfAllowed();
        });
        $pdo = getPdo(true);
    }

    // Fast path: inspect tables & migration version integrity before acquiring filesystem lock
    $state = inspectSchemaState($pdo);
    if (empty($state['missing_tables']) && empty($state['missing_versions']) && $state['version'] >= LATEST_SCHEMA_VERSION) {
        $initializedThisRequest = true;
        return;
    }

    // Mode D / restricted runtime guard: never execute DDL when DB_AUTO_MIGRATE=false
    if (!$canAutoMig) {
        if (!empty($state['missing_tables'])) {
            throw new RuntimeException('Required database tables are missing and DB_AUTO_MIGRATE is disabled. Run CLI database/migrate.php or enable DB_AUTO_MIGRATE.');
        }
        if (function_exists('logAppError')) {
            logAppError('Pending or incomplete database migrations detected while DB_AUTO_MIGRATE is disabled (missing versions: ' . implode(',', $state['missing_versions']) . ').', 'warning');
        }
        $initializedThisRequest = true;
        return;
    }

    // Slow path: acquire exclusive filesystem lock so concurrent requests never collide
    withInitializationLock(static function () use ($canCreateDb): void {
        if ($canCreateDb) {
            ensureDatabaseCreatedIfAllowed();
        }

        $initPdo         = getInitPdo();
        $recheck         = inspectSchemaState($initPdo);
        $wasFreshInstall = count($recheck['missing_tables']) === count(requiredDatabaseTables());

        if (!empty($recheck['missing_tables'])) {
            $executedFiles = [];
            foreach (requiredDatabaseTables() as $table => $filePath) {
                if ($filePath === null) {
                    continue;
                }
                if (in_array($table, $recheck['missing_tables'], true) && !isset($executedFiles[$filePath])) {
                    $creator = require $filePath;
                    if (is_callable($creator)) {
                        $creator($initPdo);
                    }
                    $executedFiles[$filePath] = true;
                }
            }
        }

        if ($wasFreshInstall) {
            ensureCoursesCompatibilityTriggers($initPdo);
            ensureSchemaMigrationsTable($initPdo);
            foreach (getAvailableMigrations() as $version => $migMeta) {
                recordSchemaMigration(
                    $initPdo,
                    (int)$version,
                    (string)$migMeta['name'],
                    json_encode(['status' => 'fresh_install', 'version' => (int)$version, 'timestamp' => date('Y-m-d H:i:s')], JSON_UNESCAPED_SLASHES) ?: null
                );
            }
        } elseif ($recheck['version'] < LATEST_SCHEMA_VERSION || !empty($recheck['missing_versions']) || in_array('schema_migrations', $recheck['missing_tables'], true)) {
            runPendingMigrations($initPdo);
        }

        // Verify full database readiness before clearing lock; throws on missing triggers, columns, constraints, or migration records
        $compat = verifyDatabaseCompatibility($initPdo, true);
        if (!$compat['ok']) {
            throw new RuntimeException('Database readiness verification failed: ' . implode(' ', $compat['errors']));
        }
    });

    // Reset singleton PDO so normal runtime always uses DB_USER / DB_PASS
    getPdo(true);
    $initializedThisRequest = true;
}

/**
 * Execute a callback under an exclusive filesystem lock.
 */
function withInitializationLock(callable $callback): void
{
    $lockFile = DATABASE_PATH . DIRECTORY_SEPARATOR . '.init.lock';
    $fp       = @fopen($lockFile, 'c+');
    if ($fp === false) {
        throw new RuntimeException('Unable to open database initialization lock file.');
    }
    try {
        if (!flock($fp, LOCK_EX)) {
            throw new RuntimeException('Unable to acquire exclusive database initialization lock.');
        }
        try {
            $callback();
        } finally {
            flock($fp, LOCK_UN);
        }
    } finally {
        fclose($fp);
    }
}
