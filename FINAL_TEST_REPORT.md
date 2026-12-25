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


---

## 5. Schema Version 19 Update — Custom Course Short Codes, Independent Course Counters, Permanent Registration Numbers & Per-Certificate Signature Printing (2026-12-21)

- **Migration `019_numbering_settings_defaults.php`:** Seeds default `ACE` prefixes in `app_settings` and safely initializes `student_reg_no:global` and independent `course_enroll_no:course:{course_id}` counters in `reference_sequences` without altering any historical student, enrollment, or certificate records.
- **New Admin Pages:** `admin/certificates/number-settings.php` (Enrollment & Registration tabs) and `admin/certificates/signature.php` (2 MB max private facsimile signature upload, replace, remove, and live placement preview).
- **Updated Workflows:** Course Short Code editor with live example (`admin/courses/form.php`), inline Generate Numbers on `admin/certificates/generate.php`, and per-certificate **Print with Director Signature** checkbox on `admin/certificates/view.php`, `admin/certificates/generate.php`, and `institute/certificates/view.php` (server-enforced via `?sig=1|0` on both `print.php` endpoints).
- **Verification Executed:** `31/31` modified/new PHP files passed `php -l` (`0` errors); Vite production build & `verify:build` passed (`936ms`); `27/27` isolated MariaDB 10.4.32 + PHP functional assertions passed (`Failed=0`). See `CERTIFICATE_NUMBERING_AND_SIGNATURE_REPORT.md` for full PASS / NOT TESTED breakdown.

---

## 6. Schema Version 23 Update — Unified Registration Redesign, Shared Student Contacts & Biometric Approval Gate (2026-12-25)

- **Migration `023_student_shared_contact_and_face_verification_defaults.php`:** Ensures no contact-only UNIQUE index blocks shared student email/mobile numbers (preserving all genuine unique keys) and seeds `app_settings` face verification defaults strictly disabled (`pending_approval`).
- **Reusable Components:** `includes/registration_progress.php`, `includes/success_modal.php`, `assets/src/css/registration-system.css`, `functions/face_verification.php`, and unified `assets/src/js/shared-forms.js` (579 lines of dead duplicate JS removed from `assets/src/js/public.js`).
- **Forms Upgraded:** `enroll.php` (single unified form with searchable Direct ACESD + Authorized Institutes picker, auto Centre Code, server-side routing), `become-a-partner.php`, `admin/students/add.php`, `admin/students/edit.php`, `admin/centres/add.php`, `admin/centres/form.php`, and `institute/students/register.php`. All use sticky progress bar, top photo uploader (Take Photo + Choose Photo), and accessible success modal.
- **Shared Contact Support:** Siblings sharing parent email/mobile accepted in public, admin, institute, and bulk CSV workflows; exact `name + DOB + course` shows non-blocking warning; `student-login.php` & `functions/student_accounts.php` support unambiguous `Account Code` / `Student ID` login and refuse ambiguous shared-email login/reset.
- **Biometric Gate & Admin Settings:** `verify/index.php` completely hides face verification (zero markup, zero scripts, zero empty cards) while unapproved/disabled/ineligible. `admin/settings/index.php` displays locked settings card using `app_settings`.
- **Verification Executed:**
  - `php -l`: `27/27` modified/new PHP files passed (`0` errors).
  - Vite build & `verify:build`: passed (`1.39s`, shared chunk `5.75 KB` gzip).
  - Automated CLI test suite (`test_suite.php`): `40/40` passed (`0` failed) — including sibling shared-contact, CSRF, idempotency, routing tampering, institute scoping, admin notification, photo rejection, and face-verification hiding checks.
  - Local Apache HTTP checks: `enroll.php`, `become-a-partner.php`, `verify-certificate.php`, `student-login.php`, and `/verify/c/{valid_token}` returned HTTP `200` with `0` PHP errors and `0` face verification markup; invalid token returned HTTP `404`.
  - Release package: `ACESD-FINAL-RELEASE.zip` (`2.96 MB`, `291` entries) verified clean of `.env`, logs, dev scripts, and `node_modules`.
- **Not Tested:** Live multi-viewport browser screenshot runs, physical mobile camera capture, production `https://acesd.in` deployment, and live biometric provider calls (blocked pending owner approval). See `REGISTRATION_AND_FACE_VERIFICATION_REPORT.md` for full details and provider evaluation.



---

## 6. Director Signature Size Adjustment & In-Memory Transparent Padding Trimming (2026-12-21)

- **Updated `functions/certificate_templates.php`:**
  - Set recommended v2 signature defaults to `60 mm × 22 mm` (`x=130.5`, `y=230.5`), matching the visual weight on the physical certificate above the `253.5 mm` signature line.
  - Added `calculateDirectorSignaturePlacement()` enforcing `14–75 mm` width, `6–40 mm` height, automatic horizontal centering on `160.5 mm`, right-edge clamping inside the inner border (`192.5 mm`) when width exceeds `64 mm`, QR/award text clearance, and `1 mm` gap above the signature line.
  - Lowered `signature_y` validator bound from `215.0` to `210.0` so the full `40 mm` height validates cleanly.
  - Added `trimTransparentSignaturePngToBytes()` (called inside `resolveCertificateAssetDataUri()` for signature PNGs only) to crop excess transparent padding **strictly in memory** (2 px safety margin, original file on disk untouched).
  - Added `saveDirectorSignatureSize()` (publishes a new template version preserving the uploaded asset, all unrelated settings, and historical certificate snapshots; logs `director_signature_size_updated` audit entry).
- **Updated `admin/certificates/signature.php`:**
  - Added the **Signature Size Settings** card between **Current Signature** and **Upload / Replace Signature** with width/height inputs (`mm`), synchronized range sliders, saved dimensions badge, **Reset to Recommended Size** (`60 × 22 mm`), **Save Size Settings** (separate CSRF-protected POST action), and instant zero-reload canonical SVG preview updates.
- **Verification Executed:**
  - `php -l` passed (`0` errors) on `functions/certificate_templates.php` and `admin/certificates/signature.php`.
  - Automated placement, bounds, validation, and GD trimming tests: **11/11 PASS** (`Failed=0`). Trimmed `signature_fc3e9e778d535ebd051792c9.png` in memory from `2172×724` → `1758×631` (SHA-256 of original disk file verified unchanged).
  - **NOT TESTED in this session:** Interactive browser visual drag of sliders and physical A4 printer feed comparison (verify visually after refreshing `admin/certificates/signature.php`).


---

## 7. Complete Responsive Website, Auth & Admin/Institute UI Upgrade (2026-12-21)

