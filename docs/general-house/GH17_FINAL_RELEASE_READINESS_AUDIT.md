# GH-17 — Final Release Readiness Audit

**Date:** 2026-12-14  
**Mode:** Read-only audit. No feature work. No deploy. No LIVE writes. No commit/push. No migrate. No business-record mutation.  
**TEST:** `https://generalsys.idigital-cs.com` · `/home/d14098/generalsys.idigital-cs.com` · DB `d14098_general`  
**LIVE:** `https://system.genral.net/` — HTTPS observable only. Filesystem, git, database, and crontab are not on this cPanel account.

Owner acceptance recorded before this audit:

- Customer Care operational UAT 10/10 PASS
- GH-15F and GH-16 UAT 8/8 PASS
- Sequence persistence, cross-role sync, customer grouping, strict Daily Movement dates, driver tabs, Care employee-list visibility

Broader centralized Roles & Permissions work remains deferred.

The owner GH-17 request as received ended at scheduler section sentence **“Distinguish”**. GH-17A then completed the missing release-audit items. Companion reports:

- `docs/general-house/GH17_RELEASE_INVENTORY.md`
- `docs/general-house/GH17_DATABASE_MIGRATION_AND_ROLLBACK_PLAN.md`
- `docs/general-house/GH17_FINAL_ACCEPTANCE_MATRIX.md`

---

## Verdict

| Gate | Result |
|------|--------|
| TEST functional readiness of the unreleased GH set | **PASS** |
| Full GeneralSys regression | **PASS** — 1846 passed, 0 failed, 8 skipped |
| Isolated MariaDB Accept / sequence races | **PASS** |
| Independent confirmation that LIVE has not received this set | **PASS** (public assets only) |
| LIVE release / deploy | **BLOCKED** |

LIVE release is blocked because:

1. The entire GH-15 through GH-16 change set is **uncommitted**. TEST Git HEAD is still the historical baseline.
2. LIVE code path, database, migrations, and crontab cannot be inspected from this host.
3. GH-15 schema (`ACTION` enum + `gh_ops_task_acceptance`) is a required LIVE migration and has not been authorized.
4. LIVE `schedule:run` cron is unknown.
5. No owner authorization has been given to commit, push, or deploy.

---

## 1. Release inventory

### 1.1 TEST Git state

| Item | Value |
|------|--------|
| Branch | `release/generalsys-full-20261108` |
| HEAD | `e462715c99fda1f5728a6b553abbcdb10c4c715b` |
| HEAD subject | `feat(gh): enhance customer address management with GPS functionality` |
| HEAD author/date | `i-digital-cs` · `2026-11-29 11:58:19 +0000` |
| `origin/release/generalsys-full-20261108` | same `e462715` |
| Working tree | **DIRTY** |
| Staged | **101** files |
| Unstaged | **0** |
| Untracked | **0** |
| Committed GH-15–GH-16 commits after baseline | **none** |

Every General House change currently on TEST that is not in LIVE is in the **index**, not in a commit.

### 1.2 Baseline `e462715`

The owner-named baseline is treated as historical until independently confirmed.

| Check | Result |
|-------|--------|
| Object exists locally | yes, commit |
| TEST HEAD equals `e462715` | yes |
| Origin release-branch tip equals `e462715` | yes |
| LIVE login JS | `assets/app-BXvWc-Rv.js` |
| LIVE login RTL CSS | `assets/app-lj4fQNUO.css` |
| LIVE JS SHA-256 vs `git show e462715:public/build/assets/app-BXvWc-Rv.js` | identical `036cee34cc97d07cd6f66bef611dbb596076073befc6a85b26a374c3fe6e23a4` (145446 bytes) |
| LIVE RTL CSS SHA-256 vs baseline | identical `b2bc0cd51d654f1d7b0030f69b7fe30802cefa245db8cfcb0783d575a2e397cf` (381884 bytes) |
| LIVE `app-DbOt1GO7.js` / `app-DmqmXzeT.css` / `app-CdrV0LVP.css` | HTTP 404 |
| LIVE Git SHA | **not independently confirmable** — no LIVE filesystem or `.git` |
| LIVE database / migrate status | **not independently confirmable** |

