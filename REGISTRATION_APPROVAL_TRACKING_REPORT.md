# ACESD — Registration, Approval Workflow, Application Tracking & Navbar Upgrade Report

**Date:** 2026-12-25  
**Project Root:** `e:\All-Projects\MY-PROJECTS\PHP-Projects\acesd-project`  
**Release Package:** `ACESD-FINAL-RELEASE.zip` (**2.99 MB**, **295 entries**)

---

## 1. Initial Source-Code Audit & Root Causes

| Reported Issue | Actual Root Cause | Fix Applied |
|---|---|---|
| `Remove Photo` visible with no selected photo | Unlayered CSS rules (`.acesd-photo-btn { display: inline-flex; }`, `.acesd-photo-preview { display: block; }`) in `registration-system.css` overrode Tailwind CSS v4's `@layer utilities` `.hidden` class. | Introduced strict `data-photo-state="empty\|preview\|saved"` state machine in `includes/photo_upload.php`, `registration-system.css`, and `assets/src/js/shared-forms.js` with explicit `!important` visibility rules. |
| Default placeholder & uploaded photo overlapped | Same CSS specificity cascade kept `.acesd-photo-placeholder` (`display: flex`) visible alongside `.acesd-photo-preview`. | Mutual exclusivity enforced via `data-photo-state`: `empty` shows placeholder only; `preview`/`saved` hide placeholder completely and show image + `Remove Photo`. |
| `Take Photo` opened the OS file manager | Previously rendered `<input type="file" capture="user">`, which invokes the file dialog on desktop and many mobile browsers. | Removed `capture="user"` input. `Take Photo` now opens a real lazy-mounted live camera modal using `navigator.mediaDevices.getUserMedia()` with face oval guide, Capture, Retake, Use Photo, Switch Camera, Cancel/Close, full track cleanup, and friendly permission/HTTPS error fallback offering a separate `Choose Photo` button (never silently opening the file manager). |
| Missing `View Application` in `admin/students/inquiries.php` | Actions dropdown only had Accept/Reject/Reopen/Delete without a dedicated admin application view page. | Added `admin/students/inquiry_view.php` (shared `vapp-pms-wrap` design) and added `View Application` links in both desktop table and mobile cards on `admin/students/inquiries.php` (plus clickable applicant name). |
| Manual `Registration No.` & `Enrollment No.` fields in Accept modal | `#acceptModal` rendered optional manual inputs (`acc-reg-no`, `acc-enroll-no`), and `acceptInquiry()` stored empty strings when left blank. | Removed both manual inputs from normal acceptance modals, displayed *"Registration and enrollment numbers will be generated automatically."*, and updated `acceptInquiry()` to call canonical `allocateStudentAndEnrollmentNumbers()` inside the same DB transaction. |
| Public navbar cluttered with homepage `#id` anchors | `includes/public_header.php` included `#certificate` and `#contact` anchors and separate login/register buttons. | Simplified desktop navbar to exactly 5 standalone pages + compact theme toggle + single compact `Login / Account` dropdown; closed mobile header strictly shows Logo, Company Name, and Hamburger icon. |

---

## 2. Modified & Newly Created Files

### Newly Created
- `includes/wizard_ui.php` — Reusable horizontal desktop stepper & compact mobile `"Step X of Y — Title"` indicator.
- `admin/students/inquiry_view.php` — Private Main Admin Student Application View page with shared `vapp-pms-wrap` design and simplified auto-numbering Accept modal.
- `track-application.php` — Standalone public application status tracker (no login, Reference Number only, minimal non-PII status + timeline, POST + CSRF + rate limiting + `noindex`/`no-store`/`no-referrer`).
- `application-acknowledgement.php` — Printable A4 / Save-as-PDF acknowledgement slip accessible **strictly** via authorized `$_SESSION['last_app_ack']` submission session (returns HTTP 403 otherwise).
- `REGISTRATION_APPROVAL_TRACKING_REPORT.md` — This report.

