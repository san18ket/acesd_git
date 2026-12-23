# ACESD — Public Website Mobile-First Responsive Redesign Report

**Date:** 2026-12-23  
**Project Root:** `e:\All-Projects\MY-PROJECTS\PHP-Projects\acesd-project`  
**Release Package:** `ACESD-FINAL-RELEASE.zip` (**2.94 MiB** / 3,087,767 bytes, 287 POSIX `/` entries)

---

## 1. Summary of Improvements

The complete ACESD public website was redesigned mobile-first while preserving existing ACESD branding (navy `#0B1F3A`, teal `#1C5973`, orange `#ff7a2f`), light and obsidian-teal dark themes, dynamic database content, approved A4 certificate design, and all business functionality.

### Key Deliverables Implemented

1. **Responsive Header & Mobile Navigation (`includes/public_header.php`):**
   - Below `1280px` (`xl`), the closed header strictly renders **only** `[Logo] [Company Name] [Hamburger]`.
   - Mobile drawer includes Home, Courses, Certificate, Verify Certificate, Become a Partner, Contact Us, Institute Login, Student Login, Register Student, and the Light/Dark theme switch.
   - Outside click, Escape key, link click, and resize >= `1280px` close the drawer, unlock body scroll (`n3-menu-open`), and restore focus to the hamburger button.
   - Desktop horizontal navigation spacing tuned at `1280px` (`xl`) and expanded at `1536px` (`2xl`) to guarantee zero header overflow at `1280×720`.

2. **Mobile-First Hero & Direct Fast-Track Verification (`index.php`, `assets/src/js/public.js`):**
   - Removed forced viewport height on mobile (`min-height: 0` below `1024px`) and tightened entrance animation delays (`0s–0.14s`) for crisp immediate paint.
   - Rewired `#hero-verify-form` from `GET` + inline AJAX to **`POST` with CSRF token** submitting directly to `verify-certificate.php`.
   - Label: `Enrollment Number`, input `name="enrollment_no"`, placeholder `Enter Enrollment Number`, mobile stacked full-width / desktop inline.
   - Valid submissions `302`-redirect directly to `/verify/c/{64-hex-token}` with the enrollment number absent from the resulting URL.
   - Hero statistics use a crisp **2-column mobile grid** (`grid-cols-2 sm:flex`) with `Reg. E-3864` spanning cleanly on narrow screens.

3. **Touch-Accessible 5-Step CSE Pathway (`index.php`, `assets/src/css/public.css`, `assets/src/js/public.js`):**
   - Preserved existing isometric stack hover interaction and floating orbit cards on `>= 640px`.
   - Added a dedicated mobile `#mobile-pathway-panel` (`< 640px`) with 5 touch-friendly step selector pills (`01`–`05`) and a live detail card, supporting tap, keyboard arrows (`ArrowLeft`/`ArrowRight`/`Home`/`End`), and reduced motion.
   - Hid the desktop `#core-hint` overlay on `< 640px` so nothing overlaps the mobile pathway tabs.

4. **Mandatory Two-Column Mobile Course Grid (`includes/course_card.php`, `index.php`, `courses.php`, `assets/src/css/public.css`, `assets/src/js/public.js`):**
   - Replaced flex-wrap fixed-width cards with CSS Grid across homepage and `courses.php`:
     - `< 640px` (including **`320px`**): **2 columns** (`grid-cols-2 gap-2.5`)
     - `640px–1023px`: **3 columns** (`sm:grid-cols-3 sm:gap-4`)
     - `>= 1024px`: **4 columns** (`lg:grid-cols-4 lg:gap-5`)
   - Cards display `aspect-[16/10]` thumbnail with lightweight fallback icon, high-contrast category pill (`.course-cat-pill` styled for both light and dark modes), title, duration, `Certified` indicator, optional fee (only when `show_fees` is enabled and fee > 0), and bottom-aligned equal-height `Syllabus` / `Enroll` buttons.
   - Updated `getCoursesPerRow()` in `public.js` to match (`2` < 640, `3` 640–1023, `4` >= 1024).

5. **Compact Collapsible Mobile Footer (`includes/public_footer.php`, `assets/src/css/public.css`, `assets/src/js/public.js`):**
   - Grouped the 3 footer navigation columns inside accessible `<details data-footer-acc>` accordions collapsed on mobile (`< 768px`) and auto-expanded on desktop (`>= 768px`).
   - Reduced dithered brand band height on mobile (`h-28 sm:h-40 md:h-52`) with touch-friendly `44px` controls.

