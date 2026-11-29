# GH-09 V2 & GH-10 — Post-LIVE Defect Audit (Investigation Only)

**Date:** 2026-11-29  
**Environment:** TEST only (`generalsys.idigital-cs.com`)  
**Mode:** Investigation + proposed solution — **no code fixes, no LIVE changes, no commit/push/deploy, no schema changes in this phase**

---

## Executive summary

| Issue | Verdict |
|---|---|
| **Issue 1** — Admin sequence not reflected on driver workspace | **Confirmed.** Canonical `gh_ops_*` SSOT and Driver **Pickup/Delivery** boards preserve admin order. Driver **Daily Movement** (and any path through `groupByArea` → `sortOrdersForTab`) **re-sorts by schedule / zone.sort_order** and can invert the operational sequence. TEST DB evidence matches the reported 006↔007 inversion on Daily. |
| **Issue 2** — GH-10 overlapping card stack | **Confirmed UX reject + structural sequencing risk.** Absolute/overlapping “playing card” stack is admin-Daily-only by flag. `customerStackUnits()` also **pulls non-consecutive same-customer cards together**, changing visual execution order — incompatible with the owner rule that grouping must never reorder the route. |

**Migration required for the proposed fixes?** **No** (application/query/UI only). Existing `gh_ops_*` tables remain the SSOT.

---

## Issue 1 — Admin sequence → driver workspace

### 1.1 Observed (owner)

- Admin operational sequence: **GH-ORD-000006 before GH-ORD-000007**
- Driver workspace: **GH-ORD-000007 before GH-ORD-000006**

### 1.2 TEST database evidence (read-only)

Orders (driver `user_id=28`, same zone):

| reference | id | status | zone_id | pickup_starts_at (UTC) |
|---|---|---|---|---|
| GH-ORD-000006 | 6 | PICKUP | 1 | 2026-11-28 23:31:00 |
| GH-ORD-000007 | 7 | PICKUP | 1 | 2026-11-28 20:43:00 |

`gh_ops_task_positions` (revision **7**):

| order_id | task_type | position |
|---|---|---|
| 6 | PICKUP | **3** |
| 7 | PICKUP | **4** |

Legacy `gh_driver_list_positions` for these IDs: **empty** (not used for writes under V2).

Global flat projection includes `… → 6:PICKUP → 7:PICKUP → …` — SSOT agrees with admin.

### 1.3 Runtime rendering on TEST (same data)

| Surface | Order of 006 / 007 | Uses SSOT? |
|---|---|---|
| `GhOpsGlobalSequenceService::projectOrderIdsForDriver(PICKUP)` | 006 → 007 | Yes |
| `GhDriverRouteSequenceService::effectiveRoute(PICKUP)` | 006 → 007 | Yes |
| Driver board **Pickup** tab | 005, **006**, **007**, 008 | Yes |
| Driver board **Daily** tab | **007**, 008, **006** | **No — schedule** |
| `GhDriverWorkspaceService::actionablePickupsQuery` | 006 → 007 (when positions present) | Mostly (join + latent schedule tie-break) |

Driver default tab is **Pickup** (`DriverWorkspaceController` line 49). The inversion the owner saw matches **Daily Movement** (and would also appear if any consumer used schedule sorting). Pickup is currently correct on TEST for this pair.

### 1.4 End-to-end flow (admin reorder → driver)

```text
Admin Daily Reorder UI
  resources/views/gh/partials/order-board-sequence-global.blade.php
  (data-apply-url / data-undo-url / data-revision / data-filter-driver)
        │
        ▼
resources/js/pages/gh-route-sequence.js  →  POST apply/undo + CSRF
        │
        ▼
OrderController::applySequence / undoSequence
        │
        ▼
GhOpsGlobalSequenceService::apply / undo
  → writeGlobal() → gh_ops_task_positions + gh_ops_task_group_positions
  → bump gh_ops_global_revisions
        │
        ├─► Admin sequence board: effectiveGlobal()  ✅ SSOT
        │
        ├─► Driver Pickup/Delivery board:
        │     GhOrderBoardService::boardForDriver
        │       → GhDriverRouteSequenceService::effectiveRoute
        │         → projectOrderIdsForDriver / flatTaskKeys  ✅ SSOT
        │
        └─► Driver Daily board:
              boardForDriver → driverDailyMovementQuery (orderBy pickup_starts_at)
              → groupByArea → sortOrdersForTab (schedule again)
              → uasort buckets by zone.sort_order  ❌ NOT SSOT
```