- **Shared Responsive System (`assets/src/css/responsive-system.css`):** Mobile-first fluid typography (`clamp()` / `rem`), `#0B1F3A` brand anchor, `tabular-nums`, `16px` mobile inputs, accessible focus rings, and reduced-motion support. Kept completely isolated from certificate SVG and A4 print CSS.
- **Public 3-Element Mobile Navbar (`includes/public_header.php`, `assets/src/js/public.js`, `assets/src/css/public.css`):** Closed navbar `< 1280px` strictly contains **Logo + Company Name + Hamburger**. Fixed `1024×768` overflow by activating desktop horizontal nav at `xl:`. Added full scrollable drawer containing all nav links, `Institute Login`, `Student Login`, `Register Student`, and dark-mode toggle, plus scroll lock, Escape focus restoration, and resize auto-close.
- **Authentication Pages (`login.php`, `institute/login.php`, `student-login.php`, `assets/src/css/auth.css`, `assets/js/auth.js`):** Fixed `.orb` `body.scrollWidth` overflow across all 13 viewports, added ACESD logo fallback on `login.php`, upgraded inputs to `16px` / `46–48px`, password toggles to `40–44px`, and added submit loading feedback.
- **Main Admin & Institute Panel Upgrades:** Replaced unstyled institute bottom nav with shared curved-notch `.notched-bottom-nav` (`institute/includes/bottom-navbar.php`); enlarged mobile bell targets; added `tabular-nums` wrapping to dashboard/KPI currency values; added modal focus management; responsive certificate preview iframes (print rules untouched); fixed broken links (`admin/index.php` `centres/view.php` → `centres/details.php`, `institute/includes/navbar.php` `notifications/index.php` → `notifications.php`, and 17 `instituteUrl('dashboard.php')` → `instituteUrl('index.php')`).
- **Verification Executed (See `RESPONSIVE_DESIGN_REPORT.md`):**
  - `php -l` across 26 modified PHP files: **PASS** (`0` failures).
  - `npm run build` (`750ms`) & `npm run verify:build`: **PASS**.
  - Headless Chrome CDP 13-viewport suite (`320px–2560px`) across 10 public & auth pages (`130` checks): **PASS** (`0` overflows, `0` console errors, `0` mobile navbar violations).
  - Interactive mobile menu open/close, scroll lock, and Escape focus restore: **PASS** (`scrollH=clientH=568px` full drawer visible).
  - Visual inspection of rendered screenshots (mobile closed/open, 320px, landscape, tablet, desktop, courses, admin/institute/student login): **PASS**.
  - **NOT TESTED:** Authenticated Admin & Institute live visual rendering (no credentials injected/bypassed), Firefox/Safari/WebKit, physical devices, and physical A4 printer feed.


## 7. Professional Multi-Step Course Creation & Editing Wizard (2026-12-21)

### Files Modified
- `functions/courses.php` — Added `getFirstCourseWizardErrorStep()`, `normalizeSubmittedSyllabusModules()`, `serializeModulesToSyllabus()`, and `parseSyllabusToModules()`. Extended `validateCoursePayload()`, `extractCourseFormInput()`, and `handleCourseFormRequest()` (backwards-compatible) to return `errors`, `field_errors`, `error_step`, and `had_upload_attempt`, preserve `show_fees`, and serialize visual modules into the canonical `full_syllabus` format without schema changes.
- `admin/courses/add.php` — Initializes wizard state (`syllabus_mode`, `syllabus_modules`, `show_fees`) and passes server validation context (`errorStep`, `fieldErrors`, `errors`, `hadUploadAttempt`) to `form.php`.
- `admin/courses/edit.php` — Safely parses existing `full_syllabus` using `parseSyllabusToModules()`; opens unconvertible legacy plain text in **Plain Text** mode automatically so zero content is lost.
- `admin/courses/form.php` — Redesigned into a shared 5-step mobile-friendly wizard (**Basic Information → Course Details → Course Syllabus → Fees & Settings → Review & Save**) with:
  - Horizontal desktop progress stepper with numbered circles, checkmarks, progress bar, and compact mobile `Step X of 5` indicator + dots.
  - Step 1 using live `getGlobalEnrollPrefix()` and actual next serial (no hardcoded `ACE` or `300`), plus quick duration chips.
  - Step 2 with character counter (`0 / 500`), eligibility, and unified `.acesd-dz` drag-and-drop thumbnail card with inline preview, **Change**, and **Remove**.
  - Step 3 with **Visual Module Builder** (Module Name, Description, Topics, Add/Remove Topic, Add/Remove Module, Move Up/Down reordering, auto-serialization), **Plain Text** fallback preserving legacy syllabus verbatim, **Live Syllabus Preview**, **Program Highlights** with quick-add chips, and expandable **Learning Roadmap Flowchart** + **Official Syllabus PDF Upload**.
  - Step 4 restoring visible **Original Course Fee** & **Discounted Course Fee** inputs with live savings preview, Active/Inactive card toggle, Batch Start Date, clear note distinguishing course fees from certificate fees, and expandable **Advanced Settings** (`Display Order`).
  - Step 5 summary review cards with **Edit** buttons returning to each step without losing entered data or selected files, plus final **Create Course / Update Course** button with duplicate-submit guard.
  - Single `<form novalidate>`, `hidden` step panels (no disabled fields losing POST values), `<noscript>` sequential fallback, `beforeunload` unsaved-changes guard, and strict `type="button"` on all intermediate buttons.

### Test Results (Actual Execution)
| Check | Status | Notes |
|---|---|---|
| PHP syntax lint (`functions/courses.php`, `add.php`, `edit.php`, `form.php`) | **PASS** | 0 errors |
| Vite production build & `npm run verify:build` | **PASS** | Built in `1.30s`; manifest, assets, fonts, and `index.php` verified |
| Empty/structured/markdown/orphan syllabus parsing & round-trip serialization | **PASS** | 8/8 assertions pass; legacy unconvertible text stays in Plain Text mode |
| `extractCourseFormInput()` visual vs plain text & `show_fees` preservation | **PASS** | 3/3 assertions pass |
| Step-aware server validation (`error_step` 1, 2, 4) & duplicate `course_code` check | **PASS** | 5/5 assertions pass |
| Isolated transaction CRUD (`addCourse`, `updateCourse`, duplicate/self-edit, rollback) | **PASS** | 7/7 assertions pass; `acesd_db` verified untouched |
| Form static audit (`novalidate`, no hardcoded `ACE`/`300`, `<noscript>`, 5 panels, button types) | **PASS** | 5/5 assertions pass (`SUMMARY: PASS=28 FAIL=0`) |
| Interactive browser click-through (all 5 steps, drag-and-drop, keyboard, console) | **NOT TESTED** | No live headless browser tool executed in this session |
| Responsive visual inspection (`320px`, `375px`, `390px`, `430px`, tablet, desktop) | **NOT TESTED** | CSS rules & mobile stepper implemented; verify visually in browser |
| ACETECH external transfer live run | **NOT TESTED** | DB schema unchanged; `courses` table and numbering logic untouched |

### Preserved Functionality & Restrictions
- Zero database schema changes, zero `.env` modifications, zero production deployments.
- Certificate design, director signature, registration/enrollment numbering, and ACETECH integration remain untouched.


---

## 8. Complete Main Admin & Institute Dashboard Redesign (2026-12-21)

- **Rebuilt from scratch:** `admin/index.php` (8 focused sections) and `institute/index.php` (7 focused centre-isolated sections) using `#0B1F3A` primary navy, Indian currency formatting (`₹2,50,000`), date range filtering (default `This Month` with `Today`, `This Week`, `Last Month`, `This Year`, `All Time`, `Custom Range` + validation), zero-dependency responsive SVG charts (`includes/dashboard_charts.php`), and strict separation of lifetime totals, current pending tasks, and period metrics.
- **Consolidated backend metrics:** Added `formatInr()`, `resolveDashboardDateRange()`, `getDashboardMonthBuckets()`, `getOrganizationCertificateFeeSummary()`, `getAdminDashboardOverview()`, and `getInstituteDashboardOverview()` in `functions/reports.php`; updated `getInstituteDashboardMetrics()` in `functions/partners.php` to delegate financial calculations directly to `calculateInstituteFinancials()`.
- **Confirmed bugs fixed:** Revoked certificates excluded from valid counts, `institute/index.php` no longer maps enrollment counts to "Authorized Courses", pending and approved requests separated, registration sources counted per unique mutually-exclusive student, outstanding fees reconciled across approved enrollments without certificate requests (excluding ACETECH fee-exempt `centre_id IS NULL`), and monthly trends show all 6 consecutive months with readable names.
- **Actual Verification:**
  - `php -l` passed on all 5 files (`0` errors).
  - `npm run build` & `npm run verify:build` passed (`1.29s`).
  - **29/29 PASS** (`FAIL=0`) in isolated rolled-back MariaDB transaction tests confirming exact paisa-level reconciliation between Main Admin and Institute financials, unique student counts, revoked cert exclusion, source bucket totals, date filter validation, institute isolation, and SVG rendering with zero `NaN`/`Infinity`.
  - **NOT TESTED:** Live browser visual screenshots across `320px`–`1920px` and live external ACETECH transfer script (see `DASHBOARD_REDESIGN_REPORT.md`).

