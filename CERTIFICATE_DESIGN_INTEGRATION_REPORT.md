# ACESD — Approved Certificate Design Integration Report

**Date:** 2026-12-19  
**Project Root:** `e:\All-Projects\MY-PROJECTS\PHP-Projects\acesd-project`  
**Approved Design Reference:** `certificate (1).html` (`611,630` bytes, SHA-256 `8b2554a5cc1abda8329eac2627382c182fbabcb608a41afa2b511fd6e2f5dc11`)  
**Status:** Integrated and verified (visual parity, A4 PDF print, QR decoding, syntax checks, DB migration, snapshot preservation, escaping, and mobile scaling verified; authenticated live UI click-through explicitly marked `NOT TESTED` because admin/institute login credentials were not supplied).

---

## 1. Implementation Summary

The final approved `certificate (1).html` artwork has been integrated as the single canonical v2 certificate template (`approved_certificate_html_v2`) using the existing reusable rendering and template-versioning architecture:

- Preserved all three original embedded PNG assets byte-for-byte (`builtin_border.png`, `builtin_watermark.png`, `builtin_header_logo.png` — identical SHA-256 hashes verified against `certificate (1).html`).
- Archived the previous v1 reference HTML to `storage/certificate_templates/original_certificate_v1_archive.html` and stored the exact unchanged approved `certificate (1).html` at `storage/certificate_templates/original_certificate.html`.
- Identified the sample `Sanket Sidurkar` PNG typography as proprietary **Matura MT Script Capitals** (Monotype). Following explicit user approval from the side-by-side comparison preview, installed open-source **Almendra Bold Italic** (SIL OFL 1.1) locally at `assets/fonts/Almendra-BoldItalic.ttf` (with license `assets/fonts/Almendra-OFL.txt`) — zero external CDNs and zero silent substitution of `MedievalSharp`.
- Updated `functions/certificate_templates.php` and `functions/certificate_renderer.php` so all SVG coordinates, colors, font sizes, weights, styles, strokes, and `textLength` values are sourced cleanly from the template baseline (approved v2 by default, v1 **only** for locked historical v1 snapshots).
- Added and executed additive, idempotent database migration `database/migrations/016_approved_certificate_design_v2.php` (registered as version `16` in `database/migrations.php`), archiving v1 (`status='archived'`) and publishing v2 (`status='published'`, `base_design='approved_certificate_html_v2'`), updating `app_settings.cert_template_published_id = 2`.
- Preserved existing locked certificate snapshot `ACESD-CERT-2026-0001` (`template_version_no=1`) on v1 layout per user approval.
- Updated `admin/certificates/template.php` labels, font notice, Reset-to-Default behavior, and input coordinate bounds (`student_name_y` up to `170`, `signature_y` up to `250`).

---

## 2. Original Problems Identified

1. **Outdated hardcoded SVG coordinates in `functions/certificate_renderer.php`:** Border (`4.8, 4.8, 200.4, 287.4`), watermark rect (`18.8, 18.8, 172.4, 259.4`), inner dotted border (`18.2, 18.2, 173.6, 260.6`), registration details (`4.1` / `y=82,89`), accreditation (`y=112`), intro (`y=129`, `5.1`), student name (`y=146.5`), course/grade (`y=160,169`), award (`y=180,189`), QR (`24, 222, 31` + label offset `+3.0`), signature (`135..185, 251`, label `160, 257`), and footer (`267`, `273.5`) did not match approved `certificate (1).html`.
2. **QR label offset formula bug:** Previous renderer forced `$qrLabelY = $qrY + $qrSz + 3.0`, shifting `Verify Student Details` down by 3mm instead of sitting at `y=264.5` (`226.5 + 38 + 0`).
3. **Subtle color drift:** Approved HTML uses `#101014` for body/meta/QR/footer/signature text and accreditation fill (with `#111111` stroke `0.22`); previous repo used `#111111` and `#454545`.
4. **Student name font mismatch:** Previous repo silently defaulted to `MedievalSharp.ttf`, visibly different from the approved `Matura MT Script Capitals` calligraphic italic look.
5. **Long-value SVG auto-fit bug (caught during visual testing):** `acesd-cert-fit-text` client-side JS checked only `el.getAttribute("font-size")` directly on `<text>`, returning `0` when `font-size` was inherited from a parent `<g>` (e.g., `<g id="certificate-registration-details">`), causing extremely long `Enroll. No.` and `Place` strings to overlap/overflow in the first stress test render. Fixed by resolving inherited `font-size` from parent SVG elements, adding explicit `font-size` attributes on metadata `<text>` nodes, and invoking `window.__acesdFitCertificateText()` before `window.print()`.
6. **Responsive flex shrinking safeguard:** Added `max-width: 100%` on `.acesd-cert-stage` / `.acesd-cert-sheet` and `flex-shrink: 1` on `.acesd-cert-sheet`.

