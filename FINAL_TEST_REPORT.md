# ACESD Master QA & Automated Verification Report

**Test Environment:**
- OS: Windows (`e:\All-Projects\MY-PROJECTS\PHP-Projects\acesd-project`)
- PHP CLI / Apache Module: `PHP 8.2.12` (`E:\xampp\php\php.exe`)
- Database Tested Locally: `MariaDB 10.4.32` (`127.0.0.1:3306`)
- Browser Automation Engine: Headless Google Chrome (`chrome.exe`) via `playwright-core` (after verifying Chrome DevTools MCP attach was unavailable)
- Build Toolchain: Node + `Vite v8.4.2`

**Overall Classification:** **Release Candidate — Production Verification Required**

---

## 1. Test Execution Summary Totals

| Suite / Tool | Passed | Failed | Blocked / Not Executed | Command Executed |
|---|---:|---:|---:|---|
| Full-Tree PHP Syntax Lint (`php -l`) | **176** | **0** | 0 | PowerShell recursive `php -l` |
| Static Call, Include & URL Analyzer | **176 files** | **0** | 0 | `php scratch/audit_static.php` |
| Database Schema, FK & `EXPLAIN` Audit | **7 queries** | **0** | 0 | `php scratch/audit_db_perf.php` + `database/migrate.php --verify` |
| Isolated Synthetic Scale Benchmark | **6 workloads** | **0** | 0 | `php scratch/bench_perf.php` (`6.17–33.69 ms`) |
| ATP Backend & Legacy Upgrade Suite | **20** | **0** | 0 | `php scratch/run_atp_suite.php` |
| Apache HTTP & Exposure Checks | **12** | **0** | 0 | `php scratch/run_http_checks.php` |
| Vite Production Bundle & Entry Asset Checks | **7** | **0** | 0 | `npm run verify:build` + `php scratch/check_assets.php` |
| Production Dependency Security Audit | **1** | **0** | 0 | `npm audit --omit=dev` (`0 vulnerabilities`) |
| Headless Chrome Playwright E2E + Visual Inspection | **9** | **0** | 0 | `node scratch/run_browser_e2e.mjs` + 9 PNG reviews |
| Full Admin & Institute Sidebar Page Sweep (`verify_sidebars.mjs`) | **48 pages** | **0** | 0 | `node scratch/verify_sidebars.mjs` (`33` Admin + `15` Institute + mobile drawer, `0` errors) |
| Isolated Release ZIP Build & Extraction Check | **1** | **0** | 0 | `php scratch/build_release.php` (`344` files, `7,096,563` bytes, `leaks=0`, `extractedMigrateOK=YES`) |
| External Production-Specific Gates | 0 | 0 | **3** | MySQL `8.0.46`, Live ACETECH codebase, Live SMTP |

*(Note: Full PHP lint, Vite build verification, `npm audit`, DB checks, ATP suite, HTTP checks, asset checks, 48-page Chrome sidebar sweep, and Playwright browser E2E all passed cleanly after the final sidebar and `admin/certificates/fees.php` fixes.)*

---

## 2. Backend Functional, Legacy & Integration Tests (`run_atp_suite.php` — 20 / 20 Passed)

