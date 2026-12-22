<?php
declare(strict_types=1);

/**
 * Centralized Account Management & Secure Credential Lifecycle Service
 *
 * Handles:
 * - Role hierarchy verification & last highest-admin lockout protection
 * - Main admin & institute username validation, uniqueness & transactional updates
 * - CSPRNG temporary password generation (default 18 chars; minimum 15 chars for new passwords)
 * - Argon2id (when supported) / PASSWORD_DEFAULT hashing without silent truncation
 * - Acting administrator re-authentication with rate limiting
 * - Immediate session invalidation via database `session_version`
 * - Strict audit logging (never logs plaintext passwords, hashes, or temp credentials)
 */

const ACCOUNT_MIN_PASSWORD_LENGTH = 15;
const ACCOUNT_MAX_PASSWORD_BYTES  = 4096;

/**
 * Determine preferred supported password hashing algorithm.
 * Prefers Argon2id (no 72-byte silent truncation, memory-hard).
 */
function getPreferredPasswordAlgo(): string|int
{
    if (defined('PASSWORD_ARGON2ID') && function_exists('password_algos') && in_array('argon2id', password_algos(), true)) {
        return PASSWORD_ARGON2ID;
    }
    return PASSWORD_DEFAULT;
}

/**
 * Hash a password securely using the preferred supported algorithm.
 */
function hashAccountPassword(string $password): string
{
    $algo = getPreferredPasswordAlgo();
    return password_hash($password, $algo);
}

/**
 * Verify password against stored hash (compatible with legacy bcrypt $2y$ and Argon2id).
 */
function verifyAccountPassword(string $password, string $hash): bool
{
    if ($password === '' || $hash === '') {
        return false;
    }
    return password_verify($password, $hash);
}

/**
 * Check if a stored hash should be upgraded to the preferred algorithm.
 */
function accountPasswordNeedsRehash(string $hash): bool
{
    if ($hash === '') {
        return false;
    }
    return password_needs_rehash($hash, getPreferredPasswordAlgo());
}

/**
 * Generate a cryptographically secure random password using random_int().
 * Uses unambiguous printable characters with default length 18 (>= 15).
 */
function generateCryptographicPassword(int $length = 18): string
{
    $length = max(ACCOUNT_MIN_PASSWORD_LENGTH, min(64, $length));
    $upper   = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower   = 'abcdefghijkmnopqrstuvwxyz';
    $digits  = '23456789';
    $symbols = '@#$%!&*-_+=';
    $all     = $upper . $lower . $digits . $symbols;

    $chars = [
        $upper[random_int(0, strlen($upper) - 1)],
        $lower[random_int(0, strlen($lower) - 1)],
        $digits[random_int(0, strlen($digits) - 1)],
        $symbols[random_int(0, strlen($symbols) - 1)],
    ];
    for ($i = count($chars); $i < $length; $i++) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    return implode('', $chars);
}

/**
 * Validate a newly set password without unnecessary composition rules.
 * Supports long passwords and passphrases without silent truncation.
 *
 * @return array{valid: bool, message: string}
 */
function validateNewAccountPassword(string $password, int $minLength = ACCOUNT_MIN_PASSWORD_LENGTH): array
{
    if ($password === '') {
        return ['valid' => false, 'message' => 'Please enter a new password.'];
    }
    if (mb_strlen($password, 'UTF-8') < $minLength) {
        return ['valid' => false, 'message' => "Password must be at least {$minLength} characters long. A memorable passphrase is encouraged."];
    }
    if (strlen($password) > ACCOUNT_MAX_PASSWORD_BYTES) {
        return ['valid' => false, 'message' => 'Password is too long (maximum 4,096 bytes).'];
    }
    return ['valid' => true, 'message' => ''];
}

/**
 * Numeric privilege rank for administrator roles.
 */
