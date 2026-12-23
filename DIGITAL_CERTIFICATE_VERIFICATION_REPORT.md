# ACESD — Digital Certificate Verification Implementation Report

**Date:** 2026-12-23  
**Schema Version:** `22` (`LATEST_SCHEMA_VERSION = 22`)  
**Status:** Implemented & Verified Locally (isolated DB, Apache rewrite, independent `jsQR` decode, headless Chrome screenshots)

---

## 1. Existing Verification Architecture (Before)

- **QR Payload:** `functions/certificates.php`, `functions/certificate_renderer.php`, and `admin/certificates/generate.php` encoded enrollment numbers directly into QR URLs (`verify-certificate.php?enrollment_no=...` or `verify-certificate.php?id=...`).
- **Verification Pages:**
  - `verify-certificate.php` — public website manual search page wrapped in the full public navbar/footer.
  - `verify_certificate.php` — combined AJAX JSON API and HTML compatibility endpoint.
  - `studentverification.php` and `institute/profile/authorization-certificate.php` — called external `https://api.qrserver.com/v1/create-qr-code/` for QR images.
- **Database:** `certificates` table had no opaque verification token column (`LATEST_SCHEMA_VERSION = 21`).

---

## 2. New Token-Based Digital Verification Architecture

- **Verification URL Format:**
  - **Production:** `https://acesd.in/verify/c/{64-hex-token}`
  - **Local / Subfolder:** `{APP_URL}/verify/c/{64-hex-token}`
  - **No-Rewrite Fallback:** `{APP_URL}/verify/index.php?t={64-hex-token}`
  - Zero enrollment numbers, registration numbers, student IDs, certificate DB IDs, institute IDs, or student names appear in the new QR URL.
- **Token Generation & Lifecycle:**
  - Generated using `bin2hex(random_bytes(32))` (256 bits CSPRNG entropy, 64 lowercase hex characters).
  - Strict validation: `strlen($token) === 64 && preg_match('/^[a-f0-9]{64}$/', $token) === 1`.
  - Concurrency-safe unique allocation (`allocateUniqueVerificationToken()` + `UNIQUE KEY uq_certificates_verification_token` + duplicate-key retry loop).
  - Permanent per certificate (`ensureCertificateVerificationToken()` locks via `FOR UPDATE` and never regenerates an existing valid token).
  - Identical token preserved across reprints, Main Admin & Institute Admin printing, and Director Signature toggle changes.
- **Standalone Portal (`verify/index.php` + `verify/.htaccess`):**
  - Clean, dedicated digital credential verification interface separate from the full website layout.
  - No large navbar, hero, ads, login form, manual input box, Verify button, download button, print button, or student photo.
  - Palette: Primary Navy `#0B1F3A`, Success Green `#16A34A`, Error Red `#DC2626`, Warning Amber `#D97706`, Background `#F1F5F9`.
  - Zero external CDN requests, zero third-party scripts, zero Google Fonts, zero session cookies (`PHPSESSID` skipped via `ACESD_VERIFICATION_PORTAL`).
  - Subtle CSS-only shield pop & checkmark draw animation honoring `prefers-reduced-motion: reduce`.

---

## 3. Database Migration

- **File:** `database/migrations/022_certificate_verification_tokens.php`
- **Schema Updates:**
  - `certificates.verification_token VARCHAR(64) NULL DEFAULT NULL`
  - `UNIQUE KEY uq_certificates_verification_token (verification_token)`
- **Backfill:** Safely populates missing/invalid tokens for all existing eligible certificates using `bin2hex(random_bytes(32))` while preserving `certificate_id`, `enrollment_no`, `registration_no`, `issue_date`, `status`, and snapshots.
- **Fresh Installs & Integrity:** Updated `database/tables/certificates.php`, `database/schema.sql`, `database/migrations.php` (`LATEST_SCHEMA_VERSION = 22`), and `database/initializer.php`.
- **Verification:** `php database/migrate.php` and `php database/migrate.php --verify` passed on `acesd_db` (`Missing tables: 0 | Schema version: 22 | Triggers: OK`) and on a fresh isolated test DB.

---

## 4. Certificate Status Handling & HTTP Codes

| State | HTTP Code | Public UI Heading | Notes |
|---|---:|---|---|
| Issued & Valid | `200` | `Certificate Verified` (`Authentic & Valid`) | Displays approved snapshot fields + current verification timestamp |
| Revoked | `410` | `Certificate Revoked` (`This Certificate Is No Longer Valid`) | No internal revocation reason exposed; reflected immediately |
| Invalid / Unknown / Unissued / Deleted | `404` | `Certificate Not Verified` | Generic unavailable message preventing record enumeration |
| Malformed Token / SQLi Attempt | `400` | `Certificate Not Verified` | Rejected before querying the database |
| Rate Limited | `429` | `Verification Temporarily Unavailable` | Emits `Retry-After` header |
| DB / Temporary Server Error | `503` | `Verification Temporarily Unavailable` | Never reports DB failure as invalid certificate |

---

## 5. Public Information & Privacy Safeguards

