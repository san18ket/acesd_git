# ACESD — Professional Application Tracking Modal Report

**Date:** 2026-12-25  
**Scope:** Simplify `track-application.php` so all tracking results, warnings, and server errors open inside a modal matching the exact existing Student Registration Success modal design (`.acesd-success-modal`).

---

## 1. Shared Modal Reuse & Design Parity

Zero duplicate modal design systems were created. The Application Tracking modal directly reuses **`.acesd-success-modal.is-wide`** from `assets/src/css/registration-system.css` and **`initSuccessModal()`** from `assets/src/js/shared-forms.js`:

- Top-level `document.body` reparenting (`z-index: 2000`, blurred navy backdrop covering sticky navbar & mobile menu).
- Identical border radius (`22px`), shadows, padding, close button, animations, reference card style, copy button, and full light/dark mode support.
- Added **keyboard Tab focus trap**, **`[data-modal-try-again]`** (closes warning modal, preserves & focuses `#reference_no`), and **`[data-modal-retry]`** (resubmits `#track-app-form` on temporary server error) directly to `initSuccessModal()`.
- Lightweight modal sub-section classes (`.acesd-tm-*`) added in `assets/src/css/tracking-portal.css` strictly for status circle icons (`amber`/`green`/`red`), compact label-value rows, course rows, and full-width footer buttons.

---

## 2. Tracking Workflow & Main Page Simplification

- **Clean Main Page:** Always displays only the shared public navbar, breadcrumb, executive 2-column hero split (`Track Your Application.` + 3 highlight rows | `Check Application Status` card with reference input, `Check Status` button, guidance tip, privacy notice), and existing public footer. **Zero application details, status cards, or timelines are rendered below the form.**
- **Manual Lookup:** User enters Reference No. → clicks **Check Status** → valid lookup opens `#track-result-modal`; invalid/not-found/error/rate-limit opens `#track-warning-modal`; empty input shows inline validation (`"Please enter your Application Reference Number."`) with **no modal**.
- **Automatic Modal Opening from Registration Success:** Student or Become a Partner submits registration → clicks **Track Application** inside success modal → `POST prefill_from_modal` (CSRF + `hash_equals()` opaque token) → `303` PRG → immediate redirected `GET` consumes token, fills reference, runs canonical lookup, and renders `#track-result-modal.is-open[data-open-on-load="1"]` automatically (**zero extra click**).
- **Normal visits & refreshes** remain strictly empty with zero modal open.

---

## 3. Strict Public Data Minimization

Removed from the SQL query and PHP response inside `lookupPublicApplicationStatus()`:
- **Removed completely:** Date of Birth, Residential Address, City/State/Location, Student Photograph, Institute Owner Photograph, Gender, Qualification, Aadhaar, Private Documents, Passwords, Administrative Notes, Internal Database IDs, Course fees/descriptions/IDs.
- **Student modal displays ONLY:**
  1. Reference No., Status badge (`Pending Review` / `Approved` / `Rejected`), Copy Reference.
  2. **Applicant Details:** Masked `Full Name`, `Mobile Number`, `Email Address`.
  3. **Selected Course(s):** Actual saved course names from `student_inquiry_courses` (supports single & multiple courses, each in its own row).
  4. **Institute Details:** `Institute Name` (`ACESD` for direct, actual institute name for institute registrations), `Centre Code` (only when genuinely assigned & public-safe), `Registration Type` (`Direct Registration` / `Institute Registration`).
  5. **Application Tracking Timeline** (real recorded timestamps only, zero fake dates, zero artificial %).
  6. Privacy notice + full-width **Done** button.
- **Become a Partner modal displays ONLY:** Reference No., Status, Copy Reference, **Owner Details** (masked Name, Mobile, Email), **Institute Details** (public-safe masked name + assigned `Centre Code` only when approved), **Timeline**, Privacy notice, and **Done**. Non-applicable sections (e.g., Selected Courses) are completely hidden.

---

## 4. Dynamic Status & Warning Modals

| State | Modal | Icon / Tone | Heading | Button(s) |
| :--- | :--- | :--- | :--- | :--- |
| Pending Review | `#track-result-modal` | Amber clock | `Application Found` | `Done` |
| Approved | `#track-result-modal` | Green check | `Application Approved` | `Done` |
| Rejected | `#track-result-modal` | Red cross | `Application Not Approved` | `Done` |
| Not Found | `#track-warning-modal` | Amber search-x | `Application Not Found` | `Close` / `Try Again` |
| Invalid Format | `#track-warning-modal` | Amber alert | `Invalid Reference Number` | `Close` / `Try Again` |
| DB/Server Error | `#track-warning-modal` | Red server-crash | `Unable to Check Status` | `Close` / `Retry` |
| Rate Limited | `#track-warning-modal` | Amber timer | `Too Many Attempts` | `Done` |
| Session Expired | `#track-warning-modal` | Red shield-alert | `Session Expired` | `Done` |
| Empty Input | Inline only (no modal) | Red alert icon | `Reference Number Required` | Focuses input |

---

## 5. Modified Files

- `track-application.php`
- `assets/src/css/tracking-portal.css`
- `assets/src/js/shared-forms.js`
- `assets/src/js/public.js`
- `create_release.ps1`

---

## 6. Verification Summary

- **PHP Syntax Lint (`php -l`)**: Passed.
- **Vite Production Build & Verify**: Passed (`772ms`, `publicCss-C87AAS2W.css`, `shared-forms-DvH3rmGd.js`, `publicJs-DmmKe_fK.js`).
- **Visual Screenshot Inspection**: Verified rendered screenshots of **desktop light result modal**, **desktop dark result modal**, **mobile (`390×844`) result modal**, and **Application Not Found warning modal** — exact design parity with Student Registration Success modal, blurred overlay covers sticky navbar, clean scrolling, crisp icons, high contrast in both themes.
- **Release Package**: `ACESD-FINAL-RELEASE.zip` — **3.01 MB**, **296 entries**, `.env` and reports excluded, `functions/pdf_acknowledgement.php` verified.
- **Remaining Manual Checks**: Physical mobile device camera capture over HTTPS and live cPanel production deployment checks.


---

> **SUPERSEDED (2026-12-25):** The modal-based application tracking result and warning design documented above has been completely removed and replaced by the compact inline tracking page (`track-application.php`). Shared success modals for Student Registration and Become a Partner remain intact. See [COMPACT_APPLICATION_TRACKING_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/COMPACT_APPLICATION_TRACKING_REPORT.md).
