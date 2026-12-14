# ASESD / ACESD Platform (Admin Panel, LMS Core & Backend Architecture)

A modular **Core PHP 8.2+ / PDO / MySQL 8+ & MariaDB 10.4+** Learning Management System and Certification Platform for managing institutional content, courses, modules, lessons, private learning resources, centers, student accounts, fail-closed orders/sandbox simulator, unified enrollments, learning progress, issued certificates, QR verification, and operational reporting.

Runs the complete **Integrated Public Website (`index.php`) + Admin Console + Backend LMS Services**, ready for controlled cPanel deployment and documented in [`docs/FRONTEND_INTEGRATION.md`](docs/FRONTEND_INTEGRATION.md).

---

## 1. Stack & Server Requirements

- **Backend:** Core PHP 8.2+ (verified on PHP `8.2.12`)
- **Database:** MySQL 8.0+ / MariaDB 10.4+ (verified on MariaDB `10.4.32`; `InnoDB`, `utf8mb4_unicode_ci`) via centralized **PDO** prepared statements
- **Frontend Assets:** Tailwind CSS v4 + `@tailwindcss/vite` + Vite + Vanilla JS + bundled WOFF2 fonts (`@fontsource/manrope`, `@fontsource/inter`, `@fortawesome/fontawesome-free`)
- **Production Runtime:** Standard Apache/cPanel PHP+MySQL hosting serving precompiled static assets from `assets/dist/` (**zero Node.js runtime needed on production servers**)
- **Required PHP Extensions:** `pdo`, `pdo_mysql`, `mbstring`, `fileinfo`, `json`, `session`, `openssl`

---

## 2. Architecture & Folder Structure

```text
acesd-project/
├── index.php                   # Integrated public homepage (Tailwind v4 + Vite + real DB/API)
├── student-login.php           # Dedicated public Student Login & Portal dashboard page
├── verify-certificate.php      # Dedicated public Certificate Verification UI page
├── .env.example                # Sanitized environment template (NEVER commit/deploy .env)
├── .htaccess                   # DirectoryIndex index.php index.html + security rules
├── api/lms.php                 # Headless JSON backend API for public & student portal
├── student_resource.php        # Protected private LMS file delivery (Auth + Enrollment + Byte-Range)
├── verify_certificate.php      # Preserved QR & manual certificate verification endpoint (HTML & JSON)
├── studentverification.php     # Preserved student verification portal (masked PII + HMAC photos)
├── student_photo.php           # HMAC-signed photo delivery (APP_KEY)
├── download_syllabus.php       # Course syllabus PDF downloader / printable HTML viewer
├── login.php / login_action.php / setup_admin.php
├── admin/                      # Preserved Admin Console + LMS / Commerce / Progress / Reports / Audit
│   ├── index.php               # Dashboard (real DB metrics; Sandbox vs Live revenue isolated)
│   ├── student-accounts/       # Web accounts listing, detail, 1:1 linking, status, safe recovery
│   ├── course-content/         # Course -> Modules -> Lessons -> Protected Resources builder
│   ├── enrollments/            # Unified `student_courses` manual/inquiry/order manager
│   ├── orders/                 # Immutable price-snapshot order detail & enrollment reconciliation
│   ├── payments/               # Transaction attempts log & TEST MODE Sandbox Workflow Tester
│   ├── progress/               # Student learning progress tracker & authorized overrides
│   ├── reports/                # 8 filtered datasets & formula-safe CSV exports
│   ├── settings/               # Runtime diagnostics & read-only administrator activity logs
│   ├── frontend/, courses/, centres/, students/, certificates/, ajax/
├── config/                     # env.php, app.php, paths.php, db.php, bootstrap.php
├── database/
│   ├── initializer.php         # Lock-protected DB, table & migration initializer (Modes A-D)
│   ├── migrate.php             # CLI migration runner for least-privilege production (Mode D)
│   ├── migrations.php          # Schema version tracker (`LATEST_SCHEMA_VERSION = 9`)
│   ├── migrations/             # 001..009 versioned additive migrations (28 tables)
│   ├── tables/                 # Modular schema builders incl. `import_batches.php` & `lms.php`
│   └── schema.sql              # Full database schema + compatibility triggers reference
├── functions/                  # Modular domain & security helpers
├── storage/private/resources/  # Protected opaque `.res` files (HTTP 403 via .htaccess)
├── docs/FRONTEND_INTEGRATION.md # Frontend integration specification (HTTP 403 via .htaccess)
├── assets/
│   ├── images/                 # Approved public branding & certificate specimen images
│   ├── src/css/public.css      # Integrated public homepage Tailwind v4 + custom styles
│   ├── src/js/public.js        # Public homepage interactivity + API/auth/inquiry/verify
│   ├── src/js/icons.js         # Lucide inline SVG icon definitions
│   └── src/ & assets/dist/     # Verification, Auth, Admin CSS/JS & compiled dist bundle
└── scripts/                    # sync-index-html.mjs & verify-build.mjs
```

---

## 3. Centralized `.env` Configuration & Fail-Closed Defaults

Copy `.env.example` to `.env` (prefer out-of-docroot `../.env.acesd` or `SetEnv ACESD_ENV_FILE /path/to/.env` on cPanel):

