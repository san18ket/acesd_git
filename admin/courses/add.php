<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$isEdit          = false;
$id              = 0;
$course          = null;
$currentThumbUrl = '';

$initialForm = [
    'course_code'       => '',
    'title'             => '',
    'category_id'       => '',
    'short_description' => '',
    'full_syllabus'     => '',
    'syllabus_mode'     => 'visual',
    'syllabus_modules'  => [],
    'duration'          => '',
    'eligibility'       => '',
    'display_order'     => '0',
    'status'            => '1',
    'start_date'        => '',
    'original_price'    => '',
    'discount_price'    => '',
    'show_fees'         => '1',
    'includes'          => [''],
    'roadmap'           => [],
    'lms_modules'       => [],
];

$state            = handleCourseFormRequest(0, $initialForm);
$form             = $state['form'];
$error            = $state['error'];
$errors           = $state['errors'] ?? [];
$fieldErrors      = $state['field_errors'] ?? [];
$errorStep        = (int)($state['error_step'] ?? 1);
$hadUploadAttempt = !empty($state['had_upload_attempt']);

include __DIR__ . '/form.php';