function getAdminRoleRank(string $role): int
{
    return match (strtolower(trim($role))) {
        'super_admin' => 100,
        'admin'       => 80,
        'editor'      => 40,
        default       => 0,
    };
}

/**
 * Friendly display label for administrator role.
 */
function formatAdminRoleLabel(string $role): string
{
    return match (strtolower(trim($role))) {
        'super_admin' => 'Super Administrator',
        'admin'       => 'Main Administrator',
        'editor'      => 'Staff Editor',
        default       => ucfirst(trim($role)),
    };
}

/**
 * Check if the acting administrator is the highest authorized role.
 */
function isHighestAdminRole(string $role): bool
{
    return getAdminRoleRank($role) >= 80;
}

/**
 * Enforce role hierarchy: lower-privileged admins can never modify higher-privileged accounts.
 */
function canActorManageAdminTarget(array $actor, array $target): bool
{
    if (empty($actor['id']) || empty($target['id']) || (int)($actor['is_active'] ?? 0) !== 1) {
        return false;
    }
    $actorRank  = getAdminRoleRank((string)($actor['role'] ?? ''));
    $targetRank = getAdminRoleRank((string)($target['role'] ?? ''));
    if ($actorRank < 80) {
        return false;
    }
    return $actorRank >= $targetRank;
}

/**
 * Count active highest-privileged administrator accounts (prevents accidental lockout).
 */
function countActiveHighestAdmins(?PDO $pdo = null): int
{
    $pdo  = $pdo ?? getPdo();
    $stmt = $pdo->query("SELECT COUNT(*) FROM `users` WHERE `role` = 'admin' AND `is_active` = 1");
    return (int)($stmt ? $stmt->fetchColumn() : 0);
}

/**
 * Validate Main Admin username (supports clean lowercase usernames or valid email addresses).
 *
 * @return array{valid: bool, value: string, message: string}
 */
function validateAdminUsernameInput(string $raw): array
{
    $val = strtolower(trim($raw));
    if ($val === '') {
        return ['valid' => false, 'value' => '', 'message' => 'Username cannot be empty.'];
    }
    if (strlen($val) < 4 || strlen($val) > 80) {
        return ['valid' => false, 'value' => $val, 'message' => 'Username must be between 4 and 80 characters long.'];
    }
    $isEmail = (bool)filter_var($val, FILTER_VALIDATE_EMAIL);
    $isSlug  = (bool)preg_match('/^[a-z0-9][a-z0-9_.\-]{3,79}$/', $val);
    if (!$isEmail && !$isSlug) {
        return [
            'valid'   => false,
            'value'   => $val,
            'message' => 'Use lowercase letters, numbers, dots (.), underscores (_), hyphens (-), or a valid email address.',
        ];
    }
    return ['valid' => true, 'value' => $val, 'message' => ''];
}

/**
 * Validate Institute username (lowercase letters, numbers, dot, underscore, hyphen; 4–60 chars).
 *
 * @return array{valid: bool, value: string, message: string}
 */
function validateInstituteUsernameInput(string $raw): array
{
    $val = strtolower(trim($raw));
    if ($val === '') {
        return ['valid' => false, 'value' => '', 'message' => 'Username cannot be empty.'];
    }
    if (strlen($val) < 4 || strlen($val) > 60) {
        return ['valid' => false, 'value' => $val, 'message' => 'Username must be between 4 and 60 characters long.'];
    }
    if (!preg_match('/^[a-z0-9][a-z0-9_.\-]{3,59}$/', $val)) {
        return [
            'valid'   => false,
            'value'   => $val,
            'message' => 'Use lowercase letters, numbers, dots (.), underscores (_), or hyphens (-) only.',
        ];
    }
    return ['valid' => true, 'value' => $val, 'message' => ''];
}

/**
 * Re-authenticate the acting main administrator before sensitive credential changes.
 * Includes strict rate limiting.
 *
 * @return array{ok: bool, message: string, admin: ?array}
 */