**Finding BASELINE-1:** Public LIVE assets match the `e462715` compiled bundle. That is strong evidence LIVE is still on the historical frontend of that baseline. It is not a full LIVE git/DB confirmation.

**Finding BASELINE-2:** `/home/d14098/public_html` is **not** the GeneralSys LIVE document root. It has no `.git` and contains unrelated SQL backups. Do not treat it as LIVE GeneralSys.

**Finding BASELINE-3:** Extra local worktrees `/tmp/gh91-pre-gh` and `/tmp/gh91-rc` are unrelated historical General House worktrees. They are not part of this release set.

### 1.3 Committed vs uncommitted

| Class | Contents |
|-------|----------|
| Committed | Baseline `e462715` only |
| Uncommitted, staged | All GH-15 Phase B through GH-16 files below |
| Uncommitted, unstaged | none |
| Untracked | none |

### 1.4 File inventory vs `e462715`

Counts: **33 added**, **63 modified**, **3 deleted**, **2 renamed** (101 paths).

#### Added

```text
app/Http/Requests/GeneralHouse/AcceptGhOrderRequest.php
app/Models/GeneralHouse/GhOpsTaskAcceptance.php
app/Services/GeneralHouse/Orders/GhDailyMovementEligibility.php
app/Services/GeneralHouse/Orders/GhOrderAcceptanceService.php
app/Support/GeneralHouse/GhAcceptRole.php
app/Support/GeneralHouse/GhOpsArrangementStatus.php
database/migrations/2026_12_13_150000_gh15_action_status_and_task_acceptance.php
docs/general-house/GH15A_OWNER_UAT_CORRECTIONS.md
docs/general-house/GH15B_STRICT_DAILY_MOVEMENT_DATE_ELIGIBILITY.md
docs/general-house/GH15C_DRIVER_DAILY_MOVEMENT_CONSOLIDATION.md
docs/general-house/GH15D_SEQUENCE_SAVE_422_REGRESSION_FIX.md
docs/general-house/GH15D_TEST_ACTIVATION_VERIFICATION.md
docs/general-house/GH15E_SEQUENCE_PERSISTENCE_ROOT_CAUSE_AND_FIX.md
docs/general-house/GH15F_DRIVER_TAB_FINALIZATION.md
docs/general-house/GH15_ACCEPTANCE_MATRIX.md
docs/general-house/GH15_LIFECYCLE_AND_PERMISSION_MATRIX.md
docs/general-house/GH15_MIGRATION_AND_CUTOVER.md
docs/general-house/GH15_PHASE_B_IMPLEMENTATION.md
docs/general-house/GH16_CUSTOMER_CARE_EMPLOYEE_MANAGEMENT_AUDIT.md
docs/general-house/GH16_LIMITED_EMPLOYEE_VISIBILITY_IMPLEMENTATION.md
docs/general-house/GH_ORDER_LIFECYCLE_AND_DAILY_MOVEMENT_PHASE_A_AUDIT.md
public/build/assets/app-DbOt1GO7.js
resources/js/pages/gh-route-sequence-payload.js
tests/Feature/GeneralHouse/Gh15LifecycleAndDailyMovementTest.php
tests/Feature/GeneralHouse/Gh15aOwnerUatCorrectionsTest.php
tests/Feature/GeneralHouse/Gh15bStrictDailyMovementDateEligibilityTest.php
tests/Feature/GeneralHouse/Gh15cDriverDailyMovementConsolidationTest.php
tests/Feature/GeneralHouse/Gh15dSequenceSaveContractTest.php
tests/Feature/GeneralHouse/Gh15eSequencePersistenceInteractionTest.php
tests/Feature/GeneralHouse/Gh16LimitedEmployeeVisibilityAndDriverTabsTest.php
tests/js/gh15d-sequence-payload-runner.mjs
tests/js/gh15d-sequence-payload.test.mjs
tests/js/gh15e-sequence-interaction.mjs
```

This GH-17 report is written after the inventory snapshot and is currently untracked until staged by a later authorized action.

#### Deleted

