# ACESD — Responsive Design & Complete Regression Test Report

**Verified After Final Edit:** Yes (all suites below ran after the final CSS and Vite build updates)
**Target Environment Tested:** PHP `8.2.12`, MariaDB `10.4.32-MariaDB`, Google Chrome headless CDP (`--headless=new`), isolated test databases (`acesd_test_iso`, `acesd_test_iso_e2e`, `acesd_test_zip_prod`)
**Live Database Preservation (`acesd_db`):** Verified `27` tables, `270` columns, `schema_migrations = 6`, `courses = 1`, `students = 1`, `student_inquiries = 1`, `student_courses = 1`, `users = 1` — unchanged.

---

## 1. Test Execution Summary

| Suite | Scope | Passed | Failed | Result |
|---|---|---:|---:|---|
| `php -l` (117 PHP files) | Syntax check across all ACESD PHP files | 117 | 0 | Passed |
| `npm run build` + `npm run verify:build` | Vite production bundling & manifest/font integrity | 7 bundles | 0 | Passed |
| `test_responsive_app_e2e.mjs` (CDP Headless Chrome) | Public responsive viewports (320px–1920px), hero touch pathway, mobile/desktop admin topbar, notched bottom nav & centered FAB, sidebar drawer, card toggle proxy, 24 admin pages at 375px & 320px, console/network errors | All checks | 0 | Passed |
| `run_isolated_tests.php` | Core PHP backend, student auth, admin/student session isolation, certificates, orders, sandbox payments, admin listings | 24 | 0 | Passed |
| `test_pages_isolated.php` | `syllabus.php`, `enroll.php`, `download_syllabus.php`, CSRF, SQLi/XSS parameter rejection | 26 | 0 | Passed |
| `test_prod_readiness.php` | Concurrency sequence locking, idempotency/duplicate inquiries, API status codes, newsletter consent, authenticated SMTP mail, categories, HTTP 429 rate limits, upload & CSV hardening | 10 | 0 | Passed |
| `test_pages_browser_e2e.mjs` | Syllabus accordions, dynamic course selector, enroll validation & live inquiry submission, student dashboard login | All checks | 0 | Passed |
| `test_prod_browser.mjs` | Public category filtering, empty category handling, newsletter form submission, admin CSS/public CSS isolation | All checks | 0 | Passed |
| `build_responsive_zip.ps1` + `test_prod_zip_boot.php` | Production archive structure, disallowed file exclusions, production root-credential guard, fresh migration boot & endpoint rendering | All checks | 0 | Passed |

---

## 2. Detailed Responsive Browser E2E Verification (`test_responsive_app_e2e.mjs`)

### Public Portal Viewport Overflow & Layout Checks
- **Mobile & Phablet (`320`, `360`, `375`, `390`, `412`, `430`, `540`, `600` px):** `overflowX: false`, `#courses-carousel` renders responsive CSS `grid`.
- **Tablet (`768`, `820` px):** `overflowX: false`, `#courses-carousel` renders responsive CSS `grid`.
- **Laptop & Desktop (`1024`, `1280`, `1366`, `1440`, `1920` px):** `overflowX: false`, `#courses-carousel` preserves horizontal desktop `flex` carousel layout.
- **Public Subpages at 375px (`syllabus.php?id=1`, `enroll.php?id=1`, `verify_certificate.php`, `studentverification.php`, `login.php`):** `overflowX: false`.
- **Hero Touch Interaction at 375px:** Tapping `#core-visual` sets `data-open="true"` with `visibleStages: 5` readable pathway cards (`overflowX: false`, `firstCardWidth: 335`).

### Admin Panel Mobile App Shell & Universal Cards (375px & 320px)
- **Navigation Shell at 375px:**
  - `topbarVisible: true`, `deskNavHidden: true`
  - `bottomNavVisible: true`, `notchPathOk: true`, `fabCentered: true`, `homeActive: true`, `inqBadge: "1"`, `quickActionsVisible: true`
  - Drawer interaction: `sidebarOpen: true`, `overlayActive: true`, `bodyLocked: true`, `drawerClosed: true`, `profileMenuOpen: true`
  - Card proxy check on Courses (`courseCardToggleProxy`): toggling card status switch updated original desktop control (`before: true -> cardAfter: false, origAfter: false`).