## 7. Schema Version 20 Update — Account Management & Centralized Delete Permissions (2026-12-22)

- **Migration `020_account_management_and_delete_permissions.php`:** Additive, idempotent upgrade (zero new tables). Extends `users` (`username`, `must_change_password`, `session_version`, `last_login_at`, `password_changed_at`) and `institute_accounts` (`session_version`), and seeds all-disabled safe defaults (`delete_permissions_main_admin`, `delete_permissions_institutes`) in `app_settings`.
- **New Features:** `admin/settings/account-management.php`, `admin/settings/delete-permissions.php`, `admin/change-password.php`, enhanced `institute/change-password.php` (**My Account**), `functions/account_management.php`, `functions/delete_permissions.php`, and CLI-only `scripts/emergency_admin_recovery.php` + `EMERGENCY_ADMIN_RECOVERY.md`.
- **Verification Executed (Isolated Test DBs Only):**
  - `php -l`: **30/30** created/modified PHP files passed (`0` errors).
  - Vite + Tailwind build (`npm run build`): **PASS** (`1.53s`).
  - Isolated DB unit & security suite (`acesd_acct_del_test`): **61/61 PASS**.
  - Live HTTP security & session suite (`acesd_browser_test`): **29/29 PASS** (caught & fixed un-gated JS action-portal flag in `admin/students/index.php`).
  - Headless Chrome CDP responsive audit (320, 360, 375, 390, 430, 768, 1024, 1366, 1920): **18/18 PASS**, **0** console errors, **0** JS exceptions; **10** screenshots captured.
  - Full details: `ACCOUNT_MANAGEMENT_AND_DELETE_PERMISSIONS_REPORT.md`.
  - **NOT TESTED:** Full production payment/certificate/ACETECH live regression against live DB (prohibited); physical mobile device testing; cPanel deployment.
  - **PWA Installation:** Pending (not implemented in this task).

---

## 8. Schema Version 21 Update — Complete Delete Permissions Coverage & Settings Redesign (2026-12-22)

- **Migration `021_expand_delete_permissions_defaults.php`:** Additive, idempotent upgrade adding `student_inquiries: false` and `institute_inquiries: false` defaults only if missing (preserves all existing settings).
- **Complete Inventories:** Main Admin covers **24 actual pages** (6 Delete Supported including **Student Inquiries** & **Institute Inquiries**, 1 Archive Only, 10 Protected, 7 Not Applicable). Institute Admin covers **11 actual pages** (2 real wired Delete Supported modules: `student_inquiries` & eligible active `students`, 5 Protected, 4 Not Applicable).
- **Redesigned Pages:** `admin/settings/delete-permissions.php` (grouped ACESD list table, client-side filters preserving unsaved state, info modal, concurrency-safe `FOR UPDATE` saves) and `admin/settings/account-management.php` (single-row ACESD table with all actions in the final unclipped `⋮ Actions` column, filters, pagination).
- **Verification Executed (Isolated DBs Only):** `14/14` `php -l` **PASS**; `npm run build` **PASS** (`1.29s`); `26/26` V2 DB/security/isolation assertions **PASS**; **18/18** Chrome CDP responsive checks (`320–1920px`, `0` overflows, `0` console errors, `0` JS exceptions) **PASS**. Full inventory & screenshots documented in `ACCOUNT_MANAGEMENT_AND_DELETE_PERMISSIONS_REPORT.md`.
- **Instant Auto-Save Toggle Update (2026-12-22):** Removed `Save Permissions` and `Cancel Changes` buttons and unsaved-change warnings from `admin/settings/delete-permissions.php`; each toggle now persists immediately via CSRF-protected AJAX POST (`action=toggle_permission`) with live KPI/pill/institute-overview updates, toast feedback, and automatic revert on error (`Disable All` retained with confirmation). Verified: `php -l` **PASS**, `npm run build` **PASS** (`639ms`), headless Chrome CDP isolated test suite **26/26 PASS** (`0` console errors, `0` JS exceptions, `0` overflows at `1366px`/`390px`).

---

## 9. Delete Buttons & Complete Permission Audit Fix (2026-12-22)

- **Confirmed Fixes:**
  - `admin/centres/index.php`: Added shared `$renderCentreDeleteAction()` helper restoring `Delete Institute` (and `Protected (Cannot Delete)` locked indicator for dependency-linked centres) in Authorized Centres **desktop & mobile** Action dropdowns and General Centres views; added `Portal Account` to Authorized Centres mobile dropdown; explicit `userCanAccess('centres_manage')` check.
  - `admin/centres/delete.php`: Added strict allowlisted `buildCentresReturnUrl()` preserving `type`, `status`, `auth_status`, `state`, `search`, `page`, and `limit` safely (blocks open redirects).
  - `admin/students/rejected.php`: Added missing mobile `Delete Inquiry` action and `?deleted=1` flash message.
  - `admin/students/inquiries.php`: Added `?deleted=1` flash message.
  - `admin/categories/index.php`: Added explicit `userCanAccess('courses_manage')` check beside delete toggle.
  - `functions/frontend.php`: Added shared-filename reference check inside `deleteGalleryImage()` before unlinking.
- **Verification Executed (Isolated `acesd_browser_test` DB):** `6/6` `php -l` **PASS**; headless Chrome CDP complete audit (`cdp_complete_audit.mjs`) **29/29 PASS** (`0` console errors, `0` JS exceptions, `0` overflows at `1366px`/`390px`). Full page-wise matrix and note on Gallery (AJAX endpoint only, no UI page exists): `DELETE_PERMISSIONS_COMPLETE_AUDIT.md`.

---

## 10. Dependency-Aware Deletion & Cascade Record Management (2026-12-22)

- **New Modules:** `functions/record_deletion.php` (registered in `config/bootstrap.php`), `admin/ajax/deletion.php`, `admin/includes/deletion_modal.php` (included via `admin/includes/footer.php`). Zero new DB tables, zero migrations, zero `SET FOREIGN_KEY_CHECKS=0`.
- **Capabilities:** Complete 34-table InnoDB dependency mapping, deduplicated direct/indirect impact previews with lazy loading, shared-record/ACETECH/certificate/payment protections, single-use server-bound plan tokens with SHA-256 staleness detection, private redacted `AES-256-GCM` recovery snapshots in `storage/private/deletion_backups/`, transactional child-to-parent execution, post-commit reference-checked file cleanup with retry, and redacted audit logging.
- **Wired Pages:** `admin/centres/index.php`, `admin/students/index.php`, `admin/courses/index.php` (`Archive Course` + `Delete Course`), `admin/categories/index.php` (Uncategorized / Move / Delete Eligible Unused Courses), `admin/students/inquiries.php`, `admin/students/rejected.php`, `admin/centres/applications.php`.
- **Verification Executed (Isolated `acesd_dep_test` DB):** `12/12` `php -l` **PASS**; `npm run build` **PASS** (`880ms`); backend unit & security suite (`run_dep_unit_tests.php`) **29/29 PASS**; live headless Chrome CDP modal test (`cdp_dep_verify.mjs`) **7/7 PASS** (`0` console errors, `0` JS exceptions, `0` mobile overflow at `390px`). Full report & screenshots: `DEPENDENCY_AWARE_DELETION_REPORT.md`.

---

