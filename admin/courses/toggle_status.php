<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

handleStatusToggleEndpoint(
    'getCourseById',
    'toggleCourseStatus',
    'Course not found.',
    'Course status updated.',
    'courses'
);
