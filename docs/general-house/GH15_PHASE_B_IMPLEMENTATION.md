# GH-15 Phase B — Implementation Report

> **GH-15A supersession (2026-12-13):** Owner UAT removed the Attention tab and the actor-dependent pending-visibility policy. Current rules are in `GH15A_OWNER_UAT_CORRECTIONS.md` and the updated GH-15 matrices. Sections below that describe Attention or staff-accept hide-from-driver are historical Phase B notes only.

**Date:** 2026-12-13  
**Environment:** TEST only — `https://generalsys.idigital-cs.com`  
**Path:** `/home/d14098/generalsys.idigital-cs.com`  
**Database:** `d14098_general` @ `127.0.0.1`  
**APP_ENV:** `production` (TEST host)  
**Constraints honoured:** no LIVE changes · no commit · no push · no deploy · no screenshots / browser captures  

Phase A baseline: `docs/general-house/GH_ORDER_LIFECYCLE_AND_DAILY_MOVEMENT_PHASE_A_AUDIT.md`

Owner-approved decisions implemented: Option B driver acceptance, expanded accept/reorder permissions, forward migration.

---

## 1. Environment verification (before mutation)

| Check | Result |
|-------|--------|
| CWD | `/home/d14098/generalsys.idigital-cs.com` |
| `APP_URL` | `https://generalsys.idigital-cs.com` |
| `APP_ENV` | `production` |
| `config('app.timezone')` | `Africa/Cairo` |
| `config('general_house.timezone')` | `Asia/Dubai` |
| DB | `d14098_general` |

LIVE (`public_html/system`) was not touched.

---

## 2. Backup

| Item | Value |
|------|--------|
| Path | `/home/d14098/backups/gh15_pre_phase_b_20261213T150036Z.sql` |
| Size | 15M |
| Lines | 35236 |
| SHA-256 | `6afcf59921cc759de141b3cd096034298dc36270c89b19b9d65825f33b65da87` |
| Dump completed | `2026-12-13 15:00:41` (host clock) |
| Verified database | `d14098_general` |

---

## 3. Final lifecycle

```text
LATER → ACTION → PICKUP → WORKING → DELIVERY → COMPLETED
                 ↘ CANCELLED / hold / existing exceptional paths preserved
```

- **ACTION** is a persisted `gh_orders.status` value.
- Accept (`POST /service/gh/orders/{order}/accept`) is the only Action → Pickup path.
- Pickup confirm (`PICKUP → WORKING`) remains the physical package-collection step and is blocked while Pending Arrangement is open.
- Existing cancel, hold (`auto_promote_held`), reschedule, failed-pickup, and invoice/payment flows are preserved.

---

## 4. Previous versus new automatic transitions

| Transition | Before GH-15 | After GH-15 |
|------------|--------------|-------------|
| Create same Dubai calendar day | `PICKUP` immediately after midnight | **Before 08:00 Dubai → LATER**. **At/after 08:00 Dubai → ACTION** |
| Future date create | `LATER` | `LATER` (unchanged) |
| Scheduler Later promotion | `LATER → PICKUP` at **00:00 Asia/Dubai** | `LATER → ACTION` at **08:00 Asia/Dubai**, catch-up |
| Midnight Later → Pickup | Yes (D-GH-022) | **Removed** |
| Action → Pickup | Did not exist | **Never automatic**. Requires explicit Accept |
| Working → Delivery | Same-day +2h after actual pickup; future day **08:00 Asia/Dubai** on delivery date | **Preserved, unchanged** |
| Hold / `auto_promote_held` | Blocks Later auto-promotion | Blocks Later → Action. Held orders stay Later |

Early manual Later → Action before 08:00 is rejected. Manual Later → Pickup is closed. Manager may still promote eligible Later → Action after the 08:00 boundary.

---

## 5. All 08:00 AM automation (explicit findings)

