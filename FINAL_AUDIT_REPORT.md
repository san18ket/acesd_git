# ACESD Authorized Training Partner & Certification Management System — Final Master Audit Report

**Project Root:** `acesd-project`  
**Release Package:** `ACESD-FINAL-RELEASE.zip`  
**Target Domain:** `https://acesd.in`  
**Audit Date:** `2026-12-14`  
**Overall Release Classification:** **Release Candidate — Production Verification Required**

---

## 1. Executive Summary

An independent end-to-end source code, database schema, security, performance, build, HTTP, and real headless browser (Chrome + `playwright-core`) audit was completed against the ACESD Authorized Training Partner (ATP) & Certification Management System.

### Verified Baseline & Final State
- **Database Engine & Schema:** `MariaDB 10.4.32` locally; schema version `10` (`37` tables, `474` columns, `61` foreign keys, `2` legacy triggers: `trg_courses_bi_compat` and `trg_courses_bu_compat`).
- **PHP Codebase Integrity:** `176` application PHP files scanned via `php -l` (`0` syntax errors) and custom AST/token static analyzer (`355` unique user functions, `0` duplicate declarations, `0` broken `__DIR__` includes).
- **Frontend Asset Pipeline & Dependencies:** `vite v8.4.2` production bundle compiled (`assets/dist/`), `npm run verify:build` passed across all 7 entry bundles, `npm audit --omit=dev` reported `0` vulnerabilities.
- **Automated Verification Counts:**
  - `20 / 20` backend functional, legacy upgrade (`abcoedtech_acesd_original.sql` -> v10), ACETECH simulation, multi-tenant isolation, payment allocation, certificate issuance, and delegated multi-tab tests passed (`run_atp_suite.php`).
  - `12 / 12` Apache HTTP route, authentication, and secret/directory exposure tests passed (`run_http_checks.php`).
  - `7 / 7` HTML entry pages verified Vite asset resolution over HTTP `200` (`check_assets.php`).
  - `9 / 9` real headless Google Chrome Playwright E2E scenarios passed with `0` uncaught JS console errors, `0` HTTP `>=500` responses, and `0px` horizontal overflow from `320px` to `1920px` (`run_browser_e2e.mjs`), plus a full `48`-page (`33` Admin + `15` Institute) Chrome sidebar & dropdown sweep (`verify_sidebars.mjs`) passed with `0` errors.
- **Local Recoverable Baseline Backup:** Verified via `mysqldump` + isolated restore check (`acesd_audit_restore_chk`) before code modifications (`_acesd_backups/2026-12-14-audit-baseline/acesd_db_baseline.sql`).

---

## 2. Actual Issues Discovered, Root Causes & Corrections Implemented

Every defect below was directly reproduced during this audit, fixed at its root cause, and re-verified across automated tests.