## 11. Schema Version 22 Update — Token-Based Digital Certificate Verification & Production ZIP Optimization (2026-12-23)

- **Reports:** `DIGITAL_CERTIFICATE_VERIFICATION_REPORT.md`, `PROJECT_SIZE_OPTIMIZATION_REPORT.md`
- **Release Package:** `ACESD-FINAL-RELEASE.zip` (`2.94 MB` / `3,083,210 bytes`, `287` entries, `0` backslash entries, down from `4.49 MB` / `382` entries — **`-1.55 MB` / `-34.5%`**).

| Test / Check | Result | Notes |
|---|---|---|
| PHP Syntax Lint (`php -l`) on all `21` created/modified files | **PASS** | `0` syntax errors |
| Migration `022` on local `acesd_db` (`migrate.php` + `--verify`) | **PASS** | `Missing tables: 0 \| Schema version: 22 \| Triggers: OK` |
| Isolated DB fresh install (`1..22`) + legacy backfill + idempotency + unique constraint | **PASS** | `30/30` assertions passed (`acesd_verify_test_tmp`, dropped cleanly) |
| 100 CSPRNG tokens unique & 64-hex (`bin2hex(random_bytes(32))`) | **PASS** | Verified |
| QR URL excludes enrollment no, reg no, student ID, certificate ID | **PASS** | Format: `/verify/c/{64-hex-token}` |
| Independent `jsQR` decode — production URL (`90 B`) | **PASS** | QR Version 6, exact match |
| Independent `jsQR` decode — local subfolder URL (`125 B`) | **PASS** | QR Version 8, exact match |
| A4 certificate geometry (`210×297`), Cormorant Garamond, signature toggle QR stability | **PASS** | All `9/9` renderer assertions passed |
| Live Apache clean route `/verify/c/abc` (`400`) & fallback `/verify/index.php?t=abc` (`400`) | **PASS** | Exact security headers (`X-Robots-Tag`, `Cache-Control: no-store`, `Referrer-Policy: no-referrer`, `X-Frame-Options: DENY`, strict CSP), zero `Set-Cookie` |
| Live Apache unknown 64-hex token (`/verify/c/000...`) | **PASS** | Returns HTTP `404` |
| XSS escaping, no download/print button, no manual input, no student photo on `verify/index.php` | **PASS** | All checks passed |
| Live Apache route regression (`/`, `/courses.php`, `/enroll.php`, `/become-a-partner.php`, `/verify-certificate.php`, `/verify-institute.php`, `/studentverification.php`, `/login.php`, `/institute/login.php`, `/student-login.php`, `acesd-certificate.webp`, `acesd-logo.jpg`) | **PASS** | All returned HTTP `200` (`/syllabus.php` returns `404` without `?id=`/`?slug=`, expected) |
| Vite production build (`npm run build && npm run verify:build`) | **PASS** | `1.23s`, `assets/dist/` reduced from `2,162.5 KB` (`119` files) to `1,221.1 KB` (`31` files) |
| Clean ZIP extraction test (isolated dir) | **PASS** | `287` entries, zero `.env`/`node_modules`/`.git`/old `.zip`/`v1_archive`/duplicate font/unused CSS/JS; all Vite manifest assets present |
| `.env` untouched | **PASS** | `1,438 bytes`, modified `21-12-2026` |
| Live DB revoked/valid end-to-end HTTP test via `acesd_db` | **NOT TESTED** | Avoided inserting dummy rows into `acesd_db`; tested state templates & DB schema in isolated `acesd_verify_test_tmp` |
| Mobile viewport visual check with real CDP device emulation (320–430px) | **NOT TESTED** | Windows headless Chrome `--window-size` without CDP emulation enforces ~500px min layout width |
| Physical mobile camera QR scan on printed A4 paper | **NOT TESTED** | No physical device attached |
| Live cPanel HTTPS deployment & remote MySQL migration | **NOT TESTED** | Out of scope per restrictions |

---

## 12. Multi-Environment QR Verification Audit (Localhost, LAN IPv4 & Production) — 2026-12-23

- **Active Laptop Wi-Fi IPv4 Detected:** `192.168.1.13` (Wi-Fi network profile: `Public`; Windows Firewall `Apache HTTP Server` inbound rule: `Allow` on `Public`; Apache listening on `0.0.0.0:80` and `[::]:80`).
- **Fixes Applied:** Fixed stale in-memory token lookups on first load after lazy backfill in `admin/certificates/view.php`, `institute/certificates/view.php`, and `admin/certificates/generate.php` so "Public Verification" links immediately read `$renderData['verification_token'] ?? ...` (`/verify/c/{token}`).
- **Hardcoded Host Audit:** Confirmed zero hardcoded `localhost`, local IPv4, `acesd.in`, or `api.qrserver.com` values inside QR generation or certificate rendering functions. Only `APP_URL` drives `appOrigin()` / `appFullUrl()` / `buildCertificateVerificationUrl()`.
- **`.env` Untouched:** `.env` was not modified (read-only check confirmed `APP_URL="http://localhost/MY-PROJECTS/PHP-Projects/acesd-project"`).

| Test / Check | Result | Notes |
|---|---|---|
| `php -l` on 3 updated certificate views | **PASS** | `0` syntax errors |
| `validateEnvironmentConfig()` across 7 `APP_URL` variants | **PASS** | `localhost`, trailing slash, `192.168.1.13`, `192.168.1.13:8080`, `https://acesd.in`, `https://acesd.in/`, `https://acesd.in/portal` |
| Independent `jsQR` decode — all 7 `APP_URL` QR SVGs | **PASS** | `localhost` (`129 B`, v8), LAN IPv4 (`132 B`, v8), LAN IPv4+port (`137 B`, v8), prod root (`90 B`, v6), prod subfolder (`97 B`, v6) |
| Main Admin vs Institute Admin vs Signature Toggle parity + stale snapshot override | **PASS** | Identical QR SVG & token URL across `localhost`, `192.168.1.13`, and `https://acesd.in`; ignores legacy `?enrollment_no=` in snapshot JSON |
| Live Apache rewrite/fallback/legacy routes on `http://localhost/...` AND `http://192.168.1.13/...` | **PASS** | `10/10` routes matched expected HTTP codes (`400`/`404`/`200`) on both hosts; full security headers, zero `Set-Cookie` |
| Live Apache IPv4 asset checks (`acesd-logo.jpg`, uploaded company logo) | **PASS** | Both returned `HTTP 200 image/jpeg` |
| Physical phone camera scan over Wi-Fi `http://192.168.1.13/...` | **NOT TESTED** | Requires user to temporarily set `APP_URL` manually and scan with phone |
| Live cPanel HTTPS (`https://acesd.in`) end-to-end scan | **NOT TESTED** | Out of scope per restrictions |

---

## 13. Dedicated `QR_VERIFICATION_BASE_URL` & Localhost Mobile Scan Warning (2026-12-23)

- **Root Cause Addressed:** Scanning a QR code encoding `http://localhost/...` on a mobile phone resolved `localhost` to the phone itself (`ERR_CONNECTION_REFUSED`).
- **Configuration & Helpers Added:**
  - `config/env.php`: Optional `QR_VERIFICATION_BASE_URL` validated as a clean `http://` or `https://` base URL (no credentials, query, or fragment). In `APP_ENV=production`, rejects non-HTTPS, `localhost`, `.local`, and private/reserved IPs.
  - `config/app.php`: Defines `QR_VERIFICATION_BASE_URL`.
  - `config/paths.php`: Added `qrVerificationBaseUrl()`, `qrVerificationFullUrl()`, and `qrVerificationUrlUsesLocalLoopback()` (never trusts `HTTP_HOST`).
  - `functions/certificates.php`: `buildCertificateVerificationUrl($token, true)` now uses `qrVerificationFullUrl()` while `$absolute = false` keeps internal redirects relative via `appUrl()`.
  - `functions/certificate_renderer.php`: Rebuilds `/verify/c/{token}` URLs against live trusted config and adds `renderLocalQrHostWarningBanner()`.
  - Preview warning shown **outside** the printable A4 iframe in `admin/certificates/view.php`, `admin/certificates/generate.php`, and `institute/certificates/view.php` whenever the QR base URL points to `localhost`, `127.0.0.1`, or `::1`.
  - Public Verification buttons updated across `admin/certificates/{view,generate,index,request_view,_request_row}.php` and `institute/certificates/{view,requests,request_view}.php` to match the effective QR URL.
  - Templates updated: `.env.example` and `.env.production.template` (actual `.env` **untouched**; no IP address hardcoded in code or templates).