- **Desktop Admin Isolation (1280px):** `topbarHiddenOnDesktop: true`, `bottomNavHiddenOnDesktop: true`, `luxuryNavbarVisible: true`, `cardsCountOnDesktop: 0`, `overflowX: false`.
- **All 24 Tested Admin Pages at 375px & 320px (`overflowX: false`, `overflow320: false`, `topbarOk: true`, `bottomNavOk: true`):**
  - `admin/courses/index.php` (1 card), `admin/courses/add.php`
  - `admin/categories/index.php` (1 card)
  - `admin/course-content/index.php`
  - `admin/centres/index.php` (1 card), `admin/centres/add.php`
  - `admin/students/index.php` (1 card), `admin/students/add.php`, `admin/students/inquiries.php` (1 card)
  - `admin/certificates/index.php` (1 card)
  - `admin/enrollments/index.php` (1 card)
  - `admin/progress/index.php` (1 card)
  - `admin/student-accounts/index.php` (1 card)
  - `admin/orders/index.php` (1 card)
  - `admin/payments/index.php` (1 card), `admin/payments/sandbox.php` (1 card)
  - `admin/reports/index.php` (1 card)
  - `admin/newsletter/index.php` (1 card)
  - `admin/frontend/company_details.php`, `admin/frontend/hero_section.php`, `admin/frontend/about.php`, `admin/frontend/gallery.php`
  - `admin/settings/index.php`, `admin/settings/activity_logs.php` (4 cards)
- **Browser Runtime Cleanliness:** `consoleErrors: []`, `pageErrors: []`, `failedNetwork: []`.

### Visual Screenshot Inspection Results
Screenshots captured in scratch verification confirmed:
- Mobile admin topbar, 2-column KPI cards, mobile Quick Actions grid, curved-notch SVG bottom bar, floating center menu button, and pending inquiry badge align cleanly at 375px.
- Slide-out drawer opens cleanly over blurred overlay with accessible close control.
- Visual review identified a low-contrast white pencil icon inside `#fef3c7` background on `.btn-action.btn-edit` buttons; fixed in `admin/assets/css/styles.css` (`color: #92400e !important`), rebuilt Vite assets, re-ran all suites, and re-verified dark amber icon contrast in the refreshed screenshot.

---

## 3. Extracted Production ZIP Verification

- **Archive:** `E:\All-Projects\MY-PROJECTS\PHP-Projects\acesd-responsive-production.zip`
- **Structure & Exclusions:** `ZIP_STRUCTURE_CHECK: PASSED`, `PASS | zip_excludes | clean`
- **Production Guard (`APP_ENV=production` with empty DB password):** `PASS | prod_root_guard | rc=1`
- **Fresh Isolated DB Migration & Boot:** `PASS | zip_fresh_migrate | schema_version=6 | tables=27`
- **Rendered Endpoints from Extracted ZIP:**
  - `index.php` (`125,411` bytes) — Passed
  - `syllabus.php` (`31,526` bytes) — Passed
  - `enroll.php` (`39,007` bytes) — Passed
  - `api/lms.php?action=categories` (`116` bytes) — Passed
  - `sitemap.php` (`766` bytes) — Passed

---

## 4. Limitations / Manual Follow-ups Not Executed

- **Physical iOS / Android Hardware Touch Device Testing:** Verified using Headless Chrome mobile/touch emulation (`Emulation.setTouchEmulationEnabled` + mobile DPR/viewports 320px–1920px), not on physical iPhone/Android hardware.
- **Live cPanel Production Deployment & External SMTP Credentials:** Verified using isolated MailHog/SMTP capture and Apache local setup (`http://localhost/MY-PROJECTS/PHP-Projects/acesd-project/`), without deploying to `https://acesd.in/`.