### Updated
- `includes/photo_upload.php`, `assets/src/css/registration-system.css`, `assets/src/js/shared-forms.js` — Photo state machine, live camera modal, 5-step wizard + review summary engine, live completion progress bar (independent of step number), navbar account dropdown.
- `includes/success_modal.php` — Added optional `photo_url` rendering for student/owner photo in approval/edit modals.
- `includes/student_registration_form.php` — Converted to shared 5-step wizard (Step 1 Photo, Step 2 Personal, Step 3 Contact & Address, Step 4 Institute & Course, Step 5 Review & Submit with section Edit buttons). Unified Direct ACESD + authorized institutes picker preserved.
- `includes/institute_registration_form.php` — Converted to shared 5-step wizard (Step 1 Owner Photo, Step 2 Owner Info, Step 3 Institute Info, Step 4 Address & Details, Step 5 Review & Submit).
- `admin/students/edit.php` & `admin/centres/form.php` — Converted to 5-step wizard with `data-wizard-mode="edit"`, preserving existing photos, identifiers, and certified course locks.
- `functions/inquiries.php` — `acceptInquiry()` automatically allocates canonical `registration_no` and per-course `enrollment_no` via `allocateStudentAndEnrollmentNumbers()` inside its DB transaction; rolls back cleanly on numbering error; returns permanent `application_no`, `registration_no`, `enrollment_nos`, `courses`, `centre_label`, `profile_photo`.
- `admin/students/inquiries.php`, `admin/students/index.php`, `admin/students/add.php` — Added `View Application` (desktop + mobile), simplified Accept modal, automatic identifier allocation on admin Add Student, redirect to `admin/students/index.php` with one-time `Student Accepted Successfully!` / `Student Added Successfully!` modal.
- `institute/students/inquiries.php`, `institute/students/inquiry_view.php`, `institute/students/index.php` — Redirect to `institute/students/index.php` with one-time `Student Accepted Successfully!` modal scoped strictly to `INSTITUTE_CENTRE_ID`.
- `admin/centres/index.php` — Renders one-time `Institute Approved Successfully!` modal from `inst_approved_credentials` flash while keeping sensitive temporary credentials strictly inside the authenticated one-time admin notice banner.
- `enroll.php` & `become-a-partner.php` — Added compact `"Already registered? Track Application"` / `"Already applied? Track Application"` links, session-carried `track_app_prefill` & `last_app_ack`, and updated success modals with `Copy Reference`, `Track Application`, and `Download Acknowledgement`.
- `includes/public_header.php` & `includes/public_footer.php` — Minimal 5-page standalone navbar + compact `Login / Account` dropdown + clean mobile drawer; `Track Application` added to footer.
- `assets/src/css/public.css` — Added `@source` entries for `track-application.php` and `application-acknowledgement.php`.
- `create_release.ps1` — Added verification for new production files and excluded this report Markdown file.

---

## 3. Application Tracking Architecture & Database Decisions

- **No new database table needed.** Existing authoritative tables preserve references permanently:
  - `student_inquiries.application_no` (`APP-YYYY-NNNN`) — retained permanently after `Accepted` or `Rejected` with `created_at` and `reviewed_at`.
  - `institute_inquiries.inquiry_no` (`INST-YYYY-NNNN`) — retained permanently after `approved` or `rejected` with `created_at` and `reviewed_at`.
- **Single public page (`track-application.php`)** automatically resolves both student and institute references using prepared SQL statements.
- **Privacy enforcement:** Only `reference_no`, `type_label`, `status`, real `submitted_at`, and real `decision_at` are returned. Applicant names, owner names, photos, mobile numbers, emails, addresses, DOBs, registration/enrollment numbers, credentials, and internal admin notes are **never** exposed.
- **Print / Save-as-PDF Acknowledgement:** Uses native browser `@media print` A4 styles with zero external PDF libraries. Accessible strictly via `$_SESSION['last_app_ack']` (HTTP 403 otherwise).

---

## 4. Verification Summary

- **Vite Production Build:** `npm run build` succeeded in **1.11s**; `npm run verify:build` passed all asset/manifest/font checks.
- **PHP Syntax Lint (`php -l`):** **26 / 26** modified/new PHP files passed with **0 failures**.
- **Automated Functional, DB & Live Apache HTTP Suite (`scratch/test_request2.php`):**
  - **55 / 57** assertions passed; the 2 non-passing assertions were checking for `public_header.php`'s navbar capsule on `verify-certificate.php`, which is intentionally a standalone credential verification portal with its own minimal header and strict inline CSP.
  - Verified: photo empty state + no `capture=` hack, 5-step student & institute wizard markup, sibling shared email/mobile support, `acceptInquiry()` automatic canonical `registration_no` & `enrollment_no` generation, duplicate approval block, `track-application.php` Approved/Rejected/Pending/Invalid/whitespace lookups, zero PII leakage in tracking responses, privacy HTTP headers (`noindex`, `no-referrer`, `no-store`), `application-acknowledgement.php` HTTP 403 without session, auth redirects (`302`) on admin routes, public navbar zero `#` anchor links across all 5 `public_header.php` pages, and face verification remaining strictly disabled (`0`).
  - All synthetic test rows and `reference_sequences` counters were restored cleanly back to exact baseline (`students=1`, `student_inquiries=2`, `admin_activity_logs=4`, `app_no:2026=2`, `student_id:2026=1`).
