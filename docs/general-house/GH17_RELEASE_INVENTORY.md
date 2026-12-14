# GH-17A — Release Inventory

**Date:** 2026-12-14  
**Mode:** TEST audit only. No commit, push, deploy, migrate, or source fix.  
**TEST Git HEAD:** `e462715c99fda1f5728a6b553abbcdb10c4c715b`  
**Branch:** `release/generalsys-full-20261108`  
**LIVE:** `https://system.genral.net/` on a separate hosting account. `/home/d14098/public_html` is **not** LIVE.

This file audits the **101 staged files** that constitute the unreleased General House set versus baseline `e462715`. GH-17 already recorded git/LIVE asset confirmation; this inventory classifies each staged path.

Current untracked GH-17 / GH-17A reports are **outside** the 101-file staged set until an authorized later commit.

---

## 1. Inventory result

| Check | Result |
|-------|--------|
| Staged files | 101 |
| Unstaged | 0 |
| Unrelated application modules | none |
| Secrets / credentials / `.env` | none staged |
| Backups / SQL dumps | none staged |
| TEST UAT account as a source fixture | none in tests |
| Composer lock / vendor | unchanged |
| Runtime npm packages | none added |
| Test-only npm change | `jsdom` + lockfile transitives |

**Finding INV-1:** Every staged path belongs to GH-15 through GH-16, GH-16 Care list visibility, compiled assets, tests, or docs.

**Finding INV-2:** `care.uat@generalsys.test` / `EMP-717121` appear only in the GH-16 audit document. Tests create factory Care users such as `created.care@hrpro.test`. The TEST UAT account remains a `d14098_general` record and must not be copied to LIVE.

**Finding INV-3:** `package.json` adds only the **devDependency** `jsdom@^24.1.3`. `package-lock.json` adds jsdom and its transitives. Hostinger deploy must not run `npm install` on the server. Runtime still uses locally built `public/build`.

**Finding INV-4:** No staged `dd()`, `dump()`, or `var_dump()` in the GH application PHP that this audit scanned.

---

## 2. Classification of all 101 staged files

### 2.1 Application — required

| Status | Path | Role |
|--------|------|------|
| M | `app/Console/Commands/GhPromotePickupEligibleCommand.php` | Later→Action wording/return |
| M | `app/Http/Controllers/GeneralHouse/DriverWorkspaceController.php` | history hide; hidden driver tabs |
| M | `app/Http/Controllers/GeneralHouse/OrderController.php` | Accept; Attention redirect; Daily filter |
| A | `app/Http/Requests/GeneralHouse/AcceptGhOrderRequest.php` | Accept validation |
| M | `app/Http/Requests/GeneralHouse/ApplyGhDriverRouteSequenceRequest.php` | sequence payload |
| M | `app/Http/Requests/GeneralHouse/ReorderGhDriverListRequest.php` | reorder payload |
| M | `app/Http/Requests/GeneralHouse/UndoGhDriverRouteSequenceRequest.php` | undo payload |
| A | `app/Models/GeneralHouse/GhOpsTaskAcceptance.php` | acceptance model |
| M | `app/Models/GeneralHouse/GhOrder.php` | acceptance relation |
| M | `app/Services/Employees/EmployeeService.php` | Manager list includes `CUSTOMER_CARE` only |
| A | `app/Services/GeneralHouse/Orders/GhDailyMovementEligibility.php` | Dubai-day Daily eligibility |
| M | `app/Services/GeneralHouse/Orders/GhDriverMovementLogService.php` | history consolidation remnant |
| M | `app/Services/GeneralHouse/Orders/GhDriverRouteSequenceService.php` | sequence compatibility |
| M | `app/Services/GeneralHouse/Orders/GhDriverWorkspaceService.php` | driver lists / pending |
| M | `app/Services/GeneralHouse/Orders/GhOpsGlobalSequenceService.php` | global sequence + pending keys |
| A | `app/Services/GeneralHouse/Orders/GhOrderAcceptanceService.php` | Accept + pending arrangement |
| M | `app/Services/GeneralHouse/Orders/GhOrderAssignmentService.php` | assignment / pending |
| M | `app/Services/GeneralHouse/Orders/GhOrderBoardService.php` | boards, tabs, Daily |
| M | `app/Services/GeneralHouse/Orders/GhOrderManualTransitionService.php` | Action transitions |
| M | `app/Services/GeneralHouse/Orders/GhOrderStateService.php` | Later→Action, accept pickup |
| M | `app/Services/GeneralHouse/Orders/GhPickupEligibilityService.php` | 08:00 Dubai Action gate |
| A | `app/Support/GeneralHouse/GhAcceptRole.php` | accept role helper |
| A | `app/Support/GeneralHouse/GhOpsArrangementStatus.php` | pending/sequenced |
| M | `app/Support/GeneralHouse/GhOrderAccess.php` | Accept / Care access |
| M | `app/Support/GeneralHouse/GhOrderBoardTab.php` | Action tab; driver visible tabs |
| M | `app/Support/GeneralHouse/GhOrderEventType.php` | ACTION events |
| M | `app/Support/GeneralHouse/GhOrderStatus.php` | ACTION status |
| A | `database/migrations/2026_12_13_150000_gh15_action_status_and_task_acceptance.php` | required schema |
| M | `docs/DATABASE_SCHEMA.md` | ACTION + acceptance table |
| M | `lang/ar/gh.php` | GH-15/16 strings; history keys removed |
| M | `lang/en/gh.php` | GH-15/16 strings; history keys removed |
| M | `routes/console.php` | scheduler comment only; frequency unchanged |
| M | `routes/web.php` | `orders.accept` |

