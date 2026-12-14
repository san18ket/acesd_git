# ACESD — Frontend & LMS Integration Contract (Integrated State)

This repository now runs the **Integrated Public Website (`index.php`), Admin Panel, LMS Core, Student Accounts, Fail-Closed Sandbox Orders/Payments Engine, Enrollment Authorization, Learning Progress Tracker, and Reporting Platform**.

---

## 0. Integrated Public Entry & Asset Pipeline

- **Homepage Entry:** [`index.php`](../index.php) (served via `DirectoryIndex index.php index.html` in [`.htaccess`](../.htaccess)).
- **Public Vite Entries:** `assets/src/css/public.css` (`publicCss`), `assets/src/js/public.js` (`publicJs`), and `assets/src/js/icons.js`.
- **Verification / Auth / Admin Isolation:** `verify_certificate.php` and `studentverification.php` continue loading `assets/src/css/frontend.css` (`frontendCss`); `login.php` and `setup_admin.php` load `authCss`/`authJs`; `admin/` loads `adminCss`/`adminJs`.
- **Public Static Images:** `assets/images/acesd-logo.jpg` and `assets/images/acesd-certificate.jpg`.
- **Connected Endpoints on `index.php`:**
  - Courses & Syllabus: `getAllActiveCourses()`, `getCourseOutlineTree()`, `resolveCoursePricing()`, `download_syllabus.php?id=...`
  - Registration Inquiry: `POST api/lms.php?action=student_inquiry` (`X-CSRF-Token`)
  - Student Auth & Dashboard: `POST api/lms.php?action=student_login`, `GET api/lms.php?action=student_me`, `POST api/lms.php?action=student_logout`, `GET api/lms.php?action=csrf`
  - Certificate Verification: `GET verify_certificate.php?format=json&query=...`

---

## 1. Preserved Operational Entry Points (Keep Intact)

| Endpoint | HTTP Method | Auth Required | Purpose |
|---|---|---|---|
| `verify_certificate.php` | `GET` | Public | QR & manual certificate verification (`?id=...`, `?cert=...`, `?certificate_id=...`; add `&format=json` for JSON `200`/`404`). |
| `studentverification.php` | `GET` / AJAX | Public | Student & credential lookup UI (masked email/mobile, HMAC verification photo). |
| `student_photo.php` | `GET` | Public (`HMAC`) | Signed student photo delivery (`APP_KEY` HMAC). Direct `uploads/students/` access is blocked (`403`). |
| `download_syllabus.php` | `GET` | Public | Course syllabus PDF downloader or printable HTML syllabus for courses. |
| `student_resource.php` | `GET` | Student Session | Protected LMS resource streamer (`?id=RESOURCE_ID`), enforcing active student account + active `student_courses` access (`401`/`403`/`404`/`200`/`206`). |
| `api/lms.php` | `GET` / `POST` | Mixed (see §3) | Headless JSON integration API. Rejects payloads > 1 MB (`413`) and malformed JSON (`400`). |
| `login.php`, `login_action.php`, `setup_admin.php` | `GET` / `POST` | Public / Setup Secret | Preserved Admin Console authentication & first-admin setup. |

Approved institutional policy text (Privacy Policy, Refund Policy, Terms & Conditions) is preserved in [`functions/policies.php`](../functions/policies.php) via `getApprovedInstitutionalPolicies()`.

---

## 2. Authentication, CSRF & Session Boundaries

