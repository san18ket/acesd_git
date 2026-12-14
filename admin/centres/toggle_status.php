<?php
$requiredPermission = 'centres_manage';
require_once __DIR__ . '/../includes/auth_check.php';

handleStatusToggleEndpoint(
    'getCentreById',
    'toggleCentreStatus',
    'Location not found.',
    'Location status updated.',
    'centres'
);
