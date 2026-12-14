<?php
declare(strict_types=1);

/**
 * Centralized Database Configuration & PDO Connection Factory
 * All connection parameters originate strictly from centralized .env (config/env.php).
 */

$envCfg = loadAppEnvironment();

define('DB_HOST', (string)$envCfg['DB_HOST']);
define('DB_PORT', (string)$envCfg['DB_PORT']);
define('DB_NAME', (string)$envCfg['DB_NAME']);
define('DB_USER', (string)$envCfg['DB_USER']);
define('DB_PASS', (string)$envCfg['DB_PASS']);
define('DB_CHARSET', (string)$envCfg['DB_CHARSET']);

define('DB_AUTO_CREATE', (bool)$envCfg['DB_AUTO_CREATE']);
define('DB_AUTO_MIGRATE', (bool)$envCfg['DB_AUTO_MIGRATE']);

// Separate initialization credentials (defaults cleanly to DB_USER / DB_PASS when left blank in .env)
define('DB_INIT_USER', (string)$envCfg['DB_INIT_USER']);
define('DB_INIT_PASS', (string)$envCfg['DB_INIT_PASS']);

/**
 * Validate trusted database identifier (alphanumeric + underscore only).
 */
function trustedDbIdentifier(string $name): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
        throw new InvalidArgumentException('Invalid database identifier.');
    }
    return $name;
}

/**
 * Common secure PDO options (native prepared statements, exceptions enabled, strict UTF-8).
 */
function pdoDefaultOptions(): array
{
    return [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES ' . DB_CHARSET . ' COLLATE utf8mb4_unicode_ci',
    ];
}

/**
 * Create a server-level PDO connection (without selecting a database).
 * Used strictly by database/initializer.php when DB_AUTO_CREATE=true.
 */
function getServerPdo(bool $useInitCredentials = true): PDO
{
    $user = $useInitCredentials ? DB_INIT_USER : DB_USER;
    $pass = $useInitCredentials ? DB_INIT_PASS : DB_PASS;
    $dsn  = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
    return new PDO($dsn, $user, $pass, pdoDefaultOptions());
}

/**
 * Return a database-scoped PDO connection using initialization credentials
 * (`DB_INIT_USER` / `DB_INIT_PASS`) solely for authorized DDL initialization & migrations.
 */
function getInitPdo(): PDO
{
    $dbName = trustedDbIdentifier(DB_NAME);
    $dsn    = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, $dbName, DB_CHARSET);
    return new PDO($dsn, DB_INIT_USER, DB_INIT_PASS, pdoDefaultOptions());
}

/**
 * Return the singleton PDO connection for normal application runtime queries
 * (`DB_USER` / `DB_PASS`, supporting least-privilege production grants).
 */
function getPdo(bool $reset = false): PDO
{
    static $pdo = null;
    if ($reset) {
        $pdo = null;
    }
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dbName = trustedDbIdentifier(DB_NAME);
    $dsn    = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, $dbName, DB_CHARSET);
    $pdo    = new PDO($dsn, DB_USER, DB_PASS, pdoDefaultOptions());
    return $pdo;
}
