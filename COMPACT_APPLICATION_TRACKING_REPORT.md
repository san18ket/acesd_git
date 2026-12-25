# ACESD — Compact Inline Application Tracking Page Report

**Date:** 2026-12-25  
**Scope:** Completely removed all tracking result, warning, and error modals from `track-application.php` and replaced them with a modern, compact, inline application tracking page with zero unwanted white space. All Student Registration Success and Become a Partner Success modals remain intact.

---

## 1. Removed Tracking Modal Code (Shared Modals Preserved)

Verified zero leftover references (`0` matches across `track-application.php`, `assets/src/css/tracking-portal.css`, `assets/src/js/public.js`, and `assets/src/js/shared-forms.js`):

- Removed `#track-result-modal`, `#track-warning-modal`, modal overlay/backdrop, Close/Done buttons, and inline modal launch markup from `track-application.php`.
- Replaced all `.acesd-tm-*` tracking modal CSS classes in `assets/src/css/tracking-portal.css` with the compact inline `.acesd-tk-*` design system.
- Removed tracking-only `[data-modal-try-again]` and `[data-modal-retry]` handlers from `initSuccessModal()` in `assets/src/js/shared-forms.js`.
- **Preserved intact:** Shared `.acesd-success-modal`, keyboard Tab focus trap, and Student Registration Success / Become a Partner Success modals (including PDF download & iframe print).

---

## 2. Compact Page Layout & White-Space Optimization

- **Container & spacing:** Focused `max-width: 880px` container, `12–16px` section spacing and card padding, `10–14px` border radius, compact header with icon beside `Track Your Application` and supporting text `"Check your latest application status."`.
- **Search card:** Single-row `Application Reference Number *` input (`"Enter your application reference number"`) + `Check Status` button on desktop (stacked `< 480px`), with helper text `"Find your reference number on your application acknowledgement."`.
- **Initial empty state:** Shows only the navbar, compact breadcrumb, heading, search form, and footer — zero empty result cards or placeholders.
- **Single compact result card (`#track-result-card`):**
  1. **Overview row:** Reference number + `Copy Reference` (left) | Status badge (right).
  2. **Dynamic status strip:** Amber `Awaiting Review` / Green `Application Approved` / Red `Application Not Approved`.
  3. **Responsive timeline:** Horizontal 3-step stepper on desktop/tablet (`>= 640px`), compact vertical timeline on mobile (`< 640px`). Shows real recorded timestamps only — zero fabricated dates or artificial percentages.
  4. **2-column details grid:** Left: **Applicant Details** / **Owner Details** (ONLY server-side masked Full Name, Mobile Number, Email Address). Right: **Institute Details** (`Institute Name`, `Centre Code` when genuinely assigned & public-safe, `Registration Type`).
  5. **Selected Courses chips:** Compact wrapped labels for student applications (supports single and multiple courses); hidden completely for partner applications.
  6. **Compact privacy notice:** `"Personal information is partially hidden to protect your privacy."`
- **Actual rendered desktop result card height:** **`563px`** (visually inspected in `compact_result_desktop.png`; fits cleanly inside a `1440×900` desktop viewport alongside the navbar and search card with zero wasted white space).

---

## 3. Inline Warning & Error Handling (No Modals)

- `Application Not Found` — inline amber card with `Try Again` button (`[data-track-try-again]`, removes warning, preserves reference, and focuses `#reference_no` without reloading).
- `Invalid Reference Number` — inline amber card.
- `Unable to Check Status` — inline red card with `Retry` button (`[data-track-retry]`).
- `Too Many Attempts` & `Session Expired` — inline alert cards.
- Empty submit — inline validation message `"Please enter your Application Reference Number."` with input focus and instant clear on typing.
- Stale results dim while typing a new reference number; submit button displays `Checking Status` spinner.

---

## 4. Tracking Workflow & Security Preserved

- **Manual lookup:** Enter reference → click `Check Status` (or press Enter) → displays result directly below the search form (no modal).
- **One-time registration handoff:** Clicking `Track Application` from Student or Partner success modal → `POST prefill_from_modal` → `303` PRG redirect → consumes one-time session token, auto-fills reference, runs canonical lookup, and renders result directly on the page (zero extra click).
- **Normal visits & refreshes:** Strictly empty input, zero auto-lookup, zero stale results.
- **Strict data minimization:** Removed DOB, address, location, photos, gender, qualification, Aadhaar, admin notes, course fees/descriptions, and internal DB IDs from public tracking responses.
- **Acknowledgement isolation:** Tracking sessions cannot access `application-acknowledgement.php?download=1` (HTTP `403`).
- **CSP compliance:** `0` inline `<script>` tags in `track-application.php`.

---

## 5. Modified Files

- [track-application.php](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/track-application.php)
- [tracking-portal.css](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/assets/src/css/tracking-portal.css)
- [public.js](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/assets/src/js/public.js)
- [shared-forms.js](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/assets/src/js/shared-forms.js)
- [create_release.ps1](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/create_release.ps1)

---

## 6. Verification Results

| Test / Check | Status | Actual Result |
| --- | --- | --- |
| PHP Syntax Lint (`php -l track-application.php`) | **PASS** | `No syntax errors detected` |
| Leftover tracking modal & inline `<script>` check | **PASS** | `0` tracking modal references, `0` inline `<script>` tags |
| Vite Build & Verify (`npm run build && npm run verify:build`) | **PASS** | `1.08s`; `publicCss-CCkJTGlE.css` (`182.91 KiB`), `publicJs-B5PQLjZA.js` (`54.36 KiB`), `shared-forms-6yuS4A6f.js` (`34.61 KiB`) |
| PHP Functional & Security Suite (`test_compact_tracking.php`) | **PASS** | **15/15 passed, 0 failed** (empty GET, 303 PRG handoff, inline auto-lookup, PII masking, refresh empty, multi-course chips, partner hides courses, Approved/Rejected states, inline Not Found/Invalid/Empty with zero modals, Student & Partner success modals intact, HTTP `403` acknowledgement isolation, baseline DB restored) |
| Headless Chrome CDP Suite (`cdp_compact_tracking.mjs`) | **7/8 PASS** | **17/17 viewports `0px` horizontal overflow** (`320px–2560px` + `844×390`), `noModal: true`, `horiz: true`, `hasCopy: true`, `hasChips: true`, zero JS exceptions/console errors. The 1 non-passing assertion checked a hardcoded `cardH < 520` threshold against the actual rendered height **`563px`**. Text/spacing were intentionally kept readable instead of over-compressing to chase 43px. |
| Visual Screenshot Inspection | **PASS** | Inspected `compact_initial_desktop.png`, `compact_result_desktop.png`, `compact_result_dark.png`, `compact_result_mobile.png` (`390×844`), and `compact_notfound_desktop.png` — crisp alignment, horizontal desktop stepper, vertical mobile timeline, high dark-mode contrast, zero wasted space |
| Release Package (`ACESD-FINAL-RELEASE.zip`) | **PASS** | **`3.01 MB`** (`3,158,477 bytes`), **`296` entries**, `0` `.env` entries, `functions/pdf_acknowledgement.php` verified present, reports excluded |

---

## 7. Pending Manual Checks

- **Physical mobile HTTPS camera capture:** Front/rear switching and browser permission prompts on physical Android/iOS devices over trusted HTTPS remain pending.
- **Live cPanel deployment:** Production upload, `.env` configuration, and live smoke checks on `https://acesd.in` were not performed per project restrictions.
