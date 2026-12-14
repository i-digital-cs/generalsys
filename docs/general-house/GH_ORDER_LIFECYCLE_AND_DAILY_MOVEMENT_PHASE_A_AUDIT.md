# GH Order Lifecycle & Daily Movement — Phase A Audit (Addendum)

**Date:** 2026-12-13  
**Environment:** TEST only (`https://generalsys.idigital-cs.com`)  
**Phase:** A — strictly read-only  
**Constraints honoured:** no implementation · no migrations · no DB mutations · no LIVE · no screenshots · no commit/push  

This document consolidates **owner-approved operational decisions** with a code/schema audit of the current TEST system. Owner decisions **supersede** any conflicting recommendation in an earlier audit prompt.

**STOP after this audit.** Phase B requires explicit owner approval.

---

## 0. Executive verdict

The current TEST lifecycle and Daily Movement **do not match** the approved Phase B target.

| Approved requirement | Current TEST behaviour | Gap |
|----------------------|------------------------|-----|
| Future orders exclusively in **Later** | Future-date orders stay `LATER` | **Partial match** |
| Eligible Later → **Action** at **08:00 Asia/Dubai** on pickup date | `LATER → PICKUP` at **00:00 Asia/Dubai** (D-GH-022). Scheduler never uses 08:00 for pickup | **Conflict with approved policy** |
| Same-day create **after 08:00** enters Action immediately | Same-day create after Dubai midnight enters **`PICKUP` immediately** | **Conflict** |
| **No** automatic Action → Pickup | Automatic `LATER → PICKUP` (create-time + scheduler) | **Conflict** |
| Accept by Manager / Customer Care / assigned Driver; accept → **Pickup** | No accept action. Physical confirm is `PICKUP → WORKING` | **Missing** |
| Newly accepted Pickup at **top** of that driver’s Daily Movement, **Pending Arrangement** | Missing sequence keys are **appended** by task-key sort | **Conflict** |
| Staff accept: pending visible to staff Daily; **hidden from driver** until position saved | No pending state; drivers see all assigned `PICKUP` | **Missing** |
| Driver accept (Option B): pending at top of own Daily; staff also see it; driver may arrange immediately | Drivers **cannot** sequence (403) | **Conflict** |
| Sequencing save clears pending and syncs all roles | GH-09 V2 global revision exists, but no pending flag | **Partial foundation** |
| Working → Delivery **must not** get pending arrangement | Delivery eligibility is time-based; no pending concept | **Preserve** (do not add pending on promote) |
| Daily Movement = **Pickup + Delivery only** | Admin Daily includes **any** non-cancelled status whose operational timestamps fall on Dubai today (incl. Working / Completed / Later) | **Conflict** |
| Staff global driver selector beside Add Order; hide Daily when All Drivers | Pickup/delivery filters live in **More filters**. Daily browse shows **all drivers**. Sequence mode has its own driver filter | **Conflict** |
| Drivers see only own Daily | Driver Daily is assignment-scoped | **Match** |
| Manager + Customer Care + assigned Driver may sequence own tasks | Sequence mutation is **Manager-only**. Customer Care and drivers are **403**. Customer Care cannot even open the current **Action** tab | **Conflict** |
| One GH-09 V2 canonical mixed sequence | `gh_ops_task_positions` is SSOT; driver routes are projections | **Match** (must be preserved) |

**Schema:** existing reliable fields **cannot** persist pending arrangement, acceptance actor/role/time, driver visibility, or explicit sequencing completion without inference. **New persisted columns (or a dedicated task-state table) are required.** Proposed shape is in §7 — **not created**.

Several items remain **unresolved policy** (§9). They must not be silently implemented in Phase B.

---

## 1. Approved requirements (owner, this addendum)

### 1.1 Later and Action

1. Future orders appear **exclusively** in Later.
2. At **08:00 AM Asia/Dubai** on the scheduled pickup date, eligible Later orders **automatically** move to **Action**.
3. Orders created for the **current day after 08:00** enter **Action immediately**.
4. **Driver assignment is mandatory**.
5. **No** automatic Action → Pickup transition.
6. Manager, Customer Care, and the **assigned Driver** may explicitly **accept**.
7. Acceptance moves the order to **Pickup**.

### 1.2 Pending sequencing

- Newly accepted Pickup tasks appear at the **very top** of the selected driver’s Daily Movement, **before** previously sequenced tasks.
- Distinct background, border, and **Pending Arrangement** label.
- Pending tasks stay visually separate from the saved operational sequence.

