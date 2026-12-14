# ACESD Database Architecture, Integrity & Compatibility Audit Report

**Database Audited:** `acesd_db` (Local `MariaDB 10.4.32`)  
**Migration Target:** Schema Version `10` (`database/migrations/010_authorized_training_partners.php`)  
**Production Target Engine:** `MySQL 8.0.46` (`utf8mb4` / `utf8mb4_unicode_ci`)

---

## 1. Schema Metrics Summary

| Metric | Original Legacy SQL (`abcoedtech_acesd_original.sql`) | Current Schema v10 (`acesd_db` & `acesd_staging_orig`) |
|---|---:|---:|
| **Tables** | 12 | **37** |
| **Total Columns** | 134 | **474** |
| **Foreign Key Constraints** | — | **61** (`0` signedness or type mismatches) |
| **Compatibility Triggers** | 0 | **2** (`trg_courses_bi_compat`, `trg_courses_bu_compat`) |
| **Storage Engine & Charset** | InnoDB | **100% InnoDB**, **`utf8mb4`** |
| **Primary Keys** | All verified | **37 / 37 tables** have explicit `PRIMARY KEY` |

---

## 2. Schema Evolution & Authorized Training Partner Extensions (v10)

### 9 Partner & Governance Tables Added cleanly in `database/tables/partners.php` & Migration `010`
1. `institute_inquiries` — Public Become a Partner applications (`inquiry_no`, lifecycle `status`, `centre_id`, reviewer metadata, rejection audit).
2. `institute_accounts` — Isolated partner portal credentials (`centre_id`, `username`, `email`, `password_hash`, `must_change_password`, `is_active`, `last_login_at`).
3. `institute_courses` — Institute-to-course authorization mapping preventing enrollment into unapproved courses while leaving historical records untouched.
4. `certificate_requests` — Completion -> Fee snapshot -> Review -> Correction -> Approval -> Issuance workflow (`active_student_course_id` generated/unique guard preventing concurrent duplicate active requests).
5. `institute_payments` — Manual partner certification payment submissions (`IPAY-YYYY-XXXX`), `transaction_ref` duplicate guards, `receipt_no` (`RCPT-YYYY-XXXX`), verification/rejection/reversal audit fields.
6. `institute_payment_allocations` — Many-to-many decimal allocation joining verified/submitted payments across individual, bulk, or partial certificate requests.
7. `notifications` — Unified notification feed scoped by `recipient_type` (`admin` / `institute`) and `recipient_id` (`idx_notif_recipient`).
8. `admin_institute_access_grants` — Cryptographically hashed (`SHA-256`) single-use short-lived tokens enabling One-Click Open Institute Portal.
9. `admin_institute_sessions` — Per-tab scoped delegated access sessions with `access_mode` (`view` / `manage`), `admin_user_id`, idle timeout, and revocation timestamps.

### Additive Columns Preserved Across Legacy Core Tables
- `centres`: `centre_type`, `ownership_type`, `institute_type`, `registration_no`, `auth_status`, `authorization_ref`, `authorized_at`, `authorized_by`, `is_public_listed`, `suspension_reason`, `suspended_at`, `suspended_by` (`idx_centres_auth_status`).
- `courses`: `certification_fee` (`DECIMAL(10,2)` default `0.00`).
- `student_inquiries`: nullable `centre_id`, `registration_source`, `registered_by_institute_id`, `approved_student_id`, `rejection_reason`, `reviewed_at`.
- `student_courses`: nullable `centre_id`, `registration_source` (`self`, `institute`, `acetech`, `legacy`), `registered_by_institute_id`, `expected_completion_date`, `completed_at`, `completion_grade`, `completion_remarks`, `completed_by_institute_id`, `completion_recorded_at`, `certification_status` (`idx_sc_centre_status`).

---

## 3. Referential Integrity & Trigger Verification

- **ACETECH Compatibility Triggers Verified (`information_schema.TRIGGERS`):**
  - `trg_courses_bi_compat` (`BEFORE INSERT ON courses`): Keeps legacy `courses.name` synchronized cleanly with `courses.title` and auto-populates `course_code` / `slug` if legacy ACETECH SQL omits them.
  - `trg_courses_bu_compat` (`BEFORE UPDATE ON courses`): Preserves name/title bidirectional parity during legacy updates.
- **Referential & Financial Consistency Checks (`audit_db_perf.php`):**
  - Orphan `student_courses` (`student_id` or `course_id` missing): **`0`**
  - Orphan `certificate_requests` (`student_course_id` missing): **`0`**
  - Orphan `institute_payment_allocations`: **`0`**
  - Mismatched payment total vs. sum of allocations (`ABS(amount - SUM(allocated_amount)) > 0.009`): **`0`**
  - FK column signedness / type mismatches across all `61` foreign keys: **`0`**

---

## 4. `EXPLAIN` Index Audit & Scale Timing

| Query Target | Index Used (`EXPLAIN`) | Scan Type |
|---|---|---|
| `student_courses WHERE centre_id = ? AND status = 'active'` | `idx_sc_centre_status` | `ref` |
| `certificate_requests WHERE centre_id = ? AND status = 'pending'` | `idx_cert_req_centre` | `ref` |
| `institute_payments WHERE centre_id = ? AND status = 'pending_verification'` | `idx_inst_pay_centre` | `ref` |
| `notifications WHERE recipient_type = 'institute' AND recipient_id = ? AND is_read = 0` | `idx_notif_recipient` | `ref` |
| `centres WHERE centre_type = 'authorised_centre' AND auth_status = 'active' AND is_public_listed = 1` | `idx_centres_auth_status` | `ref` |
| `students WHERE source_system = 'ACETECH'` | `uniq_source_student` | `ref` |
| `student_inquiries WHERE centre_id = ? AND status = 'Pending'` | `idx_si_centre` | `ref` |

Under an isolated synthetic dataset of `50` institutes, `500` students, `800` enrollments, and `200` certificate requests (`bench_perf.php`), dashboard and paginated report functions executed in **`6.17 ms` – `33.69 ms`**.

---

## 5. Migration Reliability & Production Engine Caution

- **Tested Paths:** Clean `database/schema.sql` import, `abcoedtech_acesd_original.sql` legacy dump upgrade (`ATP-LEG-01..02` retaining 100% legacy counts: `students=21`, `courses=5`, `student_courses=21`, `certificates=3`, `certificate_courses=3`, `users=1`), idempotent re-execution (`ATP-LEG-04`), and `database/migrate.php --verify` (`Schema version: 10 | Triggers: OK`).
- **MySQL `8.0.46` Gap:** Because MariaDB `10.4.32` ran locally without MySQL `8.0.46`, execute `database/migrate.php --verify` on staging MySQL `8.0.46` (confirming `TRIGGER` privilege, `STRICT_TRANS_TABLES`, and collation parity) after taking a full backup.