```text
public/build/assets/app-BXvWc-Rv.js
resources/views/gh/driver/history.blade.php
resources/views/gh/driver/partials/movement-card.blade.php
```

#### Renamed compiled CSS

```text
public/build/assets/app-DiP7BfVy.css → public/build/assets/app-CdrV0LVP.css
public/build/assets/app-lj4fQNUO.css → public/build/assets/app-DmqmXzeT.css
```

#### Modified application / assets / routes / lang / schema doc

```text
app/Console/Commands/GhPromotePickupEligibleCommand.php
app/Http/Controllers/GeneralHouse/DriverWorkspaceController.php
app/Http/Controllers/GeneralHouse/OrderController.php
app/Http/Requests/GeneralHouse/ApplyGhDriverRouteSequenceRequest.php
app/Http/Requests/GeneralHouse/ReorderGhDriverListRequest.php
app/Http/Requests/GeneralHouse/UndoGhDriverRouteSequenceRequest.php
app/Models/GeneralHouse/GhOrder.php
app/Services/Employees/EmployeeService.php
app/Services/GeneralHouse/Orders/GhDriverMovementLogService.php
app/Services/GeneralHouse/Orders/GhDriverRouteSequenceService.php
app/Services/GeneralHouse/Orders/GhDriverWorkspaceService.php
app/Services/GeneralHouse/Orders/GhOpsGlobalSequenceService.php
app/Services/GeneralHouse/Orders/GhOrderAssignmentService.php
app/Services/GeneralHouse/Orders/GhOrderBoardService.php
app/Services/GeneralHouse/Orders/GhOrderManualTransitionService.php
app/Services/GeneralHouse/Orders/GhOrderStateService.php
app/Services/GeneralHouse/Orders/GhPickupEligibilityService.php
app/Support/GeneralHouse/GhOrderAccess.php
app/Support/GeneralHouse/GhOrderBoardTab.php
app/Support/GeneralHouse/GhOrderEventType.php
app/Support/GeneralHouse/GhOrderStatus.php
docs/DATABASE_SCHEMA.md
lang/ar/gh.php
lang/en/gh.php
package-lock.json
package.json
public/build/manifest.json
resources/js/pages/gh-route-sequence.js
resources/scss/_general-house.scss
resources/views/gh/driver/dashboard.blade.php
resources/views/gh/orders/index.blade.php
resources/views/gh/orders/partials/logistics.blade.php
resources/views/gh/partials/order-board-sequence-global.blade.php
resources/views/gh/partials/order-card.blade.php
resources/views/gh/partials/order-status-badge.blade.php
routes/console.php
routes/web.php
```

#### Modified tests

```text
tests/Feature/Admin/EmployeeCrudTest.php
tests/Feature/GeneralHouse/AdminOrderDeletionTest.php
tests/Feature/GeneralHouse/CustomerCareRoleAccessTest.php
tests/Feature/GeneralHouse/DriverBoardTaskVisibilityTest.php
tests/Feature/GeneralHouse/DriverMovementLogTest.php
tests/Feature/GeneralHouse/DriverWorkspaceTest.php
tests/Feature/GeneralHouse/Gh09Gh10CorrectiveTest.php
tests/Feature/GeneralHouse/Gh09Gh10SecondUatCorrectiveTest.php
tests/Feature/GeneralHouse/Gh09RouteSequenceTest.php
tests/Feature/GeneralHouse/Gh09V2GlobalMixedSequenceTest.php
tests/Feature/GeneralHouse/Gh09V2SequenceEndpointConfigTest.php
tests/Feature/GeneralHouse/Gh10NonConsecutiveCustomerGroupingTest.php
tests/Feature/GeneralHouse/InvoiceIndependentDeliveryTest.php
tests/Feature/GeneralHouse/InvoiceTest.php
tests/Feature/GeneralHouse/LogisticsTest.php
tests/Feature/GeneralHouse/OrderBoardCardStackTest.php
tests/Feature/GeneralHouse/OrderBoardDailyMovementTest.php
tests/Feature/GeneralHouse/OrderBoardV2Test.php
tests/Feature/GeneralHouse/OrderManualTransitionTest.php
tests/Feature/GeneralHouse/OrderSequencePermissionsTest.php
tests/Feature/GeneralHouse/OrderStatusSyncAndSchedulerTest.php
tests/Feature/GeneralHouse/OrdersTest.php
tests/Feature/GeneralHouse/PackagePickupStaffCountingTest.php
tests/Feature/GeneralHouse/PickupCalendarDayPromotionTest.php
tests/Feature/GeneralHouse/ScheduledPickupTest.php
tests/Feature/GeneralHouse/TimezoneIntegrityTest.php
```