**Staff acceptance (Manager / Customer Care):**

- Show the pending task immediately in **staff** Daily Movement.
- **Hide** it from the assigned driver’s Daily Movement until its position is **explicitly saved**.

**Driver acceptance — Owner-approved Option B:**

- Show immediately at the top of the driver’s **own** Daily Movement.
- Same pending visual treatment.
- Also show to Manager and Customer Care.
- Driver may arrange it **without** waiting for staff approval.

**Sequencing completion:**

- Authorized actor places the task in the operational sequence and **saves**.
- Clear pending-arrangement indicator.
- Display in the saved position.
- Synchronize across all authorized roles.

**Working → Delivery:** do **not** attach a new pending-arrangement indicator. Preserve normal delivery sequencing.

### 1.3 Driver permissions

Owner expands sequencing **and** acceptance to:

- Manager
- Customer Care
- Assigned Driver

Drivers may accept and reorder **only their own assigned tasks**.

All roles use the existing **GH-09 V2 canonical mixed Pickup/Delivery sequence**. No independent driver sequences.

Driver-scoped reordering must **preserve the relative positions of other drivers’ tasks**.

### 1.4 Daily Movement

Daily Movement contains **exclusively** eligible Pickup and Delivery tasks.

Never include Later, Action, Working, Completed, or Cancelled.

**Staff:** global driver selector beside Add Order. Hide Daily Movement when **All Drivers** is selected. Show Daily Movement only when a **specific driver** is selected.

**Drivers:** scope Daily Movement to the authenticated driver. Do not expose other drivers’ orders.

Preserve GH-10 customer grouping and compact cards. Pending tasks remain at the very top.

### 1.5 Persistence (must not infer)

Persist, not infer from timestamps or temporary frontend state:

- Pending arrangement state
- Acceptance actor and role
- Acceptance timestamp
- Driver visibility eligibility
- Explicit sequencing completion

---

## 2. Current architecture (as implemented)

### 2.1 Persisted lifecycle (no Action status)

`GhOrderStatus` values:

```text
LATER → PICKUP → WORKING → DELIVERY → COMPLETED
                 ↘ CANCELLED (side path)
```

There is **no** `ACTION` status in `gh_orders.status` ENUM.

`GhOrderStateService` is the sole status authority. Allowed graph:

| From | To |
|------|----|
| LATER | PICKUP, CANCELLED |
| PICKUP | WORKING, LATER, CANCELLED |
| WORKING | DELIVERY, PICKUP, CANCELLED |
| DELIVERY | COMPLETED, WORKING, CANCELLED |
| COMPLETED | DELIVERY |
| CANCELLED | LATER, PICKUP, WORKING |

Board tabs (`GhOrderBoardTab`) are **UI filters**, not statuses. Mandatory tab order today:

```text
Later → Action → Daily Movement → Pickup → In Progress → Delivery → Completed
```

### 2.2 Current “Action” tab is an attention filter — not a lifecycle stage

`applyAdminActionsFilter()` selects orders where:

- `PICKUP` and pickup window start or end is already past, **or**
- `PICKUP` with `pickup_driver_id` NULL, **or**
- `DELIVERY` with `delivery_driver_id` NULL, **or**
- any failed pickup/delivery attempt

and status in `{PICKUP, DELIVERY, WORKING}`.

Access:

- **Manager only** (`GhCatalogAccess::mayManage`).
- Customer Care: tab hidden + `?tab=actions` **403** (`CustomerCareRoleAccessTest`, `OrderBoardDailyMovementTest`).
- Drivers: Action tab omitted; driver Action URL **403**.

**Naming collision:** the owner’s approved **Action** (post-Later, pre-accept queue) is **not** the existing Action attention tab. Phase B must not silently reuse that tab.

### 2.3 Pickup eligibility today (D-GH-022)

`GhPickupEligibilityService`:

- Eligible from **00:00 Asia/Dubai** of the pickup calendar date.
- `initialStatus()` → `PICKUP` if eligible, else `LATER`.
- Create (`GhOrderService::create`), pickup reschedule, and `reevaluatePrePickupStatus()` all use this rule.
- Same-day orders created **after Dubai midnight** (including 00:01–07:59) enter **`PICKUP` immediately**, skipping Later.

`gh:promote-pickup-eligible` (`routes/console.php`, every 5 minutes):

- Promotes `LATER → PICKUP` when pickup local date ≤ today (Asia/Dubai).
- Also promotes `WORKING → DELIVERY` under existing delivery timing rules.
- Command description still mentions a historical 24h window; the service is calendar-day.

