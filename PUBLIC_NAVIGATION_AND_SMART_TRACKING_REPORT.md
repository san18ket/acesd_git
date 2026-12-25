# ACESD — Public Navigation & Smart Application Tracking Report

**Date:** 2026-12-25  
**Scope:** One-time secure Application Reference Number autofill handoff from registration success modals, unified single-source-of-truth public navbar with prominent `Register Student` CTA across all public routes (including certificate verification pages), and enhanced homepage hero registration visibility.

---

## 1. Smart Application Reference Number Autofill (One-Time Session Handoff)

- **Why:** Clicking **Track Application** immediately inside a registration success modal should prefill that exact newly submitted Application Reference Number, while normal visits (navbar, mobile drawer, footer, direct URL, header tracking links) must always open **empty**.
- **Security Design:**
  - `enroll.php` and `become-a-partner.php` generate a fresh random 32-hex opaque token (`$_SESSION['track_handoff_token']`) paired with `$_SESSION['track_handoff_ref']` — kept strictly separate from `$_SESSION['last_app_ack']` (used exclusively for PDF/print acknowledgements).
  - `includes/success_modal.php` renders the **Track Application** button as a `POST` form (`action="prefill_from_modal"`, `csrf_token`, `handoff_token`) to `track-application.php`.
  - `track-application.php` validates CSRF + `hash_equals()` token match, **immediately unsets both session keys** (preventing replay or stale references), sets a single-request `$_SESSION['track_modal_prefill']`, and performs a **303 PRG redirect** to `track-application.php` (zero reference number in URL parameters).
  - On the immediate redirected GET, `track-application.php` consumes and unsets `$_SESSION['track_modal_prefill']`, populates `#reference_no`, displays **`"Your application reference has been filled automatically."`**, and **does NOT auto-submit**.
  - Editing `#reference_no` immediately hides the autofill notice (`assets/src/js/public.js`, 100% CSP-compliant with zero inline `<script>`).
  - Refreshing or opening `track-application.php` normally yields an **empty** input with placeholder `APP-2026-0002`.
  - The handoff token cannot access `application-acknowledgement.php?download=1` (HTTP `403`).

---

## 2. Unified Public Navbar (`includes/public_header.php`)

Single centralized component rendered across **all** public website routes:
- `index.php`, `courses.php`, `syllabus.php`, `enroll.php`, `become-a-partner.php`, `track-application.php`, `verify-certificate.php`, `verify-institute.php`, `student-login.php`, and `verify/index.php`.
- **Excluded properly:** PDF downloads, printed acknowledgements, printed certificates, API/AJAX endpoints, Admin Panel, and Institute Panel.

### Layout
- **Desktop (`>= 1280px`) — single horizontal row:**
  - Left: ACESD Logo + Company Name + tagline (`CSE Tuition & Certification`).
  - Center: Strictly 5 standalone links — `Home`, `Courses`, `Verify Certificate`, `Track Application`, `Become a Partner` (zero `#id` section links).
  - Right: Theme toggle + `Login / Account` dropdown (`Institute Login`, `Student Login` — `Register Student` removed from inside) + prominent navy `#0B1F3A` **`Register Student`** primary button (`user-plus` icon).
- **Mobile & Tablet (`< 1280px`):**
  - Closed bar: Logo + Name | Always-visible **`Register Student`** button (`Register` below `420px`, `aria-label="Register Student"`) | Hamburger menu button.
  - Drawer: 5 standalone page links, `Institute Login`, `Student Login`, Light/Dark Mode toggle, Escape/outside-click/backdrop close handling.

### Verification Portal Compatibility (`verify/index.php` & `verify-certificate.php`)
- `verify-certificate.php` now uses `includes/public_header.php`, `public.css`, `public.js`, and `includes/public_footer.php`, preserving full POST/CSRF/rate-limit/redirect verification behavior.
- `verify/index.php` integrates the exact same `includes/public_header.php` using self-hosted `public.css` + `public.js` while keeping `ACESD_VERIFICATION_PORTAL = true` (zero session cookies, zero third-party scripts, `noindex`, `no-store`, `no-referrer`, `frame-ancestors 'none'`).

---

## 3. Homepage Hero & Course Pages Visibility

- Updated `index.php` hero with **`Start Your Learning Journey`** supporting text and made **`Register Student`** the primary navy `#0B1F3A` CTA alongside secondary **`Explore Courses`**, keeping the right-column certificate verification card completely intact.
- Preserved `includes/course_card.php` (`Enroll` → `enroll.php?id=...`) and `syllabus.php` (`Enroll Now` → `enroll.php?id=...`) without duplicating buttons or changing the 2-column mobile grid.

---

## 4. Modified Files

- `includes/public_header.php`
- `includes/success_modal.php`
- `assets/src/css/registration-system.css`
- `assets/src/js/public.js`
- `enroll.php`
- `become-a-partner.php`
- `track-application.php`
- `index.php`
- `verify-certificate.php`
- `verify/index.php`
- `create_release.ps1`

---

## 5. Verification Summary

- **PHP Syntax Lint (`php -l`)**: 8/8 modified PHP files passed.
- **Vite Production Build & Verify**: Passed (`1.81s`, `publicCss-Bx-rpDj6.css`, `publicJs-Byx1cpjG.js`).
- **PHP Smart Tracking & Unified Navbar Suite (`test_request6.php`)**: **22/22 passed, 0 failed**.
- **Release Package**: `ACESD-FINAL-RELEASE.zip` rebuilt and verified.
- **Pending Manual Checks**: Physical mobile device camera capture over HTTPS and live cPanel production deployment checks.


---

## Update — Automatic Status Checking & Portal Redesign (2026-12-25)

Upgraded `track-application.php` so the one-time modal handoff now **automatically retrieves and displays the latest application status, overview, timeline, and masked cards** immediately after the `303` PRG redirect (zero extra click required). Normal visits remain strictly empty. See [APPLICATION_TRACKING_REDESIGN_REPORT.md](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/APPLICATION_TRACKING_REDESIGN_REPORT.md).
