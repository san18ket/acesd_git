# ACESD Certification Management System — Final Test & Verification Report

**Report Date:** 2026-12-16  
**Scope:** Post-correction verification after fixing `correction_required` certificate eligibility/fee-waiver checks in [`functions/certificate_requests.php`](functions/certificate_requests.php), final dependency check, complete database cleanup removing all LMS/online purchasing schema remnants, corrective migration 014, and production release package regeneration.

## 1. Corrections Applied in Final Pass

- **`functions/certificate_requests.php`**:
  - Removed `'correction_required'` from `$canWaiveFee` inside `evaluateCertificateRequestEligibility()` and unified `$canWaiveFee` with eligibility preconditions (`$noDupCert && $scUncertified && $scCompleted && $scOwnerOk && $centreOk && $studentOk && in_array($st, ['pending', 'under_review', 'approved'], true)`).
  - Updated `reviewCertificateRequest(..., 'waive_fee', ...)` to reject `'correction_required'` and `'rejected'` requests, verify live pending payment blocks, and enforce `evaluateCertificateRequestEligibility()` on the server (preventing direct POST waiver bypasses for unresolved corrections or incomplete enrollments).
  - Added explicit `correction_required` and `rejected` guard error messages in `prepareSpecialCertificateAuthorization()` and `authorize_and_issue`.
- **Dependency Check for Unused Files**:
  - Previously removed unused LMS/checkout modules (`functions/lms_content.php`, `functions/learning_progress.php`, `functions/orders_payments.php`).
  - Audited remaining PHP/JS helpers (`admin/certificates/certify.php`, `admin/students/rejected.php`, `institute/students/bulk-register.php`, `api/lms.php`, `student-login.php`, `assets/js/image-preview.js`, `admin/assets/js/sidebar_navbar.js`); all are actively referenced, so no further deletions were made.
- **Database Cleanup — LMS & Online Purchasing Schema Removal** (Migration 013):
  - **Removed tables** (no longer in active database): `course_modules`, `course_lessons`, `course_resources`, `student_lesson_progress`, `orders`, `order_items`, `payments`.
  - **No archive tables created** in active database — historical data preserved via external SQL backups outside public web directory.
  - **Removed obsolete column**: `student_courses.order_id` (dropped by migration 013).
  - **Updated enum**: `student_courses.enrollment_source` now only allows `'manual'`, `'inquiry'` (removed `'sandbox_order'`, `'order'`).
  - **Removed FK constraints**: `fk_student_courses_order`, `fk_slp_*`, `fk_cr_lesson`, `fk_cl_module`, `fk_cm_course`, `fk_pay_order`, `fk_pay_account`, `fk_oi_order`, `fk_oi_course`, `fk_ord_account`, `fk_ord_student`.
  - **Cleaned code references**:
    - `functions/reports.php`: Removed `progress` report case (used LMS tables), removed `orders`/`payments` financial summary section, cleaned `getAdminDashboardMetrics()` return values.
    - `functions/enrollments.php`: Removed `order_id` references from `grantCourseEnrollment()` and `listEnrollmentsAdmin()`, updated allowed `enrollment_source` values.
    - `functions/auth.php`: Removed obsolete permissions `lms_content_manage`, `progress_manage`, `orders_view`, `payments_manage`, `sandbox_test`.
    - `database/schema.sql`: Fresh install schema no longer includes `order_id` column or obsolete enum values.
    - `database/tables/lms.php`: Fresh install enrichment uses clean enum values.
    - `database/migrations.php`: `verifyDatabaseCompatibility()` no longer expects `order_id` column.
  - **Preserved**: All certification tables (`institute_payments`, `institute_payment_allocations`, `certificates`, `certificate_requests`, etc.) and ACETECH integration tables (`students`, `courses`, `student_courses`, `certificates`, `import_batches`).
- **Corrective Migration 014 — Finalize LMS Schema Cleanup** (`database/migrations/014_finalize_lms_schema_cleanup.php`):
  - Idempotent safety net: removes archive tables (`archive_course_modules`, `archive_course_lessons`, `archive_course_resources`, `archive_student_lesson_progress`, `archive_orders`, `archive_order_items`, `archive_payments`) if they exist.
  - Removes original LMS/purchasing tables (`course_modules`, `course_lessons`, `course_resources`, `student_lesson_progress`, `orders`, `order_items`, `payments`) if any remain.
  - Drops all related FK constraints (`fk_slp_*`, `fk_cr_lesson`, `fk_cl_module`, `fk_cm_course`, `fk_pay_order`, `fk_pay_account`, `fk_oi_order`, `fk_oi_course`, `fk_ord_account`, `fk_ord_student`, `fk_student_courses_order`).
  - Removes `student_courses.order_id` column if still present.
  - Updates `student_courses.enrollment_source` ENUM to remove deprecated `'sandbox_order'` and `'order'` values.
  - Safe to run whether or not migration 013 has been applied; does not create archive tables.
  - `LATEST_SCHEMA_VERSION` updated to 14 in `database/migrations.php`.

## 2. Automated Verification Results (Executed After Final Code Edit)