Manager may force early `LATER → PICKUP` with reason + assigned pickup driver (`GhOrderManualTransitionService`). Manual status is **Manager-only** (`mayManage`). Customer Care cannot.

Hold against auto-promote: `auto_promote_held*` on `gh_orders`. Manager demotion `PICKUP → LATER` sets the hold so the scheduler cannot immediately reverse it.

### 2.4 Driver assignment

- Create requires `pickup_driver_id` (`StoreGhOrderRequest`).
- Delivery driver may be omitted.
- Current Action attention tab still flags missing pickup/delivery drivers — evidence that historical or import rows can exist without a stage driver even though create validation requires pickup driver.
- Assignment history: `gh_order_assignments`. Reassignment does **not** write sequence tables; GH-09 eligibility reads `pickup_driver_id` / `delivery_driver_id` at query time.

### 2.5 What “confirm pickup” is today

`GhOrderStateService::confirmPickup`: `PICKUP → WORKING` (package pickup).  
This is **physical pickup confirmation**, not the owner’s pre-pickup **accept**.

Idempotent: already `WORKING` with `picked_up_at` returns the same row.

Assigned driver **or** Manager/Customer Care (`mayOperate`) may confirm.

Opening a driver pickup task that is still `LATER` but calendar-eligible calls `reevaluatePrePickupStatus()` and can **auto-promote to PICKUP** before confirm.

### 2.6 GH-09 V2 canonical sequence (preserve)

SSOT:

- `gh_ops_task_positions` — identity `(order_id, task_type)` where `task_type ∈ {PICKUP, DELIVERY}`
- `gh_ops_task_group_positions`
- `gh_ops_global_revisions` (singleton revision)
- `gh_ops_global_undos` (one undo snapshot)

Service: `GhOpsGlobalSequenceService`.

Driver route = subsequence of global flat order for that driver’s assigned tasks.

**Filtered apply:** `mergeDriverSubsequence()` replaces only that driver’s slots in the global list. Other drivers’ relative order is preserved. This is the correct foundation for driver-scoped reorder.

**Missing stored keys** are appended after stored positions, sorted by task-key string (`flatTaskKeys()`). New pickups therefore tend to appear **at the end**, not the top, until a manager saves a full rewrite.

**Eligibility for sequencing** (`eligibleTasks()`):

- All `PICKUP` orders
- Plus `LATER` whose pickup date is today or earlier (`pickup_starts_at <` start of tomorrow Dubai)
- All `DELIVERY` orders

Working / Completed / Cancelled / future Later are not sequence-eligible.

Sequence UI:

- Daily `mode=sequence`.
- Sequence driver filter exists **only inside sequence mode** (`sequence_driver_user_id`).
- Browse Daily has **no** global selector beside Add Order.
- Reorder button is shown to `mayOperate` (Manager **and** Customer Care), but mutation is Manager-only. Care can open a **read-only** sequence canvas (`can_mutate_sequence` false). Care POST apply/undo is 403.

Concurrency today:

- Apply/undo lock the revision row (`lockForUpdate`).
- Stale `expected_revision` → HTTP 409 `stale_revision`.
- Apply is a full rewrite of eligible positions + revision increment.
- Duplicate apply with the same snapshot is a new revision (not idempotent by payload).

### 2.7 Daily Movement today

**Admin browse** (`adminQueryForTab` + `applyDailyMovementFilter`):

An order appears if **any** of these UTC timestamps fall on the current Asia/Dubai calendar day:

- `pickup_starts_at`
- `scheduled_delivery_at`
- `picked_up_at`
- `delivered_at`

Filter: `status != CANCELLED`. **No** restriction to PICKUP/DELIVERY.

`OrderBoardDailyMovementTest` **asserts** that a `COMPLETED` order with `delivered_at` today **is on Daily**. Future Later is excluded. This is current approved GH-04 behaviour and **conflicts** with the new Daily-only-Pickup/Delivery rule.

Admin Daily is ordered by GH-09 global sequence (`orderCollectionByGlobalSequence`). Orders not in the sequence (Working/Completed/Later) sort after sequenced tasks by id.

**Driver Daily** uses `projectMixedForDriver()` then business-day filter. Because `eligibleTasks()` is Pickup/Delivery (+ overdue Later), driver Daily is **closer** to the new rule than admin Daily. Overdue `LATER` awaiting scheduler can still appear.

