# GH-15D — Sequence Save HTTP 422 Regression Fix

**Environment:** TEST only — `https://generalsys.idigital-cs.com`  
**Status:** Implemented and automatically verified. Owner UAT is required.  
**Database:** No schema change. No mutation of existing business records.  
**Commit / push / LIVE:** None.

---

## 1. Exact root cause

Sequence save posts JSON to `POST /service/gh/orders/sequence/apply`.

Daily Movement sequence always includes a driver filter:

- Staff boards set `data-filter-driver` from the selected operational driver.
- Driver boards set `data-filter-driver` to the signed-in driver.

`resources/js/pages/gh-route-sequence.js` `persist()` always sent `groups: collectGroups(root)` plus `filter_driver_user_id`.

`collectGroups()` reads only arranged tasks inside `.gh-sequence-group[data-group-key]` and then **drops empty groups**.

GH-15 Pending Arrangement moves unarranged Pickup tasks out of the zone lists into a tray **outside** `.gh-sequence-groups` (`resources/views/gh/partials/order-board-sequence-global.blade.php` lines 51–84). `splitPendingSequenceTasks()` keeps empty drop-target groups (`app/Services/GeneralHouse/Orders/GhOrderBoardService.php` lines 1247–1283). Those empty groups render with no `[data-sort-item]` children.

On a pending-only Daily board the live DOM therefore produces:

```json
{
  "expected_revision": 0,
  "groups": [],
  "arranged_pending_keys": [],
  "filter_driver_user_id": 2
}
```

Because `filter_driver_user_id` is present, `ApplyGhDriverRouteSequenceRequest` selects the GH-09 V2 rules (`app/Http/Requests/GeneralHouse/ApplyGhDriverRouteSequenceRequest.php` lines 23–38). Laravel `groups => required` rejects a missing field **and** an empty array. Arabic locale uses `lang/ar/validation.php` line 15: `حقل :attribute مطلوب.` The observed UAT body is therefore the FormRequest 422, not a service membership error (`gh.driver.reorder_invalid`).

`persist()` is automatic after drag-and-drop `onEnd` and after up/down. The first interaction on a pending-only board posted the empty `groups` array and failed.

Happy-path arranged boards already produce a valid non-empty `groups` payload. The selector itself was not the defect: rendered arranged HTML yields `group_key` + `PICKUP`/`DELIVERY` tasks.

---

## 2. Affected roles and interfaces

The same sequence partial, payload builder, and apply endpoint are used by:

- Manager Daily Movement sequencing
- Customer Care Daily Movement sequencing
- Assigned Driver Daily Movement sequencing

All three authorized roles hit the same 422 when the visible Daily list is pending-only or otherwise has no arranged group tasks.

GH-15B date filtering did not change the payload keys. It can increase pending-only / empty Daily boards by excluding overdue tasks, which made the empty-`groups` path easier to hit.

GH-15C navigation consolidation did not change sequence initialization. `initRouteSequence()` still binds `[data-gh-sequence-root][data-gh-global-mixed]`. Legacy `gh-driver-sort.js` still skips sequence roots.

Compiled TEST asset `public/build/assets/app-kegbkjdk.js` matched the local source `collectGroups` / `persist` path before this fix. Live TEST served that same hashed file. Stale or mismatched compiled assets were not the cause.

---

## 3. Previous invalid payload example

```json
{
  "expected_revision": 0,
  "groups": [],
  "arranged_pending_keys": [],
  "filter_driver_user_id": 2
}
```

HTTP 422:

```json
{
  "message": "حقل groups مطلوب.",
  "errors": {
    "groups": ["حقل groups مطلوب."]
  }
}
```

---

## 4. Correct payload example

After the pending Pickup is placed into its zone list, the JavaScript builder emits the existing backend contract:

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

`groups` remains required. Empty operational lists are not posted. Pending tasks stay in the tray until they are explicitly placed into a sequence group. Failed saves keep Pending Arrangement styling because the page is not reloaded and the DOM is not treated as saved.

---

## 5. Changed files

- `resources/js/pages/gh-route-sequence-payload.js` — testable DOM payload builder and empty-save guard
- `resources/js/pages/gh-route-sequence.js` — uses the builder; blocks empty `groups`; shows validation errors; does not reload after 422
- `resources/views/gh/partials/order-board-sequence-global.blade.php` — pending/empty save messages
- `lang/en/gh.php`, `lang/ar/gh.php` — AR+EN strings
- `tests/js/gh15d-sequence-payload.test.mjs`
- `tests/js/gh15d-sequence-payload-runner.mjs`
- `tests/Feature/GeneralHouse/Gh15dSequenceSaveContractTest.php`
- `package.json`, `package-lock.json` — local `jsdom` for non-browser DOM contract tests
- `public/build/**` — local Vite production build (`assets/app-Bm_i5--b.js`)
- `docs/general-house/GH15D_SEQUENCE_SAVE_422_REGRESSION_FIX.md`