| Job / rule | Timezone | GH-15 change |
|------------|----------|--------------|
| `gh:promote-pickup-eligible` → `promoteEligibleLaterOrders()` | Eligibility **Asia/Dubai** | Now **LATER → ACTION** at 08:00 pickup date. Catch-up every 5 minutes. |
| Same command → `promoteEligibleWorkingToDelivery()` | Delivery eligibility **Asia/Dubai** | **Unchanged**. Future-day WORKING → DELIVERY still 08:00 Dubai on the scheduled delivery date. Same-day still +2h after pickup. |
| `reports:warn-missing 1` | Laravel scheduler `dailyAt('08:00')` in **app timezone Africa/Cairo** | **Unrelated HR daily-report warning. Not modified.** |
| Midnight Later promotion | — | **Removed**. Dubai midnight does not promote. |

No other GH lifecycle auto-transition uses 08:00.

Laravel `everyFiveMinutes()` follows the app timezone. GH eligibility uses `Asia/Dubai` independently of the server/app timezone, including SQL UTC cutoff catch-up.

---

## 6. Scheduler frequency, timezone, catch-up

- Command: `gh:promote-pickup-eligible`
- Frequency: every **5 minutes**, `withoutOverlapping()`
- Host cron (inspected, not modified):  
  `* * * * * cd /home/d14098/generalsys.idigital-cs.com && /usr/local/bin/php artisan schedule:run >> .../storage/logs/scheduler.log`
- `schedule:list` shows the GH command due every five minutes.
- After TEST migrate, the scheduler log recorded a successful `gh:promote-pickup-eligible` run.
- Catch-up: any Later whose pickup-date 08:00 Dubai has passed is eligible, including overdue pickup dates and missed scheduler windows.
- Idempotent: already-ACTION rows are skipped; repeated runs write one `ACTION_PROMOTED` event.
- Concurrency: each Later row is promoted inside a transaction with `lockForUpdate()`.
- Held Later orders are skipped.

---

## 7. ACTION acceptance and Pending Arrangement

Authorized Accept actors: Manager, Customer Care (Service module), assigned pickup driver.

Acceptance (atomic, `lockForUpdate`):

1. Order must be `ACTION`.
2. Pickup driver must be assigned.
3. Status becomes `PICKUP`.
4. `gh_ops_task_acceptance` stores actor, role (`MANAGER` / `CUSTOMER_CARE` / `DRIVER`), timestamp, `arrangement_status=PENDING`.
5. Staff accept → `driver_visible=false`. Driver accept (Option B) → `driver_visible=true`.
6. Repeated accept of an already-PICKUP order returns the current row; unique `(order_id, task_type)` prevents duplicate acceptance rows.

Pending Arrangement is **not** an order status.

- Pending pickup tasks sort to the **top** of Daily Movement / sequence tray.
- Visual: distinct background/border + label EN `Pending Arrangement` / AR `بانتظار الترتيب`.
- Staff Daily shows pending tasks for the selected driver.
- Staff-accepted pending tasks stay hidden from the driver Daily, pickup page, and confirm endpoint until arrangement is completed.
- Driver-accepted pending tasks appear on that driver’s Daily immediately; the driver may arrange without staff approval.
- Sequence save clears pending **only** for keys listed in `arranged_pending_keys`.
- Generic reorder that omits a pending key leaves it pending.
- Pickup confirm is rejected for pending tasks for all roles, including direct POST.
- WORKING → DELIVERY does **not** create an acceptance/pending row.

Reassignment of a pending Pickup:

- Pending state is preserved.
- Previous driver loses access immediately.
- New driver does **not** inherit driver-accept visibility (`driver_visible=false`).
- Staff Daily for the new driver shows the pending task at the top.
- Acceptance history is kept.
- Assignment change is recorded through the existing assignment audit path.

---

## 8. Daily Movement eligibility

Daily Movement contains **only** `PICKUP` and `DELIVERY`.

Excluded: `LATER`, `ACTION`, `WORKING`, `COMPLETED`, `CANCELLED`. A timestamp falling on today’s Dubai date does not admit those statuses.

Overdue unfinished Pickup and Delivery tasks remain eligible so operational work is not lost.

---

## 9. Global driver selector

