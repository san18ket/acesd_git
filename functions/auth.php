<?php
declare(strict_types=1);

/**
 * Centralized Authentication, Authorization & First-Admin Setup
 */

function getCurrentAdmin(): ?array
{
    $adminId = (int)($_SESSION['admin_id'] ?? 0);
    if ($adminId <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT `id`, `name`, COALESCE(NULLIF(`username`, ""), `email`) AS `username`, `email`, `role`, `is_active`, `must_change_password`, `session_version`, `last_login_at`, `password_changed_at` FROM `users` WHERE `id` = :id LIMIT 1');
    $stmt->execute([':id' => $adminId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function userCanAccess(string $permission): bool
{
    $role = strtolower((string)($_SESSION['admin_role'] ?? ''));
    if ($role === 'admin') {
        return true;
    }

    $allowed = [
        'content_manage'               => ['admin', 'editor'],
        'courses_manage'               => ['admin', 'editor'],
        'centres_manage'               => ['admin', 'editor'],
        'gallery_manage'               => ['admin', 'editor'],
        'company_manage'               => ['admin', 'editor'],
        'hero_manage'                  => ['admin', 'editor'],
        'about_manage'                 => ['admin', 'editor'],
        'students_view'                => ['admin', 'editor'],
        'students_manage'              => ['admin', 'editor'],
        'enrollments_manage'           => ['admin', 'editor'],
        'students_certify'             => ['admin'],
        'certificate_manage'           => ['admin'],
        'student_accounts_manage'      => ['admin'],
        'reports_view'                 => ['admin'],
        'reports_export'               => ['admin'],
        'logs_view'                    => ['admin'],
        'users_manage'                 => ['admin'],
        'settings_manage'              => ['admin'],
        'institute_applications_manage'=> ['admin'],
        'institute_payments_manage'    => ['admin'],
        'certificate_requests_manage'  => ['admin'],
        'institute_portal_view'        => ['admin'],
        'institute_portal_manage'      => ['admin'],
    ];

    $perms = $allowed[$permission] ?? [];
    return in_array($role, $perms, true);
}

/**
 * Resolve client IP address safely: ignores X-Forwarded-For unless REMOTE_ADDR matches TRUSTED_PROXIES.
 */
function ipMatchesCidr(string $ip, string $rule): bool
{
    $rule = trim($rule);
    if ($rule === '') {
        return false;
    }
    if (!str_contains($rule, '/')) {
        return $ip === $rule;
    }
    [$subnet, $bitsStr] = explode('/', $rule, 2);
    $bits    = (int)$bitsStr;
    $ipBin   = @inet_pton($ip);
    $subBin  = @inet_pton($subnet);
    if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
        return false;
    }
    $maxBits = strlen($ipBin) * 8;
    if ($bits < 0 || $bits > $maxBits) {
        return false;
    }
    $bytes = intdiv($bits, 8);
    $rem   = $bits % 8;
    if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
        return false;
    }
    if ($rem > 0) {
        $mask = (0xFF << (8 - $rem)) & 0xFF;
        return (ord($ipBin[$bytes]) & $mask) === (ord($subBin[$bytes]) & $mask);
    }
    return true;
}

function resolveClientIp(): string
{
    $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($remote === '') {
        return 'cli';
    }
    $trustedRaw = defined('TRUSTED_PROXIES') ? trim((string)TRUSTED_PROXIES) : '';
    if ($trustedRaw !== '') {
        $proxies = array_filter(array_map('trim', explode(',', $trustedRaw)), static fn($v) => $v !== '');
        $isTrusted = false;
        foreach ($proxies as $rule) {
            if (ipMatchesCidr($remote, $rule)) {
                $isTrusted = true;
                break;
            }
        }
        if ($isTrusted && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = array_map('trim', explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']));
            foreach ($parts as $cand) {
                if (filter_var($cand, FILTER_VALIDATE_IP)) {
                    return $cand;
                }
            }
        }
    }
    return $remote;
}

function rateLimitStorageDir(): string
{
    $dir = (defined('LOG_PATH') ? LOG_PATH : (BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs'))
         . DIRECTORY_SEPARATOR . 'ratelimit';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function authRateLimitFile(string $scope, string $identifier = ''): string
{
    $dir = rateLimitStorageDir();
    $ip  = $identifier !== '' ? $identifier : resolveClientIp();
    $key = defined('APP_KEY') && APP_KEY !== '' ? APP_KEY : 'acesd-local-throttle';
    return $dir . DIRECTORY_SEPARATOR . hash_hmac('sha256', $scope . '|' . $ip, $key) . '.json';
}

/**
 * Purge expired rate-limit JSON files opportunistically so storage/logs/ratelimit stays small.
 */
function cleanupExpiredRateLimitFiles(int $maxAgeSeconds = 3600): void
{
    $dir = rateLimitStorageDir();
    if (!is_dir($dir)) {
        return;
    }
    $entries = @scandir($dir);
    if (!is_array($entries)) {
        return;
    }
    $cutoff = time() - $maxAgeSeconds;
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..' || !str_ends_with($entry, '.json')) {
            continue;
        }
        $full = $dir . DIRECTORY_SEPARATOR . $entry;
        if (is_file($full) && (@filemtime($full) ?: time()) < $cutoff) {
            @unlink($full);
        }
    }
}

/**
 * Atomic file-locked rate limiter (IP + optional account key + session).
 * Returns ['limited' => bool, 'retry_after' => int, 'remaining' => int].
 */
function consumeRateLimit(
    string $scope,
    int $maxIp = 12,
    int $windowSeconds = 300,
    string $accountKey = '',
    int $maxAccount = 0,
    bool $increment = true
): array {
    if (PHP_SAPI === 'cli') {
        return ['limited' => false, 'retry_after' => 0, 'remaining' => $maxIp];
    }

    $now       = time();
    $buckets   = [['id' => 'ip:' . resolveClientIp(), 'max' => $maxIp]];
    $normAcct  = strtolower(trim($accountKey));
    if ($normAcct !== '' && $maxAccount > 0) {
        $buckets[] = ['id' => 'acct:' . $normAcct, 'max' => $maxAccount];
    }

    $limited    = false;
    $retryAfter = 0;
    $minRemain  = $maxIp;

    foreach ($buckets as $b) {
        $file = authRateLimitFile($scope, $b['id']);
        $fp   = @fopen($file, 'c+');
        if ($fp === false) {
            continue;
        }
        try {
            if (flock($fp, LOCK_EX)) {
                $raw   = stream_get_contents($fp);
                $entry = is_string($raw) ? json_decode($raw, true) : null;
                if (!is_array($entry) || ($now - (int)($entry['time'] ?? 0)) >= $windowSeconds) {
                    $entry = ['count' => 0, 'time' => $now, 'window' => $windowSeconds];
                }
                $count = (int)($entry['count'] ?? 0);
                if ($count >= $b['max']) {
                    $limited    = true;
                    $wait       = max(1, $windowSeconds - ($now - (int)$entry['time']));
                    $retryAfter = max($retryAfter, $wait);
                    $minRemain  = 0;
                } elseif ($increment) {
                    $entry['count']  = $count + 1;
                    $entry['window'] = $windowSeconds;
                    ftruncate($fp, 0);
                    rewind($fp);
                    fwrite($fp, json_encode($entry));
                    fflush($fp);
                    $minRemain = min($minRemain, max(0, $b['max'] - (int)$entry['count']));
                } else {
                    $minRemain = min($minRemain, max(0, $b['max'] - $count));
                }
                flock($fp, LOCK_UN);
            }
        } finally {
            fclose($fp);
        }
    }

    if ($increment && mt_rand(1, 50) === 1) {
        cleanupExpiredRateLimitFiles(max(3600, $windowSeconds * 2));
    }

    return ['limited' => $limited, 'retry_after' => $retryAfter, 'remaining' => $minRemain];
}

function emitRateLimitHeaderAndRespond(int $retryAfter, bool $asJson = false, string $message = 'Too many requests. Please wait before trying again.'): never
{
    $retryAfter = max(1, $retryAfter);
    if (!headers_sent()) {
        header('Retry-After: ' . $retryAfter);
    }
    if ($asJson) {
        jsonResponse(false, $message, ['retry_after' => $retryAfter], 429);
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(429);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Too Many Requests</title></head>'
       . '<body style="font-family:system-ui,sans-serif;background:#f8f7f3;color:#171717;padding:48px;text-align:center;">'
       . '<h1>Too Many Requests</h1><p>' . e($message) . '</p></body></html>';
    exit;
}

function isAuthRateLimited(string $sessionKey, string $scope, int $maxSession = 5, int $maxIp = 12, int $windowSeconds = 300, int &$retryAfter = 0): bool
{
    $now = time();
    if (
        isset($_SESSION[$sessionKey])
        && is_array($_SESSION[$sessionKey])
        && (int)($_SESSION[$sessionKey]['count'] ?? 0) >= $maxSession
        && ($now - (int)($_SESSION[$sessionKey]['time'] ?? 0)) < $windowSeconds
    ) {
        $retryAfter = max(1, $windowSeconds - ($now - (int)$_SESSION[$sessionKey]['time']));
        return true;
    }

    $res = consumeRateLimit($scope, $maxIp, $windowSeconds, '', 0, false);
    if (!empty($res['limited'])) {
        $retryAfter = (int)$res['retry_after'];
        return true;
    }
    return false;
}

function recordAuthFailure(string $sessionKey, string $scope, int $windowSeconds = 300): void
{
    $now = time();
    if (!isset($_SESSION[$sessionKey]) || !is_array($_SESSION[$sessionKey]) || ($now - (int)($_SESSION[$sessionKey]['time'] ?? 0)) >= $windowSeconds) {
        $_SESSION[$sessionKey] = ['count' => 0, 'time' => $now];
    }
    $_SESSION[$sessionKey]['count'] = (int)$_SESSION[$sessionKey]['count'] + 1;
    $_SESSION[$sessionKey]['time']  = $now;

    consumeRateLimit($scope, 100000, $windowSeconds, '', 0, true);
}

function resetAuthFailures(string $sessionKey, string $scope): void
{
    $_SESSION[$sessionKey] = ['count' => 0, 'time' => time()];
    if (PHP_SAPI !== 'cli') {
        $file = authRateLimitFile($scope, 'ip:' . resolveClientIp());
        if (is_file($file)) {
            @unlink($file);
        }
    }
}

function attemptAdminLogin(string $username, string $password): array
{
    $username = trim($username);
    if ($username === '' || $password === '') {
        return ['success' => false, 'message' => 'Please enter username and password.'];
    }

    $attemptsKey = 'login_attempts';
    if (isAuthRateLimited($attemptsKey, 'admin_login', 5, 12, 300)) {
        return ['success' => false, 'message' => 'Too many login attempts. Please try again in a few minutes.'];
    }

    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT `id`, `name`, `username`, `email`, `password`, `role`, `is_active`, `must_change_password`, `session_version` FROM `users` WHERE (LOWER(`username`) = LOWER(:u1) OR (`username` IS NULL AND LOWER(`email`) = LOWER(:u2))) AND `is_active` = 1 LIMIT 1');
    $stmt->execute([':u1' => $username, ':u2' => $username]);
    $row = $stmt->fetch();

    if ($row && password_verify($password, (string)$row['password'])) {
        $rehashNeeded = function_exists('accountPasswordNeedsRehash')
            ? accountPasswordNeedsRehash((string)$row['password'])
            : password_needs_rehash((string)$row['password'], PASSWORD_DEFAULT);
        if ($rehashNeeded) {
            $newHash = function_exists('hashAccountPassword') ? hashAccountPassword($password) : password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE `users` SET `password` = :pw WHERE `id` = :id')
                ->execute([':pw' => $newHash, ':id' => (int)$row['id']]);
        }
        $pdo->prepare('UPDATE `users` SET `last_login_at` = NOW() WHERE `id` = :id')
            ->execute([':id' => (int)$row['id']]);
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['admin_id']                   = (int)$row['id'];
        $_SESSION['admin_name']                 = (string)$row['name'];
        $_SESSION['admin_username']             = (string)($row['username'] ?: $row['email']);
        $_SESSION['admin_email']                = (string)$row['email'];
        $_SESSION['admin_role']                 = (string)$row['role'];
        $_SESSION['admin_session_version']      = (int)($row['session_version'] ?? 1);
        $_SESSION['admin_must_change_password'] = ((int)($row['must_change_password'] ?? 0) === 1);
        $_SESSION['last_activity']              = time();
        resetAuthFailures($attemptsKey, 'admin_login');
        rotateCsrfToken();
        if (function_exists('logAdminActivity')) {
            logAdminActivity('admin_login_success', 'user', (int)$row['id'], 'Administrator signed in.', (int)$row['id'], (string)$row['name']);
        }
        return ['success' => true, 'must_change_password' => ((int)($row['must_change_password'] ?? 0) === 1)];
    }

    recordAuthFailure($attemptsKey, 'admin_login', 300);
    if (function_exists('logAdminActivity')) {
        logAdminActivity('admin_login_failed', 'user', null, 'Failed administrator sign-in attempt for identifier: ' . mb_substr($username, 0, 80), null, $username);
    }
    return ['success' => false, 'message' => 'Invalid username or password.'];
}

function logoutAdmin(): void
{
    if (function_exists('revokeAllDelegatedContextsForAdminSession')) {
        revokeAllDelegatedContextsForAdminSession();
    }
    unset(
        $_SESSION['admin_id'],
        $_SESSION['admin_name'],
        $_SESSION['admin_username'],
        $_SESSION['admin_email'],
        $_SESSION['admin_role'],
        $_SESSION['admin_session_version'],
        $_SESSION['admin_must_change_password'],
        $_SESSION['last_activity'],
        $_SESSION['inst_admin_contexts']
    );
    if (
        empty($_SESSION['student_account_id'])
        && empty($_SESSION['institute_account_id'])
        && PHP_SAPI !== 'cli'
        && session_status() === PHP_SESSION_ACTIVE
    ) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool)$params['secure'],
                (bool)$params['httponly']
            );
        }
        session_destroy();
    }
}

function hasAnyAdminAccount(): bool
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `users` WHERE `role` = 'admin'");
    $stmt->execute();
    return (int)$stmt->fetchColumn() > 0;
}