function verifyActingAdminReauth(int $actorId, string $currentPassword): array
{
    if ($actorId <= 0) {
        return ['ok' => false, 'message' => 'Your administrator session is invalid. Please sign in again.', 'admin' => null];
    }
    if ($currentPassword === '') {
        return ['ok' => false, 'message' => 'Please enter your current administrator password to confirm this change.', 'admin' => null];
    }

    $rl = consumeRateLimit('admin_reauth', 15, 300, 'admin:' . $actorId, 8, false);
    if (!empty($rl['limited'])) {
        return ['ok' => false, 'message' => 'Too many failed verification attempts. Please wait a few minutes and try again.', 'admin' => null];
    }

    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT `id`, `name`, `username`, `email`, `password`, `role`, `is_active`, `session_version` FROM `users` WHERE `id` = :id LIMIT 1');
    $stmt->execute([':id' => $actorId]);
    $actor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$actor || (int)$actor['is_active'] !== 1) {
        return ['ok' => false, 'message' => 'Your administrator account is inactive or unavailable.', 'admin' => null];
    }
    if (!verifyAccountPassword($currentPassword, (string)$actor['password'])) {
        consumeRateLimit('admin_reauth', 15, 300, 'admin:' . $actorId, 8, true);
        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'admin_reauth_failed',
                'user',
                $actorId,
                'Failed administrator re-authentication attempt for credential change.',
                $actorId,
                (string)$actor['name']
            );
        }
        return ['ok' => false, 'message' => 'Your current administrator password is incorrect.', 'admin' => null];
    }

    return ['ok' => true, 'message' => '', 'admin' => $actor];
}

/**
 * List Main Admin accounts safely (never selects password hashes).
 */