Staff orders header, beside Add Order:

- All Drivers
- Individual eligible drivers
- AR + EN labels

**All Drivers:** Daily Movement tab is hidden. Direct `tab=daily` or `mode=sequence` without `ops_driver_id` redirects to Pickup. No combined all-driver Daily is rendered.

**Specific driver:** Daily is shown and scoped. `ops_driver_id` is preserved across tab switches and refresh.

**Driver workspace:** automatically scoped to the authenticated driver. No selector for other drivers.

### Responsible-driver mapping

| Stage / tab | Driver field |
|-------------|--------------|
| Later, Action, Pickup | `pickup_driver_id` |
| Daily Movement Pickup task | `pickup_driver_id` |
| Delivery tab and Daily Delivery task | `delivery_driver_id` |
| Working, Completed, Attention (staff selector) | pickup **or** delivery driver, because an order in those stages can have either assignment |

Historical unrelated assignments are not used as the selector key. Current `pickup_driver_id` / `delivery_driver_id` are the operational owners.

---

## 10. GH-09 / GH-10 preserved

- Canonical mixed sequence remains `gh_ops_task_positions` + revision + undo.
- No second sequencing table.
- Driver-scoped apply uses `mergeDriverSubsequence` so other drivers keep relative order.
- Stale `expected_revision` returns 409.
- GH-10 customer grouping remains Daily-only. Pending cards are lifted above arranged groups and are not buried inside a collapsed customer group.
- Grouping does not mutate the persisted sequence.

---

## 11. Changed files

### Application

- `app/Console/Commands/GhPromotePickupEligibleCommand.php`
- `app/Http/Controllers/GeneralHouse/DriverWorkspaceController.php`
- `app/Http/Controllers/GeneralHouse/OrderController.php`
- `app/Http/Requests/GeneralHouse/AcceptGhOrderRequest.php` *(new)*
- `app/Http/Requests/GeneralHouse/ApplyGhDriverRouteSequenceRequest.php`
- `app/Http/Requests/GeneralHouse/ReorderGhDriverListRequest.php`
- `app/Http/Requests/GeneralHouse/UndoGhDriverRouteSequenceRequest.php`
- `app/Models/GeneralHouse/GhOrder.php`
- `app/Models/GeneralHouse/GhOpsTaskAcceptance.php` *(new)*
- `app/Services/GeneralHouse/Orders/GhDriverRouteSequenceService.php`
- `app/Services/GeneralHouse/Orders/GhDriverWorkspaceService.php`
- `app/Services/GeneralHouse/Orders/GhOpsGlobalSequenceService.php`
- `app/Services/GeneralHouse/Orders/GhOrderAcceptanceService.php` *(new)*
- `app/Services/GeneralHouse/Orders/GhOrderAssignmentService.php`
- `app/Services/GeneralHouse/Orders/GhOrderBoardService.php`
- `app/Services/GeneralHouse/Orders/GhOrderManualTransitionService.php`
- `app/Services/GeneralHouse/Orders/GhOrderStateService.php`
- `app/Services/GeneralHouse/Orders/GhPickupEligibilityService.php`
- `app/Support/GeneralHouse/GhAcceptRole.php` *(new)*
- `app/Support/GeneralHouse/GhOpsArrangementStatus.php` *(new)*
- `app/Support/GeneralHouse/GhOrderAccess.php`
- `app/Support/GeneralHouse/GhOrderBoardTab.php`
- `app/Support/GeneralHouse/GhOrderEventType.php`
- `app/Support/GeneralHouse/GhOrderStatus.php`

### Schema / routes / UI / i18n / assets

- `database/migrations/2026_12_13_150000_gh15_action_status_and_task_acceptance.php` *(new)*
- `docs/DATABASE_SCHEMA.md`
- `lang/ar/gh.php`
- `lang/en/gh.php`
- `resources/js/pages/gh-route-sequence.js`
- `resources/scss/_general-house.scss`
- `resources/views/gh/driver/dashboard.blade.php`
- `resources/views/gh/orders/index.blade.php`
- `resources/views/gh/orders/partials/logistics.blade.php`
- `resources/views/gh/partials/order-board-sequence-global.blade.php`
- `resources/views/gh/partials/order-card.blade.php`
- `resources/views/gh/partials/order-status-badge.blade.php`
- `routes/console.php`
- `routes/web.php`
- `public/build/*` (Vite production rebuild)