/**
 * Check whether first-time administrator setup is enabled and ready in .env.
 * Logs configuration issues privately without exposing internal env names publicly.
 */
function isSetupAvailable(): array
{
    if (hasAnyAdminAccount()) {
        return ['allowed' => false, 'reason' => 'locked', 'message' => 'An administrator account has already been configured. First-time setup is locked.'];
    }
    if (!defined('APP_SETUP_ENABLED') || !APP_SETUP_ENABLED) {
        logAppError('First-time setup requested while APP_SETUP_ENABLED is false.', 'error');
        return ['allowed' => false, 'reason' => 'disabled', 'message' => 'Administrator setup is currently disabled. Please contact the system administrator.'];
    }
    if (!defined('APP_SETUP_SECRET') || APP_SETUP_SECRET === '') {
        logAppError('First-time setup requested while APP_SETUP_SECRET is empty or missing.', 'error');
        return ['allowed' => false, 'reason' => 'no_secret', 'message' => 'Administrator setup is not configured. Please contact the system administrator.'];
    }
    return ['allowed' => true, 'reason' => '', 'message' => ''];
}

function verifySetupSecret(string $provided): bool
{
    $provided = trim($provided);
    if ($provided === '' || !defined('APP_SETUP_ENABLED') || !APP_SETUP_ENABLED) {
        return false;
    }
    $expected = defined('APP_SETUP_SECRET') ? (string)APP_SETUP_SECRET : '';
    if ($expected === '') {
        return false;
    }
    return hash_equals($expected, $provided);
}