function listMainAdminAccounts(string $search = ''): array
{
    $pdo    = getPdo();
    $where  = ['1=1'];
    $params = [];

    $search = trim($search);
    if ($search !== '') {
        $like            = '%' . $search . '%';
        $where[]         = '(`name` LIKE :s1 OR COALESCE(`username`, "") LIKE :s2 OR `email` LIKE :s3 OR `role` LIKE :s4)';
        $params[':s1']   = $like;
        $params[':s2']   = $like;
        $params[':s3']   = $like;
        $params[':s4']   = $like;
    }

    $sql  = 'SELECT `id`, `name`, COALESCE(NULLIF(`username`, ""), `email`) AS `username`, `email`, `role`, `is_active`, `must_change_password`, `last_login_at`, `password_changed_at`, `created_at` FROM `users` WHERE ' . implode(' AND ', $where) . ' ORDER BY FIELD(`role`, "admin", "editor"), `id` ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/**
 * Summary counts for Account Management page cards.
 */
function getAccountManagementSummary(): array
{
    $pdo = getPdo();
    $adminRow = $pdo->query("
        SELECT
            COUNT(*) AS total_admins,
            SUM(CASE WHEN `is_active` = 1 THEN 1 ELSE 0 END) AS active_admins,
            SUM(CASE WHEN `must_change_password` = 1 THEN 1 ELSE 0 END) AS admins_pwd_pending
        FROM `users`
    ")->fetch(PDO::FETCH_ASSOC) ?: [];

    $instRow = $pdo->query("
        SELECT
            COUNT(*) AS total_institutes,
            SUM(CASE WHEN ia.`is_active` = 1 AND ce.`auth_status` = 'active' AND ce.`status` = 1 THEN 1 ELSE 0 END) AS active_institutes,
            SUM(CASE WHEN ia.`must_change_password` = 1 THEN 1 ELSE 0 END) AS inst_pwd_pending
        FROM `institute_accounts` ia
        INNER JOIN `centres` ce ON ce.`id` = ia.`centre_id`
    ")->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'total_admins'       => (int)($adminRow['total_admins'] ?? 0),
        'active_admins'      => (int)($adminRow['active_admins'] ?? 0),
        'admins_pwd_pending' => (int)($adminRow['admins_pwd_pending'] ?? 0),
        'total_institutes'   => (int)($instRow['total_institutes'] ?? 0),
        'active_institutes'  => (int)($instRow['active_institutes'] ?? 0),
        'inst_pwd_pending'   => (int)($instRow['inst_pwd_pending'] ?? 0),
    ];
}

/**
 * Change a Main Admin / Editor account username with re-auth, uniqueness, hierarchy check & session version bump.
 */
function changeMainAdminUsername(int $actorId, int $targetAdminId, string $rawNewUsername, string $actorPassword): array
{
    $reauth = verifyActingAdminReauth($actorId, $actorPassword);
    if (!$reauth['ok']) {
        return ['success' => false, 'message' => $reauth['message']];
    }
    $actor = $reauth['admin'];

    $valCheck = validateAdminUsernameInput($rawNewUsername);
    if (!$valCheck['valid']) {
        return ['success' => false, 'message' => $valCheck['message']];
    }
    $newUsername = $valCheck['value'];

    if ($targetAdminId <= 0) {
        return ['success' => false, 'message' => 'Invalid administrator account selected.'];
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT `id`, `name`, `username`, `email`, `role`, `is_active`, `session_version` FROM `users` WHERE `id` = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $targetAdminId]);
        $target = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$target) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Administrator account not found.'];
        }
        if (!canActorManageAdminTarget($actor, $target)) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'You do not have permission to modify this administrator account.'];
        }

        $oldUsername = (string)($target['username'] ?: $target['email']);
        if (strtolower($oldUsername) === $newUsername) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'The new username is the same as the current username.'];
        }

        // Prevent duplicate usernames within main admin namespace (also check non-null username or email of other accounts with null username)
        $dupStmt = $pdo->prepare('
            SELECT `id` FROM `users`
            WHERE `id` != :id
              AND (LOWER(COALESCE(`username`, "")) = :u1 OR (`username` IS NULL AND LOWER(`email`) = :u2))
            LIMIT 1 FOR UPDATE
        ');
        $dupStmt->execute([':id' => $targetAdminId, ':u1' => $newUsername, ':u2' => $newUsername]);
        if ($dupStmt->fetch()) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'That username is already in use by another administrator account.'];
        }

        $newVersion = (int)$target['session_version'] + 1;
        $upd = $pdo->prepare('UPDATE `users` SET `username` = :u, `session_version` = :sv, `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :id');
        $upd->execute([':u' => $newUsername, ':sv' => $newVersion, ':id' => $targetAdminId]);

        $pdo->commit();

        // Keep acting admin's own active session alive with updated username & version; other sessions are invalidated
        if ($actorId === $targetAdminId && isset($_SESSION['admin_id']) && (int)$_SESSION['admin_id'] === $actorId) {
            $_SESSION['admin_username']        = $newUsername;
            $_SESSION['admin_session_version'] = $newVersion;
            if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
        }

        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'admin_username_changed',
                'user',
                $targetAdminId,
                "Changed administrator username from '{$oldUsername}' to '{$newUsername}' for {$target['name']}.",
                $actorId,
                (string)$actor['name']
            );
        }

        return [
            'success'      => true,
            'message'      => "Username updated to '{$newUsername}'. The previous username can no longer sign in.",
            'new_username' => $newUsername,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('changeMainAdminUsername failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to update administrator username. Please try again.'];
    }
}

/**
 * Reset a Main Admin / Editor account password with re-auth, hierarchy check, min 15 chars,
 * optional forced password change, and immediate session invalidation.
 * Never logs or returns the password hash.
 */