### 1.5 Unrelated changes

No Attendance, Payroll, Gross, Capacitor, or other-module source files are in the staged set.

Must **not** be included in any future release artifact:

| Item | Reason |
|------|--------|
| `.env` | secrets; gitignored |
| `backup.sql`, `storage/backups/`, sqlite dumps | backups / local DBs; gitignored |
| `storage/logs/*` | runtime logs |
| TEST UAT account `care.uat@generalsys.test` / user 33 | TEST-only **database** record, not a source file |
| `/tmp/gh91-*` worktrees | unrelated local worktrees |
| `node_modules/` | not tracked; Hostinger must not run `npm install` |
| LIVE `/home/d14098/public_html` contents | not GeneralSys LIVE |

`jsdom` in `package.json` / `package-lock.json` is a **devDependency** for sequence interaction tests. It is required in the source release if tests are run locally. It is not a Hostinger runtime package.

`composer.lock` is unchanged.

### 1.6 Required compiled assets

TEST currently serves:

| Asset | Role |
|-------|------|
| `public/build/manifest.json` | entry map |
| `assets/app-DbOt1GO7.js` | sequence + app bundle |
| `assets/app-DmqmXzeT.css` | RTL |
| `assets/app-CdrV0LVP.css` | LTR |

A LIVE deploy must upload the new `public/build` tree and must not leave LIVE on `app-BXvWc-Rv.js` / `app-lj4fQNUO.css`.

### 1.7 Secrets / TEST-only records

- No `.env`, SQL dump, or credential file is staged.
- Staged non-asset diff scan found no `APP_KEY`, private-key, or access-key patterns.
- TEST Care UAT identity lives only in `d14098_general` and audit docs. It must not be copied to LIVE as a fixture.

### 1.8 Database on TEST vs LIVE

TEST `php artisan migrate:status` shows `2026_12_13_150000_gh15_action_status_and_task_acceptance` **Ran** (batch 21).

LIVE migration status is unknown. A future LIVE release requires owner-authorized backup + `php artisan migrate --force` of that forward migration. `down()` drops acceptance history and rewrites `ACTION` to `LATER`. Rollback is not automatic.

```text
DATABASE CHANGES: YES (already applied on TEST; required later on LIVE)
SCHEMA MIGRATIONS CREATED: YES (GH-15; already in the staged set)
DATA MIGRATION OR BACKFILL: NO
PRODUCTION DEPLOYMENT PROCEDURE: BLOCKED
HARDCODED ID SAFETY: NOT APPLICABLE
DATABASE MIGRATION POLICY: PASS on TEST; LIVE blocked pending authorization
```

---

## 2. Functional regression

This audit re-ran the isolated PHPUnit suites. It did not mutate TEST business rows and did not use browser captures.