### 1.5 Confirmed root causes

#### RC-1 (primary) — Driver Daily Movement ignores global sequence

**Files / lines:**

- `app/Services/GeneralHouse/Orders/GhOrderBoardService.php`
  - **503–518** — Daily/Later/Working/Complete path loads a plain query then `groupByArea(...)` without `preserveInputOrder` and without `effectiveRoute` / `projectMixedForDriver`.
  - **970–981** — `driverDailyMovementQuery()` orders by `pickup_starts_at`, `id`.
  - **595–630** — `groupByArea()` re-sorts via `sortOrdersForTab` unless `$preserveInputOrder`; then **uasort** groups by `zone.sort_order` / name — can invert cross-zone global group order.
  - **819–845** — `sortOrdersForTab` / `sortInstant` sort Daily by schedule timestamps.
  - **602–603** — Stale comment still says “ordered by `gh_driver_list_positions`” (legacy); Daily path never consulted ops positions.

**Current:** Driver Daily list order ≈ calendar/schedule (+ zone header order).  
**Expected:** Driver Daily (and every actionable driver list) = **subsequence of the canonical mixed global sequence** for that driver’s tasks.

#### RC-2 (latent) — Workspace queries keep schedule as secondary ORDER BY

**Files / lines:**

- `app/Services/GeneralHouse/Orders/GhDriverWorkspaceService.php`
  - **38–49** — after `orderedByPosition`, still `orderBy('gh_orders.pickup_starts_at')`.
  - **55–61** — deliveries: `orderByDesc('invoice_issued_at')`.
  - **68–78** — join `gh_ops_task_positions` on `(order_id, task_type)`.

When positions exist, primary position sort wins (TEST: 006 before 007). When positions are missing (new task not yet in `gh_ops_task_positions`), **schedule wins** and can diverge from `flatTaskKeys()` append order.

#### RC-3 (not the cause for 006/007 on Pickup) — Legacy tables

- `GhDriverListOrderService` / legacy `gh_driver_list_*` are compatibility/facade paths; V2 mutations write **only** `gh_ops_*`.
- Empty legacy rows for 006/007 on TEST → driver Pickup did **not** read legacy positions for this case.

#### RC-4 — Admin browse Daily (non-sequence) also schedule-sorted

- `adminQueryForTab` Daily (**856–858**) orders by `pickup_starts_at`.  
- Only **sequence mode** uses `effectiveGlobal()`.  
- Owner report cited **admin sequence** (SSOT) vs driver — consistent with RC-1 if the driver was on Daily, or if any non-SSOT surface was compared.

### 1.6 Verification against required invariants

| # | Invariant | Status on TEST today |
|---|---|---|
| 1 | Admin global sequence is SSOT | **Yes** for apply/undo + sequence UI (`GhOpsGlobalSequenceService`) |
| 2 | Driver filtering preserves relative global order | **Yes** in `projectMixedForDriver` / Pickup·Delivery boards; **No** on Driver Daily |
| 3 | Driver assignment does not reset task priority | **Yes** — assignment does not rewrite `gh_ops_task_positions` on these rows |
| 4 | Reload does not change persisted sequence | **Yes** for `gh_ops_*`; Daily **display** still wrong after reload |
| 5 | Mixed PICKUP+DELIVERY retain canonical order | **Yes** in SSOT flat keys; Driver Daily can interleave by schedule instead |
| 6 | Zone grouping cannot silently override ops sequence | **Violated** by `groupByArea` uasort on `zone.sort_order` (Daily path) |
| 7 | Admin driver-filtered reorder updates same canonical sequence | **Yes** — `apply(..., filterDriverUserId)` merge into same `gh_ops_task_positions` |

