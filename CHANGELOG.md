# Changelog

All notable production-readiness, security, database, API, and functional fixes applied to ACESD.

## [Unreleased]
- **Hero Buttons (`index.php`):** Removed the `Explore CSE Courses` and `View Sample Certificate` buttons from the homepage hero section.
- **Mobile Hero Model (`index.php`, `assets/src/css/public.css`, `assets/src/js/public.js`):** Unified the isometric hero model across viewports — the floating 5-step orbit cards now render on mobile/tablet exactly like desktop (revealed when the stack is tapped/hovered, enlarged model and edge-anchored readable cards on phones), replacing the separate always-visible stacked mobile card grid. Tapping a floating card highlights its stage and pins the exploded stack open.
- **Institutional Governance Section (`index.php`):** Redesigned `Academic Heritage & Institutional Governance` into a compact professional masthead with a single divided pillar strip, tighter Academic Directorate/Standards panels, and a dark key-facts assurance strip (registration, Trust Act, MCA, headquarters, QR registry + Verify Certificate action) — all existing copy retained in ~25–28% less vertical space with no horizontal overflow.
- **Contact & Admissions Desk Section (`index.php`):** Redesigned `Contact & Admissions Desk` with the same compact system — slim masthead, denser 2-column head-office details, centres as a compact 2-column card grid, tighter inquiry form spacing, and a reduced-height jurisdiction map — retaining all contact data, centre/branch logic, map embed, and inquiry-form IDs/behaviour in ~16–20% less vertical space.
- **Admin Courses List (`admin/courses/index.php`, `functions/courses.php`):** Redesigned into a compact professional panel — slim header with overall total/active/hidden stats and Categories shortcut, search/filter merged into the table toolbar with a `Showing X–Y of Z` range, and dense 49px rows now showing thumbnail, title, code, category, duration, last-updated, payable fee with strike/discount %, enrolled count, display order, status toggle, and view/roadmap/edit/archive actions. `listCoursesAdmin()` now also returns category name, enrolled-students count, and overall status stats. Content height reduced ~31% (desktop) / ~39% (laptop) with no horizontal overflow.
## [2.8.0] - 2026-12-14 — Legacy `abcoedtech_acesd` & ACETECH Compatibility, Course Roadmap & Fees Toggle (`v9`, 28 Tables)

### Database Compatibility & Non-Destructive Migrations
- **Completed Migrations `007`–`009` (`LATEST_SCHEMA_VERSION = 9`):**
  - Integrated `007_course_roadmap_column` (`courses.roadmap`) and `008_course_show_fees_column` (`courses.show_fees`) alongside `009_legacy_compatibility_restoration` (`26` combined `courses` columns, `319` total columns on fresh/upgraded original DBs).
  - Restored and preserved all 12 original `abcoedtech_acesd` tables and all original fields (`students` 36 columns with `mobile VARCHAR(50)` + `uniq_source_student`, `courses` legacy `name`, `description`, `thumb`, `students`, `is_active`, `student_courses` 15 columns incl. `batch_code`, `roll_no`, `enrolled_at`, `completed_at`, `certificates.course_id` + `fk_cert_course`, `import_batches` 11 columns, `hero_section.btn_text` & `btn_link`).
  - Removed destructive `DROP COLUMN` / `DROP INDEX` logic from `002_optimize_schema_and_indexes.php` and guarded `certificate_courses` backfill so InnoDB `AUTO_INCREMENT` does not bump unnecessarily.
  - Preserved original `updated_at` timestamps and historical field values bit-for-bit across upgrades (`001` and `009` backfill only newly added or empty new fields and preserve `updated_at = updated_at`).
  - Made `schema_migrations` backward-compatible with original `(id, migration_name, applied_at, details)` rows while enforcing contiguous versioned tracking (`1..9`) and postcondition verification.
- **Course Triggers & Fail-Closed Trigger Verification (`database/migrations.php`, `database/initializer.php`, `database/migrate.php`, `database/schema.sql`):**
  - Added `trg_courses_bi_compat` and `trg_courses_bu_compat` so direct MySQL `INSERT`/`UPDATE` statements from ACETECH populate `course_code`, `slug`, `title`, `short_description`, `thumbnail_path`, and `status` cleanly without duplicate empty-string unique keys.
  - Replaced silent trigger-creation fallback with strict `hasValidCoursesCompatibilityTriggers()` & `verifyDatabaseCompatibility()` checks and `php database/migrate.php --verify`, failing closed without marking v7 complete when MySQL `TRIGGER` privilege is unavailable.
  - Matched foreign-key integer signedness dynamically (`resolveIdType()`) to preserve signed `INT` primary keys on original tables.