---

## 3. Complete List of Modified / Added Files

### Added Files
- `storage/certificate_templates/original_certificate_v1_archive.html` (archived v1 reference HTML)
- `assets/fonts/Almendra-BoldItalic.ttf` (user-approved SIL OFL 1.1 student name font, `35,380` bytes)
- `assets/fonts/Almendra-OFL.txt` (SIL Open Font License 1.1 text)
- `database/migrations/016_approved_certificate_design_v2.php` (additive, idempotent migration)
- `CERTIFICATE_DESIGN_INTEGRATION_REPORT.md` (this report)

### Modified Files
- `storage/certificate_templates/original_certificate.html` (replaced byte-for-byte with approved `certificate (1).html`)
- `functions/certificate_templates.php` (added `getCertificateTemplateV1Defaults()`, updated `getDefaultCertificateTemplateSettings()` to exact approved v2 geometry, added `mergeCertificateTemplateSettingsWithBase()`, updated `getAllowedCertificateStudentFonts()`, updated bounds and `base_design` tracking, updated `resetCertificateTemplateToOriginal()`)
- `functions/certificate_renderer.php` (canonical single renderer reading explicit coordinates, self-hosted `ACESDAlmendra` + legacy `ACESDMedievalSharp` conditional embedding, `#101014` QR color, exact `qr_label_offset_y`, fixed inherited `font-size` SVG fit guard, exact A4 print CSS, fit-before-print hook, responsive stage CSS, locked v1 snapshot fidelity)
- `database/migrations.php` (bumped `LATEST_SCHEMA_VERSION` from `15` to `16`, registered migration `16`)
- `admin/certificates/template.php` (updated references to `certificate (1).html`, accurate font identification notice, Reset-to-Default text, `student_name_y` and `signature_y` input bounds)

### Inspected & Reusing Same Single Renderer (No Duplication)
- `admin/certificates/template_actions.php`
- `admin/certificates/view.php`
- `admin/certificates/print.php`
- `admin/certificates/generate.php`
- `admin/certificates/asset.php`
- `institute/certificates/view.php`
- `institute/certificates/print.php`

---

## 4. Asset Hash Verification

| Asset | Approved `certificate (1).html` | Project Storage | SHA-256 | Result |
| --- | --- | --- | --- | --- |
| Decorative Border PNG (`1960×2880`) | `388,171` bytes | `storage/certificate_templates/builtin_border.png` | `ad4166de528872b1cfef55f74728e3071d238e996ff1b433256f8cfdd558b55a` | Exact Match |
| Central Watermark PNG (`204×166`) | `11,946` bytes | `storage/certificate_templates/builtin_watermark.png` | `303736a7787dde4b03202a5b41e4b80c54fdc52c758e9b7056123a127b14dd26` | Exact Match |
| Header Logo PNG (`206×162`) | `38,846` bytes | `storage/certificate_templates/builtin_header_logo.png` | `6e8b2f0c9f4c14900958967275381242235c1f36f607e9204374ae735113c617` | Exact Match |

---

## 5. Old (v1) vs New Approved (v2) Template Coordinates