**Staff All Drivers:** Daily browse currently shows **every** driver’s matching orders. Pickup/delivery driver filters exist under **More filters**, not beside Add Order. Sequence mode already has an “All drivers” option; group drag is enabled only for All drivers.

**Pagination:** Admin and driver boards are 25/page. Daily sequence mode loads the complete eligible set (not the page slice). After pending-at-top, a 25-row page could hide pending tasks if they were not forced onto page 1 — Phase B must keep pending at the top of the **unpaginated** logical list and of page 1.

### 2.8 GH-10 grouping (preserve)

Daily Movement (admin **and** driver) groups by `customer_id` within zone/filter scope, including **non-consecutive** tasks. Sequence mode stays flat. Grouping is presentation-only; it does not write `gh_ops_*`.

Phase B pending-at-top must remain compatible: pending cards should stay visually first, **outside** (or ahead of) grouped completed-arrangement cards, without rewriting GH-10 grouping of already sequenced tasks.

### 2.9 Roles and permissions today

| Capability | Manager | Customer Care (Service module) | Assigned Driver |
|------------|---------|--------------------------------|-----------------|
| Orders board / create / assign | yes | yes | no |
| Current Action **attention** tab | yes | **no** (403) | **no** (403) |
| Sequence mutate / undo | yes | **no** (403) | **no** (403) |
| Sequence UI open | yes | read-only | no |
| Physical pickup/delivery confirm | yes | yes | own assignment |
| Manual status including early LATER→PICKUP | yes | **no** | no |
| Driver Daily / pickup lists | n/a | n/a | own assignments only |

`GhOrderAccess::mayReorderDriverLists()` = `mayManage()` only. Documented as GH-03/GH-05: “list sequencing remains Manager-only (not Customer Care).” Owner now **supersedes** that for sequencing.

---

## 3. Scheduler, clock, and missed runs

### 3.1 Current interaction with 08:00

08:00 Asia/Dubai is already used for **WORKING → DELIVERY** on a **future delivery date** (`GhDeliveryEligibilityService` / state service). Same-day delivery opens +2h after confirmed pickup.

Pickup promotion does **not** use 08:00.

Laravel `Schedule::command(...)->dailyAt('08:00')` for `reports:warn-missing` uses **`config('app.timezone')` = Africa/Cairo** unless a schedule timezone is set. GH business time is `config('general_house.timezone')` = `Asia/Dubai`. Phase B must **not** schedule Later→Action with `dailyAt('08:00')` on Cairo. Use Dubai-aware eligibility (same pattern as `GhPickupEligibilityService`) plus the existing every-five-minutes `schedule:run` cron.

### 3.2 Orders created before 08:00

Not specified in the approved list except:

- Future dates → Later only
- Current-day create **after** 08:00 → Action immediately

Implied reading (to confirm in §9): current-day create **before** 08:00 stays Later until 08:00, then auto-moves to Action.

Today those rows are already `PICKUP` from 00:00.

### 3.3 Missed scheduler executions

Current promote job is **catch-up safe**: each run selects remaining `LATER` rows whose pickup date is today or earlier. A missed 00:00 tick is repaired on the next 5-minute run (if cron/`schedule:run` is healthy).

If Phase B uses the same catch-up style (`now >= 08:00 Dubai on pickup date` rather than “exactly at 08:00”), a missed 08:00 run would similarly catch up. If it is a one-shot 08:00 cron only, a missed run would leave orders in Later until the next successful tick.

Hostinger: single cron `* * * * * php artisan schedule:run`. App downtime or `php artisan down` also pauses promotion (documented on the admin deletion checklist).

### 3.4 Overdue Later orders

If an order remains `LATER` after its pickup date (scheduler down, hold, or failed promote):

- Current scheduler still promotes it to `PICKUP` once eligible (date ≤ today), unless `auto_promote_held`.
- Driver pickup lists treat calendar-eligible `LATER` as actionable alongside `PICKUP`.

Approved policy does not say whether overdue Later should:

- jump to Action on the next run after 08:00 of the **original** pickup date, or
- remain Later until a human acts, or
- still auto-promote if the missed window was yesterday.

**Unresolved — §9.**

### 3.5 Interaction with existing automatic transitions

