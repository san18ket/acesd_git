# ACESD — Delete Permissions Complete Audit Report

**Date:** 2026-12-22  
**Environment:** Isolated local test database (`acesd_browser_test`, MariaDB 10.4.32, PHP 8.2.12, headless Chrome CDP). Production `.env`, live database, cPanel, and ACETECH were NOT modified. PWA remains pending.

---

## 1. Confirmed Root Causes & Fixes Applied

| # | File | Issue Found | Fix Applied |
|---|------|-------------|-------------|
| 1 | `admin/centres/index.php` | Authorized Centres (`?type=authorised_centre`) **desktop** Action dropdown was missing `Delete Institute`. | Added shared `$renderCentreDeleteAction()` helper showing `Delete Institute` (POST to `delete.php` with CSRF + `mode=delete` + allowlisted return fields) for eligible records, or `Protected (Cannot Delete)` info action with lock icon & exact reason for records with linked dependencies when permission is ON; completely hidden when OFF. |
| 2 | `admin/centres/index.php` | Authorized Centres **mobile** Action dropdown was missing both `Delete Institute` and `Portal Account`. | Added `Portal Account` link and reused the same `$renderCentreDeleteAction()` helper on mobile cards and General Centres (`type=all` / `enrollment_office`) desktop + mobile views. Replaced inline `confirm()` quotes with safe `data-confirm-msg` + delegated submit listener. Added explicit `userCanAccess('centres_manage')` check. |
| 3 | `admin/centres/delete.php` | Unconditionally redirected to `index.php`, losing `?type=authorised_centre` and active filters/pagination. | Added `buildCentresReturnUrl(array $post)` with strict internal allowlist (`return_type`, `return_status`, `return_auth_status`, `return_state`, `return_search`, `return_page`, `return_limit`), blocking open redirects and handling invalid ID/mode cleanly. |
| 4 | `admin/students/rejected.php` | **Mobile** card Action dropdown was missing `Delete Inquiry` (present only on desktop). Also lacked success flash message for `?deleted=1`. | Added `Delete Inquiry` (gated by `$canDeleteStudentInq`) to mobile card Action dropdown and added `?deleted=1` success flash message. |
| 5 | `admin/students/inquiries.php` | Lacked success flash message for `?deleted=1`. | Added `?deleted=1` success flash message. |
| 6 | `admin/categories/index.php` | Explicit role check missing beside `isMainAdminDeleteEnabled('course_categories')` (page already gated by `courses_manage`). | Updated to `isMainAdminDeleteEnabled('course_categories') && userCanAccess('courses_manage')`. |
| 7 | `functions/frontend.php` | `deleteGalleryImage()` unlinked uploaded filename without checking if another `gallery` row referenced the same file. | Added reference-count check (`WHERE image = :img AND id != :id`) before calling `safeUnlinkUpload('gallery', ...)`. |

---

## 2. Page-Wise Audit Matrix

| Panel | Page Name | Actual URL / Endpoint | Permission Key | Desktop Delete | Mobile Delete | Toggle ON | Toggle OFF | Backend Auth | Protected Record | Final Status |
|-------|-----------|----------------------|----------------|----------------|---------------|-----------|------------|--------------|------------------|--------------|
| Main Admin | Authorized Institutes | `admin/centres/index.php?type=authorised_centre` | `institutes` | Fixed (Dropdown + Shared Helper) | Fixed (Dropdown + Shared Helper) | PASS | PASS | PASS | PASS (Centre `#1` rejected & shown Locked) | **PASS** |
| Main Admin | General Centres & Offices | `admin/centres/index.php?type=all` | `institutes` | PASS (Shared Helper) | PASS (Shared Helper) | PASS | PASS | PASS (Open-redirect blocked) | PASS | **PASS** |
| Main Admin | Institute Inquiries | `admin/centres/applications.php` | `institute_inquiries` | PASS | PASS | PASS | PASS (Verified prior V2 suite) | PASS | PASS (Approved hidden/blocked) | **PASS** |
| Main Admin | Student Inquiries | `admin/students/inquiries.php` | `student_inquiries` | PASS | PASS | PASS (Verified instant-toggle suite) | PASS (Verified instant-toggle suite) | PASS | PASS (Accepted/ACETECH protected) | **PASS** |
| Main Admin | Rejected Student Inquiries | `admin/students/rejected.php` | `student_inquiries` | PASS | Fixed | PASS (incl. `?deleted=1` flash) | PASS | PASS | N/A (Rejected unlinked only) | **PASS** |
| Main Admin | All Students | `admin/students/index.php` | `students` | PASS (Dropdown + `#actionPortal`) | PASS | PASS (Eligible uncertified only) | PASS | PASS | PASS (Certified student hidden) | **PASS** |
| Main Admin | Courses (Archive Only) | `admin/courses/index.php` | `courses` | PASS (`Archive Course`) | PASS (`Archive Course`) | PASS | PASS | PASS | PASS (Archive only, no hard delete) | **PASS** |
| Main Admin | Course Categories | `admin/categories/index.php` | `course_categories` | PASS | PASS | PASS | PASS | PASS | PASS (Preserves linked courses) | **PASS** |
| Main Admin | Gallery Images (AJAX only) | `admin/ajax/handler.php?action=delete_gallery` | `gallery` | N/A (No UI page exists in `admin/`) | N/A (No UI page exists in `admin/`) | PASS (`HTTP 200`, shared-file ref guard added) | PASS (`HTTP 403`) | PASS | PASS (Shared filename preserved) | **PASS (API only)** |
| Institute | Student Inquiries | `institute/students/inquiries.php` | `student_inquiries` (per-centre) | PASS | PASS | PASS (`#1` Apex ON) | PASS (`#2` Bright OFF) | PASS (Cross-inst & OFF blocked) | PASS | **PASS** |
| Institute | Rejected Student Inquiries | `institute/students/rejected.php` | `student_inquiries` (per-centre) | PASS (Static verified) | PASS (Static verified) | NOT TESTED (in browser script) | NOT TESTED (in browser script) | PASS (Shared `canDeleteRecord`) | PASS | **PARTIAL (Static verified)** |
| Institute | Active Students | `institute/students/index.php` | `students` (per-centre) | PASS | PASS | PASS (`#1` Apex ON) | PASS (`#2` Bright OFF) | PASS (Exclusive ownership) | PASS (Completed/certified protected) | **PASS** |