### Tests

- `tests/Feature/GeneralHouse/Gh15LifecycleAndDailyMovementTest.php` *(new)*
- Contract updates: AdminOrderDeletion, CustomerCareRoleAccess, DriverBoardTaskVisibility, DriverWorkspace, Gh09/Gh10, Invoice, InvoiceIndependentDelivery, Logistics, OrderBoard*, OrderManualTransition, OrderSequencePermissions, Orders, PackagePickupStaffCounting, PickupCalendarDayPromotion, ScheduledPickup, TimezoneIntegrity.

### GH-15 docs

- `docs/general-house/GH15_PHASE_B_IMPLEMENTATION.md`
- `docs/general-house/GH15_LIFECYCLE_AND_PERMISSION_MATRIX.md`
- `docs/general-house/GH15_MIGRATION_AND_CUTOVER.md`
- `docs/general-house/GH15_ACCEPTANCE_MATRIX.md`

---

## 12. Test and build results

Commands:

```text
php artisan test tests/Feature/GeneralHouse tests/Unit/GeneralHouse --no-coverage
vendor/bin/pint --dirty --test
php -l <touched PHP>
php artisan route:list --path=gh
php artisan schedule:list
php artisan migrate --force
npx vite build
crontab -l
```

| Gate | Result |
|------|--------|
| GH Feature + Unit | **645 passed**, **7 skipped**, **0 failed**, **4238 assertions** |
| Pint | PASS |
| `php -l` | PASS |
| Vite production build | PASS (`✓ built in 5.02s`) |
| `route:list` | PASS; `gh.orders.accept` registered |
| Scheduler registration | `gh:promote-pickup-eligible` every 5 minutes |
| TEST migrate | `2026_12_13_150000_gh15_action_status_and_task_acceptance` Ran |

Skipped (pre-existing, not GH-15):

1–4. `DriverCashSettlementConcurrencyTest` — disposable MySQL concurrency DB not configured.  
5. `GeoAppCutoverTest` — TEST inventory zones 1/2 absent from scratch DB.  
6. `GeoManagementUxTest` — TEST inventory zone 1 absent from scratch DB.  
7. `MultiCountryGeoUatTest` — same scratch-inventory limitation.

No browser visual UAT was performed. Owner UAT is required.

---

## 13. Remaining risks

- Concurrent Accept is serialized by row lock + unique key. A dedicated multi-connection race test was not added (PHPUnit uses sqlite `:memory:`).
- Driver undo remains forbidden; staff undo restores the previous acceptance snapshot so a reversed arrangement can restore pending + hide.
- Sequence UI depends on the client sending `arranged_pending_keys` only for pending cards actually placed into the operational groups.
- Staff Working / Completed / Attention driver filtering matches either current assignment; an order with both drivers appears for either selected driver.
- Visual RTL/LTR/responsive acceptance is **not** claimed without owner UAT.
- Scheduler catch-up of eligible Later rows on TEST after migrate found **zero** Later rows (see cutover doc). Future Later rows will promote on the next eligible 5-minute tick.

---

## 14. Deviations from approved requirements

None material.

Documented implementation choices that stay inside the approved policy:

- Default staff orders URL without `ops_driver_id` opens **Pickup**, because Daily is hidden for All Drivers.
- Legacy `gh.driver.reorder-pickups` / `reorder-deliveries` remain staff-operated. Drivers rearrange through GH-09 V2 `gh.orders.sequence.apply`.
- Driver sequence **undo** remains staff-only (`mayOperate`).

---

## 15. Stop

TEST implementation and automated verification are complete.

**Do not commit, push, or deploy.**  
Await explicit owner UAT acceptance and separate LIVE release authorization.