| Rule | Current | Approved |
|------|---------|----------|
| LATER → PICKUP at Dubai midnight | yes | superseded for pickup; Action at 08:00, then **human accept** → Pickup |
| Same-day create → PICKUP after midnight | yes | Action only after 08:00; before 08:00 see §9 |
| WORKING → DELIVERY 08:00 / +2h | yes | **keep**; no pending-arrangement flag |
| Manager early LATER→PICKUP | yes | **unresolved** whether this remains, maps to accept, or is removed |
| `auto_promote_held` after demotion to Later | yes | must decide whether hold also blocks 08:00 Later→Action |

Create/edit `reevaluatePrePickupStatus()` currently flips LATER↔PICKUP from the midnight rule. Phase B must retarget that helper or same-day edits will keep fighting the new Action stage.

---

## 4. Daily Movement vs approved contents

### 4.1 Status filter

Approved: only eligible **Pickup** and **Delivery** tasks.

Current admin Daily: any non-cancelled order touching today, including Working, Completed, Later (if pickup today but somehow still Later), and Delivery.

Current driver Daily: mixed eligible Pickup/Delivery for that driver, plus calendar-eligible Later still waiting on the scheduler.

### 4.2 Staff driver selector

Approved: global selector **beside Add Order**; Daily hidden for All Drivers.

Current:

- Add Order sits in the header with Reorder.
- Driver filters are secondary (`pickup_driver_id` / `delivery_driver_id`) and split by stage. An order can have different pickup vs delivery drivers; a single “driver” selector must define whether Daily shows that person’s **pickup tasks, delivery tasks, or both**.
- Daily browse with no filter = all drivers.

Sequence mode already filters by one driver or all. Browse Daily does not hide when all drivers are shown.

### 4.3 Driver scope

Driver dashboard uses `boardForDriver($authenticatedUser, …)`. Other drivers’ orders are not listed. **Matches** the approved driver rule. Impersonation / “view as driver” uses the same `boardForDriver` path (GH-09/10 UAT tests).

---

## 5. Acceptance, pending arrangement, and sequencing

### 5.1 No accept action exists

Nothing records “accepted”. Pickup appears as soon as status is `PICKUP` (automatic or create-time). Drivers can open pickup CTAs without an accept gate.

### 5.2 Pending-at-top vs current append

Approved: newly accepted tasks sit **before** the saved sequence.

Current: unstored eligible keys are **appended**. Even if status were flipped to PICKUP on accept, the task would not appear at the top until a manager reordered and saved.

### 5.3 Visibility split (staff vs driver)

Approved:

- Staff accept → staff Daily shows pending; driver Daily **hides** until save.
- Driver accept → driver Daily shows pending immediately; staff Daily also shows it.

Current: driver Daily/Pickup lists include every assigned actionable pickup. No hide-until-saved flag.

### 5.4 Driver Option B

Approved: assigned driver may accept **and** arrange without staff approval.

Current: driver sequence endpoints and GH-03 reorder routes require `mayReorderDriverLists` → Manager. `OrderSequencePermissionsTest` asserts drivers cannot change sequence.

Legacy `POST gh.driver.reorder-pickups` still exists but is also Manager-gated via the same request authorization.

### 5.5 Sequencing completion and sync

GH-09 already syncs Manager save → driver projection via the same `gh_ops_task_positions` rows. Phase B can reuse that sync **if** pending rows are stored in the same SSOT (or a sibling table read by every board).

Clearing the pending indicator must be tied to an **explicit save** that includes that task, not to a page refresh or a timestamp.

WORKING → DELIVERY currently makes the order sequence-eligible as `DELIVERY` and the missing key is **appended**. Approved policy: delivery promotion must **not** create a pending-arrangement indicator. Existing delivery sequencing (append or previous delivery position policy) should remain unless the owner says otherwise. **Do not** treat delivery promotion like a newly accepted pickup.

### 5.6 Driver-scoped reorder and other drivers

`mergeDriverSubsequence` already keeps other drivers’ slots. Phase B driver/Care reorder must keep using this merge (or an equivalent). Full All-drivers rewrite must stay Manager (or at least staff) and must not be offered to a driver.

### 5.7 Concurrency / simultaneous staff and driver

Today a second apply with a stale revision is rejected (409). That is the right primitive.

Gaps for Phase B:

- Accept and sequence save must lock the **order row** and the **global revision** in a defined order to avoid deadlock.
- Staff accept vs driver accept of the same Action order: second call must be idempotent (no second pending row, no double promote).
- Driver Option B arrange while staff is saving the same driver’s subsequence: revision conflict; loser reloads.
- Reassignment while a task is pending: visibility and sequence membership change under lock.
- Apply currently rewrites **all** eligible positions. Concurrent scheduler promotion of WORKING→DELIVERY can change the eligible set mid-edit → existing membership validation (`submitted set must equal eligible set`) already fails closed. Pending tasks must be included in that membership rule in a way that does not drop other drivers’ tasks.

