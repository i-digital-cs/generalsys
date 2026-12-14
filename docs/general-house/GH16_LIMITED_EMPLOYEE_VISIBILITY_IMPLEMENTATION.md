# GH-16 — Limited Employee Visibility Correction and Driver Tab Finalization

**Environment:** TEST only — `https://generalsys.idigital-cs.com`  
**Document root:** `/home/d14098/generalsys.idigital-cs.com`  
**LIVE:** `/home/d14098/public_html` was not written  
**Database:** `d14098_general` — no migration, no business-record mutation  
**Commit / push:** None  
**Status:** Implemented on TEST. Owner UAT is required. STOP.

Owner decision: postpone all role and permission expansions until a centralized Admin Roles & Permissions project. This change implements only the requested Manager employee-list visibility for Customer Care, plus GH-15F driver tab finalization.

---

## 1. Customer Care employee management

`EmployeeService::paginate()` Manager (non-Assistant) allow-list now includes `CUSTOMER_CARE`.

| Behavior | Result |
|----------|--------|
| Active Care employees on Manager list | Visible |
| Inactive Care employees | Follow existing status-filter behavior |
| Name search | Finds Care employees |
| Employee-code search | Finds Care employees |
| Create / edit / password / activation / suspension / reactivation / module assignment | Unchanged existing Manager paths |
| After create/update redirect to index | Care row remains visible |
| Assistant list allow-list | Still `[EMPLOYEE, DRIVER, TEAM_LEADER]` |
| Assistant Care edit | Still 403 |
| New role filter / list redesign | Not added |

Search still uses existing name, job title, employee code, and team-leader name matching. Email search was not added.

---

## 2. GH-15F driver tabs

Completed. Report: `docs/general-house/GH15F_DRIVER_TAB_FINALIZATION.md`.

Driver visible tabs: Action, Daily Movement, Pickup, Delivery, Completed.  
Driver hidden: Later, Working, Movement History, Attention.

Manager and Customer Care tab visibility is unchanged.

---

## 3. Deferred — unchanged

The following remain as they were before GH-16:

- Attendance and clock-in/out eligibility
- Daily reports
- Shifts and rest days
- Leave and vacation eligibility
- Payroll and salary eligibility
- Advances
- Self-service profile permissions
- Assistant permissions
- Financial permissions
- Dashboard staff-count eligibility
- Existing role architecture

Customer Care clock, report, leave, profile, salary, and payroll routes that currently return 403 stay 403. Broader Care HR/payroll work waits for the centralized Roles & Permissions project.

---

## 4. Preserved GH-09 / GH-10 / GH-15–GH-15E

Automated GH suite and sequence tests remain green. Preserved:

- Canonical sequence persistence
- Drag-and-drop and up/down arrangement
- Undo
- Pending Arrangement visibility
- Strict today's Dubai Daily Movement eligibility
- Playing-card customer grouping outside sequence mode
- Existing Customer Care operational access

TEST still serves GH-15E JS bundle `assets/app-DbOt1GO7.js`. No sequence JavaScript was changed in GH-16.

---

## 5. Changed files (GH-16)

Application:

- `app/Services/Employees/EmployeeService.php` — Manager list allow-list includes `CUSTOMER_CARE`
- `app/Support/GeneralHouse/GhOrderBoardTab.php` — `DRIVER_VISIBLE` and hidden-tab helper
- `app/Services/GeneralHouse/Orders/GhOrderBoardService.php` — driver `tabMeta()` uses visible tabs only
- `app/Http/Controllers/GeneralHouse/DriverWorkspaceController.php` — Later/Working bookmarks redirect to Daily Movement

Tests:

- `tests/Feature/Admin/EmployeeCrudTest.php`
- `tests/Feature/GeneralHouse/Gh16LimitedEmployeeVisibilityAndDriverTabsTest.php`
- `tests/Feature/GeneralHouse/OrderBoardDailyMovementTest.php`
- `tests/Feature/GeneralHouse/DriverBoardTaskVisibilityTest.php`
- `tests/Feature/GeneralHouse/DriverWorkspaceTest.php`
- `tests/Feature/GeneralHouse/OrderBoardV2Test.php`
- `tests/Feature/GeneralHouse/OrderStatusSyncAndSchedulerTest.php`

Docs:

- `docs/general-house/GH16_LIMITED_EMPLOYEE_VISIBILITY_IMPLEMENTATION.md`
- `docs/general-house/GH15F_DRIVER_TAB_FINALIZATION.md`

