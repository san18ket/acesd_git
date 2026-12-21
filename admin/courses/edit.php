<?php
$requiredPermission = 'courses_manage';
require_once __DIR__ . '/../includes/auth_check.php';

$id     = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$course = getCourseById($id);
if (!$course) {
    flashSet('courses_error', 'Course not found.');
    redirect('index.php');
}

$isEdit             = true;
$currentThumbUrl    = !empty($course['thumbnail_path']) ? resolveUploadUrl('courses_thumbnails', (string)$course['thumbnail_path']) : '';
$existingLmsModules = [];
$rawExistingSyl     = (string)($course['full_syllabus'] ?? '');
$parsedExistingSyl  = function_exists('parseSyllabusToModules')
    ? parseSyllabusToModules($rawExistingSyl)
    : ['convertible' => ($rawExistingSyl === ''), 'modules' => [], 'raw' => $rawExistingSyl];

$initialForm = [
    'course_code'       => (string)$course['course_code'],
    'title'             => (string)$course['title'],
    'category_id'       => !empty($course['category_id']) ? (string)$course['category_id'] : '',
    'short_description' => (string)$course['short_description'],
    'full_syllabus'     => $rawExistingSyl,
    'syllabus_mode'     => !empty($parsedExistingSyl['convertible']) ? 'visual' : 'text',
    'syllabus_modules'  => (array)($parsedExistingSyl['modules'] ?? []),
    'duration'          => (string)$course['duration'],
    'eligibility'       => (string)($course['eligibility'] ?? ''),
    'display_order'     => (string)$course['display_order'],
    'status'            => (string)$course['status'],
    'start_date'        => (string)($course['start_date'] ?? ''),
    'original_price'    => (string)($course['original_price'] ?? ''),
    'discount_price'    => (string)($course['discount_price'] ?? ''),
    'show_fees'         => (string)($course['show_fees'] ?? '1'),
    'includes'          => is_array($course['includes']) ? $course['includes'] : [],
    'roadmap'           => is_array($course['roadmap'] ?? null) ? $course['roadmap'] : [],
    'lms_modules'       => [],
];

$state            = handleCourseFormRequest($id, $initialForm);
$form             = $state['form'];
$error            = $state['error'];
$errors           = $state['errors'] ?? [];
$fieldErrors      = $state['field_errors'] ?? [];
$errorStep        = (int)($state['error_step'] ?? 1);
$hadUploadAttempt = !empty($state['had_upload_attempt']);

include __DIR__ . '/form.php';