Backend validation, authorization, revision checks, GH-09 V2 merge, GH-15B Daily membership, and GH-10 grouping were left intact.

---

## 6. Why previous tests missed the defect

The 666 passing General House tests constructed valid `groups` arrays in PHP and posted them with `postJson`. They never:

- rendered the sequence board
- ran `collectGroups()` against that HTML
- simulated pending-only Daily Movement
- asserted the live JavaScript apply body

`Gh09V2SequenceEndpointConfigTest` checked URLs and source strings, not payload generation. A hand-built valid payload cannot detect an empty `groups` array produced by the real UI.

GH-15D adds jsdom tests of the actual payload builder against rendered Manager / Customer Care / Driver HTML, including drag, up/down, and pending placement.

---

## 7. Regression test results

Commands:

```text
node tests/js/gh15d-sequence-payload.test.mjs
php artisan test --filter=Gh15dSequenceSaveContractTest
php artisan test --filter=GeneralHouse --no-coverage
php -l lang/en/gh.php lang/ar/gh.php tests/Feature/GeneralHouse/Gh15dSequenceSaveContractTest.php
vendor/bin/pint --dirty
php artisan route:list --path=service/gh/orders/sequence
npm run build
```

Results:

- JS payload builder: **ok**
- `Gh15dSequenceSaveContractTest`: **10 passed**, 93 assertions
- General House suite: **676 passed**, **7 skipped**, **0 failed**, **4524 assertions**
- Pint: passed
- PHP lint: clean
- Route list: exit 0
- Vite production build: succeeded

Covered:

- Manager / Customer Care / Driver reorder from rendered HTML
- Drag payload generation and up/down payload generation
- Mixed Pickup and Delivery
- Pending placement and save
- One-task and empty lists
- Same-customer tasks
- Date-filtered Daily Movement
- Overdue and other-driver canonical positions
- Missing / invalid `groups` 422
- Valid `groups` persist
- Stale revision 409
- Cross-driver reorder 422
- Refresh retains saved order
- Other authorized role sees the same saved order

UI/UX browser pass was not run: this task forbids screenshots and browser captures. AR+EN keys were added in the same change. Sequence markup still uses logical Bootstrap classes.

---

## 8. Compiled asset verification

Local production build wrote `public/build/manifest.json` entry `resources/js/app.js` → `assets/app-Bm_i5--b.js`.

The compiled bundle contains the new save-guard dataset keys `pendingPlaceMessage` and `emptySaveMessage`, plus `filter_driver_user_id` and `arranged_pending_keys`.

TEST currently still serves the previous hashed file until an authorized TEST deploy. No deploy was performed.

---

## 9. Database impact

```text
DATABASE CHANGES: NO
SCHEMA MIGRATIONS CREATED: NOT APPLICABLE
DATA MIGRATION OR BACKFILL: NOT APPLICABLE
PRODUCTION DEPLOYMENT PROCEDURE: NOT APPLICABLE — TEST only, no deploy
HARDCODED ID SAFETY: NOT APPLICABLE
DATABASE MIGRATION POLICY: PASS
```

No existing TEST sequence, acceptance, or order rows were edited for debugging.

---

## 10. Remaining risks

- TEST UAT still needs the new `public/build` files. Until those files are uploaded by an authorized TEST deploy, the live page continues to post empty `groups`.
- Pending tasks must be dragged into a zone list before save. The UI now explains that instead of returning HTTP 422.
- Automatic save still runs after drag / up / down. A blocked empty save leaves the unsaved DOM in place.
- `jsdom` is a local test dependency only. Hostinger does not need Node.

---

## 11. Owner UAT steps

Do these on TEST only, after the new compiled assets are present on TEST.

1. Sign in as Manager. Open Daily Movement for a driver who has only Pending Arrangement tasks. Enter sequencing. Drag within the pending tray. Confirm the Arabic/English message asks to place pending tasks, and that no success label appears.
2. Drag the pending task into its zone list. Confirm the save succeeds.
3. Refresh. Confirm the task stays in the saved position and Pending Arrangement styling is gone only for that arranged task.
4. Repeat the same save as Customer Care and as the assigned Driver.
5. Reorder two arranged tasks with drag and with up/down, including mixed Pickup and Delivery. Refresh and confirm the order remains.
6. Confirm an overdue Pickup stays off Daily Movement and keeps its canonical sequence position after a today-only reorder.
7. Confirm another driver’s tasks keep their canonical positions after a filtered save.
8. Force a stale tab: save in one session, then save from an older revision. Confirm the stale message and no false success.
9. Sign in as a driver and attempt to save another driver’s tasks. Confirm rejection.
10. Open sequencing for a driver with no Daily tasks. Confirm no invalid save is submitted.

Await explicit owner acceptance. Do not commit, push, or deploy.