`EmployeeService.php` is the only non-GH application file. Its diff is one allow-list addition. Assistant allow-list is unchanged.

### 2.2 Frontend source and compiled assets — required

| Status | Path |
|--------|------|
| A | `resources/js/pages/gh-route-sequence-payload.js` |
| M | `resources/js/pages/gh-route-sequence.js` |
| M | `resources/scss/_general-house.scss` |
| M | `resources/views/gh/driver/dashboard.blade.php` |
| D | `resources/views/gh/driver/history.blade.php` |
| D | `resources/views/gh/driver/partials/movement-card.blade.php` |
| M | `resources/views/gh/orders/index.blade.php` |
| M | `resources/views/gh/orders/partials/logistics.blade.php` |
| M | `resources/views/gh/partials/order-board-sequence-global.blade.php` |
| M | `resources/views/gh/partials/order-card.blade.php` |
| M | `resources/views/gh/partials/order-status-badge.blade.php` |
| D | `public/build/assets/app-BXvWc-Rv.js` |
| A | `public/build/assets/app-DbOt1GO7.js` |
| R | `public/build/assets/app-DiP7BfVy.css` → `app-CdrV0LVP.css` |
| R | `public/build/assets/app-lj4fQNUO.css` → `app-DmqmXzeT.css` |
| M | `public/build/manifest.json` |

LIVE still serves the deleted/renamed baseline hashes. A release must upload the new `public/build` tree.

### 2.3 Tests — required for the release evidence, not for LIVE runtime

| Status | Path |
|--------|------|
| M | `tests/Feature/Admin/EmployeeCrudTest.php` |
| M | `tests/Feature/GeneralHouse/AdminOrderDeletionTest.php` |
| M | `tests/Feature/GeneralHouse/CustomerCareRoleAccessTest.php` |
| M | `tests/Feature/GeneralHouse/DriverBoardTaskVisibilityTest.php` |
| M | `tests/Feature/GeneralHouse/DriverMovementLogTest.php` |
| M | `tests/Feature/GeneralHouse/DriverWorkspaceTest.php` |
| M | `tests/Feature/GeneralHouse/Gh09Gh10CorrectiveTest.php` |
| M | `tests/Feature/GeneralHouse/Gh09Gh10SecondUatCorrectiveTest.php` |
| M | `tests/Feature/GeneralHouse/Gh09RouteSequenceTest.php` |
| M | `tests/Feature/GeneralHouse/Gh09V2GlobalMixedSequenceTest.php` |
| M | `tests/Feature/GeneralHouse/Gh09V2SequenceEndpointConfigTest.php` |
| M | `tests/Feature/GeneralHouse/Gh10NonConsecutiveCustomerGroupingTest.php` |
| A | `tests/Feature/GeneralHouse/Gh15LifecycleAndDailyMovementTest.php` |
| A | `tests/Feature/GeneralHouse/Gh15aOwnerUatCorrectionsTest.php` |
| A | `tests/Feature/GeneralHouse/Gh15bStrictDailyMovementDateEligibilityTest.php` |
| A | `tests/Feature/GeneralHouse/Gh15cDriverDailyMovementConsolidationTest.php` |
| A | `tests/Feature/GeneralHouse/Gh15dSequenceSaveContractTest.php` |
| A | `tests/Feature/GeneralHouse/Gh15eSequencePersistenceInteractionTest.php` |
| A | `tests/Feature/GeneralHouse/Gh16LimitedEmployeeVisibilityAndDriverTabsTest.php` |
| M | `tests/Feature/GeneralHouse/InvoiceIndependentDeliveryTest.php` |
| M | `tests/Feature/GeneralHouse/InvoiceTest.php` |
| M | `tests/Feature/GeneralHouse/LogisticsTest.php` |
| M | `tests/Feature/GeneralHouse/OrderBoardCardStackTest.php` |
| M | `tests/Feature/GeneralHouse/OrderBoardDailyMovementTest.php` |
| M | `tests/Feature/GeneralHouse/OrderBoardV2Test.php` |
| M | `tests/Feature/GeneralHouse/OrderManualTransitionTest.php` |
| M | `tests/Feature/GeneralHouse/OrderSequencePermissionsTest.php` |
| M | `tests/Feature/GeneralHouse/OrderStatusSyncAndSchedulerTest.php` |
| M | `tests/Feature/GeneralHouse/OrdersTest.php` |
| M | `tests/Feature/GeneralHouse/PackagePickupStaffCountingTest.php` |
| M | `tests/Feature/GeneralHouse/PickupCalendarDayPromotionTest.php` |
| M | `tests/Feature/GeneralHouse/ScheduledPickupTest.php` |
| M | `tests/Feature/GeneralHouse/TimezoneIntegrityTest.php` |
| A | `tests/js/gh15d-sequence-payload-runner.mjs` |
| A | `tests/js/gh15d-sequence-payload.test.mjs` |
| A | `tests/js/gh15e-sequence-interaction.mjs` |