| Element | Old v1 | Approved v2 (`certificate (1).html`) |
| --- | --- | --- |
| SVG `viewBox` | `0 0 210 297` | `0 0 210 297` |
| Border `<image>` | `x=4.8, y=4.8, w=200.4, h=287.4` | `x=2, y=2, w=206, h=293` (`preserveAspectRatio="none"`) |
| Repeating `ACESD` pattern | `w=9.5, h=2.65, x=17, y=17, Arial, 2.05, 700, #536c65, opacity=0.09` | Identical |
| Repeating watermark `<rect>` | `x=18.8, y=18.8, w=172.4, h=259.4` | `x=16.4, y=17.5, w=177.2, h=262.5` |
| Inner dotted border `<rect>` | `x=18.2, y=18.2, w=173.6, h=260.6` | `x=16, y=17, w=178, h=263.5` |
| Central logo watermark | `x=51.0, y=104.559, w=108, h=87.882, opacity=0.13` | Identical (no filters/multipliers) |
| Header logo | `x=92.250, y=20.5, w=25.5, h=20.053` | Identical |
| Reg No. / Enroll No. | `size=4.1, #111111`, `(24,82)` / `(24,89)` | `size=4.8, 700, #101014`, `(23.5,88.7)` / `(23.5,96)` |
| Date / Place | `size=4.1, #111111`, `(128,82)` / `(128,89)` | `size=4.8, 700, #101014`, `(128,89.2)` / `(125,97)` |
| Accreditation heading | `(105,112), size=8.2, #454545, stroke 0.14` | `(105,118.5), size=8.5, 900, #101014, stroke #111111 0.22` |
| Introduction sentence | `(105,129), size=5.1, #111111, textLength=132` | `(105,149), size=6.4, 700, #101014, textLength=124` |
| Student name | `MedievalSharp, size=11.2, y=146.5, #2c2c2c` | `Almendra Bold Italic, size=12.6, y=163.4, #101014` (sample box `57.5,154.5,95×10.65`) |
| Course / Grade | `size=5.4, #111111`, `(105,160) len=150` / `(105,169)` | `size=6.4, 700, #101014`, `(105,176) len=151` / `(105,185.5)` |
| Award lines 1 & 2 | `size=5.4, #111111`, `y=180 / 189, len=158` | `size=6.4, 700, #101014`, `y=195 / 204, len=160` |
| QR code & label | `24,222,31×31`, `#111111`, label `(39.5,256) len=24.297` | `23.5,226.5,38×38`, `#101014`, label `(42.5,264.5) len=30` |
| Director signature | line `(135,251)-(185,251)`, text `(160,257) size=4` | line `(139,253.5)-(182,253.5)`, text `(160.5,260) size=4.8 #101014` |
| Footer line & text | line `y=267`, text `(105,273.5) size=3.15 len=150` | line `y=272.5`, text `(105,277.5) size=3.15 700 #101014 len=154` |

---

## 6. Font Identification & Matching Results

- **Original sample PNG (`Sanket Sidurkar`):** Identified as **Matura MT Script Capitals** (proprietary Monotype font; installed locally on Windows, requires a paid commercial webfont license for self-hosting on `acesd.in` and is unavailable on Linux/macOS/mobile by default).
- **Approved replacement:** **Almendra Bold Italic** (SIL OFL 1.1, self-hosted at `assets/fonts/Almendra-BoldItalic.ttf`, license at `assets/fonts/Almendra-OFL.txt`).
- **Comparison preview artifact:** `font_comparison.png` (side-by-side comparison of original PNG, Matura MT Script Capitals, MedievalSharp, Almendra Bold Italic, Berkshire Swash, Courgette, Lobster Two Bold Italic, Kaushan Script, Playball, Piedra, Pirata One, Fondamento Italic, Yesteryear, and Uncial Antiqua).
- **Legacy v1 preservation:** `assets/fonts/MedievalSharp.ttf` remains untouched and is embedded conditionally **only** when rendering locked historical v1 snapshots.

---

## 7. Template Version & Database Changes

- **Pre-migration backup:** Saved JSON backup of `certificate_template_versions`, `certificate_template_assets`, `app_settings`, and `certificates` to scratch (`cert_backup_20261219_123203.json`, `11,439` bytes).
- **Migration executed:** `016_approved_certificate_design_v2.php` (run twice via `database/migrate.php` — idempotent).
  - Row `id=1` (`version_number=1`, `base_design='original_certificate_html_v1'`): updated to `status='archived'` (never deleted or overwritten).
  - Row `id=2` (`version_number=2`, `base_design='approved_certificate_html_v2'`): inserted as `status='published'`, label `'Approved ACESD Design v2'`.
  - `app_settings`: `cert_template_published_id = '2'`.
  - `schema_migrations`: max version `16` (`Triggers: OK`, `Missing tables: 0`).
  - Existing `certificates` rows untouched (`ACESD-CERT-2026-0001` snapshot preserved intact).

