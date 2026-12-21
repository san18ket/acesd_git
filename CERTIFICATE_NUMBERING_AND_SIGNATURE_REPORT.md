# ACESD — Certificate Numbering, Signature Management & UX Upgrade Report

**Date:** 2026-12-21  
**Schema Version:** `19` (`LATEST_SCHEMA_VERSION = 19`)  
**Migration Added:** `database/migrations/019_numbering_settings_defaults.php`

---

## 1. Summary of Changes

### A. Course Management — Custom Course Short Code
- **Updated:** [admin/courses/form.php](admin/courses/form.php), [admin/courses/index.php](admin/courses/index.php), [functions/courses.php](functions/courses.php)
- Renamed field label to **Course Short Code** with clear helper text (`Enter a short code for enrollment numbers. Example: Python = PY, C++ = CPP.`).
- Reuses existing `courses.course_code` column (zero schema change).
- Automatically converts input to uppercase and restricts to alphanumeric + hyphen characters.
- Prevents duplicate course codes with clear user-friendly messages.
- Displays a **live enrollment number example** using the configured global enrollment prefix and current year (e.g. `ACE/2026/PY/300`).
- Clearly highlights legacy placeholder `AC-[A-F0-9]{12}` course codes in `admin/courses/index.php` and `admin/courses/edit.php` as **Needs short code** without breaking ACETECH triggers or sync.
- Editing a course short code does **not** change previously issued enrollment numbers and does **not** reset that course's counter.

### B. Numbering System (Independent Course Counters & Permanent Registration No.)
- **Updated:** [functions/certificates.php](functions/certificates.php)
- **Migration:** [database/migrations/019_numbering_settings_defaults.php](database/migrations/019_numbering_settings_defaults.php) (reuses existing `app_settings` & `reference_sequences` — **zero new tables**)
- **Enrollment Number Format:** `{PREFIX}/{YEAR}/{COURSE_CODE}/{SERIAL}` (e.g. `ACE/2026/PY/300`, `ACE/2026/CPP/300`, `ACE/2026/JAVA/150`).
  - Independent counter per course keyed by stable `course_id` (`course_enroll_no:course:{course_id}`).
  - Counters do **not** reset when the year changes or when a course short code is edited.
  - Complete enrollment number uniqueness enforced across `student_courses`, `certificates`, and `certificate_requests` inside transactions with `FOR UPDATE` row locking.
- **Registration Number Format:** `{PREFIX}{SERIAL}` (default: `ACE16`, `ACE17`, `ACE18`, no separator).
  - Single global counter (`student_reg_no:global`).
  - Permanent per student — reused across multiple courses.
  - Existing legacy formats (e.g. `E-3864`) are preserved and reused untouched.
- **Safe Minimums & Forward Adjustments:**
  - Setting **Start From = 300** stores `current_value = 299` so the **exact next generated number is 300**.
  - Unsafe counter reductions are rejected server-side by scanning `students`, `student_courses`, `certificates` (including revoked), `certificate_requests`, and stored sequence floors.

### C. New Number Settings Page
- **Created:** [admin/certificates/number-settings.php](admin/certificates/number-settings.php)
- Two mobile-responsive tabs in `#0B1F3A` navy design system:
  1. **Enrollment Number:** Global prefix, automatic year display, searchable course list, short code status, Last Used, Start From per course, live Next Enrollment preview, Save Settings with confirmation.
  2. **Registration Number:** Registration prefix, Last Used, Start From, live Next Registration Number preview with multi-course example, Save Settings with confirmation.
- Exposes zero technical sequence names, SQL details, or internal database IDs.

### D. Simplified Workflow & Director Signature Management
- **Created:** [admin/certificates/signature.php](admin/certificates/signature.php)
  - Upload, preview, replace, or remove the authorized Director **facsimile signature** (clearly labeled as facsimile, not cryptographic).
  - Strictly validates PNG, JPG, and WEBP image content, MIME, dimensions, and **2 MB max** upload limit in existing private storage (`storage/private/certificate_assets/`).
  - Reuses `uploadCertificateTemplateAsset()` and publishes a new template version (`updateDirectorSignatureSettings()`) while preserving all historical signature assets and certificate template snapshots.
  - Displays a live A4 certificate placement preview using the canonical renderer.
- **Updated:** [admin/certificates/generate.php](admin/certificates/generate.php)
  - Added inline **Generate Numbers** action button directly when eligible (reusing existing verification/payment/eligibility rules without bypassing checks).