| Verification Suite | Scope | Result |
|---|---|---|
| **PHP Syntax Validation** (`php -l`) | All `172` retained `.php` files | **172 checked, 0 errors** |
| **Vite Production Build & Asset Check** (`npm run build && npm run verify:build`) | All CSS/JS bundles (`public`, `frontend`, `auth`, `admin`, `shared-forms`), fonts, manifest, `index.php` sync | **Passed (`651ms`)** |
| **Production NPM Audit** (`npm audit --omit=dev`) | Runtime/production dependencies | **0 vulnerabilities** |
| **Backend Workflow, Financial, Security & Isolated DB Suite** | CSRF, Global Certification Charge bounds/`₹0`, Institute approval + portal login, Student inquiry -> approval -> ₹500 snapshot & historical preservation, Cross-institute isolation, Course completion + Cert request, All 8 payment/waiver combinations, **`correction_required` regression**, 2-step token bypass/tamper/replay defense, Physical `Issued`/`Delivered` + Public QR verify, ACETECH direct `addStudent`/`certifyStudentCourse`, Isolated MySQL fresh install + `v11 -> v12` upgrade + idempotency + `verifyDatabaseCompatibility`, **Migration 013 & 014 idempotent execution + fresh install + upgrade from archive-tables DB + FK integrity** | **62 checks run, 0 failures** |
| **Playwright Responsive Browser Suite** (`1280x800`, `768x1024`, `390x844`) | 9 public routes, 19 Admin Panel routes + View Details & Special Authorization Step 1 token generation + `#bottomNavFab` mobile drawer, 12 desktop + 3 mobile Institute Portal routes, Student & Owner photo upload instant preview + remove widget, zero digital certificate download/PDF/print/share buttons, zero PHP/console/CSP/HTTP >= 400 errors, zero horizontal overflow | **57 checks run, 0 failures** |

## 3. Production & cPanel Readiness Status

- **Release Package:** `ACESD-FINAL-RELEASE.zip` regenerated from the latest verified source code and production assets.
- **Excluded From Package:** `.env`, `.git/`, `node_modules/`, `assets/src/`, `scripts/`, `*.sql`, `*.bak`, `*.log`, `.init.lock`, test/private storage contents (`storage/logs/*`, `storage/private/*`), runtime upload contents under `uploads/students/`, `uploads/institute_owners/`, `uploads/payment_proofs/`, development audit reports, development fix scripts (`fix_*.php`), and nested release ZIPs.
- **Included Security/Config Baseline:** `.env.example`, Apache `.htaccess` protection rules across root, `config/`, `database/`, `functions/`, `includes/`, `storage/`, `uploads/`, plus `PRODUCTION_DEPLOYMENT_GUIDE.md` and database migrations `001..014`.
- **Final Database Schema:** 31 tables (no LMS, no online purchasing, no archive tables in active DB). Verified: `students`, `student_courses`, `student_inquiries`, `student_inquiry_courses`, `certificates`, `certificate_courses`, `certificate_requests`, `centres`, `institute_inquiries`, `institute_accounts`, `institute_courses`, `admin_institute_access_grants`, `admin_institute_sessions`, `institute_payments`, `institute_payment_allocations`, `app_settings`, `courses`, `course_categories`, `users`, `student_accounts`, `student_account_tokens`, `admin_activity_logs`, `reference_sequences`, `notifications`, `schema_migrations`, `import_batches`, `company_details`, `hero_section`, `about`, `gallery`, `newsletter_subscribers`.
- **Release ZIP Integrity Verification:**
  - ZIP size: 3.57 MB, 318 entries
  - All mandatory files present: `database/schema.sql`, `database/migrations/014_finalize_lms_schema_cleanup.php`, `database/migrations/013_remove_unused_lms_schema.php`, `.env.example`, `PRODUCTION_DEPLOYMENT_GUIDE.md`, `FINAL_TEST_REPORT.md`, `config/app.php`, `config/bootstrap.php`, `config/db.php`, `config/env.php`, all migrations `001..014`
  - Exclusions verified: `assets/src/` (16 files excluded), `uploads/*` files (runtime uploads excluded, directory structure with `.htaccess` preserved), `storage/private/payment_proofs/*` files excluded, `.git/`, `node_modules/`, `fix_*.php`, audit reports, `CHANGELOG.md`, `README.md`, `package*.json`, `vite.config.js`
  - SHA-256 of packaged `database/schema.sql` and `database/migrations/014_finalize_lms_schema_cleanup.php` match current source files

## 4. External Verification Blockers (Not Locally Executable)

The following host-level checks cannot be verified from the local CLI/built-in PHP server workspace and must be confirmed on the target cPanel deployment:
1. Live cPanel Apache `.htaccess` rule enforcement (`RewriteEngine`, directory protection, MIME/CSP headers under production vhost).
2. Production MySQL credentials, `DB_AUTO_CREATE`/`DB_AUTO_MIGRATE` lockdown in `.env`, and production SMTP email transport delivery.
3. End-to-end integration test against the separate external ACETECH application codebase/database host (unavailable in this repository; local ACETECH direct-model schema/API compatibility was verified — legacy `INSERT`/`UPDATE` on `students`, `courses`, `student_courses` with `source_system='ACETECH'` verified via compatibility triggers).
4. External SQL backup verification for historical LMS/purchasing data (archived tables not in active DB; backup scripts to be run manually pre-deployment).