---

## 8. Visual Comparison, A4 PDF Print & QR Verification Results

### Pixel Parity Comparison (`compare_01_original.png` vs `compare_02_static_parity.png`)
- Original sheet rect: `[53, 69, 794, 1123]`
- Static parity sheet rect: `[53, 20, 794, 1123]`
- **Result across 891,662 pixels:** `99.9898%` exact `#RRGGBB` match, `99.9993%` within tolerance 4/255, `MAE = 0.0001/255`, `maxDiff = 6` (pure sub-pixel anti-aliasing on logo `preserveAspectRatio`).

### Dynamic V2 Outer White Margins (`794×1123` @ 96 DPI, `2mm ≈ 7.56px`)
- `top = 7px`, `bottom = 8px`, `left = 7px`, `right = 9px` — matches the approved `2mm` border offset cleanly.

### A4 PDF Print Output (`chrome --headless=new --no-pdf-header-footer --print-to-pdf`)

| PDF Artifact | File Size | Pages | MediaBox | Embedded Fonts |
| --- | --- | --- | --- | --- |
| `ACESD_Certificate_Original_Print_Test.pdf` | `869,797` B | `1` | `594.96×841.92 pt` (`209.89×297.01 mm`) | `TimesNewRomanPS-BoldMT`, `NirmalaUI-Bold` |
| `ACESD_Certificate_Static_Parity_Print_Test.pdf` | `869,710` B | `1` | `594.96×841.92 pt` (`209.89×297.01 mm`) | `TimesNewRomanPS-BoldMT`, `NirmalaUI-Bold` |
| `ACESD_Certificate_V2_Print_Test.pdf` | `860,865` B | `1` | `594.96×841.92 pt` (`209.89×297.01 mm`) | `TimesNewRomanPS-BoldMT`, `NirmalaUI-Bold`, **`Almendra-BoldItalic`** |

> Note: Physical printers may enforce hardware non-printable margins regardless of CSS `@page { margin: 0; }`. Print with A4 Portrait, Scale 100%, Margins: None, Background Graphics enabled, and browser Headers & Footers disabled.

### Independent QR Decoding (`jsQR` + `pngjs`)
- Standalone QR PNG (`qr_only.png`): `DECODED_OK: http://localhost/MY-PROJECTS/PHP-Projects/acesd-project/verify-certificate.php?enrollment_no=ACE%2F2024%2FPY%2F07`
- Cropped directly from full A4 certificate render (`compare_03_dynamic_sample.png`): `FULL_CERT_QR_DECODED_OK: http://localhost/MY-PROJECTS/PHP-Projects/acesd-project/verify-certificate.php?enrollment_no=ACE%2F2024%2FPY%2F07`

---

## 9. Acceptance Test Matrix

