# ACESD — Final Production Readiness & Security Audit Report

**Project:** ACESD — Academy of Computer Education & Skill Development (`https://acesd.in/`)  
**Workspace:** `e:\All-Projects\MY-PROJECTS\PHP-Projects\acesd-project`  
**Audit Date:** 2026-12-11  
**Readiness Classification:** **`STAGING READY`** (Local staging, isolated MariaDB, SMTP socket capture, strict CSP, responsive browser E2E, and clean production ZIP boot verified; live cPanel hosting, real SMTP credentials, live HTTPS + HSTS, and Oracle MySQL 8 runtime verification depend on target production server deployment).

---

## 1. Initial Project Condition

Prior to this audit and remediation cycle, ACESD ran on schema v5 (`24` tables, `246` columns) with the merged public frontend (`index.php`), dedicated `syllabus.php` and `enroll.php` pages, `api/lms.php`, Vite/Tailwind v4 build pipeline, and the existing Admin Panel (`admin/`).

Baseline audit findings revealed several production-readiness gaps:

- Non-atomic `MAX(...) + 1` reference number generation for inquiry applications, student IDs, account codes, and certificate IDs, vulnerable to concurrent race conditions.
- Inquiry submission lacked transactional locking and idempotency-key enforcement against double-clicks, browser refreshes, and concurrent duplicate POSTs.
- API handler (`api/lms.php`) and `config/bootstrap.php` lacked strict HTTP method/content-type enforcement, payload size bounds, consistent JSON status codes (`400`, `405`, `409`, `413`, `415`, `422`, `429`, `503`), and output buffering against stray PHP notices.
- `config/app.php` referenced `E_STRICT`, deprecated on PHP 8.4+.
- Rate limiting in `functions/auth.php` was missing CIDR-aware trusted-proxy handling and opportunistic cleanup, and `verify_certificate.php` / `studentverification.php` lacked endpoint throttling. `logoutAdmin()` could disrupt concurrent student sessions.
- `functions/mailer.php` relied only on PHP `mail()` without authenticated SMTP (`ssl://` / `STARTTLS` + `AUTH LOGIN`) or branded HTML email templates.
- Course category filtering on `index.php` had no `course_categories` table, Admin CRUD, or `courses.category_id` foreign key.
- Newsletter subscription form in `includes/public_footer.php` had no backend storage, explicit consent record, CSRF/rate-limited API endpoint, unsubscribe flow, or Admin subscriber panel.
- Homepage hero KPI badges contained static placeholder figures (`10K+`, `4.9/5`) instead of database-driven counts.
- `functions/uploads.php` lacked strict blocking of double-extension filenames (`shell.php.jpg`), executable HTML/SVG payloads, `%PDF-` magic header checks, and image verification via `getimagesize()`.
- Public CSP allowed broader sources or missed explicit `form-action 'self'` / tight script/object restrictions; `.htaccess` needed duplicate-safe `Header setifempty`, gzip compression, static caching, and SEO files (`robots.txt`, `sitemap.php`).

---

## 2. Identified Issues, Severity, Root Causes, and Implemented Fixes