### 5.8 Idempotency

`confirmPickup` is idempotent for already-WORKING.  
Sequence apply is **not** idempotent: it always bumps revision.

Accept should be idempotent: second accept of an already-Pickup order returns success without a new pending flag or a new sequence insert.

---

## 6. Edge cases investigated

### 6.1 Driver reassignment before acceptance

Order still Later or Action (once that stage exists). Assignment rows close/open as today. The new driver should see the order in **their** Later/Action scope. No sequence row should exist yet if sequence membership starts at accept.

### 6.2 Driver reassignment after acceptance, still pending

Today, changing `pickup_driver_id` immediately changes which driver projection includes the task. Without a pending-visibility flag, the new driver would see it immediately; the old driver would lose it.

Approved staff-accept rule says the **assigned** driver does not see the task until save. If staff assigned Driver A, accepted, then reassigned to Driver B **before** save:

- Which driver is “assigned”?
- Does B inherit hidden-until-save?
- Does A’s hidden pending disappear?

**Unresolved — §9.** Implementation must not guess.

### 6.3 Driver reassignment after sequence saved

Task moves to the new driver’s subsequence at its current global slot (projection by current assignee). Other drivers’ relative order unchanged. This matches GH-09 today.

### 6.4 Duplicate acceptance requests

Need row lock + status check. Current `promoteOneToPickup` already no-ops if status is not `LATER`. Accept should follow the same pattern from Action (or Later, if Action is not a status — see §9).

### 6.5 Can pending tasks be operated on before sequencing?

Today a `PICKUP` order can be confirmed (`PICKUP → WORKING`) regardless of sequence position. Nothing blocks “operate before arrange.”

Approved text requires pending visual separation and driver hide-until-save for **staff** accepts. It does **not** say whether:

- the driver may open/confirm pickup while still pending (especially after staff accept, when the driver cannot yet see Daily), or
- staff may confirm pickup from order show / Pickup tab before sequence save.

**Unresolved — §9.** Silent choice would change operations.

### 6.6 Customer Care Action tab vs approved Action stage

Owner: Customer Care may **accept** orders that sit in Action. Today Care cannot open the existing Action **attention** tab. Phase B must give Care a path to the new Action queue (new tab, renamed lifecycle tab, or order-show accept), without accidentally granting the old Manager-only attention tab unless the owner says so.

### 6.7 Soft-deleted orders

Scheduler already skips soft-deleted rows (`locked === null`). Sequence eligibility uses the default `GhOrder` query (soft-deleted excluded). Preserve that.

### 6.8 Excel import / other create paths

Any path that calls `initialStatus()` will keep creating `PICKUP` for same-day windows until Phase B retargets eligibility. Audit did not mutate; Phase B must inventory every create/reschedule/import entry point.

---

## 7. Persistence investigation

### 7.1 Existing fields — insufficient alone

| Need | Closest existing data | Why it is not enough |
|------|----------------------|----------------------|
| Pending arrangement | `gh_ops_task_positions.position` missing | Absence of a position currently means “append at end”, not “pending at top”. After first write, every eligible task has a position. Cannot distinguish pending vs sequenced. |
| Acceptance actor / role / time | `gh_order_events` (`actor_id`, `occurred_at`, `payload`) | Events are an audit log. Inferring current pending/visibility from the latest event is forbidden by the owner (“do not infer pending state merely from timestamps or temporary frontend state”). Role is not a first-class event column. |
| Driver visibility | assignment ids + Daily query | Driver currently sees all assigned pickups. No flag for “accepted by staff, hidden until sequenced.” |
| Sequencing completion | presence of `gh_ops_task_positions` | Completing sequence today is “a position exists.” After pending-at-top, a position may exist **while still pending** if Phase B inserts a provisional top slot. Completion must be an explicit saved state. |
| `picked_up_at` / `pickup_confirmed_by` | physical pickup | These mean **WORKING**, not accept-to-Pickup. Reusing them would corrupt pickup confirmation. |
| `updated_at` / `created_at` | row clocks | Forbidden as pending inference. |
| `auto_promote_held` | scheduler hold | Unrelated to arrangement. |

### 7.2 Schema change required? **Yes (proposed, not applied)**

Recommend a **forward** migration after owner approval. Two viable shapes:

