<?php
declare(strict_types=1);

if (!defined('ACESD_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}
/**
 * Admin Layout Header (Sidebar + Overlay + Navbar Shell)
 * Referenced by PDF directory structure (admin/includes/header.php).
 */
include __DIR__ . '/sidebar.php';
echo '<div class="overlay" id="overlay"></div>';
echo '<div class="main-content" id="mainContent">';
include __DIR__ . '/navbar.php';