| ID | Issue Summary | Severity | Root Cause | Implemented Fix |
|---|---|---|---|---|
| `AUD-01` | Concurrent race condition in application, student, account, and certificate reference IDs | High | `MAX(...) + 1` SELECT outside atomic lock table; truncated/colliding IDs past `9,999` or at year rollover | Added `reference_sequences` table (`schema_migrations` v6) and `nextAtomicSequence()` using transactional `INSERT IGNORE` + `SELECT ... FOR UPDATE` + initial `SUBSTRING_INDEX` max seeding, supporting `>9,999` and year rollovers across `inquiries.php`, `students.php`, `student_accounts.php`, `certificates.php`. |
| `AUD-02` | Duplicate inquiry submissions under rapid retries, double-click, or parallel requests | High | Validation and insert performed without row locks or client/server idempotency token | Added `student_inquiries.idempotency_key` (`UNIQUE`) + composite indexes (`idx_inq_status_email`, `idx_inq_status_mobile`); transactional `FOR UPDATE` locking in `createInquiry()`, consistent lowercase email and `+91`/`0`-stripped mobile normalization, HTTP `409` duplicate response on same-course pending inquiries (while preserving different courses / post-review repeats), plus bounded 3-attempt transient retry. Added `#enroll-idempotency-key` in `enroll.php` and `assets/src/js/public.js`. |
| `AUD-03` | Inconsistent API error handling, missing method/content-type/size checks, and raw PHP error leakage | High | `api/lms.php` did not buffer output or enforce method allowlists, `Content-Type`, JSON decode errors, or `1MB` body limit; `bootstrap.php` could emit HTML for failed JSON requests | Added `ob_start()`, HTTP method validation (`405` + `Allow`), `Content-Type: application/json` enforcement (`415`), empty/malformed JSON (`400`), 1MB size limit (`413`), `201` for `student_register`, `409` for duplicates, and JSON `503` response on bootstrap `.env` failure in `config/bootstrap.php`. |
| `AUD-04` | Trusted-proxy spoofing risk, missing cert rate-limiting, session bleed, and missing password rehash | High | Raw forwarded header risk without CIDR allowlist; `verify_certificate.php` / `studentverification.php` unthrottled; `logoutAdmin()` could wipe student session | Added CIDR-aware `resolveClientIp()` honoring `X-Forwarded-For` strictly for `TRUSTED_PROXIES`, atomic `consumeRateLimit()` with opportunistic cleanup + `Retry-After` headers (`429`), rate limits (`45/60s`) on both certificate verification endpoints, isolated `logoutAdmin()` key removal, and `password_needs_rehash()` upgrades on admin & student login. |
| `AUD-05` | Email delivery relied on local `mail()` without authenticated SMTP or HTML branding | Medium | `functions/mailer.php` lacked SMTP transport, TLS/STARTTLS negotiation, and structured template rendering | Implemented zero-external-bloat pure-PHP RFC-5321/4954 SMTP socket client (`sendViaSmtpSocket`: `ssl://`, `STARTTLS`, `AUTH LOGIN`, timeout config, multipart/alternative HTML + plain text via `renderAcesdEmailHtml()`) + `MAIL_PASSWORD` redaction in `redactSensitiveLogData()`. |
| `AUD-06` | Incomplete course category filtering & missing Admin category management | Medium | Schema v5 had no `course_categories` table or `courses.category_id` column | Added `course_categories` table and `courses.category_id` FK (`ON DELETE SET NULL`), Admin Category Manager (`admin/categories/index.php`), category selector in course forms, public `categories` GET & `category` filter on `api/lms.php`, dynamic filter pills in `index.php`, and category badge on `syllabus.php`. |
| `AUD-07` | Non-functional footer newsletter form without consent tracking or backend storage | Medium | Footer form in `includes/public_footer.php` had no database table, API endpoint, consent logging, or unsubscribe link | Added `newsletter_subscribers` table (`email` UNIQUE, `unsubscribe_token` UNIQUE, `consent_given`, `consent_text`, `consent_source`, `ip_hash`), `functions/newsletter.php`, `#df-consent` checkbox, AJAX submission in `assets/src/js/public.js`, CSRF-confirmed `unsubscribe.php`, and `admin/newsletter/index.php` (with formula-safe CSV export). |
| `AUD-08` | Static/fabricated homepage hero metrics (`10K+`, `4.9/5`) | Medium | Hardcoded marketing copy mismatched real institutional state | Replaced placeholder counters in `index.php` with real active database counts (`Published Course(s)`, `Verified Certificate(s)`, `Reg. E-3864`) with `sm:whitespace-nowrap` layout preservation. |
| `AUD-09` | Upload validation gaps for double extensions, SVG/HTML, and malformed image/PDF payloads | High | Extension-only checks insufficient against crafted multi-extension files or non-PDF bytes | Hardened `functions/uploads.php`: blocked double-extension scripts (`*.php.jpg`), rejected `svg`/`htm`/`html`, verified image structure via `getimagesize()`, and verified `%PDF-` header signature for PDF uploads. |
| `AUD-10` | CSP gaps, duplicate header risk, missing `E_STRICT` guard, and missing SEO endpoints | Medium | Missing `form-action 'self'` in CSP, unconditional `Header set`, `E_STRICT` constant in PHP 8.4+, missing `robots.txt` & `sitemap.php` | Enforced strict public CSP in `includes/public_shell.php` (`script-src 'self'`, `object-src 'none'`, `frame-ancestors 'self'`, `form-action 'self'`), updated `.htaccess` to `Header setifempty` + `mod_deflate` + `mod_expires`, removed `E_STRICT` in `config/app.php`, and added `robots.txt` + dynamic `sitemap.php` + `<link rel="canonical">` tags. |

---

## 3. Modified & Newly Created Files

### New Files Created
- `database/migrations/006_production_readiness_schema.php` — Idempotent, backward-compatible migration adding `reference_sequences`, `course_categories`, `newsletter_subscribers`, `courses.category_id`, and `student_inquiries.idempotency_key` + indexes.
- `functions/newsletter.php` — Subscription, normalization, consent logging, rate-limit support, token unsubscribe, and formula-safe Admin export helpers.
- `admin/categories/index.php` — Admin CRUD UI for managing course categories and display order.
- `admin/newsletter/index.php` — Admin newsletter subscriber table, status management, and CSV export.
- `unsubscribe.php` — Public CSRF-protected newsletter unsubscribe handler.
- `robots.txt` — Search-engine crawl rules allowing public pages while disallowing `/admin/`, `/api/`, `/config/`, `/database/`, `/functions/`, `/includes/`, `/storage/`.
- `sitemap.php` — Dynamic XML sitemap publishing homepage plus active `syllabus.php?id=...` and `enroll.php?id=...` URLs.
- `CPANEL_DEPLOYMENT_GUIDE.md` — 21-step production deployment & rollback guide for cPanel shared hosting.
- `CHANGELOG.md` — Summary changelog for Production Readiness release.
- `FINAL_AUDIT_REPORT.md` & `FINAL_TEST_REPORT.md` — Audit & test documentation (blocked via `.htaccess` and excluded from production archive).

