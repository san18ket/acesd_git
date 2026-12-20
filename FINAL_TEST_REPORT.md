# ACESD Certification Management System — Final Test & Verification Report

**Report Date:** 2026-12-19  
**Schema Version:** `18` (`LATEST_SCHEMA_VERSION = 18`)  
**Scope:** Complete end-to-end verification of schema version 15, the Digital Certificate Management, Template Customization, Immutable Snapshot, Enrollment-Number QR Verification (`verify-certificate.php?enrollment_no=...`), Institute Sharing & Print workflows, Database Initializer & Migration 013/014/015 recovery, Security/RBAC/IDOR protections, Production Compatibility, and Release ZIP Integrity (`ACESD-FINAL-RELEASE.zip`).

---

## 1. Architecture & Fixes Verified in Schema Version 15

- **Database Initializer & Migration Integrity (`database/initializer.php`, `database/migrations.php`, `database/tables/certificates.php`, `database/migrations/005_*.php`, `009_*.php`, `013_*.php`, `014_*.php`, `015_*.php`)**:
  - Added `certificate_template_assets`, `certificate_template_versions`, and `certificate_sharing_logs` to `requiredDatabaseTables()`.
  - Added single-query `information_schema.COLUMNS` verification (`getCriticalSchemaColumnsMap()`) plus a 60-second web-request verified-schema stamp cache (`storage/.schema_verified_*.json`), eliminating blind-stamping on fresh installs while recovering missing schema elements cleanly even if `schema_migrations` already reports version 15.
  - Guarded legacy `005` (`payments`, `orders`) and `009` (`order_id`) checks so fresh installations and upgrades no longer expect obsolete LMS tables removed by Migrations `013`/`014`.
  - Removed redundant `certificates.centre_id` references across schema definitions and PHP queries; authoritative institute ownership is resolved via `COALESCE(cr.centre_id, sc.centre_id)` (`resolved_centre_id`).
- **Complete Digital Certificate Workflow**:
  - Institute request → Payment settlement/verification (`institute_payments`, `institute_payment_allocations`, authorized waivers, and 2-step special authorization) → Student verification (`student_verified`) → Concurrency-safe permanent Student Registration No. (`E-{sequence}`) & Course Enrollment No. (`ACE/{year}/{course_code}/{sequence}`) generation (`numbers_generated`) → Official Certificate issuance with immutable template/content snapshots → Main Admin A4 Preview & explicit Preview Review confirmation → Idempotent Digital Sharing to owning Institute (`shared_with_institute`, `shared_centre_id`, notifications) → Institute Student Records Certificate column, Preview & A4 Print.
  - Direct certification (`admin/certificates/certify.php`) preserves self-registered and ACETECH workflows while blocking payment/verification bypasses for institute enrollments.