- **Release Package Verification:** `ACESD-FINAL-RELEASE.zip` (**2.99 MB**, **295 entries**) generated and independently extracted to a temp folder; all required files verified present and `.env`, `node_modules`, and report Markdown files confirmed excluded.

---

## 5. Honest Scope & Pending / Untested Items

- **Biometric face verification:** Remains **strictly disabled (`face_verification_enabled = 0`)** pending explicit owner approval of provider, pricing, consent, and minor-safeguard architecture.
- **Not executed in this CLI environment:**
  - **Physical mobile device live camera testing** (front/rear camera switching, iOS Safari / Android Chrome permission prompts, HTTPS LAN testing — camera access requires HTTPS or `localhost`).
  - **Visual multi-viewport screenshot testing** across all 16 viewports (320px–2560px) and light/dark visual rendering inspection in a live browser.
  - **Live cPanel production deployment** (`https://acesd.in`) — no live server changes were made.
  - **Interactive JS wizard stepping / modal click-through** inside a real browser (verified via source inspection, build bundling, and rendered HTML assertions; live browser smoke test recommended before production launch).
- **`.env` untouched.** All existing credentials, certificate artwork, verification tokens, and ACETECH integration remain intact.

---

## 6. Four-Step Registration Wizard Upgrade & Navbar Verification Review (2026-12-25)

### Changes Applied
- Converted all registration and edit wizards from **5 steps → 4 steps** (combined Photograph + Personal / Owner Details into Step 1 with a compact `.acesd-step1-photo-block` + `.acesd-step1-divider` layout; zero fields removed; unrelated `admin/courses/form.php` 5-step course wizard left untouched):
  - `includes/student_registration_form.php` (shared by `enroll.php`, `admin/students/add.php`, and `institute/students/register.php`):
    - **Step 1 — Personal Details** (Student Photograph + Full Name, Date of Birth, Gender)
    - **Step 2 — Contact & Address** (Mobile, Email, Address, City, State, PIN Code)
    - **Step 3 — Institute & Course** (Direct Registration — ACESD + Authorized Institutes picker, auto Centre Code, Course select)
    - **Step 4 — Review & Submit** (Section-wise Edit buttons `1/2/3`, declaration, Submit)
  - `includes/institute_registration_form.php` (shared by `become-a-partner.php` and `admin/centres/add.php`):
    - **Step 1 — Owner Details** (Owner Photograph + Owner / Director Full Name)
    - **Step 2 — Contact & Address** (Mobile, Email, Complete Address, City, State, PIN Code, Notes)
    - **Step 3 — Institute Details** (Institute Name, Institute Type, Reg./Trust No., Website URL, Courses for Authorization)
    - **Step 4 — Review & Submit** (Section-wise Edit buttons `1/2/3`, declaration, Submit)
  - `admin/students/edit.php`: **Step 1 — Personal Details** → **Step 2 — Contact & Address** → **Step 3 — IDs & Courses** → **Step 4 — Review & Save** (`data-wizard-mode="edit"`).
  - `admin/centres/form.php`: **Step 1 — Owner Details** → **Step 2 — Contact & Address** → **Step 3 — Institute Details** → **Step 4 — Review & Save**.
  - `includes/wizard_ui.php`, `assets/src/js/shared-forms.js`, `assets/src/css/registration-system.css`: Updated 4-step comments and added balanced Step 1 combined layout styles (light & dark mode).
- Note on Institute Panel edit forms: audited `institute/students/` — contains `register.php`, `bulk-register.php`, `index.php`, `completed.php`, `inquiries.php`, `inquiry_view.php`, `rejected.php`, `view.php`, `photo.php` (no separate `edit.php`). `register.php` inherits the 4-step wizard automatically.

### Navbar Test Failure Review (`verify-certificate.php`)
- Investigated the 2 earlier non-passing assertions on `verify-certificate.php`.
- Confirmed `verify-certificate.php` **intentionally** uses its own standalone minimal credential portal header (`Certificate Verification` + `Back to Website`, strict inline CSP, matching `verify/index.php`) rather than `public_header.php`. Kept `verify-certificate.php` intentionally untouched and updated test expectations accordingly so standard public pages (`index.php`, `courses.php`, `enroll.php`, `become-a-partner.php`, `track-application.php`) are verified for the 5-link standalone navbar while `verify-certificate.php` is verified for its standalone portal header and CSP.

