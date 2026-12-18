# ACESD Certification Management System — Final Test & Verification Report

**Report Date:** 2026-12-18  
**Schema Version:** `15` (`LATEST_SCHEMA_VERSION = 15`)  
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
