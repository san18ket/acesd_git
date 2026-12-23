# ACESD — Project Size & Production ZIP Optimization Report

**Date:** 2026-12-23  
**Output Package:** `ACESD-FINAL-RELEASE.zip`

---

## 1. Before vs. After Measurements

| Metric | Before | After | Change |
|---|---:|---:|---:|
| **Full Development Project (Working Folder)** | `116.03 MB` (`9,946` files) | `66.64 MB` *(if whole folder zipped)* | Includes `node_modules` (`80.24 MB`, `7,190` files) + `.git` (`23.95 MB`, `2,397` files) + dev docs + previous ZIP |
| **Previous Production ZIP Size** | `4.49 MiB` (`4,710,382 B`, `382` entries) | — | Prior release before font/image/archive optimization |
| **Final Production ZIP Size (`ACESD-FINAL-RELEASE.zip`)** | **`2.94 MiB` (`3.09 MB` decimal, `3,085,527 B`)** | **`287` entries (`7.18 MB` uncompressed)** | **`-95.4%` vs full `66.64 MB` dev ZIP; `-34.5%` (`-1.55 MiB`) vs prior `4.49 MiB` release ZIP** |
| **ZIP Path Separators** | `265` backslash / `0` forward-slash | **`0` backslash / `265` forward-slash** | **100% Linux/cPanel POSIX safe** |
| **`assets/dist/` Size** | `2,162.5 KB` (`119` files) | **`1,221.1 KB` (`31` files)** | **`-941.4 KB` (`-43.5%`, `-88` files)** |
| **`inter-*` Fonts in `dist`** | `56` files (`872.0 KB`) | **`8` files (`216.1 KB`)** | **`-655.9 KB` (`-48` files)** |
| **`manrope-*` Fonts in `dist`** | `48` files (`376.5 KB`) | **`8` files (`127.7 KB`)** | **`-248.8 KB` (`-40` files)** |
| **Homepage Specimen Image** | `acesd-certificate.jpg` (`347.6 KB`) | **`acesd-certificate.webp` (`207.5 KB`)** | **`-140.1 KB` (`-40.3%`)** |
| **Vite Manifest** | `41.4 KB` | **`8.98 KB`** | **`-32.4 KB`** |

> Note: Development dependencies (`node_modules`: `80.24 MB`, `7,190` files), Git history (`.git`: `23.95 MB`, `2,397` files), and historical `original_certificate_v1_archive.html` (`597.0 KB`) remain intact in the working project and are strictly excluded from `ACESD-FINAL-RELEASE.zip`.

### Verified Remaining Static Images (All Required — 0 Unused)
| Path | Size | Usage |
|---|---:|---|
| `storage/certificate_templates/builtin_border.png` | `379.1 KB` | Official A4 certificate border |
| `assets/images/acesd-certificate.webp` | `207.5 KB` | Homepage specimen card (optimized from `347.6 KB` JPEG) |
| `storage/certificate_templates/builtin_header_logo.png` | `37.9 KB` | Official A4 certificate header logo |
| `assets/images/acesd-logo.jpg` | `14.5 KB` | Official fallback logo / favicon |
| `storage/certificate_templates/builtin_watermark.png` | `11.7 KB` | Official A4 certificate central watermark |

---

## 2. Removed Source Files (Recoverable Backup Saved Outside Package)

