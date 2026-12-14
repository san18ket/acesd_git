# ACESD — Dedicated Syllabus and Enrollment Pages Implementation Report

**Release Classification:** **INTEGRATION RELEASE CANDIDATE — VERIFICATION REQUIRED**  
**Database Engine & Baseline:** `MariaDB 10.4.32`, Schema Version `5` (`24` tables, `246` columns, `5` migrations — preserved unchanged)  
**Runtime Stack Verified:** `PHP 8.2.12`, `Apache/2.4.58 (Win64)`, Vite (`vite v8.4.2`), Tailwind CSS, Headless Google Chrome CDP

---

## 1. Initial Project Analysis

- **Architecture:** Core PHP 8.2 application bootstrapped via `config/bootstrap.php` and `config/paths.php` (which already defined `INCLUDES_PATH` = `includes/`, protected from direct HTTP access via `.htaccess` `403` rewrite rules).
- **Frontend Theme & Build System:** `index.php` uses `assets/src/css/public.css`, `assets/src/js/public.js`, and `assets/src/js/icons.js` compiled through `vite.config.js` into `assets/dist/` (`publicCss`, `publicJs`), isolated from `adminCss`/`adminJs`, `authCss`/`authJs`, and `frontendCss`. Brand palette (`#f8f7f3`, `#171717`, `#74716c`, `#d9d6d0`, `#1C5973`, `#ff7a2f`) and `Onest` font family are preserved across all public views.
- **Course, Syllabus & Inquiry Backend:**
  - `functions/courses.php`: `getAllActiveCourses()`, `getActiveCourseBySlugOrId('', $id)`.
  - `functions/lms_content.php`: `getCourseOutlineTree($courseId, true)` for published LMS modules and lessons.
  - `functions/pricing.php`: `resolveCoursePricing($course)` for authoritative server-side fee/discount calculation.
  - `functions/inquiries.php` & `api/lms.php?action=student_inquiry`: `createInquiry()` generating `APP-YYYY-NNNN` application references and enforcing active/published courses (`status = 1`), rate limiting, and duplicate-pending-inquiry prevention.
  - `download_syllabus.php`: Streams uploaded PDF syllabuses from `courses_syllabus` or renders a printable HTML fallback.

---

## 2. Implementation Summary

Replaced the inline homepage Syllabus and Enrollment modals with two dedicated, dynamic, responsive pages (`syllabus.php` and `enroll.php`) sharing extracted navbar, footer, and student login partials (`includes/public_*.php`) so visual identity, authentication state, CSRF tokens, and assets remain unified across the public site without duplicating logic.

---

## 3. Newly Created Files

| File | Purpose |
|---|---|
| `includes/public_shell.php` | Defines `ACESD_BOOTSTRAPPED` guard and `getPublicShellState(?int $enrollCourseId)` for site branding, logo/certificate URLs, active enroll link, student session state (`studentMe`), and `#acesd-public-config` JSON payload. |
| `includes/public_header.php` | Shared sticky desktop navbar, `#n3-mobile-menu` drawer, Student Login trigger, and `Enroll Now` `.n3-flip` pill link pointing to `$publicShell['enrollHref']`. |
| `includes/public_footer.php` | Shared 4-column footer with `#footer-subscribe-form` and dithered ACESD footer band (`#df-band`). |
| `includes/public_login_modal.php` | Shared `#login-modal`, `#login-dashboard`, and `#acesd-public-config` `<script type="application/json">` output across `index.php`, `syllabus.php`, and `enroll.php`. |
| `syllabus.php` | Dedicated dynamic course syllabus page (`syllabus.php?id=COURSE_ID`) with HTTP `404` unavailable state, breadcrumb, course hero, LMS module & formatted text accordions (`parseFormattedSyllabus()`), outcomes/includes, and sticky Course Summary Card (`Enroll Now` + PDF/printable download). |
| `enroll.php` | Dedicated inquiry-based enrollment page (`enroll.php?id=COURSE_ID` or published-course selector at `enroll.php`) with sticky Course & Fee Summary Card, client + non-JS HTTP `POST` fallback, CSRF validation, and `APP-YYYY-NNNN` confirmation state. |

---

## 4. Modified Files