| Test | Status | Evidence |
| --- | --- | --- |
| PHP syntax checks (`php -l` on 16 files) | **PASS** | Zero syntax errors across all core, migration, admin, institute, and verify files |
| Exact asset preservation (SHA-256) | **PASS** | All 3 builtin PNGs identical byte-for-byte |
| Migration 016 execution & idempotency | **PASS** | Ran twice cleanly; `schema_migrations = 16`, `Triggers: OK`, v1 archived, v2 published |
| Visual parity vs `certificate (1).html` (static sample) | **PASS** | `99.9898%` exact pixel match (`MAE=0.0001/255`) |
| Dynamic v2 render (`Almendra Bold Italic` + live QR) | **PASS** | `cert_03_dynamic_v2_almendra.png`; no sample PNG or static sample QR leaked |
| A4 PDF print output (1 page, `210×297mm`, embedded font) | **PASS** | `1 page`, `209.89×297.01 mm`, `Almendra-BoldItalic` embedded |
| Independent QR code decoding | **PASS** | Decoded from both standalone QR and full A4 certificate PNG |
| Long student name, course, reg no., enroll no., place fitting | **PASS** | Caught & fixed inherited `<g font-size>` fit bug; verified zero overlap in `cert_04_long_values_test.png` |
| Mobile responsive scaling (`360px` iframe) | **PASS** | `cert_06_mobile_iframe_360.png` scales proportionally with zero clipping |
| Historical v1 snapshot preservation (`ACESD-CERT-2026-0001`) | **PASS** | Renders with `layout_version=1`, `border_x=4.8`, `ACESDMedievalSharp`, `qr_x=24`, `qr_label_offset_y=3.0` |
| Dynamic SVG/HTML XSS escaping | **PASS** | Script/SVG/img payloads escaped safely in rendered markup |
| Template validation (HTML/placeholder injection + locked coords) | **PASS** | Rejects `<script>` and `{{bad_placeholder}}`; keeps `qr_x=23.5` when locked |
| Public QR verification API (valid / invalid / malformed) | **PASS** | Valid JSON verified `ACESD-CERT-2026-0001`; invalid/malformed safely rejected |
| Unauthenticated access guards & private storage protection | **PASS** | Admin/institute endpoints return `302` to login; `storage/` returns `403` |
| Application logs check (2026-12-19) | **PASS** | Zero new errors in `storage/logs/app.log` |
| Authenticated admin template UI click-through (save draft / publish / upload / reset / test print) | **NOT TESTED** | Admin login credentials not provided; code paths verified by syntax + function checks |
| Authenticated institute preview/print & cross-institute isolation click-through | **NOT TESTED** | Institute login credentials not provided; unauthenticated `302` guard verified |
| Revoked certificate live UI check | **NOT TESTED** | No revoked test record mutated; existing `status === 'valid'` guards untouched |

---

## 10. Remaining Issues & Limitations

- The dynamic QR code embeds `APP_URL` from `.env` (`http://localhost/...` locally; automatically switches to `https://acesd.in/...` once production `.env` `APP_URL` is configured).
- Pre-existing `storage/logs/app.log` entries from `2026-12-18` (unrelated to this integration) remain untouched.
- If you later decide to migrate existing locked v1 certificate `ACESD-CERT-2026-0001` onto the v2 design, request a separate controlled migration plan before altering snapshots.

---

## 11. Rollback Instructions

1. **Template rollback (instant, no DB schema loss):** In Admin → Certificate Template Studio → **History**, click **Restore & Publish** on `v1` (`Original Approved ACESD Design`).
2. **Code rollback:** Restore `functions/certificate_templates.php`, `functions/certificate_renderer.php`, `admin/certificates/template.php`, `database/migrations.php`, and copy `storage/certificate_templates/original_certificate_v1_archive.html` back to `storage/certificate_templates/original_certificate.html`.
3. **Database backup reference:** Pre-change JSON snapshots saved at `C:\Users\Lenovo\.gemini\antigravity\brain\ffa60f59-f392-4b34-888e-ac8e71065aad\scratch\db_backup\cert_backup_20261219_123203.json` and `pre_017_snapshot_backup_20261219_125229.json`.

---

## 12. Phase 2 — Apply Approved Design Everywhere & Snapshot Migration 017 (2026-12-19)

### Why `admin/certificates/view.php` Still Showed v1
A full codebase audit confirmed that **all** certificate rendering entry points (`admin/certificates/template.php`, `admin/certificates/view.php`, `admin/certificates/print.php`, `admin/certificates/generate.php`, `institute/certificates/view.php`, and `institute/certificates/print.php`) already share the single canonical renderer (`renderCertificateArtworkHtml()` in `functions/certificate_renderer.php`). Zero duplicate layouts exist. The sole reason `admin/certificates/view.php` showed v1 was that existing issued certificate `ACESD-CERT-2026-0001` still held its locked `v1` snapshot (`template_version_id=1`, `template_version_no=1`, `original_certificate_html_v1`).