| Issue ID | Severity | Affected File(s) | Root Cause | Fix Implemented | Verification |
|---|---|---|---|---|---|
| **AUD-CRIT-01** | **Critical** | `assets/src/css/admin.css`, `assets/src/js/admin.js` | Bootstrap JS was replaced by Tailwind + `admin.js`, leaving `.modal` styling and `[data-bs-toggle="modal"]` / `[data-bs-dismiss="modal"]` / `show.bs.modal` handlers unimplemented. Clicking Approve, Reject, Details, Waive Fee, Reverse Payment, or Resubmit modals across `admin/` and `institute/` opened nothing in real browsers. Also `.btn-success`, `.btn-warning`, and `.btn-outline-*` button variants lacked CSS rules. | Added Tailwind-native `.modal`, `.modal.show`, `.modal-dialog`, `.modal-content`, `.modal-header`, `.modal-body`, `.modal-footer`, `.btn-close`, and button classes (`.btn-success`, `.btn-warning`, `.btn-outline-primary/info/danger/success/warning`) in `assets/src/css/admin.css`, plus a delegated modal engine in `assets/src/js/admin.js` dispatching `show.bs.modal` with `ev.relatedTarget`. | Rebuilt Vite bundle; `BRW-ADM-02` opened `#approveAppModal`, submitted partner approval, and created portal credentials cleanly in Chrome. |
| **AUD-HIGH-01** | **High** | `institute/includes/auth.php` | Called undefined helper `isAjaxRequest()` when detecting JSON/XHR failures, causing fatal errors on AJAX auth denial paths. | Replaced with explicit `HTTP_X_REQUESTED_WITH` and `HTTP_ACCEPT` request detection. | Static call analyzer confirmed `0` undefined function calls across all `176` PHP files. |
| **AUD-HIGH-02** | **High** | `institute/students/register.php` | Called undefined `uploadStudentPhoto()`, breaking direct institute student registration when attaching a photo. | Replaced with existing `uploadImage('profile_photo', uploadDiskDir('students'), 5242880, false)` plus `safeUnlinkUpload()` cleanup on transaction/enrollment failure. | Static analyzer clean; PHP lint clean; isolated E2E verified. |
| **AUD-HIGH-03** | **High** | `includes/.htaccess`, `storage/private/payment_proofs/.htaccess` | Missing Apache access-control `.htaccess` files in internal `includes/` directory and private `storage/private/payment_proofs/` subfolder. | Created explicit Apache 2.4 (`Require all denied`) + 2.2 fallback (`Deny from all`) `.htaccess` rules in both directories. | Verified `HTTP 403` (`HTTP-SEC-03`) and filesystem audit checks (`PROTECT`). |
| **AUD-HIGH-04** | **High** | `admin/includes/footer.php`, `admin/assets/js/sidebar_navbar.js`, `admin/assets/css/sidebar_navbar.css`, 30 `admin/` UI pages | `admin/includes/footer.php` omitted `sidebar_navbar.js`, leaving 7 Admin pages (`centres/applications.php`, `centres/accounts.php`, `centres/details.php`, `certificates/fees.php`, `certificates/requests.php`, `institute-payments/index.php`, `notifications/index.php`) with broken sidebar dropdowns, mobile drawers, and profile menus. Additionally, `.nav-submenu.open` capped `max-height: 360px` (clipping 8-item menus), `initSubmenu()` skipped closing non-active toggles gracefully on edge states, `resolveActiveNav()` omitted `/centres/form.php`/`edit.php`, and `sidebar_navbar.js` attached a duplicate click handler onto `#instPayToggle` inside `institute/`. | Loaded `sidebar_navbar.js` centrally inside `admin/includes/footer.php`, removed 30 duplicate page script tags, added `__acesdSidebarNavbarInit` idempotency guard, skipped Admin toggle bindings when inside Institute Portal (`isInstitutePortal`), updated `initSubmenu()` + `resolveActiveNav()`, and raised `.nav-submenu.open` `max-height` to `600px`. | Rebuilt Vite assets; `verify_sidebars.mjs` passed `33 / 33` Admin pages, mobile drawer on `centres/applications.php`, and `15 / 15` Institute Portal pages with `0` errors in Chrome. |
| **AUD-HIGH-05** | **High** | `admin/certificates/fees.php` | SQL query selected non-existent `fee_amount` and `currency` columns from `courses`, causing HTTP 500 fatal `PDOException`. | Updated query in `admin/certificates/fees.php` to select valid `id, title, course_code, status, certification_fee` columns. | Verified HTTP `200` and sidebar/UI sweep pass on `admin/certificates/fees.php` in Chrome. |
| **AUD-MED-01** | **Medium** | `includes/public_header.php` | At `1280px` desktop viewport on `become-a-partner.php`, displaying the subtitle (`xl:block`) and wide spacing pushed the header bar to `1314px` (`34px` horizontal overflow). | Moved brand subtitle breakpoint to `2xl:block` and tightened nav gap/button padding (`gap-3.5 xl:gap-5`, `px-3`). | Playwright `BRW-PUB-01` & `BRW-PART-01` passed `320px–1920px` with `0` overflows. |
| **AUD-MED-02** | **Medium** | `assets/src/css/admin.css` | During mobile viewport transitions (`< 992px`), `.main-content` left-margin CSS transition and `.sidebar:not(.open)` visibility timing allowed temporary overflow and sidebar edge peek (`594px > 390px`). | Scoped `@media (max-width: 991.98px)` rules setting `max-width: 100%; overflow-x: clip` and disabling transition artifacts when collapsed. | `BRW-ADM-01` & `BRW-INST-01` passed mobile `390px` layout audit (`390/390`). |
| **AUD-MED-03** | **Medium** | `institute/includes/auth.php`, `institute/students/inquiries.php`, `institute/students/index.php`, `institute/certificates/requests.php`, `institute/reports/index.php`, `admin/institute-payments/index.php` | Four paginated Institute Portal pages omitted rendered pagination links, and `admin/institute-payments/index.php?view=outstanding` lacked matching `$outTotalPages` pagination UI. | Added shared `renderInstitutePagination()` helper and rendered pagination across all four Institute pages plus corrected `admin/institute-payments/index.php` pagination UI. | Verified across HTTP/PHP lint and static analysis. |
| **AUD-MED-04** | **Medium** | `api/partner.php`, `institute/api/index.php` | `api/partner.php` lacked JSON payload size capping and explicit `json_last_error()` `400` response; `institute/api/index.php` did not reject non-GET HTTP methods with `405`. | Enforced `65536` byte payload cap (`HTTP 413`) + strict `json_last_error()` `HTTP 400` in `api/partner.php`, and `405 Method Not Allowed` for non-GET calls in `institute/api/index.php`. | Audited in security pass & HTTP checks cleanly. |
| **AUD-LOW-01** | **Low** | `institute/certificates/view.php`, `become-a-partner.php` | `institute/certificates/view.php` lacked inline verification URL QR display block; `become-a-partner.php` rendered literal markdown backticks around `` `ACESD-ATC-XXXX` ``. | Added verification QR/link panel in `institute/certificates/view.php` and styled `<code>ACESD-ATC-XXXX</code>` cleanly in `become-a-partner.php`. | Visually verified in Playwright screenshot `partner_success.png`. |