Backup location: `C:\Users\Lenovo\.gemini\antigravity\brain\4fba7696-bb73-45d4-b723-41b2181cf758\scratch\removed_backup\`

| Original Path | Size | Reason for Removal | Reference Audit Result | Action |
|---|---:|---|---|---|
| `admin/assets/fonts/MedievalSharp.ttf` | `146,116 B` (`142.7 KB`) | Exact SHA-256 duplicate of `assets/fonts/MedievalSharp.ttf` | `0` code references | Removed from source (backed up) |
| `assets/css/acesd-platform.css` | `0 B` | Empty zero-byte unused stylesheet | `0` code references | Removed from source (backed up) |
| `assets/js/platform.js` | `0 B` | Empty zero-byte unused script | `0` code references | Removed from source (backed up) |
| `assets/css/register.css` | `35,589 B` (`34.8 KB`) | Unused legacy stylesheet | `0` code references | Removed from source (backed up) |
| `assets/images/acesd-certificate.jpg` | `355,908 B` (`347.6 KB`) | Replaced by visually identical optimized `assets/images/acesd-certificate.webp` (`212,476 B`) | Referenced only in `includes/public_shell.php:89` (updated) | Replaced & backed up |

---

## 3. Excluded From Production ZIP Only (Kept in Development Source)

| Path / Pattern | Size / Impact | Reason Excluded from Production |
|---|---:|---|
| `storage/certificate_templates/original_certificate_v1_archive.html` | `597.0 KB` raw (`431.5 KB` compressed) | Historical v1 archive; `0` runtime PHP references |
| `assets/js/auth.js` | `3.6 KB` | Build-time Vite input bundled into `assets/dist/assets/authJs-*.js` |
| `assets/src/*` | Source CSS/JS | Compiled into `assets/dist/` |
| `node_modules/`, `.git/`, `package*.json`, `vite.config.js`, `scripts/` | Dev tooling | Not needed at runtime |
| `.env` | `1,438 B` | Secret configuration — **never packaged or modified** |
| `storage/logs/*`, `storage/logs/ratelimit/*` | `77.4 KB+` | Runtime logs & rate-limit state |
| `storage/private/deletion_backups/*`, `storage/private/certificate_assets/*`, `storage/private/payment_proofs/*` | Private runtime data | Preserved on live server; empty dirs + `.htaccess` + `.gitkeep` packaged |
| `uploads/*` | Business uploads | Preserved on live server; `.htaccess` packaged |
| `fix_reports.php`, `fix_reports2.php`, `test_connectivity.php`, `lint_final.ps1`, `create_release.ps1` | Dev scripts | Not needed at runtime |
| Audit/Report `.md` files (`CERTIFICATE_*`, `ACCOUNT_*`, `DELETE_*`, `DEPENDENCY_*`, `DASHBOARD_*`, `DIGITAL_*`, `PROJECT_*`, `FINAL_*`, `RESPONSIVE_*`, `SECURITY_*`, `DATABASE_*`, `EMERGENCY_*`, `CHANGELOG.md`, `README.md`, `CPANEL_*`, `FRONTEND_*`) | `~200 KB+` | Documentation excluded; only `PRODUCTION_DEPLOYMENT_GUIDE.md` retained in ZIP |

---

## 4. Font & Asset Optimization Summary

- **Inter & Manrope (`assets/src/css/admin.css`, `auth.css`, `frontend.css`):** Switched from full multi-script `@fontsource` imports (which bundled unused Cyrillic, Cyrillic-ext, Greek, Greek-ext, Vietnamese, and Latin-ext subsets) to `latin-*.css` only. Devanagari (Hindi/Marathi) already relies on system fonts, so zero visual regression.
- **Certificate Fonts Retained:** `assets/fonts/CormorantGaramond-BoldItalic.ttf` (`718.1 KB` raw / `210.9 KB` zip — approved student name font), `Almendra-BoldItalic.ttf` (`34.6 KB`), and `MedievalSharp.ttf` (`142.7 KB` — legacy v1 snapshot compatibility).
- **Certificate Template Artwork Retained:** `storage/certificate_templates/original_certificate.html` (`597.3 KB` raw / `431.7 KB` zip — actively used by `admin/certificates/asset.php` and `admin/certificates/template_actions.php`), `builtin_border.png` (`379.1 KB`, already more compact than GD level-9 recompression at `422.5 KB`), `builtin_header_logo.png` (`37.9 KB`), and `builtin_watermark.png` (`11.7 KB`).
- **Kept for Safety:** `assets/images/acesd-logo.jpg` (`14.5 KB`, fallback favicon/logo across public/admin/institute pages), `assets/js/image-preview.js` (`25 KB`, loaded directly by `admin/includes/head.php`), and all uploaded business files (`uploads/company/*`, `uploads/courses/thumbnails/*`, `storage/private/certificate_assets/*`).

---

## 6. Final Working-Project Cleanup Pass (2026-12-23)

All confirmed obsolete files below were backed up outside the project to `C:\Users\Lenovo\.gemini\antigravity\brain\4fba7696-bb73-45d4-b723-41b2181cf758\scratch\final_cleanup_backup\` and **permanently removed from the working project**.

### Before vs. After Working Project
- **Before final pass:** `9,948` total files (`116.05 MB`) | `359` non-`node_modules`/`.git` files (`11.84 MB`)
- **After final pass:** **`9,920` total files (`115.36 MB`)** | **`331` non-`node_modules`/`.git` files (`11.15 MB`)**
- **Final pass deleted:** **`28` files (`723,850 bytes` / `706.88 KB`)**
- **Combined across both cleanup passes:** **`33` working-project files removed** (`1,261,463 bytes` gross; `1,048,987 bytes` net after adding `212,476 B` `acesd-certificate.webp`) + `88` unused multi-script font files removed from `assets/dist/` (`-941.4 KB`).
- **Total images removed:** `1` (`assets/images/acesd-certificate.jpg`, replaced by visually identical `acesd-certificate.webp`; all `5` required static images preserved).
- **Production ZIP:** `ACESD-FINAL-RELEASE.zip` — `2.94 MiB` (`3.09 MB` dec / `3,085,527 B`, `287` entries, `0` backslashes; prior release was `4.49 MiB` / `382` entries).

| Deleted File Path (Final Pass) | Size | Reason for Deletion |
|---|---:|---|
| `storage/certificate_templates/original_certificate_v1_archive.html` | `611,284 B` | Historical v1 HTML archive; `0` runtime references (v1 defaults live in PHP) |
| `storage/logs/app.log` | `53,063 B` | Old local debug/error log (auto-recreated on error) |
| `storage/logs/mail_preview.log` | `26,457 B` | Old local mail preview log (`2026-12-14`) |
| `database/test_financial.sql` | `14,481 B` | Obsolete test fixture SQL (`0` runtime references) |
| `database/test_fixtures.sql` | `13,584 B` | Obsolete test fixture SQL (`0` runtime references) |
| `test_connectivity.php` | `2,027 B` | Obsolete one-time local DB check script (`0` references) |
| `lint_final.ps1` | `807 B` | Obsolete one-time PowerShell lint helper (`0` references) |
| `fix_reports2.php` | `795 B` | Obsolete one-time patch script (`0` references) |
| `fix_reports.php` | `727 B` | Obsolete one-time patch script (`0` references) |
| `storage/logs/ratelimit/*.json` (`19` files) | `625 B` | Stale temporary local rate-limit counters (auto-recreated) |

### Preserved for Safety
- `database/deduplicate_uploads.php` (`4,478 B`, maintenance CLI utility)
- `storage/private/deletion_backups/del_20261222_192107_institutes_7_01fbefb4672d.json` (`8,557 B`, encrypted recovery snapshot)
- All `5` required static images, all uploads, Director Signature, certificate fonts & `original_certificate.html`, `.htaccess` guards, `node_modules/`, `.git/`, `package*.json`, `vite.config.js`, `assets/src/`, `scripts/`, `docs/`, and `.env` (untouched).

---

## 5. Production ZIP Packaging Improvements (`create_release.ps1`)

- Switched from Windows `ZipFile::CreateFromDirectory` (which wrote `\` backslash entry names) to `.NET ZipArchive` with POSIX forward-slash `/` entry names for reliable extraction on Linux cPanel hosts.
- Added `verify/` directory (`verify/index.php`, `verify/.htaccess`), Migration `022`, and `assets/images/acesd-certificate.webp` to staging validation.
- Expanded exclusion & post-build leak checks for `.zip`, `original_certificate_v1_archive.html`, `assets/js/auth.js`, `test_*.php`, and all extra `.md` reports.
- Added `storage/logs/ratelimit` and `storage/private/deletion_backups` runtime directories with `.gitkeep`.