### 2.4 Documentation — include in the release notes set

| Status | Path |
|--------|------|
| A | `docs/general-house/GH15A_OWNER_UAT_CORRECTIONS.md` |
| A | `docs/general-house/GH15B_STRICT_DAILY_MOVEMENT_DATE_ELIGIBILITY.md` |
| A | `docs/general-house/GH15C_DRIVER_DAILY_MOVEMENT_CONSOLIDATION.md` |
| A | `docs/general-house/GH15D_SEQUENCE_SAVE_422_REGRESSION_FIX.md` |
| A | `docs/general-house/GH15D_TEST_ACTIVATION_VERIFICATION.md` |
| A | `docs/general-house/GH15E_SEQUENCE_PERSISTENCE_ROOT_CAUSE_AND_FIX.md` |
| A | `docs/general-house/GH15F_DRIVER_TAB_FINALIZATION.md` |
| A | `docs/general-house/GH15_ACCEPTANCE_MATRIX.md` |
| A | `docs/general-house/GH15_LIFECYCLE_AND_PERMISSION_MATRIX.md` |
| A | `docs/general-house/GH15_MIGRATION_AND_CUTOVER.md` |
| A | `docs/general-house/GH15_PHASE_B_IMPLEMENTATION.md` |
| A | `docs/general-house/GH16_CUSTOMER_CARE_EMPLOYEE_MANAGEMENT_AUDIT.md` |
| A | `docs/general-house/GH16_LIMITED_EMPLOYEE_VISIBILITY_IMPLEMENTATION.md` |
| A | `docs/general-house/GH_ORDER_LIFECYCLE_AND_DAILY_MOVEMENT_PHASE_A_AUDIT.md` |

### 2.5 Dependency files

| Status | Path | Verdict |
|--------|------|---------|
| M | `package.json` | intended test-only `jsdom` |
| M | `package-lock.json` | jsdom lockfile transitives only |

No `composer.json` / `composer.lock` change.

---

## 3. Must not ship

| Item | Why |
|------|-----|
| `.env` | secrets; gitignored |
| `backup.sql`, `storage/backups/`, sqlite dumps | backups |
| `storage/logs/*` | runtime logs |
| TEST UAT Care user 33 | TEST-only DB row |
| `/tmp/gh91-*` worktrees | unrelated local trees |
| `node_modules/` | not tracked |
| `/home/d14098/public_html` | not GeneralSys LIVE |
| GH-15 TEST backup dump | TEST recovery only; never restore onto LIVE |

---

## 4. Compiled assets required on LIVE

| TEST / release asset | LIVE today |
|----------------------|------------|
| `assets/app-DbOt1GO7.js` | 404 |
| `assets/app-DmqmXzeT.css` | 404 |
| `assets/app-CdrV0LVP.css` | not the LIVE login CSS |
| LIVE login JS `app-BXvWc-Rv.js` | matches `e462715` |
| LIVE login CSS `app-lj4fQNUO.css` | matches `e462715` |

---

## 5. Inventory verdict

The 101 staged files are a coherent unreleased GH-15–GH-16 set. No unrelated module, secret, backup, credential, or TEST account fixture is in that set. The set is still **uncommitted**. LIVE release remains blocked pending owner authorization, a curated commit, and LIVE-account access.
