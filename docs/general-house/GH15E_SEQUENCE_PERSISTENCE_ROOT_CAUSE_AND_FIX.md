# GH-15E — Sequence Persistence Root Cause and Fix

**Environment:** TEST only — `https://generalsys.idigital-cs.com`  
**Application:** `/home/d14098/generalsys.idigital-cs.com`  
**Database:** `d14098_general` — existing business rows were not mutated during debugging  
**LIVE / commit / push / schema migration:** none  
**Status:** Implemented, automatically verified, and activated on TEST. Owner UAT is still required. Automated tests do **not** constitute owner acceptance.

---

## 1. Exact root cause

Daily Movement sequence uses GH-09 V2 mixed apply, but GH-15 Pending Arrangement moved unarranged Pickup tasks out of the zone lists into a tray **outside** `.gh-sequence-groups`.

Evidence:

- Pending tray markup: `resources/views/gh/partials/order-board-sequence-global.blade.php` lines 53–98
- Pending split keeps empty drop groups: `app/Services/GeneralHouse/Orders/GhOrderBoardService.php` `splitPendingSequenceTasks()` lines 1247–1285
- Payload builder reads arranged tasks only from `.gh-sequence-group [data-gh-sortable] > [data-sort-item]`: `resources/js/pages/gh-route-sequence-payload.js` lines 6–18
- Laravel `groups` `required` rejects an empty array: `app/Http/Requests/GeneralHouse/ApplyGhDriverRouteSequenceRequest.php` lines 23–32

On a pending-only board the live DOM therefore produced:

```json
{
  "expected_revision": 0,
  "groups": [],
  "arranged_pending_keys": [],
  "filter_driver_user_id": 28
}
```

That empty array is HTTP 422 (`حقل groups مطلوب.`), observed in the TEST SSL access log as `POST /service/gh/orders/sequence/apply` **422 / 90 bytes**.

The operational defect was larger than the 422:

1. Pending cards had a drag handle but **no Place control and no up/down**. A pending-only board could not arrange a single task except by dragging into a zone list.
2. Empty destination lists had **no usable drop height**. An empty `.gh-board-area-list` collapsed, so the first arrangement drop target was unreliable.
3. Pending tasks had no `sequence_group_key`, so even a successful visual drop still depended on the user hitting the matching zone container.
4. GH-15D then added `sequencePayloadBlockReason()` (`resources/js/pages/gh-route-sequence.js` lines 54–62). If the task was still in the tray, `persist()` **returned without dispatching HTTP**. That stopped some 422s and left the sequence unsaved.

A second TEST-only MySQL defect existed on undo: `restorePickupArrangements()` wrote ISO-8601 `sequenced_at` through the query builder (`2026-12-13T15:47:03+00:00`). MySQL `TIMESTAMP` rejected it (`SQLSTATE[22007]`). sqlite PHPUnit hid that failure. Owner UAT undo at 13:00:57 UTC returned HTTP 500.

---

## 2. Why GH-15D failed owner UAT

GH-15D treated “no HTTP 422” as success. Owner UAT required **persisted sequence**.

After GH-15D TEST activation:

- Live JS was `assets/app-Bm_i5--b.js` (confirmed in the access log at 13:00:50 UTC).
- Owner opened Manager sequence for `ops_driver_id=28` at 13:00:48 UTC.
- Undo posted and failed HTTP 500 at 13:00:57 UTC.
- **No** `POST /service/gh/orders/sequence/apply` was recorded after GH-15D activation.

That matches GH-15D behavior: drag/up-down on a pending-only or still-pending board called `persist()`, the empty-groups guard blocked the request, and nothing was written. Reordering appeared to do nothing because the backend never received a valid membership payload.

GH-15D payload-builder tests passed because they could construct a valid payload after a **manual** DOM move. They did not prove that the owner-facing interaction actually moved the task into a sequence group and dispatched apply.

---