### 1.7 Automated reproduction (disposable SQLite)

One-shot Feature test (not left in tree) with business-day-overlapping timestamps:

```text
Admin apply: 006 then 007 (007 has earlier pickup_starts_at)
PICKUP board = ["GH-ORD-000006","GH-ORD-000007"]   ✅
DAILY  board = ["GH-ORD-000007","GH-ORD-000006"]   ❌ inverted
```

Command pattern used:

```bash
php artisan test --filter=_AuditReproduceOnceTest
```

Also confirmed on live TEST MySQL via `boardForDriver(driver=28)`: Daily `007,008,006` vs Pickup `005,006,007,008`.

### 1.8 Proposed implementation (Issue 1) — for owner approval

**Do not add a fallback route or dual SSOT.** Keep `gh_ops_*` only.

1. **Driver Daily Movement** must build cards from  
   `GhOpsGlobalSequenceService::projectMixedForDriver($driver)`  
   (or an equivalent board helper), preserving flat mixed order; zone headers may be **display-only** labels that do **not** re-sort (same pattern as Pickup’s `effectiveRoute` bucket rebuild from flat order).
2. Stop calling `sortOrdersForTab` / `zone.sort_order` uasort for any driver actionable route views.
3. Remove schedule secondary `orderBy` from `actionablePickupsQuery` / `actionableDeliveriesQuery` (or keep only as final tie-break after position, documented).
4. Align comments: remove `gh_driver_list_positions` wording from `groupByArea`.
5. Add regression tests:
   - Admin apply 006 before 007 with 007 earlier schedule → Driver Pickup **and** Daily both show 006→007.
   - Cross-zone: global group order Late-zone→Early-zone preserved on driver Daily despite `zone.sort_order`.
   - Filtered driver apply updates same positions; driver projection matches.
   - Mixed PICKUP+DELIVERY relative order on Daily.

**Migration:** none.

---

## Issue 2 — GH-10 stacked order card design

### 2.1 Current behavior

**Where enabled**

- Admin Orders board, **Daily** tab only:  
  `resources/views/gh/orders/index.blade.php` **130–135**  
  `enableCustomerStacks => ($board['tab'] ?? '') === 'daily'`
- Disabled in sequence mode (sequence partial replaces groups).
- Driver dashboard forces stacks **off**:  
  `resources/views/gh/driver/dashboard.blade.php` **37–43**  
  `enableCustomerStacks => false`

**Why admin-only today**

- Product choice in GH-10: browse density for managers on Daily; drivers kept flat to avoid hiding actions behind overlapped layers / inert cards.
- JS explicitly skips stacks inside sequence/sortable roots (`resources/js/pages/gh-order-board.js` **22–27**).

**Grouping algorithm**

- `GhOrderBoardService::customerStackUnits()` **556–588**: buckets by **`customer_id`** (not display name) in first-seen order.
- Same customer name + different IDs → separate stacks (covered by tests).
- Same customer + different zones → separate stacks because stacking runs **per zone group** in `order-board-groups.blade.php` **42–64**.

**Visual implementation (rejected)**

- `resources/views/gh/partials/order-card-stack.blade.php` — deck of full `order-card` layers.
- `resources/scss/_general-house.scss` **573–677** — collapsed state uses **`position: absolute`**, peek height, translateX fan, overflow clip; behind layers `inert` / `pointer-events: none`.
- Expand/collapse via `data-gh-stack-toggle` in `gh-order-board.js` **7–60**.

### 2.2 Confirmed design / sequencing defects

#### RC-A — Overlapping absolute stack UX

Owner rejects “playing card” overlap. Collapsed deck hides most card content; only front card is interactive until expand.

#### RC-B — Non-consecutive gather changes execution order

`customerStackUnits()` collects **all** cards for a `customer_id` into one stack at first occurrence:

```text
Input route:  A1, B1, A2
Stack units:  stack(A1,A2), single(B1)
Visual order: A1, A2, B1   ← B1 postponed; operational order changed
```

This is **currently asserted** by `OrderBoardCardStackTest::test_customer_stack_units_preserves_relative_order_and_singles` (expects A cards `{1,3,4}` before B). That conflicts with the owner rule:

> Never move non-consecutive tasks together in a way that changes execution order.

### 2.3 Proposed replacement architecture (for owner approval)

**Name (working):** Compact customer group (no overlap)

**Rules**

1. **No** absolute positioning, peeks, or stacked z-index decks.
2. Group **only consecutive** runs of the same `customer_id` within the already-sequenced list (run-length encoding). Intervening other customers break the group.
3. Never group by name alone; never merge across different `customer_id`.
4. Container shows **shared** customer name + address **once**.
5. Each order is a **compact row**: reference, status, schedule, actions (role-appropriate).
6. Expand/collapse toggles row visibility (CSS flow / `hidden` / Bootstrap collapse) — not overlay.
7. Mobile-first; logical CSS (`ms`/`me`, `start`/`end`); AR + EN strings via `__()`; RTL/LTR verified.
8. **Preserve canonical operational sequence** exactly — grouping is presentation only and must not reorder IDs.
9. Sequence / Sortable modes: groups remain **disabled** (or render flat) so GH-09 drag IDs stay 1:1 with tasks.

**Admin + driver**

| | Admin | Driver |
|---|---|---|
| Component | Same Blade/JS compact group | Same |
| Permissions | Existing admin actions / no driver mutate | Existing execute / quick-action only |
| Default | Collapsed when ≥2 consecutive | Same recommendation (owner choose) |
| Sequence mode | Off | N/A (no mutate UI) |

**Suggested files for a future implementation phase**

| Action | File |
|---|---|
| Replace / rewrite | `order-card-stack.blade.php` → e.g. `order-customer-group.blade.php` |
| Wire units | `order-board-groups.blade.php` |
| Consecutive-run helper | `GhOrderBoardService` (replace or add beside `customerStackUnits`) |
| SCSS | Replace `.gh-card-stack*` overlap rules in `_general-house.scss` |
| JS | Simplify expand/collapse (no layer inert/absolute sync) in `gh-order-board.js` |
| Lang | Reuse/extend `gh.board.stack_*` keys for group labels |
| Tests | Rewrite stack tests for consecutive-only + order preservation; optional driver enablement tests |

**Migration:** none.

---

## Affected files (inventory)

### Issue 1

| File | Role |
|---|---|
| `app/Services/GeneralHouse/Orders/GhOpsGlobalSequenceService.php` | SSOT apply/undo/project (OK) |
| `app/Services/GeneralHouse/Orders/GhDriverRouteSequenceService.php` | Pickup/Delivery projection (OK) |
| `app/Services/GeneralHouse/Orders/GhDriverListOrderService.php` | Legacy facade → global compat |
| `app/Services/GeneralHouse/Orders/GhDriverWorkspaceService.php` | Position join + schedule secondary sort |
| `app/Services/GeneralHouse/Orders/GhOrderBoardService.php` | **Daily path defect** + `groupByArea` |
| `app/Http/Controllers/GeneralHouse/DriverWorkspaceController.php` | Renders `boardForDriver` |
| `app/Http/Controllers/GeneralHouse/OrderController.php` | Sequence apply/undo |
| `resources/views/gh/driver/dashboard.blade.php` | Driver board include |
| `resources/views/gh/partials/order-board-sequence-global.blade.php` | Admin sequence markup |
| `resources/js/pages/gh-route-sequence.js` | Apply/undo client |

### Issue 2