### Fresh Verification Results (After 4-Step Update)
- **Zero stale 5-step references:** Verified across all 10 affected registration PHP/JS/CSS files (`admin/courses/form.php` untouched).
- **PHP Syntax (`php -l`):** **8 / 8** updated PHP files passed (`0` failures).
- **Vite Production Build:** `npm run build` (**973ms**) & `npm run verify:build` — **PASS** (`publicCss` 163.50 KB, `adminCss` 305.12 KB, `shared-forms` 30.17 kB / 9.04 kB gz).
- **Functional, DB, Navbar & HTTP Suite (`test_4step_and_navbar.php`):** **40 / 40 PASS (`FAIL=0`)** — including exact 4-step checks, combined Step 1 checks, sibling shared contact, auto-generated Reg/Enroll numbers, duplicate approval block, `track-application.php` privacy/headers, `application-acknowledgement.php` HTTP `403`, `face_verification_enabled = 0`, and exact baseline DB restore.
- **Headless Chrome CDP Interactive & 17-Viewport Responsive Suite (`cdp_4step_test.mjs`):** **20 / 20 PASS (`FAIL=0`)**:
  - `enroll.php`: 4-step init, strict empty photo CSS (`Remove Photo` & preview `display: none`, placeholder visible), `Form Completion` starts at `0%`, empty Next blocked, **Take Photo** opens real `#acesd-camera-modal` and closes cleanly, Step 1→4 progression & dynamic Review summary population, declaration hits `100%` green, Review **Edit** returns to Step 1 preserving entered data, navbar `Login / Account` dropdown opens/closes cleanly.
  - `become-a-partner.php`: 4-step init on `Owner Details` with `Remove Photo` hidden.
  - Zero horizontal overflow across **17 viewports** (`320, 360, 375, 390, 412, 430, 480, 640, 768, 820, 844×390, 1024, 1280, 1366, 1440, 1920, 2560`) + dark mode (`390px` & `1366px`) on `enroll.php`, `become-a-partner.php`, and `track-application.php`.
  - **0** JS page exceptions, **0** application console errors.
- **Still Pending (Hardware / External):** Physical mobile device live camera capture/front-rear switching over HTTPS, live cPanel production deployment (`https://acesd.in`), and biometric provider approval.
- **Updated Release Package:** `ACESD-FINAL-RELEASE.zip` (**2.99 MB**, **295 entries**), independently extracted and verified clean.


---

## Request 4 Upgrade — Review Redesign, Direct PDF Acknowledgement, Masked Tracking & Delayed Enrollment Number (2026-12-25)

1. **Step 4 Review & Submit Redesign** (`includes/student_registration_form.php`, `includes/institute_registration_form.php`, `assets/src/css/registration-system.css`, `assets/src/js/shared-forms.js`):
   - Added compact `Review Your Application` / `Step 4 of 4` header, applicant/owner hero summary card, section cards with icons and Edit buttons returning to Steps 1–3 without clearing data, and a dedicated **Declaration Card**.
2. **Required Declaration Validation (Client + Server)**:
   - Exact message: `"Please confirm the declaration before submitting your application."`
   - Red card border, error icon, `role="alert"` / `aria-live="assertive"` / `aria-describedby`, smooth scroll + focus on checkbox, instant clear on check, and strict server-side enforcement (`declaration_consent`).
3. **Top-Level Success Modal Overlay**:
   - Reparented modal directly under `document.body` (`z-index: 2000`, dimmed blurred backdrop) and rendered outside `<main>` in `enroll.php` and `become-a-partner.php` so the sticky navbar never appears above the overlay.
   - Modal widened to `640px` (`is-wide`) with equal-width horizontal **`Download Acknowledgement`** and **`Print Acknowledgement`** buttons on desktop (`>= 560px`) and full-width stacked buttons on mobile.
4. **Direct Server-Side PDF Acknowledgement (`functions/pdf_acknowledgement.php`) & Separate Print (`application-acknowledgement.php`)**:
   - Zero-dependency, cPanel-compatible pure-PHP A4 PDF 1.4 generator embedding actual `assets/images/acesd-logo.jpg` JPEG (`DCTDecode`), tracking URL, contact info, and mandatory disclaimer (`"This is an application acknowledgement, not a certificate or proof of admission."`).
   - `?download=1` returns `application/pdf` attachment (`ACESD-Acknowledgement-{REF}.pdf`) directly with loading state & double-click guard (no print dialog, no new tab).
   - `?print=1` renders clean A4 print view in a hidden same-origin iframe preserving the modal.
   - Strictly gated by authorized `$_SESSION['last_app_ack']` (HTTP `403` otherwise).