- **Admin Session Keys:** `$_SESSION['admin_id']`, `$_SESSION['admin_role']`, `$_SESSION['admin_name']` (completely isolated from student sessions).
- **Student Session Keys:** `$_SESSION['student_account_id']`, `$_SESSION['student_account_code']`, `$_SESSION['student_account_email']`. Managed solely via [`functions/student_accounts.php`](../functions/student_accounts.php) (`getCurrentStudentAccount()`, `attemptStudentLogin()`, `logoutStudent()`).
- **Cookie & CORS Policy:** `HttpOnly`, `SameSite=Lax` (configurable), `Secure` in HTTPS production. Cross-origin credentialed CORS is intentionally disabled.
- **CSRF Protection:** All `POST` calls to `api/lms.php` must send `csrf_token` (body) or `X-CSRF-Token` (header). Fetch via `GET api/lms.php?action=csrf`. Invalid/expired tokens return HTTP `403`.
- **Token Security:** Registration verification and password-reset tokens use `random_bytes(32)`, are stored solely as SHA-256 hashes with expiration and single-use locking, and are **never returned in API responses** (even outside production).

---

## 3. Complete `api/lms.php` Endpoint Reference

### Standard JSON Envelopes
- **Success (`200`):** `{ "success": true, "message": "...", "data": { ... } }`
- **Error (`400` / `401` / `403` / `404` / `409` / `413` / `422` / `429` / `500`):** `{ "success": false, "message": "...", "data": [] }` (validation failures may include `"errors": { ... }`).

### Public Content & Metadata (`GET`)
1. `GET api/lms.php?action=csrf`
   - Returns `{ csrf_token }`.
2. `GET api/lms.php?action=checkout_status`
   - Returns `{ checkout: { available: bool, mode: "sandbox"|"disabled", currency: "INR", reason: string } }`.
   - Always reports `available: false, mode: "disabled"` in production until a live payment gateway is integrated.
3. `GET api/lms.php?action=company`
   - Public institutional payload using explicit field allowlists (`company`, `hero`, `about` via `getAbout()`, and **active-only** `gallery` via `getGalleryImages(true)` omitting missing disk files).
   - Example response excerpt:
     ```json
     { "success": true, "message": "OK", "data": { "company": { "name": "ACESD", "logo_url": "..." }, "hero": { "heading": "..." }, "about": { "title": "...", "features": [] }, "gallery": [] } }
     ```
4. `GET api/lms.php?action=policies`
   - Returns approved `privacy`, `refund`, `terms` blocks (`getApprovedInstitutionalPolicies()`).
5. `GET api/lms.php?action=centres&centre_type=&state=&city=&search=`
   - Active locations (`status = 1`) ordered Official Enrollment Offices first, then Authorised Centres.
6. `GET api/lms.php?action=courses&q=&duration=&eligibility=&price=&sort=featured&page=1&per_page=9`
   - Published courses only (`status = 1`), allowlisted fields + authoritative `pricing` from `resolveCoursePricing()`. `sort` allowlist: `featured|latest|name_asc|price_asc|price_desc`.
7. `GET api/lms.php?action=course_detail&id=...` (or `&slug=...`)
   - Published courses only via `getActiveCourseBySlugOrId()` (returns `404` for drafts/unpublished). Includes sanitized published `curriculum` headings (zero private download URLs) and 3 `related_courses`.

### Student Account Actions (`POST`)
- `student_register`: Input `{ csrf_token, full_name, email, mobile?, password (min 8 chars) }`. Rate-limited (`6` attempts / `300s`). Returns `{ account_id, account_code }`. Never discloses verification tokens.
- `student_verify_email`: Input `{ csrf_token, token (64 hex chars) }`. Rate-limited (`8` / `300s`). Atomically consumes token (`FOR UPDATE`).
- `student_login`: Input `{ csrf_token, email, password }`. Rate-limited (`5` / `300s`), regenerates session ID & CSRF token.
- `student_logout`: Input `{ csrf_token }`. Destroys student session keys.
- `student_request_reset`: Input `{ csrf_token, email }`. Rate-limited (`5` / `300s`). Returns constant enumeration-safe response without exposing reset tokens.
- `student_complete_reset`: Input `{ csrf_token, token (64 hex chars), password (min 8 chars) }`. Rate-limited (`8` / `300s`).
- `student_update_profile` *(Auth required)*: `{ csrf_token, full_name, mobile? }`.
- `student_change_password` *(Auth required)*: `{ csrf_token, current_password, new_password }`.
- `student_link_verified` *(Auth required + email verified)*: `{ csrf_token, student_code }`. Links an unlinked official `students` row ONLY if `students.email` identically matches verified account email (`hash_equals`).
- `student_inquiry`: Input `{ csrf_token, full_name, mobile, course_ids: [...], email?, date_of_birth?, gender?, address? }`. Rate-limited (`6` / `300s`).