- **Updated:** [admin/certificates/print.php](admin/certificates/print.php), [institute/certificates/print.php](institute/certificates/print.php), [admin/certificates/view.php](admin/certificates/view.php), [institute/certificates/view.php](institute/certificates/view.php), [functions/certificate_renderer.php](functions/certificate_renderer.php)
  - Added **`Print with Director Signature`** checkbox (checked by default when a signature asset is available; disabled/unchecked with clear notice when no signature is configured).
  - Updates live iframe preview immediately and applies **strictly to the current print request** (`?sig=1` / `?sig=0`).
  - Unchecking completely hides the signature image server-side while keeping the signature line, **Director of ACESD** designation, QR code, Cormorant Garamond Bold Italic font, watermarks, borders, and A4 portrait layout 100% intact.
  - Never modifies the template, historical snapshots, other certificates, or permissions; zero print UI controls appear on printed output/PDF.
- **Updated:** [admin/includes/sidebar.php](admin/includes/sidebar.php) & [admin/assets/js/sidebar_navbar.js](admin/assets/js/sidebar_navbar.js)
  - Certificate Management submenu: `Certificate Requests`, `Issued Certificates`, `Certificate Template`, `Number Settings`, `Director Signature` with active highlight states on desktop & mobile.

---

## 2. Actual Test Results

| Test Case | Result | Evidence |
|---|---|---|
| PHP syntax lint (`E:\xampp\php\php.exe -l`) on all 31 modified/new PHP files | **PASS** | `Errors: 0` |
| Vite production build & verification (`npm run build && npm run verify:build`) | **PASS** | Built cleanly (`936ms`), manifest/assets/fonts verified |
| Migration `019` idempotency (run twice on isolated MariaDB 10.4.32 test DB) | **PASS** | Default `ACE` prefixes seeded cleanly |
| `PY=300`, `CPP=300`, `JAVA=150`, `Reg=ACE16` settings save & preview | **PASS** | Preview confirmed `ACE16` |
| Placeholder `AC-...` course code rejected cleanly | **PASS** | Friendly `"Please add a course short code first..."` message |
| Sanket + Python → `ACE16` & `ACE/2026/PY/300` | **PASS** | Exact match |
| Sanket + C++ → `ACE16` (reused) & `ACE/2026/CPP/300` (independent) | **PASS** | Exact match |
| Virat + Python → `ACE17` & `ACE/2026/PY/301` | **PASS** | Exact match |
| Rohit + C++ → `ACE18` & `ACE/2026/CPP/301` | **PASS** | Exact match |
| Idempotent repeated allocation click | **PASS** | Reused `ACE16` & `ACE/2026/PY/300` without incrementing |
| Legacy `E-3864` registration preserved untouched | **PASS** | Reused `E-3864`, assigned `ACE/2026/PY/302` |
| Year change `2026 → 2027` continues course counter | **PASS** | Assigned `ACE/2027/PY/303` |
| Unsafe registration & course counter reductions rejected | **PASS** | `17 < 19` and `300 < 304` rejected |
| Course code edit (`CPP → CPP2`) + prefix change (`ACE → ACS`) preserves history | **PASS** | Historical `ACE/2026/CPP/300` untouched; new got `ACS/2026/CPP2/302` |
| Unsigned certificate hides signature image & keeps line + designation | **PASS** | No `id="director-signature-img"`, keeps `<line>` & `Director of ACESD` |
| Approved Cormorant Garamond Bold Italic font embedded in print doc | **PASS** | `ACESDCormorantGaramond` + `data:font/ttf;base64,` verified |
| Print document preserves A4 portrait & hides print UI controls | **PASS** | `size: A4 portrait;`, no checkbox/controls inside document |
| Live multi-process concurrent allocation stress test | **NOT TESTED** | Row-locking (`FOR UPDATE`) implemented; concurrent HTTP stress test not executed in this session |
| Live browser visual upload of PNG signature + print-to-PDF visual check | **NOT TESTED** | Requires manual browser check on local Apache |
| Live ACETECH cross-database transfer test | **NOT TESTED** | ACETECH source DB/project not modified or present in workspace; existing triggers & columns preserved |
| Physical printer feed & phone camera QR scan | **NOT TESTED** | Physical hardware unavailable |

*Note: Isolated test database `acesd_test_verify_tmp` was dropped cleanly after testing. `.env` was never modified and no live production database was touched.*

---

## 3. Deployment Checklist

1. Back up the live database and `storage/private/certificate_assets/` before deploying.
2. Deploy `ACESD-FINAL-RELEASE.zip` (preserving live `.env`, `uploads/`, and `storage/private/certificate_assets/`).
3. Run `php database/migrate.php && php database/migrate.php --verify` to apply Migration `019`.
4. Open **Certificates → Number Settings** to set any desired starting numbers matching previously issued physical certificates.
5. Open **Certificates → Director Signature** to upload the transparent PNG signature and verify placement.
6. Set custom **Course Short Codes** (`PY`, `CPP`, `C`, `JAVA`, etc.) on any courses flagged **Needs short code**.
7. Test printing one certificate **with** and one **without** the **Print with Director Signature** checkbox on A4 portrait paper.