### Controlled, Audited & Idempotent Migration 017
- **Backup created before migration:** `pre_017_snapshot_backup_20261219_125229.json` (`49,785` bytes — `certificates`, `certificate_template_versions`, `certificate_sharing_logs`, `admin_activity_logs`).
- **Migration file:** `database/migrations/017_migrate_existing_certificate_snapshots_v2.php` (registered as version `17` in `database/migrations.php`, executed twice cleanly — `Schema version: 17 | Triggers: OK`).
- **Results:**
  - `ACESD-CERT-2026-0001` (`id=3`): upgraded from `v1` (`original_certificate_html_v1`) → locked `v2` (`approved_certificate_html_v2`), provenance recorded inside `_migration_history`, audit row `#113` logged in `admin_activity_logs`.
  - `ACESD-QA-F634D7` (`id=1`): upgraded from `legacy_no_snapshot` → locked `v2` (`approved_certificate_html_v2`), audit row `#112` logged in `admin_activity_logs`.
  - **Zero unexpected changes** to student name, registration no., enrollment no., certificate ID, course, grade, issue date, `content_snapshot_json`, QR verification identity, payment data, validity, revocation status, institute ownership, sharing status, preview review status, or `certificate_sharing_logs`.
  - Historical `v1` template version row (`id=1`, `status='archived'`) preserved untouched.
  - Direct re-invocation of Migration `017` produced **0 duplicate audit entries** (`2 -> 2`).
- **Legacy snapshot lock safeguard:** Updated `resolveOfficialCertificateForRender()` in `functions/certificate_renderer.php` so pre-015 legacy rows carrying a locked `template_snapshot_json` without `content_snapshot_json` render using their locked snapshot (not a live editable template).

### Post-Migration Visual, Print & QR Verification
- `after_017_ACESD-CERT-2026-0001.png` (`Virat Kholi`): **PASS** — displays exact approved v2 layout (`border_x=2`, `qr_x=23.5`, `qr_y=226.5`, `qr_size=38`, dual watermarks, `#101014` text).
- `after_017_ACESD-QA-F634D7.png` (`Aarav QA Verma`): **PASS** — displays exact approved v2 layout.
- `Admin vs Institute SVG parity` (`ACESD-CERT-2026-0001`): **PASS** — byte-identical artwork output.
- `ACESD-CERT-2026-0001_V2_Print.pdf`: **PASS** — `1 page`, `209.89 × 297.01 mm` MediaBox, embedded fonts `TimesNewRomanPS-BoldMT`, `NirmalaUI-Bold`, `Almendra-BoldItalic`.
- `QR Decode` directly from `after_017_ACESD-CERT-2026-0001.png`: **PASS** — `http://localhost/MY-PROJECTS/PHP-Projects/acesd-project/verify-certificate.php?enrollment_no=ACE%2F2026%2FQAPY-F634D7%2F01`.

### Student Name Font Investigation (`Matura MT Script Capitals`) — Paused Pending Approval
- Inspected `C:\Windows\Fonts\MATURASC.TTF` (`51,296` bytes):
  - `name[0]`: `Copyright © The Monotype Corporation plc. 1992. All Rights Reserved.`
  - `OS/2 fsType`: `0x0008` (Editable embedding for documents; **not** a webfont `@font-face` redistribution license).
- Microsoft Office/Windows desktop EULA **does not** permit extracting and self-hosting `MATURASC.TTF` on `acesd.in` across Android, iOS, Linux, and other devices.
- Per strict instruction, `MATURASC.TTF` was **NOT** copied, embedded, or redistributed, and the font replacement has been **paused** (no silent substitution).
- A 17-row visual comparison preview (`matura_alternatives_comparison.png`) has been generated comparing the original PNG, `Matura MT Script Capitals` (commercial webfont license required), current `Almendra Bold Italic`, and 14 licensed SIL OFL alternatives (highlighting **Fruktur Italic**, **Oleo Script Bold**, and **Oleo Script Swash Caps Bold** as notably closer in heavy ink weight and bold curved script feel).

### Release Package
- Updated `create_release.ps1` staging verification to include migrations `016`, `017`, and `assets/fonts/Almendra-BoldItalic.ttf`, keeping `.env` and sensitive runtime/log files strictly excluded.
- Regenerated `ACESD-FINAL-RELEASE.zip` locally (not deployed to production; rebuild once final font choice is approved).

---

## 13. Phase 3 — Certificate Printing Margins Investigation & Fix (2026-12-19)