- `index.php`:
  - Replaced duplicated shell/header/footer/login markup with `includes/public_shell.php`, `includes/public_header.php`, `includes/public_footer.php`, and `includes/public_login_modal.php` (`getAllActiveCourses()` loaded directly for homepage cards).
  - Updated course card **Syllabus** button to `<a href="<?= e(appUrl('syllabus.php?id=' . $item['id'])) ?>">` and **Enroll** button to `<a href="<?= e(appUrl('enroll.php?id=' . $item['id'])) ?>">` keeping exact pill styling.
  - Preserved homepage visual layout, carousel, filters, interactive 3D core, certificate specimen, and verification form unchanged.
- `download_syllabus.php`:
  - Aligned printable fallback styling to `#1C5973`, `#ff7a2f`, `#f8f7f3`, and `Onest` typography.
  - Added server pricing via `resolveCoursePricing()`, published LMS outline integration via `getCourseOutlineTree()`, a `Back to Syllabus` navigation link, and removed blocking `window.onload` auto-print behavior while retaining a user-triggered Print button.
- `functions/inquiries.php`:
  - Normalized `+91`/`91`/`0` prefixes on 12/11-digit phone inputs before `validatePhone()` and normalized `address` (up to `500` chars) inside `createInquiry()`.
- `assets/src/css/public.css`:
  - Added Tailwind `@source` paths (`../../../syllabus.php`, `../../../enroll.php`, `../../../includes/**/*.php`) and smooth `.n3-accordion-panel` / `.n3-accordion-chevron` CSS transitions.
- `assets/src/js/icons.js`:
  - Added Lucide icon definitions: `arrow-left`, `chevron-down`, `download`, `file-text`, `alert-circle`, and `calendar`.
- `assets/src/js/public.js`:
  - Added `[data-accordion-toggle]`, `[data-accordion-expand-all]`, and `[data-accordion-collapse-all]` accordion handlers.
  - Added `#enroll-page-form` validation, mobile normalization, dynamic `#summary-*` card synchronization via `#acesd-enroll-courses-data`, submit lock/loading state, CSRF-protected `apiPost('student_inquiry', ...)` submission, and `#enroll-success-panel` confirmation rendering.

---

## 5. Removed Obsolete Code

- Removed `#syllabus-modal` and `#enroll-modal` HTML markup from `index.php` (and unused `syllabus_dto` / inline outcomes building from `$courseViewItems`).
- Removed obsolete `data-open-syllabus`, `data-open-enroll`, `syllabus-modal`, `enroll-modal`, `#enroll-form`, and `syncEnrollCourseMeta` JavaScript listeners/builders from `assets/src/js/public.js`.
- Confirmed zero remaining references to `syllabus-modal`, `enroll-modal`, `data-open-syllabus`, or `data-open-enroll` across `index.php`, `syllabus.php`, `enroll.php`, `download_syllabus.php`, `includes/`, `assets/src/js/`, and `assets/src/css/`.
- Preserved `#login-modal` and `#login-dashboard` completely intact across all public pages.

---

## 6. Syllabus Page Functionality (`syllabus.php`)

- **Routing & Guarding:** Accepts positive integer `id` via `$_GET['id']`, queries `getActiveCourseBySlugOrId('', $courseId)` (`status = 1`), and returns HTTP `404` with a styled recovery card on missing, non-numeric, SQLi/XSS-malformed, unpublished, or deleted course IDs.
- **Content & Curriculum:** Displays breadcrumb, Back to Courses button, course hero (code badge, title, description, optional duration/eligibility/start date/enrolled stats without empty labels), published LMS module tree (`getCourseOutlineTree($courseId, true)`), full non-truncated `full_syllabus` parsed via `parseFormattedSyllabus()` (accordion mode for multi-module courses with Expand All / Collapse All buttons, clean paragraph/list mode for plain syllabuses), and key learning outcomes (`includes`).
- **Summary Card & Downloads:** Sticky summary card (`lg:sticky lg:top-28`) displays thumbnail, code, course title, server pricing (`payable_formatted`, `original_formatted`, `discount_percent` badge), **Enroll Now** (`enroll.php?id=...`), and **Download Syllabus PDF** / **Download / Print Syllabus** (`download_syllabus.php?id=...`).

---

## 7. Enrollment Page Functionality (`enroll.php`)

