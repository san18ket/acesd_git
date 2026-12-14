<?php
declare(strict_types=1);

/**
 * CLI Schema Initialization & Migration Runner (for Restricted Production / Mode D Deployments)
 * Usage: php database/migrate.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI only.');
}

require_once __DIR__ . '/../config/paths.php';
require_once CONFIG_PATH . DIRECTORY_SEPARATOR . 'env.php';

try {
    loadAppEnvironment();
} catch (Throwable $e) {
    fwrite(STDERR, "Environment error: " . $e->getMessage() . PHP_EOL);
    exit(1);
}

require_once CONFIG_PATH . DIRECTORY_SEPARATOR . 'app.php';
require_once CONFIG_PATH . DIRECTORY_SEPARATOR . 'db.php';
require_once FUNCTIONS_PATH . DIRECTORY_SEPARATOR . 'helpers.php';
require_once __DIR__ . '/initializer.php';

try {
    ensureDatabaseInitialized(true);
    $pdo   = getPdo();
    $state = inspectSchemaState($pdo);
    echo sprintf(
        "Database '%s' synchronized. Missing tables: %d | Schema version: %d (latest: %d)\n",
        DB_NAME,
        count($state['missing_tables']),
        $state['version'],
        LATEST_SCHEMA_VERSION
    );
    exit(0);
} catch (Throwable $e) {
    logAppError('CLI migration failed: ' . $e->getMessage(), 'error');
    fwrite(STDERR, "Migration failed. Check storage/logs/app.log for details.\n");
    exit(1);
}