| Area | Evidence | Result |
|------|----------|--------|
| Order create/edit | `OrdersTest`, `OrdersTest` lifecycle callers, GH suite | PASS |
| Customer and address management | `CustomerAddressManagementTest`, `GhCustomerAddressLocationTest`, `OrderAddressSelectionTest` | PASS |
| Order lifecycle Later/Action/Pickup/Working/Delivery/Completed | `Gh15LifecycleAndDailyMovementTest`, `PickupCalendarDayPromotionTest`, `InvoiceIndependentDeliveryTest` | PASS |
| Driver assignment / reassignment | `DriverBoardTaskVisibilityTest`, `Gh15LifecycleAndDailyMovementTest` reassignment pending | PASS |
| Order acceptance | `Gh15LifecycleAndDailyMovementTest`, `Gh15aOwnerUatCorrectionsTest` | PASS |
| Pending Arrangement | GH-15A/15D/15E tests | PASS |
| Global sequence persistence | `Gh15dSequenceSaveContractTest`, `Gh15eSequencePersistenceInteractionTest` | PASS |
| Cross-role sequence synchronization | GH-15E Manager / Care / Driver interaction tests | PASS |
| Undo and stale-revision protection | GH-15D/15E; `test_stale_sequence_rejected` | PASS |
| Customer playing-card grouping | `Gh10NonConsecutiveCustomerGroupingTest`, GH-09/10 corrective tests | PASS |
| Driver workspace tabs | `Gh16LimitedEmployeeVisibilityAndDriverTabsTest`, `OrderBoardDailyMovementTest` | PASS |
| Customer Care employee management | `EmployeeCrudTest` Care list/search/status/redirect tests; Assistant exclusion | PASS |
| Pricing / invoice / payment | `Gh14PriceListsTest`, `InvoiceTest`, `PaymentTest`, `InvoiceIndependentDeliveryTest` | PASS |
| Manager / Driver / Care isolation | `DriverWorkspaceTest`, `OrderSequencePermissionsTest`, `CustomerCareRoleAccessTest`, GH-16 isolation test | PASS |

### Commands and totals

```text
php artisan test tests/Feature/GeneralHouse tests/Unit/GeneralHouse --no-coverage
  7 skipped, 687 passed (4669 assertions)

php artisan test tests/Feature/Admin/EmployeeCrudTest.php tests/Feature/AssistantRoleTest.php --no-coverage
  51 passed (279 assertions)

node tests/js/gh15d-sequence-payload.test.mjs
  ok

php artisan test --filter='Gh15eSequencePersistenceInteractionTest|Gh15dSequenceSaveContractTest|PickupCalendarDayPromotionTest|TimezoneIntegrityTest|OrderStatusSyncAndSchedulerTest|Gh15LifecycleAndDailyMovementTest|Gh16LimitedEmployeeVisibilityAndDriverTabsTest' --no-coverage
  55 passed (433 assertions)
```

Skipped GH tests are environment-gated, not functional failures:

- 4 `DriverCashSettlementConcurrencyTest` cases require an isolated disposable MySQL test database
- `GeoAppCutoverTest` / `GeoManagementUxTest` / `MultiCountryGeoUatTest` skip when TEST inventory zone fixtures are not present in sqlite

Owner UAT results supplied with this request remain the operational acceptance evidence. This audit does not re-run owner UAT.

---

## 3. Scheduler verification

Transition tests used sqlite in-memory fixtures only. The TEST MySQL scheduler command was **not** invoked by this audit.

### 3.1 Later → Action at 08:00 Asia/Dubai

`GhPickupEligibilityService`:

- Eligible at 08:00 Dubai on the pickup calendar date
- Before 08:00, today’s pickups stay Later
- Dubai midnight does **not** promote
- Same-day create at/after 08:00 enters Action immediately

Covered by `PickupCalendarDayPromotionTest`, `Gh15LifecycleAndDailyMovementTest`, `TimezoneIntegrityTest`.

### 3.2 Registration and frequency

`routes/console.php`:

```text
Schedule::command('gh:promote-pickup-eligible')->everyFiveMinutes()->withoutOverlapping();
```

`php artisan schedule:list` on TEST:

- `queue:work --stop-when-empty ...` every minute
- `reports:warn-missing 0` at 21:00
- `reports:warn-missing 1` at 08:00
- `gh:promote-pickup-eligible` every 5 minutes

The GH command is **not** a `dailyAt('08:00')` job. Eligibility is computed in Asia/Dubai inside the service.

### 3.3 Host cron

Inspected, not modified:

```text
* * * * * cd /home/d14098/generalsys.idigital-cs.com && /usr/local/bin/php artisan schedule:run >> .../storage/logs/scheduler.log 2>&1
```

TEST `storage/logs/scheduler.log` shows `gh:promote-pickup-eligible` completing about every 5 minutes, for example `2026-12-14 16:30:07` and `16:35:06`.

LIVE crontab: **unknown**.