6. **Courses, Syllabus, Registration, Verification & Login Polish:**
   - `courses.php`: Horizontal scrollable category pill strip on mobile (`acesd-scroll-pills`), `16px` mobile search input, 2-column mobile grid.
   - `syllabus.php`: Lazy thumbnail, safe word wrapping (`acesd-wrap-anywhere`), `min-h-12` accordion buttons, compact mobile card padding.
   - `become-a-partner.php`: Stacked full-width mobile hero actions, `min-h-11` `16px` mobile directory filter inputs.
   - `verify-institute.php`: `16px` mobile input, safe wrapping for institute names.
   - `studentverification.php`: `16px` mobile input, compact header button linking to `verify-certificate.php`.
   - `student-login.php`: `size-11` password visibility toggle, `.acesd-logo-badge` dark-mode logo contrast fix.
   - `login.php` & `institute/login.php`: Fixed broken logo image fallback when `resolveUploadUrl('company', ...)` returns empty string (now falls back to `assets/images/acesd-logo.jpg`).
   - `assets/src/css/public.css`: Added dark-mode overrides for `.bg-white/75`, `.course-cat-pill`, `#shared-student-reg-form`, `#shared-institute-reg-form`, status pills (`emerald`/`amber`/`red`), mobile pathway tabs, and footer accordions.

---

## 2. Modified Files Inventory

| File | Purpose |
| --- | --- |
| `assets/src/css/public.css` | Fluid gutters (`12px` at `320px`, `28px` at `1024–1399px`, `56px` at `1400px+`), CSS Grid `.course-grid-card`, `.acesd-scroll-pills`, `.mobile-pathway-tab`, `.footer-acc`, faster hero entrance, dark-mode overrides for forms, badges, stats, and pathway |
| `assets/src/js/public.js` | Direct `POST` hero verification handler (no AJAX interception), mobile pathway pill sync & keyboard nav, footer accordion sync, updated `getCoursesPerRow()` (`2/3/4`) |
| `includes/public_header.php` | Tuned `xl:`/`2xl:` desktop nav spacing so `1280×720` has zero header overflow |
| `includes/public_footer.php` | Collapsible `<details>` nav groups on mobile, compact `.df-band`, touch-friendly controls |
| `includes/course_card.php` | Compact 2-col-ready card with `duration`, `.course-cat-pill`, optional fee (`show_fees`), equal-height bottom-aligned actions |
| `index.php` | Direct `POST` + CSRF `#hero-verify-form`, 2-col mobile hero stats, `#mobile-pathway-panel`, CSS Grid `#courses-grid`, horizontal mobile category strip, lazy specimen image, compact `#how-it-works` & `#contact` |
| `courses.php` | CSS Grid `#courses-grid`, horizontal mobile category strip, `16px` mobile search input |
| `syllabus.php` | Compact mobile padding, `min-h-12` accordion buttons, `acesd-wrap-anywhere`, lazy summary image |
| `become-a-partner.php` | Full-width stacked mobile hero CTAs, `16px` `min-h-11` directory filter controls |
| `verify-institute.php` | `16px` mobile input, safe name wrapping |
| `studentverification.php` | `16px` mobile input, compact header link to `verify-certificate.php` |
| `student-login.php` | `size-11` password toggle, `.acesd-logo-badge` dark-mode contrast |
| `login.php` | Safe fallback to `assets/images/acesd-logo.jpg` when company upload path is empty |
| `institute/login.php` | Safe fallback to `assets/images/acesd-logo.jpg` when company upload path is empty |

---

## 3. Build & Verification Results

### Asset Build & Syntax Validation
- `npm run build` + `npm run verify:build`: **PASS** (`881ms`)
  - `publicCss`: **112.86 KB** (21.11 KB gzip)
  - `publicJs`: **65.61 KB** (18.66 KB gzip)
  - `frontendCss`: **30.13 KB** (7.19 KB gzip)
  - `authCss`: **104.77 KB** (28.90 KB gzip)
  - `adminCss`: **269.31 KB** (57.44 KB gzip)
- `php -l` across all 18 public PHP files & includes: **18/18 PASS (0 errors)**.

### Automated Functional Hero Verification Test (`test_hero_post_verify.php`)
- **20/20 PASS** using isolated temporary DB records (deleted cleanly in `finally`):
  - Homepage `HTTP 200`, `#hero-verify-form` uses `POST` → `verify-certificate.php`, `name="enrollment_no"`, `CSRF` token length 64.
  - Empty `POST` → `HTTP 400`; invalid enrollment `POST` → `HTTP 404` (`Certificate Not Verified`); invalid CSRF → `HTTP 403`.
  - Valid enrollment with surrounding spaces → **`HTTP 302`** to `/verify/c/{64-hex-token}` (enrollment number absent from URL) → **`HTTP 200`** showing `Certificate Verified` and `X-Robots-Tag: noindex, nofollow, noarchive`.

