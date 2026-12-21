# ACESD — Complete Responsive Design & Upgrade Report

**Date:** 2026-12-21  
**Primary Brand Anchor:** `#0B1F3A` (ACESD Navy)  
**CSS Architecture:** Existing Tailwind CSS v4 + Vite 8 + vanilla JS (zero additional CSS frameworks introduced)

---

## 1. Confirmed Issues Found During Full Inspection & Baseline Browser Audit

1. **Public Navbar Overflow at `1024×768` (`lg:`):** Confirmed in headless Chrome CDP audit — desktop horizontal nav overflowed horizontally by 14px (`scrollWidth: 1038`, `innerWidth: 1024`) on pages without `overflow-x-clip` (`enroll.php`, `student-login.php`, etc.).
2. **Closed Mobile Public Navbar Had Extra Controls:** Closed mobile navbar previously displayed theme toggle, `Register Student`, and (at `768px`) `Institute Login` alongside the brand and hamburger menu.
3. **`login.php` Decorative Orbs Overflowed `body.scrollWidth` at All 13 Viewports:** `.orb2` and `.orb3` pushed `body.scrollWidth` from 320px up to 556px (and 2560px up to 2818px), previously masked by `overflow-x: hidden`.
4. **Institute Mobile Bottom Navigation (`institute/includes/bottom-navbar.php`) Was Unstyled:** Used `.mv-bottom-nav`, `.mv-bn-item`, `.mv-bn-fab`, `.mv-bn-fab-circle` which had **zero CSS rules** anywhere in the repository.
5. **Broken Internal Navigation Links Discovered:**
   - `admin/index.php` linked Top 5 Institutes to `centres/view.php?id=...` (missing; actual file is `centres/details.php`).
   - `institute/includes/navbar.php` linked notification bells to `notifications/index.php` (missing; actual file is `notifications.php`).
   - 10 institute files (17 links) pointed to `instituteUrl('dashboard.php')` (missing; actual file is `instituteUrl('index.php')`).
6. **Admin Login Missing Logo Fallback (`login.php`):** Showed monogram `A` ("Admin Portal") instead of `assets/images/acesd-logo.jpg` when company logo DB field was empty.
7. **Mobile Input Font Sizes & Touch Targets:** Several form inputs (hero verify input, student login inputs, institute login inputs, admin/institute filter inputs) used `< 16px` font sizes or `< 44px` heights on mobile.
8. **Certificate Preview Iframe Height on Mobile:** Static `500–580px` iframe heights created awkward aspect ratios on narrow phones (`320–430px`).
9. **Mobile Drawer Height Bug Caught in Visual Screenshot Inspection:** `ResizeObserver` on `<header>` shrunk `--n3-nav-space` dynamically while the mobile drawer expanded, cutting off the bottom half (`Student Login`, `Register Student`, `Appearance`) inside the drawer.

---

## 2. Implemented Fixes & Modified Files

### Shared Responsive Design System
- **[NEW]** `assets/src/css/responsive-system.css`: Fluid typography scale using CSS `clamp()` & `rem` (`--fs-hero`, `--fs-page`, `--fs-section`, `--fs-card`, `--fs-body`, `--fs-nav`, `--fs-input`, `--fs-helper`), brand navy `#0B1F3A`, `tabular-nums`, safe text wrapping helpers, `max(16px, 1rem)` mobile input sizing, accessible `:focus-visible` outlines, and `prefers-reduced-motion` support. Excluded completely from isolated certificate SVG & A4 print documents.
- Imported cleanly into `assets/src/css/public.css`, `assets/src/css/frontend.css`, `assets/src/css/auth.css`, and `assets/src/css/admin.css`.

