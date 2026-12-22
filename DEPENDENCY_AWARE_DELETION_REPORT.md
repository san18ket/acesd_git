# ACESD — Dependency-Aware Deletion & Cascade Record Management Report

**Date:** 2026-12-22  
**Schema Impact:** Zero new database tables, zero migrations required (all 34 tables confirmed `InnoDB` with full transactional locking support).  
**Environment Tested:** Isolated local database `acesd_dep_test` (MariaDB 10.4.32, PHP 8.2.12, headless Chrome CDP). Production `.env`, live database, cPanel, and ACETECH were NOT modified. PWA remains pending.

---

## 1. Architecture & Deliverables

| Component | File | Purpose |
|-----------|------|---------|
| Centralized Dependency Service | `functions/record_deletion.php` (registered in `config/bootstrap.php`) | Allowlisted entity registry (`institutes`, `students`, `courses`, `course_categories`, `student_inquiries`, `institute_inquiries`), direct & indirect dependency inspection, deduplicated impact counts, shared/ACETECH/certificate/payment protections, single-use server-bound plan tokens with SHA-256 staleness fingerprint, private redacted AES-256-GCM recovery snapshots, strict InnoDB transactions (never disables FK checks), post-commit reference-checked file cleanup, and redacted audit logging. |
| Protected AJAX Endpoint | `admin/ajax/deletion.php` | POST-only CSRF-protected JSON endpoint supporting `preview`, `load_group` (lazy pagination), `execute`, and `retry_files`. Rejects arbitrary table names/SQL. |
| Reusable Responsive Modal | `admin/includes/deletion_modal.php` (included in `admin/includes/footer.php`) | ACESD `#0B1F3A` 3-step modal (`Impact Preview` → `Confirmation` → `Result Report`) with resolution radio selectors, expandable dependency groups, lazy `Load More`, sticky mobile/desktop buttons, and global `[data-acesd-delete]` delegated listener. |
| Wired Main Admin Pages | `admin/centres/index.php`, `admin/students/index.php`, `admin/courses/index.php`, `admin/categories/index.php`, `admin/students/inquiries.php`, `admin/students/rejected.php`, `admin/centres/applications.php` | All desktop & mobile delete actions open `window.AcesdDeleteModal` when permission is ON and remain completely hidden when OFF. |

---

## 2. Complete Database Dependency Map (Actual Schema Audit — 34 InnoDB Tables)

### Key Foreign Key & Application-Level Relationships
- **`centres` (`institutes`):**
  - `institute_accounts.centre_id` (`RESTRICT`), `admin_institute_access_grants.centre_id` (`CASCADE`), `admin_institute_sessions.centre_id` (`CASCADE`)
  - `institute_courses.centre_id` (`CASCADE` — courses themselves **retained**)
  - `institute_inquiries.centre_id` (`SET NULL` — historical inquiries **retained/detached**)
  - `student_inquiries.centre_id` (`SET NULL` — unapproved deleted, accepted/ACETECH retained/detached)
  - `student_courses.centre_id` (`SET NULL` — exclusively owned students deleted, **multi-institute shared students retained**, cert/ACETECH protected)
  - `certificate_requests.centre_id` (`RESTRICT`), `certificates.shared_centre_id` (app-level), `institute_payments.centre_id` (`RESTRICT`), `institute_payment_allocations` (indirect via request/payment)
  - `notifications` (app-level `recipient_type='institute'` / `entity_type='centre'`), `app_settings` (`delete_permissions_institutes` JSON key), `owner_photo` file.
- **`students`:**
  - `student_courses.student_id` (`CASCADE`), `student_accounts.student_id` (`SET NULL`) → `student_account_tokens.account_id` (`CASCADE` indirect)
  - `student_inquiries.approved_student_id` (`SET NULL` — retained/detached)
  - `certificate_requests.student_id` (`RESTRICT`) → `institute_payment_allocations.certificate_request_id` (`RESTRICT`) → `institute_payments` (**shared payment NEVER deleted!**)
  - `certificates.student_id` (`CASCADE` in SQL — **explicitly blocked/protected in PHP service!**)
  - `notifications` (app-level), `source_system='ACETECH'`, `profile_photo` file.
- **`courses`:**
  - `institute_courses.course_id` (`CASCADE`), `student_inquiry_courses.course_id` (`CASCADE`)
  - `student_courses.course_id` (`CASCADE` in SQL — **blocks hard delete, offers Archive!**)
  - `certificate_requests.course_id` (`RESTRICT`), `certificates.course_id` (`SET NULL` — **blocks hard delete, offers Archive!**)
  - `thumbnail_path` & `syllabus` files.
