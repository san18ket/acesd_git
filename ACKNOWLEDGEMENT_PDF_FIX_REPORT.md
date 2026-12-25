# ACESD — Acknowledgement PDF Fix, Official A4 Design & Student Actions Report

**Date:** 2026-12-25  
**Scope:** Fix direct PDF acknowledgement download failure, redesign both PDF and Print Acknowledgement into an official A4 institutional document, fix partner tracking query error, and audit/simplify `Manage Course IDs` in student listings.

---

## 1. Root Cause of PDF Download Failure

Found directly in `storage/logs/app.log`:

```
[2026-12-25 14:51:55] [ERROR] Unhandled exception [Error]: Undefined constant "ROOT_PATH"
in E:\All-Projects\MY-PROJECTS\PHP-Projects\acesd-project\application-acknowledgement.php:41
```

- `config/paths.php` defines **`BASE_PATH`**, not `ROOT_PATH`.
- Calling `application-acknowledgement.php?download=1` over HTTP threw an HTTP `500` JSON error, causing `shared-forms.js` to display the fallback error message.
- **Additional bugs discovered and fixed during audit:**
  1. `application-acknowledgement.php` and `track-application.php` read non-existent keys (`contactEmail`, `contactPhone`, `contactAddress`) instead of **`$publicShell['company']['email']`**, **`['mobile']`**, **`['address']`**.
  2. `track-application.php:187` queried column `` `phone` `` from `institute_inquiries` (actual DB column is **`mobile`**), causing a `PDOException` when looking up institute partner applications (`storage/logs/app.log`, lines 1–2).
  3. `shared-forms.js` now displays **`"Unable to download your acknowledgement. Please try again."`** with an inline **Retry** button and validates `%PDF-` magic bytes before initiating download.

---

## 2. PDF Generation Library & Deployment Requirements

- **Library:** Built-in zero-dependency pure-PHP PDF 1.4 generator (`functions/pdf_acknowledgement.php`).
- **Why chosen:** Zero Composer/vendor dependency, 100% compatible with XAMPP & cPanel shared hosting, **0 KB vendor bloat** (final ZIP remains **3.01 MB**).
- **Capabilities:**
  - True A4 portrait (`210 × 297 mm`) white document (never inherits dark mode).
  - Embeds actual company logo (`JPEG` natively via `/DCTDecode`; `PNG`/`WebP`/`GIF` converted in-memory to white-background JPEG via GD).
  - Uses standard PDF Type1 fonts (`Helvetica`, `Helvetica-Bold`, `Courier`, `Courier-Bold`) — no missing font files on cPanel.
  - Byte-accurate `xref` table, `FlateDecode` zlib stream compression, automatic multi-page overflow handling.
- **Required PHP extensions:** Standard PHP `iconv` / `mbstring` (built-in) + optional `zlib` (compression) and `gd` (only if a non-JPEG company logo is uploaded).
- **Headers returned on `?download=1`:**
  - `Content-Type: application/pdf`
  - `Content-Disposition: attachment; filename="ACESD-Acknowledgement-{REF}.pdf"`
  - `Content-Length: <bytes>`
  - `X-Content-Type-Options: nosniff`
  - `Cache-Control: no-store, no-cache, must-revalidate, private`
- **Security:** Strictly gated by authorized `$_SESSION['last_app_ack']` (HTTP `403` otherwise). Never uses unvalidated `Host` headers — tracking URL comes strictly from `appFullUrl('track-application.php')` (`APP_URL`).

---

## 3. Official A4 Document Redesign (PDF & Print Matched 1:1)

Replaced dashboard-style rounded boxes with an authoritative institutional A4 portrait document shared in structure and wording between `functions/pdf_acknowledgement.php` and `application-acknowledgement.php?print=1`:

1. Thin ACESD navy (`#0B1F3A`) & teal (`#1C5973`) top accent rule.
2. Official Header: actual ACESD logo + official company name (+ contact info when configured in DB) + flush-right `REFERENCE NUMBER`.
3. Title: **`Application Acknowledgement`** + subtitle (`Student Registration Application` / `Institute Partner Application`).
4. Compact flat status strip: **`Application Received Successfully — Pending Review`** with explicit historical submission note.
5. Hairline label-value **`Application Details`** table.
6. Numbered **`What Happens Next`** instructions (all fitting cleanly on single lines for standard applications).
7. Compact **`Track Your Application`** strip with trusted tracking URL and Reference Number.
8. Official Footer anchored to page bottom: **`This is an application acknowledgement, not a certificate or proof of admission.`** + **`System-generated acknowledgement — ACESD`**.
9. Typical acknowledgement fits cleanly on **1 A4 page**. Print view includes a non-print tip reminding users to disable browser Headers and Footers in the print dialog when desired.

---

## 4. `Manage Course IDs` Audit (`admin/students/index.php`)

- **What it did:** Opened `#courseNumbersModal` (`openStudentCoursesModal()`), fetched student courses via `admin/ajax/handler.php` (`get_student_courses`), and allowed manual entry/overwriting of `registration_no` and `enrollment_no` via `update_course_identifiers`.
- **Dependencies:** Called **only** inside `admin/students/index.php` (desktop/mobile Actions dropdowns, JS action portal, inline mobile/desktop pen icons, and course portal links). Not used by any other module, report, Institute Panel page, or ACETECH integration.
- **Action taken:**
  - **Removed `Manage Course IDs`** and all inline **`Edit IDs` / `Edit Reg & Enroll No`** buttons from the normal desktop Actions dropdown, mobile card Actions dropdown, course portal, and JS row-refresh renderer in `admin/students/index.php`.
  - Updated empty Enrollment Number display text in `admin/students/index.php` to **`Not Assigned`** with tooltip `"Assigned when certificate is generated"`.
  - Simplified normal Student Actions dropdown to: **View Profile**, **Edit Student**, **Certify Course** (when applicable), **Verify Certificate** (when certified), and **Delete Student** (when permitted).
  - Kept backend `admin/ajax/handler.php` (`update_course_identifiers`) strictly restricted to `students_manage` for rare legacy/ACETECH administrative corrections.

---

## 5. Modified Files

- `functions/pdf_acknowledgement.php`
- `application-acknowledgement.php`
- `track-application.php`
- `admin/students/index.php`
- `assets/src/js/shared-forms.js` (rebuilt into `assets/dist/`)
- `create_release.ps1`

---

## 6. Test Results Summary

- **PHP Syntax Lint (`php -l`)**: 4/4 modified PHP files passed.
- **Vite Production Build & Verify**: Passed (`1.34s`, `shared-forms-CTfwaoUR.js`, `publicJs-FMSFfZF4.js`).
- **Live HTTP PDF / Print / Security / Tracking Suite (`test_request5.php`)**: **23/23 passed, 0 failed** (real authorized session cookie, Student + Partner PDFs, HTTP 200, `application/pdf`, attachment filename, `nosniff`, `no-store`, `%PDF-1.4..%%EOF`, `/DCTDecode` logo, zero PHP warnings, HTTP 403 unauthorized, institute partner `track-application.php` SQL fix + PII masking, `Manage Course IDs` & `Edit IDs` removed, zero `ROOT_PATH`).
- **Visual PDF Inspection**: Rendered actual generated `sample_student_ack.pdf` page 1 via image inspection — confirmed crisp 1-page A4 official layout, flush-right reference number, single-line next steps, centered disclaimer, and embedded logo.
- **Release Package**: `ACESD-FINAL-RELEASE.zip` — **3.01 MB**, **296 entries**, `.env` and reports excluded, `functions/pdf_acknowledgement.php` verified.
- **Remaining Manual Checks**: Physical mobile device camera capture over HTTPS and live cPanel production deployment verification (not testable in headless local environment).