### Public Website & Mandatory 3-Element Mobile Navbar
- `includes/public_header.php`: Closed navbar below `1280px` (`xl:`) strictly displays **ONLY** `[Company Logo] [Company Name] [Hamburger Menu]`. Desktop horizontal nav activates cleanly at `xl:` (`>= 1280px`). All navigation links (`Home`, `Courses`, `Certificate`, `Verify Certificate`, `Become a Partner`, `Contact Us`), `Institute Login`, `Student Login`, `Register Student`, and the `Appearance / Dark Mode` toggle live inside the mobile drawer.
- `assets/src/js/public.js`: Fixed `ResizeObserver` to track `<nav>` rather than expanding `<header>`, added body scroll lock (`html.n3-menu-open`), dynamic `aria-label` ("Open menu" / "Close menu"), backdrop click close, Escape key close with **focus restoration** to hamburger button, auto-close when resizing `>= 1280px`, and 1-column mobile course grid calculation.
- `assets/src/css/public.css`: Fixed mobile drawer fixed closed-bar `max-height` (`calc(100dvh - 64px)` / `72px` on `sm:`), added backdrop overlay styling, switched `.course-grid-card` to 1 column on `< 640px`, 2 columns on `640–1023px`, 3 columns on `1024–1279px`, 4 columns on `>= 1280px`, and applied fluid `--fs-hero`.
- `includes/course_card.php`: Upgraded mobile card headings (`17px`), body readability, wrapping (`acesd-wrap-anywhere`), and `44px` (`h-11`) buttons.
- `includes/public_footer.php`: Single-column stacking below `sm:`, stacked newsletter input/button below `400px`, `44×44px` mobile icon touch targets.
- `index.php`: Upgraded hero credential verification input/button to `44px` (`h-11`) and `16px` mobile input text.

### Authentication Pages
- `assets/src/css/auth.css`: Contained decorative orbs inside `.auth-orbs` (`position: fixed; inset: 0; overflow: hidden;`), removed `overflow-x: hidden` from `html, body`, switched to `min-height: 100dvh`, made inputs `16px` / `46px+`, password toggle `44×44px`, submit button `48px` with disabled loading state, clean mobile stacked card layout, and landscape phone support (`max-height: 540px`).
- `login.php`: Wrapped orbs inside `.auth-orbs`, added `data-auth-form`, added ACESD logo fallback when DB logo is empty, added minimal footer.
- `institute/login.php`: Contained ambient blobs inside fixed `overflow-hidden` layer, collapsed decorative overview bullets on mobile (`hidden lg:block`), added `Back to Website` button on mobile, upgraded inputs to `text-base min-h-12`, password toggle to `44px`.
- `student-login.php`: Upgraded login & recovery inputs to `text-base h-12` / `h-11` and password toggle to `size-10`.
- `assets/js/auth.js`: Added non-blocking submit loading state (`Signing in...`) for `[data-auth-form]`.

### Main Admin & Institute Admin Panels
- `assets/src/css/admin.css`: Imported `responsive-system.css`, removed `overflow-x: clip` shortcut, added `16px` / `44px` mobile rules for inputs/selects/filters and `min-height: 40px` for `.btn`.
- `admin/assets/css/sidebar_navbar.css`: Increased `.main-content` mobile bottom padding to clear `.notched-bottom-nav` + safe area (`96px + 20px + env(safe-area-inset-bottom)`), fluid mobile topbar brand title (`clamp(13.5px, 3.8vw, 15.5px)`).
- `assets/src/css/listing-ui.css`: Fluid `booking-kpi-val` with `tabular-nums` and `overflow-wrap: anywhere` so large currency figures fit cleanly inside 2-column mobile cards.
- `assets/src/js/admin.js`: Added modal focus management (`aria-modal="true"`, focus first interactive element on open, restore trigger focus on close).
- `admin/includes/mobile_topbar.php` & `institute/includes/navbar.php`: Enlarged mobile notification bell tap area (`42×42px`); fixed broken `notifications/index.php` → `notifications.php` in institute navbar.
- `institute/includes/bottom-navbar.php`: Replaced unstyled `.mv-bottom-nav` with the shared `.notched-bottom-nav` curved-notch mobile app shell (`Home`, `Students`, center `Menu` FAB, `Certificates`, `Payments`).
- `admin/index.php`: Fixed broken `centres/view.php` → `centres/details.php`; added `tabular-nums break-words` to financial KPI cards.
- `institute/index.php`: Added `tabular-nums break-words` to financial KPI cards.
- Fixed all 17 broken `instituteUrl('dashboard.php')` links → `instituteUrl('index.php')` across `institute/`.
- `admin/certificates/view.php`, `institute/certificates/view.php`, `admin/certificates/template.php`, `admin/certificates/signature.php`: Made screen-only preview iframes scale proportionally on mobile (`clamp(420px, 132vw, 760px)`). **Zero changes** made to `functions/certificate_renderer.php`, SVG geometry, Cormorant Garamond font, signature settings, or `@media print` A4 rules.

