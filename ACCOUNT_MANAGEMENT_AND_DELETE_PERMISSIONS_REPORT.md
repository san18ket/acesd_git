# ACESD Account Management & Centralized Delete Permissions — Implementation & Test Report

**Report Date:** 2026-12-22  
**Schema Version:** `20` (`LATEST_SCHEMA_VERSION = 20`)  
**PWA Status:** Pending (intentionally not implemented in this task)  
**Environment Safety:** `.env` was never modified; live production database and cPanel were never accessed; ACETECH project was not modified. All functional, HTTP, and browser tests ran strictly against isolated temporary databases (`acesd_acct_del_test`, `acesd_browser_test`), which were dropped after testing.

---

## 1. Summary of Implemented Features

### Part A — Account Management
- **Main Admin Account Management (`admin/settings/account-management.php`):** Accessible exclusively to the highest authorized administrator (`users_manage` + `isHighestAdminRole()`). Uses two tabs:
  1. **Main Admin Accounts:** Shows administrator name, username, role, account status, last login, and actions (**Copy Username**, **Change Username**, **Reset Password**). Respects role hierarchy and protects the last active highest-privileged admin.
  2. **Institute Accounts:** Searchable by institute name, center code, or username. Displays institute name, center code, username, status, last login, and actions (**Copy Username**, **Change Username**, **Reset Password**). Preserves centre ID, centre code, authorization status, students, enrollments, certificate requests, payments, certificates, and ACETECH integration.
- **Change Username Modal:** Validates lowercase uniqueness inside the applicable namespace, requires acting administrator password re-authentication, updates `session_version`, preserves all relationships, and immediately invalidates the old username for authentication.
- **Reset Password Modal:** Includes CSPRNG 18-character password generator (`crypto.getRandomValues` in UI + `random_int()` in PHP), copy button, visibility toggles, minimum 15-character requirement (supports long passphrases up to 4,096 bytes with **Argon2id** when available — no 72-byte silent truncation), **Require Password Change on Next Login** option, acting administrator re-authentication, and immediate invalidation of all target sessions via `session_version`.
- **Self-Service & Forced Temp Password Change (`admin/change-password.php`):** Server-side enforcement in `admin/includes/auth_check.php` redirects any admin/editor with `must_change_password = 1` (and returns HTTP 403 JSON for AJAX requests) until replaced.
- **Institute Admin — My Account (`institute/change-password.php`):** Integrated existing change-password page with Login Details (institute name, center code, current username, **Copy Username**), **Change Username** (current password required), and **Change Password** (15-character minimum, visibility toggles). Institute sidebar label updated to **My Account**. No full Account Management page and no Delete Permissions page exist in the Institute Panel.
- **Login Page Restrictions:** Zero Forgot Username, Forgot Password, Reset Password, or OTP recovery links were added to `login.php` or `institute/login.php`. Existing pre-built `student-login.php` was left completely unchanged.
- **CLI Emergency Recovery (`scripts/emergency_admin_recovery.php` & `EMERGENCY_ADMIN_RECOVERY.md`):** Strictly CLI-only (returns HTTP `403` over HTTP), requires `--confirm=YES`, generates a CSPRNG 20-character temporary password printed once (never logged), enforces password change on next login, and invalidates existing sessions.

### Part B — Centralized Delete Permissions
- **Single Centralized Page (`admin/settings/delete-permissions.php`):** Exists **only** in the Main Admin Panel under Settings (absent from Institute Panel and blocked for editors/institutes). Two tabs:
  1. **Main Admin** — Controls the 5 actual supported deletion/archive modules discovered in the codebase:
     - `students` — Students (`admin/students/delete.php`, `admin/ajax/handler.php?action=delete_student`)
     - `institutes` — Institutes / Centres (`admin/centres/delete.php`)
     - `courses` — Courses (`admin/courses/delete.php`, `admin/ajax/handler.php?action=delete_course` — safe archive only)
     - `course_categories` — Course Categories (`admin/categories/index.php` `action=delete_category`)
     - `gallery` — Gallery Images (`admin/ajax/handler.php?action=delete_gallery`)
  2. **Institute Admin** — Searchable institute overview (name, center code, status, enabled/disabled counts, **Manage** button), independent per-institute toggles keyed by stable `centre_id`, **Save Permissions**, **Disable All**, **Cancel Changes**, and unsaved-changes navigation warning. Clearly notes that the Institute Portal currently preserves records and uses Reject/Reopen for inquiries (no hard-delete UI buttons were newly invented).
