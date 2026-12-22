# ACESD Emergency Main Administrator Recovery Guide

Because ACESD intentionally **does not expose any public Forgot Username, Forgot Password, or Password Reset endpoints** on its admin login page, recovery for a locked-out highest-privileged administrator is strictly limited to the **authorized hosting owner via SSH / CLI access**.

## Security Guarantees

- No public emergency reset URL exists.
- No hardcoded master passwords, universal recovery tokens, or login bypasses exist.
- `setup_admin.php` remains permanently locked once an administrator account exists.
- No `.env` changes are required.
- Temporary passwords are generated with PHP's CSPRNG (`random_int()`), printed **once** to the operator's terminal, hashed with Argon2id (or `PASSWORD_DEFAULT` when Argon2id is unavailable), and **never logged**.
- Existing active sessions are immediately invalidated via `session_version`.
- The administrator is **forced to set a new personal password (minimum 15 characters)** on the very next login before accessing any dashboard page.

## Procedure (SSH / Server Terminal Only)

1. Connect to your hosting server via SSH (or cPanel Terminal) and navigate to the ACESD application root directory.

2. List existing administrator accounts:
   ```bash
   php scripts/emergency_admin_recovery.php --list
   ```

3. Issue a one-time 20-character temporary password for the target account:
   ```bash
   php scripts/emergency_admin_recovery.php --reset=<username-or-email> --confirm=YES
   ```

4. Copy the temporary password displayed in the terminal (and clear your terminal scrollback/history).

5. Visit `/login.php`, sign in with the displayed **Username** and **Temporary Password**.

6. You will automatically be redirected to `/admin/change-password.php` to set a new personal password (minimum 15 characters; passphrases encouraged). Direct URL navigation to any other admin page is blocked server-side until completed.

## Deployment Note

The `scripts/emergency_admin_recovery.php` file is CLI-only (it returns HTTP `403` if ever requested over a web server). For maximum hygiene, store and invoke it outside the public web root or upload it temporarily only during an authorized recovery event, then remove it after completion.