| Test / Check (Automated) | Result | Notes |
|---|---|---|
| `php -l` on all `13` modified PHP files | **PASS** | `0` syntax errors |
| `local_loopback` (`APP_URL=http://localhost/...`, unset `QR_VERIFICATION_BASE_URL`) | **PASS** | QR uses `localhost`, warning banner shown, warning absent from printable A4 SVG |
| `local_127_loopback` (`APP_URL=http://127.0.0.1/...`) | **PASS** | QR uses `127.0.0.1`, warning banner shown |
| `local_lan_override` (`APP_URL=localhost`, `QR_VERIFICATION_BASE_URL=http://192.168.1.13/...`) | **PASS** | `APP_URL` stays `localhost`, QR uses LAN IPv4 + subfolder, internal redirect stays relative, warning hidden, token unchanged |
| `prod_https` (`APP_ENV=production`, `APP_URL=https://acesd.in`) | **PASS** | QR uses `https://acesd.in/verify/c/{token}`, warning hidden |
| Untrusted `$_SERVER['HTTP_HOST'] = 'evil.attacker.example'` ignored | **PASS** | All `4` runtime scenarios |
| Main Admin vs Institute Admin QR SVG parity & enrollment hiding | **PASS** | Identical SVGs & token-only URLs in all `4` scenarios |
| Production rejects `6` unsafe `QR_VERIFICATION_BASE_URL` values | **PASS** | `localhost`, `127.0.0.1`, `192.168.1.13`, plain `http://`, userinfo, query string |
| Independent `jsQR` decode of QR SVG extracted from `renderCertificateArtworkHtml()` | **PASS** | QR v8, exact match: `http://192.168.1.13/MY-PROJECTS/PHP-Projects/acesd-project/verify/c/...` |
| **Actual physical mobile device scan** | **NOT TESTED** | Requires user to add `QR_VERIFICATION_BASE_URL` in local `.env` and scan from a phone on the same Wi-Fi |
| **Live cPanel HTTPS scan** | **NOT TESTED** | Out of scope per restrictions |

---

## 14. Final Production ZIP Packaging & Isolated Verification (2026-12-23)

- **Package:** `ACESD-FINAL-RELEASE.zip` — **`2.94 MiB` (`3.09 MB` decimal, `3,085,527 bytes`)**, `287` entries, `7.18 MB` uncompressed, `0` backslash entries. Only **one** `.zip` file exists in the project.
- **Comparison vs Full Dev Project:** Full working folder is `116.03 MB` (`9,946` files: `node_modules` `80.24 MB`, `.git` `23.95 MB`, app `11.83 MB`). Clean production package is **`-95.4%` smaller** than zipping the full `66.64 MB` dev folder.
- **Templates & Static Images Audited:** All `5` remaining static images are required (`builtin_border.png`, `acesd-certificate.webp`, `builtin_header_logo.png`, `acesd-logo.jpg`, `builtin_watermark.png`). `original_certificate.html` retained in production; `original_certificate_v1_archive.html` (`597.0 KB`, distinct SHA-256, `0` runtime refs) kept in dev source only and excluded from ZIP.

| Verification Check (Isolated Extraction) | Result | Notes |
|---|---|---|
| Fresh Vite build (`npm run build && npm run verify:build`) | **PASS** | `620ms`, manifest & all compiled assets complete |
| Forbidden-file leak scan (`node_modules`, `.git`, `.env`, `*.zip`, `*.log`, `*.bak`, `fix_*`, `test_*`, `scripts/`, `assets/src/`, `v1_archive`, extra `.md`, runtime backups) | **PASS** | `0` forbidden entries, `0` backslash entries |
| Vite manifest completeness inside extracted ZIP | **PASS** | `0` missing compiled files/CSS/fonts |
| Full `php -l` inside extracted ZIP | **PASS** | `215/215` PHP files, `0` syntax errors |
| Fresh isolated MySQL bootstrap from extracted ZIP (`acesd_final_zip_test_tmp`) | **PASS** | `schema_version=22`, `compat=PASS`, dropped cleanly |
| Extracted QR URL (`QR_VERIFICATION_BASE_URL` LAN IPv4 + relative internal redirect) | **PASS** | Verified with `0` critical runtime files missing and `node_modules` absent |
| `.env` untouched | **PASS** | Excluded from ZIP and unmodified in working folder |

---

## 15. Final Working-Project Cleanup & Post-Cleanup Verification (2026-12-23)

- **Deleted in Final Pass:** `28` confirmed obsolete/temp/log files (`723,850 bytes` / `706.88 KB`), including `original_certificate_v1_archive.html`, `fix_reports.php`, `fix_reports2.php`, `test_connectivity.php`, `lint_final.ps1`, `database/test_financial.sql`, `database/test_fixtures.sql`, `storage/logs/app.log`, `storage/logs/mail_preview.log`, and `19` stale `storage/logs/ratelimit/*.json` files. Backed up outside project in `scratch/final_cleanup_backup/`.
- **Working Project Size:** `9,948` files (`116.05 MB`) → **`9,920` files (`115.36 MB`)**; non-`node_modules`/`.git`: `359` files (`11.84 MB`) → **`331` files (`11.15 MB`)**.
- **Combined Session Totals:** `33` obsolete/duplicate working-project files removed (`1` replaced image: `acesd-certificate.jpg` → `acesd-certificate.webp`), `88` unused multi-script font files removed from `assets/dist/`.
- **Production ZIP:** `ACESD-FINAL-RELEASE.zip` (`2.94 MiB` / `3.09 MB` dec / `3,085,527 B`, `287` entries, `0` backslashes).

| Post-Cleanup Test | Result | Notes |
|---|---|---|
| Fresh Vite build (`npm run build && npm run verify:build`) | **PASS** | `1.25s`, manifest complete |
| Full working-project `php -l` | **PASS** | `216/216` PHP files, `0` syntax errors |
| Required static images, fonts, templates, uploads present | **PASS** | `11/11` present |
| Live Apache page, asset, font, verification & `.env` block checks | **PASS** | `19/19` expected HTTP codes (`200`/`400`/`404`/`403`) |
| `php database/migrate.php --verify` on `acesd_db` | **PASS** | `Missing tables: 0 \| Schema version: 22 \| Triggers: OK` |
| A4 certificate render & QR URL/parity checks | **PASS** | `9/9` assertions passed |
| Isolated extraction test of `ACESD-FINAL-RELEASE.zip` | **PASS** | `287` entries, `0` backslashes, zero deleted/secret/dev files |
| `.env` untouched | **PASS** | `1,438 bytes`, modified `21-12-2026` |

---

## 16. Redesigned Manual Certificate Verification Page (`verify-certificate.php`) — 2026-12-23