**Option P1 — columns on each operational task (preferred for Daily queries)**  
`gh_ops_task_positions` is the wrong table if pending tasks must exist **before** they occupy a saved sequence slot (especially staff-accept hidden from driver). Prefer either:

- new table `gh_ops_task_acceptance` keyed by `(order_id, task_type)`, or  
- additive columns on `gh_orders` for the **pickup accept** only, plus equivalent delivery fields **only if** delivery later needs accept (it does not today).

Minimum persisted facts:

```text
gh_ops_task_acceptance
  order_id, task_type                  UNIQUE  -- PICKUP now; DELIVERY only if later required
  accepted_at                          TIMESTAMP NOT NULL  -- UTC
  accepted_by                          FK users
  accepted_role                        VARCHAR(32)         -- MANAGER | CUSTOMER_CARE | DRIVER
  arrangement_status                   VARCHAR(24)         -- PENDING | SEQUENCED
  driver_visible                       TINYINT(1)          -- staff accept: 0 until save; driver accept: 1
  sequenced_at                         TIMESTAMP NULL
  sequenced_by                         FK users NULL
```

Plus, if Action becomes a persisted status:

```text
gh_orders.status ENUM(..., 'ACTION', ...)   -- requires ENUM alter + state graph
```

**Option P2 — reuse events only:** rejected. Violates the “do not infer” rule.

`gh_order_events` should still **record** `ORDER_ACCEPTED` / `ARRANGEMENT_SEQUENCED` for audit, but boards must read the dedicated columns.

No migration in Phase A.

### 7.3 What can stay without new sequence tables

- Canonical order remains `gh_ops_*`.
- Revision + undo remain.
- Driver merge remains.

Pending tasks can sit **outside** saved positions until save, then be written into `gh_ops_task_positions` at the chosen index and marked `SEQUENCED`. That avoids treating a missing position as pending.

---

## 8. Gap list for Phase B (do not start until approved)

1. Retarget pickup eligibility from Dubai **midnight → PICKUP** to Dubai **08:00 → Action**, with same-day after-08:00 create → Action.
2. Stop automatic Action/Later → Pickup. Acceptance (Manager, Care, assigned Driver) is the only forward path to Pickup.
3. Resolve the **Action tab name collision** (attention filter vs lifecycle stage).
4. Persist acceptance + pending arrangement + driver visibility + sequenced completion.
5. On accept, surface pending Pickup at the **top** of the relevant Daily views with distinct UI; GH-10 grouping unchanged for sequenced tasks.
6. Staff accept: staff Daily yes, assigned driver Daily no, until save.
7. Driver Option B: driver Daily + staff Daily, driver may sequence own tasks immediately.
8. Expand sequence authorization to Care and assigned Driver; keep GH-09 V2 SSOT and driver-slot merge.
9. Daily contents: Pickup + Delivery only; staff All Drivers hides Daily; selector beside Add Order.
10. WORKING→DELIVERY: no pending-arrangement indicator.
11. Catch-up scheduler if 08:00 run is missed; Dubai timezone, not Cairo `dailyAt`.
12. Idempotent accept; revision-safe concurrent sequence saves.
13. Tests covering Care/Driver sequence 403 → allowed, GH-09/10 regression, Daily membership, pending hide/show, delivery promote without pending.

---

## 9. Unresolved policy decisions (do not silently choose)

These are **not** decided by this addendum. Phase B must wait for owner answers.

