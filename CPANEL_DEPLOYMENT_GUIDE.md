# ACESD — cPanel Shared Hosting Production Deployment Guide

Complete step-by-step instructions to deploy `acesd-production-ready.zip` safely on standard Apache / PHP / MySQL cPanel shared hosting.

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

## 3. Create the cPanel MySQL Database
1. Open **cPanel** -> **MySQL Databases** (or **Manage My Databases**).
2. Under **Create New Database**, enter the database name (e.g. `acesdcpa_acesd_db`) and click **Create Database**.

## 4. Create the Database User
1. Scroll to **MySQL Users** -> **Add New User**.
2. Enter a dedicated least-privilege username (never `root`) and a strong randomly generated password (minimum 20 characters).
3. Click **Create User**.

## 5. Assign Database Privileges
1. Under **Add User to Database**, select the user and target database and click **Add**.
2. Grant runtime/migration privileges (`SELECT`, `INSERT`, `UPDATE`, `DELETE`, `CREATE`, `ALTER`, `INDEX`, `REFERENCES`) cleanly, or keep `DB_AUTO_MIGRATE=false` and run `php database/migrate.php` via SSH with separate `DB_INIT_USER` credentials. Click **Make Changes**.

## 6. Upload and Extract the Production ZIP
1. Open **cPanel** -> **File Manager**.
2. Upload `acesd-production-ready.zip` to a staging folder outside `public_html` (recommended) or into your target folder, then click **Extract**.
3. Move the contents inside extracted `acesd-project/` directly into the domain document root (`public_html/` or addon domain root) — ensure hidden files (`.htaccess`, `.env.example`, `uploads/.htaccess`, `storage/.htaccess`) are moved as well by enabling **Settings -> Show Hidden Files (dotfiles)** in File Manager.
4. Remove the uploaded ZIP archive after extraction so it is not publicly downloadable.

## 7. Configure the Document Root
1. In **cPanel** -> **Domains**, verify the domain points directly to the folder containing `index.php`, `syllabus.php`, `enroll.php`, and `.htaccess`.
2. Verify **cPanel -> Apache / Options** permits `.htaccess` overrides (`AllowOverride All` is standard on cPanel).

## 8. Create the Production `.env`
1. Copy `.env.example` to `.env` inside the project root (or store outside `public_html` as `../.env.acesd`, which `config/env.php` automatically resolves first!).
2. Configure production values:
   ```ini
   APP_NAME="ACESD Official Portal"
   APP_ENV=production
   APP_DEBUG=false
   APP_URL="https://acesd.in"
   APP_TIMEZONE=Asia/Kolkata

   DB_HOST=localhost
   DB_PORT=3306
   DB_NAME=your_cpanel_db_name
   DB_USER=your_cpanel_db_user
   DB_PASS="your_strong_db_password"
   DB_CHARSET=utf8mb4
   DB_AUTO_CREATE=false
   DB_AUTO_MIGRATE=false

   SESSION_SECURE=true
   SESSION_SAME_SITE=Lax
   LOG_LEVEL=error

   PAYMENT_MODE=disabled
   PAYMENT_CURRENCY=INR
   PAYMENT_TEST_ENABLED=false
   ```

## 9. Generate Secure Application Secrets
Run via SSH / cPanel Terminal (never reuse local dev secrets):
```bash
php -r "echo 'APP_KEY=' . bin2hex(random_bytes(32)) . PHP_EOL . 'APP_SETUP_SECRET=' . bin2hex(random_bytes(24)) . PHP_EOL;"
```
Paste both values into `.env`. Note: rotating `APP_KEY` invalidates existing signed student photo tokens cleanly (new page loads re-sign automatically) and resets active rate-limit buckets.

## 10. Import the Database or Run Migrations
- **Option A (cPanel phpMyAdmin Import — Recommended for Shared Hosting):**
  - Open **phpMyAdmin** -> select your database -> **Import** `database/schema.sql` (note: remove or comment `CREATE DATABASE` / `USE acesd_db;` lines if importing into a prefixed cPanel database!).
- **Option B (Existing v5 Database Upgrade):**
  - **First back up your database** via cPanel **Backup** or phpMyAdmin **Export**.
  - Either run `php database/migrate.php` over cPanel Terminal / SSH, or temporarily set `DB_AUTO_MIGRATE=true`, trigger one homepage load, then set `DB_AUTO_MIGRATE=false`.

## 11. Create the Initial Administrator Securely
1. Only when the `users` table has zero admin rows and `APP_SETUP_ENABLED=true`:
   - Navigate to `https://acesd.in/setup_admin.php`.
   - Enter Name, Admin Email, Strong Password (12+ chars), and your generated `APP_SETUP_SECRET`.
2. Existing production databases with an existing admin account do not need `setup_admin.php` (it stays automatically locked with `403`).

## 12. Disable Administrator Setup
Immediately after creating the primary admin account:
1. Edit `.env` and set:
   ```ini
   APP_SETUP_ENABLED=false
   APP_SETUP_SECRET=""
   ```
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

## 18. Smoke Test the Live Website
- Homepage (`/`): courses load dynamically, category filter works, hero counts reflect database records, newsletter form subscribes cleanly.
- Course syllabus (`/syllabus.php?id=<id>`): full syllabus displays, PDF/printable download opens cleanly, `Enroll Now` links to `/enroll.php?id=<id>`.
- Course enrollment (`/enroll.php?id=<id>`): submit test inquiry -> receive `APP-YYYY-NNNN` -> verify inside `/admin/students/inquiries.php`.
- Certificate verification (`/verify_certificate.php`): verify existing record.
- Admin login (`/login.php`): verify categories, courses, newsletter, and reports load cleanly.

## 19. Configure Backups & Log Retention
- Schedule cPanel **Backup Wizard / JetBackup** daily DB + `uploads/` + `storage/private/` snapshots stored off-server or outside `public_html`.
- `storage/logs/app.log` automatically rotates at 5 MB (`app.log.1`); periodically archive or purge logs older than 90 days. Rate-limit files self-clean opportunistically.
- Test database restoration cleanly in a staging DB using `mysqldump` / phpMyAdmin before upgrading production.

## 20. Troubleshooting Common Errors
- **503 Database Service Unavailable / Configuration Error:** Check `.env` exists and `DB_USER` / `DB_PASS` / `DB_NAME` match cPanel prefix; review `storage/logs/app.log`.
- **403 CSRF Token Expired:** Confirm `SESSION_SECURE=true` is only enabled when visiting via `https://` and PHP `session.save_path` is writable.
- **SMTP Delivery Fails:** Verify cPanel allows outbound TCP 587/465, check `MAIL_ENCRYPTION` matches port (`587->tls`, `465->ssl`), and confirm no cPanel SMTP restriction blocks external relays.
- **Broken Assets:** Confirm `assets/dist/.vite/manifest.json` and hashed `assets/dist/assets/*` were extracted intact (`APP_URL` must match actual domain/subfolder without trailing slash mismatch).

## 21. Rolling Back a Failed Deployment
1. Restore the previous docroot archive (excluding live `uploads/`, `.env`, `storage/private/`).
2. Restore the pre-deployment MySQL dump cleanly into your cPanel database.
3. Verify `/login.php`, `/`, and `/verify_certificate.php`.