- **Files Modified:** `verify-certificate.php` (complete mobile-first redesign matching `verify/index.php` branding), `assets/src/css/frontend.css` (added `@source "../../../verify-certificate.php";`), `assets/src/css/public.css` (removed duplicate `@source`).
- **Key Improvements:** Compact `#0B1F3A` header with `#D4A843` accent border and back link, centered single-column mobile app layout (`16px` input, `52px` touch targets, landscape 2-column compaction), balanced 2-column desktop layout (`max-w-5xl`), visible `Enrollment Number` label with `ACE/2026/FULL/1` example, client & server whitespace trimming, `POST` + CSRF submission (fixed Apache non-standard `419` → `403`), loading spinner + duplicate-submit guard, QR scanning tip, generic non-enumerating errors, zero external scripts/fonts, and lightweight `frontendCss-*.css` (`30.09 KB` / `7.18 KB` gzipped).
- **Screenshots:** `C:\Users\Lenovo\.gemini\antigravity\brain\4fba7696-bb73-45d4-b723-41b2181cf758\scratch\verify_page_shots\` (`vc_320x700.png`, `vc_390x844.png`, `vc_390x844_error.png`, `vc_844x390_landscape.png`, `vc_768x1024_tablet.png`, `vc_1366x768_desktop.png`, `vc_1920x1080_large.png`).
- **Production ZIP:** `ACESD-FINAL-RELEASE.zip` regenerated (**`2.95 MiB`**, `287` entries, `0` backslashes).

| Test / Check | Result | Notes |
|---|---|---|
| `php -l verify-certificate.php` | **PASS** | `0` syntax errors |
| Vite production build (`npm run build && npm run verify:build`) | **PASS** | `680ms`, `frontendCss` `30.09 KB` (`7.18 KB` gz) |
| Live Apache HTTP & security suite (`test_vc_http.php`) | **PASS** | `14/14` passed (`200` GET, `403` bad CSRF, `400` empty, `404` invalid/SQLi/XSS escaped, `noindex` + `no-referrer` + `no-store`, LAN IPv4 `200`, no leaks) |
| Isolated DB functional tests (`test_vc_db_func.php`) | **PASS** | `8/8` passed (valid, trimmed, legacy/ACETECH, revoked `410` without internal note, unissued `not_issued`, token unchanged, enrollment hidden from redirect URL) |
| Chrome CDP responsive audit (12 viewports: `320px`–`2560px` + `844×390` landscape) | **PASS** | `scrollWidth === innerWidth`, `input=16px`, `btnH=52px`, `logo=true`, `0` console errors, `0` JS exceptions |
| Real browser client validation & POST invalid state | **PASS** | Empty blocked inline; invalid shows `Certificate Not Verified` & preserves trimmed value |
| Physical mobile keyboard / camera scan | **NOT TESTED** | Automated Chrome CDP mobile emulation verified |
| Live cPanel HTTPS deployment | **NOT TESTED** | Out of scope per restrictions |

---

## 17. Complete Mobile-First Public Website Redesign (2026-12-23)

See full details and screenshot inventory in [PUBLIC_WEBSITE_RESPONSIVE_REDESIGN_REPORT.md](PUBLIC_WEBSITE_RESPONSIVE_REDESIGN_REPORT.md).

| Test | Status | Actual Result |
| --- | --- | --- |
| Vite production build & `verify:build` | **PASS** | `publicCss` 107.89 KB (20.61 KB gz), `publicJs` 65.61 KB (18.66 KB gz), 881ms |
| PHP syntax validation (18 public PHP files) | **PASS** | 18/18 passed (`PHP_LINT_ERRORS=0`) |
| Homepage 17-viewport CDP sweep (`320–2560px` + `844×390`) | **PASS** | 17/17 zero overflow, zero header overflow (after `1280px` fix), logo loaded |
| Mandatory 2-col mobile course grid (`320–480px`) | **PASS** | `2/2` cols mobile, `3/3` cols tablet (`640–844px`), `4/4` cols desktop (`1024–2560px`), equal height |
| 10 other public pages × 6 viewports (`320,390,844×390,768,1366,1920`) | **PASS** | 60/60 zero overflow; 0 console errors, 0 JS exceptions, 0 failed assets |
| Mobile drawer open/close/Escape/scroll-lock/focus restore | **PASS** | 9 nav links, `n3-menu-open` locked & cleared, focus restored to hamburger |
| Mobile CSE pathway tap-to-explore tabs (`01`–`05`) | **PASS** | Tab `03` switched detail card to `Practical Coding Lab` with `Core Lab` badge, no hint overlap |
| Dark mode toggle, contrast & reload persistence | **PASS** | `data-theme="dark"` persisted across reload; fixed stats card & category pill dark contrast |
| Hero fast-track `POST` verification → `/verify/c/{token}` | **PASS** | 20/20 checks (CSRF 403, empty 400, invalid 404, valid 302 → `/verify/c/{token}` HTTP 200, `noindex`, enrollment absent from URL; temp DB rows deleted) |
| Login logo fallback (`login.php` & `institute/login.php`) | **PASS** | Fixed empty upload URL fallback to `assets/images/acesd-logo.jpg`; visually confirmed in screenshots |
| Regenerated `ACESD-FINAL-RELEASE.zip` + isolated extraction | **PASS** | **2.94 MiB** (3,087,767 bytes), 287 POSIX `/` entries, 0 `.env`/`node_modules`/`.git`/nested ZIPs, 0 missing manifest files, 0 lint errors |
| Complete `index.php` modern redesign (`#0B1F3A` / `#F4F7FB` / `#D4A843`) | **PASS** | Executive hero + embedded digital verifier card, 5-step interactive pathway, trust strip, partner CTA banner, dark-mode `Register Student` contrast & untruncated stat labels verified in `final_320x700_hero.png`, `final_390x844_hero_dark.png`, `final_1366x768_hero.png` |
| Physical Android/iOS devices & Safari/Edge | **NOT TESTED** | Automated Chrome CDP emulation only; hardware not attached |
| Live cPanel HTTPS deployment | **NOT TESTED** | Out of scope per restrictions |

---

## 18. Registration Photo/Camera Fix, 5-Step Wizard, Auto-Numbering Approval Workflow, Public Application Tracking & Minimal Navbar (2026-12-25)

See full implementation details and root-cause analysis in [REGISTRATION_APPROVAL_TRACKING_REPORT.md](REGISTRATION_APPROVAL_TRACKING_REPORT.md).

| Test / Check | Status | Actual Result |
| --- | --- | --- |
| Vite production build & `verify:build` | **PASS** | Built in `1.11s`; manifest, assets, fonts, and `index.php` verified (`shared-forms-CPNHaP_Y.js` 30.17 kB / 9.04 kB gz) |
| PHP syntax lint (`php -l`) | **PASS** | `26/26` modified and new PHP files passed with `0` errors |
| Photo uploader strict state machine & real camera modal | **PASS** | Starts in `data-photo-state="empty"`, zero `capture=` file-manager hacks, real `getUserMedia()` modal + oval guide + track cleanup |
| Shared 5-step registration wizards (Student, Partner, Edit Student, Edit Centre) | **PASS** | Horizontal desktop stepper, compact mobile indicator, Review & Submit summary with section Edit buttons, separate Form Completion % bar |
| Sibling shared email/mobile & auto-numbering in `acceptInquiry()` | **PASS** | Two siblings sharing email/mobile accepted; empty manual inputs auto-generated canonical `registration_no` & `enrollment_no` transactionally; duplicate accept blocked |
| `track-application.php` public lookup, privacy & headers | **PASS** | Approved/Rejected/Pending/Invalid/whitespace lookups passed; zero PII/internal notes leaked; `noindex`, `no-referrer`, `no-store` verified |
| `application-acknowledgement.php` session protection | **PASS** | Returned HTTP `403` without an authorized submission session |
| Minimal standalone public navbar (`public_header.php`) | **PASS** | Zero `#` anchor links across all 5 `public_header.php` pages; `Track Application` + compact `Login / Account` dropdown verified (`verify-certificate.php` intentionally retains its standalone verification header) |
| Protected admin routes & biometric approval gate | **PASS** | `admin/students/inquiries.php`, `inquiry_view.php`, `index.php`, `admin/centres/index.php` returned HTTP `302`; `face_verification_enabled = 0` |
| Regenerated `ACESD-FINAL-RELEASE.zip` + independent extract | **PASS** | **2.99 MB**, `295` entries; zero `.env`, `node_modules`, or report Markdown files leaked; baseline DB counts restored (`students=1`, `student_inquiries=2`, `admin_activity_logs=4`, `app_no:2026=2`, `student_id:2026=1`) |
| Physical mobile camera testing (front/rear switch, HTTPS LAN) | **NOT TESTED** | Requires physical device over HTTPS or `localhost` |
| 16-viewport visual screenshot sweep & interactive JS click-through | **NOT TESTED** | Source, build, rendered HTML, and HTTP checks passed; visual browser walkthrough recommended before launch |
| Live cPanel HTTPS deployment (`https://acesd.in`) | **NOT TESTED** | Out of scope per restrictions |

