# ACESD — Complete Registration Redesign & Integrated Certificate Face Verification Report

**Date:** 2026-12-25  
**Schema Version:** `23` (`LATEST_SCHEMA_VERSION = 23`)  
**Release Package:** `ACESD-FINAL-RELEASE.zip` (`2.96 MB`, `291` entries)  
**Biometric Integration Status:** **Disabled — Pending Explicit Owner Approval**

---

## 1. Initial Source-Code Audit Findings

Before editing, all required registration, verification, upload, validation, authentication, settings, and Vite assets were inspected:

- **Duplicate / legacy client code:** `assets/src/js/public.js` contained 579 lines of dead two-tab Self/Institute registration handlers (`#enroll-self-form`, `#enroll-institute-form`), duplicate `#partner-application-form` submit logic, and duplicate modal bindings.
- **Missing Direct Registration option:** `enroll.php` / `includes/student_registration_form.php` forced selection of an authorized partner centre (`centre_id > 0`), preventing direct ACESD student registrations.
- **Blocked sibling registrations (duplicate email/mobile checks):**
  - `functions/inquiries.php` (`createInquiry()`) blocked pending inquiries with matching `email` or `mobile` on the same course.
  - `institute/students/bulk-register.php` blocked CSV rows with matching `email` or `mobile` within the CSV or against existing `student_courses`.
  - Database audit confirmed `students` and `student_inquiries` already had **no** UNIQUE indexes on `email` or `mobile` (only `student_id`, `reg_no_unique`, `enr_no_unique`, `application_no`, `idempotency_key`, `certificate_id`, `verification_token`, `centre_code`, `authorization_ref`, `institute_accounts.username`, `institute_accounts.email`, and `student_accounts.account_code` / `student_accounts.email`).
- **Form ordering mismatch:** Photograph uploaders were positioned mid-form rather than immediately below a live completion progress bar.
- **Admin edit form defects:** `admin/students/edit.php` had a duplicate `"Student ID"` input and dead inline `AcesdImagePreview` JS; `admin/centres/form.php` lacked progress tracking and a reusable success modal.
- **Certificate verification portal:** `verify/index.php` (`/verify/c/{64-hex-token}`) is the single canonical result page for both QR scans and manual lookups (`verify-certificate.php` 302-redirects to `/verify/c/{token}`).

---

## 2. New Reusable Components Created

| File | Purpose |
|---|---|
| [registration_progress.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/includes/registration_progress.php) | Reusable accessible sticky live completion progress bar (`role="progressbar"`, `aria-valuenow`, emerald green at 100%). |
| [success_modal.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/includes/success_modal.php) | Reusable accessible success modal with animated checkmark SVG, Copy Ref button, focus trap, Escape close, dark mode, reduced-motion support, and zero external libraries. |
| [registration-system.css](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/assets/src/css/registration-system.css) | Unified design system (`#0B1F3A` navy, `#1C5973` teal, `#16A34A` complete green), container-query responsive 1→2→3-column grids, 44px+ touch targets, 16px mobile inputs, sticky progress offsets, dark mode, and modal animations. |
| [face_verification.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/functions/face_verification.php) | Server-side `app_settings` helpers, real-image validator (rejects missing/traversal/placeholder/corrupted files), and strict biometric eligibility gate. |
| [023_student_shared_contact_and_face_verification_defaults.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/database/migrations/023_student_shared_contact_and_face_verification_defaults.php) | Additive migration ensuring no contact-only UNIQUE index blocks shared student email/mobile and seeding face verification defaults strictly disabled (`pending_approval`). |

---

## 3. Modified Files & Workflow Upgrades

- **Unified Student Registration ([enroll.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/enroll.php), [student_registration_form.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/includes/student_registration_form.php), [api/partner.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/api/partner.php)):**
  - Single unified form (no Self/Institute tabs, no extra promotional sidebar).
  - Searchable institute picker containing **Direct Registration — ACESD** (`centre_id = 0`, routed to Main Admin `student_inquiries` with admin notification) plus all active Authorized Training Institutes (auto-displaying Centre Code, routing explanation, and authorized courses).
  - Strict server-derived routing — client-submitted `centre_code` and `registration_source` are ignored; institute context strictly enforces `INSTITUTE_CENTRE_ID`.
  - Strict section order: Heading → Sticky Progress Bar → Student Photograph (top) → Personal → Contact → Address → Institute & Course → Declaration & Submit.
  - PRG + one-time session flash opens the reusable **Registration Successful!** modal.
