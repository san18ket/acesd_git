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
            $columns = ['Student Code', 'Student Name', 'Course Code', 'Course Title', 'Source', 'Status', 'Certification', 'Created'];
            $fromSql = '
                FROM `student_courses` sc
                INNER JOIN `students` s ON s.`id` = sc.`student_id`
                INNER JOIN `courses` co ON co.`id` = sc.`course_id`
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
            $selectSql = 's.`student_id`, COALESCE(NULLIF(s.`full_name`, ""), s.`name`) AS full_name, COALESCE(co.`course_code`, CONCAT("ACESD-", LPAD(co.`id`, 3, "0"))) AS course_code, COALESCE(NULLIF(co.`title`, ""), co.`name`) AS course_title, sc.`enrollment_source`, sc.`status`, sc.`certification_status`, DATE_FORMAT(sc.`created_at`, "%Y-%m-%d %H:%i") AS created_at';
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

        case 'courses':
            $columns = ['Course Code', 'Title', 'Duration', 'Original Fee', 'Discount Fee', 'Enrolled Students', 'Status'];
            $fromSql = '
                FROM `courses` co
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
            $selectSql = 'COALESCE(co.`course_code`, CONCAT("ACESD-", LPAD(co.`id`, 3, "0"))) AS course_code, COALESCE(NULLIF(co.`title`, ""), co.`name`) AS title, co.`duration`, co.`original_price`, co.`discount_price`, COALESCE(e_agg.`stu_count`, 0) AS enrolled_count, CASE WHEN co.`status` = 1 THEN "Published" ELSE "Draft/Hidden" END AS status_label';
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

// =============================================================================
// REDESIGNED DASHBOARD HELPERS (MAIN ADMIN & INSTITUTE PORTAL)
// Authoritative single source of truth — zero duplicate calculation logic.
// =============================================================================

/**
 * Format a numeric rupee value using authentic Indian digit grouping (e.g. ₹2,50,000).
 */
function formatInr(float|int|string $amount, bool $showDecimals = false): string
{
    $num = is_numeric($amount) ? (float)$amount : 0.0;
    $neg = $num < 0;
    $abs = abs($num);

    $formatted = number_format($abs, $showDecimals ? 2 : 0, '.', '');
    [$intPart, $decPart] = array_pad(explode('.', $formatted, 2), 2, '');

    $len = strlen($intPart);
    if ($len > 3) {
        $last3 = substr($intPart, -3);
        $rest  = substr($intPart, 0, $len - 3);
        $rest  = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) ?? $rest;
        $intPart = $rest . ',' . $last3;
    }

    $out = $intPart . ($showDecimals && $decPart !== '' ? ('.' . $decPart) : '');
    return ($neg ? '-' : '') . '₹' . $out;
}

/**
 * Parse and strictly validate dashboard date-range filter parameters.
 * Default preset: this_month.
 *
 * @return array{preset:string,label:string,from:?string,to:?string,from_dt:?string,to_dt:?string,is_all_time:bool,error:string}
 */
