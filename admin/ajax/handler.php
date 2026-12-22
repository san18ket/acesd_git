<?php
$requiredPermission = 'content_manage';
require_once __DIR__ . '/../includes/auth_check.php';

header('Content-Type: application/json; charset=utf-8');

$action = trim((string)($_POST['action'] ?? ''));
$allowlist = [
    'toggle_gallery',
    'delete_gallery',
    'edit_gallery',
    'toggle_course',
    'delete_course',
    'toggle_centre',
    'delete_student',
    'delete_student_inquiry',
    'delete_institute_inquiry',
    'mark_student_certified',
    'revoke_certificate',
    'get_student_courses',
    'update_course_identifiers',
];

if (!in_array($action, $allowlist, true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
    exit;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Security token expired. Please refresh and try again.']);
    exit;
}

$permissionMap = [
    'toggle_gallery'            => 'gallery_manage',
    'delete_gallery'            => 'gallery_manage',
    'edit_gallery'              => 'gallery_manage',
    'toggle_course'             => 'courses_manage',
    'delete_course'             => 'courses_manage',
    'toggle_centre'             => 'centres_manage',
    'delete_student'            => 'students_manage',
    'delete_student_inquiry'    => 'students_manage',
    'delete_institute_inquiry'  => 'institute_applications_manage',
    'mark_student_certified'    => 'students_certify',
    'revoke_certificate'        => 'students_certify',
    'get_student_courses'       => 'students_view',
    'update_course_identifiers' => 'students_manage',
];

$requiredPerm = $permissionMap[$action] ?? 'content_manage';
if (!userCanAccess($requiredPerm)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
    exit;
}

switch ($action) {
    case 'toggle_gallery':
        $id     = (int)($_POST['id'] ?? 0);
        $status = (int)($_POST['status'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid gallery image']);
            exit;
        }
        echo json_encode(['success' => toggleGalleryStatus($id, $status)]);
        exit;

    case 'delete_gallery':
        $id    = (int)($_POST['id'] ?? 0);
        $actor = currentAdminDeleteActor();
        $auth  = canDeleteRecord('gallery', $actor, $id);
        if (!$auth['allowed']) {
            logDeniedDeletionAttempt('gallery', $id, $auth['reason'], $actor);
            http_response_code($auth['code']);
            echo json_encode(['success' => false, 'message' => $auth['reason']]);
            exit;
        }
        $ok = deleteGalleryImage($id);
        if ($ok) {
            logAdminActivity('gallery_deleted', 'gallery', $id, "Deleted gallery image #{$id}.");
        }
        echo json_encode(['success' => $ok]);
        exit;

    case 'edit_gallery':
        $id      = (int)($_POST['id'] ?? 0);
        $caption = trim((string)($_POST['caption'] ?? ''));
        if ($id <= 0 || $caption === '') {
            echo json_encode(['success' => false, 'message' => 'Caption is required']);
            exit;
        }
        echo json_encode(['success' => updateGalleryImage($id, $caption)]);
        exit;

    case 'toggle_course':
        $id     = (int)($_POST['id'] ?? 0);
        $status = (int)($_POST['status'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid course']);
            exit;
        }
        $ok = toggleCourseStatus($id, $status);
        if ($ok) {
            logAdminActivity('course_status_changed', 'course', $id, 'Course status set to ' . ($status ? 'published' : 'draft'));
        }
        echo json_encode(['success' => $ok]);
        exit;

    case 'delete_course':
        $id    = (int)($_POST['id'] ?? 0);
        $actor = currentAdminDeleteActor();
        $auth  = canDeleteRecord('courses', $actor, $id);
        if (!$auth['allowed']) {
            logDeniedDeletionAttempt('courses', $id, $auth['reason'], $actor);
            http_response_code($auth['code']);
            echo json_encode(['success' => false, 'message' => $auth['reason']]);
            exit;
        }
        $res = deleteOrArchiveCourse($id);
        if (!empty($res['success'])) {
            logAdminActivity('course_deleted_or_archived', 'course', $id, (string)($res['message'] ?? 'Course archived or deleted.'));
        }
        echo json_encode($res);
        exit;

    case 'toggle_centre':
        $id     = (int)($_POST['id'] ?? 0);
        $status = (int)($_POST['status'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid location']);
            exit;
        }
        echo json_encode(['success' => toggleCentreStatus($id, $status)]);
        exit;

    case 'delete_student':
        $id    = (int)($_POST['id'] ?? 0);
        $actor = currentAdminDeleteActor();
        $auth  = canDeleteRecord('students', $actor, $id);
        if (!$auth['allowed']) {
            logDeniedDeletionAttempt('students', $id, $auth['reason'], $actor);
            http_response_code($auth['code']);
            echo json_encode(['success' => false, 'message' => $auth['reason']]);
            exit;
        }
        $res = deleteStudent($id);
        if (!empty($res['success'])) {
            logAdminActivity('student_deleted', 'student', $id, "Deleted student #{$id}.");
        }
        echo json_encode($res);
        exit;

    case 'delete_student_inquiry':
        $id    = (int)($_POST['id'] ?? 0);
        $actor = currentAdminDeleteActor();
        $auth  = canDeleteRecord('student_inquiries', $actor, $id);
        if (!$auth['allowed']) {
            logDeniedDeletionAttempt('student_inquiries', $id, $auth['reason'], $actor);
            http_response_code($auth['code']);
            echo json_encode(['success' => false, 'message' => $auth['reason']]);
            exit;
        }
        $res = deleteStudentInquiry($id, (int)($_SESSION['admin_id'] ?? 0), 0);
        echo json_encode($res);
        exit;

    case 'delete_institute_inquiry':
        $id    = (int)($_POST['id'] ?? 0);
        $actor = currentAdminDeleteActor();
        $auth  = canDeleteRecord('institute_inquiries', $actor, $id);
        if (!$auth['allowed']) {
            logDeniedDeletionAttempt('institute_inquiries', $id, $auth['reason'], $actor);
            http_response_code($auth['code']);
            echo json_encode(['success' => false, 'message' => $auth['reason']]);
            exit;
        }
        $res = deleteInstituteInquiry($id, (int)($_SESSION['admin_id'] ?? 0));
        echo json_encode($res);
        exit;

    case 'mark_student_certified':
        echo json_encode([
            'success' => false,
            'message' => 'Bulk legacy certification bypass is disabled. Issue certificates per course via Certificate Requests (after payment & verification) or verified direct enrollment.',
        ]);
        exit;

    case 'revoke_certificate':
        $certId = trim((string)($_POST['certificate_id'] ?? ''));
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($certId === '') {
            echo json_encode(['success' => false, 'message' => 'Invalid certificate']);
            exit;
        }
        $ok = revokeCertificateByCode($certId, (int)($_SESSION['admin_id'] ?? 0), $reason);
        echo json_encode(['success' => $ok]);
        exit;

    case 'get_student_courses':
        $studentId = (int)($_POST['student_id'] ?? 0);
        if ($studentId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid student']);
            exit;
        }
        echo json_encode(['success' => true, 'courses' => getStudentCoursesCertStatus($studentId)]);
        exit;

    case 'update_course_identifiers':
        $studentId = (int)($_POST['student_id'] ?? 0);
        $courseId  = (int)($_POST['course_id'] ?? 0);
        $regNo     = trim((string)($_POST['registration_no'] ?? ''));
        $enrollNo  = trim((string)($_POST['enrollment_no'] ?? ''));
        echo json_encode(updateStudentCourseIdentifiers($studentId, $courseId, $regNo, $enrollNo));
        exit;
}