## 3. Did GH-15D prevent HTTP requests without fixing arrangement?

**Yes.**

Before GH-15D, pending-only movement posted empty `groups` and received 422. After GH-15D, the same movement was blocked in JavaScript and often posted nothing. Neither path arranged the pending task or saved a new canonical order.

GH-15E keeps the empty-groups guard as a safety check. It also changes the arrangement interaction so a normal Place / up-down / drop actually moves the pending task into its zone list **before** persist.

---

## 4. Before / after interaction traces

### Before GH-15E (pending-only Daily board)

1. Drag start: Sortable on the pending tray.
2. Destination: empty zone list, often too short to receive a drop.
3. DOM: task usually remained in the tray, or drop failed.
4. Sortable `onEnd` → `persist()`.
5. Membership: task still `data-pending="1"` in `[data-gh-pending-tray]`, not in `.gh-sequence-groups`.
6. Payload: `groups: []`.
7. GH-15D guard: status “Place pending tasks…”; **no fetch**.
8. Database unchanged. Refresh restored the same pending tray.

Arranged-task up/down could still persist **if** the visible Daily list already contained arranged `[data-sort-item]` nodes. Newly accepted pending tasks never entered that list.

### After GH-15E

Supported arrangement actions:

- **Place in sequence** (`data-pending-place`)
- **Up / down** on a pending card
- Drag from the pending tray into a zone drop target

Trace for pending up/down (also used by Place):

1. Click `[data-gh-pending-tray] [data-sort-down]`.
2. `placePendingTask()` appends the card into `.gh-sequence-group[data-group-key=<card zone>] [data-gh-sortable]`.
3. Drop hint is removed. Task membership is now inside `.gh-sequence-groups`.
4. `commitSequenceMove()` → `persist()`.
5. Payload contains non-empty `groups` and `arranged_pending_keys`.
6. Guard allows the request. `fetch` POST `/service/gh/orders/sequence/apply`.
7. Form Request validates V2 `groups.*.tasks`. Authorization remains `GhOrderAccess::mayReorderDriverLists`. Driver apply is forced to the signed-in driver.
8. `GhOpsGlobalSequenceService::apply()` merges the filtered driver subsequence, keeps overdue / other-driver canonical slots, writes `gh_ops_task_positions`, then `completePendingArrangement()`.
9. HTTP 200 `{ ok: true, revision, undo_available }`.
10. Pending styling is cleared **only after** that OK (`clearPersistedPending()`). Failed saves keep `data-pending="1"`.
11. Reload projects the sequenced card inside the zone list, not the pending tray.

Pending tray Sortable now uses `put: false` so arranged tasks cannot be dropped back into the tray and disappear from the payload. Zone lists still use the shared group `gh-ops-global-tasks` with `pull/put` enabled.

---

## 5. Actual generated request payload

Isolated sqlite fixture, one pending Pickup, rendered Manager sequence HTML, pending **down** click, intercepted `fetch`:

```json
{
  "expected_revision": 0,
  "groups": [
    {
      "group_key": "z1",
      "tasks": [
        { "order_id": 1, "task_type": "PICKUP" }
      ]
    }
  ],
  "arranged_pending_keys": ["1:PICKUP"],
  "filter_driver_user_id": 2
}
```

Expected HTTP response from `OrderController::applySequence()`:

```json
{
  "ok": true,
  "revision": 1,
  "undo_available": true
}
```

Stale revision remains HTTP 409. Invalid membership / cross-driver remains HTTP 422. CSRF remains enabled.

---

## 6. Canonical database sequence — isolated testing

TEST MySQL business rows were not used for write verification. Isolated sqlite `:memory:` fixture:

| Point | `gh_ops_global_revisions.revision` | `gh_ops_task_positions` | Acceptance |
|-------|------------------------------------|-------------------------|------------|
| Before arrangement | 0 | empty | `PENDING` |
| After JS pending-down payload applied | 1 | `order_id=1`, `PICKUP`, `position=0` | `SEQUENCED` |
| Reload HTML | pending tray absent | card present in zone list | pending styling gone |

