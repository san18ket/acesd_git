<?php
declare(strict_types=1);

/**
 * Isolated External Institute Admin Panel Authentication & Delegated Admin Access Context Guard.
 * Enforces:
 *   1. Separate authentication from main ACESD Admin & Student LMS portals
 *   2. Tab-independent delegated admin contexts via ?ctx=...
 *   3. Mandatory View Mode (read-only) mutation blocking when viewing via default admin access
 *   4. Forced first-login password change
 *   5. Active institute authorization status enforcement
 */
require_once __DIR__ . '/../../config/bootstrap.php';
require_once __DIR__ . '/../../includes/listing_ui.php';

if (!function_exists('instituteIsReadOnly')) {
    function instituteIsReadOnly(): bool
    {
        return defined('INSTITUTE_IS_DELEGATED') && INSTITUTE_IS_DELEGATED && INSTITUTE_ACCESS_MODE !== 'manage';
    }
}

if (!function_exists('instituteAssertWritable')) {
    function instituteAssertWritable(?string $redirectUrl = null): void
    {
        if (instituteIsReadOnly()) {
            $msg    = 'Read-only ACESD Administrator View Mode is active. Switch to Authorized Manage Mode to perform modifications.';
            $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
                || str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
            if ($isAjax) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $msg]);
                exit;
            }
            flashSet('inst_portal_err', $msg);
            header('Location: ' . ($redirectUrl ?? instituteUrl('index.php')));
            exit;
        }
    }
}

if (!function_exists('instituteCsrfField')) {
    function instituteCsrfField(): string
    {
        $html = csrfField();
        if (defined('INSTITUTE_ACTIVE_CONTEXT') && INSTITUTE_ACTIVE_CONTEXT !== '') {
            $html .= '<input type="hidden" name="ctx" value="' . e(INSTITUTE_ACTIVE_CONTEXT) . '" />';
        }
        return $html;
    }
}

if (!function_exists('renderInstitutePagination')) {
    function renderInstitutePagination(string $relPath, array $params, int $page, int $totalPages): string
    {
        if ($totalPages <= 1) {
            return '';
        }
        $base = instituteUrl($relPath);
        $sep  = str_contains($base, '?') ? '&' : '?';
        $html = '<nav class="mt-4 flex justify-center gap-1 no-print" aria-label="Pagination">';
        for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++) {
            $qs  = http_build_query(array_merge($params, ['page' => $p]));
            $cls = $p === $page ? 'btn-primary' : 'btn-outline-secondary';
            $html .= '<a href="' . e($base . $sep . $qs) . '" class="btn btn-sm ' . $cls . '">' . $p . '</a>';
        }
        $html .= '</nav>';
        return $html;
    }
}

$__ctxParam = trim((string)($_GET['ctx'] ?? $_POST['ctx'] ?? ''));