function resetMainAdminPassword(
    int $actorId,
    int $targetAdminId,
    string $newPassword,
    string $confirmPassword,
    bool $requireChange,
    string $actorPassword
): array {
    $reauth = verifyActingAdminReauth($actorId, $actorPassword);
    if (!$reauth['ok']) {
        return ['success' => false, 'message' => $reauth['message']];
    }
    $actor = $reauth['admin'];

    if ($newPassword !== $confirmPassword) {
        return ['success' => false, 'message' => 'New password and confirm password do not match.'];
    }
    $pwCheck = validateNewAccountPassword($newPassword, ACCOUNT_MIN_PASSWORD_LENGTH);
    if (!$pwCheck['valid']) {
        return ['success' => false, 'message' => $pwCheck['message']];
    }
    if ($targetAdminId <= 0) {
        return ['success' => false, 'message' => 'Invalid administrator account selected.'];
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT `id`, `name`, `username`, `email`, `role`, `is_active`, `session_version` FROM `users` WHERE `id` = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $targetAdminId]);
        $target = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$target) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Administrator account not found.'];
        }
        if (!canActorManageAdminTarget($actor, $target)) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'You do not have permission to reset this administrator account password.'];
        }

        $newHash    = hashAccountPassword($newPassword);
        $newVersion = (int)$target['session_version'] + 1;
        $mustChg    = $requireChange ? 1 : 0;

        $upd = $pdo->prepare('
            UPDATE `users`
            SET `password` = :ph,
                `must_change_password` = :mcp,
                `session_version` = :sv,
                `password_changed_at` = NOW(),
                `updated_at` = CURRENT_TIMESTAMP
            WHERE `id` = :id
        ');
        $upd->execute([
            ':ph'  => $newHash,
            ':mcp' => $mustChg,
            ':sv'  => $newVersion,
            ':id'  => $targetAdminId,
        ]);

        // Also revoke any delegated institute sessions opened by the target admin
        try {
            $pdo->prepare('UPDATE `admin_institute_sessions` SET `revoked_at` = NOW() WHERE `admin_id` = :aid AND `revoked_at` IS NULL')
                ->execute([':aid' => $targetAdminId]);
        } catch (Throwable $ignore) {
            // Table may not exist in partial schemas
        }

        $pdo->commit();

        $dispUser = (string)($target['username'] ?: $target['email']);
        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'admin_password_reset',
                'user',
                $targetAdminId,
                "Password reset for administrator '{$dispUser}' ({$target['name']}). Require change on next login: " . ($mustChg ? 'Yes' : 'No') . '. Active sessions invalidated.',
                $actorId,
                (string)$actor['name']
            );
        }

        // Note: Do NOT automatically sign in as target. If target was self, caller should be logged out on next check.
        return [
            'success'              => true,
            'message'              => "Password reset successfully for '{$dispUser}'. All existing sessions for this account have been invalidated.",
            'username'             => $dispUser,
            'account_name'         => (string)$target['name'],
            'must_change_password' => $mustChg,
            'reset_self'           => ($actorId === $targetAdminId),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('resetMainAdminPassword failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to reset administrator password. Please try again.'];
    }
}

/**
 * Self-service / forced temporary password update for Main Admin or Editor accounts.
 */