### Existing Files Updated
- **Configuration & Apache:** `.env.example`, `.htaccess`, `config/app.php`, `config/bootstrap.php`, `config/env.php`
- **Database Schema & Migrations:** `database/initializer.php`, `database/migrations.php`, `database/schema.sql`, `database/tables/courses.php`, `database/tables/inquiries.php`, `database/tables/extensions.php`
- **Backend Functions:** `functions/auth.php`, `functions/certificates.php`, `functions/courses.php`, `functions/helpers.php`, `functions/inquiries.php`, `functions/mailer.php`, `functions/student_accounts.php`, `functions/students.php`, `functions/uploads.php`
- **API & Verification Endpoints:** `api/lms.php`, `studentverification.php`, `verify_certificate.php`
- **Public Templates & Assets:** `includes/public_shell.php`, `includes/public_footer.php`, `index.php`, `syllabus.php`, `enroll.php`, `assets/src/css/public.css`, `assets/src/js/public.js` (rebuilt via Vite into `assets/` hashed bundles)
- **Admin Views:** `admin/includes/sidebar.php`, `admin/courses/form.php`, `admin/courses/add.php`, `admin/courses/edit.php`

---

## 4. Database Changes (Schema Version 5 -> 6)

- Pre-migration backup captured outside web root (`backup_acesd_db_pre_006.sql`, `40,874` bytes).
- Live `acesd_db` safely upgraded from `v5` (`24` tables, `246` columns) to **`v6` (`27` tables, `270` columns)** with **zero data loss** (`courses=1`, `students=1`, `student_inquiries=1`, `student_courses=1`, `users=1`, `gallery=5` preserved).
- **New tables:**
  1. `reference_sequences` (`sequence_key PK`, `current_value`, `updated_at`)
  2. `course_categories` (`id`, `name`, `slug UNIQUE`, `display_order`, `status`, `created_at`, `updated_at`)
  3. `newsletter_subscribers` (`id`, `email UNIQUE`, `status`, `unsubscribe_token UNIQUE`, `consent_given`, `consent_text`, `consent_source`, `ip_hash`, `subscribed_at`, `unsubscribed_at`)
- **Column & index additions:**
  - `courses.category_id` (`INT UNSIGNED NULL`, index `idx_courses_status_cat_order`, FK `fk_courses_category ON DELETE SET NULL`)
  - `student_inquiries.idempotency_key` (`VARCHAR(64) UNIQUE`, indexes `idx_inq_status_email`, `idx_inq_status_mobile`)

---

## 5. Security, API, and Performance Improvements Summary

- **Security:**
  - Strict public CSP without `'unsafe-inline'` scripts; `script-src 'self'`, `object-src 'none'`, `frame-ancestors 'self'`, `form-action 'self'`.
  - CIDR-aware `TRUSTED_PROXIES` IP resolution for rate limiting across auth, API, inquiries, newsletter, and certificate verification.
  - Password rehashing on login (`password_needs_rehash()`), independent Admin vs Student session logout handling, CSRF enforcement, prepared statements, and hardened upload scanning.
  - `.htaccess` denies public HTTP access (`403 Forbidden`) to `.env`, `.git`, `config/`, `database/`, `functions/`, `includes/`, `storage/`, `*.sql`, `*.log`, `*.md`.
- **API:**
  - Standardized `api/lms.php` request/response lifecycle (`400`, `401`, `403`, `404`, `405`, `409`, `413`, `415`, `422`, `429`, `500`, `503`) with `Retry-After` and output buffering.
- **Performance & Hosting:**
  - Composite indexes for category & duplicate-inquiry queries.
  - `mod_deflate` compression and `mod_expires` long-lived caching for Vite-hashed static bundles (`no-cache` preserved for HTML/PHP responses).
  - Pure-PHP SMTP socket transport + Vite-compiled static assets require zero Node.js, Composer CLI, or background daemons on cPanel shared hosting.

---

## 6. Remaining Limitations / Server-Dependent Steps

1. **Real SMTP Delivery:** SMTP socket protocol, TLS handshake, AUTH, and MIME framing were verified against a local TLS mock mail server (`51,391` bytes captured); end-to-end delivery through live cPanel / third-party SMTP credentials must be verified post-deployment.
2. **Oracle MySQL 8 Runtime:** Tested on local MariaDB `10.4.32-MariaDB`; while SQL syntax avoids MariaDB-only extensions and uses standard InnoDB `utf8mb4` locks/constraints, testing on the target cPanel MySQL 8 instance is recommended during staging validation.
3. **Production HTTPS & HSTS:** SSL redirection and HSTS (`Strict-Transport-Security`) are intentionally left commented in `.htaccess` until live SSL certificates are active on `https://acesd.in/`.
4. **Live Payments:** Intentionally kept disabled (`PAYMENT_MODE=disabled`, `PAYMENT_TEST_ENABLED=false`) per institutional requirements.