> **Note on Gallery:** Recursive scan confirmed no Gallery management UI page exists anywhere under `admin/`. The `gallery` permission exclusively gates the backend AJAX endpoint `admin/ajax/handler.php` (`action=delete_gallery`), which now also checks shared filename references before unlinking.

---

## 3. Protected & Non-Applicable Pages Confirmed Intact

No unsafe Delete actions were added to:
- Issued Certificates (`admin/certificates/index.php`, `institute/certificates/requests.php?status=issued`)
- Certificate Requests (`admin/certificates/requests.php`, `institute/certificates/requests.php`)
- Certificate Template, Number Settings, Director Signature
- Certificate Payments (`admin/institute-payments/index.php`, `institute/payments/index.php`)
- Account Management, Delete Permissions, Activity Logs
- Newsletter Subscribers, Completed Students, My Account
- Read-only pages: Dashboard, Certification Charge, Website Information, Hero Section, Reports, Runtime Settings, Notifications, Authorized Courses, My Institute.

---

## 4. Automated Test Execution Summary (`cdp_complete_audit.mjs`)

- **PHP Syntax Lint (`php -l`):** `6 / 6` modified files **PASS** (`0` errors).
- **Headless Chrome CDP Complete Audit:** **`29 / 29 PASS`**
  - Authorized Centres OFF hides Delete & Protected actions on desktop & mobile, preserves Open Portal / Institute Details / Portal Account / Edit Centre, blocks direct POST while preserving `return_type=authorised_centre`.
  - Authorized Centres ON shows `1` eligible `Delete Institute` + `2` `Protected (Cannot Delete)` items on desktop & mobile, zero horizontal overflow at `1366px` and `390px`.
  - Deleting protected centre `#1` is rejected and preserves Apex Computer Education.
  - Deleting eligible centre `#3` succeeds and redirects to `admin/centres/index.php?type=authorised_centre`.
  - General Centres (`type=all`) ON shows `1` eligible EO + `2` protected items on desktop & mobile.
  - Open-redirect injection via `return_type=https://evil.example` is stripped and safely redirected to `index.php?search=Apex`.
  - Rejected Student Inquiries OFF hidden / ON visible on **both** desktop & mobile, deletion redirects with `?deleted=1` flash.
  - Institute Inquiries, Course Categories, Courses (`Archive Course`), and Main Admin Students verified ON/desktop/mobile.
  - Gallery AJAX `delete_gallery` returns `HTTP 403` when OFF and `HTTP 200` when ON.
  - Institute `#1` (`apex_jaipur`) sees Delete actions when enabled, cross-institute delete attempt against `#2` is blocked, and Institute `#2` (`bright_lucknow`) remains isolated with zero Delete buttons and server-side POST rejection.
  - **0** browser console errors, **0** uncaught JS exceptions.

## 5. Screenshots Captured
Saved under artifact directory `screenshots_audit/`:
- `auth-centres-desktop-on-dropdown.png`
- `auth-centres-mobile-on-dropdown.png`
- `admin-rejected-mobile-on-dropdown.png`

## 6. Modified Files
- `admin/centres/index.php`
- `admin/centres/delete.php`
- `admin/students/rejected.php`
- `admin/students/inquiries.php`
- `admin/categories/index.php`
- `functions/frontend.php`
- `DELETE_PERMISSIONS_COMPLETE_AUDIT.md` (new)
- `FINAL_TEST_REPORT.md` (updated)

---

## 7. Upgrade Note — Dependency-Aware Deletion Modal Integration (2026-12-22)

All Main Admin management pages (`admin/centres/index.php`, `admin/students/index.php`, `admin/courses/index.php`, `admin/categories/index.php`, `admin/students/inquiries.php`, `admin/students/rejected.php`, `admin/centres/applications.php`) have been upgraded to open the reusable 3-step `AcesdDeleteModal` (`admin/ajax/deletion.php` + `functions/record_deletion.php`) when their centralized Delete permission is ON. See `DEPENDENCY_AWARE_DELETION_REPORT.md` for the full 34-table dependency map, security checks, and executed test results (`29/29` unit/security PASS + `7/7` live Chrome CDP PASS).