No new lang keys. No Blade layout redesign. No database migration.

---

## 6. Verification

| Check | Result |
|-------|--------|
| Employee management regression (`EmployeeCrudTest`, `EmployeePhotoTest`, `EmployeeDocumentTest`, `AssistantRoleTest`, `PostSaveRedirectTest`) | PASS — 80 tests, 367 assertions |
| Full General House suite (`tests/Feature/GeneralHouse`, `tests/Unit/GeneralHouse`) | PASS — 687 passed, 7 skipped, 4669 assertions |
| JavaScript sequence payload test | PASS |
| Sequence contract / persistence PHPUnit | PASS — 17 tests, 171 assertions |
| `php -l` on touched PHP | PASS |
| `vendor/bin/pint --dirty` | PASS |
| `php artisan route:list` | PASS |
| `npx vite build` | PASS |
| TEST view/config cache clear | Done |

Commands:

```text
php artisan test tests/Feature/Admin/EmployeeCrudTest.php tests/Feature/Admin/EmployeePhotoTest.php tests/Feature/Admin/EmployeeDocumentTest.php tests/Feature/AssistantRoleTest.php tests/Feature/Navigation/PostSaveRedirectTest.php --no-coverage
php artisan test tests/Feature/GeneralHouse tests/Unit/GeneralHouse --no-coverage
node tests/js/gh15d-sequence-payload.test.mjs
php artisan test --filter='Gh15eSequencePersistenceInteractionTest|Gh15dSequenceSaveContractTest' --no-coverage
php -l <touched php files>
vendor/bin/pint --dirty
php artisan route:list
npx vite build
php artisan view:clear
php artisan config:clear
```

Screenshots and browser captures were not taken, per restriction.

UI/UX: existing translated tab and employee-list strings; feature tests cover AR and EN tab labels. Responsive viewport checks were not browser-captured.

---

## 7. TEST asset activation

TEST serves this application path. Login HTML and live manifest were verified after Vite build.

| Check | Result |
|-------|--------|
| Served JS | `assets/app-DbOt1GO7.js` HTTP 200 |
| Local / served JS bytes | 148037 / 148037 |
| JS SHA-256 | `f4c3ada537193ae169b5978f4ab45ca3685449dd30a9b68ab465334de66ee64b` |
| Live RTL CSS | `assets/app-DmqmXzeT.css` HTTP 200, SHA-256 `3cd332b551b5346a3efd69dd7805d2bc3fa9ca9cd3aaf514439eab0e01067acf` |
| Live LTR CSS | `assets/app-CdrV0LVP.css` HTTP 200 |
| Live manifest | identical to local; `resources/js/app.js` → `assets/app-DbOt1GO7.js` |
| Login HTML | references `app-DbOt1GO7.js` and RTL CSS `app-DmqmXzeT.css` |
| Unauthenticated `/admin/employees` | 302 to login |
| Unauthenticated `/service/gh/driver?tab=later` | 302 to login |

GH-16 is a PHP/Blade board-tab and employee-list change. Sequence JS hash is unchanged from GH-15E.

---

## 8. Database impact

```text
DATABASE CHANGES: NO
SCHEMA MIGRATIONS CREATED: NO
DATA MIGRATION OR BACKFILL: NOT APPLICABLE
PRODUCTION DEPLOYMENT PROCEDURE: VERIFIED
HARDCODED ID SAFETY: NOT APPLICABLE
DATABASE MIGRATION POLICY: PASS
```

No migrate. No seed. No existing user/order mutations. PHPUnit used sqlite `:memory:`.

---

## 9. Remaining risks

- Owner has not yet UAT'd Manager employee-list Care visibility on TEST.
- Owner has not yet UAT'd the reduced driver tab strip.
- Driver Working and Later bookmarks now redirect; drivers no longer have a read-only Working board.
- Working orders remain in the lifecycle and on Manager / Customer Care boards.
- Customer Care employees still cannot use deferred HR/payroll self-service routes.
- Assistant employee list still excludes Customer Care by design.
- Broader role and permission design is deferred.

---

## 10. End-of-step report

```text
Task ID: GH-16
Commands: Employee management tests; full GH suite; JS sequence tests; php -l; Pint; route:list; Vite; TEST view:clear; served-asset curl
Automated tests: PASS
UI/UX (AR+EN, RTL+LTR, 375/768/1280): PASS for translated strings and AR/EN tab labels in tests; N/A browser capture (owner restriction)
Next task allowed: no — STOP for owner UAT
```

STOP. Await owner UAT.