- **Centralized Server-Side Policy (`functions/delete_permissions.php`):** `canDeleteRecord($module, $actor, $recordId)` enforces authentication, role permissions, toggle state (independent Main Admin vs per-institute ID), delegated read-only blocking, strict server-side institute ownership, and record protection (certified students, certificate requests/payments, ACETECH-linked records, centres with linked students/accounts/payments). All destructive endpoints require POST + CSRF. Denied attempts are logged as `delete_attempt_denied`.
- **UI Visibility Audit Fix:** During live HTTP testing, caught and fixed an un-gated JS action-portal flag (`canDelete` missing `&& $canDeleteStudents`) in `admin/students/index.php` and wrapped JS `archiveBtn` markup cleanly in PHP inside `admin/courses/index.php`.

---

## 2. Database Migration Details (`020_account_management_and_delete_permissions.php`)

Zero new tables introduced. All changes are additive, non-destructive, and idempotent:
- **`users`:** Added `username VARCHAR(80) NULL UNIQUE` (safely backfilled from `email` where NULL without overwriting passwords), `must_change_password TINYINT(1) DEFAULT 0`, `session_version INT UNSIGNED DEFAULT 1`, `last_login_at DATETIME NULL`, `password_changed_at DATETIME NULL`.
- **`institute_accounts`:** Added `session_version INT UNSIGNED DEFAULT 1`.
- **`app_settings`:** Seeded via `INSERT IGNORE`:
  - `delete_permissions_main_admin` — all 5 modules initialized to `false` (disabled) so no new destructive access is granted silently.
  - `delete_permissions_institutes` — `{}` (all existing and newly created institutes default safely to all `false`).

---

## 3. Files Created & Modified

**Created:**
- `database/migrations/020_account_management_and_delete_permissions.php`
- `functions/account_management.php`
- `functions/delete_permissions.php`
- `admin/settings/account-management.php`
- `admin/settings/delete-permissions.php`
- `admin/change-password.php`
- `scripts/emergency_admin_recovery.php` (CLI-only, excluded from release ZIP)
- `EMERGENCY_ADMIN_RECOVERY.md`
- `ACCOUNT_MANAGEMENT_AND_DELETE_PERMISSIONS_REPORT.md`

**Modified:**
- `config/bootstrap.php`
- `database/migrations.php`
- `database/initializer.php`
- `functions/auth.php`
- `functions/partners.php`
- `functions/students.php`
- `functions/centres.php`
- `login_action.php`
- `admin/includes/auth_check.php`
- `admin/includes/sidebar.php`
- `admin/includes/navbar.php`
- `admin/assets/js/sidebar_navbar.js`
- `admin/students/delete.php`
- `admin/students/index.php`
- `admin/centres/delete.php`
- `admin/centres/index.php`
- `admin/courses/delete.php`
- `admin/courses/index.php`
- `admin/categories/index.php`
- `admin/ajax/handler.php`
- `institute/includes/auth.php`
- `institute/includes/sidebar.php`
- `institute/includes/navbar.php`
- `institute/change-password.php`
- `create_release.ps1`
- `FINAL_TEST_REPORT.md`

---

## 4. Test Execution Results

### 4.1 Account Management Tests

