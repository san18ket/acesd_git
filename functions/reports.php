<?php
declare(strict_types=1);

/**
 * Dashboard Metrics, Operational Reports & Safe CSV Export (Phase 14)
 * Strictly separates sandbox transactions (is_sandbox = 1) from real revenue.
 */

function getAdminDashboardMetrics(): array
{
    $pdo = getPdo();

    $row = static function (string $sql) use ($pdo): array {
        $stmt = $pdo->query($sql);
        $data = $stmt ? $stmt->fetch() : false;
        return is_array($data) ? $data : [];
    };

    $stu = $row('
        SELECT COUNT(*) AS total,
               SUM(CASE WHEN `status` = "certified" THEN 1 ELSE 0 END) AS certified,
               SUM(CASE WHEN `status` = "enrolled" THEN 1 ELSE 0 END) AS enrolled
        FROM `students`
    ');

    $sa = $row('
        SELECT COUNT(*) AS total,
               SUM(CASE WHEN `status` = "active" THEN 1 ELSE 0 END) AS active_count,
               SUM(CASE WHEN `status` = "pending_verification" THEN 1 ELSE 0 END) AS pending_count,
               SUM(CASE WHEN `status` = "suspended" THEN 1 ELSE 0 END) AS suspended_count
        FROM `student_accounts`
    ');

    $courses = $row('
        SELECT COUNT(*) AS total,
               SUM(CASE WHEN `status` = 1 THEN 1 ELSE 0 END) AS published
        FROM `courses`
    ');

    $centres = $row('
        SELECT COUNT(*) AS total,
               SUM(CASE WHEN `status` = 1 THEN 1 ELSE 0 END) AS active_count
        FROM `centres`
    ');

    $inquiries = $row('
        SELECT COUNT(*) AS total,
               SUM(CASE WHEN `status` = "pending" THEN 1 ELSE 0 END) AS pending_count
        FROM `student_inquiries`
    ');

    $certs = $row('
        SELECT COUNT(*) AS total,
               SUM(CASE WHEN `status` = "valid" THEN 1 ELSE 0 END) AS valid_count,
               SUM(CASE WHEN `status` = "revoked" THEN 1 ELSE 0 END) AS revoked_count
        FROM `certificates`
    ');

    $enrollments = $row('
        SELECT COUNT(*) AS total,
               SUM(CASE WHEN `status` = "active" THEN 1 ELSE 0 END) AS active_count,
               SUM(CASE WHEN `status` = "suspended" THEN 1 ELSE 0 END) AS suspended_count,
               SUM(CASE WHEN `status` = "revoked" THEN 1 ELSE 0 END) AS revoked_count
        FROM `student_courses`
    ');

    $lms = $row('
        SELECT
            (SELECT COUNT(*) FROM `course_modules` WHERE `status` = "published") AS modules_published,
            (SELECT COUNT(*) FROM `course_lessons` WHERE `status` = "published") AS lessons_published,
            (SELECT COUNT(*) FROM `course_resources` WHERE `status` = "active") AS resources_active,
            (SELECT COUNT(*) FROM `student_lesson_progress` WHERE `status` = "completed") AS lessons_completed_events
    ');

    $orders = $row('
        SELECT
            SUM(CASE WHEN `is_sandbox` = 1 THEN 1 ELSE 0 END) AS sandbox_total,
            SUM(CASE WHEN `is_sandbox` = 1 AND `status` = "paid" THEN 1 ELSE 0 END) AS sandbox_paid,
            COALESCE(SUM(CASE WHEN `is_sandbox` = 1 AND `status` = "paid" THEN `total_amount` ELSE 0 END), 0) AS sandbox_amount_total,
            SUM(CASE WHEN `is_sandbox` = 0 AND `status` = "paid" THEN 1 ELSE 0 END) AS real_paid,
            COALESCE(SUM(CASE WHEN `is_sandbox` = 0 AND `status` = "paid" THEN `total_amount` ELSE 0 END), 0) AS real_amount_total
        FROM `orders`
    ');

    $recentLogs = [];
    if (function_exists('listAdminActivityLogs')) {
        $logsRes = listAdminActivityLogs([], 1, 6);
        $recentLogs = $logsRes['rows'] ?? [];
    }

    return [
        'students_total'           => (int)($stu['total'] ?? 0),
        'students_certified'       => (int)($stu['certified'] ?? 0),
        'students_enrolled'        => (int)($stu['enrolled'] ?? 0),
        'student_accounts_total'   => (int)($sa['total'] ?? 0),
        'student_accounts_active'  => (int)($sa['active_count'] ?? 0),
        'student_accounts_pending' => (int)($sa['pending_count'] ?? 0),
        'student_accounts_suspended' => (int)($sa['suspended_count'] ?? 0),
        'courses_total'            => (int)($courses['total'] ?? 0),
        'courses_published'        => (int)($courses['published'] ?? 0),
        'centres_total'            => (int)($centres['total'] ?? 0),
        'centres_active'           => (int)($centres['active_count'] ?? 0),
        'inquiries_total'          => (int)($inquiries['total'] ?? 0),
        'inquiries_pending'        => (int)($inquiries['pending_count'] ?? 0),
        'certificates_total'       => (int)($certs['total'] ?? 0),
        'certificates_valid'       => (int)($certs['valid_count'] ?? 0),
        'certificates_revoked'     => (int)($certs['revoked_count'] ?? 0),
        'enrollments_total'        => (int)($enrollments['total'] ?? 0),
        'enrollments_active'       => (int)($enrollments['active_count'] ?? 0),
        'enrollments_suspended'    => (int)($enrollments['suspended_count'] ?? 0),
        'enrollments_revoked'      => (int)($enrollments['revoked_count'] ?? 0),
        'lms_modules_published'    => (int)($lms['modules_published'] ?? 0),
        'lms_lessons_published'    => (int)($lms['lessons_published'] ?? 0),
        'lms_resources_active'     => (int)($lms['resources_active'] ?? 0),
        'lessons_completed_events' => (int)($lms['lessons_completed_events'] ?? 0),
        'sandbox_orders_total'     => (int)($orders['sandbox_total'] ?? 0),
        'sandbox_orders_paid'      => (int)($orders['sandbox_paid'] ?? 0),
        'sandbox_amount_total'     => number_format((float)($orders['sandbox_amount_total'] ?? 0), 2, '.', ''),
        'real_orders_paid'         => (int)($orders['real_paid'] ?? 0),
        'real_amount_total'        => number_format((float)($orders['real_amount_total'] ?? 0), 2, '.', ''),
        'recent_activity_logs'     => $recentLogs,
    ];
}

function getAllowedReportTypes(): array
{
    return [
        'institute_summary'    => 'Institute Summary Report',
        'institute_students'   => 'Institute-wise Student Report',
        'registration_sources' => 'Registration Source Report',
        'enrollments'          => 'Course Enrollment Report',
        'training_completion'  => 'Training Completion Report',
        'certificates'         => 'Certification Report',
        'certificate_requests' => 'Certificate Request Report',
        'institute_payments'   => 'Institute Payment Report',
        'outstanding_fees'     => 'Outstanding Fee Report',
        'monthly_growth'       => 'Monthly Growth Report',
        'students'             => 'Students Directory',
        'orders'               => 'Purchase Orders (Sandbox & Live)',
        'payments'             => 'LMS Payment Attempts (Sandbox & Live)',
        'progress'             => 'Learning Progress',
        'courses'              => 'Courses Catalogue',
        'centres'              => 'Authorized Centres',
    ];
}

function getInstituteAllowedReportTypes(): array
{
    return [
        'institute_students'   => 'Student Enrollment Report',
        'registration_sources' => 'Registration Source Breakdown',
        'training_completion'  => 'Training Completion Report',
        'certificate_requests' => 'Certificate Requests Report',
        'certificates'         => 'Issued Certificates Report',
        'institute_payments'   => 'Certification Payment Report',
        'outstanding_fees'     => 'Outstanding Certification Fees',
        'monthly_growth'       => 'Monthly Registration Growth',
    ];
}

function getReportDataset(string $reportType, array $filters = [], int $page = 1, int $limit = 25, bool $exportAll = false): array
{
    $allowed = getAllowedReportTypes();
    if (!isset($allowed[$reportType])) {
        $reportType = 'students';
    }

    $pdo      = getPdo();
    $page     = max(1, $page);
    $limit    = $exportAll ? 5000 : (in_array($limit, [10, 25, 50, 100], true) ? $limit : 25);
    $offset   = $exportAll ? 0 : ($page - 1) * $limit;

    $search   = trim((string)($filters['search'] ?? ''));
    $status   = trim((string)($filters['status'] ?? ''));
    $courseId = (int)($filters['course_id'] ?? 0);
    $centreId = (int)($filters['centre_id'] ?? 0);
    $scope    = trim((string)($filters['payment_scope'] ?? 'all'));
    $dateFrom = trim((string)($filters['date_from'] ?? ''));
    $dateTo   = trim((string)($filters['date_to'] ?? ''));

    $params    = [];
    $where     = ['1=1'];
    $columns   = [];
    $summary   = [];
    $selectSql = '';
    $fromSql   = '';
    $orderSql  = '';
    $groupSql  = '';
    $countExpr = 'COUNT(*)';

    switch ($reportType) {
        case 'institute_summary':
            $columns = ['Centre Code', 'Institute Name', 'City', 'State', 'Auth Status', 'Unique Students', 'Enrollments', 'Self Reg', 'Inst Reg', 'Completed', 'Certified', 'Pending Cert Reqs', 'Verified Payments (INR)', 'Outstanding Fees (INR)'];
            $fromSql = "
                FROM `centres` ce
                LEFT JOIN (
                    SELECT `centre_id`,
                           COUNT(DISTINCT `student_id`) AS uniq_stu,
                           COUNT(*) AS total_enr,
                           SUM(CASE WHEN COALESCE(`registration_source`, 'institute') = 'self' THEN 1 ELSE 0 END) AS self_cnt,
                           SUM(CASE WHEN COALESCE(`registration_source`, 'institute') = 'institute' THEN 1 ELSE 0 END) AS inst_cnt,
                           SUM(CASE WHEN `status` = 'completed' THEN 1 ELSE 0 END) AS comp_cnt,
                           SUM(CASE WHEN `certification_status` = 'certified' THEN 1 ELSE 0 END) AS cert_cnt
                    FROM `student_courses`
                    WHERE `centre_id` IS NOT NULL
                    GROUP BY `centre_id`
                ) sc_agg ON sc_agg.`centre_id` = ce.`id`
                LEFT JOIN (
                    SELECT `centre_id`,
                           SUM(CASE WHEN `status` IN ('pending','under_review','correction_required') THEN 1 ELSE 0 END) AS pend_req
                    FROM `certificate_requests`
                    GROUP BY `centre_id`
                ) cr_agg ON cr_agg.`centre_id` = ce.`id`
                LEFT JOIN (
                    SELECT `centre_id`, COALESCE(SUM(CASE WHEN `status` = 'verified' THEN `amount` ELSE 0 END), 0) AS ver_pay
                    FROM `institute_payments`
                    GROUP BY `centre_id`
                ) pay_agg ON pay_agg.`centre_id` = ce.`id`
                LEFT JOIN (
                    SELECT cr.`centre_id`, COALESCE(SUM(GREATEST(0, cr.`certification_fee` - COALESCE(vp.`paid`, 0))), 0) AS out_fee
                    FROM `certificate_requests` cr
                    LEFT JOIN (
                        SELECT ipa.`certificate_request_id`, SUM(ipa.`allocated_amount`) AS paid
                        FROM `institute_payment_allocations` ipa
                        INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
                        WHERE ip.`status` = 'verified'
                        GROUP BY ipa.`certificate_request_id`
                    ) vp ON vp.`certificate_request_id` = cr.`id`
                    WHERE cr.`status` != 'rejected' AND cr.`fee_waived` = 0
                    GROUP BY cr.`centre_id`
                ) out_agg ON out_agg.`centre_id` = ce.`id`
            ";
            $where[] = "ce.`centre_type` = 'authorised_centre'";
            if ($centreId > 0) {
                $where[] = 'ce.`id` = :cid_flt';
                $params[':cid_flt'] = $centreId;
            }
            if ($status !== '' && $status !== 'all') {
                $where[] = 'ce.`auth_status` = :st';
                $params[':st'] = $status;
            }
            if ($search !== '') {
                $where[] = '(ce.`centre_name` LIKE :s1 OR ce.`centre_code` LIKE :s2 OR ce.`city` LIKE :s3 OR ce.`state` LIKE :s4)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = '%' . $search . '%';
            }
            $selectSql = 'ce.`centre_code`, ce.`centre_name`, ce.`city`, ce.`state`, ce.`auth_status`, COALESCE(sc_agg.`uniq_stu`, 0) AS uniq_stu, COALESCE(sc_agg.`total_enr`, 0) AS total_enr, COALESCE(sc_agg.`self_cnt`, 0) AS self_cnt, COALESCE(sc_agg.`inst_cnt`, 0) AS inst_cnt, COALESCE(sc_agg.`comp_cnt`, 0) AS comp_cnt, COALESCE(sc_agg.`cert_cnt`, 0) AS cert_cnt, COALESCE(cr_agg.`pend_req`, 0) AS pend_req, FORMAT(COALESCE(pay_agg.`ver_pay`, 0), 2) AS ver_pay, FORMAT(COALESCE(out_agg.`out_fee`, 0), 2) AS out_fee';
            $orderSql = 'ce.`id` DESC';
            break;

        case 'institute_students':
            $columns = ['Student ID', 'Student Name', 'Mobile', 'Centre Code', 'Institute Name', 'Course', 'Reg Source', 'Training Status', 'Cert Status', 'Enrolled Date'];
            $fromSql = '
                FROM `student_courses` sc
                INNER JOIN `students` s ON s.`id` = sc.`student_id`
                INNER JOIN `courses` co ON co.`id` = sc.`course_id`
                LEFT JOIN `centres` ce ON ce.`id` = sc.`centre_id`
            ';
            if ($centreId > 0) {
                $where[] = 'sc.`centre_id` = :cid_flt';
                $params[':cid_flt'] = $centreId;
            }
            if ($courseId > 0) {
                $where[] = 'sc.`course_id` = :coid';
                $params[':coid'] = $courseId;
            }
            if ($status !== '' && $status !== 'all') {
                $where[] = 'sc.`status` = :st';
                $params[':st'] = $status;
            }
            if ($search !== '') {
                $where[] = '(s.`student_id` LIKE :s1 OR COALESCE(NULLIF(s.`full_name`, ""), s.`name`) LIKE :s2 OR COALESCE(ce.`centre_code`, "") LIKE :s3 OR COALESCE(ce.`centre_name`, "") LIKE :s4 OR COALESCE(NULLIF(co.`title`, ""), co.`name`) LIKE :s5)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = $params[':s5'] = '%' . $search . '%';
            }
            if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $where[] = 'DATE(sc.`created_at`) >= :df';
                $params[':df'] = $dateFrom;
            }
            if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $where[] = 'DATE(sc.`created_at`) <= :dt';
                $params[':dt'] = $dateTo;
            }
            $selectSql = 's.`student_id`, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS full_name, s.`mobile`, COALESCE(ce.`centre_code`, IF(UPPER(COALESCE(s.`source_system`, "")) = "ACETECH", "ACETECH", "DIRECT")) AS centre_code, COALESCE(ce.`centre_name`, IF(UPPER(COALESCE(s.`source_system`, "")) = "ACETECH", "ACETECH (Own Institute)", "ACESD Direct")) AS centre_name, COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_name, COALESCE(sc.`registration_source`, IF(UPPER(COALESCE(s.`source_system`, "")) = "ACETECH", "acetech", "legacy")) AS reg_source, sc.`status`, sc.`certification_status`, DATE_FORMAT(sc.`created_at`, "%Y-%m-%d") AS enrolled_date';
            $orderSql = 'sc.`id` DESC';
            break;

        case 'registration_sources':
            $columns = ['Registration Source', 'Total Enrollments', 'Unique Students', 'Active Enrollments', 'Completed Enrollments', 'Certified Enrollments'];
            $fromSql = '
                FROM (
                    SELECT
                        CASE
                            WHEN sc.`centre_id` IS NOT NULL AND COALESCE(sc.`registration_source`, "institute") = "self" THEN "Self Registration"
                            WHEN sc.`centre_id` IS NOT NULL AND COALESCE(sc.`registration_source`, "institute") = "institute" THEN "Institute Registration"
                            WHEN UPPER(COALESCE(s.`source_system`, "")) = "ACETECH" OR sc.`registration_source` = "acetech" THEN "ACETECH Transfer"
                            ELSE "Other / Legacy"
                        END AS src_label,
                        sc.`student_id`, sc.`status`, sc.`certification_status`, sc.`centre_id`, sc.`course_id`, sc.`created_at`
                    FROM `student_courses` sc
                    INNER JOIN `students` s ON s.`id` = sc.`student_id`
                    WHERE 1=1 ' . ($centreId > 0 ? 'AND sc.`centre_id` = :cid_flt ' : '') . ($courseId > 0 ? 'AND sc.`course_id` = :coid ' : '') . ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) ? 'AND DATE(sc.`created_at`) >= :df ' : '') . ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) ? 'AND DATE(sc.`created_at`) <= :dt ' : '') . '
                ) src_rows
            ';
            if ($centreId > 0) $params[':cid_flt'] = $centreId;
            if ($courseId > 0) $params[':coid'] = $courseId;
            if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) $params[':df'] = $dateFrom;
            if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) $params[':dt'] = $dateTo;
            $selectSql = 'src_rows.`src_label`, COUNT(*) AS total_enr, COUNT(DISTINCT src_rows.`student_id`) AS uniq_stu, SUM(CASE WHEN src_rows.`status` = "active" THEN 1 ELSE 0 END) AS active_cnt, SUM(CASE WHEN src_rows.`status` = "completed" THEN 1 ELSE 0 END) AS comp_cnt, SUM(CASE WHEN src_rows.`certification_status` = "certified" THEN 1 ELSE 0 END) AS cert_cnt';
            $groupSql  = 'GROUP BY src_rows.`src_label`';
            $countExpr = 'COUNT(DISTINCT src_rows.`src_label`)';
            $orderSql  = 'total_enr DESC';
            break;

        case 'training_completion':
            $columns = ['Student ID', 'Student Name', 'Centre Code', 'Institute', 'Course', 'Completion Date', 'Grade', 'Certification Status'];
            $fromSql = '
                FROM `student_courses` sc
                INNER JOIN `students` s ON s.`id` = sc.`student_id`
                INNER JOIN `courses` co ON co.`id` = sc.`course_id`
                LEFT JOIN `centres` ce ON ce.`id` = sc.`centre_id`
            ';
            $where[] = "sc.`status` = 'completed'";
            if ($centreId > 0) {
                $where[] = 'sc.`centre_id` = :cid_flt';
                $params[':cid_flt'] = $centreId;
            }
            if ($courseId > 0) {
                $where[] = 'sc.`course_id` = :coid';
                $params[':coid'] = $courseId;
            }
            if ($search !== '') {
                $where[] = '(s.`student_id` LIKE :s1 OR COALESCE(NULLIF(s.`full_name`, ""), s.`name`) LIKE :s2 OR COALESCE(ce.`centre_code`, "") LIKE :s3 OR COALESCE(NULLIF(co.`title`, ""), co.`name`) LIKE :s4)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = '%' . $search . '%';
            }
            if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $where[] = 'sc.`completed_at` >= :df';
                $params[':df'] = $dateFrom;
            }
            if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $where[] = 'sc.`completed_at` <= :dt';
                $params[':dt'] = $dateTo;
            }
            $selectSql = 's.`student_id`, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS full_name, COALESCE(ce.`centre_code`, "ACESD") AS centre_code, COALESCE(ce.`centre_name`, "Direct / ACETECH") AS centre_name, COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_name, COALESCE(sc.`completed_at`, "-") AS completed_at, COALESCE(sc.`completion_grade`, "-") AS grade, sc.`certification_status`';
            $orderSql = 'sc.`completed_at` DESC, sc.`id` DESC';
            break;

        case 'certificate_requests':
            $columns = ['Request No', 'Centre Code', 'Institute', 'Student ID', 'Student Name', 'Course', 'Completion Date', 'Fee (INR)', 'Payment Status', 'Request Status', 'Certificate ID'];
            $fromSql = '
                FROM `certificate_requests` cr
                INNER JOIN `centres` ce ON ce.`id` = cr.`centre_id`
                INNER JOIN `students` s ON s.`id` = cr.`student_id`
                INNER JOIN `courses` co ON co.`id` = cr.`course_id`
                LEFT JOIN `certificates` cert ON cert.`id` = cr.`certificate_id`
            ';
            if ($centreId > 0) {
                $where[] = 'cr.`centre_id` = :cid_flt';
                $params[':cid_flt'] = $centreId;
            }
            if ($courseId > 0) {
                $where[] = 'cr.`course_id` = :coid';
                $params[':coid'] = $courseId;
            }
            if ($status !== '' && $status !== 'all') {
                $where[] = 'cr.`status` = :st';
                $params[':st'] = $status;
            }
            if ($search !== '') {
                $where[] = '(cr.`request_no` LIKE :s1 OR ce.`centre_code` LIKE :s2 OR ce.`centre_name` LIKE :s3 OR s.`student_id` LIKE :s4 OR COALESCE(NULLIF(s.`full_name`, ""), s.`name`) LIKE :s5)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = $params[':s5'] = '%' . $search . '%';
            }
            if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $where[] = 'DATE(cr.`created_at`) >= :df';
                $params[':df'] = $dateFrom;
            }
            if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $where[] = 'DATE(cr.`created_at`) <= :dt';
                $params[':dt'] = $dateTo;
            }
            $selectSql = 'cr.`request_no`, ce.`centre_code`, ce.`centre_name`, s.`student_id`, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS full_name, COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_name, cr.`completion_date`, cr.`certification_fee`, cr.`payment_status`, cr.`status`, COALESCE(cert.`certificate_id`, "-") AS certificate_id';
            $orderSql = 'cr.`id` DESC';
            break;

        case 'institute_payments':
            $columns = ['Payment No', 'Receipt No', 'Centre Code', 'Institute Name', 'Method', 'Transaction Ref', 'Payment Date', 'Amount (INR)', 'Status', 'Verified At'];
            $fromSql = '
                FROM `institute_payments` ip
                INNER JOIN `centres` ce ON ce.`id` = ip.`centre_id`
            ';
            if ($centreId > 0) {
                $where[] = 'ip.`centre_id` = :cid_flt';
                $params[':cid_flt'] = $centreId;
            }
            if ($status !== '' && $status !== 'all') {
                $where[] = 'ip.`status` = :st';
                $params[':st'] = $status;
            }
            if ($search !== '') {
                $where[] = '(ip.`payment_no` LIKE :s1 OR COALESCE(ip.`receipt_no`, "") LIKE :s2 OR ip.`transaction_reference` LIKE :s3 OR ce.`centre_code` LIKE :s4 OR ce.`centre_name` LIKE :s5)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = $params[':s5'] = '%' . $search . '%';
            }
            if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $where[] = 'ip.`payment_date` >= :df';
                $params[':df'] = $dateFrom;
            }
            if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $where[] = 'ip.`payment_date` <= :dt';
                $params[':dt'] = $dateTo;
            }
            $selectSql = 'ip.`payment_no`, COALESCE(ip.`receipt_no`, "-") AS receipt_no, ce.`centre_code`, ce.`centre_name`, ip.`payment_method`, ip.`transaction_reference`, ip.`payment_date`, ip.`amount`, ip.`status`, COALESCE(DATE_FORMAT(ip.`verified_at`, "%Y-%m-%d %H:%i"), "-") AS verified_at';
            $orderSql = 'ip.`id` DESC';
            break;

        case 'outstanding_fees':
            $columns = ['Request No', 'Centre Code', 'Institute Name', 'Student ID', 'Student Name', 'Course', 'Total Fee (INR)', 'Verified Paid (INR)', 'Outstanding (INR)', 'Payment Status'];
            $fromSql = '
                FROM `certificate_requests` cr
                INNER JOIN `centres` ce ON ce.`id` = cr.`centre_id`
                INNER JOIN `students` s ON s.`id` = cr.`student_id`
                INNER JOIN `courses` co ON co.`id` = cr.`course_id`
                LEFT JOIN (
                    SELECT ipa.`certificate_request_id`, SUM(ipa.`allocated_amount`) AS paid_sum
                    FROM `institute_payment_allocations` ipa
                    INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
                    WHERE ip.`status` = "verified"
                    GROUP BY ipa.`certificate_request_id`
                ) vp ON vp.`certificate_request_id` = cr.`id`
            ';
            $where[] = "cr.`status` != 'rejected' AND cr.`fee_waived` = 0 AND (cr.`certification_fee` - cr.`waived_amount` - COALESCE(vp.`paid_sum`, 0)) > 0";
            if ($centreId > 0) {
                $where[] = 'cr.`centre_id` = :cid_flt';
                $params[':cid_flt'] = $centreId;
            }
            if ($courseId > 0) {
                $where[] = 'cr.`course_id` = :coid';
                $params[':coid'] = $courseId;
            }
            if ($search !== '') {
                $where[] = '(cr.`request_no` LIKE :s1 OR ce.`centre_code` LIKE :s2 OR ce.`centre_name` LIKE :s3 OR s.`student_id` LIKE :s4 OR COALESCE(NULLIF(s.`full_name`, ""), s.`name`) LIKE :s5)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = $params[':s5'] = '%' . $search . '%';
            }
            $selectSql = 'cr.`request_no`, ce.`centre_code`, ce.`centre_name`, s.`student_id`, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS full_name, COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_name, cr.`certification_fee`, FORMAT(COALESCE(vp.`paid_sum`, 0), 2) AS verified_paid, FORMAT(GREATEST(0, cr.`certification_fee` - cr.`waived_amount` - COALESCE(vp.`paid_sum`, 0)), 2) AS outstanding, cr.`payment_status`';
            $orderSql = 'cr.`id` DESC';
            break;

        case 'monthly_growth':
            $columns = ['Month (YYYY-MM)', 'New Enrollments', 'Self Registrations', 'Institute Registrations', 'Completed Trainings'];
            $fromSql = '
                FROM `student_courses` sc
            ';
            if ($centreId > 0) {
                $where[] = 'sc.`centre_id` = :cid_flt';
                $params[':cid_flt'] = $centreId;
            }
            if ($courseId > 0) {
                $where[] = 'sc.`course_id` = :coid';
                $params[':coid'] = $courseId;
            }
            if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $where[] = 'DATE(sc.`created_at`) >= :df';
                $params[':df'] = $dateFrom;
            }
            if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $where[] = 'DATE(sc.`created_at`) <= :dt';
                $params[':dt'] = $dateTo;
            }
            $selectSql = 'DATE_FORMAT(sc.`created_at`, "%Y-%m") AS ym, COUNT(*) AS new_enr, SUM(CASE WHEN sc.`registration_source` = "self" THEN 1 ELSE 0 END) AS self_reg, SUM(CASE WHEN sc.`registration_source` = "institute" THEN 1 ELSE 0 END) AS inst_reg, SUM(CASE WHEN sc.`status` = "completed" THEN 1 ELSE 0 END) AS comp_cnt';
            $groupSql  = 'GROUP BY DATE_FORMAT(sc.`created_at`, "%Y-%m")';
            $countExpr = 'COUNT(DISTINCT DATE_FORMAT(sc.`created_at`, "%Y-%m"))';
            $orderSql  = 'ym DESC';
            break;

        case 'enrollments':
            $columns = ['Student Code', 'Student Name', 'Course Code', 'Course Title', 'Source', 'Status', 'Certification', 'Order Ref', 'Created'];
            $fromSql = '
                FROM `student_courses` sc
                INNER JOIN `students` s ON s.`id` = sc.`student_id`
                INNER JOIN `courses` co ON co.`id` = sc.`course_id`
                LEFT JOIN `orders` o ON o.`id` = sc.`order_id`
            ';
            if ($search !== '') {
                $where[] = '(s.`full_name` LIKE :s1 OR s.`name` LIKE :s2 OR s.`student_id` LIKE :s3 OR co.`title` LIKE :s4 OR co.`name` LIKE :s5 OR co.`course_code` LIKE :s6)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = $params[':s5'] = $params[':s6'] = '%' . $search . '%';
            }
            if ($status !== '' && $status !== 'all') {
                $where[] = 'sc.`status` = :st';
                $params[':st'] = $status;
            }
            if ($courseId > 0) {
                $where[] = 'sc.`course_id` = :cid';
                $params[':cid'] = $courseId;
            }
            if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $where[] = 'DATE(sc.`created_at`) >= :df';
                $params[':df'] = $dateFrom;
            }
            if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $where[] = 'DATE(sc.`created_at`) <= :dt';
                $params[':dt'] = $dateTo;
            }
            $selectSql = 's.`student_id`, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS full_name, COALESCE(co.`course_code`, CONCAT("ACESD-", LPAD(co.`id`, 3, "0"))) AS course_code, COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_title, sc.`enrollment_source`, sc.`status`, sc.`certification_status`, COALESCE(o.`order_ref`, "-") AS order_ref, DATE_FORMAT(sc.`created_at`, "%Y-%m-%d %H:%i") AS created_at';
            $orderSql = 'sc.`id` DESC';
            break;

        case 'certificates':
            $columns = ['Certificate ID', 'Student Code', 'Student Name', 'Institute', 'Courses', 'Grade', 'Issue Date', 'Status'];
            $fromSql = '
                FROM `certificates` c
                INNER JOIN `students` s ON s.`id` = c.`student_id`
                LEFT JOIN `certificate_courses` cc ON cc.`certificate_id` = c.`id`
                LEFT JOIN `courses` co ON co.`id` = COALESCE(cc.`course_id`, c.`course_id`)
                LEFT JOIN `student_courses` sc ON sc.`student_id` = c.`student_id` AND sc.`course_id` = COALESCE(cc.`course_id`, c.`course_id`)
                LEFT JOIN `centres` ce ON ce.`id` = sc.`centre_id`
            ';
            if ($centreId > 0) {
                $where[] = 'sc.`centre_id` = :cid_flt';
                $params[':cid_flt'] = $centreId;
            }
            if ($search !== '') {
                $where[] = '(c.`certificate_id` LIKE :s1 OR s.`full_name` LIKE :s2 OR s.`name` LIKE :s3 OR s.`student_id` LIKE :s4 OR COALESCE(ce.`centre_code`, "") LIKE :s5)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = $params[':s5'] = '%' . $search . '%';
            }
            if ($status !== '' && $status !== 'all') {
                $where[] = 'c.`status` = :st';
                $params[':st'] = $status;
            }
            if ($courseId > 0) {
                $where[] = '(EXISTS (SELECT 1 FROM `certificate_courses` ccx WHERE ccx.`certificate_id` = c.`id` AND ccx.`course_id` = :cid) OR c.`course_id` = :cid2)';
                $params[':cid'] = $courseId;
                $params[':cid2'] = $courseId;
            }
            if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $where[] = 'c.`issue_date` >= :df';
                $params[':df'] = $dateFrom;
            }
            if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $where[] = 'c.`issue_date` <= :dt';
                $params[':dt'] = $dateTo;
            }
            $selectSql = 'c.`certificate_id`, s.`student_id`, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS full_name, COALESCE(MAX(ce.`centre_code`), IF(UPPER(COALESCE(s.`source_system`, "")) = "ACETECH", "ACETECH", "ACESD")) AS institute_code, COALESCE(GROUP_CONCAT(DISTINCT COALESCE(NULLIF(co.`title`, ""), co.`name`) ORDER BY COALESCE(NULLIF(co.`title`, ""), co.`name`) SEPARATOR ", "), "") AS courses, COALESCE(c.`grade`, "-") AS grade, c.`issue_date`, c.`status`';
            $countExpr = 'COUNT(DISTINCT c.`id`)';
            $groupSql  = 'GROUP BY c.`id`, s.`student_id`, s.`full_name`, s.`name`, s.`source_system`, c.`certificate_id`, c.`grade`, c.`issue_date`, c.`status`';
            $orderSql  = 'c.`id` DESC';
            break;

        case 'orders':
            $columns = ['Order Ref', 'Student Account', 'Student Name', 'Currency', 'Total', 'Mode', 'Status', 'Fulfilled At', 'Created'];
            $fromSql = '
                FROM `orders` o
                INNER JOIN `student_accounts` sa ON sa.`id` = o.`account_id`
                LEFT JOIN `students` s ON s.`id` = o.`student_id`
            ';
            if ($search !== '') {
                $where[] = '(o.`order_ref` LIKE :s1 OR sa.`full_name` LIKE :s2 OR sa.`email` LIKE :s3 OR COALESCE(s.`student_id`, "") LIKE :s4)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = '%' . $search . '%';
            }
            if ($status !== '' && $status !== 'all') {
                $where[] = 'o.`status` = :st';
                $params[':st'] = $status;
            }
            if ($scope === 'sandbox') {
                $where[] = 'o.`is_sandbox` = 1';
            } elseif ($scope === 'real') {
                $where[] = 'o.`is_sandbox` = 0';
            }
            if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $where[] = 'DATE(o.`created_at`) >= :df';
                $params[':df'] = $dateFrom;
            }
            if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $where[] = 'DATE(o.`created_at`) <= :dt';
                $params[':dt'] = $dateTo;
            }
            $selectSql = 'o.`order_ref`, sa.`account_code`, sa.`full_name`, o.`currency`, o.`total_amount`, CASE WHEN o.`is_sandbox` = 1 THEN "SANDBOX TEST" ELSE "LIVE" END AS environment_mode, o.`status`, COALESCE(DATE_FORMAT(o.`fulfilled_at`, "%Y-%m-%d %H:%i"), "-") AS fulfilled_at, DATE_FORMAT(o.`created_at`, "%Y-%m-%d %H:%i") AS created_at';
            $orderSql = 'o.`id` DESC';
            break;

        case 'payments':
            $columns = ['Transaction Ref', 'Order Ref', 'Student Name', 'Provider', 'Mode', 'Currency', 'Amount', 'Status', 'Created'];
            $fromSql = '
                FROM `payments` p
                INNER JOIN `orders` o ON o.`id` = p.`order_id`
                INNER JOIN `student_accounts` sa ON sa.`id` = p.`account_id`
            ';
            if ($search !== '') {
                $where[] = '(p.`transaction_ref` LIKE :s1 OR o.`order_ref` LIKE :s2 OR sa.`full_name` LIKE :s3 OR sa.`email` LIKE :s4)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = '%' . $search . '%';
            }
            if ($status !== '' && $status !== 'all') {
                $where[] = 'p.`status` = :st';
                $params[':st'] = $status;
            }
            if ($scope === 'sandbox') {
                $where[] = 'p.`is_sandbox` = 1';
            } elseif ($scope === 'real') {
                $where[] = 'p.`is_sandbox` = 0';
            }
            if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $where[] = 'DATE(p.`created_at`) >= :df';
                $params[':df'] = $dateFrom;
            }
            if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $where[] = 'DATE(p.`created_at`) <= :dt';
                $params[':dt'] = $dateTo;
            }
            $selectSql = 'p.`transaction_ref`, o.`order_ref`, sa.`full_name`, p.`provider`, CASE WHEN p.`is_sandbox` = 1 THEN "SANDBOX TEST" ELSE p.`payment_mode` END AS env_mode, p.`currency`, p.`amount`, p.`status`, DATE_FORMAT(p.`created_at`, "%Y-%m-%d %H:%i") AS created_at';
            $orderSql = 'p.`id` DESC';
            break;

        case 'progress':
            $columns = ['Student Code', 'Student Name', 'Account Code', 'Course Code', 'Course Title', 'Completed Req', 'Total Req', 'Progress %', 'Last Activity'];
            $fromSql = '
                FROM `student_courses` sc
                INNER JOIN `students` s ON s.`id` = sc.`student_id`
                INNER JOIN `courses` co ON co.`id` = sc.`course_id`
                LEFT JOIN `student_accounts` sa ON sa.`student_id` = s.`id`
                LEFT JOIN (
                    SELECT cm.`course_id`, COUNT(cl.`id`) AS required_count
                    FROM `course_modules` cm
                    INNER JOIN `course_lessons` cl ON cl.`module_id` = cm.`id`
                    WHERE cm.`status` = "published" AND cl.`status` = "published" AND cl.`is_required` = 1
                    GROUP BY cm.`course_id`
                ) req_agg ON req_agg.`course_id` = sc.`course_id`
                LEFT JOIN (
                    SELECT slp.`account_id`, slp.`course_id`,
                           SUM(CASE WHEN slp.`status` = "completed" AND cm.`status` = "published" AND cl.`status` = "published" AND cl.`is_required` = 1 THEN 1 ELSE 0 END) AS completed_count,
                           MAX(slp.`last_accessed_at`) AS last_activity_at
                    FROM `student_lesson_progress` slp
                    INNER JOIN `course_lessons` cl ON cl.`id` = slp.`lesson_id`
                    INNER JOIN `course_modules` cm ON cm.`id` = cl.`module_id`
                    GROUP BY slp.`account_id`, slp.`course_id`
                ) prog_agg ON prog_agg.`account_id` = sa.`id` AND prog_agg.`course_id` = sc.`course_id`
            ';
            if ($search !== '') {
                $where[] = '(s.`full_name` LIKE :s1 OR s.`name` LIKE :s2 OR s.`student_id` LIKE :s3 OR co.`title` LIKE :s4 OR co.`name` LIKE :s5)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = $params[':s5'] = '%' . $search . '%';
            }
            if ($courseId > 0) {
                $where[] = 'sc.`course_id` = :cid';
                $params[':cid'] = $courseId;
            }
            $selectSql = 's.`student_id`, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS full_name, COALESCE(sa.`account_code`, "-") AS account_code, COALESCE(co.`course_code`, CONCAT("ACESD-", LPAD(co.`id`, 3, "0"))) AS course_code, COALESCE(NULLIF(co.`title`, ""), co.`name`) AS title, COALESCE(prog_agg.`completed_count`, 0) AS completed_required, COALESCE(req_agg.`required_count`, 0) AS total_required, CASE WHEN COALESCE(req_agg.`required_count`, 0) > 0 THEN ROUND(LEAST(100, (COALESCE(prog_agg.`completed_count`, 0) / req_agg.`required_count`) * 100)) ELSE 0 END AS progress_pct, COALESCE(DATE_FORMAT(prog_agg.`last_activity_at`, "%Y-%m-%d %H:%i"), "-") AS last_activity_at';
            $orderSql = 'sc.`id` DESC';
            break;

        case 'courses':
            $columns = ['Course Code', 'Title', 'Duration', 'Original Fee', 'Discount Fee', 'Modules', 'Enrolled Students', 'Status'];
            $fromSql = '
                FROM `courses` co
                LEFT JOIN (SELECT `course_id`, COUNT(*) AS mod_count FROM `course_modules` WHERE `status` != "archived" GROUP BY `course_id`) m_agg ON m_agg.`course_id` = co.`id`
                LEFT JOIN (SELECT `course_id`, COUNT(*) AS stu_count FROM `student_courses` WHERE `status` = "active" GROUP BY `course_id`) e_agg ON e_agg.`course_id` = co.`id`
            ';
            if ($search !== '') {
                $where[] = '(co.`title` LIKE :s1 OR co.`name` LIKE :s2 OR co.`course_code` LIKE :s3)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = '%' . $search . '%';
            }
            if ($status === '1' || $status === '0') {
                $where[] = 'co.`status` = :st';
                $params[':st'] = (int)$status;
            }
            $selectSql = 'COALESCE(co.`course_code`, CONCAT("ACESD-", LPAD(co.`id`, 3, "0"))) AS course_code, COALESCE(NULLIF(co.`title`, ""), co.`name`) AS title, co.`duration`, co.`original_price`, co.`discount_price`, COALESCE(m_agg.`mod_count`, 0) AS modules_count, COALESCE(e_agg.`stu_count`, 0) AS enrolled_count, CASE WHEN co.`status` = 1 THEN "Published" ELSE "Draft/Hidden" END AS status_label';
            $orderSql = 'co.`display_order` ASC, co.`id` DESC';
            break;

        case 'centres':
            $columns = ['Centre Code', 'Centre Name', 'Type', 'City', 'State', 'Email', 'Phone', 'Status'];
            $fromSql = 'FROM `centres` ce';
            if ($search !== '') {
                $where[] = '(ce.`centre_name` LIKE :s1 OR ce.`centre_code` LIKE :s2 OR ce.`city` LIKE :s3 OR ce.`state` LIKE :s4)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = '%' . $search . '%';
            }
            if ($status === '1' || $status === '0') {
                $where[] = 'ce.`status` = :st';
                $params[':st'] = (int)$status;
            }
            $selectSql = 'ce.`centre_code`, ce.`centre_name`, ce.`centre_type`, ce.`city`, ce.`state`, ce.`email`, ce.`phone`, CASE WHEN ce.`status` = 1 THEN "Active" ELSE "Inactive" END AS status_label';
            $orderSql = 'ce.`id` DESC';
            break;

        case 'students':
        default:
            $columns = ['Student Code', 'Full Name', 'Email', 'Mobile', 'Admission Date', 'Status', 'Created'];
            $fromSql = 'FROM `students` s';
            if ($search !== '') {
                $where[] = '(s.`full_name` LIKE :s1 OR s.`name` LIKE :s2 OR s.`student_id` LIKE :s3 OR s.`email` LIKE :s4 OR s.`mobile` LIKE :s5)';
                $params[':s1'] = $params[':s2'] = $params[':s3'] = $params[':s4'] = $params[':s5'] = '%' . $search . '%';
            }
            if ($status !== '' && $status !== 'all') {
                $where[] = 's.`status` = :st';
                $params[':st'] = $status;
            }
            if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $where[] = 's.`registration_date` >= :df';
                $params[':df'] = $dateFrom;
            }
            if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $where[] = 's.`registration_date` <= :dt';
                $params[':dt'] = $dateTo;
            }
            $selectSql = 's.`student_id`, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS full_name, s.`email`, s.`mobile`, COALESCE(s.`registration_date`, "-") AS registration_date, s.`status`, DATE_FORMAT(s.`created_at`, "%Y-%m-%d") AS created_at';
            $orderSql = 's.`id` DESC';
            break;
    }

    $whereSql  = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT {$countExpr} {$fromSql} WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT {$selectSql} {$fromSql} WHERE {$whereSql} {$groupSql} ORDER BY {$orderSql} LIMIT :limit OFFSET :offset");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    // Provide accurate separated revenue & status breakdown for financial reports
    if ($reportType === 'orders' || $reportType === 'payments') {
        $col   = $reportType === 'payments' ? 'amount' : 'total_amount';
        $tbl   = $reportType === 'payments' ? 'payments' : 'orders';
        $okSt  = $reportType === 'payments' ? 'succeeded' : 'paid';
        $finStmt = $pdo->query("
            SELECT
                COALESCE(SUM(CASE WHEN `is_sandbox` = 1 AND `status` = '{$okSt}' THEN `{$col}` ELSE 0 END), 0) AS sandbox_sum,
                SUM(CASE WHEN `is_sandbox` = 1 AND `status` = '{$okSt}' THEN 1 ELSE 0 END) AS sbx_ok_cnt,
                SUM(CASE WHEN `is_sandbox` = 1 AND `status` = 'failed' THEN 1 ELSE 0 END) AS sbx_fail_cnt,
                SUM(CASE WHEN `is_sandbox` = 1 AND `status` = 'pending' THEN 1 ELSE 0 END) AS sbx_pend_cnt,
                SUM(CASE WHEN `is_sandbox` = 1 AND `status` = 'cancelled' THEN 1 ELSE 0 END) AS sbx_canc_cnt,
                COALESCE(SUM(CASE WHEN `is_sandbox` = 0 AND `status` = '{$okSt}' THEN `{$col}` ELSE 0 END), 0) AS real_sum
            FROM `{$tbl}`
        ");
        $fin = $finStmt ? $finStmt->fetch() : [];
        $summary = [
            'sandbox_paid_total'    => number_format((float)($fin['sandbox_sum'] ?? 0), 2, '.', ''),
            'sandbox_ok_count'      => (int)($fin['sbx_ok_cnt'] ?? 0),
            'sandbox_failed_count'  => (int)($fin['sbx_fail_cnt'] ?? 0),
            'sandbox_pending_count' => (int)($fin['sbx_pend_cnt'] ?? 0),
            'sandbox_cancel_count'  => (int)($fin['sbx_canc_cnt'] ?? 0),
            'real_paid_total'       => number_format((float)($fin['real_sum'] ?? 0), 2, '.', ''),
        ];
    }

    return [
        'type'    => $reportType,
        'title'   => $allowed[$reportType],
        'columns' => $columns,
        'rows'    => $rows,
        'total'   => $total,
        'page'    => $page,
        'limit'   => $limit,
        'summary' => $summary,
    ];
}

function buildCsvOutputRows(array $columns, array $rows): array
{
    $out = [];
    $out[] = array_map(static fn($h) => sanitizeCsvCell((string)$h), $columns);
    foreach ($rows as $row) {
        $line = [];
        foreach ($row as $cell) {
            $line[] = sanitizeCsvCell((string)($cell ?? ''));
        }
        $out[] = $line;
    }
    return $out;
}

function streamReportCsv(string $reportType, array $filters = []): never
{
    $dataset = getReportDataset($reportType, $filters, 1, 5000, true);
    $safeName = preg_replace('/[^a-z0-9_-]/', '', strtolower($reportType)) ?: 'report';
    $filename = 'acesd-' . $safeName . '-' . date('Ymd-His') . '.csv';

    if (function_exists('logAdminActivity')) {
        logAdminActivity('report_exported', 'report', null, 'Exported CSV report: ' . $dataset['title'] . ' (' . count($dataset['rows']) . ' rows)');
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, private');

    $fp = fopen('php://output', 'wb');
    if ($fp !== false) {
        foreach (buildCsvOutputRows($dataset['columns'], $dataset['rows']) as $csvRow) {
            fputcsv($fp, $csvRow);
        }
        fclose($fp);
    }
    exit;
}