- **Database Modes:**
  - **Localhost XAMPP (Mode A):** `DB_AUTO_CREATE=true`, `DB_AUTO_MIGRATE=true`
  - **Shared Hosting Initial Setup (Mode B):** `DB_AUTO_CREATE=false`, `DB_AUTO_MIGRATE=true`
  - **Least-Privilege Production (Mode D):** `DB_AUTO_CREATE=false`, `DB_AUTO_MIGRATE=false` with runtime DB user granted `SELECT, INSERT, UPDATE, DELETE` (plus `TRIGGER` for schema/compatibility migrations via `php database/migrate.php` and `php database/migrate.php --verify` using `DB_INIT_USER`/`DB_INIT_PASS`).
- **Checkout & Sandbox Configuration:**
  ```env
  PAYMENT_MODE=test
  PAYMENT_CURRENCY=INR
  PAYMENT_TEST_ENABLED=true
  ```
  When `APP_ENV=production`, `config/env.php` **forces `PAYMENT_MODE=disabled` and `PAYMENT_TEST_ENABLED=false`**. Checkout fails closed until an approved real payment gateway is implemented.
- **Email Service Contract (`MAIL_DRIVER`):**
  - `disabled` *(default)*: safe no-op.
  - `local_log`: logs redacted delivery previews to `storage/logs/mail_preview.log` for local testing without contacting external student email addresses or exposing raw tokens.
  - `smtp`: requires real verified SMTP mail infrastructure before enabling email verification/recovery in production.
- **Private Storage Path (`PRIVATE_STORAGE_DIR`):**
  - Defaults to `storage/private/resources` (HTTP `403` blocked via `.htaccess`). On cPanel/VPS hosting, point `PRIVATE_STORAGE_DIR` outside `public_html` (e.g., `/home/cpaneluser/acesd_private_resources`).

---

## 4. Database Migrations, Backup & Recovery

- **Current Schema (`v9`):** `28` InnoDB tables, `319` columns (`001`–`009` migrations on fresh/upgraded original `abcoedtech_acesd`, including `courses.roadmap` & `courses.show_fees`; `316` columns when upgrading an existing v6 dev DB whose `schema_migrations` omits legacy log columns), plus `trg_courses_bi_compat` and `trg_courses_bu_compat` triggers for direct ACETECH writes.
- **Verify Schema & Triggers:** `php database/migrate.php --verify`
- **Backup Before Any Upgrade:**
  ```bash
  mysqldump -u <db_user> -p --single-transaction --routines --triggers <db_name> > backup_pre_upgrade.sql
  ```
- **Recovery:** MySQL/MariaDB DDL statements commit implicitly; if an upgrade fails mid-migration, restore from `backup_pre_upgrade.sql` rather than relying on DDL rollback.

---

## 5. Portable Tailwind CSS v4 & Vite Build Workflow

Node.js (`20+` LTS; verified on `v26.13.0` / `npm 11.20.0`) is required **only on your build workstation**:

1. **Never copy `node_modules/` across operating systems** (e.g., Windows -> Linux). Native `@tailwindcss/oxide` and `lightningcss` binaries are OS-specific. Always install freshly on the build machine:
   ```bash
   npm ci
   npm run build
   npm run verify:build
   ```
2. `vite build` writes cache-busted bundles into `assets/dist/` with relative `base: './'`, and `scripts/verify-build.mjs` checks every manifest file (`publicCss`, `publicJs`, `frontendCss`, `authCss`, `authJs`, `adminCss`, `adminJs`), WOFF2 fonts, and `index.php` asset loading.
3. Include `assets/dist/` in your deployment package; production servers run PHP/MySQL/Apache with zero Node.js dependency.

---

## 6. Deployment & Secret Rotation Procedure

- **Pre-Deploy Checklist:**
  - Set `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=error`, `SESSION_SECURE=true`, `APP_SETUP_ENABLED=false`, `APP_SETUP_SECRET=""`, `PAYMENT_MODE=disabled`, `PAYMENT_TEST_ENABLED=false`.
  - Verify `acesd.in` HTTPS is active before enabling HSTS (`Strict-Transport-Security` triggers automatically in `config/bootstrap.php` only on verified HTTPS production).
  - Restrict directory permissions (`0755` folders, `0644` files) and ensure `.env`, `storage/`, `docs/`, and `uploads/students/` return HTTP `403`.
- **Safe Secret Rotation Procedure (if an archive previously leaked `.env`):**
  1. Generate a new database user/password (`DB_PASS`) in cPanel/MySQL and update out-of-docroot `.env` immediately.
  2. Set `APP_SETUP_ENABLED=false` and clear `APP_SETUP_SECRET` (or rotate to a fresh 64-char hex value if setup is still pending).
  3. Rotate any future SMTP/payment provider credentials in `.env`.
  4. **Coordinated `APP_KEY` Rotation:** Changing `APP_KEY` changes `getMediaSigningKey()` used for HMAC-signed student verification photo URLs (`student_photo.php`). Coordinate `APP_KEY` rotation carefully (`php -r "echo bin2hex(random_bytes(32));"`) and note that previously cached verification links using `student_photo.php?token=...` will regenerate automatically on fresh page loads of `studentverification.php`.
- **Private Data Migration (Separate from Code ZIP):** Transfer live `uploads/` (`company/`, `hero/`, `gallery/`, `courses/`, `students/`) and `storage/private/resources/` securely over SFTP/SSH alongside your verified SQL dump. Never bundle private student data, `.env`, `storage/logs/`, or `node_modules/` inside release ZIPs.