5. **Tracking Page No Auto-Fill + Redesign + Server-Side Masking (`track-application.php`)**:
   - Removed all `$_SESSION['track_app_prefill']` auto-fill and ignored URL query parameters; input always starts empty on GET with clean empty state.
   - Added server-side PHP masking (`maskTrackName`, `maskTrackMobile`, `maskTrackEmail`, `maskTrackDob`, `maskTrackLocation`); original PII never appears in HTML, JSON, data attrs, JS, or storage.
   - Added privacy notice: `"Personal information is partially hidden to protect your privacy."`
6. **Compact Same-Row Label-Value View Pages (`assets/src/css/view-ui.css`)**:
   - Tightened card padding and typography (`14–15px` headings, `12–13px` muted labels, `13–14px` medium-bold values) keeping label and value on the **same row** across desktop, tablet, and mobile with natural wrapping.
7. **Delayed Enrollment Number Lifecycle**:
   - See [ENROLLMENT_NUMBER_LIFECYCLE_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/ENROLLMENT_NUMBER_LIFECYCLE_REPORT.md).
8. **Release Package**:
   - `ACESD-FINAL-RELEASE.zip`: **3.01 MB**, **296 entries**, zero `.env` or excluded files, `functions/pdf_acknowledgement.php` verified inside archive.


---

## Update — PDF Download Root-Cause Fix & Official A4 Design (2026-12-25)

- Fixed `Undefined constant "ROOT_PATH"` (`BASE_PATH`) in `application-acknowledgement.php` — direct PDF download now returns HTTP `200` `application/pdf` attachment cleanly (`23/23` live HTTP tests passed).
- Fixed `institute_inquiries.phone` → `mobile` SQL error in `track-application.php` and fixed `$publicShell['company']` keys on both pages.
- Redesigned both PDF and Print Acknowledgement into one consistent official A4 institutional document (no rounded dashboard cards, hairline label-value table, flush-right reference, single-page fit). See [ACKNOWLEDGEMENT_PDF_FIX_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/ACKNOWLEDGEMENT_PDF_FIX_REPORT.md).


---

## Update — Smart Tracking Handoff & Unified Public Navbar (2026-12-25)

- Added secure one-time `POST` session handoff (`prefill_from_modal` + CSRF + `hash_equals()` opaque token, 303 PRG, zero ref in URL, no auto-submit, separate from `last_app_ack`). Normal tracking visits remain strictly empty.
- Unified `includes/public_header.php` across all public pages including `verify-certificate.php` and `verify/index.php`, with prominent **`Register Student`** primary navy `#0B1F3A` CTA on both desktop and mobile (collapsed bar shows `Register` below `420px`).
- Removed inline `<script>` from `track-application.php` into `assets/src/js/public.js` for strict CSP compliance.
- Highlighted **`Start Your Learning Journey`** + primary **`Register Student`** button in the homepage hero (`index.php`).
- See [PUBLIC_NAVIGATION_AND_SMART_TRACKING_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/PUBLIC_NAVIGATION_AND_SMART_TRACKING_REPORT.md).


---

## Update — Modern Tracking Portal & Auto-Check Workflow (2026-12-25)

- Modal **Track Application** handoff now automatically displays the full application status, overview, journey timeline, and masked cards immediately with no extra click.
- Redesigned `track-application.php` with `assets/src/css/tracking-portal.css`, custom inline validation/warning/error states, mobile Timeline-first ordering, and full dark-mode support (`18/18` PHP tests + `7/7` CDP tests + visual screenshot verification passed).


---

## Update — Application Tracking Modal Redesign (2026-12-25)

All successful tracking lookups and warnings now open inside a shared `.acesd-success-modal` dialog matching the Student Registration Success modal design, with strict data minimization (masked Name, Mobile, Email, Selected Courses, Institute Details, Timeline) and zero inline details below the search form. See [APPLICATION_TRACKING_MODAL_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/APPLICATION_TRACKING_MODAL_REPORT.md).


---

## Update — Compact Inline Application Tracking Page (2026-12-25)

Removed all tracking result/warning/error modals (`#track-result-modal`, `#track-warning-modal`, `.acesd-tm-*`, `[data-modal-try-again]`, `[data-modal-retry]`) while keeping Student Registration Success and Become a Partner Success modals intact. Results and warnings now render directly below the search form in a compact `#track-result-card` (`max-width: 880px`, horizontal 3-step stepper on desktop/tablet, vertical timeline on mobile, strict server-side PII masking & data minimization). See [COMPACT_APPLICATION_TRACKING_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/COMPACT_APPLICATION_TRACKING_REPORT.md).