if ($__ctxParam !== '') {
    $__ctx = resolveDelegatedInstituteContext($__ctxParam);
    if (!$__ctx) {
        http_response_code(403);
        exit('Delegated ACESD Administrator Institute View session is invalid, expired, or has been terminated. Please re-open from the Main Admin Panel.');
    }

    if (!defined('INSTITUTE_ACTIVE_CONTEXT')) {
        define('INSTITUTE_ACTIVE_CONTEXT', $__ctxParam);
    }
    $__ctxMode = (string)($__ctx['access_mode'] ?? $__ctx['mode'] ?? 'view');
    define('INSTITUTE_IS_DELEGATED', true);
    define('INSTITUTE_ACCESS_MODE', ($__ctxMode === 'manage' ? 'manage' : 'view'));
    define('INSTITUTE_ADMIN_ID', (int)$__ctx['admin_id']);
    define('INSTITUTE_ADMIN_NAME', (string)($__ctx['admin_name'] ?? 'ACESD Admin'));
    define('INSTITUTE_CENTRE_ID', (int)$__ctx['centre_id']);
    define('INSTITUTE_ACCOUNT_ID', 0);

    $__instCentre = getCentreById(INSTITUTE_CENTRE_ID);
    if (!$__instCentre || ($__instCentre['ownership_type'] ?? '') !== 'external_partner') {
        http_response_code(404);
        exit('Target authorized training institute record not found.');
    }
    $__instUser = [
        'id'        => 0,
        'full_name' => INSTITUTE_ADMIN_NAME . ' (ACESD Admin)',
        'username'  => 'acesd_admin#' . INSTITUTE_ADMIN_ID,
        'email'     => '',
        'centre_id' => INSTITUTE_CENTRE_ID,
    ];
} else {
    $__accId = (int)($_SESSION['institute_account_id'] ?? 0);
    if ($__accId <= 0) {
        header('Location: ' . appUrl('institute/login.php'));
        exit;
    }

    // Idle session timeout (30 minutes)
    $__now  = time();
    $__last = (int)($_SESSION['institute_last_activity'] ?? 0);
    if ($__last > 0 && ($__now - $__last) > 1800) {
        logoutInstituteAccount();
        flashSet('inst_login_error', 'Your Institute Portal session expired due to inactivity. Please sign in again.');
        header('Location: ' . appUrl('institute/login.php'));
        exit;
    }
    $_SESSION['institute_last_activity'] = $__now;

    $__instUser = getInstituteAccountById($__accId);
    if (!$__instUser || (int)$__instUser['is_active'] !== 1) {
        logoutInstituteAccount();
        flashSet('inst_login_error', 'This Institute Portal account has been deactivated.');
        header('Location: ' . appUrl('institute/login.php'));
        exit;
    }

    // Immediate server-side session invalidation when credentials are reset or username changed
    $__instExpectedVer = (int)($__instUser['session_version'] ?? 1);
    if (isset($_SESSION['institute_session_version']) && (int)$_SESSION['institute_session_version'] !== $__instExpectedVer) {
        logoutInstituteAccount();
        if (function_exists('isJsonRequest') && isJsonRequest()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Your session ended because your account credentials were updated. Please sign in again.']);
            exit;
        }
        flashSet('inst_login_error', 'Your session ended because your account credentials were updated. Please sign in again.');
        header('Location: ' . appUrl('institute/login.php'));
        exit;
    }
    $_SESSION['institute_session_version'] = $__instExpectedVer;

    $__authSt = (string)($__instUser['auth_status'] ?? 'inactive');
    if ($__authSt !== 'active' || (int)($__instUser['centre_status'] ?? 0) !== 1 || ($__instUser['ownership_type'] ?? '') !== 'external_partner') {
        logoutInstituteAccount();
        flashSet('inst_login_error', 'Institute authorization is currently ' . ucfirst($__authSt) . '. Contact ACESD Administration.');
        header('Location: ' . appUrl('institute/login.php'));
        exit;
    }

    // Enforce mandatory password change on first login or after admin password reset
    $__curScript = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if ((int)$__instUser['must_change_password'] === 1 && !in_array($__curScript, ['change-password.php', 'logout.php'], true)) {
        if (function_exists('isJsonRequest') && isJsonRequest()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'You must change your temporary password before continuing.']);
            exit;
        }
        header('Location: ' . appUrl('institute/change-password.php'));
        exit;
    }

    define('INSTITUTE_IS_DELEGATED', false);
    define('INSTITUTE_ACCESS_MODE', 'manage');
    define('INSTITUTE_ADMIN_ID', 0);
    define('INSTITUTE_ADMIN_NAME', '');
    define('INSTITUTE_CENTRE_ID', (int)$__instUser['centre_id']);
    define('INSTITUTE_ACCOUNT_ID', (int)$__instUser['id']);

    $__instCentre = getCentreById(INSTITUTE_CENTRE_ID);
}

// Block all mutating POST requests in Read-Only Delegated View Mode before any handler runs
$__scriptName = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && instituteIsReadOnly()
    && !in_array($__scriptName, ['exit-admin-access.php', 'switch-mode.php'], true)
) {
    instituteAssertWritable();
}