function changeOwnAdminPassword(
    int $adminId,
    string $currentPassword,
    string $newPassword,
    string $confirmPassword,
    bool $isForced = false
): array {
    if ($adminId <= 0) {
        return ['success' => false, 'message' => 'Invalid session. Please sign in again.'];
    }
    if ($newPassword !== $confirmPassword) {
        return ['success' => false, 'message' => 'New password and confirm password do not match.'];
    }
    $pwCheck = validateNewAccountPassword($newPassword, ACCOUNT_MIN_PASSWORD_LENGTH);
    if (!$pwCheck['valid']) {
        return ['success' => false, 'message' => $pwCheck['message']];
    }

    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT `id`, `name`, `username`, `email`, `password`, `must_change_password`, `session_version` FROM `users` WHERE `id` = :id AND `is_active` = 1 LIMIT 1');
    $stmt->execute([':id' => $adminId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['success' => false, 'message' => 'Account not found or inactive.'];
    }

    if (!$isForced) {
        $rl = consumeRateLimit('admin_pwd_change', 12, 300, 'admin:' . $adminId, 8, false);
        if (!empty($rl['limited'])) {
            return ['success' => false, 'message' => 'Too many password change attempts. Please wait a few minutes.'];
        }
        if (!verifyAccountPassword($currentPassword, (string)$row['password'])) {
            consumeRateLimit('admin_pwd_change', 12, 300, 'admin:' . $adminId, 8, true);
            return ['success' => false, 'message' => 'Current password is incorrect.'];
        }
    }
    if (verifyAccountPassword($newPassword, (string)$row['password'])) {
        return ['success' => false, 'message' => 'Your new password must be different from your current/temporary password.'];
    }

    $newVersion = (int)$row['session_version'] + 1;
    $upd = $pdo->prepare('
        UPDATE `users`
        SET `password` = :ph,
            `must_change_password` = 0,
            `session_version` = :sv,
            `password_changed_at` = NOW(),
            `updated_at` = CURRENT_TIMESTAMP
        WHERE `id` = :id
    ');
    $ok = $upd->execute([
        ':ph' => hashAccountPassword($newPassword),
        ':sv' => $newVersion,
        ':id' => $adminId,
    ]);

    if ($ok) {
        if (isset($_SESSION['admin_id']) && (int)$_SESSION['admin_id'] === $adminId) {
            $_SESSION['admin_session_version']      = $newVersion;
            $_SESSION['admin_must_change_password'] = false;
            if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
        }
        $dispUser = (string)($row['username'] ?: $row['email']);
        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                $isForced ? 'admin_temp_password_changed' : 'admin_password_changed',
                'user',
                $adminId,
                ($isForced ? 'Completed required temporary password change for ' : 'Self-service password changed for ') . "'{$dispUser}'.",
                $adminId,
                (string)$row['name']
            );
        }
        return ['success' => true, 'message' => 'Your password has been updated securely.'];
    }
    return ['success' => false, 'message' => 'Unable to update password. Please try again.'];
}

/**
 * Change an Institute account username from Main Admin Account Management (with acting admin re-auth).
 * Preserves institute ID, centre code, authorization status, students, enrollments, payments, certificates & ACETECH.
 */
function changeInstituteUsernameByAdmin(int $actorId, int $accountId, string $rawNewUsername, string $actorPassword): array
{
    $reauth = verifyActingAdminReauth($actorId, $actorPassword);
    if (!$reauth['ok']) {
        return ['success' => false, 'message' => $reauth['message']];
    }
    $actor = $reauth['admin'];
    if (!isHighestAdminRole((string)$actor['role'])) {
        return ['success' => false, 'message' => 'Only the highest authorized administrator can change institute usernames.'];
    }

    $valCheck = validateInstituteUsernameInput($rawNewUsername);
    if (!$valCheck['valid']) {
        return ['success' => false, 'message' => $valCheck['message']];
    }
    $newUsername = $valCheck['value'];

    if ($accountId <= 0) {
        return ['success' => false, 'message' => 'Invalid institute account selected.'];
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            SELECT ia.`id`, ia.`centre_id`, ia.`username`, ia.`email`, ia.`full_name`, ia.`session_version`,
                   ce.`centre_name`, ce.`centre_code`
            FROM `institute_accounts` ia
            INNER JOIN `centres` ce ON ce.`id` = ia.`centre_id`
            WHERE ia.`id` = :id
            LIMIT 1 FOR UPDATE
        ');
        $stmt->execute([':id' => $accountId]);
        $target = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$target) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Institute account not found.'];
        }

        $oldUsername = (string)$target['username'];
        if (strtolower($oldUsername) === $newUsername) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'The new username is the same as the current username.'];
        }

        $dup = $pdo->prepare('SELECT `id` FROM `institute_accounts` WHERE LOWER(`username`) = :u AND `id` != :id LIMIT 1 FOR UPDATE');
        $dup->execute([':u' => $newUsername, ':id' => $accountId]);
        if ($dup->fetch()) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'That username is already assigned to another institute account.'];
        }

        $newVersion = (int)$target['session_version'] + 1;
        $upd = $pdo->prepare('UPDATE `institute_accounts` SET `username` = :u, `session_version` = :sv, `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :id');
        $upd->execute([':u' => $newUsername, ':sv' => $newVersion, ':id' => $accountId]);

        $pdo->commit();

        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'institute_username_changed',
                'institute_account',
                $accountId,
                "Changed institute username from '{$oldUsername}' to '{$newUsername}' for {$target['centre_name']} ({$target['centre_code']}, Centre #" . (int)$target['centre_id'] . ').',
                $actorId,
                (string)$actor['name']
            );
        }

        return [
            'success'      => true,
            'message'      => "Institute username updated to '{$newUsername}'. Existing sessions were invalidated and the old username no longer works.",
            'new_username' => $newUsername,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('changeInstituteUsernameByAdmin failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to update institute username. Please try again.'];
    }
}

