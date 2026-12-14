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

$verifyOnly = in_array('--verify', $argv ?? [], true);

try {
    if (!$verifyOnly) {
        ensureDatabaseInitialized(true);
    }
    $pdo    = getPdo();
    $state  = inspectSchemaState($pdo);
    $compat = verifyDatabaseCompatibility($pdo, true);
    if (!$compat['ok']) {
        $errSummary = implode(' ', $compat['errors']);
        logAppError('CLI database readiness check failed: ' . $errSummary, 'error');
        fwrite(STDERR, "Compatibility verification failed: " . $errSummary . "\n");
        exit(1);
    }

    echo sprintf(
        "Database '%s' %s. Missing tables: %d | Schema version: %d (latest: %d) | Triggers: OK\n",
        DB_NAME,
        $verifyOnly ? 'verified' : 'synchronized',
        count($state['missing_tables']),
        $state['version'],
        LATEST_SCHEMA_VERSION
    );
    exit(0);
} catch (Throwable $e) {
    logAppError('CLI migration failed: ' . $e->getMessage(), 'error');
    fwrite(STDERR, "Migration failed: " . $e->getMessage() . " Check storage/logs/app.log for details.\n");
    exit(1);
}