- **Public Partner Registration ([become-a-partner.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/become-a-partner.php), [institute_registration_form.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/includes/institute_registration_form.php)):**
  - Unified design system, sticky progress bar, owner photo at top, Owner → Contact → Institute & Courses (searchable multi-select) → Address → Additional Notes → Declaration & Submit.
  - Preserves pending review workflow (no auto-approval).
- **Main Admin & Institute Panel Forms ([admin/students/add.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/admin/students/add.php), [admin/students/edit.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/admin/students/edit.php), [admin/centres/add.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/admin/centres/add.php), [admin/centres/form.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/admin/centres/form.php), [functions/centres.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/functions/centres.php), [institute/students/register.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/institute/students/register.php)):**
  - Consistent layout, sticky progress bar (initialized from saved values on edit), photo upload at top, loading spinner, and role-appropriate success modals (`View Student`, `Add Another`, `Back to List`).
  - Removed duplicate Student ID input and dead inline preview script from `admin/students/edit.php`.
  - Preserved certified-course locks, permissions, read-only view mode, and institute ownership isolation.
- **Shared Photo Uploader ([photo_upload.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/includes/photo_upload.php)) & Shared JS Engine ([shared-forms.js](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/assets/src/js/shared-forms.js)):**
  - Circular portrait preview with explicit **Take Photo** (`capture="user"`, never auto-activates camera) and **Choose Photo** buttons, Change/Remove controls, drag & drop, live 0–100% progress calculation, reset confirm, unsaved changes warning, scroll-to-first-error, and double-submit loading guard (`Submitting...` / `Saving...`).
- **Removed Duplicate JS Code:** Removed 579 lines of unused two-tab registration and modal code from [public.js](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/assets/src/js/public.js).
- **Shared Student Contact Support ([inquiries.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/functions/inquiries.php), [bulk-register.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/institute/students/bulk-register.php), [student_accounts.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/functions/student_accounts.php), [student-login.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/student-login.php)):**
  - Siblings sharing a parent/guardian email and mobile number can now register for the same course across public, admin, institute, and bulk CSV workflows.
  - Exact matching `full_name + date_of_birth + course_id` triggers a non-blocking warning while `idempotency_key` prevents accidental duplicate submits.
  - Student login & password recovery now accept unique **Account Code (`ACC-...`)** or **Student ID (`STU-...`)** and reject ambiguous shared email matches rather than allowing cross-account login or reset.
- **Certificate Verification Eligibility Gate & Admin Settings ([verify/index.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/verify/index.php), [admin/settings/index.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/admin/settings/index.php)):**
  - Strictly hides the entire face verification section (zero markup, zero empty cards, zero "photo unavailable" messages, zero camera scripts) whenever ineligible or unapproved.
  - Main Admin settings card reuses `app_settings` (no extra tables) and keeps biometric processing locked off until a provider is explicitly approved and configured in `.env`.