| Test ID | Module | Scenario | Expected Result | Actual Result | Status | Evidence |
|---|---|---|---|---|---|---|
| **ATP-LEG-01** | Legacy Backup Restore | Import `abcoedtech_acesd_original.sql` into isolated `acesd_staging_orig` | Original schema & records loaded | Loaded (`students=21`, `courses=5`, `student_courses=21`, `certificates=3`, `certificate_courses=3`, `users=1`) | **Passed** | `run_atp_suite.php` |
| **ATP-LEG-02** | Schema Migration v10 | Run `database/migrate.php` on `acesd_staging_orig` | Upgrade to `37` tables while preserving 100% legacy counts | Upgraded cleanly (`tables=37`, all row counts identical) | **Passed** | `run_atp_suite.php` |
| **ATP-LEG-03** | ACETECH Compatibility | Direct SQL INSERT/UPDATE on `courses`, `students`, `student_courses` with `centre_id=NULL` | Legacy SQL writes succeed alongside triggers | Direct SQL writes with `NULL` centre_id succeeded | **Passed** | `run_atp_suite.php` |
| **ATP-LEG-04** | Migration Idempotency | Execute `database/migrate.php` a second time on upgraded staging DB | Exit `0` with no duplicate DDL errors | Second run returned exit `0` | **Passed** | `run_atp_suite.php` |
| **ATP-PART-01** | Partner Validation | Submit empty/invalid partner application inquiry | Rejected (`422`) with field errors | Returned `"Please correct the highlighted fields."` | **Passed** | `run_atp_suite.php` |
| **ATP-PART-02** | Partner Intake | Create valid partner applications A & B | Unique `INST-YYYY-XXXX` generated | `INST-2026-0031`, `INST-2026-0032` created | **Passed** | `run_atp_suite.php` |
| **ATP-PART-03** | Application Rejection | Submit blank reason, then valid rejection reason | Empty blocked; valid rejection persisted | Empty blocked; rejection stored | **Passed** | `run_atp_suite.php` |
| **ATP-PART-04** | Transactional Approval | Approve A & B; attempt replay approval | `ACESD-ATC-XXXX`, accounts, course auths created; duplicate blocked | `ACESD-ATC-0026`, `ACESD-ATC-0027` created; replay blocked | **Passed** | `run_atp_suite.php` |
| **ATP-AUTH-01** | Institute Login | Test wrong password & initial temporary password | Wrong denied; valid sets `must_change_password` flag | `account_id=22` logged in with flag active | **Passed** | `run_atp_suite.php` |
| **ATP-AUTH-02** | Forced Password Change | Update password via `changeInstituteAccountPassword()` | Password hashed with bcrypt & flag cleared | Hash verified; flag cleared | **Passed** | `run_atp_suite.php` |
| **ATP-PART-05** | Suspension Lifecycle | Suspend B, test portal login, public directory listing, `verifyInstitutePublic()`, then reactivate | Login blocked, hidden from directory, public verify displays `suspended` | All 3 suspension checks & reactivation passed | **Passed** | `run_atp_suite.php` |
| **ATP-REG-01** | Self Registration Validation | Submit unauthorized course & authorized course for Institute A | Unauthorized course rejected; authorized self inquiry created | Unauthorized denied; `APP-2026-0007` created | **Passed** | `run_atp_suite.php` |
| **ATP-REG-02** | Source Integrity | Accept self inquiry + direct institute registration; attempt cross-institute accept | `self` preserved on accepted inquiry; `institute` stored on direct; cross-institute blocked | `self=self`, `inst=institute`; cross-institute denied | **Passed** | `run_atp_suite.php` |
| **ATP-SEC-01** | Multi-Tenant Isolation | Access Institute B student & complete enrollment as Institute A | Denied on both read and write | Cross-institute read/completion blocked | **Passed** | `run_atp_suite.php` |
| **ATP-CERT-01** | Certificate Request Guards | Request before completion; complete; submit 2 requests; try duplicate | Ineligible & duplicate blocked; 2 requests created | Created requests `#11`, `#12`; invalid/dup blocked | **Passed** | `run_atp_suite.php` |
| **ATP-PAY-01** | Payment Allocation Guards | Cross-institute allocation, over-allocation, premature cert approval, valid partial pay (`₹300`) | Abuse blocked; partial payment saved | `IPAY-2026-0010` created; invalid/unpaid blocked | **Passed** | `run_atp_suite.php` |
| **ATP-PAY-02** | Bulk Verify & Receipts | Verify partial pay, block unpaid cert approval, check dup txn ref, pay/verify remainder (`₹700`) | Dup txn ref blocked; receipt generated | Receipt `RCPT-2026-0011` issued; dup ref blocked | **Passed** | `run_atp_suite.php` |
| **ATP-CERT-02** | Issuance & QR Verification | Return for correction -> resubmit -> approve -> issue -> duplicate issue guard -> `verifyCertificateCode()` | Official cert issued once & verified publicly | `ACESD-CERT-2026-0005` issued & valid | **Passed** | `run_atp_suite.php` |
| **ATP-ADMIN-01** | Delegated Multi-Tab Access | Generate A & B grants, replay token, switch B to `manage`, exit A, logout Admin | Independent contexts A & B; replay blocked; Exit A keeps B; Admin logout kills B | All multi-tab isolation & revocation checks passed | **Passed** | `run_atp_suite.php` |
| **ATP-RPT-01** | Counts & CSV Safety | Verify unique students vs enrollments, verified revenue, CSV formula prefix | Exact metrics & `'=` injection neutralization | `Unique=2`, `Verified=1000.00`, sanitized | **Passed** | `run_atp_suite.php` |