TEST MySQL read-only check after isolated work: database `d14098_general`, revision **11**, **10** position rows. Those existing TEST values were not rewritten by this task.

PHPUnit feature tests also posted the intercepted JS payloads through `POST /service/gh/orders/sequence/apply` and asserted reload order for Manager, Customer Care, and Driver.

---

## 7. Changed files

- `resources/js/pages/gh-route-sequence.js` — Place / pending up-down / drag-end all call the same persist path; pending styling clears only after OK; pending tray rejects drops of arranged tasks
- `resources/js/pages/gh-route-sequence-payload.js` — unchanged contract; still the DOM → V2 payload builder
- `resources/views/gh/partials/order-board-sequence-global.blade.php` — Place, pending up/down, `data-group-key`, usable empty drop targets
- `app/Services/GeneralHouse/Orders/GhOrderBoardService.php` — pending cards keep `sequence_group_key`; empty drop groups remain
- `app/Services/GeneralHouse/Orders/GhOrderAcceptanceService.php` — undo restore writes MySQL-safe `Y-m-d H:i:s` UTC
- `resources/scss/_general-house.scss` — empty drop target min-height and dashed border
- `lang/en/gh.php`, `lang/ar/gh.php` — Place / hint / drop strings
- `tests/js/gh15e-sequence-interaction.mjs` — rendered markup + event handlers + intercepted HTTP
- `tests/Feature/GeneralHouse/Gh15eSequencePersistenceInteractionTest.php` — event → request → persistence → reload
- `public/build/**` — Vite production build for TEST
- `docs/general-house/GH15E_SEQUENCE_PERSISTENCE_ROOT_CAUSE_AND_FIX.md`

GH-09 V2 remains the sequence source of truth. GH-10 grouping, GH-15/15A/15B/15C, pickup confirmation until explicit arrangement, revision checks, and filtered merge were preserved.

---

## 8. Automated test results

```text
node tests/js/gh15d-sequence-payload.test.mjs
php artisan test --filter='Gh15eSequencePersistenceInteractionTest|Gh15dSequenceSaveContractTest' --no-coverage
php artisan test tests/Feature/GeneralHouse tests/Unit/GeneralHouse --no-coverage
php -l app/Services/GeneralHouse/Orders/GhOrderAcceptanceService.php
php -l app/Services/GeneralHouse/Orders/GhOrderBoardService.php
php -l app/Http/Controllers/GeneralHouse/OrderController.php
php -l app/Services/GeneralHouse/Orders/GhOpsGlobalSequenceService.php
php -l lang/en/gh.php lang/ar/gh.php
vendor/bin/pint --dirty
php artisan route:list --path=service/gh/orders/sequence
php artisan view:clear
npm run build
```

Results:

- JS payload builder: **ok**
- GH-15D + GH-15E targeted: **18 passed**, 193 assertions (includes the V2 sortable markup check)
- GH-15E interaction file: **7 passed**, 78 assertions
- General House suite: **683 passed**, **7 skipped**, **0 failed**, **4602 assertions**
- Pint: passed
- PHP lint: clean
- Route list: apply + undo registered
- Vite production build: succeeded

Interaction coverage:

- One pending task, no arranged tasks
- Multiple pending tasks arranged incrementally (Customer Care)
- Mixed pending + arranged, Driver drag into group
- Arranged up/down and drag, Manager, reload
- Mixed Pickup and Delivery, date-filtered Daily Movement, overdue and other-driver canonical slots
- Failed save keeps pending styling
- Stale revision 409
- Cross-driver 422
- Rapid consecutive reorder
- Undo restore datetime format
- Manager / Customer Care / Driver

The JS runner initializes the real `initRouteSequence()` handlers against rendered board HTML, clicks Place / up-down, simulates drag by moving the DOM node and calling `commitSequenceMove()`, and intercepts `fetch`. PHPUnit then posts that generated body.

