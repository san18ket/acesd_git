# ACESD Production Deployment Guide (cPanel / `https://acesd.in`)

## 1. Server & Environment Requirements
- **PHP:** `8.2+` (with `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, `json`, `ctype`)
- **Database:** MySQL `8.0.x` or MariaDB `10.4+` (`utf8mb4` / `utf8mb4_unicode_ci`)
- **HTTPS:** SSL/TLS enabled on `https://acesd.in` with `SESSION_SECURE=true`

---

## 2. Mandatory Pre-Deployment Backups (Do Before Upload)
1. **Database Backup:** Export the complete live ACESD MySQL database via cPanel phpMyAdmin or `mysqldump --single-transaction --routines --triggers`.
2. **Application Backup:** Archive existing `public_html` application files cleanly.
3. **Preserve Historical Media & Logs:** Back up and DO NOT overwrite existing folders containing live student photos, official certificates/company logos (`uploads/students/`, `uploads/company/`, `uploads/courses/`), or production `.env`.

---

## 3. Production `.env` Configuration
Configure the centralized `.env` (never committed to git and never overwritten by deployment ZIP):

```env
APP_NAME="ACESD Official Portal"
APP_ENV=production
APP_DEBUG=false
APP_URL="https://acesd.in"
APP_TIMEZONE=Asia/Kolkata

DB_HOST=localhost
DB_PORT=3306
DB_NAME=<production_acesd_db>
DB_USER=<least_privilege_db_user>
DB_PASS="<strong_db_password>"
DB_CHARSET=utf8mb4

DB_AUTO_CREATE=false
DB_AUTO_MIGRATE=false
APP_SETUP_ENABLED=false

SESSION_SECURE=true
SESSION_SAME_SITE=Lax

PAYMENT_MODE=disabled
PAYMENT_TEST_ENABLED=false
```

> **Note:** `PAYMENT_MODE=disabled` cleanly disables sandbox LMS checkout while keeping Authorized Institute manual certification fee recording (`institute/payments/` and `admin/institute-payments/`) fully operational.

---

## 4. Controlled File Deployment & Migration Steps
1. Upload and extract `ACESD-FINAL-RELEASE.zip` into a staging folder or directly into target docroot **without deleting** existing `uploads/` files or `.env`.
2. Verify directory permissions:
   - PHP/asset files: `0644`, Directories: `0755`
   - Writable runtime paths: `storage/logs/`, `storage/cache/`, `storage/private/payment_proofs/`, `uploads/` (`0755` writable by PHP/Apache user).
   - Ensure `storage/.htaccess` and root `.htaccess` are present and active (`AllowOverride All` / Apache `.htaccess` honored).
3. Run database migration once from SSH/CLI (or temporarily enable `DB_AUTO_MIGRATE=true` on staging only if CLI is unavailable, then immediately revert to `false`):
   ```bash
   php database/migrate.php
   php database/migrate.php --verify
   ```
   Confirm output reads: `Schema version: 14 (latest: 14)` and `Triggers: OK`.

   > **Warning — Migrations 013 & 014:** These migrations drop the discontinued LMS/purchasing tables (`course_modules`, `course_lessons`, `course_resources`, `student_lesson_progress`, `orders`, `order_items`, `payments`). Ensure an independently verified database backup exists before running. These operations are idempotent and safe to re-run if the tables are already absent.

---

## 5. ACETECH Integration Compatibility Check
1. Confirm existing ACETECH transfer credentials (`DB_HOST`, `DB_NAME`, `students`, `courses`, `student_courses`) remain untouched.
2. Perform an authorized smoke check verifying an ACETECH-origin student still resolves with `source_system = 'ACETECH'` and `centre_id IS NULL`.

---

## 6. Post-Deployment Smoke Tests
1. **Public Routes:** Load `https://acesd.in/`, `become-a-partner.php`, `verify-institute.php`, `enroll.php`, `verify-certificate.php`. Verify HTTP `200`, brand styling, and navbar order (`Home` before `Courses`).
2. **Security Exposure Check:** Confirm `https://acesd.in/.env` and `https://acesd.in/storage/private/` return `403` / `404`.
3. **Admin & Delegated Access Check:** Sign into Admin Panel, verify existing students/certificates intact, approve a test/internal check or inspect **Authorised Centres**, and verify **Open Institute Portal** opens in a new tab with the read-only `ACESD Administrator Access` banner.

---

## 7. Rollback & Data Reconciliation Procedure
If deployment must be rolled back:
1. Temporarily place a maintenance page or restrict public traffic.
2. Restore the pre-deployment application files snapshot and `.env`.
3. Before overwriting any live database, export any new inquiries/payments/registrations created post-upgrade (from `institute_inquiries`, `institute_payments`, `certificate_requests`, `students`, `student_courses`) so business records created during the window can be reconciled before restoring the pre-migration SQL dump.