function resolveDashboardDateRange(array $query): array
{
    $tz  = new DateTimeZone(date_default_timezone_get() ?: 'Asia/Kolkata');
    $now = new DateTimeImmutable('now', $tz);

    $allowed = ['today', 'this_week', 'this_month', 'last_month', 'this_year', 'all_time', 'custom'];
    $preset  = strtolower(trim((string)($query['range'] ?? 'this_month')));
    if (!in_array($preset, $allowed, true)) {
        $preset = 'this_month';
    }

    $error = '';
    $from  = null;
    $to    = null;
    $label = 'This Month';

    switch ($preset) {
        case 'today':
            $from  = $now->format('Y-m-d');
            $to    = $from;
            $label = 'Today (' . $now->format('d M Y') . ')';
            break;
        case 'this_week':
            $monday = $now->modify('monday this week');
            $sunday = $monday->modify('+6 days');
            $from   = $monday->format('Y-m-d');
            $to     = $sunday->format('Y-m-d');
            $label  = 'This Week (' . $monday->format('d M') . ' – ' . $sunday->format('d M Y') . ')';
            break;
        case 'last_month':
            $first = $now->modify('first day of last month');
            $last  = $now->modify('last day of last month');
            $from  = $first->format('Y-m-d');
            $to    = $last->format('Y-m-d');
            $label = 'Last Month (' . $first->format('M Y') . ')';
            break;
        case 'this_year':
            $first = $now->setDate((int)$now->format('Y'), 1, 1);
            $last  = $now->setDate((int)$now->format('Y'), 12, 31);
            $from  = $first->format('Y-m-d');
            $to    = $last->format('Y-m-d');
            $label = 'This Year (' . $now->format('Y') . ')';
            break;
        case 'all_time':
            $label = 'All Time';
            break;
        case 'custom':
            $rawFrom = trim((string)($query['date_from'] ?? ''));
            $rawTo   = trim((string)($query['date_to'] ?? ''));
            $fromOk  = $rawFrom !== '' && isValidDate($rawFrom);
            $toOk    = $rawTo !== '' && isValidDate($rawTo);
            if ($fromOk && $toOk && $rawFrom <= $rawTo) {
                $from  = $rawFrom;
                $to    = $rawTo;
                $fObj  = DateTimeImmutable::createFromFormat('Y-m-d', $from, $tz);
                $tObj  = DateTimeImmutable::createFromFormat('Y-m-d', $to, $tz);
                $label = ($fObj ? $fObj->format('d M Y') : $from) . ' – ' . ($tObj ? $tObj->format('d M Y') : $to);
            } else {
                $error  = 'Invalid custom date range. Showing This Month instead.';
                $preset = 'this_month';
                $first  = $now->modify('first day of this month');
                $last   = $now->modify('last day of this month');
                $from   = $first->format('Y-m-d');
                $to     = $last->format('Y-m-d');
                $label  = 'This Month (' . $first->format('M Y') . ')';
            }
            break;
        case 'this_month':
        default:
            $preset = 'this_month';
            $first  = $now->modify('first day of this month');
            $last   = $now->modify('last day of this month');
            $from   = $first->format('Y-m-d');
            $to     = $last->format('Y-m-d');
            $label  = 'This Month (' . $first->format('M Y') . ')';
            break;
    }

    return [
        'preset'      => $preset,
        'label'       => $label,
        'from'        => $from,
        'to'          => $to,
        'from_dt'     => $from !== null ? ($from . ' 00:00:00') : null,
        'to_dt'       => $to !== null ? ($to . ' 23:59:59') : null,
        'is_all_time' => $preset === 'all_time',
        'error'       => $error,
    ];
}

/**
 * Return the last N consecutive calendar months (including current month) with readable labels.
 *
 * @return array<int, array{ym:string,short:string,label:string,year:string}>
 */
function getDashboardMonthBuckets(int $months = 6): array
{
    $tz     = new DateTimeZone(date_default_timezone_get() ?: 'Asia/Kolkata');
    $base   = (new DateTimeImmutable('first day of this month', $tz));
    $months = max(1, min(12, $months));
    $out    = [];
    for ($i = $months - 1; $i >= 0; $i--) {
        $dt = $base->modify("-{$i} months");
        $out[] = [
            'ym'    => $dt->format('Y-m'),
            'short' => $dt->format('M'),
            'label' => $dt->format('M Y'),
            'year'  => $dt->format('Y'),
        ];
    }
    return $out;
}

/**
 * Batched organization-wide Certificate Fee summary reconciling 100% identically
 * with calculateInstituteFinancials() (minor units, zero double-counting, excludes ACETECH centre_id IS NULL).
 *
 * @return array{total_fees:string,total_received:string,outstanding:string,waived:string,pending_verification:string,period_received:string,by_centre:array<int,array{total_fees_minor:int,received_minor:int,outstanding_minor:int,waived_minor:int,pending_minor:int}>}
 */
