# ACESD — Final Automated, Security, Browser & Package Test Report

**Project:** ACESD (`https://acesd.in/`)  
**Workspace:** `e:\All-Projects\MY-PROJECTS\PHP-Projects\acesd-project`  
**Report Date:** 2026-12-11  
**Overall Readiness Status:** **`STAGING READY`**

---

## 1. Testing Environment

- **Operating System:** Windows (local XAMPP stack + Apache HTTP server)
- **PHP CLI / Runtime:** `PHP 8.2.12` (ZTS Visual C++ 2019 x64, `E:\xampp\php\php.exe`)
- **Database Engine:** `10.4.32-MariaDB` (`utf8mb4_unicode_ci`, InnoDB)
- **Frontend Build Tooling:** Vite + Tailwind CSS v4 (`npm run build`, `npm run verify:build`)
- **Browser Automation:** Playwright headless Chromium (`1440px`, `1280px`, `768px`, `390px`, `375px`, `320px`)

> All destructive, migration, sequence-concurrency, and ZIP-boot tests were executed against isolated temporary databases (`acesd_test_*`) and temporary mail capture sockets — **never** against real records in `acesd_db`.

---

## 2. Summary of Executable Verification Suites

| Suite / Command | Scope | Result | Count / Output Summary |
|---|---|---|---|
| PHP Syntax Lint (`php -l` all `.php` files) | All source, admin, API, DB, function, and public PHP files | **PASSED** | `files=115`, `failures=0` |
| Vite Production Build (`npm run build`) | Public CSS/JS, Frontend CSS, Auth CSS/JS, Admin CSS/JS | **PASSED** | Built cleanly (`612ms`) |
| Build Manifest & Asset Check (`npm run verify:build`) | Manifest hash entries, compiled CSS/JS bundles, fonts, `index.php` links | **PASSED** | Verified all 7 entry bundles (`publicCss-BZ9SoewC.css`, `publicJs-ix76eUfh.js`, etc.) |
| npm Runtime Dependency Audit (`npm audit --omit=dev`) | Production npm dependency graph | **PASSED** | `found 0 vulnerabilities` |
| Schema Migration Verification (`verify_m006.php` + `database/migrate.php`) | Fresh schema v6 install, v5-to-v6 upgrade preservation, live `acesd_db` sync | **PASSED** | Fresh & upgrade -> `27 tables, 270 cols`, `courses=1->1`, `users=1->1`; live DB `Schema version: 6 (latest: 6)` |
| Isolated Core Backend & Security Suite (`run_isolated_tests.php`) | DB tables, inquiry workflow, auth, certificates, sandbox orders/payments, LMS protections | **PASSED** | `24/24` passed (`tables=27, cols=270`) |
| Dedicated Syllabus & Enroll Backend Suite (`test_pages_isolated.php`) | Dynamic syllabus, PDF delivery/traversal guards, inquiry creation, CSRF, pricing tamper rejection | **PASSED** | `26/26` passed |
| Production Readiness, Concurrency & SMTP Suite (`test_prod_readiness.php`) | 10-worker concurrent sequences, `>9,999` & year rollover, SMTP socket MIME, dupes, API status codes, newsletter, categories, rate limits, live DB integrity | **PASSED** | `10/10` suites passed |
| Browser E2E — Syllabus & Enroll Pages (`test_pages_browser_e2e.mjs`) | Multi-viewport layout, accordion, PDF download, inquiry submit, error handling | **PASSED** | `0` console/page/network errors |
| Browser E2E — Categories, Newsletter, CSP & Admin Isolation (`test_prod_browser.mjs`) | Category filter pills, newsletter consent + AJAX subscribe, dynamic hero stats, syllabus badge, 4 Admin views CSS isolation under strict CSP | **PASSED** | Passed across all viewports; `0` console/page/network errors |
| Visual Page Regression Check (`verify_visual_pages.mjs`) | Live Apache homepage, syllabus, enroll visual rendering & fold check | **PASSED** | `0` console/page/network errors |
| Apache HTTP Security & SEO Access Checks | Protected configs/docs vs public routes | **PASSED** | `403` on `.env`, `includes/public_shell.php`, `config/bootstrap.php`, `FINAL_AUDIT_REPORT.md`, `FINAL_TEST_REPORT.md`; `200` on `robots.txt`, `sitemap.php`, `index.php`, `syllabus.php?id=1`, `enroll.php?id=1` |
| Extracted Production ZIP Verification (`test_prod_zip_boot.php`) | Excluded dev/secret files check, prod `root` DB guard, fresh migration v6, boot of all public/API/sitemap routes with `APP_DEBUG=false` | **PASSED** | `PROD_ZIP_BOOT_SUITE: PASSED` (`27 tables`, all endpoints `rc=0`) |

---

## 3. Detailed Test Cases & Observed Results

### A. Concurrency, Sequences & Duplicate Prevention (`test_prod_readiness.php`)
- **`SEQ-01` (10 Parallel Enrollment Workers):** Spawned 10 concurrent PHP worker processes targeting an isolated DB without pre-seeded rows; produced exact unique sequence `APP-2026-0001` through `APP-2026-0010` with zero duplicates or deadlocks.
- **`SEQ-02` (Overflow `>9,999` & Year Rollover):** Verified `APP-2026-10000`, `APP-2027-0001`, `STU-2026-10000`, and `ACESD-CERT-2026-10000` generated cleanly without 4-digit truncation or sequence collision.
- **`DUP-01` (Transactional Duplicate & Idempotency):** Same email/mobile + same course while inquiry is pending blocked with conflict status; idempotency replay token handled safely; distinct courses and post-review repeats remained allowed.