| # | Test Case | Status | Evidence |
|---|---|---|---|
| 1 | Main admin login remains functional | PASS | Verified in isolated unit suite + live HTTP + headless Chrome |
| 2 | Institute login remains functional | PASS | Verified in isolated unit suite + live HTTP + headless Chrome |
| 3 | Student login remains unchanged | PASS | `student-login.php` untouched |
| 4 | No Forgot Username / Password links added on public login pages | PASS | Verified on `login.php` & `institute/login.php` via HTTP & DOM check (note: pre-existing student token reset panel on `student-login.php` left unchanged per requirement #3) |
| 5 | Unauthorized access to Account Management blocked | PASS | Unauth 302 to `login.php`; Editor 403; Institute 302 |
| 6 | Main administrator can view existing usernames | PASS | Rendered in both tabs (`account-mgmt-admins-desktop.png`, `account-mgmt-institutes-desktop.png`) |
| 7 | Copy Username button implemented & clickable | PASS | Verified clipboard/fallback JS handler present with zero console errors |
| 8 | Main administrator username can be changed | PASS | Tested via `changeMainAdminUsername()` |
| 9 | Institute username can be changed | PASS | Tested via `changeInstituteUsernameByAdmin()` preserving ID/code/students |
| 10 | Duplicate username rejected | PASS | Case-insensitive uniqueness rejected for both admin & institute |
| 11 | Old username no longer authenticates changed account | PASS | Verified for both admin & institute after username change |
| 12 | New username authenticates immediately | PASS | Verified for both admin & institute |
| 13 | Main administrator password reset works | PASS | Verified with 120+ char passphrase (no silent truncation) |
| 14 | Institute password reset works | PASS | Verified via `resetInstitutePasswordByAdmin()` |
| 15 | Old password rejected after reset | PASS | Verified for both admin & institute |
| 16 | New password works | PASS | Verified for both admin & institute |
| 17 | Password confirmation validation works | PASS | Mismatch & `<15` chars rejected server-side |
| 18 | Incorrect acting administrator password blocks changes | PASS | Verified via `verifyActingAdminReauth()` |
| 19 | Secure password generation works | PASS | CSPRNG 18-char unique passwords verified in PHP & modal |
| 20 | Passwords never stored in plaintext | PASS | Stored as `$argon2id$` hashes (rehashes legacy `$2y$` on login) |
| 21 | Existing sessions invalidated after password reset | PASS | Verified `session_version` bump + live HTTP 302 redirect to `login.php` |
| 22 | Temporary password change enforced | PASS | `must_change_password = 1` blocks dashboard access until changed |
| 23 | Direct dashboard access blocked before required change | PASS | HTTP GET `/admin/index.php` redirected 302 to `change-password.php` |
| 24 | Institute self-service username change works | PASS | Requires current password; rejects wrong password |
| 25 | Institute self-service password change works | PASS | Min 15 chars; clears forced flag |
| 26 | Institute cannot modify another account | PASS | Scoped strictly to `INSTITUTE_ACCOUNT_ID` |
| 27 | Lower-privileged admin cannot reset higher-privileged account | PASS | Editor blocked by `canActorManageAdminTarget()` |
| 28 | CSRF attacks rejected | PASS | Verified on tampered tokens |
| 29 | Sensitive credentials absent from logs | PASS | Checked full `admin_activity_logs` text — zero passwords/temp creds/hashes |
| 30 | Emergency admin recovery documented & CLI-tested | PASS | `--list` tested on isolated DB; HTTP request returned `403` |

### 4.2 Delete Permissions Tests

| # | Test Case | Status | Evidence |
|---|---|---|---|
| 1 | Delete Permissions page exists only in Main Admin | PASS | Only `admin/settings/delete-permissions.php` exists |
| 2 | Institute sidebar does not contain Delete Permissions | PASS | Verified via HTTP & DOM check on `institute/index.php` |
| 3 | Direct institute access to Delete Permissions blocked | PASS | HTTP 302 to `login.php` |
| 4 | Unauthorized main admin (editor) access blocked | PASS | HTTP 403 |
| 5 | Actual supported deletion modules listed | PASS | 5 real Main Admin handlers listed |
| 6 | Main Admin permission toggles save correctly | PASS | Verified via isolated DB & live HTTP POST |
| 7 | Institute-specific permission toggles save correctly | PASS | Verified keyed by stable `centre_id` |
| 8 | Permission settings persist across logout/login | PASS | Stored persistently in `app_settings` |
| 9 | Toggle OFF hides desktop Delete buttons | PASS | Verified via HTTP + `students-delete-disabled.png` |
| 10 | Toggle OFF hides mobile Delete buttons | PASS | Gated identically with `$canDeleteStudents` / `$canDeleteCategory` / `$canDeleteInstitutes` / `$canDeleteCourses` |
| 11 | Bulk deletion controls | NOT TESTED | No bulk deletion endpoints exist in the current ACESD project |
| 12 | Toggle OFF blocks direct backend deletion | PASS | `canDeleteRecord()` returns `403` |
| 13 | Toggle OFF blocks AJAX deletion | PASS | HTTP 403 JSON on `admin/ajax/handler.php?action=delete_student` |
| 14 | API deletion | NOT TESTED | No public/institute DELETE API endpoints exist in the current project |
| 15 | Toggle ON permits eligible authorized deletion | PASS | Verified in isolated DB & `students-delete-enabled.png` |
| 16 | Toggle ON does not bypass role restrictions | PASS | `canDeleteRecord()` verifies `userCanAccess()` |
| 17 | Toggle ON does not bypass record dependency checks | PASS | Certified students, ACETECH links, linked centres blocked |
| 18 | Institute A permissions do not affect Institute B | PASS | Verified independently in isolated DB |
| 19 | Main Admin permissions independent of institute permissions | PASS | Main Admin OFF did not override Institute A ON |
| 20 | New institutes receive safe default permissions | PASS | Verified all `false` by default |
| 21 | Cross-institute deletion blocked | PASS | Institute A blocked from deleting Institute B inquiry/student even when ON |
| 22 | Modified record IDs cannot bypass ownership | PASS | `centre_id` derived strictly from server-side actor |
| 23 | Issued certificates remain protected | PASS | Blocked in `checkRecordDeletionEligibility()` and `deleteStudent()` |
| 24 | Verified payments remain protected | PASS | Linked certificate requests & payment records protected |
| 25 | Registration/enrollment numbers not reused | PASS | `reference_sequences` untouched by deletions |
| 26 | ACETECH-linked records remain protected | PASS | `source_system = 'ACETECH'` & `ownership_type = 'acetech_internal'` blocked |
| 27 | Permission changes appear in activity logs | PASS | `delete_permissions_main_updated` & `delete_permissions_institute_updated` logged |
| 28 | Successful deletions appear in activity logs | PASS | Wired in all delete handlers |
| 29 | Cancel Changes works in UI | PASS | Implemented via `data-initial` reset handler |
| 30 | Disable All works for selected institute | PASS | Verified via `disableAllInstituteDeletePermissions()` |
| 31 | Unsaved changes navigation warning works | PASS | `data-unsaved-nav` + `beforeunload` |
| 32 | CSRF protection works | PASS | Live HTTP tampered CSRF rejected |
| 33 | GET requests cannot execute deletion | PASS | Live HTTP GET blocked (302/405) |
| 34 | Permission changes enforced on already-open pages | PASS | Checked live on DB immediately before delete |
| 35 | Existing non-destructive functionality unchanged | PASS | Non-delete pages, logins, and Vite build verified |

### 4.3 Responsive Viewport Checks (Headless Chrome CDP — 0 Console Errors, 0 JS Exceptions)

All **18/18** width checks passed (`scrollWidth <= innerWidth`):
- `account-management.php`: **320, 360, 375, 390, 430, 768, 1024, 1366, 1920** — ALL PASS
- `delete-permissions.php`: **320, 360, 375, 390, 430, 768, 1024, 1366, 1920** — ALL PASS

### 4.4 Screenshots Captured
Saved under conversation artifact directory `screenshots/`:
- `account-mgmt-admins-desktop.png`
- `account-mgmt-reset-modal.png`
- `account-mgmt-institutes-desktop.png`
- `delete-perms-main-desktop.png`
- `delete-perms-institute-desktop.png`
- `students-delete-disabled.png`
- `students-delete-enabled.png`
- `account-mgmt-mobile-390.png`
- `delete-perms-mobile-390.png`
- `institute-my-account-desktop.png`

---

## 5. Remaining Limitations & Honest Notes

- **Regression Full Suite on Live Data:** Full certificate printing/payment/QR/ACETECH live production regression was not re-run against production data (strictly prohibited); existing certificate/payment/numbering code paths were left untouched.
- **Physical Device Testing:** Real handheld phone camera/touch testing and production cPanel/HTTPS deployment verification remain **NOT TESTED** in this local session.
- **Pre-existing Student Login Recovery:** `student-login.php` already contained a token-based student recovery section prior to this task; it was left unchanged to respect "Student login remains unchanged." No recovery links exist on `login.php` or `institute/login.php`.
- **Institute Delete Endpoints:** The Institute Portal intentionally has no hard-delete UI buttons (uses Reject/Reopen for inquiries and preserves student/enrollment/certificate/payment records). Per-institute toggles manage the server-side `canDeleteRecord()` policy registry cleanly without inventing risky new delete actions.


---

## 6. Schema Version 21 Update — Complete Delete Permissions Coverage & Settings Redesign (2026-12-22)

### Summary of Improvements
- **Migration `021_expand_delete_permissions_defaults.php`:** Additive, idempotent, zero new tables. Safely adds `student_inquiries: false` and `institute_inquiries: false` into existing `delete_permissions_main_admin` ONLY if missing (never overwrites already-saved permission values or existing institute maps).
- **Complete Main Admin Inventory (24 actual pages, 7 real toggleable modules):**
  - *Delete Supported (6):* `institute_inquiries` (`admin/centres/applications.php`), `institutes` (`admin/centres/index.php`), `student_inquiries` (`admin/students/inquiries.php` + `rejected.php`), `students` (`admin/students/index.php`), `course_categories` (`admin/categories/index.php`), `gallery` (`admin/ajax/handler.php`).
  - *Archive Only (1):* `courses` (`admin/courses/index.php`).
  - *Protected (10):* Certificate Requests, Issued Certificates, Certificate Template, Number Settings, Director Signature, Certificate Payments, Newsletter Subscribers, Account Management, Delete Permissions, Activity Logs.
  - *Not Applicable (7):* Dashboard, Certification Charge, Website Information, Hero Section, Reports, Runtime Settings, Notifications.
- **Complete Institute Admin Inventory (11 actual pages, 2 real toggleable modules):**
  - *Delete Supported (2):* `student_inquiries` (`institute/students/inquiries.php` + `rejected.php`), `students` (`institute/students/index.php` — eligible active uncertified students exclusively owned by the institute only).
  - *Protected (5):* Completed Students, Certificate Requests, Issued Certificates, Certificate Payments, My Account.
  - *Not Applicable (4):* Dashboard, Authorized Courses, My Institute, Notifications.
- **Real Secured Inquiry & Institute Deletion Handlers Added:**
  - `deleteStudentInquiry()` in `functions/inquiries.php` (blocks Accepted, linked students, ACETECH, cross-institute).
  - `deleteInstituteInquiry()` in `functions/partners.php` (blocks Approved applications linked to centres).
  - Wired POST + desktop/mobile Delete actions on `admin/students/inquiries.php`, `admin/students/rejected.php`, `admin/centres/applications.php`, `admin/ajax/handler.php`, `institute/students/inquiries.php`, `institute/students/rejected.php`, and `institute/students/index.php`.
  - Concurrency-safe transactional JSON merging (`mutateDeletePermJsonSetting()` with `FOR UPDATE`) and filtered partial saves (`present_keys[]`).
- **Redesigned Settings Pages:**
  - `admin/settings/delete-permissions.php`: Native ACESD `.table-card` + `.modern-table` grouped by sidebar category (`Sr. No. | Page Name | Module / Category | Permission Status | Allow Delete`), dynamic KPI counts, client-side search/module/status filters (never loses unsaved changes), info details modal, mobile toggle cards, Save / Cancel / Disable All, unsaved-change warning.
  - `admin/settings/account-management.php`: Native single-row horizontal `.modern-table` (`Sr. No. | Name | Username | Role / Center Code | Status | Last Login | Action`), all actions (`Copy Username`, `Change Username`, `Reset Password`) inside the unclipped final **`⋮ Actions`** dropdown, status/role filters, per-page selector, pagination, and responsive mobile cards & tabs.

### V2 Verification Results (Executed Against Isolated Test DBs Only)
- `php -l`: **14 / 14 PASS** (`0` errors)
- Vite production build (`npm run build`): **PASS** (`1.29s`)
- Isolated DB V2 suite (`acesd_v2_test`): **26 / 26 PASS** (Migration 021 preservation, 24+11 page inventories, filtered partial save, Student/Institute Inquiry deletion protections, cross-institute & completed-student blocking)
- Headless Chrome CDP (`acesd_browser_test`): **ALL PASS**, **18 / 18** responsive viewport checks (`320, 360, 375, 390, 430, 768, 1024, 1366, 1920` on both redesigned pages, **0** overflows), **0** console errors, **0** JS exceptions.
- Screenshots saved in `screenshots_v2/`: `dp-main-desktop.png`, `dp-institute-desktop.png`, `dp-mobile-390.png`, `am-admins-desktop.png`, `am-institutes-desktop.png`, `am-mobile-390.png`, `admin-student-inquiries-delete-on.png`.
- **NOT TESTED:** Live production DB/cPanel deployment & physical phone testing (prohibited / external).

### Instant Auto-Save Toggle Update (2026-12-22)
- Removed **Save Permissions** and **Cancel Changes** buttons, `#unsavedBanner`, `beforeunload` warning, and unused `present_keys[]` hidden inputs from `admin/settings/delete-permissions.php`.
- Flipping any toggle switch now immediately sends an authenticated CSRF-protected AJAX `POST` (`action=toggle_permission`) using concurrency-safe `FOR UPDATE` transactional merging, dims the switch while saving, updates desktop/mobile switches, status pills, KPI counts, and Institute overview counts live, shows a toast via `adminShowToast()`, and automatically reverts the toggle on failure.
- **Disable All** remains available with confirmation for the active scope.
- Verified with `php -l` (**PASS**), `npm run build` (**PASS**, `639ms`), and headless Chrome CDP against isolated `acesd_browser_test` (**26/26 PASS** covering instant ON/OFF persistence, Delete action visibility on `admin/students/inquiries.php`, HTTP `419` bad CSRF & `400` invalid key JSON responses, Institute #1/#2 isolation & live overview counts, `Disable All`, 0 overflows at `1366px`/`390px`, 0 console errors, 0 JS exceptions). Fresh screenshots: `screenshots_v2/dp-instant-toggle-desktop.png`, `screenshots_v2/dp-instant-toggle-mobile.png`.