### Orders & Sandbox Checkout (`POST` — Auth Required, Fail-Closed in Production)
- **Authoritative Server Pricing & Concurrency Protection:** `createCourseOrder()` ignores client prices, locks `student_accounts` (`FOR UPDATE`), re-checks active `student_courses` inside the transaction, reuses identical active `pending` orders, expires stale price-drifted pending orders, and blocks overlapping active pending orders (`409`).
- `order_create`: `{ csrf_token, course_ids: [1], notes? }`. Fails closed with HTTP `403` when `APP_ENV=production` or `PAYMENT_TEST_ENABLED=false` (live online checkout is disabled until a real gateway is implemented).
- `order_cancel`: `{ csrf_token, order_id }`. Cancels the authenticated student's own `pending` order (`409` if already `paid`/`cancelled`/`expired`).
- `sandbox_payment_attempt`: `{ csrf_token, order_id, outcome: "succeeded|failed|pending|cancelled|expired", idempotency_key?, failure_reason?, submitted_amount_minor? }`.
  - Verifies order ownership `(order.account_id === authenticatedAccountId)` **before** checking `idempotency_key` (`403`/`409` on cross-account/cross-order reuse or mismatched `request_fingerprint`).
  - Only `pending` and `failed` orders accept attempts (`409` on terminal `paid`/`cancelled`/`expired`).
  - On `succeeded`, `fulfillPaidOrderInternal()` runs inside the same transaction, links/creates a `students` row (`1:1`), and inserts active `student_courses` rows with `enrollment_source = 'sandbox_order'` and `order_id`.

### Student Learning & Progress (`GET` / `POST` — Auth Required)
- `GET api/lms.php?action=student_me`: Returns `{ account, enrollments, orders, certificates }`. Never returns `password_hash` or tokens.
- `GET api/lms.php?action=student_course_content&course_id=ID`: Enforces `studentHasCourseAccess()`, returns published outline + sanitized `download_url` (`student_resource.php?id=...`) without `stored_filename`.
- `POST api/lms.php?action=progress_record`: `{ csrf_token, lesson_id, progress_action: "started|completed" }`. Enforces active course access (`403` cross-course) and recalculates `progress` (excludes draft/optional lessons; division-by-zero safe; `started` does not overwrite `completed`).

---

## 4. Database & Integration Notes

- **Schema Version:** `LATEST_SCHEMA_VERSION = 5` (`24` InnoDB tables, `246` columns; migrations `001`–`005` in [`database/migrations.php`](../database/migrations.php)).
- **Single Source of Truth for Enrollments:** `student_courses` serves Admin manual enrollments (`manual`), accepted inquiries (`inquiry`), and online sandbox checkouts (`sandbox_order`). Certificates remain governed by [`functions/certificates.php`](../functions/certificates.php) and legacy manual issuance is preserved.
- **Integration Limitations:** Production mail delivery (`MAIL_DRIVER=smtp`) and live third-party payment gateway integration are intentionally out of scope until configured; production checkouts currently fail closed.

---

## 5. Git Merge Procedure When Integrating the Future Frontend

1. Export a `mysqldump --single-transaction` backup and secure `.env` outside docroot before editing.
2. Replace [`index.html`](../index.html) with your new public entry (`index.php` + public views) calling `require_once __DIR__ . '/config/bootstrap.php';`.
3. Update `DirectoryIndex index.php index.html` in [`.htaccess`](../.htaccess) and expand Tailwind `@source` paths in `assets/src/css/frontend.css`.
4. Run `npm ci && npm run build && npm run verify:build` and run full verification before deployment.
