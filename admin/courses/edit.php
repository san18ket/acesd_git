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
$existingLmsModules = function_exists('getCourseOutlineTree') ? getCourseOutlineTree($id, false) : [];

$initialForm = [
    'course_code'       => (string)$course['course_code'],
    'title'             => (string)$course['title'],
    'category_id'       => !empty($course['category_id']) ? (string)$course['category_id'] : '',
    'short_description' => (string)$course['short_description'],
    'full_syllabus'     => (string)($course['full_syllabus'] ?? ''),
    'duration'          => (string)$course['duration'],
    'eligibility'       => (string)($course['eligibility'] ?? ''),
    'display_order'     => (string)$course['display_order'],
    'status'            => (string)$course['status'],
    'start_date'        => (string)($course['start_date'] ?? ''),
    'original_price'    => (string)($course['original_price'] ?? ''),
    'discount_price'    => (string)($course['discount_price'] ?? ''),
    'includes'          => is_array($course['includes']) ? $course['includes'] : [],
    'roadmap'           => is_array($course['roadmap'] ?? null) ? $course['roadmap'] : [],
    'lms_modules'       => [],
];

$state = handleCourseFormRequest($id, $initialForm);
$form  = $state['form'];
$error = $state['error'];

include __DIR__ . '/form.php';