### B. API Contract, Rate Limiting & Trusted Proxies (`test_prod_readiness.php`)
- **`API-01` (HTTP Status & Validation):** Verified proper JSON error formatting, HTTP `405` + `Allow`, `415` on non-JSON body, `400` on malformed JSON, `413` on >1MB payload, `201` on `student_register`, `409` on duplicate inquiry, and `categories` / `newsletter_subscribe` actions.
- **`RL-01` (Auth, Inquiry & Certificate Throttling):** Triggered `HTTP 429` + `Retry-After` cleanly after threshold violations; verified untrusted forwarded IP headers do not spoof rate-limit buckets unless `REMOTE_ADDR` matches `TRUSTED_PROXIES`.

### C. SMTP Socket Mailer Verification (`test_prod_readiness.php`)
- **`SMTP-01` (Local TLS Mail Capture):** Verified pure-PHP socket handshake, authentication framing, multipart/alternative HTML + plain text ACESD branding, and header-injection protection (`capturedBytes=51391`). `MAIL_PASSWORD` verified redacted in log output (`SEC-EXT`).

### D. Browser UI, Strict CSP & Admin Isolation (`test_prod_browser.mjs` & `verify_visual_pages.mjs`)
- **Homepage Category Filter (`homeCategoryFilter`):** `visibleCore: 1, visibleEmpty: 0, afterReset: 1`, `heroHas10K: false` (real DB metrics rendered cleanly with `sm:whitespace-nowrap`).
- **Newsletter Consent & Submission (`newsletterUi`):** Subscribed via `#df-consent` + AJAX -> displayed `"Subscribed! You will receive upcoming ACESD batch and exam updates."`.
- **Syllabus Page (`syllabusCategoryBadge`):** Category badge rendered dynamically alongside curriculum accordions and printable/uploaded PDF download.
- **Admin Panel Isolation:** Verified across 4 Admin routes (`hasPublicCss: false`, `hasAdminCss: true`, `overflowX: false`).
- **CSP Enforcement:** Zero inline-script violations, zero console errors, zero uncaught page exceptions, and zero failed asset requests.

### E. Live Database Integrity & Clean Production Package Verification
- **Live `acesd_db` Check (`LIVE-DB-PRESERVED`):** Confirmed `27 tables`, `270 columns`, `schema_migrations: 6`, `courses: 1`, `students: 1`, `student_inquiries: 1`, `student_courses: 1`, `users: 1`, `gallery: 5` preserved untouched.
- **Production Archive (`E:\All-Projects\MY-PROJECTS\PHP-Projects\acesd-production-ready.zip`):**
  - **File Count:** `275` files (`3,536,421` bytes)
  - **SHA-256:** `4D747BDA06B85A89604E04BCB995DA090E41592F8DAD24816826BB786982D014`
  - **Extraction Boot Test (`test_prod_zip_boot.php`):**
    - `zip_excludes`: clean (`.env`, `node_modules`, `.git`, `FINAL_AUDIT_REPORT.md`, `FINAL_TEST_REPORT.md`, `tests`, `scratch` excluded)
    - `prod_root_guard`: confirmed `APP_ENV=production` rejects `root`/empty DB password safely
    - `zip_fresh_migrate`: `schema_version=6`, `tables=27`
    - Endpoint boot (`index.php`, `syllabus.php?id=...`, `enroll.php?id=...`, `api/lms.php?action=categories`, `sitemap.php`): all **PASSED** (`rc=0`)

---

## 4. Skipped / Environment-Dependent Tests & Reasons

| Check | Status | Reason Skipped / Deferred |
|---|---|---|
| Live cPanel / Production SMTP Delivery | Deferred (`Pending Target Host`) | No live cPanel SMTP credentials supplied locally; wire protocol and MIME payload verified via local TLS capture socket (`SMTP-01`). |
| Live HTTPS + HSTS Header Verification | Deferred (`Pending SSL Certificate`) | Local XAMPP tests run over HTTP; HSTS rules remain safely documented in `.htaccess` and [CPANEL_DEPLOYMENT_GUIDE.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/CPANEL_DEPLOYMENT_GUIDE.md) for activation after SSL issuance. |
| Oracle MySQL 8 Live Server Execution | Deferred (`Pending Target Host`) | Local stack runs MariaDB `10.4.32-MariaDB`; SQL uses standard InnoDB `utf8mb4` features compatible with MySQL 8 and should be smoke-tested on staging/cPanel upon upload. |
| Non-Chromium Engines (Firefox / WebKit) | Skipped locally | Browser suite executed on headless Chromium (`Playwright`) across mobile/tablet/desktop viewports (`320px`–`1440px`); Safari/Firefox engines unavailable in local headless runner. |
| Real Payment Gateway Flow | Intentionally Disabled | Production payments remain disabled (`PAYMENT_MODE=disabled`, `PAYMENT_TEST_ENABLED=false`) per project security rules. |