### Application & Security Compatibility Fixes
- **Legacy Hydration & Certification (`functions/courses.php`, `functions/students.php`, `functions/certificates.php`, `functions/enrollments.php`, `functions/inquiries.php`, `functions/reports.php`, `verify_certificate.php`, `admin/students/view.php`):**
  - Added non-destructive read-time fallbacks (`hydrateCourseRow()`, `hydrateStudentRow()`) and `COALESCE(cc.course_id, c.course_id)` resolution across verification, enrollment, and reporting queries.
  - Fixed `getCertificateDataForView()` `SELECT`/`GROUP BY` for MySQL 8.0 `ONLY_FULL_GROUP_BY` compliance.
  - Added `0`/`91` phone normalization for legacy 11/12-digit student numbers and `CID` search + safe display of non-sensitive institutional student fields (`batch`, `CID`, `school_name`, `city/state`, `date_of_joining`).
  - Fixed `createCourseModule()` missing `'status'` array key warning in `functions/lms_content.php`.
- **Documentation & Clean Release (`README.md`, `CPANEL_DEPLOYMENT_GUIDE.md`, `FINAL_COMPATIBILITY_AND_TEST_REPORT.md`):**
  - Updated deployment & rollback procedures for live `abcoedtech_acesd` upgrades, MySQL `TRIGGER` privileges, missing binary asset migration, and `ACESD-FINAL-RELEASE.zip` verification.

## [2.7.0] - 2026-12-12 — Navigation, Dedicated Student Login & Certificate Verification, Website Content Simplification

### Frontend Navigation & Dedicated Pages
- **Shared Navbar & Footer (`includes/public_header.php`, `includes/public_footer.php`, `includes/public_shell.php`):**
  - Replaced `How It Works` in desktop and mobile navigation with `Verify Certificate` (`verify-certificate.php`) while keeping the homepage `#how-it-works` section intact.
  - Replaced the `Student Login` modal trigger button with a link to `student-login.php` across desktop, mobile, and footer menus, with active navigation states (`aria-current="page"`).
  - Connected header/footer branding logo and footer contact details dynamically to `company_details` with safe defaults (`assets/images/acesd-logo.jpg`).
- **Separate Student Login Page (`student-login.php`):**
  - Dedicated ONEST / `#1C5973` / `#F8F7F3` student portal page with `noindex, nofollow` + private no-store cache headers, email/password validation, show/hide password toggle, password recovery panel (`student_request_reset` / `student_complete_reset`), and SSR + AJAX student dashboard (`student_login`, `student_me`, `student_logout`).
  - Removed inline login modal includes from `index.php`, `enroll.php`, `syllabus.php`, and `unsubscribe.php`, and archived the obsolete `includes/public_login_modal.php` outside docroot.
- **Separate Verify Certificate Page (`verify-certificate.php`, `verify_certificate.php`):**
  - Created public `verify-certificate.php` UI wired to the preserved operational `verify_certificate.php` backend (supporting historical QR links, Certificate ID, Student ID, Enrollment No., and Registration No.).
  - Updated `verify_certificate.php` unified query handling so multiple valid certificates per student return all valid certificates (`certificates: [...]`), uncertified student records never pass as valid issued certificates, and revoked certificates return distinct revoked status (`revoked: true`).
  - Replaced redundant inline `#verify-form` on `index.php` with a theme-matching CTA link to `verify-certificate.php`, keeping the homepage Certificate Specimen intact.
  - Wired homepage `#hero-section` copy dynamically to `hero_section` (`heading`, `subheading`, `description`) with safe defaults.

### Admin Panel Simplification & Security Fixes
- **Website Content Menu (`admin/includes/sidebar.php`, `admin/assets/js/sidebar_navbar.js`):**
  - Renamed `Website Content Management` dropdown to `Website Content` with 3 active items directly synced to the live public frontend: `Website Information` (`admin/frontend/company_details.php`), `Hero Section` (`admin/frontend/hero_section.php` — removed unused hero image upload while keeping DB column intact), and `Newsletter Subscribers` (`admin/newsletter/index.php`).
  - Archived unused `admin/frontend/about.php`, `admin/frontend/gallery.php`, and `admin/assets/js/gallery.js` outside docroot.
- **Certificates UI Fix (`admin/certificates/index.php`):** Replaced unsafe `innerHTML` rendering in certificate verification modal with safe DOM APIs and added missing `.pill-partial` CSS badge styling.
- **SEO & Build (`sitemap.php`, `robots.txt`, `assets/src/css/public.css`, `assets/src/js/public.js`, `assets/src/js/icons.js`):** Added `verify-certificate.php` to `sitemap.php`, disallowed `student-login.php` in `robots.txt`, added Tailwind `@source` entries, removed obsolete modal/inline verify JS listeners, and verified Vite production build.

