# ACESD — Enrollment Number Lifecycle Report

**Updated:** 2026-12-25  
**Scope:** Delay automatic Enrollment Number generation until final confirmed certificate issuance while keeping permanent Student Registration Numbers assigned at student approval/creation.

---

## 1. Updated Student & Identifier Lifecycle

| Stage | Event | Generated Identifier | Left Unassigned |
| :--- | :--- | :--- | :--- |
| **Stage 1** | Public Student Application (`enroll.php`) | `APP-YYYY-NNNN` (Application Reference No.) | Registration No., Enrollment No., Certificate ID |
| **Stage 2** | Student Approval (`acceptInquiry()`, `admin/students/add.php`, Institute Panel accept) | Permanent `registration_no` (e.g., `ACE2`, stored in `students.registration_no`, `students.reg_no_unique`, `student_courses.registration_no`) | `enrollment_no = ''`, `student_courses.enr_no_unique = NULL` |
| **Stage 3** | Active Course Lifecycle, Profile Views, Listings | None (internal IDs `students.id`, `student_courses.id` used) | `enrollment_no` shown as `Not Assigned` / `—` with note |
| **Stage 4** | Certificate Request, Payment Submission & Verification | None (existing payment/waiver rules preserved) | `enrollment_no` remains unassigned unless admin explicitly runs legacy `generate_numbers` |
| **Stage 5** | Final Confirmed Certificate Generation (`certificate_requests.php` `action === 'issue'`, `certify.php`) | Canonical `enrollment_no` (`PREFIX/YEAR/CODE/SERIAL`, e.g., `ACE/2026/PY/2`) + unique Certificate ID | Reuses existing `registration_no`; never regenerates |
| **Stage 6** | Certificate Issued / Preview / Print / Verify | None (immutable permanent identifiers) | Never regenerated or incremented on reprint/view |

---

## 2. Database Compatibility (Zero Migration Required)

Existing schema already safely supports unassigned Enrollment Numbers:

- `students.enrollment_no` (`varchar(100) NOT NULL DEFAULT ''`, non-unique index)
- `student_courses.enrollment_no` (`varchar(100) NOT NULL DEFAULT ''`, non-unique index)
- `student_courses.enr_no_unique` (`varchar(100) NULL`, `UNIQUE KEY uq_sc_enr_no_unique`) — multiple `NULL` values are valid in MySQL InnoDB and do not collide.
- `students.reg_no_unique` (`varchar(100) NULL`, `UNIQUE KEY uq_students_reg_no_unique`) — continues enforcing unique permanent Registration Numbers.

All historical student records and legacy **ACETECH** records that already carry an assigned `enrollment_no` remain 100% preserved and untouched.

---

## 3. Code Changes

- **`functions/certificates.php`**: Added canonical `allocateStudentRegistrationNumber(PDO $pdo, int $studentId): array` which allocates **only** `registration_no` and `reg_no_unique` inside a locked transaction using the existing `reference_sequences` counter (`student_reg_no:global`) and collision checks — never modifying `enrollment_no` or `enr_no_unique`.
- **`functions/inquiries.php`**: Updated `acceptInquiry()` to call `allocateStudentRegistrationNumber($pdo, $studentDbId)` instead of `allocateStudentAndEnrollmentNumbers()`. Returns `enrollment_nos => []` unless explicitly supplied by a legacy manual override.
- **`functions/certificate_requests.php`**:
  - Updated `evaluateCertificateRequestEligibility()` so `can_issue` is allowed once payment is settled and student details are verified (no premature Enrollment Number required before issuance).
  - Updated `action === 'issue'` to atomically invoke `allocateStudentAndEnrollmentNumbers()` inside the issuance transaction if `enrollment_no` (or `registration_no`) is empty, storing the assigned values onto `certificate_requests`, `student_courses`, and `students` right before `certifyStudentCourse()`.
- **Admin & Institute UI**:
  - Updated approval modal notes in `admin/students/inquiries.php`, `admin/students/inquiry_view.php`, and `institute/students/inquiry_view.php` to explain that Registration No. is generated on approval and Enrollment No. is assigned during certificate generation.
  - Updated success modals in `admin/students/index.php` and `institute/students/index.php` to omit the `Enrollment No.` row when unassigned.
  - Updated `admin/students/view.php` to display `Not Assigned` with `"Assigned when certificate is generated."` when `enrollment_no` is empty.

---

## 4. Verification Summary

Verified via automated PHP/DB test (`test_request4.php`, **35/35 passed**):
- Stage 1 `createInquiry()` creates only `APP-YYYY-NNNN`.
- Stage 2 `acceptInquiry()` assigns permanent `registration_no` + `reg_no_unique` while keeping `students.enrollment_no === ''`, `student_courses.enrollment_no === ''`, `student_courses.enr_no_unique === NULL`, and `enrollment_nos === []`.
- Stage 5 `allocateStudentAndEnrollmentNumbers()` assigns `PREFIX/YEAR/CODE/N`, preserves the exact same `registration_no`, and on re-invocation returns `enrollment_reused: true` with the identical Enrollment Number without incrementing counters.
- Database counts and `reference_sequences` were restored strictly to baseline after testing.


---

## Update — Manage Course IDs Removal (2026-12-25)

Audited `Manage Course IDs` in `admin/students/index.php` and `admin/ajax/handler.php`. It was only used to manually edit `registration_no` / `enrollment_no` strings with no dependencies in other modules. Removed `Manage Course IDs` and inline `Edit IDs` / `Edit Reg & Enroll No` buttons from the normal Actions dropdown, mobile cards, course portal, and JS row refresh. Empty Enrollment Numbers now display `Not Assigned` with tooltip `"Assigned when certificate is generated"`. Backend `update_course_identifiers` remains restricted to `students_manage` for legacy/ACETECH corrections.