/**
 * Reset an Institute account password from Main Admin Account Management (with acting admin re-auth).
 * Requires min 15 chars, sets must_change_password, invalidates all existing target sessions, never logs secrets.
 */
function resetInstitutePasswordByAdmin(
    int $actorId,
    int $accountId,
    string $newPassword,
    string $confirmPassword,
    bool $requireChange,
    string $actorPassword
): array {
    $reauth = verifyActingAdminReauth($actorId, $actorPassword);
    if (!$reauth['ok']) {
        return ['success' => false, 'message' => $reauth['message']];
    }
    $actor = $reauth['admin'];
    if (!isHighestAdminRole((string)$actor['role'])) {
        return ['success' => false, 'message' => 'Only the highest authorized administrator can reset institute passwords.'];
    }

    if ($newPassword !== $confirmPassword) {
        return ['success' => false, 'message' => 'New password and confirm password do not match.'];
    }
    $pwCheck = validateNewAccountPassword($newPassword, ACCOUNT_MIN_PASSWORD_LENGTH);
    if (!$pwCheck['valid']) {
        return ['success' => false, 'message' => $pwCheck['message']];
    }
    if ($accountId <= 0) {
        return ['success' => false, 'message' => 'Invalid institute account selected.'];
    }

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            SELECT ia.`id`, ia.`centre_id`, ia.`username`, ia.`full_name`, ia.`session_version`,
                   ce.`centre_name`, ce.`centre_code`
            FROM `institute_accounts` ia
            INNER JOIN `centres` ce ON ce.`id` = ia.`centre_id`
            WHERE ia.`id` = :id
            LIMIT 1 FOR UPDATE
        ');
        $stmt->execute([':id' => $accountId]);
        $target = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$target) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Institute account not found.'];
        }

        $newHash    = hashAccountPassword($newPassword);
        $newVersion = (int)$target['session_version'] + 1;
        $mustChg    = $requireChange ? 1 : 0;

        $upd = $pdo->prepare('
            UPDATE `institute_accounts`
            SET `password_hash` = :ph,
                `must_change_password` = :mcp,
                `session_version` = :sv,
                `password_changed_at` = NOW(),
                `updated_at` = CURRENT_TIMESTAMP
            WHERE `id` = :id
        ');
        $upd->execute([
            ':ph'  => $newHash,
            ':mcp' => $mustChg,
            ':sv'  => $newVersion,
            ':id'  => $accountId,
        ]);

        $pdo->commit();

        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'institute_password_reset',
                'institute_account',
                $accountId,
                "Password reset for institute account '{$target['username']}' ({$target['centre_code']}, Centre #" . (int)$target['centre_id'] . '). Require change on next login: ' . ($mustChg ? 'Yes' : 'No') . '. Active sessions invalidated.',
                $actorId,
                (string)$actor['name']
            );
        }

        return [
            'success'              => true,
            'message'              => "Password reset successfully for '{$target['username']}' ({$target['centre_name']}). Existing sessions were invalidated.",
            'username'             => (string)$target['username'],
            'account_name'         => (string)$target['centre_name'],
            'must_change_password' => $mustChg,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('resetInstitutePasswordByAdmin failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to reset institute password. Please try again.'];
    }
}