*(Minor cleanup performed during audit: initial `mysqldump` UTF-16 PowerShell redirection in the temporary baseline script was replaced with `--result-file` for UTF-8 parity and verified by restoring `acesd_audit_restore_chk`; superseded v9/v10 draft reports `FINAL_COMPATIBILITY_AND_TEST_REPORT.md` and `FINAL_IMPLEMENTATION_REPORT.md` were consolidated into these final deliverables.)*

---

## 3. Preservation & Business Logic Verification

- **ACETECH Integration Preserved:** Direct SQL inserts/updates on `students`, `courses` (with compatibility triggers `trg_courses_bi_compat` / `trg_courses_bu_compat`), and `student_courses` (`centre_id IS NULL`, `registration_source='acetech'` / `source_system='ACETECH'`) continue operating with zero mandatory partner API or payment gates.
- **Independent Multi-Tab One-Click Portal Access:** Delegated sessions issue hashed, single-use, CSRF-protected tokens (`admin_institute_access_grants` -> `admin_institute_sessions`) keyed per tab, keeping the Main Admin session active, enforcing backend Read-Only View Mode by default, requiring explicit Manage Mode activation with real admin attribution, isolating multiple simultaneous Institute tabs (Tab A & Tab B), and revoking delegated access when Main Admin logs out.
- **Accuracy & Financial Separation:** Aggregate dashboard/report queries strictly distinguish `COUNT(DISTINCT student_id)` (unique students) from course enrollments, isolate sandbox LMS orders (`is_sandbox`), enforce decimal payment allocations (`institute_payment_allocations`), and lock `certification_fee` on request creation.

---

## 4. Remaining Production Verification Gates (Scope Boundaries)

These four items depend on external production infrastructure unavailable locally and are transparently documented rather than extrapolated:
1. **Production MySQL `8.0.46` Execution:** Local verification ran on `MariaDB 10.4.32` (no Docker or local MySQL 8 binary installed). Execute `php database/migrate.php --verify` and staging smoke checks on the target MySQL `8.0.46` host prior to live cutover.
2. **Live ACETECH Production Integration:** Verified against `abcoedtech_acesd_original.sql` upgrade + direct SQL trigger/write simulation; real production ACETECH codebase transfer must be smoke-checked against authorized staging before go-live.
3. **Live Production SMTP Verification:** `MAIL_DRIVER` remained disabled locally so automated tests never contact real students or institutes; verify authenticated SMTP delivery to an authorized internal test address on staging.
4. **Live Historical Binary Assets:** Production cutover must preserve existing live `uploads/students/`, `uploads/courses/`, `uploads/company/`, and `.env` outside the clean release archive.

---

## 5. Certificate Request Management & Financial Hardening Addendum (Schema v11)

- **Schema Upgrade (`011_certificate_fee_waiver_audit.php`):** Added `waived_amount`, `fee_waived_by`, `fee_waived_at` (with FK `fk_creq_waived_by`) to `certificate_requests` and backfilled historical waived requests cleanly (`Schema version: 11`, `37` tables preserved).
- **Authoritative Eligibility & Minor-Unit Engine:** Added `evaluateCertificateRequestEligibility()` and `getCertificateRequestPaymentSummary()` integer minor-unit calculations shared across `admin/certificates/requests.php`, `admin/certificates/request_actions.php`, `admin/certificates/_request_row.php`, `institute/certificates/requests.php`, and `functions/institute_payments.php`.
- **Waiver & Payment Concurrency Guards:** Resolved `waiver_reason` vs `reason` parameter mismatch, rejected empty/short waiver reasons without silent defaults, blocked waivers when pending submitted payments exist, prevented post-waiver payment verification overpayments inside `verifyInstitutePayment()` (`FOR UPDATE`), and kept waived amounts strictly excluded from verified payment revenue.
- **View Certificate Link & UI Hardening:** Fixed `admin/certificates/view.php` + `getCertificateDataForView()` to support `?id=`, `?certificate_id=`, and `?download=1`, added 8 clickable summary cards (including `Ready for Approval`), expanded table columns/filters/mobile cards, dynamic primary action buttons, 3-dot secondary dropdowns, confirmation modals, and `admin/students/rejected.php` + `institute/students/rejected.php`.