function createInitialAdmin(string $name, string $email, string $password, string $setupSecret): array
{
    $attemptsKey = 'setup_attempts';
    if (isAuthRateLimited($attemptsKey, 'admin_setup', 5, 10, 300)) {
        return ['success' => false, 'message' => 'Too many setup attempts. Please try again in a few minutes.'];
    }

    $availability = isSetupAvailable();
    if (!$availability['allowed']) {
        return [
            'success' => false,
            'message' => $availability['message'],
            'locked'  => $availability['reason'] === 'locked' || $availability['reason'] === 'disabled',
        ];
    }

    if (!verifySetupSecret($setupSecret)) {
        recordAuthFailure($attemptsKey, 'admin_setup', 300);
        return ['success' => false, 'message' => 'Invalid installation setup token.'];
    }

    $name  = normalizeText($name, 255);
    $email = trim($email);

    if ($name === '' || !validateEmail($email)) {
        return ['success' => false, 'message' => 'Valid administrator name and email are required.'];
    }
    if (strlen($password) < 8) {
        return ['success' => false, 'message' => 'Password must be at least 8 characters long.'];
    }

    $result = ['success' => false, 'message' => 'Unable to create administrator.'];
    withInitializationLock(static function () use ($name, $email, $password, $attemptsKey, &$result): void {
        $pdo = getPdo();
        $pdo->beginTransaction();
        try {
            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM `users` WHERE `role` = 'admin' FOR UPDATE");
            $cntStmt->execute();
            if ((int)$cntStmt->fetchColumn() > 0) {
                $pdo->rollBack();
                $result = ['success' => false, 'message' => 'An administrator account already exists.', 'locked' => true];
                return;
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO `users` (`name`, `email`, `password`, `role`, `is_active`) VALUES (:name, :email, :password, 'admin', 1)");
            $stmt->execute([
                ':name'     => $name,
                ':email'    => $email,
                ':password' => $hash,
            ]);
            $pdo->commit();

            resetAuthFailures($attemptsKey, 'admin_setup');
            $newAdminId = (int)$pdo->lastInsertId();
            if (function_exists('logAdminActivity')) {
                logAdminActivity('admin_setup_completed', 'user', $newAdminId, 'Primary administrator account initialized.', $newAdminId, $name);
            }
            $result = ['success' => true];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            logAppError('Initial admin creation failed: ' . $e->getMessage());
            $result = ['success' => false, 'message' => 'Unable to create administrator account (email may already exist).'];
        }
    });

    return $result;
}
