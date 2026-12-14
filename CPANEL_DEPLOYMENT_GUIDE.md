# ACESD — cPanel Shared Hosting Production Deployment Guide

Complete step-by-step instructions to deploy `ACESD-FINAL-RELEASE.zip` safely on standard Apache / PHP / MySQL cPanel shared hosting while preserving the live `abcoedtech_acesd` database and ACETECH integration.

---

## 1. Select the Correct PHP Version
1. Log in to **cPanel** -> **Select PHP Version** (or **MultiPHP Manager**).
2. Select **PHP 8.2** or **PHP 8.3** for the target domain (`acesd.in`).

## 2. Enable Required PHP Extensions
Ensure these extensions are checked/enabled in **Select PHP Version**:
- `pdo` and `pdo_mysql` (or `nd_pdo_mysql`)
- `openssl`
- `mbstring`
- `fileinfo`
- `json`
- `session`
- `curl`
- `gd`
- `zlib` / `zip`

## 3. Existing vs. New MySQL Database (`abcoedtech_acesd`)
- **Upgrading Existing Live ACESD + ACETECH Integration (Recommended Production Path):** Keep the existing live database **`abcoedtech_acesd`** intact! Do **NOT** delete `abcoedtech_acesd`, overwrite it with a local dev database, or import historical SQL backups over live records. Follow **Section 18** below to apply the additive v9 compatibility upgrade safely in place.
- **Fresh Clean Installation (Staging / Empty Environment Only):** Open **cPanel** -> **MySQL Databases**, create the target database, create a dedicated non-`root` MySQL user with a strong random password (20+ chars), and assign privileges below.

## 4. Database User & Coordinate ACETECH Credentials
- **Existing Live Deployment:** Preserve the existing database user/password used by ACETECH (`https://acetech.abcoedtech.org/`). Do **not** rotate shared MySQL credentials without updating ACETECH's database configuration during the same maintenance window.
- If using a separate dedicated ACESD DB user in **MySQL Databases**, ensure both ACESD and ACETECH connect to the single `abcoedtech_acesd` database.

## 5. Assign Database Privileges (Including `TRIGGER`)
1. Under **Add User to Database**, select the migration/setup user and `abcoedtech_acesd`, click **Add**, and grant:
   - Runtime privileges: `SELECT`, `INSERT`, `UPDATE`, `DELETE`
   - Migration / Upgrade privileges (via `DB_INIT_USER` or maintenance window user running `php database/migrate.php`): `SELECT`, `INSERT`, `UPDATE`, `DELETE`, `CREATE`, `ALTER`, `INDEX`, `REFERENCES`, **`TRIGGER`**
   *(Note: MySQL **`TRIGGER`** privilege is mandatory to install `trg_courses_bi_compat` and `trg_courses_bu_compat`, which keep direct ACETECH course writes compatible with the upgraded ACESD schema. On strict cPanel hosts that restrict `CREATE TRIGGER` or binary logging requires `log_bin_trust_function_creators`, ask hosting support before upgrading or verify via `php database/migrate.php --verify`.)*

## 6. Upload and Extract `ACESD-FINAL-RELEASE.zip`
1. Back up the current live `public_html` files and `uploads/` directory first.
2. Open **cPanel** -> **File Manager** and upload `ACESD-FINAL-RELEASE.zip` into a temporary folder outside `public_html`.
3. Extract `ACESD-FINAL-RELEASE.zip` cleanly. Do **NOT** overwrite existing production `.env`, live `uploads/students/`, historical course/company/certificate uploads, or `storage/private/resources/`!
4. Ensure hidden dotfiles (`.htaccess`, `.env.example`, `uploads/.htaccess`, `uploads/students/.htaccess`, `storage/.htaccess`, `storage/private/.htaccess`) are present (enable **Settings -> Show Hidden Files** in File Manager).
5. Delete the uploaded ZIP archive after extraction so no archive remains accessible inside `public_html`.

## 7. Configure the Document Root
1. In **cPanel** -> **Domains**, verify `acesd.in` points directly to the folder containing `index.php`, `verify_certificate.php`, `studentverification.php`, and `.htaccess`.
2. Verify Apache permits `.htaccess` overrides (`AllowOverride All` is standard on cPanel).