---

## 9. TEST asset activation verification

TEST document root is the application path. LIVE `/home/d14098/public_html` was not written.

| Check | Result |
|-------|--------|
| Previous JS | `assets/app-Bm_i5--b.js` |
| Currently served JS | `assets/app-DbOt1GO7.js` |
| Previous JS live URL | HTTP 404 |
| Current JS live URL | HTTP 200 `text/javascript` |
| Local / served JS bytes | 148037 / 148037 |
| SHA-256 | `f4c3ada537193ae169b5978f4ab45ca3685449dd30a9b68ab465334de66ee64b` |
| Live manifest | HTTP 200, identical to local, `resources/js/app.js` → `assets/app-DbOt1GO7.js` |
| Login HTML | references `app-DbOt1GO7.js` and RTL CSS `app-DmqmXzeT.css` only |
| Live RTL CSS | contains `gh-sequence-drop-target` |
| Blade cache | `php artisan view:clear` |

Served bundle contains `data-pending-place`, `gh-ops-global-tasks`, `arranged_pending_keys`, `pendingPlaceMessage`, and `gh-sequence-drop-hint`.

Unauthenticated sequence GET redirects to login (302). Authenticated owner sequence HTML was not fetched.

---

## 10. Remaining limitations

- Real pointer / touch Sortable dragging, empty-list hit targeting, and mobile drag cannot be faithfully reproduced without browser UAT. Automated tests click Place / up-down and simulate drag by moving the node, then call the same `onEnd` persist path.
- Screenshots and browser captures were forbidden, so AR/EN visual RTL/LTR and 375/768/1280 layout were not browser-verified in this task. AR+EN keys were added. Sequence markup still uses logical Bootstrap classes.
- This activation did not sign in as Manager / Customer Care / Driver.
- Failed save leaves the unsaved DOM in place and keeps Pending Arrangement styling. Refresh restores the last confirmed backend sequence.
- Owner UAT is mandatory. Automated green results do not accept GH-15E.

```text
DATABASE CHANGES: NO
SCHEMA MIGRATIONS CREATED: NOT APPLICABLE
DATA MIGRATION OR BACKFILL: NOT APPLICABLE
PRODUCTION DEPLOYMENT PROCEDURE: NOT APPLICABLE — TEST only
HARDCODED ID SAFETY: NOT APPLICABLE
DATABASE MIGRATION POLICY: PASS
```

---

## 11. Owner UAT steps

TEST only. Hard-refresh so the browser loads `app-DbOt1GO7.js`.

1. Sign in as Manager. Open Daily Movement for a driver with only Pending Arrangement tasks. Enter sequencing.
2. Confirm the pending tray shows **Place in sequence** and up/down, and the zone list shows a visible drop area.
3. Use **Place** on one pending task. Confirm Saved, then refresh. The task must remain in the zone sequence and Pending Arrangement styling must be gone.
4. Arrange a second pending task with **down**. Refresh. Both tasks must keep the saved order.
5. Drag a remaining pending task onto the zone list. Refresh and confirm persistence.
6. Repeat Place / up-down / drag as Customer Care and as the assigned Driver.
7. Reorder two already arranged tasks with up/down and with drag, including mixed Pickup and Delivery. Refresh and confirm the order remains for another authorized role.
8. Confirm an overdue Pickup stays off Daily Movement and keeps its canonical sequence position after a today-only reorder.
9. Confirm another driver’s tasks keep their canonical positions after a filtered save.
10. Force a stale tab: save in one session, then save from an older revision. Confirm the stale message and no false success.
11. Sign in as a driver and attempt to save another driver’s tasks. Confirm rejection.
12. After a successful arrangement, use Undo. Confirm it succeeds and the previous pending/sequence state returns.

Await explicit owner acceptance. Do not commit, push, or deploy LIVE.

STOP. Await owner UAT.