### 3.4 Missed-run catch-up

Any Later whose pickup-date 08:00 Dubai has passed is selected on the next healthy 5-minute run, including overdue dates. Held Later stays Later.

`Gh15LifecycleAndDailyMovementTest::test_missed_and_overdue_later_catch_up_and_held_stays_held` PASS.

### 3.5 Duplicate execution protection

- Laravel `withoutOverlapping()` on the scheduled command
- Per-row `lockForUpdate()`
- Already-ACTION rows skipped
- Repeated `gh:promote-pickup-eligible` writes one `ACTION_PROMOTED` event

`PickupCalendarDayPromotionTest::test_scheduler_command_promotes_idempotently_with_audit_and_no_side_effects` PASS.

### 3.6 Working → Delivery

Still owned by the same command via `promoteEligibleWorkingToDelivery()`.

- Same-day: `picked_up_at + 2 hours`
- Future delivery day: 08:00 Asia/Dubai on the scheduled delivery date
- Invoice not required
- Missing pickup or missing schedule blocks auto-promotion
- Hold blocks; resume is idempotent

`OrderStatusSyncAndSchedulerTest` PASS.

### 3.7 Timezone boundaries

Distinguish:

| Clock | Used for |
|-------|----------|
| `config('app.timezone')` = `Africa/Cairo` | Laravel `dailyAt('08:00')` for `reports:warn-missing 1` |
| `config('general_house.timezone')` = `Asia/Dubai` | GH Later→Action and Working→Delivery eligibility |
| UTC storage | GH datetime columns |

08:00 Dubai = 04:00 UTC. Cairo 08:00 is **not** the GH promotion instant. `TimezoneIntegrityTest` asserts Dubai midnight does not promote and 08:00 Dubai does.

### 3.8 No premature or unauthorized transitions

- Later does not auto-become Pickup
- Action never auto-becomes Pickup
- Manager cannot promote Later to Action/Pickup before eligibility
- Driver and Employee manual Action promotion is 403
- Action cannot jump to Working without accept + pickup confirmation
- Held orders are not auto-promoted

---

## 4. GH-17A completion

GH-17A audited all 101 staged files, ran the full GeneralSys suite, proved Accept and sequence races on disposable MariaDB `d14098_ghconc`, and documented the LIVE migration/rollback/release procedure. Details are in the three GH-17A reports listed above.

Full-app totals: **1846 passed, 0 failed, 8 skipped**. Skip reasons are environment gates (sqlite PHPUnit vs disposable MySQL; sqlite missing TEST zone fixtures 1/2).

Default PHPUnit skipped the four MySQL cash-concurrency cases. A follow-up with the disposable env ran those MySQL cases: **4/4 PASS**. Gross MySQL fork remains skipped because that test also requires the PHPUnit default connection to be MySQL.

TEST `d14098_general` counts stayed `orders=15`, `users=33`, `acceptance=6`.

## 5. Remaining release risks

- Uncommitted 101-file set: a release requires an authorized commit and a curated artifact.
- LIVE git/DB/cron cannot be verified from this account.
- LIVE `migrate:status` is unknown; if LIVE is behind `e462715`, earlier Pending migrations must run before GH-15.
- GH-15 migration must run on LIVE only after backup and owner authorization.
- Existing LIVE Later rows, if any, would promote to ACTION on the first eligible scheduler ticks after migrate.
- Migration `down()` is destructive to acceptance history.
- Gross MySQL parallel proof is still skipped under default PHPUnit sqlite.
- Deferred Roles & Permissions work is out of this release.

---

## 6. End-of-step report

```text
Task ID: GH-17 / GH-17A
Commands: git inventory; LIVE asset compare; crontab; schedule:list; migrate:status; full php artisan test; disposable MariaDB concurrency; GH-17A reports
Automated tests: PASS (1846 passed, 0 failed, 8 skipped)
UI/UX (AR+EN, RTL+LTR, 375/768/1280): N/A (audit only; no UI change; no screenshots)
Next task allowed: no — STOP. LIVE release remains blocked pending owner authorization and LIVE-account access.
```

STOP. No deploy. Await owner authorization.