---

## 3. HTTP, Security & Asset Verification (`run_http_checks.php` & `check_assets.php`)

| Test ID | Route / Resource | Expected | Actual | Status |
|---|---|---|---|---|
| **HTTP-PUB-01** | `/` | HTTP `200`, `Home` before `Courses`, `Become a Partner`, `Institute Login`, `Register Student` | HTTP `200` | **Passed** |
| **HTTP-PUB-02** | `/become-a-partner.php` | HTTP `200`, Become an Authorized Training Partner + Directory | HTTP `200` | **Passed** |
| **HTTP-PUB-03** | `/verify-institute.php` | HTTP `200`, Verify Authorized Training Institute page | HTTP `200` | **Passed** |
| **HTTP-PUB-04** | `/enroll.php` | HTTP `200`, Self Registration & Institute Registration tabs | HTTP `200` | **Passed** |
| **HTTP-PUB-05** | `/verify-certificate.php` & `/verify_certificate.php` | HTTP `200` / `404` graceful lookup response | `vc=200`, `vcOld=200` | **Passed** |
| **HTTP-INST-01..03** | `/institute/login.php`, `/institute/index.php`, `/institute/api/index.php` | Login `200`; unauthenticated portal & API redirect `302` | `200`, `302`, `302` | **Passed** |
| **HTTP-ADM-01** | `/admin/index.php` | Unauthenticated redirect `302` to login | HTTP `302` | **Passed** |
| **HTTP-SEC-01..03** | `POST api/partner.php?action=institute_registration`, `.env`, `storage/private/payment_proofs/.htaccess` | Denied with `403` | HTTP `403` on all 3 | **Passed** |
| **ASSETS-01..07** | Vite CSS/JS bundles across `/`, `become-a-partner`, `verify-institute`, `enroll`, `institute/login`, `login`, `student-login` | Every compiled asset URI returns HTTP `200` | All 7 pages HTTP `200` | **Passed** |

---

## 4. Real Browser End-to-End & Responsive Tests (`run_browser_e2e.mjs` — 9 / 9 Passed)

| Test ID | Scenario | Screen Widths / Details | Actual Output | Status |
|---|---|---|---|---|
| **BRW-PUB-01** | Public navbar order (`Home>Courses>Certificate>Verify Certificate>Become a Partner>Contact`), mobile menu drawer, responsive horizontal overflow | `320`, `360`, `390`, `768`, `1024`, `1280`, `1440`, `1920px` | `overflows=0`, `mobileMenu=true` | **Passed** |
| **BRW-PART-01** | Live form fill, consent check & AJAX partner submission + responsive overflow check | `360`, `768`, `1280px` | `Ref=INST-2026-0035`, `overflows=0` | **Passed** |
| **BRW-ADM-01** | Main Admin login (`login.php` -> `admin/index.php`) & mobile layout | `390px` | `mobile390(390/390)` | **Passed** |
| **BRW-ADM-02** | Click Approve button -> `#approveAppModal.show` modal opens -> select course -> submit -> credentials banner | `1280px` | Created `browserpartner0029` | **Passed** |
| **BRW-MTAB-01** | Open Tab A & Tab B simultaneously from `admin/centres/index.php`, reload A, switch B to `Manage Mode`, verify A remains `View Mode`, exit A, verify B + Admin still active | Simultaneous 3-tab Chrome context | All isolation & banner assertions passed | **Passed** |
| **BRW-REG-01** | `enroll.php` institute select auto-fills centre code, switches to locked Institute Registration tab | `1280px` | `autoCode=ACESD-ATC-0029`, `lockedCTA=true` | **Passed** |
| **BRW-VER-01** | `verify-institute.php?code=ACESD-ATC-0029` | `1280px` | Renders `Active Authorized Partner` | **Passed** |
| **BRW-INST-01** | `institute/login.php` password eye toggle (`type=text`), forced first-login password change, mobile portal `390/390`, authenticated `enroll.php?tab=institute` | `390px` & `1280px` | `pwdToggle=text`, `instForm=true`, `mobile390(390/390)` | **Passed** |
| **BRW-ERR-01** | Console errors, uncaught JS pageerrors, HTTP `>=500` network responses across all flows | All pages & tabs | `0 console/network errors` | **Passed** |