- **Vite & Bootstrap ([config/bootstrap.php](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/config/bootstrap.php), [public.css](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/assets/src/css/public.css), [admin.css](file:///E:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/assets/src/css/admin.css)):**
  - Registered `face_verification.php` and imported `registration-system.css` into both public and admin CSS bundles.

---

## 4. Database Changes & Reason

- **Migration 023 (`023_student_shared_contact_and_face_verification_defaults.php`):**
  - Verifies (and drops only if present) any contact-only UNIQUE index on `students` or `student_inquiries`. Live `acesd_db` required zero index drops because none blocked contact fields.
  - Seeds `app_settings` rows: `face_verification_enabled='0'`, `face_verification_provider='none'`, `face_verification_approval_status='pending_approval'`.
  - Preserves all existing records, triggers (`trg_courses_bi_compat`, `trg_courses_bu_compat`), certificate tokens, ACETECH uniqueness (`uniq_source_student`), and all genuine unique keys.

---

## 5. Biometric Integration Evaluation & Approval Gate (Decision Required)

Automated face comparison **has NOT been implemented or enabled**. Below is the evaluation for your explicit approval before any student photo is sent to an external service:

### 5.1 Current Student Photograph Storage Audit
- Stored privately under `uploads/students/` (blocked from direct public indexing by `.htaccess`), served only via authenticated admin/institute scripts or short-lived HMAC-signed URLs (`student_photo.php`).
- Validated by extension, `finfo` MIME (`jpeg/png/webp`), `getimagesize`, and SHA-256 deduplicated random filenames.
- Uploading a registration photo does **not** currently record separate consent to biometric processing; a dedicated opt-in consent column/workflow is required before enabling matching.

### 5.2 Legal, Consent & Minor Safeguards (India DPDP Act 2023)
- Facial geometry/biometric matching constitutes sensitive personal data under India's **Digital Personal Data Protection Act, 2023 (DPDP Act)**.
- Requires explicit, informed, revocable **one-time or persistent biometric consent** separate from registration.
- **Minors (under 18):** Under Section 9 of the DPDP Act 2023, verifiable parental/lawful guardian consent is mandatory before processing a minor's biometric data, and tracking/behavioral monitoring of children is prohibited. ACESD must gate biometric verification off for minors unless verifiable parental consent is recorded.
- **Data Retention & Deletion:** Live camera captures must be discarded immediately after verification (default: zero permanent storage); store only minimal audit status (`passed` / `not_confirmed` / `error` + timestamp), never raw images or biometric templates in logs or URLs.

### 5.3 Managed Provider Comparison (cPanel Shared Hosting Compatible)

| Provider | Liveness Detection | Indicative Pricing (verify current region rates) | Data Residency / India | cPanel Compatibility |
|---|---|---|---|---|
| **AWS Rekognition (`CompareFaces` + `Face Liveness`)** | Yes (dedicated 3D Face Liveness session + confidence) | ~$0.001 / CompareFaces call; ~$0.015 / Face Liveness check (pay-as-you-go; free tier limited) | **`ap-south-1` (Mumbai)** | High (server-side HTTPS REST / AWS SigV4 via PHP cURL; short-lived browser session via official SDK/widget) |
| **Azure AI Face API + Liveness** | Yes (evaluated ISO 30107-3 PAD liveness) | ~$0.001–$0.0015 / verify call; Liveness per session (requires Microsoft Limited Access approval) | **Central India (Pune)** | High (HTTPS REST; **requires Limited Access application approval** — can delay rollout) |
| **FaceTec Server (Self-Hosted)** | Industry-leading 3D Liveness (ISO 30107-3 Level 1 & 2) | Commercial annual license (high cost for small/medium institutes) | Self-hosted | **Low on standard cPanel** (requires dedicated Docker/GPU/high-RAM VM, not shared hosting) |
| **Open-source / Browser-only JS models** | **No certified spoof-resistant liveness** | Free | Local | **Not recommended** (easily spoofed with printed photos/screens; violates security & bundle-size rules) |

### 5.4 Recommended Option
**AWS Rekognition (`ap-south-1` Mumbai)** paired with AWS **Face Liveness**, keeping API credentials strictly server-side and enforcing `CompareFaces` only after liveness passes.

### 5.5 False-Match / False-Rejection Handling
- Use strict high-similarity threshold (e.g., ≥90–95%) only after liveness passes.
- Return neutral wording ("Holder identity could not be confirmed") with a manual review option — **a face mismatch must NEVER invalidate an otherwise authentic certificate**.

### 5.6 Required `.env` Variables After Approval (NOT Added / `.env` Untouched)
```env
# Example only — do NOT commit secrets
AWS_REKOGNITION_REGION=ap-south-1
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
FACE_VERIFICATION_MIN_SIMILARITY=95
FACE_VERIFICATION_MIN_LIVENESS=85
```

### 5.7 Local / LAN HTTPS Note for Camera Testing
- Browser `getUserMedia()` camera access works on `https://acesd.in` and `http://localhost`, **not** over plain `http://192.168.x.x` LAN IPs on mobile phones. Testing mobile cameras on a local network requires a trusted HTTPS certificate (e.g., `mkcert` or staging HTTPS tunnel).

---

## 6. Test Results Summary (Honest Distinction)

### Verified Actually Executed
- **PHP syntax lint (`php -l`):** `27 / 27` modified/new PHP files passed (`0` errors).
- **Vite production build (`npm run build && npm run verify:build`):** Built cleanly in `1.39s`; `shared-forms` chunked at `5.75 KB` gzip; manifest & asset verification passed.
- **Database migration & automated functional/security suite (`test_suite.php`):** **`40 / 40` passed (`0` failed)**:
  - Migration `023` applied cleanly (`v23`), face verification disabled (`pending_approval`).
  - No contact-only UNIQUE indexes on `students` or `student_inquiries`; all genuine unique keys preserved (including `uniq_source_student`, `student_id`, `reg_no_unique`, `enr_no_unique`, `certificate_id`, `verification_token`, `centre_code`, `authorization_ref`).
  - CSRF rejection (`403`), idempotency duplicate-submit guard, invalid `centre_id` rejection.
  - **Sibling A + Sibling B** registered for the **same course** with the **same parent email & mobile** → both accepted with separate `application_no`s.
  - Exact matching `name + DOB + course` returned non-blocking duplicate warning.
  - Direct ACESD (`centre_id=0`) routed to Main Admin (`centre_id=NULL`, `registration_source='self'`, admin notification created); tampered `registration_source='institute'` overridden server-side.
  - Institute context tampered `centre_id=0` strictly forced to authenticated session `centre_id` with `registration_source='institute'`.
  - Photo validation rejected empty, traversal, placeholder, and missing filenames.
  - Valid, revoked, and invalid certificates all returned `eligible=false` for face verification while unapproved/disabled.
  - Form HTML order verified (`Progress → Photo → Personal → Contact → Address → Institute/Course`, legacy tabs removed, Take Photo & Choose Photo present).
- **Live local Apache HTTP checks:**
  - `enroll.php` → HTTP `200`, `0` PHP errors
  - `become-a-partner.php` → HTTP `200`, `0` PHP errors
  - `verify-certificate.php` → HTTP `200`, `0` PHP errors
  - `student-login.php` → HTTP `200`, `0` PHP errors
  - `/verify/c/{valid_token}` → HTTP `200`, `Certificate Verified`, `0` PHP errors, **0** face verification markup/camera scripts
  - `/verify/c/{invalid_token}` → HTTP `404`
- **Release Package:** `ACESD-FINAL-RELEASE.zip` regenerated (`2.96 MB`, `291` entries) and verified clean of `.env`, logs, dev scripts, and `node_modules`.

### Not Yet Performed (Pending Hardware / Browser / Provider Approval)
- Automated multi-viewport visual screenshot diffing across all 16 viewports (320px–2560px) in a live headless browser (note: CSS rules cover 320px–2560px with container queries and fluid breakpoints).
- Physical mobile device camera `capture="user"` testing & live landscape/portrait ergonomics.
- Live cPanel / production `https://acesd.in` deployment & SMTP delivery test.
- Live biometric liveness & face matching tests (intentionally blocked pending explicit provider approval).

---

## 7. Next Action Required from Owner

Please review Section 5 and reply with your explicit approval on:
1. Biometric provider choice (**Recommended: AWS Rekognition `ap-south-1` Mumbai + Face Liveness**).
2. Acceptable per-verification cost and monthly budget cap.
3. Consent & minor (`<18`) verification policy wording (DPDP Act 2023).
4. Confirmation to add server-side credentials to `.env` manually on the target server.

Until approved, all non-biometric upgrades are complete, tested, and packaged in `ACESD-FINAL-RELEASE.zip`, while face verification stays cleanly hidden and disabled.
