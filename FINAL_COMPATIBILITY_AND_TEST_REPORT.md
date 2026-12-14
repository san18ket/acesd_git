# ACESD Final Compatibility, Verification & Test Report

**Status:** `RELEASE CANDIDATE — PRODUCTION VERIFICATION REQUIRED`  
**Date:** `2026-12-14`  
**Schema Version:** `9` (`007_course_roadmap_column`, `008_course_show_fees_column`, `009_legacy_compatibility_restoration`)  
**Engine Tested Locally:** MariaDB `10.4.32`, PHP `8.2.12`, Apache (XAMPP), Node/Vite `8.4.2`

---

## 1. Database Compatibility Matrix

| Metric | Original SQL (`abcoedtech_acesd.sql`) | Pre-Upgrade Dev DB (`acesd_db` v6 backup) | Final Staging (`acesd_staging_orig`) | Final Local Dev (`acesd_db`) |
|---|---:|---:|---:|---:|
| Total tables | 12 | 27 | 28 | 28 |
| Total columns | 134 | 270 | 319 | 319 (`316` when upgraded from v6) |
| `students` | 21 | 1 | 21 | — |
| `student_courses` | 21 | 1 | 21 | — |
| `courses` | 5 | 1 | 5 | — |
| `certificates` | 3 | 0 | 3 | — |
| `certificate_courses` | 3 | 0 | 3 | — |
| `schema_migrations` | 1 (`id=1`) | 6 (`v1..v6`) | 10 (`id=1` + `v1..v9`) | 9 (`v1..v9`) |

*(All 27 application tables match column-for-column across fresh installs, upgraded `abcoedtech_acesd.sql`, and upgraded `v6` dev backups; a 3-column difference `319` vs `316` appears only on pre-existing `v6` dev DBs whose `schema_migrations` omits legacy log columns `id`, `migration_name`, `details`.)*

---

## 2. Historical Data Preservation & ACETECH Contract Summary

- **Bit-for-Bit Historical Data Parity:** Deterministic SHA-256 checksums across all original columns (including `created_at` and `updated_at`), row counts, primary keys, password hashes, and `AUTO_INCREMENT` values matched 100% before vs. after upgrading `abcoedtech_acesd.sql` in isolated staging (`acesd_staging_orig`).
- **Course Triggers (`trg_courses_bi_compat`, `trg_courses_bu_compat`):** Installed, definition-verified via `information_schema.TRIGGERS`, repaired when stale/partial, and fail closed without marking `v9` complete if the migration user lacks MySQL `TRIGGER` privilege.
- **ACETECH Integration Simulation:** Simulated legacy `students` (26 fields), `courses` (legacy-only `INSERT`/`UPDATE` omitting `course_code`/`slug`), `student_courses`, `ON DUPLICATE KEY UPDATE` on `(source_system, source_student_id)`, certificate preservation, and historical certificate verification (`ACESD-CERT-2026-0001`..`0003`) passed in isolated staging. **Original ACETECH and original ACESD source code archives were not supplied**, so tests reflect simulated legacy database contract verification rather than live ACETECH execution.

---

## 3. Executed Test Results Summary

| Check / Suite | Result | Scope & Notes |
|---|---|---|
| PHP Syntax Lint (`php -l`) | **Passed** (`122 / 122` files, `0` errors) | All application PHP files excluding `node_modules/` & `.git/` |
| Compatibility & Regression Suite | **Passed** (`31 / 31` assertions) | Fresh DB install (`28` tables, `319` cols), `schema.sql` import, original SQL upgrade + `updated_at`/SHA-256 parity, v6 dev DB upgrade (`28` tables, `316` cols), idempotency, interrupted column/gap/trigger repair, restricted `TRIGGER`-privilege fail-closed check, `migrate.php --verify`, historical certs 1–3, ACETECH simulated student/course writes, student #15 edit, space-filename/traversal photo checks, inquiry, student portal auth, LMS, `listCoursesAdmin` search, `toggleCourseFees`, `saveCourseRoadmap`, `addCourse`, sandbox payment, newsletter, CSV escape, production checkout fail-closed |
| Frontend Build & Audit | **Passed** | `npm run build` (`vite v8.4.2`) + `npm run verify:build` + `npm audit --omit=dev` (`0` vulnerabilities) |
| Apache HTTP & Security Checks | **Passed** | `200` on public/verify/auth pages & `api/lms.php?action=courses`; `302` on unauthenticated `admin/index.php`; `403` on `.env`, `.env.example`, `database/schema.sql`, `CHANGELOG.md`, `package.json`, `vite.config.js`, `scripts/verify-build.mjs`, `storage/logs/*`, `uploads/students/.htaccess`, `includes/`, `config/`, `functions/`, `setup_admin.php`, unsigned `student_photo.php` |
| Release Archive Build & Extraction Test | **Rebuilt & Verified** | [ACESD-FINAL-RELEASE.zip](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/_acesd_backups/ACESD-FINAL-RELEASE.zip) extracted cleanly outside workspace, verified lint + fresh `migrate.php` + `--verify` + boot without `node_modules` |
| Browser Responsive DOM Audit (`320px`–`1920px`) | **Blocked** | Chrome DevTools remote debugging unavailable locally (`DevToolsActivePort` missing) |
| MySQL `8.0.46` Engine Execution | **Blocked** | Local server runs MariaDB `10.4.32`; production MySQL `8.0.46` verification required on staging/cPanel |
| Live ACETECH End-to-End Smoke Test | **Blocked** | Requires authorized production/staging maintenance window on `https://acetech.abcoedtech.org/` & `abcoedtech_acesd` |

---

## 4. Missing Historical Binary Assets Inventory

`abcoedtech_acesd.sql` contains filename/path references only and does not embed binary image/PDF files. During production cutover, preserve or copy the live hosting files cleanly into:
- `uploads/students/` — Original student profile photographs referenced by historical `students.pfp` / `students.profile_photo`
- `uploads/courses/thumbnails/` & syllabus PDFs — Course images/syllabi if stored on live hosting
- `uploads/company/`, `uploads/hero/`, certificate templates/signatures — Live site branding and historical certificate assets

---

## 5. Deployment & Rollback

See [`CPANEL_DEPLOYMENT_GUIDE.md`](CPANEL_DEPLOYMENT_GUIDE.md) Sections 1–23 for the complete `abcoedtech_acesd` upgrade sequence, cPanel privilege checklist (`TRIGGER` requirement), non-SSH one-time cron execution path, asset migration, post-deployment smoke tests, and rollback procedure.