| ID | Question | Why it matters |
|----|----------|----------------|
| U1 | Is **Action** a new persisted `gh_orders.status`, or a board queue over `LATER` until accept? | ENUM/state-machine vs UI filter; reports; manual transitions |
| U2 | What happens to the **current Action attention tab** (overdue / missing driver / failed attempts)? Keep under another name? Merge? Manager-only still? | Care currently 403 on that tab; owner now wants Care to accept from Action |
| U3 | Current-day orders created **before 08:00**: Later until 08:00, or Action immediately? | Addendum only specifies after 08:00 |
| U4 | Overdue Later (pickup date in the past, still Later): auto Action on next run, stay Later, or other? | Missed scheduler / hold |
| U5 | Does `auto_promote_held` after `PICKUP → LATER` also block **08:00 Later→Action**? | Otherwise demotion is undone at 08:00 |
| U6 | Does Manager **early LATER→PICKUP** (with reason) remain, become accept, or disappear? | Current Manager-only manual path |
| U7 | Staff accept then **reassign** before sequence save: which driver is hidden/visible? | Visibility + sequence membership |
| U8 | After Driver Option B accept, if staff later **saves a different position**, who wins? Revision 409 or staff override? | Concurrent arrange |
| U9 | May a pending task be **confirmed / failed / maps-opened** before sequence save? Especially staff-accept while driver Daily is hidden? | Operations vs arrangement gate |
| U10 | Staff Daily driver selector: match **pickup** driver, **delivery** driver, or **either**? | One person can be pickup on one order and not delivery on another |
| U11 | When All Drivers is selected, Daily is hidden — what does the tab show? Empty state, prompt to pick a driver, or other tabs only? | UX |
| U12 | Should Customer Care see the **old** attention Action tab once they can accept? | Currently Manager-only |
| U13 | Pickup tab vs Daily: after accept, does the order appear on the **Pickup** tab immediately for the driver even if Daily hides it until save? | Driver default tab is Pickup, not Daily |
| U14 | Multiple pending accepts for the same driver: stack at top in accept-time order, or other? | Visual order among pending cards |
| U15 | Existing in-flight TEST/LIVE `PICKUP` rows created under midnight rule: backfill to Action, leave as Pickup, or treat as already accepted? | Cutover |
| U16 | Delivery driver still optional at create? Owner said “driver assignment is mandatory” — pickup only, or delivery too? | Create validation / Action attention |
| U17 | Undo after sequencing a pending task: restore pending + hide-from-driver, or leave sequenced? | GH-09 undo snapshot |
| U18 | Sequence page currently loads **outside-today** eligible tasks. After Daily is Pickup/Delivery-only, should sequence canvas still include overdue Pickup/Delivery from previous days? | Current GH-09 “Outside today” badge |

---

## 10. Proposed Phase B boundary (awaiting approval)

Phase B, if approved, should be TEST-only implementation of the accepted answers to §9, including:

- eligibility + scheduler changes
- accept endpoint + authorization
- persisted pending/accept/visibility/sequenced state (**migration only after approval**)
- Daily membership + staff driver selector
- pending UI + GH-10 coexistence
- Care + assigned-driver sequence rights on GH-09 V2
- regression: GH-09, GH-10, Care 403→allowed as specified, driver isolation

Out of scope until asked: LIVE, commit, push, deploy.

---

## 11. Evidence index (read-only)

| Area | Location |
|------|----------|
| Status enum | `app/Support/GeneralHouse/GhOrderStatus.php` |
| Midnight eligibility | `app/Services/GeneralHouse/Orders/GhPickupEligibilityService.php` |
| Auto LATER→PICKUP | `GhOrderStateService::promoteEligibleLaterOrders` / `promoteOneToPickup` |
| Create initial status | `GhOrderService::create` → `initialStatus()` |
| Scheduler | `app/Console/Commands/GhPromotePickupEligibleCommand.php`, `routes/console.php` |
| Action attention filter | `GhOrderBoardService::applyAdminActionsFilter` |
| Daily day filter | `GhOrderBoardService::applyDailyMovementFilter` |
| Admin Daily includes Completed | `tests/Feature/GeneralHouse/OrderBoardDailyMovementTest.php` |
| Sequence SSOT / append missing | `GhOpsGlobalSequenceService::eligibleTasks` / `flatTaskKeys` / `mergeDriverSubsequence` |
| Sequence auth | `GhOrderAccess::mayReorderDriverLists` = Manager only |
| Care Action + sequence 403 | `tests/Feature/GeneralHouse/CustomerCareRoleAccessTest.php` |
| Driver cannot sequence | `tests/Feature/GeneralHouse/OrderSequencePermissionsTest.php` |
| GH-10 grouping | `docs/general-house/GH10_NON_CONSECUTIVE_CUSTOMER_GROUPING.md` |
| Decision D-GH-022 | `docs/general-house/DECISION_LOG.md` |
| Schema `gh_orders` / `gh_ops_*` | `docs/DATABASE_SCHEMA.md` §§26–29 |
| App TZ vs GH TZ | `config/app.php` (`Africa/Cairo`), `config/general_house.php` (`Asia/Dubai`) |

---

## 12. Phase A close

```text
Phase: A (read-only audit addendum)
Implementation: NONE
Migrations: NONE
Database mutations: NONE
LIVE / commit / push: NONE
Document: docs/general-house/GH_ORDER_LIFECYCLE_AND_DAILY_MOVEMENT_PHASE_A_AUDIT.md
Next: STOP — await owner approval for Phase B and answers to §9 U1–U18
```