---

## 3. Automated & Visual Verification Matrix (Headless Chrome CDP)

Tested against local Apache (`http://localhost/MY-PROJECTS/PHP-Projects/acesd-project`) across **13 viewports**:
`320×568`, `360×800`, `375×812`, `390×844`, `414×896`, `430×932`, `768×1024`, `1024×768`, `1280×800`, `1366×768`, `1440×900`, `1920×1080`, `2560×1440`.

| Test / Check | Scope | Result |
|---|---|---|
| **Horizontal Overflow (13 viewports)** | 10 public & auth pages (`130` viewport checks) | **PASS** (`0` overflows) |
| **3-Element Closed Mobile Navbar (`< 1280px`)** | All public pages using `public_header.php` (`7` widths `< 1280px` each) | **PASS** (strictly Logo + Name + Hamburger) |
| **Mobile Hamburger Open/Close, Scroll Lock, Escape Focus Restore** | `index.php` at `390×844` | **PASS** (`scrollH: 568`, `clientH: 568`, `scrollLocked: true`, `focusRestored: true`) |
| **Visual Screenshot Inspection** | Mobile closed, mobile open, 320px, landscape, tablet, desktop, courses mobile, admin login mobile/desktop, institute login mobile, student login mobile | **PASS** |
| **Console / JS Runtime Errors** | All 10 tested public & auth pages | **PASS** (`0` errors) |
| **PHP Syntax (`php -l`)** | All 26 modified PHP files | **PASS** (`0` failures) |
| **Vite Production Build & Verify** | `npm run build` (`750ms`) & `npm run verify:build` | **PASS** |
| **Authenticated Admin & Institute Live Visual Render** | Requires live admin/institute session credentials (not injected or bypassed) | **NOT TESTED** |
| **Cross-Browser (Firefox / Safari / WebKit) & Physical Devices** | Only headless Chrome viewport emulation is installed on this host | **NOT TESTED** |
| **Physical A4 Printer Feed (With / Without Signature)** | Physical printer hardware unavailable | **NOT TESTED** |

---

## 4. Representative Screenshots Captured (Artifacts Scratch Directory)

Captured inside `C:\Users\Lenovo\.gemini\antigravity\brain\6e9b1323-5e90-406b-a5ae-5dd20c1715d8\scratch\shots\`:
- `home-mobile-closed.png` (390×844)
- `home-mobile-open-final.png` (390×844 — full drawer visible with zero clipping)
- `home-320.png` (320×568)
- `home-landscape.png` (844×390)
- `home-tablet.png` (768×1024)
- `home-desktop.png` (1440×900)
- `courses-mobile.png` (390×844)
- `admin-login-mobile-fixed.png` (390×844)
- `admin-login-desktop-fixed.png` (1440×900)
- `inst-login-mobile.png` (390×844)
- `student-login-mobile.png` (390×844)

---

## 5. Deployment Notes & Safety Verification

- `.env` untouched.
- No live production DB or cPanel accessed.
- No ACETECH files modified.
- Approved A4 certificate renderer & print CSS completely untouched.
- Rebuilt production assets verified inside `assets/dist/` with manifest intact.
- Run authenticated mobile spot-checks on your live/staging admin & institute portals (dashboard, student list cards, course wizard, certificate preview, payment screen) after uploading `ACESD-FINAL-RELEASE.zip`.
