# ACESD — Modern Application Tracking Portal & Automatic Status Checking Report

**Date:** 2026-12-25  
**Scope:** Automatic status checking on one-time registration success modal handoff, modern portal redesign of `track-application.php`, custom validation/warning/error states, server-side masking, and responsive light/dark layouts.

---

## 1. Previous vs. Updated Tracking Behavior

| Scenario | Previous Behavior | Updated Behavior |
| :--- | :--- | :--- |
| Click **Track Application** from Registration / Partner success modal | Prefilled reference only; required manual **Check Status** click | **Automatically fills reference AND immediately displays live status, overview, timeline & masked details** (zero extra click, single `303` PRG redirect) |
| Normal visit (navbar, mobile drawer, footer, direct URL, enroll link) | Empty input | **Strictly empty input**, zero auto-lookup, placeholder `e.g. APP-2026-0004` |
| Refresh after modal handoff | Empty | **Strictly empty** (one-time session handoff consumed immediately) |
| Empty / Invalid / Not Found / DB Error / Rate Limit | Basic inline alert | Dedicated custom accessible inline validation & warning cards (`Reference Number Required`, `Invalid Reference Number`, `Application Not Found`, `Unable to Check Status`, `Too Many Attempts`, `Session Expired`) |

---

## 2. Automatic Status Lookup & Security

- **Session handoff:** Reuses `$_SESSION['track_handoff_token']` + `$_SESSION['track_handoff_ref']` (completely separate from `$_SESSION['last_app_ack']` for PDF downloads).
- **One-time consumption:** `POST action=prefill_from_modal` validates CSRF + `hash_equals()`, immediately unsets both keys, stores `$_SESSION['track_modal_prefill']`, and redirects `303` PRG to `track-application.php`.
- **Automatic canonical lookup:** On the immediate redirected `GET`, `track-application.php` consumes `$_SESSION['track_modal_prefill']` and calls `runRateLimitedTrackingLookup()` — the exact same canonical prepared-statement, rate-limited, server-side masked lookup used by manual searches.
- **Privacy protections:** All PII (`full_name`, `mobile`, `email`, `date_of_birth`, `city/state`, institute name on partner inquiries) is masked on the PHP server BEFORE constructing HTML. No unmasked values exist in HTML, hidden fields, JS, JSON, or browser storage. No residential addresses, photos, IDs, or internal notes are exposed.
- **Acknowledgement isolation:** Tracking sessions cannot access `application-acknowledgement.php?download=1` (HTTP `403`).

---

## 3. Portal Design & Architecture

- **New Stylesheet:** `assets/src/css/tracking-portal.css` (imported into `assets/src/css/public.css`).
- **Desktop layout:** Breadcrumb + icon heading → Centered Search Card (`Check Application Status`, hash icon input, `Check Status` button) → Full-width Navy **Application Overview** card (`Copy Reference` button, type, status pill, dates) → Full-width dynamic **Status Card** (amber Pending / green Approved / red Rejected) → 2-column grid (Left: **Applicant/Owner Information** + **Registration/Institute Details** compact same-row label-value tables; Right: **Application Journey** vertical timeline with real timestamps only) → Full-width privacy notice.
- **Mobile ordering:** CSS `order` places **Application Journey Timeline** immediately below the Status card before Applicant/Owner & Registration details without duplicating markup.
- **Light & Dark Mode:** Full theme support across every card, border, input, error/warning banner, loading indicator, and timeline dot.
- **Icons fixed:** Added missing vector icons (`radar`, `hash`, `home`, `user-circle-2`, `search-x`, `rotate-ccw`, `refresh-cw`, `server-crash`, `timer`, `shield-alert`, `git-commit-horizontal`) to `assets/src/js/icons.js`.
- **CSS specificity fix:** Added `.hidden { display: none !important; }` overrides on `.acesd-track-inline-err`, `.acesd-track-autofill`, and `.acesd-track-loading` so initial/result states never display hidden error or loading bars.

---

## 4. Modified Files

- `track-application.php`
- `assets/src/css/tracking-portal.css` *(new)*
- `assets/src/css/public.css`
- `assets/src/js/public.js`
- `assets/src/js/icons.js`
- `create_release.ps1`

---

## 5. Verification Results

- **PHP Syntax Lint (`php -l`)**: Passed.
- **Vite Production Build & Verify**: Passed (`1.13s`, `publicCss-CUj0bQa9.css`, `publicJs-BCTUzsZn.js`).
- **PHP Functional & Security Suite (`test_request7.php`)**: **18/18 passed, 0 failed** (normal empty GET, student modal auto-check, partner modal auto-check, refresh empty, Pending/Approved/Rejected statuses, empty/invalid/not-found errors, strict PII masking, HTTP `403` acknowledgement isolation).
- **Headless Chrome CDP Suite (`cdp_request7.mjs`)**: **7/7 passed, 0 failed** (empty GET, client-side validation + focus + clear on typing, populated Overview/Status/Timeline/Copy Reference, **zero horizontal overflow across 17 viewports `320px–2560px` + `844×390`**, mobile Timeline-before-Info ordering, zero JS exceptions & zero console errors).
- **Visual Screenshot Inspection**: Reviewed rendered desktop, mobile (`390×844`), and dark-mode screenshots directly; verified hidden error/loading bars stay hidden, all Lucide icons render crisply, and dark-mode contrast is clean.
- **Release Package**: `ACESD-FINAL-RELEASE.zip` rebuilt and verified.
- **Remaining Manual Checks**: Physical mobile device camera capture over HTTPS and live cPanel production deployment checks.


---

## Update — Modal-Based Tracking Results (2026-12-25)

Moved all tracking results, warnings, and errors into a shared `.acesd-success-modal` dialog matching the Student Registration Success modal design, minimized public tracking responses (removed DOB, location, address, gender, qualification, photos, notes, and internal IDs), and kept the main tracking page clean with zero results rendered below the search form. See [APPLICATION_TRACKING_MODAL_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/APPLICATION_TRACKING_MODAL_REPORT.md).


---

## Update — Superseded by Compact Inline Tracking Page (2026-12-25)

The modal-based tracking design was subsequently removed and replaced by a compact inline application tracking page with zero tracking modals, a horizontal desktop stepper (`>= 640px`), a compact vertical mobile timeline (`< 640px`), inline warning/error cards, and `max-width: 880px` spacing. See [COMPACT_APPLICATION_TRACKING_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/COMPACT_APPLICATION_TRACKING_REPORT.md).
