# ACESD — Main Admin & Institute Dashboard Redesign Report

**Date:** 2026-12-21  
**Scope:** Complete rebuild of `admin/index.php` and `institute/index.php`, consolidated authoritative metrics in `functions/reports.php` & `functions/partners.php`, and zero-dependency SVG chart components in `includes/dashboard_charts.php`.

---

## 1. Files Created / Modified
- **Created:** [dashboard_charts.php](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/includes/dashboard_charts.php) — Date-range filter bar + responsive zero-dependency SVG charts (grouped bar, single bar, donut) with hover tooltips and clean empty states.
- **Modified:** [reports.php](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/functions/reports.php) — Added `formatInr()`, `resolveDashboardDateRange()`, `getDashboardMonthBuckets()`, `getOrganizationCertificateFeeSummary()`, `getAdminDashboardOverview()`, and `getInstituteDashboardOverview()`.
- **Modified:** [partners.php](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/functions/partners.php) — Updated `getInstituteDashboardMetrics()` to delegate financial totals (`verified_payments`, `outstanding_fees`) directly to `calculateInstituteFinancials()`.
- **Rebuilt:** [admin/index.php](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/admin/index.php) — 8 clean sections aligned to `#0B1F3A` design identity.
- **Rebuilt:** [institute/index.php](file:///e:/All-Projects/MY-PROJECTS/PHP-Projects/acesd-project/institute/index.php) — 7 clean centre-isolated sections matching Main Admin financials.

---

## 2. Removed Dashboard Sections (Underlying Pages/Tables Preserved)
### Main Admin (`admin/index.php`)
- Active Courses enrollment-share bar block (subset of top 4 courses only).
- Duplicate Registry & Centres Summary card.
- Oversized 12-tile Authorized Training Partners monitoring grid.
- Redundant Certification Finance & Audit shortcut boxes.
- Recent Registration Inquiries table on the dashboard.
- Duplicate monthly text list & raw `YYYY-MM` labels.
- Activity log shortcut clutter.

### Institute Portal (`institute/index.php`)
- Misleading 8-card KPI grid (which showed enrollment counts as "Authorized Courses" and merged pending/approved requests).
- Raw `YYYY-MM` trend bar list.
- Notification history feed on the dashboard (still available via the bell dropdown and `institute/notifications.php`).

---

## 3. Confirmed Calculation Issues Fixed
1. **Certificates Issued counted revoked certificates:** `admin/index.php` previously displayed `SELECT COUNT(*) FROM certificates`. Now strictly counts `status = 'valid'` and notes revoked certificates excluded.
2. **Institute "Authorized Courses" showed enrollments:** `institute/index.php` previously passed `$metrics['total_enrollments']`. Replaced with accurate Active Enrollments vs Completed Courses (completed enrollments).
3. **Pending and Approved certificate requests were combined:** Previously displayed as `pending / approved` in one card. Now strictly separated across both dashboards.
4. **Incomplete Outstanding Certificate Fees calculation:** `getAccurateSystemMonitoringStats()` and `getInstituteDashboardMetrics()` previously summed only existing `certificate_requests`, missing approved enrollments with `certification_charge IS NOT NULL` that lack a request yet. Both now use the exact same minor-unit logic as `calculateInstituteFinancials()`.
5. **Registration sources double-counted students:** Previously counted per enrollment rather than per unique student. Now mutually exclusive per unique student (`ACETECH` → `Institute Registration` → `Self Registration` → `Legacy / Other`) summing exactly to `Total Students`.
6. **Monthly certificate counts included revoked certs & raw `YYYY-MM` codes:** Now counts `status = 'valid'` only, fills all 6 consecutive calendar months (including zero-activity months), and displays readable month labels (with year labels when crossing calendar years).
7. **Indian Currency Formatting:** Added `formatInr()` producing `₹2,50,000` instead of Western `250,000`.
8. **Zero-dependency Charts:** Built crisp responsive SVG charts under strict CSP (`script-src 'self'`) with no external CDN or added npm dependencies.

---

## 4. Metric Definitions & Period Scoping
- **Lifetime Totals (never altered by historical date range):** Total Students (unique), Active Institutes (`centre_type='authorised_centre'`, `auth_status='active'`, `status=1`), Active Courses (`status=1`), Valid Issued Certificates (`status='valid'`), Total Certificate Fees, Outstanding Balance, Fee Waived, Awaiting Verification.
- **Current Pending Work (never hidden by historical date range):** Institute applications, student inquiries, payments awaiting verification, certificates awaiting approval, approved requests awaiting generation, valid certificates awaiting physical delivery.
- **Period-Based Metrics (default `This Month`):** Enrollments in period, valid certificates issued in period, verified payment receipts in period.
- **Pending Verification Notice:** Submitted payments awaiting verification are **not** counted as received and are **already included** in Outstanding Payment (never added twice).

---

## 5. Actual Verification Results

| Check | Status | Notes |
|---|---|---|
| PHP lint (`reports.php`, `partners.php`, `dashboard_charts.php`, `admin/index.php`, `institute/index.php`) | **PASS** | 0 syntax errors |
| Vite production build & `npm run verify:build` | **PASS** | Built in `1.29s`; manifest, assets, fonts verified |
| Indian currency formatting (`₹0`, `₹2,50,000`, `₹12,34,567.50`) | **PASS** | 3/3 assertions |
| Date range validation & SQL-injection neutralization | **PASS** | 5/5 assertions (`today`–`custom`, `from > to` rejected safely) |
| Empty-state overview & SVG charts (zero `NaN`/`Infinity`) | **PASS** | 2/2 assertions |
| Unique students vs enrollments, active institutes (excludes suspended), valid vs revoked certs | **PASS** | 5/5 assertions in rolled-back MariaDB transaction |
| Mutually exclusive registration sources sum == `total_students` | **PASS** | `ACETECH=1, Institute=2, Self=1, Total=4` |
| Financial reconciliation (`getOrganizationCertificateFeeSummary()` vs sum of `calculateInstituteFinancials()`) | **PASS** | Exact match (`2100.00` fees, `300.00` verified, `200.00` waived, `1600.00` outstanding, `150.00` pending verification; rejected/reversed/ACETECH excluded) |
| Institute isolation (Centre A cannot see Centre B) & matching Admin totals | **PASS** | 5/5 assertions; rollback left `acesd_db` completely clean (`SUMMARY: PASS=29 FAIL=0`) |
| Populated SVG chart rendering with readable month labels & percentages | **PASS** | Verified valid `<svg>` output with zero `NaN` |
| Interactive browser verification & screenshots (`320px`–`1920px`) | **NOT TESTED** | No live headless browser/screenshot tool was executed in this session |
| Live ACETECH external transfer script run | **NOT TESTED** | DB schema and ACETECH integration code remain untouched |

---

## 6. Security & Restrictions Verification
- Zero `.env` edits, zero DB schema changes, zero live production writes or cPanel deployments.
- All queries use prepared statements (or static trusted SQL) with strict `YYYY-MM-DD` date validation.
- All output escaped via `e()`.
- Institute queries strictly scoped by `INSTITUTE_CENTRE_ID`.
- Certificate numbering, director signature, multi-step course wizard, and ACETECH integration untouched.