## [2.6.0] - 2026-12-11 — Production Readiness & Security Hardening Release

### Database & Migrations
- **Added Migration `006_production_readiness_schema` (`LATEST_SCHEMA_VERSION = 6`):**
  - Added `reference_sequences` table for atomic, lock-safe sequence counters (`app_no:{YYYY}`, `student_id:{YYYY}`, `student_acc:{YYYY}`, `cert_id:{YYYY}`).
  - Added `course_categories` table (`status`, `display_order`, `slug` UNIQUE) and `courses.category_id` foreign key (`ON DELETE SET NULL`) plus composite index `idx_courses_status_cat_order`.
  - Added `student_inquiries.idempotency_key` (`UNIQUE`) and composite pending indexes (`idx_inq_status_email`, `idx_inq_status_mobile`).
  - Added `newsletter_subscribers` table (`email` UNIQUE, `status`, `unsubscribe_token` UNIQUE, consent audit columns).
- Updated `database/tables/courses.php`, `database/tables/inquiries.php`, `database/tables/extensions.php`, `database/initializer.php`, and `database/schema.sql` for parity between fresh installations and v5->v6 migrations.

### Concurrency, Enrollment & Data Integrity
- **Atomic Reference Generation (`functions/helpers.php`, `inquiries.php`, `students.php`, `student_accounts.php`, `certificates.php`):** Replaced race-prone `MAX(CAST(SUBSTRING(..., -4))) + 1` logic with row-locked `nextAtomicSequence()` using `SUBSTRING_INDEX` seeding — eliminates parallel duplicate key collisions, supports >9,999 yearly records (`10000+`), and cleanly isolates per-year sequences.
- **Duplicate Inquiry & Retry Protection (`functions/inquiries.php`, `enroll.php`, `assets/src/js/public.js`):** Added per-render `idempotency_key`, transactional row locking (`FOR UPDATE`), bounded deadlock/duplicate retry loop, normalized email/mobile comparison, overlapping-course duplicate pending blocking (`409` while preserving distinct-course and post-review inquiries), and optional non-blocking confirmation emails.

### API, Auth, Rate Limiting & Mailer
- **Standardized API Handler (`api/lms.php`, `config/bootstrap.php`):** Enforced HTTP method allowlists (`405` + `Allow`), `Content-Type` verification (`415`), JSON parsing/size guards (`400`/`413`), output buffering against warning leaks, and JSON `503` responses on `.env`/DB bootstrap failures.
- **Hardened Rate Limiting & Proxy Handling (`functions/auth.php`, `config/env.php`, `verify_certificate.php`, `studentverification.php`):** Added trusted-proxy CIDR verification (`TRUSTED_PROXIES`), atomic `consumeRateLimit()` IP + account throttles, `429` + `Retry-After` headers, and automatic garbage collection of expired throttle files.
- **Authenticated SMTP Socket Client (`functions/mailer.php`, `config/app.php`, `.env.example`):** Implemented pure-PHP RFC-5321/4954 SMTP transport (`ssl://`, `STARTTLS`, `AUTH LOGIN`, multipart HTML + plain ACESD email templates, credential redaction in logs).
- **Auth & Upload Security (`functions/auth.php`, `functions/student_accounts.php`, `functions/uploads.php`, `includes/public_shell.php`, `.htaccess`):** Added `password_needs_rehash()` upgrades on login, session-isolated `logoutAdmin()`, strict public CSP (`script-src 'self'`), upload double-extension executable blocking, `getimagesize()` / `%PDF-` magic header checks, and non-duplicate `Header setifempty` + compression/caching directives.

### Frontend, Admin, Categories, Newsletter & SEO
- **Course Categories:** Added Admin Category Manager (`admin/categories/index.php`), category selector in `admin/courses/form.php`, dynamic homepage category filter pills + client/API filtering, and category badge in `syllabus.php`.
- **Newsletter System:** Added DB-backed subscription API (`newsletter_subscribe`), consent checkbox in `includes/public_footer.php`, public confirmation page `unsubscribe.php`, and Admin console + formula-safe CSV export (`admin/newsletter/index.php`).
- **Dynamic Homepage Stats & SEO:** Replaced static hero counts (`10K+`, `4.9/5`) with live DB course and valid certificate counts while keeping the approved design; added canonical tags, `robots.txt`, and dynamic `sitemap.php`.