- **Displayed on Verified Page:** Student Name, Course Name, Course Duration (when present), Grade (when present), Registration Number, Enrollment Number, Training Institute, Certificate Issue Date, Issuing Authority, Verification Status, and current Verification Date/Time.
- **Never Exposed:** Mobile number, email, address, Aadhaar, DOB, password hashes, payment details, internal DB IDs, student photo, private documents, institute credentials, admin details, or internal revocation reasons.
- **Public Download/Print:** Disabled (no Download or Print buttons).

---

## 6. Security Headers (Verified Live on Apache)

- `X-Robots-Tag: noindex, nofollow, noarchive, nosnippet`
- `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private`
- `Pragma: no-cache`
- `Expires: 0`
- `Referrer-Policy: no-referrer`
- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'`
- No `Set-Cookie` emitted on `verify/index.php`.
- `robots.txt` updated with `Disallow: /verify/`.

---

## 7. Legacy QR & Manual Verification Compatibility

- **Legacy QR Endpoints:** `verify-certificate.php?enrollment_no=...`, `verify-certificate.php?id=...`, `verify_certificate.php?enrollment_no=...`, and `verify_certificate.php?id=...` remain functional. Valid or revoked matches resolve their permanent `verification_token` and issue a `302` redirect to `/verify/c/{token}` with `Cache-Control: no-store` and `Referrer-Policy: no-referrer` (enrollment number is absent from the redirect target).
- **Manual Verification:** `verify-certificate.php` form switched to `POST` with CSRF protection; single matches redirect cleanly to `/verify/c/{token}`. Multi-certificate student lookups list links pointing to `/verify/c/{token}`.
- **JSON API:** `verify_certificate.php?format=json` preserved with `verification_token` and `verification_url` added so `public.js` links straight to `/verify/c/{token}`.
- **Offline QR Generation:** Replaced external `api.qrserver.com` calls in `studentverification.php` and `institute/profile/authorization-certificate.php` with local `renderLocalCertificateQrSvg()`.

---

## 8. QR Decoding & A4 Preservation Results

- **Independent Decoding (`jsQR` + `pngjs` on Chrome-rasterized SVG -> PNG):**
  - Production URL (`90 bytes`): **PASS** — `https://acesd.in/verify/c/8936475ef3013d7b3411cdbd540119ee3e8632244592bd2d9961df231557ce7b` (QR Version 6, EC-M, quiet zone 4).
  - Local Subfolder URL (`125 bytes`): **PASS** — `http://localhost/MY-PROJECTS/PHP-Projects/acesd-project/verify/c/8936475ef3013d7b3411cdbd540119ee3e8632244592bd2d9961df231557ce7b` (QR Version 8, EC-M, quiet zone 4).
- **A4 Certificate Preservation Checks:**
  - `viewBox="0 0 210 297"` preserved: **PASS**
  - `@page { size: A4 portrait; }` preserved: **PASS**
  - `ACESDCormorantGaramond` Bold Italic preserved: **PASS**
  - Director signature toggle keeps identical QR SVG: **PASS**
  - Signature off omits `#director-signature-img`: **PASS**
- **Screenshots (stored outside project/ZIP in scratch):**
  - `valid_desktop_final.png`, `valid_desktop.png`, `valid_mobile.png`, `valid_320.png`, `revoked_desktop.png`, `revoked_mobile.png`, `invalid_desktop.png`, `invalid_mobile.png`, `unavail_mobile.png`
  - Location: `C:\Users\Lenovo\.gemini\antigravity\brain\4fba7696-bb73-45d4-b723-41b2181cf758\scratch\screenshots\`
  - Note: Desktop renders cleanly centered with all details readable. In Windows headless Chrome `--window-size=320`/`390` without CDP device emulation, Chromium enforces a ~500px minimum layout viewport width, so visual mobile screenshots clip on the right edge; responsive CSS uses mobile-first single-column layout (`grid-template-columns: 1fr` below `560px`) with `overflow-wrap: anywhere`. Physical mobile camera testing and cPanel HTTPS testing remain **NOT TESTED**.

---

## 9. Modified & Created Files

- **Created:** `database/migrations/022_certificate_verification_tokens.php`, `verify/index.php`, `verify/.htaccess`
- **Modified:** `database/migrations.php`, `database/tables/certificates.php`, `database/initializer.php`, `database/schema.sql`, `config/bootstrap.php`, `functions/certificates.php`, `functions/certificate_renderer.php`, `functions/certificate_requests.php`, `.htaccess`, `robots.txt`, `verify-certificate.php`, `verify_certificate.php`, `studentverification.php`, `assets/src/js/public.js`, `admin/certificates/view.php`, `admin/certificates/generate.php`, `admin/certificates/request_view.php`, `admin/certificates/_request_row.php`, `admin/certificates/index.php`, `institute/certificates/view.php`, `institute/certificates/request_view.php`, `institute/certificates/requests.php`, `institute/profile/authorization-certificate.php`

---

## 10. Limitations & Apache/cPanel Notes

- Ensure Apache `mod_rewrite` and `mod_headers` are enabled on cPanel. If `mod_rewrite` is disabled, `/verify/index.php?t={token}` works directly without exposing enrollment numbers.
- Physical handheld mobile phone scanning on printed A4 paper and live cPanel HTTPS deployment were **NOT TESTED** in this local session.
- `.env` was **NOT modified**.
