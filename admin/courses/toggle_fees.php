<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

handleStatusToggleEndpoint(
    'getCourseById',
    'toggleCourseFees',
    'Course not found.',
    'Course card fee visibility updated.',
    'courses'
);
