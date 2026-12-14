<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(appUrl('login.php'));
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $_SESSION['login_error'] = 'Security token expired. Please refresh and try again.';
    redirect(appUrl('login.php'));
}

$username = (string)($_POST['username'] ?? '');
$password = (string)($_POST['password'] ?? '');

$res = attemptAdminLogin($username, $password);
if ($res['success']) {
    redirect(adminUrl('index.php'));
}

$_SESSION['login_error'] = $res['message'] ?? 'Invalid username or password.';
redirect(appUrl('login.php'));