## 8. Create the Private Production `.env`
1. Copy `.env.example` to an out-of-docroot location such as `/home/<cpanel_user>/.env.acesd` (or `.env` in root if out-of-docroot is unavailable — `config/env.php` checks `ACESD_ENV_FILE`, then `../.env.acesd`, then `./.env`).
2. Configure production values (keeping real credentials private):
   ```ini
   APP_NAME="ACESD Official Portal"
   APP_ENV=production
   APP_DEBUG=false
   APP_URL="https://acesd.in"
   APP_TIMEZONE=Asia/Kolkata

   DB_HOST=localhost
   DB_PORT=3306
   DB_NAME=abcoedtech_acesd
   DB_USER=your_production_db_user
   DB_PASS="your_strong_db_password"
   DB_CHARSET=utf8mb4
   DB_AUTO_CREATE=false
   DB_AUTO_MIGRATE=false

   APP_SETUP_ENABLED=false
   APP_SETUP_SECRET=""

   SESSION_SECURE=true
   SESSION_SAME_SITE=Lax
   LOG_LEVEL=error

   PAYMENT_MODE=disabled
   PAYMENT_CURRENCY=INR
   PAYMENT_TEST_ENABLED=false
   ```

## 9. Generate `APP_KEY`
Run via SSH / cPanel Terminal (never reuse local dev secrets):
```bash
php -r "echo 'APP_KEY=' . bin2hex(random_bytes(32)) . PHP_EOL;"
```
Paste `APP_KEY` into `.env`. *(Note: rotating `APP_KEY` invalidates previously signed `student_photo.php?token=...` URLs cleanly; fresh page loads re-sign automatically.)*

## 10. Database Upgrade vs. Fresh Import
- **Upgrading Existing Live `abcoedtech_acesd` (Production Path):** Follow **Section 18** cleanly using `php database/migrate.php` and `php database/migrate.php --verify` during a coordinated maintenance window.
- **Fresh Clean Database (New Staging Environment Only):** Import `database/schema.sql` via phpMyAdmin (note triggers use `DELIMITER ;;`) or run `php database/migrate.php` against an empty database.

## 11. Administrator Account
- **Existing Live `abcoedtech_acesd`:** Original administrator account and password hash remain preserved intact; `setup_admin.php` remains automatically locked (`403`).
- **Fresh Empty Install Only:** Temporarily set `APP_SETUP_ENABLED=true` + generated `APP_SETUP_SECRET`, visit `https://acesd.in/setup_admin.php`, create the initial admin, then immediately set `APP_SETUP_ENABLED=false` and `APP_SETUP_SECRET=""` (`setup_admin.php` returns HTTP `403`).
2. Verify visiting `https://acesd.in/setup_admin.php` returns HTTP `403`.

## 13. Configure File Permissions
- Directories (`config/`, `functions/`, `includes/`, `database/`, `admin/`, `api/`, `storage/`, `uploads/`): `0755` (`storage/private/resources` `0750`).
- PHP / asset files: `0644`.
- `.env` (or `../.env.acesd`): `0640` (or `0600` under PHP-FPM/suPHP).

## 14. Configure SSL (HTTPS)
1. Enable **AutoSSL** / **Let's Encrypt** in cPanel -> **SSL/TLS Status**.
2. Enable **Force HTTPS Redirect** under **cPanel -> Domains** (or add an Apache HTTPS rewrite only after SSL is active).
3. Ensure `.env` has `APP_URL="https://acesd.in"` and `SESSION_SECURE=true`.

## 15. Configure Authenticated SMTP
1. Create a mailbox or SMTP relay (e.g. `noreply@acesd.in` via cPanel Email Accounts -> Connect Devices).
2. Populate `.env`:
   ```ini
   MAIL_DRIVER=smtp
   MAIL_HOST=mail.acesd.in
   MAIL_PORT=587
   MAIL_USERNAME="noreply@acesd.in"
   MAIL_PASSWORD="your_mailbox_password"
   MAIL_ENCRYPTION=tls
   MAIL_TIMEOUT=15
   MAIL_FROM_ADDRESS="noreply@acesd.in"
   MAIL_FROM_NAME="ACESD Portal"
   ```
   *(Use port `465` with `MAIL_ENCRYPTION=ssl` if required by your host.)*