/**
 * Self-service username change for the currently signed-in Institute administrator.
 * Requires current password verification; cannot target another account.
 */
function changeOwnInstituteUsername(int $accountId, string $rawNewUsername, string $currentPassword): array
{
    if ($accountId <= 0) {
        return ['success' => false, 'message' => 'Invalid institute session.'];
    }
    if ($currentPassword === '') {
        return ['success' => false, 'message' => 'Please enter your current password to confirm this change.'];
    }

    $rl = consumeRateLimit('inst_self_username', 12, 300, 'inst:' . $accountId, 8, false);
    if (!empty($rl['limited'])) {
        return ['success' => false, 'message' => 'Too many attempts. Please wait a few minutes before retrying.'];
    }

    $valCheck = validateInstituteUsernameInput($rawNewUsername);
    if (!$valCheck['valid']) {
        return ['success' => false, 'message' => $valCheck['message']];
    }
    $newUsername = $valCheck['value'];

    $pdo = getPdo();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            SELECT ia.`id`, ia.`centre_id`, ia.`username`, ia.`password_hash`, ia.`session_version`,
                   ce.`centre_code`, ce.`centre_name`
            FROM `institute_accounts` ia
            INNER JOIN `centres` ce ON ce.`id` = ia.`centre_id`
            WHERE ia.`id` = :id AND ia.`is_active` = 1
            LIMIT 1 FOR UPDATE
        ');
        $stmt->execute([':id' => $accountId]);
        $acc = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$acc) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Institute account not found.'];
        }
        if (!verifyAccountPassword($currentPassword, (string)$acc['password_hash'])) {
            $pdo->rollBack();
            consumeRateLimit('inst_self_username', 12, 300, 'inst:' . $accountId, 8, true);
            return ['success' => false, 'message' => 'Current password is incorrect.'];
        }

        $oldUsername = (string)$acc['username'];
        if (strtolower($oldUsername) === $newUsername) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'The new username must be different from your current username.'];
        }

        $dup = $pdo->prepare('SELECT `id` FROM `institute_accounts` WHERE LOWER(`username`) = :u AND `id` != :id LIMIT 1 FOR UPDATE');
        $dup->execute([':u' => $newUsername, ':id' => $accountId]);
        if ($dup->fetch()) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'That username is already taken. Please choose a different username.'];
        }

        $newVersion = (int)$acc['session_version'] + 1;
        $upd = $pdo->prepare('UPDATE `institute_accounts` SET `username` = :u, `session_version` = :sv, `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :id');
        $upd->execute([':u' => $newUsername, ':sv' => $newVersion, ':id' => $accountId]);

        $pdo->commit();

        if (isset($_SESSION['institute_account_id']) && (int)$_SESSION['institute_account_id'] === $accountId) {
            $_SESSION['institute_username']        = $newUsername;
            $_SESSION['institute_session_version'] = $newVersion;
            if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
        }

        if (function_exists('logAdminActivity')) {
            logAdminActivity(
                'institute_username_changed',
                'institute_account',
                $accountId,
                "Institute self-service username changed from '{$oldUsername}' to '{$newUsername}' ({$acc['centre_code']}, Centre #" . (int)$acc['centre_id'] . ').',
                null,
                $newUsername
            );
        }

        return [
            'success'      => true,
            'message'      => "Your username has been changed to '{$newUsername}'. Use it next time you sign in.",
            'new_username' => $newUsername,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('changeOwnInstituteUsername failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to change username. Please try again.'];
    }
}