- **Course Selection & Summary:** When `?id=COURSE_ID` is present, locks enrollment to that published active course (returning HTTP `404` if invalid, unpublished, or deleted). When `?id` is omitted (e.g., header **Enroll Now** CTA), displays a `<select id="enroll-course-input">` of active published courses synced dynamically via `#acesd-enroll-courses-data`.
- **Inquiry Submission & Fallbacks:** Collects `full_name`, `email`, `mobile`, optional `address`, and `course_id`, protected by CSRF tokens and rate limiting (`api/lms.php?action=student_inquiry`). Includes both AJAX submission (field-level inline validation, `Submitting Request...` loading state, double-submit lock) and direct non-JS HTTP `POST` handling preserving entered values on `422` validation failure.
- **Inquiry Wording Compliance:** Displays `"Submit Enrollment Request"`, clarifies no online payment is charged during inquiry, and renders `APP-YYYY-NNNN` application reference plus admissions next steps upon backend confirmation.

---

## 8. Database and API Integration

- Zero database tables or columns were added or altered (`acesd_db`: `24` tables, `246` columns, `5` migrations intact).
- All transactional records remain cleanly stored through existing `createInquiry()` (`student_inquiries` and `student_inquiry_courses`), immediately visible in existing Admin Panel `listInquiries()`.
- Reused `api/lms.php?action=student_inquiry`, `getAllActiveCourses()`, `getActiveCourseBySlugOrId()`, `getCourseOutlineTree()`, `resolveCoursePricing()`, and `verify_certificate.php`.

---

## 9. Security Verification

- **SQL Injection:** Parameterized PDO queries (`getActiveCourseBySlugOrId` + integer `ctype_digit()` validation); SQLi `?id=1%20OR%201%3D1` returns HTTP `404`.
- **XSS Prevention:** All dynamic PHP values escaped via `e()`, structured DOM updates use `.textContent` / `document.createTextNode()`, XSS payloads in query strings or form fields do not execute or reflect unescaped.
- **CSRF Protection:** Both `api/lms.php?action=student_inquiry` and direct `POST` to `enroll.php` reject invalid/missing CSRF tokens with HTTP `403`.
- **Price & Course Integrity:** Server ignores client-submitted pricing parameters and rejects unpublished/deleted courses with HTTP `422` / `404`.
- **Direct File & Partial Protection:** `.htaccess` blocks direct HTTP access to `includes/public_shell.php`, `config/bootstrap.php`, and `.env` with HTTP `403`.

---

## 10. Responsive Design Verification

- Verified `syllabus.php?id=1`, `enroll.php?id=1`, and `enroll.php` in headless Google Chrome across viewports `320px`, `390px`, `768px`, `1280px`, and `1440px`:
  - `overflowX: false` across all tested widths (`320px` through `1440px`).
  - Zero broken images (`imagesBroken: []`), all Lucide SVG icons rendered (`26` on syllabus, `28` on enroll), `publicCss` loaded, `#f8f7f3` background applied.
  - Desktop uses two-column grid with sticky right summary card; mobile stacks single-column naturally without overlap.

---

## 11. Actual Test Results

Every test reported below was executed **after the final code and asset build edits**:

| Test / Suite | Result | Details / Evidence |
|---|---|---|
| PHP Syntax Lint (`php -l`) | **Passed** (`108/108`) | `0` syntax errors across all 108 workspace PHP files. |
| Vite Production Build & Manifest (`npm run build`, `npm run verify:build`) | **Passed** (`7/7` entries) | `publicCss`, `publicJs`, `frontendCss`, `authCss`, `authJs`, `adminCss`, `adminJs` built cleanly (`511ms`); `npm audit --omit=dev` found `0` vulnerabilities. |
| Chrome CDP Visual & Responsive Check (`verify_visual_pages.mjs`) | **Passed** (`0` errors) | Homepage 320px/390px visual match (`99.41%` / `99.87%` vs `ACESD1` baseline); `syllabus.php?id=1`, `enroll.php?id=1`, and `enroll.php` had `overflowX: false`, `imagesBroken: []`, `consoleErrors: []`, `pageErrors: []`, `failedNetwork: []`; homepage Syllabus/Enroll `<a>` click flow verified end-to-end. |
| Isolated PHP Functional, Security & Admin Sync Suite (`test_pages_isolated.php`) | **Passed** (`26/26`) | Verified syllabus (`200` with LMS modules/parsed sections, minimal fields, `404` on missing/non-numeric/nonexistent/unpublished/deleted/SQLi/XSS), PDF streaming (`application/pdf` `%PDF-1.4`) & printable HTML fallback, `enroll.php` CSRF (`403`), `422` validation input preservation, unpublished course block, duplicate inquiry prevention, real `APP-2026-0001` creation in `listInquiries()`, non-JS `POST`, Admin course update propagation, `verify_certificate.php`/`studentverification.php` `200`, and unchanged `acesd_db` row counts. |
| Isolated Chrome CDP E2E Interactive Flow (`test_pages_browser_e2e.mjs`) | **Passed** | Verified syllabus multi-module accordion Expand All / Collapse All / toggle, dynamic course `<select>` updating fee summary & `<h1>`, client validation field errors + `aria-invalid="true"`, E2E inquiry submit yielding `APP-2026-0001`, and student login dashboard inside `enroll.php` (`0` console/page/network errors). |
| Full Project Regression Suite (`run_isolated_tests.php`) | **Passed** (`24/24`) | Verified schema init (`24` tables, `246` cols), inquiry -> admin accept -> student auth/suspension/session isolation, certificates issue/verify/revoke, and sandbox orders/payments on isolated `acesd_test_iso`. |
| Apache HTTP & `.htaccess` Access Check | **Passed** (`10/10`) | `.env`, `includes/public_shell.php`, `config/bootstrap.php` returned `403`; `index.php`, `syllabus.php?id=1`, `enroll.php?id=1`, `download_syllabus.php?id=1`, `verify_certificate.php`, `studentverification.php`, `login.php` returned `200`. |
| Release ZIP Packaging & Boot Check (`build_release_zip.ps1`, `test_zip_boot.php`) | **Passed** | `ACESD-integrated-release-candidate.zip` (`3,512,386` bytes, `267` files, SHA-256 `C69079CD54F5A758BE40789BE2E58355FBDD00E5A0AF0342E9F674076FEBE6C2`) extracted & booted cleanly (`ZIP_BOOT_OK`), excluding `.env`, `node_modules`, and private logs/uploads. |

