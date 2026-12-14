<?php
$requiredPermission = 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    flashSet('centres_error', 'Security token expired. Please try again.');
    redirect('index.php');
}

$id        = (int)($_POST['id'] ?? 0);
$permanent = (($_POST['mode'] ?? 'delete') === 'delete');
$res       = deleteOrDeactivateCentre($id, $permanent);

flashSet($res['success'] ? 'centres_success' : 'centres_error', $res['message'] ?? 'Operation completed.');
redirect('index.php');