- **`course_categories`:**
  - `courses.category_id` (`SET NULL`) — offers `detach` (Uncategorized), `move` (reassign to target category), or `cascade_courses` (deletes unused courses only, preserves courses with enrollments/requests/certs as Uncategorized).
- **`student_inquiries`:**
  - `student_inquiry_courses.inquiry_id` (`CASCADE`), `approved_student_id` (preserves linked student, protects accepted/ACETECH inquiries), `profile_photo` file.
- **`institute_inquiries`:**
  - `centre_id` (preserves linked authorized centre, protects approved applications), `owner_photo` file.

---

## 3. Security & Safety Guarantees
- **Permission Gate:** Module toggle OFF hides UI and blocks `admin/ajax/deletion.php` (`HTTP 403`).
- **Advanced Confirmation:** Dependent/cascade/high-impact deletions require highest admin role, explicit reason (min 5 chars), typed record identifier match, confirmation checkbox, acting admin password re-authentication (`verifyActingAdminReauth()`), CSRF token, and single-use session-bound plan token (`TTL = 10 min`).
- **Staleness & Concurrency:** SHA-256 dependency fingerprint checked both pre-transaction and inside `SELECT ... FOR UPDATE`; concurrent changes abort cleanly with `HTTP 409`.
- **Backup & Encryption:** Writes redacted JSON snapshots (secrets stripped to `[REDACTED]`) encrypted with `AES-256-GCM` when `APP_KEY` is set to `storage/private/deletion_backups/` (blocked from HTTP via `.htaccess`). Aborts high-impact deletion if snapshot cannot be created/verified.
- **No Shortcuts:** Zero `SET FOREIGN_KEY_CHECKS=0`, zero `TRUNCATE`/`DROP TABLE`, zero arbitrary SQL execution, zero credential leaks in logs or backups.
- **Institute Isolation:** Institute Admin portal remains limited to eligible uncertified normal deletion of its own records; no unrestricted cascade deletion and no Delete Permissions settings page inside Institute Admin.

---

## 4. Real Bug Found & Fixed During Live Browser Testing
- On Windows NTFS, PHP's `is_writable()` falsely returned `false` on `storage/private/deletion_backups/` (`ReadOnly, Directory` flag). The safety gate correctly aborted deletion without altering the DB. Fixed `ensureDeletionBackupDir()` in `functions/record_deletion.php` with a real write-and-unlink probe fallback.

---

## 5. Executed Test Results (`acesd_dep_test`)

### Backend Unit & Security Suite (`run_dep_unit_tests.php`): **29 / 29 PASS**
- Protected institute `#1` preview detects ACETECH, issued cert, verified payment, account, shared student; blocks hard delete; allows Archive/Suspend.
- Cascade institute `#2` marks exclusive student `#2` `Permanently Delete` and multi-institute shared student `#3` `Retain`; zero duplicate `table:id` items.
- Wrong admin password (`403`), invalid typed confirmation (`400`), plan replay, non-highest editor role (`403`), and stale preview (`409`) all blocked.
- Cascade institute `#2` deletes cleanly (`notifications: 2`, `student_inquiries: 1`, `student_courses: 2`, `students: 1`, `institute_accounts: 1`, `centres: 1`, detached `institute_courses: 2`); shared student `#3` and course `#1` preserved; AES-256-GCM recovery snapshot created with zero credential leaks.
- Certified student `#1` (shows shared payment retained), ACETECH student `#4`, course `#1` with enrollments (Archive allowed, Delete blocked), approved student & institute inquiries all properly protected.
- Category `move` and `cascade_courses` (deletes unused course `#3`, preserves used course `#4` as Uncategorized) verified.
- Independent clean centre `#3` and pending institute inquiry `#2` delete cleanly.
- Activity logs record redacted execution summaries (`logs=5`, `leaks=0`).

### Live Headless Chrome CDP Verification (`cdp_dep_verify.mjs`): **7 / 7 PASS**
- Protected Institute `#1` modal opens with 9 expandable groups, ACETECH notice, and blocked banner.
- Cascade Institute `#2` modal displays exclusive `Permanently Delete` and shared `Retain` students, completes Step 1 → Step 2 → Step 3 (`Deletion Complete` + AES-256-GCM snapshot ref + per-table breakdown), and removes Centre `#2` after reload while keeping `#1`.
- Mobile `390px` Category modal opens as responsive bottom sheet with 3 resolution options and zero horizontal overflow.
- **0** browser console errors, **0** uncaught JS exceptions.

### Screenshots Captured (`screenshots_dep/`)
- `dep-modal-protected-institute.png`
- `dep-modal-cascade-step1.png`
- `dep-modal-cascade-step2.png`
- `dep-modal-cascade-result.png`
- `dep-modal-category-mobile-390.png`