---

## 12. Existing Functionality Verification

Verified alongside the new pages without regression:
- Certificate verification portal (`verify_certificate.php`, `studentverification.php`), QR/certificate issue-verify-revoke logic (`run_isolated_tests.php`).
- Student authentication, unverified/suspended enforcement, and independent admin/student session isolation (`run_isolated_tests.php` + browser modal on `enroll.php`).
- Admin inquiry approval (`acceptInquiry`), admin listings, LMS content tree, and sandbox orders/payments (production payment execution remains disabled).

---

## 13. Remaining Issues or Limitations

- **Schema-dependent UI items preserved unchanged pending approval:** Course category filter buttons on `index.php` still show honest guidance because `courses` has no category column; student login continues using registered email (`attemptStudentLogin`); footer newsletter form reports no backend newsletter table; hero marketing numbers remain static.
- **Deferred Production Infrastructure Checks:** Live Oracle MySQL 8 runtime, Linux `npm ci` asset build, live SMTP delivery (`MAIL_DRIVER=smtp`), production HTTPS (`acesd.in`), and production secret rotation were not executed in this local Windows/XAMPP environment and must be verified on target hosting before going live.
- **Note on Course Categories Badge:** Because no category column exists in `courses`, `syllabus.php` displays the official status pill (`ACESD Certified`) and `course_code` without inventing unbacked category tags.

---

## 14. Deployment Instructions

1. Extract `ACESD-integrated-release-candidate.zip` (`acesd-project/` contents) into the target document root.
2. Create production `.env` from `.env.example` (`APP_ENV=production`, `APP_URL=https://acesd.in/`, DB credentials, `PAYMENT_TEST_ENABLED=false`, SMTP settings). Keep `.env` chmod `0640` outside public read access and verify Apache loads `.htaccess` (`AllowOverride All` / `403` on `/includes/`, `/config/`, `/database/`, `/.env`).
3. Ensure `storage/` and `uploads/` have appropriate write permissions if admin uploads thumbnails/syllabuses, and verify `assets/dist/.vite/manifest.json` and compiled assets load over HTTPS.
4. Run smoke checks: homepage (`index.php`), `syllabus.php?id=<ACTIVE_ID>`, `enroll.php?id=<ACTIVE_ID>`, `download_syllabus.php?id=<ACTIVE_ID>`, `verify_certificate.php`, and `/login.php`.

---

## 15. Final Project Status

**Complete locally and verified as an Integration Release Candidate (`INTEGRATION RELEASE CANDIDATE — VERIFICATION REQUIRED`).** Both dedicated Syllabus and Enrollment pages are live, themed consistently with the approved ACESD frontend, fully responsive, wired to the existing PHP/PDO backend and security controls, and ready for controlled server/SMTP/MySQL 8 deployment checks.
