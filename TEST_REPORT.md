# ACESD — Fresh Verification & Testing Report (Post Frontend Integration)

**Environment Tested:**
- **PHP CLI / Apache Runtime:** `PHP 8.2.12` (`pdo`, `pdo_mysql`, `mbstring`, `fileinfo`, `json`, `session`, `openssl`, `curl`, `gd`, `zip`, `zlib` loaded)
- **Database Engine:** `MariaDB 10.4.32` (`InnoDB`, `utf8mb4_unicode_ci`)
- **Web Server:** `Apache/2.4.58 (Win64)` with `.htaccess` active (`DirectoryIndex index.php index.html`)
- **Node.js / npm:** `v26.13.0` / `npm 11.20.0` (Windows local build workstation)
- **Browser Engine:** `Google Chrome` via headless Chrome DevTools Protocol (CDP)
- **Database Schema:** `LATEST_SCHEMA_VERSION = 5` (`24` tables, `246` columns; migrations `001`–`005` applied, unchanged)
- **PHP Source Inventory:** `102` `.php` files (`0` syntax errors via `php -l`)

---

## 1. Frontend & Backend Integration Summary

1. **Approved Frontend Preservation (`index.php`, `assets/src/css/public.css`, `assets/src/js/public.js`, `assets/src/js/icons.js`, `assets/images/`):**
   - Preserved the exact visual design from `ACESD1` (colors, `Onest` typography, hero spotlight grid, interactive 5-plate isometric core, course carousel, How It Works section, certificate specimen & interactive preview, modals, and dithered footer).
   - Isolated public CSS (`publicCss`) and JS (`publicJs`) as separate Vite entry points so Admin Panel (`adminCss`/`adminJs`), Admin Login (`authCss`/`authJs`), and Verification pages (`frontendCss`) remain unaffected.
2. **Real Backend Connections:**
   - **Courses:** `index.php` queries `getAllActiveCourses()` (`status = 1`) with authoritative pricing via `resolveCoursePricing()`, published module outlines via `getCourseOutlineTree()`, and printable/PDF syllabus links via `download_syllabus.php?id=...`.
   - **Enrollment Inquiries:** `#enroll-form` posts JSON + CSRF token to `api/lms.php?action=student_inquiry` (`createInquiry()`). Strengthened `createInquiry()` in `functions/inquiries.php` to enforce `status = 1` (published courses only) before inquiry creation.
   - **Student Auth & Dashboard:** `#login-form` and `#logout-btn` connect to `api/lms.php?action=student_login`, `student_me`, `student_logout`, and `csrf`, preserving session isolation from `admin_id`.
   - **Certificate Verification:** `#verify-form` queries `verify_certificate.php?format=json&query=...` against real `certificates` / `students` records (handling valid, missing, and revoked certificates).

---

## 2. Executed Verification Suites

| Suite | Scope Verified | Result |
|---|---|---|
| PHP Syntax Lint | All `102` workspace PHP files via `php -l` | **Passed** (`102/102`, `0` failures) |
| Clean Asset Pipeline | `npm run build`, `npm run verify:build`, `npm audit` | **Passed** (`7/7` Vite entries verified, `0` vulnerabilities) |
| Database Preservation | Live `acesd_db` (`v5`, `24` tables, `246` cols; `users=1, courses=1, gallery=5, hero_section=1, company_details=1, about=1, schema_migrations=5`) | **Passed** (`0` unauthorized schema/data changes) |
| Isolated DB Regression | `24` backend/security/concurrency checks on isolated `acesd_test_iso` (published/draft filter, inquiry validation, admin accept, student auth/suspension/session isolation, cert issue/verify/revoke, sandbox order/payment fulfillment, admin listings) | **Passed** (`24/24`) |
| Apache HTTP & Access Rules | `16` HTTP route & `.htaccess` checks (`200`, `401`, `403`, `404`) | **Passed** (`16/16`) |
| Visual Parity & Responsive UI | Chrome CDP screenshots across `320px`–`1920px` (`9` viewports + interactive states) compared against original `ACESD1` (`99.10%`–`100.00%` pixel match, `0` console/JS errors, `0` failed network requests) | **Passed** |
| E2E Browser & Admin Regression | Isolated E2E Chrome session testing inquiry submit (`APP-2026-0001`), cert valid/missing/revoked, student login/persist/logout, newsletter status, and `13/13` Admin pages (`hasPublicCss=false`) | **Passed** (`10/10` E2E assertions) |

---

## 3. Environment-Limited / Approval-Pending Items

- **Pending Owner Approval (No unauthorized schema/design edits performed):**
  - Course categories (`courses` table has no category column; unsupported category buttons show an honest notice instead of fabricating results).
  - Enrollment `degree` and `batch_timing` fields (not in `student_inquiries` schema) and success modal confirmation wording (`Enrollment Request Confirmed!`).
  - Newsletter subscription backend (`#footer-subscribe-form` reports disabled status honestly).
  - Enrollment-number login identifier (`attemptStudentLogin()` authenticates by registered email).
  - Hero static claims (`10K+ CSE Students`, `4.9/5 Course Rating`, `Reg. No. E-3864`) and Admin `hero_section`/`about`/`gallery`/`centres` module mapping.
- **Infrastructure Verification Deferred to Controlled Deployment:**
  - Oracle MySQL 8.0+ live runtime, Linux `npm ci` build, live SMTP (`MAIL_DRIVER=smtp`), cPanel HTTPS (`acesd.in`), and secret rotation.

**Release Classification:** **INTEGRATION RELEASE CANDIDATE — VERIFICATION REQUIRED**
