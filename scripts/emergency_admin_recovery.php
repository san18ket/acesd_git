<?php
declare(strict_types=1);

/**
 * CLI-Only Emergency Main Administrator Recovery Tool
 *
 * Strictly requires authorized server/SSH shell access.
 * NEVER accessible over HTTP, NEVER contains hardcoded passwords or bypass tokens.
 *
 * Usage:
 *   php scripts/emergency_admin_recovery.php --list
 *   php scripts/emergency_admin_recovery.php --reset=<username-or-email>
 *   php scripts/emergency_admin_recovery.php --reset=<username-or-email> --confirm=YES
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI access only.');
}

require_once __DIR__ . '/../config/bootstrap.php';

$args = $argv ?? [];
array_shift($args);

$opts = [];
foreach ($args as $arg) {
    if ($arg === '--list') {
        $opts['list'] = true;
    } elseif (str_starts_with($arg, '--reset=')) {
        $opts['reset'] = trim(substr($arg, 8));
    } elseif ($arg === '--confirm=YES') {
        $opts['confirmed'] = true;
    }
}

$pdo = getPdo();

if (!empty($opts['list'])) {
    $rows = $pdo->query("SELECT `id`, `name`, COALESCE(NULLIF(`username`, ''), `email`) AS `username`, `role`, `is_active`, `must_change_password`, `last_login_at` FROM `users` ORDER BY FIELD(`role`, 'admin', 'editor'), `id` ASC")->fetchAll(PDO::FETCH_ASSOC);
    if (empty($rows)) {
        echo "No administrator accounts found.\n";
        exit(0);
    }
    echo "ID | Username | Role | Active | Pwd Reset Pending | Last Login\n";
    echo str_repeat('-', 75) . "\n";
    foreach ($rows as $r) {
        echo sprintf(
            "%d | %s | %s | %s | %s | %s\n",
            (int)$r['id'],
            (string)$r['username'],
            (string)$r['role'],
            (int)$r['is_active'] === 1 ? 'Yes' : 'No',
            (int)$r['must_change_password'] === 1 ? 'Yes' : 'No',
            (string)($r['last_login_at'] ?: 'Never')
        );
    }
    exit(0);
}

$identifier = (string)($opts['reset'] ?? '');
if ($identifier === '') {
    echo "ACESD Emergency Main Admin Recovery (CLI Only)\n";
    echo "Usage:\n";
    echo "  php scripts/emergency_admin_recovery.php --list\n";
    echo "  php scripts/emergency_admin_recovery.php --reset=<username-or-email> --confirm=YES\n\n";
    echo "Notes:\n";
    echo "  - Generates a cryptographically random 20-character temporary password.\n";
    echo "  - Forces password change immediately on the next login.\n";
    echo "  - Invalidates all existing sessions for the target account.\n";
    echo "  - Never writes the temporary password to logs or disk.\n";
    exit(1);
}

if (empty($opts['confirmed'])) {
    fwrite(STDERR, "Safety confirmation required. Re-run with --confirm=YES after verifying server ownership.\n");
    exit(1);
}

$stmt = $pdo->prepare("
    SELECT `id`, `name`, COALESCE(NULLIF(`username`, ''), `email`) AS `username`, `email`, `role`, `is_active`, `session_version`
    FROM `users`
    WHERE LOWER(COALESCE(NULLIF(`username`, ''), `email`)) = LOWER(:id1) OR LOWER(`email`) = LOWER(:id2)
    LIMIT 1
");
$stmt->execute([':id1' => $identifier, ':id2' => $identifier]);
$target = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$target) {
    fwrite(STDERR, "No administrator account matched '{$identifier}'.\n");
    exit(1);
}

$tempPassword = generateCryptographicPassword(20);
$newHash      = hashAccountPassword($tempPassword);
$newVersion   = (int)$target['session_version'] + 1;

$pdo->beginTransaction();
try {
    $pdo->prepare("
        UPDATE `users`
        SET `password` = :ph,
            `must_change_password` = 1,
            `session_version` = :sv,
            `is_active` = 1,
            `password_changed_at` = NOW(),
            `updated_at` = CURRENT_TIMESTAMP
        WHERE `id` = :id
    ")->execute([
        ':ph' => $newHash,
        ':sv' => $newVersion,
        ':id' => (int)$target['id'],
    ]);

    try {
        $pdo->prepare('UPDATE `admin_institute_sessions` SET `revoked_at` = NOW() WHERE `admin_id` = :aid AND `revoked_at` IS NULL')
            ->execute([':aid' => (int)$target['id']]);
    } catch (Throwable $ignore) {}

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Recovery failed: " . $e->getMessage() . "\n");
    exit(1);
}

if (function_exists('logAdminActivity')) {
    logAdminActivity(
        'admin_emergency_recovery_cli',
        'user',
        (int)$target['id'],
        "Hosting-owner CLI emergency recovery executed for '{$target['username']}'. Sessions invalidated and password change enforced.",
        (int)$target['id'],
        'CLI Hosting Owner'
    );
}

echo "\n=== ACESD Emergency Recovery Complete ===\n";
echo "Account Name : {$target['name']}\n";
echo "Username     : {$target['username']}\n";
echo "Temporary Pw : {$tempPassword}\n";
echo "Next Login   : Forced password change is ENABLED.\n";
echo "Sessions     : All previous active sessions were invalidated.\n";
echo "\nIMPORTANT: Save this temporary password securely and clear your terminal history.\n";
echo "This password was NOT logged anywhere.\n";
exit(0);
