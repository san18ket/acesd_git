# ACESD Application & Multi-Tenant Security Audit Report

**Audit Scope:** Full OWASP & Multi-Tenant Isolation Audit (`admin/`, `institute/`, `api/`, `student/`, public routes, file storage, session contexts, `.htaccess`)  
**Audit Date:** `2026-12-14`  
**Security Findings Resolved:** `0` unresolved Critical/High defects locally

---

## 1. Authentication, Sessions & Context Separation

- **Four Isolated Auth Contexts:**
  1. Main ACESD Administrators (`users` / admin session keys).
  2. External Institute Portal Accounts (`institute_accounts` / isolated institute session namespace via `institute/includes/auth.php`).
  3. Student Portal & LMS Accounts (`student/`).
  4. Delegated Administrator Institute View/Manage Sessions (`admin_institute_access_grants` + `admin_institute_sessions` scoped via `dctx` query parameter / context token — never a single global `current_institute_id` session variable).
- **Password & First-Login Security:**
  - `password_hash(..., PASSWORD_BCRYPT)` / `password_verify()` enforced for institute portal accounts; temporary credentials shown once upon approval/reset.
  - Mandatory `must_change_password` gate on `institute/login.php` redirects directly to `institute/change-password.php` until rotated.
  - Rate limiting / login throttling verified on admin, institute, and public endpoints.
  - Suspended or inactive institutes/accounts are denied authentication (`ATP-PART-05`).
- **Portal Isolation & Revocation Verified (`ATP-ADMIN-01` & `BRW-MTAB-01`):**
  - Opening Institute A in Tab 2 and Institute B in Tab 3 preserves completely independent active contexts across reloads, View Mode vs Manage Mode toggles, and isolated Exit View actions.
  - Main Admin logout invalidates active delegated administrator sessions cleanly without breaking normal portal session separation.

---

## 2. Multi-Tenant Authorization & Object-Level Access Control

- **Automated PHP Audit (`audit_security.php`):**
  - `0` `institute/` pages missing `institute/includes/auth.php`.
  - `0` `admin/` pages missing `admin/includes/auth_check.php`.
- **Delegated Read-Only Enforcement:**
  - `View Mode` enforces backend mutation denial inside `institute/includes/auth.php` across POST handlers and action scripts regardless of frontend button visibility.
  - `Manage Mode` records true originating `admin_user_id` attribution on every mutation rather than attributing actions to the institute login user.
- **Cross-Tenant Guards Verified (`ATP-SEC-01`, `ATP-REG-02`, `ATP-PAY-01`):**
  - Institute A cannot view Institute B's students, accept Institute B's student inquiries, complete Institute B's enrollments, request/view Institute B's certificates, or allocate payments against Institute B's certificate requests.
  - Backend student registration on `enroll.php` (`institute_registration`) derives institute ownership strictly from the authenticated portal session — never from client-supplied hidden `centre_id` or `centre_code` fields (`HTTP-SEC-01` rejected anonymous POST with `403`).

---

## 3. OWASP Vulnerability & File Exposure Audit

| Security Domain | Controls Verified & Hardened | Audit Status |
|---|---|---|
| **SQL Injection** | Native PDO prepared statements (`ATTR_EMULATE_PREPARES => false`). All 12 `->query(...)` dynamic strings audited in `audit_security.php` use strictly whitelisted internal table/column names in schema migrators and `reports.php` (never user input). | **Passed** |
| **XSS & Output Escaping** | Centralized `e()` (`htmlspecialchars` UTF-8) used consistently on user/DB output; JSON payloads sanitized when rendered in JS modals. | **Passed** |
| **CSRF Protection** | `ensureCsrfToken()` / `verifyCsrfToken()` enforced on all state-changing POST forms & JSON APIs (verified in `audit_security.php`; only read-only PRG lookup `studentverification.php` uses POST without mutation). | **Passed** |
| **Financial & Concurrency Race Conditions** | Transactional locks & constraints guard duplicate partner approval (`ATP-PART-04`), duplicate active cert requests (`active_student_course_id`), duplicate verified transaction refs (`ATP-PAY-02`), payment over-allocation (`ATP-PAY-01`), and silent financial record mutation. | **Passed** |
| **API Input Bounds** | Added `65536` byte request body limit (`413`) + malformed JSON guard (`400`) in `api/partner.php`, and HTTP `405` guard for non-GET calls in `institute/api/index.php`. | **Hardened & Verified** |
| **Sensitive Directory & Secret Protection** | Confirmed `Require all denied` / `Deny from all` `.htaccess` protection across `config/`, `functions/`, `database/`, `includes/` (**added**), `storage/`, `storage/private/`, `storage/private/payment_proofs/` (**added**), and `uploads/students/`. HTTP checks returned `403` on `.env` and `storage/private/payment_proofs/.htaccess`. | **Hardened & Verified** |
| **CSV Formula Injection** | `sanitizeCsvCell()` prefixes leading `=`, `+`, `-`, `@`, `\t`, `\r` characters with `'` (`ATP-RPT-01`). | **Passed** |
| **Dependency Vulnerabilities** | `npm audit --omit=dev` reported `found 0 vulnerabilities`. Release ZIP explicitly excludes `.env`, `.git`, `node_modules`, logs, backups, and test data. | **Passed** |