---

## 5. Synthetic Scale Performance Benchmark (`bench_perf.php` — Isolated DB `50 inst / 500 stu / 800 enr / 200 cert_req`)

| Query / Function Benchmark | Wall-Clock Time (ms) | Result Cardinality |
|---|---:|---:|
| `getAccurateSystemMonitoringStats()` | `33.69 ms` | 25 aggregate keys |
| `listAuthorisedCentresWithStats(page 1, 25)` | `11.08 ms` | 25 rows |
| `listStudents(page 1, 25)` | `6.17 ms` | 25 rows |
| `getInstituteDashboardMetrics(centre #1)` | `8.59 ms` | 16 metric keys |
| `getReportDataset('institute_summary', p1, 25)` | `13.77 ms` | 25 rows |
| `getReportDataset('certificate_requests', p1, 25)` | `6.17 ms` | 25 rows |

---

## 6. External / Environment-Gated Items (Not Executed Locally)

| Test ID | Requirement | Blocker / Reason |
|---|---|---|
| **ENV-PROD-01** | Production `MySQL 8.0.46` migration & runtime check | Local host provides `MariaDB 10.4.32` without Docker/MySQL 8; must run on staging/cPanel MySQL `8.0.46`. |
| **ENV-ACT-01** | Live production ACETECH website transfer | ACETECH codebase lives outside this workspace; direct SQL compatibility & triggers verified via simulation instead. |
| **ENV-MAIL-01** | Live SMTP email dispatch | `MAIL_DRIVER` disabled locally to avoid sending external test emails; test safely against an authorized internal mailbox on staging. |

---

## 7. Schema v11 Certificate Request & Inquiry Workflow Verification Addendum

Post-update automated verification executed across all layers:
- **PHP Syntax Lint:** `181` PHP files checked, `0` errors.
- **Database Migration & Legacy Upgrade (`run_atp_suite.php`):** `20 / 20` passed (`abcoedtech_acesd_original.sql` -> Schema v11 preserving `37` tables and 100% original rows; simulated ACETECH direct SQL writes passed).
- **Certificate Request & Fee Waiver Audit (`run_cert_requests_audit.php`):** `10 / 10` passed (`CRQ-01` through `CRQ-10`: unpaid/submitted/partial approval blocks, verified payment eligibility sync, duplicate approve/issue/waive guards, Example 1 full waiver `500/0/500/0`, Example 2 partial + waiver `500/200/300/0` excluded from revenue, concurrent payment verification vs waiver block, Correction Required & Rejected guards, `Ready for Approval` parity, and unauthorized `403/302` HTTP checks).
- **Apache HTTP Security Suite (`run_http_checks.php`):** `12 / 12` passed.
- **Playwright Headless Chrome E2E (`run_browser_e2e.mjs`):** `11 / 11` passed (`BRW-PUB-01`, `BRW-PART-01`, `BRW-ADM-01`, `BRW-ADM-02`, `BRW-MTAB-01`, `BRW-REG-01`, `BRW-VER-01`, `BRW-INST-01`, `BRW-INQ-01`, `BRW-CREQ-01`, `BRW-ERR-01`), including `0` console/network errors and `390px` mobile zero-overflow check on `admin/certificates/requests.php`.
- **Full Chrome Sidebar Sweep (`verify_sidebars.mjs`):** `34` Admin pages + `16` Institute pages (`50` total + mobile drawer check) passed with `0` errors.
- **Vite Production Build & Asset Verification:** `npm run build` (`vite v8.4.2`) + `check_assets.php` (`7 / 7` entrypoints HTTP `200`).