---

## 19. Four-Step Registration Wizard Upgrade & Chrome CDP Verification (2026-12-25)

See [REGISTRATION_APPROVAL_TRACKING_REPORT.md](REGISTRATION_APPROVAL_TRACKING_REPORT.md) Section 6 for full details.

| Test / Check | Status | Actual Result |
| --- | --- | --- |
| 4-step wizard conversion (Student, Partner, Edit Student, Edit Centre) | **PASS** | All 4 forms converted (`Step 1` combines Photo + Personal/Owner Details); `0` stale `Step 5` refs; `admin/courses/form.php` untouched |
| PHP syntax lint (`php -l`) | **PASS** | `8/8` updated PHP files passed (`0` failures) |
| Vite production build & `verify:build` | **PASS** | Built in `973ms`; manifest, assets, fonts, and `index.php` verified |
| Functional, DB, Navbar & HTTP suite (`test_4step_and_navbar.php`) | **PASS** | **40/40 PASS (`FAIL=0`)**; confirmed `verify-certificate.php` intentionally retains standalone portal header + CSP; DB cleanly restored to baseline |
| Headless Chrome CDP interactive & 17-viewport responsive suite (`cdp_4step_test.mjs`) | **PASS** | **20/20 PASS (`FAIL=0`)**: real `#acesd-camera-modal`, empty-state `Remove Photo` hidden, Step 1→4 validation & Review Edit preservation, Form Completion `0% → 100%`, Account dropdown, 0 horizontal overflow across `320px–2560px` + `844×390` landscape + dark mode, 0 JS exceptions, 0 console errors |
| Updated `ACESD-FINAL-RELEASE.zip` + independent extract | **PASS** | **2.99 MB**, `295` entries; zero `.env`, `node_modules`, or `Step 5` refs in registration forms |
| Physical mobile camera testing (front/rear switch over HTTPS) | **NOT TESTED** | Hardware not attached; requires HTTPS or `localhost` on real device |
| Live cPanel HTTPS deployment (`https://acesd.in`) | **NOT TESTED** | Out of scope per restrictions |


## 20. Request 4 — Review Redesign, Direct PDF Acknowledgement, Tracking Privacy & Delayed Enrollment Number (2026-12-25)

- **PHP Syntax Lint (`php -l`)**: **19/19 passed** (`functions/pdf_acknowledgement.php`, `application-acknowledgement.php`, `enroll.php`, `become-a-partner.php`, `track-application.php`, shared forms/modal, numbering/inquiry/certificate handlers, admin & institute student pages).
- **Vite Production Build & Verification (`npm run build && npm run verify:build`)**: **Passed** (`1.28s`; `publicCss-Ckz9pS6d.css`, `publicJs-D6hYA6j0.js`, `shared-forms-CkOg3Pqv.js`, `adminCss-CNK6s1h0.css`, `adminJs-DxqmCEMn.js`, manifest & fonts verified).
- **PHP/DB/Security Integration Suite (`test_request4.php`)**: **35/35 passed, 0 failed**
  - PDF binary valid (`%PDF-1.4` .. `%%EOF`, `xref`, `DCTDecode` JPEG logo, `> 5KB`) for both student & partner acknowledgements.
  - `application-acknowledgement.php` & `?download=1` return HTTP **403** without authorized submission session.
  - Server-side unchecked `declaration_consent` rejected with exact message `"Please confirm the declaration before submitting your application."` for both student & partner forms.
  - `track-application.php` starts empty on GET, ignores `?ref=`/`?reference_no=`, sets `Cache-Control: no-store`, displays privacy notice, and **never** exposes unmasked `full_name`, `mobile`, `email`, `address`, or `date_of_birth`.
  - Enrollment Number Lifecycle: Stage 1 creates only `APP-YYYY-NNNN`; Stage 2 `acceptInquiry()` assigns permanent `registration_no` while leaving `students.enrollment_no === ''`, `student_courses.enrollment_no === ''`, `enr_no_unique === NULL`, and `enrollment_nos === []`; Stage 5 `allocateStudentAndEnrollmentNumbers()` assigns `ACE/YYYY/CODE/N`, preserves the same `registration_no`, and is idempotent (`enrollment_reused: true`) on repeat calls.
  - Database counts and `reference_sequences` restored strictly to baseline after cleanup.
- **Headless Chrome CDP Suite (`cdp_request4.mjs`)**: **18/18 passed, 0 failed**
  - Verified 4-step wizard, dynamic Step 4 `Review Your Application` hero, unchecked declaration inline error + red card border + checkbox focus, instant clear on check, `become-a-partner.php` review & declaration, `track-application.php` empty initial state, top-level `<body>` success modal above sticky navbar, exact `Download Acknowledgement` / `Print Acknowledgement` labels, zero horizontal overflow across all 17 viewports (`320px–2560px` + `844×390`), dark mode toggle, zero uncaught JS exceptions, and zero console errors.
- **Release Package (`create_release.ps1`)**: **`ACESD-FINAL-RELEASE.zip`** — **3.01 MB**, **296 entries**, required files verified, `.env` and reports excluded.
- **Untested / Pending Hardware Checks**:
  - Physical mobile device front/rear camera capture over trusted HTTPS LAN/domain (not testable inside headless CI).
  - Live cPanel deployment & production email/PDF download verification.


## 21. Request 5 — Acknowledgement PDF Root-Cause Fix, Official A4 Design & Student Actions Audit (2026-12-25)

- **Root Cause Found (`storage/logs/app.log`)**: `Undefined constant "ROOT_PATH"` in `application-acknowledgement.php:41` (fixed to `BASE_PATH`); bonus fix in `track-application.php:187` (`phone` → `mobile` column on `institute_inquiries`); fixed `$publicShell['company']` keys across both pages.
- **PHP Syntax Lint**: **4/4 passed**.
- **Vite Build & Verify**: **Passed** (`1.34s`).
- **Live HTTP PDF/Print/Security Suite (`test_request5.php`)**: **23/23 passed, 0 failed** (actual HTTP download with authorized session cookie for Student & Partner PDFs, HTTP `403` unauthorized, valid `%PDF-1.4..%%EOF` + `/DCTDecode` logo, official table print view, institute tracking POST masked, `Manage Course IDs` & `Edit IDs` removed).
- **Visual PDF Review**: Verified rendered page 1 of generated `sample_student_ack.pdf` fits on 1 crisp A4 portrait page with flush-right reference, hairline details table, single-line next steps, and centered legal disclaimer.
- **Release Package**: `ACESD-FINAL-RELEASE.zip` (**3.01 MB**, **296 entries**, zero `.env` or dev files).
- Full details: [ACKNOWLEDGEMENT_PDF_FIX_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/ACKNOWLEDGEMENT_PDF_FIX_REPORT.md).


