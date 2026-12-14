<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$isEdit = false;
$id     = 0;
$course = null;
$currentThumbUrl = '';

$initialForm = [
    'course_code'       => '',
    'title'             => '',
    'category_id'       => '',
    'short_description' => '',
    'full_syllabus'     => '',
    'duration'          => '',
    'eligibility'       => '',
    'display_order'     => '0',
    'status'            => '1',
    'start_date'        => '',
    'original_price'    => '',
    'discount_price'    => '',
    'includes'          => [''],
    'roadmap'           => [],
    'lms_modules'       => [],
];

$state = handleCourseFormRequest(0, $initialForm);
$form  = $state['form'];
$error = $state['error'];

include __DIR__ . '/form.php';