function getOrganizationCertificateFeeSummary(PDO $pdo, ?string $fromDate = null, ?string $toDate = null): array
{
    $enrolStmt = $pdo->query("
        SELECT
            sc.`centre_id`,
            sc.`certification_charge`,
            cr.`id` AS request_id,
            cr.`fee_waived`,
            cr.`waived_amount`
        FROM `student_courses` sc
        INNER JOIN `centres` ce ON ce.`id` = sc.`centre_id` AND ce.`centre_type` = 'authorised_centre'
        LEFT JOIN `certificate_requests` cr ON cr.`student_course_id` = sc.`id` AND cr.`status` != 'rejected'
        WHERE sc.`centre_id` IS NOT NULL
          AND sc.`status` IN ('active', 'completed', 'certified')
          AND sc.`certification_charge` IS NOT NULL
    ");
    $enrolments = $enrolStmt ? $enrolStmt->fetchAll() : [];

    $totalFeesMinor    = 0;
    $totalRecMinor     = 0;
    $totalWaivedMinor  = 0;
    $totalOutMinor     = 0;
    $totalPendVerMinor = 0;
    $byCentre          = [];

    $requestIds = [];
    foreach ($enrolments as $e) {
        if ($e['request_id'] !== null) {
            $requestIds[(int)$e['request_id']] = true;
        }
    }
    $verifiedMap = [];
    $pendingMap  = [];
    if (!empty($requestIds)) {
        $ids = array_keys($requestIds);
        $ph  = implode(',', array_fill(0, count($ids), '?'));

        $vpStmt = $pdo->prepare("
            SELECT ipa.`certificate_request_id`, SUM(ipa.`allocated_amount`) AS verified_paid
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ipa.`certificate_request_id` IN ({$ph})
              AND ip.`status` = 'verified'
            GROUP BY ipa.`certificate_request_id`
        ");
        $vpStmt->execute($ids);
        foreach ($vpStmt->fetchAll() as $r) {
            $verifiedMap[(int)$r['certificate_request_id']] = moneyToMinorUnits((string)$r['verified_paid']);
        }

        $ppStmt = $pdo->prepare("
            SELECT ipa.`certificate_request_id`, SUM(ipa.`allocated_amount`) AS pending_alloc
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ipa.`certificate_request_id` IN ({$ph})
              AND ip.`status` = 'pending_verification'
            GROUP BY ipa.`certificate_request_id`
        ");
        $ppStmt->execute($ids);
        foreach ($ppStmt->fetchAll() as $r) {
            $pendingMap[(int)$r['certificate_request_id']] = moneyToMinorUnits((string)$r['pending_alloc']);
        }
    }

    foreach ($enrolments as $enr) {
        $cid       = (int)$enr['centre_id'];
        $reqId     = $enr['request_id'] !== null ? (int)$enr['request_id'] : null;
        $feeMinor  = max(0, moneyToMinorUnits((string)$enr['certification_charge']));
        $waivedMin = ($reqId !== null && (int)$enr['fee_waived'] === 1)
            ? max(0, moneyToMinorUnits((string)($enr['waived_amount'] ?? '0')))
            : 0;
        $verMin    = $reqId !== null ? ($verifiedMap[$reqId] ?? 0) : 0;
        $pendMin   = $reqId !== null ? ($pendingMap[$reqId] ?? 0) : 0;
        $outMin    = max(0, $feeMinor - $verMin - $waivedMin);

        $totalFeesMinor    += $feeMinor;
        $totalRecMinor     += $verMin;
        $totalWaivedMinor  += $waivedMin;
        $totalOutMinor     += $outMin;
        $totalPendVerMinor += $pendMin;

        if (!isset($byCentre[$cid])) {
            $byCentre[$cid] = [
                'total_fees_minor'  => 0,
                'received_minor'    => 0,
                'outstanding_minor' => 0,
                'waived_minor'      => 0,
                'pending_minor'     => 0,
            ];
        }
        $byCentre[$cid]['total_fees_minor']  += $feeMinor;
        $byCentre[$cid]['received_minor']    += $verMin;
        $byCentre[$cid]['outstanding_minor'] += $outMin;
        $byCentre[$cid]['waived_minor']      += $waivedMin;
        $byCentre[$cid]['pending_minor']     += $pendMin;
    }

    // Period-based verified payment receipts (for selected date filter)
    if ($fromDate !== null && $toDate !== null) {
        $pStmt = $pdo->prepare("
            SELECT COALESCE(SUM(ipa.`allocated_amount`), 0)
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ip.`status` = 'verified'
              AND ip.`payment_date` BETWEEN :df AND :dt
        ");
        $pStmt->execute([':df' => $fromDate, ':dt' => $toDate]);
        $periodRecMinor = moneyToMinorUnits((string)($pStmt->fetchColumn() ?: '0'));
    } else {
        $periodRecMinor = $totalRecMinor;
    }

    return [
        'total_fees'           => minorUnitsToDecimal($totalFeesMinor),
        'total_received'       => minorUnitsToDecimal($totalRecMinor),
        'outstanding'          => minorUnitsToDecimal($totalOutMinor),
        'waived'               => minorUnitsToDecimal($totalWaivedMinor),
        'pending_verification' => minorUnitsToDecimal($totalPendVerMinor),
        'period_received'      => minorUnitsToDecimal($periodRecMinor),
        'by_centre'            => $byCentre,
    ];
}

/**
 * Authoritative Main Admin Dashboard payload (admin/index.php).
 */
function getAdminDashboardOverview(array $range): array
{
    $pdo = getPdo();

    // 1. Lifetime KPIs
    $totalStudents = (int)$pdo->query('SELECT COUNT(*) FROM `students`')->fetchColumn();
    $activeInst    = (int)$pdo->query("SELECT COUNT(*) FROM `centres` WHERE `centre_type` = 'authorised_centre' AND `auth_status` = 'active' AND `status` = 1")->fetchColumn();
    $activeCourses = (int)$pdo->query('SELECT COUNT(*) FROM `courses` WHERE `status` = 1')->fetchColumn();
    $validCerts    = (int)$pdo->query("SELECT COUNT(*) FROM `certificates` WHERE `status` = 'valid'")->fetchColumn();
    $revokedCerts  = (int)$pdo->query("SELECT COUNT(*) FROM `certificates` WHERE `status` = 'revoked'")->fetchColumn();

    // 2. Period-based activity counts
    if (!$range['is_all_time'] && $range['from_dt'] !== null && $range['to_dt'] !== null) {
        $enrP = $pdo->prepare('SELECT COUNT(*) FROM `student_courses` WHERE `created_at` BETWEEN :f AND :t');
        $enrP->execute([':f' => $range['from_dt'], ':t' => $range['to_dt']]);
        $periodEnrollments = (int)$enrP->fetchColumn();

        $crtP = $pdo->prepare("SELECT COUNT(*) FROM `certificates` WHERE `status` = 'valid' AND COALESCE(`issue_date`, DATE(`created_at`)) BETWEEN :f AND :t");
        $crtP->execute([':f' => $range['from'], ':t' => $range['to']]);
        $periodCerts = (int)$crtP->fetchColumn();
    } else {
        $periodEnrollments = (int)$pdo->query('SELECT COUNT(*) FROM `student_courses`')->fetchColumn();
        $periodCerts       = $validCerts;
    }

    // 3. Action Required (current live pending work — never hidden by historical date filters)
    $pendingApps = (int)$pdo->query("SELECT COUNT(*) FROM `institute_inquiries` WHERE `status` IN ('pending','under_review')")->fetchColumn();
    $pendingInq  = (int)$pdo->query("SELECT COUNT(*) FROM `student_inquiries` WHERE `status` = 'Pending'")->fetchColumn();
    $pendingPay  = (int)$pdo->query("SELECT COUNT(*) FROM `institute_payments` WHERE `status` = 'pending_verification'")->fetchColumn();

    $reqPendingApproval = (int)$pdo->query("
        SELECT COUNT(*) FROM `certificate_requests`
        WHERE `status` IN ('pending','under_review')
    ")->fetchColumn();
    $reqApprovedAwaitingGen = (int)$pdo->query("
        SELECT COUNT(*) FROM `certificate_requests`
        WHERE `status` = 'approved'
    ")->fetchColumn();
    $awaitingDelivery = (int)$pdo->query("
        SELECT COUNT(*) FROM `certificates`
        WHERE `status` = 'valid' AND COALESCE(`delivery_status`, 'pending') != 'delivered'
    ")->fetchColumn();

    // 4. Authoritative Certificate Fee Summary (matches calculateInstituteFinancials())
    $finance = getOrganizationCertificateFeeSummary($pdo, $range['from'], $range['to']);

    // 5. Monthly Performance (Last 6 consecutive months, readable labels)
    $months = getDashboardMonthBuckets(6);
    $startYm = $months[0]['ym'] . '-01';

    $mEnrStmt = $pdo->prepare("
        SELECT DATE_FORMAT(`created_at`, '%Y-%m') AS ym, COUNT(*) AS cnt
        FROM `student_courses`
        WHERE `created_at` >= :start
        GROUP BY ym
    ");
    $mEnrStmt->execute([':start' => $startYm . ' 00:00:00']);
    $mEnrMap = [];
    foreach ($mEnrStmt->fetchAll() as $r) {
        $mEnrMap[(string)$r['ym']] = (int)$r['cnt'];
    }

    $mCertStmt = $pdo->prepare("
        SELECT DATE_FORMAT(COALESCE(`issue_date`, DATE(`created_at`)), '%Y-%m') AS ym, COUNT(*) AS cnt
        FROM `certificates`
        WHERE `status` = 'valid' AND COALESCE(`issue_date`, DATE(`created_at`)) >= :start
        GROUP BY ym
    ");
    $mCertStmt->execute([':start' => $startYm]);
    $mCertMap = [];
    foreach ($mCertStmt->fetchAll() as $r) {
        $mCertMap[(string)$r['ym']] = (int)$r['cnt'];
    }

    $monthlyEnrollments = [];
    $monthlyCerts       = [];
    foreach ($months as $m) {
        $monthlyEnrollments[] = $mEnrMap[$m['ym']] ?? 0;
        $monthlyCerts[]       = $mCertMap[$m['ym']] ?? 0;
    }

    // 6. Registration Sources (UNIQUE students, mutually exclusive — sums EXACTLY to totalStudents)
    $srcStmt = $pdo->query("
        SELECT
            CASE
                WHEN UPPER(COALESCE(s.`source_system`, '')) = 'ACETECH' THEN 'acetech'
                WHEN EXISTS (
                    SELECT 1 FROM `student_courses` sc
                    WHERE sc.`student_id` = s.`id` AND sc.`registration_source` = 'institute'
                ) THEN 'institute'
                WHEN EXISTS (
                    SELECT 1 FROM `student_courses` sc
                    WHERE sc.`student_id` = s.`id` AND sc.`registration_source` = 'self'
                ) THEN 'self'
                ELSE 'legacy'
            END AS bucket,
            COUNT(*) AS cnt
        FROM `students` s
        GROUP BY bucket
    ");
    $srcMap = ['acetech' => 0, 'institute' => 0, 'self' => 0, 'legacy' => 0];
    foreach (($srcStmt ? $srcStmt->fetchAll() : []) as $r) {
        $bk = (string)$r['bucket'];
        if (isset($srcMap[$bk])) {
            $srcMap[$bk] = (int)$r['cnt'];
        }
    }

    // 7. Top 5 Institutes ranked by unique student count
    $instRows = $pdo->query("
        SELECT
            ce.`id`,
            ce.`centre_name`,
            ce.`centre_code`,
            ce.`auth_status`,
            COUNT(DISTINCT sc.`student_id`) AS unique_students,
            (
                SELECT COUNT(*)
                FROM `certificates` c
                INNER JOIN `student_courses` sc2 ON sc2.`id` = c.`student_course_id`
                WHERE sc2.`centre_id` = ce.`id` AND c.`status` = 'valid'
            ) AS valid_certs
        FROM `centres` ce
        LEFT JOIN `student_courses` sc ON sc.`centre_id` = ce.`id`
        WHERE ce.`centre_type` = 'authorised_centre'
        GROUP BY ce.`id`, ce.`centre_name`, ce.`centre_code`, ce.`auth_status`
        ORDER BY unique_students DESC, valid_certs DESC, ce.`centre_name` ASC
        LIMIT 5
    ")->fetchAll() ?: [];

    $topInstitutes = [];
    foreach ($instRows as $ir) {
        $cid = (int)$ir['id'];
        $fin = $finance['by_centre'][$cid] ?? ['outstanding_minor' => 0];
        $topInstitutes[] = [
            'id'              => $cid,
            'centre_name'     => (string)$ir['centre_name'],
            'centre_code'     => (string)$ir['centre_code'],
            'auth_status'     => (string)($ir['auth_status'] ?? 'active'),
            'unique_students' => (int)$ir['unique_students'],
            'valid_certs'     => (int)$ir['valid_certs'],
            'outstanding'     => minorUnitsToDecimal((int)$fin['outstanding_minor']),
        ];
    }

    return [
        'kpis' => [
            'total_students'     => $totalStudents,
            'active_institutes'  => $activeInst,
            'active_courses'     => $activeCourses,
            'valid_certificates' => $validCerts,
            'revoked_certs'      => $revokedCerts,
            'period_enrollments' => $periodEnrollments,
            'period_certs'       => $periodCerts,
        ],
        'actions' => [
            'pending_applications'    => $pendingApps,
            'pending_inquiries'       => $pendingInq,
            'pending_payments'        => $pendingPay,
            'awaiting_approval'       => $reqPendingApproval,
            'approved_awaiting_gen'   => $reqApprovedAwaitingGen,
            'awaiting_delivery'       => $awaitingDelivery,
        ],
        'finance' => [
            'total_fees'           => $finance['total_fees'],
            'total_received'       => $finance['total_received'],
            'outstanding'          => $finance['outstanding'],
            'waived'               => $finance['waived'],
            'pending_verification' => $finance['pending_verification'],
            'period_received'      => $finance['period_received'],
        ],
        'monthly' => [
            'months'      => $months,
            'enrollments' => $monthlyEnrollments,
            'certs'       => $monthlyCerts,
        ],
        'sources' => [
            'total'   => $totalStudents,
            'buckets' => $srcMap,
        ],
        'top_institutes' => $topInstitutes,
    ];
}

/**
 * Authoritative Institute Admin Dashboard payload (institute/index.php).
 * Strictly isolated to $centreId; reuses calculateInstituteFinancials().
 */
function getInstituteDashboardOverview(int $centreId, array $range): array
{
    $pdo = getPdo();

    $scStmt = $pdo->prepare("
        SELECT
            COUNT(DISTINCT `student_id`) AS unique_students,
            COUNT(*) AS total_enrollments,
            SUM(CASE WHEN `status` = 'active' THEN 1 ELSE 0 END) AS active_enrollments,
            SUM(CASE WHEN `status` = 'completed' THEN 1 ELSE 0 END) AS completed_enrollments,
            SUM(CASE WHEN `status` = 'completed' AND COALESCE(`certification_status`, 'none') != 'certified' THEN 1 ELSE 0 END) AS completed_uncertified
        FROM `student_courses`
        WHERE `centre_id` = :cid
    ");
    $scStmt->execute([':cid' => $centreId]);
    $sc = $scStmt->fetch() ?: [];

    $certStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM `certificates` c
        INNER JOIN `student_courses` sc ON sc.`id` = c.`student_course_id`
        WHERE sc.`centre_id` = :cid AND c.`status` = 'valid'
    ");
    $certStmt->execute([':cid' => $centreId]);
    $validCerts = (int)$certStmt->fetchColumn();

    // Period-based stats
    if (!$range['is_all_time'] && $range['from_dt'] !== null && $range['to_dt'] !== null) {
        $pEnrStmt = $pdo->prepare('SELECT COUNT(*) FROM `student_courses` WHERE `centre_id` = :cid AND `created_at` BETWEEN :f AND :t');
        $pEnrStmt->execute([':cid' => $centreId, ':f' => $range['from_dt'], ':t' => $range['to_dt']]);
        $periodEnrollments = (int)$pEnrStmt->fetchColumn();

        $pCertStmt = $pdo->prepare("
            SELECT COUNT(*) FROM `certificates` c
            INNER JOIN `student_courses` sc ON sc.`id` = c.`student_course_id`
            WHERE sc.`centre_id` = :cid AND c.`status` = 'valid'
              AND COALESCE(c.`issue_date`, DATE(c.`created_at`)) BETWEEN :f AND :t
        ");
        $pCertStmt->execute([':cid' => $centreId, ':f' => $range['from'], ':t' => $range['to']]);
        $periodCerts = (int)$pCertStmt->fetchColumn();

        $pPayStmt = $pdo->prepare("
            SELECT COALESCE(SUM(ipa.`allocated_amount`), 0)
            FROM `institute_payment_allocations` ipa
            INNER JOIN `institute_payments` ip ON ip.`id` = ipa.`payment_id`
            WHERE ip.`centre_id` = :cid AND ip.`status` = 'verified'
              AND ip.`payment_date` BETWEEN :f AND :t
        ");
        $pPayStmt->execute([':cid' => $centreId, ':f' => $range['from'], ':t' => $range['to']]);
        $periodReceived = minorUnitsToDecimal(moneyToMinorUnits((string)($pPayStmt->fetchColumn() ?: '0')));
    } else {
        $periodEnrollments = (int)($sc['total_enrollments'] ?? 0);
        $periodCerts       = $validCerts;
        $periodReceived    = null;
    }

    // Pending student inquiries
    $inqStmt = $pdo->prepare("SELECT COUNT(*) FROM `student_inquiries` WHERE `centre_id` = :cid AND `status` = 'Pending'");
    $inqStmt->execute([':cid' => $centreId]);
    $pendingInq = (int)$inqStmt->fetchColumn();

    // Mutually exclusive Certificate Request statuses
    $creqStmt = $pdo->prepare("
        SELECT
            SUM(CASE WHEN `status` = 'pending' THEN 1 ELSE 0 END) AS awaiting_payment,
            SUM(CASE WHEN `status` = 'under_review' THEN 1 ELSE 0 END) AS under_review,
            SUM(CASE WHEN `status` = 'correction_required' THEN 1 ELSE 0 END) AS correction_required,
            SUM(CASE WHEN `status` = 'approved' THEN 1 ELSE 0 END) AS approved,
            SUM(CASE WHEN `status` = 'issued' THEN 1 ELSE 0 END) AS issued
        FROM `certificate_requests`
        WHERE `centre_id` = :cid
    ");
    $creqStmt->execute([':cid' => $centreId]);
    $creq = $creqStmt->fetch() ?: [];

    // Authoritative institute financials (identical to Main Admin)
    $finFull = function_exists('calculateInstituteFinancials') ? calculateInstituteFinancials($pdo, $centreId) : null;
    $ov      = is_array($finFull['overview'] ?? null) ? $finFull['overview'] : [];
    $paymentsDueCount = 0;
    foreach ((array)($finFull['students'] ?? []) as $stRow) {
        if ((int)($stRow['total_pending_minor'] ?? 0) > 0) {
            $paymentsDueCount++;
        }
    }

    // Monthly student enrollment growth (last 6 consecutive months)
    $months  = getDashboardMonthBuckets(6);
    $startYm = $months[0]['ym'] . '-01 00:00:00';
    $trStmt  = $pdo->prepare("
        SELECT DATE_FORMAT(`created_at`, '%Y-%m') AS ym, COUNT(*) AS cnt
        FROM `student_courses`
        WHERE `centre_id` = :cid AND `created_at` >= :start
        GROUP BY ym
    ");
    $trStmt->execute([':cid' => $centreId, ':start' => $startYm]);
    $trMap = [];
    foreach ($trStmt->fetchAll() as $r) {
        $trMap[(string)$r['ym']] = (int)$r['cnt'];
    }
    $monthlyEnrollments = array_map(static fn($m) => $trMap[$m['ym']] ?? 0, $months);

    $totalReceived = (string)($ov['total_received'] ?? '0.00');
    return [
        'kpis' => [
            'unique_students'       => (int)($sc['unique_students'] ?? 0),
            'active_enrollments'    => (int)($sc['active_enrollments'] ?? 0),
            'completed_enrollments' => (int)($sc['completed_enrollments'] ?? 0),
            'valid_certificates'    => $validCerts,
            'period_enrollments'    => $periodEnrollments,
            'period_certs'          => $periodCerts,
        ],
        'actions' => [
            'pending_inquiries'    => $pendingInq,
            'ready_for_request'    => (int)($sc['completed_uncertified'] ?? 0),
            'payments_due'         => $paymentsDueCount,
            'correction_required'  => (int)($creq['correction_required'] ?? 0),
            'ready_to_print'       => (int)($creq['issued'] ?? 0),
        ],
        'finance' => [
            'total_fees'           => (string)($ov['total_fees'] ?? '0.00'),
            'total_received'       => $totalReceived,
            'outstanding'          => (string)($ov['pending_amount'] ?? '0.00'),
            'waived'               => (string)($ov['waived_amount'] ?? '0.00'),
            'pending_verification' => (string)($ov['pending_verification'] ?? '0.00'),
            'period_received'      => $periodReceived ?? $totalReceived,
        ],
        'request_statuses' => [
            'awaiting_payment'    => (int)($creq['awaiting_payment'] ?? 0),
            'under_review'        => (int)($creq['under_review'] ?? 0),
            'correction_required' => (int)($creq['correction_required'] ?? 0),
            'approved'            => (int)($creq['approved'] ?? 0),
            'issued'              => (int)($creq['issued'] ?? 0),
        ],
        'monthly' => [
            'months'      => $months,
            'enrollments' => $monthlyEnrollments,
        ],
    ];
}