| File | Role |
|---|---|
| `resources/views/gh/partials/order-card-stack.blade.php` | Overlapping stack markup |
| `resources/views/gh/partials/order-board-groups.blade.php` | Stack enablement loop |
| `resources/views/gh/partials/order-card.blade.php` | Full card inside layers |
| `resources/views/gh/orders/index.blade.php` | Admin Daily stack flag |
| `resources/views/gh/driver/dashboard.blade.php` | Driver stacks off |
| `resources/js/pages/gh-order-board.js` | Expand/collapse |
| `resources/scss/_general-house.scss` (~573+) | Absolute/overlap styles |
| `app/Services/GeneralHouse/Orders/GhOrderBoardService.php` (`customerStackUnits`) | Gather-by-customer algorithm |
| `tests/Feature/GeneralHouse/OrderBoardCardStackTest.php` | Encodes current (incl. non-consecutive) behavior |
| `lang/{en,ar}/gh.php` | Stack strings |

---

## Regression risks (if fixes proceed later)

| Risk | Mitigation |
|---|---|
| Driver Daily empty when tasks outside “business day” filter | Keep eligibility filter; only change **ordering** of the included set |
| Zone headers “jump” when order no longer follows `zone.sort_order` | Document that headers follow ops sequence, not master zone catalog order |
| Removing schedule secondary sort changes obscure workspace lists | Cover with projection tests; missing positions append deterministically via `flatTaskKeys` |
| Compact groups on driver hide CTAs if poorly collapsed | Default expanded on narrow screens or keep primary action on group header |
| Existing GH-10 tests expect non-consecutive gather | Rewrite tests to consecutive-run contract |
| Admin sequence JS / legacy driver-sort conflict | Already guarded (`data-gh-sequence-root`); keep guards |

---

## Acceptance test matrix (proposed)

### GH-09 V2 sequence

| ID | Scenario | Expect |
|---|---|---|
| S1 | Admin sequence 006 before 007; 007 earlier schedule | Persist positions 006&lt;007 |
| S2 | Driver Pickup after S1 | 006 then 007 |
| S3 | Driver Daily after S1 | 006 then 007 |
| S4 | Reload S2/S3 | Unchanged |
| S5 | Cross-zone global order vs low `zone.sort_order` | Flat order preserved |
| S6 | Filtered driver reorder | Same `gh_ops` SSOT; other drivers’ relative slots preserved |
| S7 | Mixed PICKUP+DELIVERY on Daily | Relative global order preserved |
| S8 | Care/driver POST apply | 403 |
| S9 | Stale revision | 409 + no silent reorder |

### GH-10 compact groups

| ID | Scenario | Expect |
|---|---|---|
| G1 | Consecutive same `customer_id` | One compact group; shared name/address once |
| G2 | A, B, A (non-consecutive) | **Three** units / two singles + middle; order A,B,A unchanged |
| G3 | Same name, different IDs | No merge |
| G4 | Expand/collapse | Rows show/hide; no absolute overlap |
| G5 | RTL AR / LTR EN | Layout/labels OK |
| G6 | ~375 / 768 / 1280 | Usable; actions not clipped |
| G7 | Sequence mode | No compact grouping (or flat only) |
| G8 | Driver (if enabled) | Same order rules; driver actions only |

---

## Migration requirement

| Change | Migration? |
|---|---|
| Driver Daily / workspace ordering fix | **No** |
| Compact customer group UI | **No** |
| New columns/tables | **Not required** for these defects |

---

## Out of scope / limitations of this audit

- No LIVE inspection or LIVE data mutation.
- No screenshots / browser captures.
- No fix implementation in this phase.
- Disposable reproduction test was executed then removed so the suite is not left red.
- Pickup tab is SSOT-correct on TEST for 006/007; owner report still reproduced via **Driver Daily** + schedule conflict — that is the confirmed display defect path.

---

## Recommendation for owner

1. **Approve Issue 1 fix:** wire Driver Daily (and harden workspace queries) to `projectMixedForDriver` / flat ops order; forbid zone/schedule re-sort on actionable driver routes.  
2. **Approve Issue 2 redesign:** replace overlapping stack with consecutive-run compact customer groups; optionally enable on driver with same component.  
3. After approval → implement on TEST only, with the acceptance matrix above, then owner UAT before any LIVE deploy.

**STOP** — awaiting owner approval. No implementation started.