### Chrome CDP Responsive Audit (17 Homepage Viewports + 10 Public Pages × 6 Viewports)
- **0 failures, 0 console errors, 0 JS exceptions, 0 HTTP 4xx/5xx asset failures.**
- Homepage verified at: `320×700`, `360×740`, `375×812`, `390×844`, `412×915`, `430×932`, `480×800` (**2/2 cols**, equal height, no overflow), `640×900`, `768×1024`, `820×1180`, `844×390` landscape (**3/3 cols**, equal height, no overflow), `1024×768`, `1280×720`, `1366×768`, `1440×900`, `1920×1080`, `2560×1440` (**4/4 cols**, equal height, zero header overflow, logo loaded).
- Additional public pages (`courses.php`, `syllabus.php?id=1`, `enroll.php`, `become-a-partner.php`, `verify-certificate.php`, `verify-institute.php`, `studentverification.php`, `student-login.php`, `login.php`, `institute/login.php`) checked at `320`, `390`, `844×390`, `768`, `1366`, `1920`: **60/60 zero overflow**.
- Interactive mobile check (`390×844`): hamburger drawer opened (9 links, scroll lock active), Escape closed drawer and restored focus, mobile pathway tab `03` activated `Practical Coding Lab` with `Core Lab` badge, dark mode toggled & persisted across reload.

### Screenshots Captured (Stored Outside Production Package)
Directory: `C:\Users\Lenovo\.gemini\antigravity\brain\4fba7696-bb73-45d4-b723-41b2181cf758\scratch\public_redesign_shots\`
- `home_320x700_hero.png`, `home_320x700_courses_2col.png`
- `home_390x844_hero_light.png`, `home_390x844_hero_dark.png`, `home_390x844_courses_light.png`, `home_390x844_courses_dark.png`, `home_390x844_footer_light.png`, `home_390x844_drawer_light.png`
- `home_768x1024_tablet.png`, `home_1366x768_desktop.png`, `home_1920x1080_large.png`
- `courses_390x844.png`, `courses_390x844_dark.png`, `syllabus_390x844.png`, `enroll_390x844.png`, `partner_390x844.png`, `student-login_390x844.png`, `admin-login_390x844.png`, `inst-login_390x844.png`

### Issues Discovered & Fixed During Visual Inspection
1. `1280×720` desktop navbar overflow → fixed with tighter `xl:` gap/padding & `28px` gutter at `1024–1399px`.
2. Dark-mode hero stats cards (`bg-white/75`) stayed light gray → added `.bg-white/75` override in `public.css`.
3. Dark-mode course category pill (`bg-white/92 text-[#0B1F3A]`) turned dark-on-dark → added `.course-cat-pill` high-contrast dark rule.
4. Mobile `#core-hint` overlapped `#mobile-pathway-tabs` → hid `#core-hint` below `640px`.
6. **Full Homepage Visual Redesign:** Replaced legacy beige wireframe/inline-SVG hero cube in `index.php` with a modern `#0B1F3A` / `#F4F7FB` / `#1C5973` / `#D4A843` / `#ff7a2f` executive layout featuring an embedded Official Digital Registry verification card (`POST` + CSRF → `/verify/c/{token}`), unified interactive 5-step pathway switcher, 4-item trust strip, modern 4-step journey, elevated certificate showcase, Authorized Partner CTA banner, and crisp Head Office + map card. Fixed dark-mode `Register Student` button contrast and untruncated `Live Courses` / `Verified Cert` stat labels at `320px` and `1366px`.

---

## 4. Production Package Verification

- `ACESD-FINAL-RELEASE.zip`: **2.94 MiB** (`3,087,767 bytes`), **287 entries**
- POSIX `/` entry paths: **0 backslashes**
- Exclusions verified: `.env` = 0, `node_modules` = 0, `.git` = 0, nested `.zip` = 0
- Isolated extraction check: `assets/dist/.vite/manifest.json` references verified (**0 missing**), `php -l` on extracted entry points (**0 errors**).

---

## 5. Testing Limitations & Restrictions Observed

- Responsive viewport checks used **automated Chrome CDP device emulation** (not physical Android/iOS hardware or live Safari/Edge browsers).
- Live cPanel HTTPS deployment and production database records were untouched per restrictions; `.env` was not modified.