- **Certificate Design, Typography & Template Management (`admin/certificates/template.php`)**:
  - Reusable isolated SVG renderer ([`functions/certificate_renderer.php`](functions/certificate_renderer.php)) preserves the master [`storage/certificate_templates/original_certificate.html`](storage/certificate_templates/original_certificate.html) artwork, decorative borders, watermarks, ribbon, headings, coordinates, QR geometry, A4 portrait dimensions (`210 mm × 297 mm`), and local `MedievalSharp.ttf` student name font *(documented blackletter alternative to the original embedded sample raster image's Matura MT Script Capitals)* with Unicode/Devanagari fallback.
  - Supports branding, logos, repeating text & central logo watermarks, all editable static texts and `{{...}}` placeholders (rejecting HTML/`<script>` and unknown placeholders), uploaded director signature, border/footer customization, Save Draft (isolated from official certificates), Publish Version, Reset to Original, Version Restore, and private UUID asset delivery (`admin/certificates/asset.php`).
- **Enrollment-Based QR Verification (`functions/qrcode.php`, `verify-certificate.php`, `verify_certificate.php`)**:
  - Local pure-PHP ISO/IEC 18004 QR SVG encoder (`LocalQrEncoder`) encodes `appFullUrl('verify-certificate.php?enrollment_no=' . rawurlencode($enrollmentNo))`.
  - Scanning automatically verifies on the server via `verifyCertificateByEnrollmentNo()`, matching strictly by course enrollment without exposing student email, phone, documents, payment info, or public print buttons, while preserving backward compatibility for historical `?id=` certificate QR snapshots.
- **Additional Audit Fixes Verified**:
  - Fixed `TypeError` in `admin/institute-payments/view.php` (derived per-enrolment `status` from minor-unit balances).
  - Added missing `$requiredPermission` guards on `admin/notifications/api/api.php` (`content_manage`) and `admin/institute-payments/api/student-payment-history.php` (`institute_payments_manage`).
  - Added unconfigured UUID `AC-[A-F0-9]{12}` course code rejection in `allocateStudentAndEnrollmentNumbers()`.
  - Fixed `create_release.ps1` to copy `storage/certificate_templates/*`, keep Migrations `013`/`014`, copy `uploads/.htaccess`, and exclude dev helper scripts.

---

## 2. Final Verification Results (Executed Against Local Apache & Isolated MySQL)

| Verification Area | Scope & Evidence Observed | Result |
|---|---|---|
| **PHP Syntax Validation (`php -l`)** | All `191` project PHP files (`0` errors); all `188` packaged PHP files inside extracted ZIP (`0` errors) | **PASS** |
| **JavaScript Validation & Vite Build** | `node --check` on `8/8` source JS files (`0` errors); `npm run build` (`1.19s`) | **PASS** |
| **Database Migrations & Schema Verify** | `php database/migrate.php --verify` on live `acesd_db` (`Missing tables: 0 \| Schema version: 15 \| Triggers: OK`); isolated empty DB install (`acesd_fresh_final`), `v14 → v15` upgrade (`acesd_v14_final`), and extracted-ZIP DB install (`acesd_zip_test`) all exited `0` | **PASS** |
| **Apache Live All-Page Audit** | `71` navigable routes (`3` auth endpoints + `68` public, main admin & institute GET routes) returned HTTP `200` with `0` PHP/SQL/`Something went wrong` errors and `0` newly logged bytes in `storage/logs/app.log` | **PASS** |
| **Chrome CDP Console, Network & Responsive Audit** | `17` core pages across Desktop (`1440×900`) and Mobile (`375×812`) → `34/34` passed with `0` console errors, `0` JS exceptions, `0` failed requests, `scrollWidth === clientWidth` | **PASS** |
| **Certificate Workflow, Concurrency & Snapshots** | Separate verify → 5x concurrent number allocation (`E-{seq}` reused across 2 courses, distinct enrollment nos) → issue → Admin preview → Preview Review confirmation → idempotent Institute sharing → fee waiver → 2-step special auth → ACETECH direct certify → `markCertificateDelivered()` | **PASS** |
| **Payment & Financial Integrity** | Unpaid/partial-pay restrictions enforced; verified revenue (`₹1000.00`) isolated strictly from waived amounts (`₹1000.00`) | **PASS** |
| **Independent QR Decoding & Auto-Verify** | Independent Chromium Canvas + `jsQR` decoded `5/5` QR SVGs (multi-course enrollment URLs, Admin/Institute identical QR SVGs, historical `?id=`, production `https://acesd.in/verify-certificate.php?enrollment_no=ACE%2F2026%2FPY%2F08`) + direct decode from rendered A4 PNG; Apache auto-verify handled valid, course-specific, revoked, unissued, invalid, missing, malformed, ambiguous legacy, and rate-limited (`#44`) cases | **PASS** |
| **A4 Print-to-PDF Output** | Headless Chrome `--print-to-pdf --no-pdf-header-footer`: exact **1 page**, `594.96 × 841.92 pt` (`209.89 × 297.01 mm`) A4 portrait | **PASS** |
| **Security & Isolation** | Private `.env` (`403`), `storage/logs/app.log` (`403`), invalid CSRF (`403`), unshared cert (`403`), cross-institute IDOR (`403`), revoked cert (`403`) verified; `.env` SHA-256 unchanged | **PASS** |
| **Release Package & Extracted Install Test** | `ACESD-FINAL-RELEASE.zip` (`3.61 MB`, `345` entries) verified clean of dev/secret files (`.env`, `.git`, `node_modules`, logs, `test_*.php`, `fix_*.php`, `lint_*.ps1`); extracted copy installed & passed `php database/migrate.php --verify` | **PASS** |
| **Physical Hardware Tests** | Physical printer ink/margin feed & handheld mobile phone camera QR scan on paper | **NOT TESTED** |

---

## 3. Production & cPanel Deployment Reminders (External Host Responsibilities)

1. Deploy `ACESD-FINAL-RELEASE.zip` to the target document root while preserving existing live server `uploads/` and `storage/private/certificate_assets/` contents.
2. Configure production `.env` manually (`APP_URL=https://acesd.in/`, DB host/credentials, `DB_AUTO_CREATE=false`, `DB_AUTO_MIGRATE=false` once initialized).
3. Run `php database/migrate.php && php database/migrate.php --verify` on the server and verify Apache `.htaccess`, SMTP transport, physical printing margins, and mobile QR scan over HTTPS.

---

## 4. Schema Version 16–18 Update — Approved `certificate (1).html` Design, Snapshot Migration, Print Isolation & `Cormorant Garamond Bold Italic` Student Name Font (2026-12-19)

### Summary of Approved Changes
- **Migration 016 (`016_approved_certificate_design_v2.php`):** Installed exact unchanged approved `certificate (1).html` (`storage/certificate_templates/original_certificate.html`, archiving prior v1 HTML to `original_certificate_v1_archive.html`), updated `functions/certificate_templates.php` and `functions/certificate_renderer.php` to exact approved v2 SVG coordinates (`viewBox="0 0 210 297"`, border `2,2,206,293`, watermark rect `16.4,17.5,177.2,262.5`, inner dotted border `16,17,178,263.5`, central logo watermark `51.0,104.559,108×87.882, opacity 0.13`, header logo `92.250,20.5,25.5×20.053`, QR `23.5,226.5,38×38` with label `42.5,264.5`, signature line `139..182, 253.5`, footer line `272.5` & text `277.5`). Preserved all three builtin PNG assets byte-for-byte (SHA-256 verified).
- **Migration 017 (`017_migrate_existing_certificate_snapshots_v2.php`):** Controlled, audited, idempotent upgrade of existing issued certificates (`ACESD-CERT-2026-0001` and `ACESD-QA-F634D7`) onto locked `approved_certificate_html_v2` snapshots. Preserved historical `v1` template row (`archived`), `content_snapshot_json`, `certificate_sharing_logs`, student/course/grade/reg/enroll/payment/status fields, and recorded provenance in `_migration_history` + `admin_activity_logs`.
- **Print Margin Isolation (`functions/certificate_renderer.php`, `admin/certificates/view.php`, `institute/certificates/view.php`):** Scoped screen-preview `body` padding/grid rules strictly inside `@media screen { ... }` and locked `html, body`, `.acesd-cert-stage`, `.acesd-cert-sheet`, and `.acesd-cert-svg` inside `@media print` to explicit `210mm × 297mm` (`flex: none`, `aspect-ratio: auto`, `break-after: avoid`). Verified that ~11 mm horizontal margins only occur if **US Letter (`8.5×11"`)** is selected instead of **A4 (`210×297 mm`)**.
- **Migration 018 (`018_student_name_font_cormorant_garamond.php`) — Final Approved Student Name Font:**
  - Installed static self-hosted **Cormorant Garamond Bold Italic (700)** at `assets/fonts/CormorantGaramond-BoldItalic.ttf` (`735,320` bytes) with SIL OFL 1.1 license at `assets/fonts/CormorantGaramond-OFL.txt`.
  - Applied pure black (`#000000`), weight `700`, `italic`, subtle boldness stroke (`stroke="#000000" stroke-width="0.24" paint-order="stroke fill"`), `font-size="13.4"`, `letter-spacing="0.1"`, centered at `x="105"`, `y="163.6"`.
  - Archived template `v2` intact and published `v3` (`Approved ACESD Design v2 — Cormorant Garamond`).
  - Controlled, audited, idempotent **font-only** patch on existing certificates' `template_snapshot_json` (changed only `student_name_*` keys + `_font_migration_history`; zero changes to border, logo, watermarks, spacing, QR, A4 dimensions, print margins, `content_snapshot_json`, or `certificate_sharing_logs`; audit rows `#127`–`#129` in `admin_activity_logs`).
  - Automatic long-name fitting (server-side shrink past 21 chars + client-side parent-inheriting SVG `getComputedTextLength()` guard).
- **SVG Auto-Fit & Mobile Fix:** Fixed inherited `<g font-size>` lookup in client-side `acesd-cert-fit-text` script and invoked `window.__acesdFitCertificateText()` before `window.print()`.

### Phase 16–18 Verification Results

| Verification Area | Evidence Observed | Result |
|---|---|---|
| **PHP Syntax (`php -l`)** | Zero syntax errors across all modified core, migration, admin, and institute PHP files | **PASS** |
| **Migrations `016`/`017`/`018` & Idempotency** | `php database/migrate.php` ran cleanly twice on each migration (`Schema version: 18 (latest: 18) \| Triggers: OK`); direct re-run of `018` produced `0` duplicate audit entries (`3 -> 3`) | **PASS** |
| **Strict Font-Only DB Diff** | Compared `pre_018_font_backup_*.json` vs live DB: `0` unexpected column or snapshot key changes; `certificate_sharing_logs` byte-identical | **PASS** |
| **Static Design Parity vs `certificate (1).html`** | Sheet-aligned pixel diff across `891,662` px: `99.9898%` exact `#RRGGBB` match (`MAE = 0.0001/255`) | **PASS** |
| **Browser Renders (Desktop, Existing Cert, Long Name, Mobile)** | `final_sanket_cormorant.png`, `final_cert_0001_cormorant.png`, `final_long_name_cormorant.png`, and `final_mobile_360_cormorant.png` verified visually; zero overlap, zero clipping | **PASS** |
| **Single-Page A4 PDF Print & Margins** | `ACESD_Final_Sanket_A4.pdf` & `ACESD_Final_Cert0001_A4.pdf`: **1 page**, `209.889 × 297.011 mm`, margins **`L=2.000 mm, R=1.892 mm, T=2.002 mm, B=2.014 mm`**, embedded font **`CormorantGaramond-BoldItalic`** | **PASS** |
| **Independent QR Decode** | `jsQR` decoded directly from `final_cert_0001_cormorant.png`: `http://localhost/MY-PROJECTS/PHP-Projects/acesd-project/verify-certificate.php?enrollment_no=ACE%2F2026%2FQAPY-F634D7%2F01` | **PASS** |
| **Apache Local Font Serving** | `CormorantGaramond-BoldItalic.ttf` (`HTTP 200`, `735,320` B) & `CormorantGaramond-OFL.txt` (`HTTP 200`, `4,387` B) | **PASS** |
| **Admin vs Institute Print Parity** | Byte-identical SVG markup generated for `ACESD-CERT-2026-0001` | **PASS** |
| **App Error Logs (`2026-12-19`)** | `0` new error entries in `storage/logs/app.log` | **PASS** |
| **Environment Safety** | `.env` untouched; live production server not modified | **PASS** |
| **Print Settings Reminder** | Select **Paper: A4 (not Letter)**, **Portrait**, **Margins: None**, **Scale: 100%**, **Headers/Footers: Off**, **Background Graphics: On** | **INFO** |