## 16. Configure PHP Upload Limits
In **cPanel -> MultiPHP INI Editor**:
- `upload_max_filesize = 64M` (supports 50 MB LMS resources, 10 MB syllabus PDFs, 2–5 MB images)
- `post_max_size = 64M`
- `max_execution_time = 120`
- `display_errors = Off`
- `log_errors = On`

## 17. Verify Protected Directories
Request these URLs in a browser/curl — ALL MUST return HTTP `403`:
- `https://acesd.in/.env`
- `https://acesd.in/includes/public_shell.php`
- `https://acesd.in/config/bootstrap.php`
- `https://acesd.in/database/migrations.php`
- `https://acesd.in/storage/logs/app.log`
- `https://acesd.in/uploads/students/.htaccess`

## 18. Upgrading Existing Live `abcoedtech_acesd` Database (Zero Data Loss)
Do **NOT** overwrite `abcoedtech_acesd` with an empty local database or re-import historical SQL dumps over live production data. Follow this exact maintenance sequence:

1. **Take Safety Backups First**:
   - Export a complete live dump (`mysqldump` / cPanel Backup / phpMyAdmin Export with routines & triggers) of `abcoedtech_acesd`.
   - Archive the existing live ACESD PHP files and existing `uploads/` + certificate assets outside `public_html`.
2. **Pre-Migration Checks in phpMyAdmin / MySQL**:
   - Verify database free quota/disk space in cPanel.
   - Verify user grants (`SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, TRIGGER`).
   - Record baseline counts: `students`, `student_courses`, `courses`, `certificates`, `certificate_courses`, `users`, and `schema_migrations`.
3. **Maintenance Window**:
   - Pause ACETECH enrollments/transfers and ACESD admin writes briefly during the upgrade window.
4. **Apply the Additive Compatibility Upgrade**:
   - **With cPanel Terminal / SSH**:
     ```bash
     ACESD_ENV_FILE=/home/<cpanel_user>/.env.acesd php /home/<cpanel_user>/public_html/database/migrate.php
     ```
   - **Without SSH / Terminal (cPanel Shared Hosting Safe Alternative)**:
     Configure a temporary **one-time cPanel Cron Job** running `php /home/<cpanel_user>/public_html/database/migrate.php` once, inspect its completion output/email (`Missing tables: 0 | Schema version: 9 | Triggers: OK`), and **delete the cron job immediately afterwards**. Do **NOT** create any public HTTP migration script.
5. **Verify Migration Postconditions**:
   - Confirm `schema_migrations` still preserves original legacy row(s) (`id=1`) plus version rows `1..9`.
   - Confirm historical counts (`students`, `courses`, `certificates`, `student_courses`, `certificate_courses`, `users`) match pre-migration counts identically and legacy columns (`students` 36 cols, `courses.students`, `courses.roadmap`, `courses.show_fees`, `student_courses.enrolled_at`, `certificates.course_id`, `import_batches`, `hero_section.btn_text`/`btn_link`) exist.
   - Confirm `trg_courses_bi_compat` and `trg_courses_bu_compat` exist on `courses` (`SHOW TRIGGERS LIKE 'courses'`). (If shared hosting lacks `TRIGGER` privilege, PHP fallback hydration keeps `courses` readable; plan MySQL `TRIGGER` privilege for seamless direct ACETECH course creation.)

## 19. Migrating Original Uploaded Assets Safely
Database upgrades preserve filename references only; image/PDF binaries must be copied from the existing live server:
1. Preserve `uploads/students/` (including historical filenames containing spaces), course thumbnails, syllabus PDFs, company logo, and certificate template/signature assets under the private/uploaded paths without overwriting existing historical files.
2. Keep `uploads/students/.htaccess` and `storage/.htaccess` intact so private student photos are served only through signed `student_photo.php` URLs or admin `admin/students/photo.php`.