### Root Cause Analysis (Measured Directly From PDF Content Streams)
1. **Primary cause of excessive left/right white space (~11 mm per side):**
   - `builtin_border.png` (`1960×2880` px) has **zero internal padding** (`L=0px R=0px T=0px B=0px`).
   - Using Chrome CDP `Page.printToPDF` across paper configurations revealed the exact millimeter cause:
     - **A4 (`210×297 mm`), Margins: None:** Border `205.997×292.995 mm` → **`L=2.000 mm, R=1.892 mm, T=2.002 mm, B=2.014 mm`** (`1 page`).
     - **US Letter (`215.9×279.4 mm`), Margins: None / Default:** Because Letter is `17.6 mm` shorter and `5.9 mm` wider than A4, Chrome/Windows scales the `210×297 mm` certificate down to `193.790×275.633 mm` to fit Letter's height, producing **`L=11.142 mm` and `R=10.968 mm` white space on each side**.
2. **CSS isolation hardening in `functions/certificate_renderer.php`:**
   - Previously, `renderIsolatedCertificateDocument()` emitted unwrapped screen preview rules (`body { margin:0; padding:20px; background:#e5e5e5; display:grid; place-items:center; }`) **after** the `@media print` block.
   - Wrapped all screen-preview body styles strictly inside `@media screen { ... }` and placed `@page { size: A4 portrait; margin: 0; }` cleanly at top level.
   - Locked `.acesd-cert-stage`, `.acesd-cert-sheet`, and `.acesd-cert-svg` inside `@media print` to explicit `210mm × 297mm` with `min-width/min-height`, `max-width/max-height: none`, `aspect-ratio: auto`, `flex: none`, `break-after: avoid`, and `overflow: hidden` on `html, body` without altering `viewBox="0 0 210 297"` or any approved certificate coordinates.
   - Updated the print helper note on `admin/certificates/view.php` and `institute/certificates/view.php` to explicitly remind users: **Paper: A4 (not Letter)**, **Orientation: Portrait**, **Margins: None**, **Scale: 100%**, **Headers and footers: Disabled**, **Background graphics: Enabled**.

### Measured PDF Margin Matrix (After Fix)

| PDF File | Engine / Settings | Pages | MediaBox (`mm`) | Border Size (`mm`) | L (`mm`) | R (`mm`) | T (`mm`) | B (`mm`) |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `original_approved.pdf` | Chrome A4, Margins None | `1` | `209.889 × 297.011` | `205.997 × 292.995` | `2.000` | `1.892` | `2.002` | `2.014` |
| `Admin_Print_A4_Fixed.pdf` | Chrome A4, Margins None | `1` | `209.889 × 297.011` | `205.997 × 292.995` | `2.000` | `1.892` | `2.002` | `2.014` |
| `Institute_Print_A4_Fixed.pdf` | Chrome A4, Margins None | `1` | `209.889 × 297.011` | `205.997 × 292.995` | `2.000` | `1.892` | `2.002` | `2.014` |
| `edge_admin_print_fixed.pdf` | Edge A4, Margins None | `1` | `209.889 × 297.011` | `205.997 × 292.995` | `2.000` | `1.892` | `2.002` | `2.014` |
| `cdp_letter_zero.pdf` (comparison) | Chrome **Letter** `8.5×11"` | `1` | `215.900 × 279.400` | `193.790 × 275.633` | `11.142` | `10.968` | `1.883` | `1.883` |

> Note: Physical desktop/office printers may impose small hardware non-printable margins regardless of CSS. For PDF export (`Save as PDF` / `Microsoft Print to PDF`) and borderless printers, select **A4 (`210×297 mm`), Portrait, Margins: None, Scale: 100%, Headers & Footers: Off, Background Graphics: On**. Do **not** use `Letter` paper or `Fit to page`.

### Phase 3 Verification
- `php -l`: Zero syntax errors on `functions/certificate_renderer.php`, `admin/certificates/view.php`, `institute/certificates/view.php`.
- Admin vs Institute SVG artwork parity: **PASS** (byte-identical).
- `viewBox="0 0 210 297"` preserved: **PASS**.
- Screen CSS isolated in `@media screen`: **PASS**.
- QR decode from fixed print page screenshot: **PASS** (verified enrollment URL).
- Regenerated `ACESD-FINAL-RELEASE.zip` cleanly after Phase 3 verification.