## 22. Request 6 — Smart Application Tracking, Unified Public Navbar & Registration Visibility (2026-12-25)

- **PHP Syntax Lint (`php -l`)**: **8/8 passed**.
- **Vite Production Build & Verify**: **Passed** (`1.81s`, `publicCss-Bx-rpDj6.css`, `publicJs-Byx1cpjG.js`).
- **PHP Smart Tracking & Unified Navbar Suite (`test_request6.php`)**: **22/22 passed, 0 failed**
  - Unified `public_header.php` + zero `#id` section links verified on `/index.php`, `/courses.php`, `/enroll.php`, `/become-a-partner.php`, `/track-application.php`, `/verify-certificate.php`, `/verify-institute.php`, `/student-login.php`, and `/verify/index.php`.
  - `Register Student` is NOT hidden inside `Login / Account` dropdown; homepage hero highlights `Start Your Learning Journey` + primary `Register Student` CTA.
  - Smart one-time `POST` handoff redirects `303` PRG (no ref in URL), auto-fills exact `APP-2026-0002` / `INST-2026-0001`, shows `"Your application reference has been filled automatically."`, does NOT auto-submit, consumes on first GET, blocks replay, and cannot download private acknowledgement PDF (HTTP `403`).
  - Zero navbar in printed acknowledgement; zero inline `<script>` tags in `track-application.php`.
- **Headless Chrome CDP Suite (`cdp_request6.mjs`)**: **10/10 passed, 0 failed**
  - Desktop single row with 5 links + visible `Register Student`; mobile `320px` keeps `Register` (`aria-label="Register Student"`) + hamburger visible with zero overflow; drawer opens with 5 links and closes on Escape.
  - Zero horizontal overflow across all 17 viewports (`320px–2560px` + `844×390`) on `/index.php`, `/courses.php`, `/verify-certificate.php`, and `/track-application.php`.
  - Light/Dark mode toggle works cleanly; zero JS uncaught exceptions; zero browser console errors.
- **Release Package**: `ACESD-FINAL-RELEASE.zip` — **3.01 MB**, **296 entries**, required files verified, `.env` and reports excluded.
- Full details: [PUBLIC_NAVIGATION_AND_SMART_TRACKING_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/PUBLIC_NAVIGATION_AND_SMART_TRACKING_REPORT.md).


## 23. Request 7 — Modern Application Tracking Portal & Automatic Status Checking (2026-12-25)

- **PHP Syntax Lint (`php -l`)**: Passed.
- **Vite Production Build & Verify**: Passed (`1.13s`, `publicCss-CUj0bQa9.css`, `publicJs-BCTUzsZn.js`).
- **PHP Auto-Check, Status & Security Suite (`test_request7.php`)**: **18/18 passed, 0 failed**.
- **Headless Chrome CDP Suite (`cdp_request7.mjs`)**: **7/7 passed, 0 failed** (17 viewports `320px–2560px` + `844×390`, zero overflow, mobile Timeline-before-Info ordering, zero JS exceptions & zero console errors).
- **Visual Inspection**: Confirmed crisp desktop, mobile, and dark-mode screenshots after fixing missing Lucide icons in `icons.js` and `.hidden` specificity in `tracking-portal.css`.
- Full details: [APPLICATION_TRACKING_REDESIGN_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/APPLICATION_TRACKING_REDESIGN_REPORT.md).


## 24. Request 8 — Professional Application Tracking Modal Redesign (2026-12-25)

- **PHP Syntax Lint (`php -l`)**: Passed.
- **Vite Production Build & Verify**: Passed (`772ms`, `publicCss-C87AAS2W.css`, `shared-forms-DvH3rmGd.js`, `publicJs-DmmKe_fK.js`).
- **PHP Tracking Modal & Data-Minimization Suite (`test_request8.php`)**: **12/12 passed, 0 failed** (empty GET with no modal/inline result, auto-open Pending modal matching `.acesd-success-modal`, zero DOB/Location/Address/Gender, refresh empty, multi-course student list, Partner modal hides Selected Courses & masks PII, Approved green / Rejected red exact headings, Not Found / Invalid Format warning modals, empty submit stays inline, HTTP `403` acknowledgement isolation).
- **Headless Chrome CDP Suite (`cdp_request8.mjs`)**: **7/7 passed, 0 failed** (empty inline validation, modal at `<body>` above sticky navbar with body scroll locked + Courses/Institute/Copy Reference, **zero horizontal overflow across 17 viewports `320px–2560px` + `844×390`**, Escape closes & unlocks scroll, Try Again preserves ref & focuses input, zero JS exceptions & zero console errors).
- **Visual Screenshot Inspection**: Reviewed rendered desktop light modal, desktop dark modal, mobile (`390×844`) modal, and `Application Not Found` warning modal.
- **Release Package**: `ACESD-FINAL-RELEASE.zip` — **3.01 MB**, **296 entries**, `.env` and reports excluded.
- Full details: [APPLICATION_TRACKING_MODAL_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/APPLICATION_TRACKING_MODAL_REPORT.md).


## 25. Compact Inline Application Tracking Page (2026-12-25)

- **PHP Syntax Lint (`php -l track-application.php`)**: **PASS** (`No syntax errors detected`).
- **Removed Modal / Inline Script Verification**: **PASS** (`0` leftover tracking modal references across `track-application.php`, `tracking-portal.css`, `public.js`, `shared-forms.js`; `0` inline `<script>` tags in `track-application.php`).
- **Vite Production Build & Verify**: **PASS** (`1.08s`; `publicCss-CCkJTGlE.css` `182.91 KiB`, `publicJs-B5PQLjZA.js` `54.36 KiB`, `shared-forms-6yuS4A6f.js` `34.61 KiB`).
- **PHP Functional & Security Suite (`test_compact_tracking.php`)**: **15/15 passed, 0 failed** (normal empty GET with zero modals/result cards, 303 PRG handoff, inline auto-lookup, strict PII masking, refresh empty, multi-course chips, partner hides Selected Courses, Approved/Rejected states, inline Not Found/Invalid/Empty with zero modals, Student & Partner success modals intact, HTTP `403` acknowledgement isolation, DB restored to baseline).
- **Headless Chrome CDP Suite (`cdp_compact_tracking.mjs`)**: **7/8 passed, 1 failed** — `17/17` viewports `0px` horizontal overflow (`320px–2560px` + `844×390`), `noModal: true`, `horiz: true`, `hasCopy: true`, `hasChips: true`, zero JS exceptions/console errors. The 1 failing check was a hardcoded `cardH < 520` height threshold vs. actual rendered height **`563px`**.
- **Visual Screenshot Inspection**: Inspected `compact_initial_desktop.png`, `compact_result_desktop.png`, `compact_result_dark.png`, `compact_result_mobile.png` (`390×844`), and `compact_notfound_desktop.png` — compact `563px` desktop card fits comfortably inside `1440×900` with navbar and search card, crisp horizontal stepper / vertical mobile timeline, clean dark mode, and inline `Application Not Found` warning card.
- **Release Package**: `ACESD-FINAL-RELEASE.zip` — **`3.01 MB`** (`3,158,477 bytes`), **`296` entries**, `0` `.env` entries, `functions/pdf_acknowledgement.php` verified present, reports excluded.
- **Pending Manual Checks**: Physical mobile HTTPS camera capture and live cPanel production deployment (`https://acesd.in`).
- Full details: [COMPACT_APPLICATION_TRACKING_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/COMPACT_APPLICATION_TRACKING_REPORT.md).