## 20. Post-Deployment Smoke & ACETECH Verification
- **Homepage (`/`)**: Courses load dynamically, category filter works, hero counts reflect database records, newsletter form subscribes cleanly.
- **Course Syllabus & Online Enrollment (`/syllabus.php`, `/enroll.php`)**: Full syllabus opens, online inquiry returns `APP-YYYY-NNNN` and appears in `/admin/students/inquiries.php`.
- **Certificate Verification (`/verify_certificate.php`, `/studentverification.php`)**: Verify existing historical certificates, QR verification links, and invalid/revoked states without exposing private student Aadhaar/family fields.
- **Admin Login (`/login.php`)**: Log in using original administrator credentials, inspect Students (including ACETECH fields like Batch/CID), Courses, Certificates, Reports, and Settings (`PAYMENT_MODE=disabled`).
- **Authorized ACETECH Transfer Smoke Test**: Save a disposable test enrollment in ACETECH (`https://acetech.abcoedtech.org/`), verify the new/updated row arrives in `abcoedtech_acesd.students`, `courses`, and `student_courses` with `source_system='ACETECH'`, verify it renders in ACESD Admin Panel and can be certified, then clean up only the disposable test record if appropriate.

## 21. Configure Backups & Log Retention
- Schedule cPanel **Backup Wizard / JetBackup** daily DB + `uploads/` + `storage/private/` snapshots stored off-server or outside `public_html`.
- `storage/logs/app.log` automatically rotates at 5 MB (`app.log.1`); periodically archive or purge logs older than 90 days. Rate-limit files self-clean opportunistically.
- Always test database restoration in an isolated staging database before touching production.

## 22. Troubleshooting Common Errors
- **503 Database Service Unavailable / Configuration Error:** Check `.env` exists (`.env.acesd` or docroot `.env`) and `DB_USER` / `DB_PASS` / `DB_NAME` match cPanel credentials (`APP_ENV=production` rejects `root` or empty password); review `storage/logs/app.log`.
- **403 CSRF Token Expired:** Confirm `SESSION_SECURE=true` is only enabled when visiting via `https://` and PHP `session.save_path` is writable.
- **SMTP Delivery Fails:** Verify cPanel allows outbound TCP 587/465, check `MAIL_ENCRYPTION` matches port (`587->tls`, `465->ssl`), and confirm no cPanel SMTP restriction blocks external relays.
- **Broken Assets:** Confirm `assets/dist/.vite/manifest.json` and hashed `assets/dist/assets/*` were extracted intact (`APP_URL` must match actual domain without trailing slash).
- **Triggers Missing (`logAppError` warning):** Grant MySQL `TRIGGER` privilege to the DB user and re-run `php database/migrate.php`.

## 23. Comprehensive Rollback Procedure
- **Failed Database Migration (Before App Cutover):** Keep old live ACESD code offline; if partial DDL occurred, restore the fresh pre-migration dump into a clean DB swap (`abcoedtech_acesd`), verify row counts match pre-migration baseline, and keep writes paused until verified.
- **Failed Application Deployment (Safe Additive Schema Already Applied):** Restore the previous ACESD PHP docroot files while preserving `.env`, `uploads/`, and `storage/private/`. Because Migration `009` is strictly additive and preserves all 12 original tables and columns, the original ACESD & ACETECH code can resume while investigating—**never** blindly overwrite newer post-backup DB records.
- **ACETECH Transfer Failure:** Check `abcoedtech_acesd` MySQL user grants, `courses` defaults/triggers, and `students` unique constraints (`student_id`, `uniq_source_student`); verify original credentials used by ACETECH `acesd_config.php` were not altered.
- **Admin Login / Certificate Generation / Verification Failure:** Check `storage/logs/app.log`, verify `.env` `APP_KEY` and DB connectivity, verify original `users`, `certificates`, and `certificate_courses` records remain untouched, and roll back PHP files if an application regression occurred.
- **Missing Uploaded Assets:** Restore missing files cleanly from the pre-deployment `uploads/` archive without overwriting newly uploaded files.
- **Post-Backup Record Reconciliation (Only if DB Rollback Necessary):** Export diff rows inserted after the backup timestamp (`students`, `student_courses`, `certificates`, `courses`, `orders`, `student_inquiries`) before restoring the pre-migration snapshot, then replay reconciled records in transaction-safe order.
