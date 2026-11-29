# GH-09 V2 — UAT Undefined Route Fix

**Status:** FIXED (TEST only) — ready for owner UAT re-check  
**Date:** 2026-11-25  
**Constraint:** No LIVE access · no schema changes · no commit/push · no operational data mutations for verification

---

## Exact root cause

On Daily Movement **Reorder** (`tab=daily&mode=sequence`), the Blade markup correctly exposed:

- `data-gh-sequence-root`
- `data-gh-global-mixed="1"`
- `data-apply-url` → `…/service/gh/orders/sequence/apply`
- `data-undo-url` → `…/service/gh/orders/sequence/undo`
- nested `[data-gh-sortable]` task lists

`resources/js/app.js` initialized **legacy** `initDriverSort()` **before** `initRouteSequence()`. Legacy `gh-driver-sort.js` selected **every** `[data-gh-sortable]`, including V2 sequence lists, set `sortableReady=1`, and on drag end called:

```js
fetch(root.dataset.reorderUrl, …)
```

V2 sequence roots never set `data-reorder-url`, so `dataset.reorderUrl` was `undefined`. The browser coerced that to the string `"undefined"` and resolved it relative to the current path (`/service/gh/orders`), producing:

```text
POST /service/gh/undefined
→ JSON {"message":"The route service/gh/undefined could not be found."}
```

Meanwhile `initRouteSequence()` saw `sortableReady=1` and skipped binding V2 Sortable + apply/undo.

No Laravel fallback for `/undefined` was added. The defect was frontend ownership / URL configuration.

---

## Exact failing UI action

1. Manager opens **Daily Movement**.
2. Enters **Reorder** (`mode=sequence`).
3. Drags a task (individual reorder), or otherwise triggers a Sortable `onEnd` / up-down commit under a V2 `[data-gh-sortable]` list owned by the legacy binder.
4. Browser posts to `/service/gh/undefined`.

Any V2 action that relied on the legacy binder (task drag, up/down) failed the same way. Group drag / undo were intended for `gh-route-sequence.js` but could not initialize while lists were already claimed.

---

## Incorrect URL → corrected URL

| | URL |
|---|---|
| **Incorrect** | `POST /service/gh/undefined` |
| **Correct (apply)** | `POST /service/gh/orders/sequence/apply` (`gh.orders.sequence.apply`) |
| **Correct (undo)** | `POST /service/gh/orders/sequence/undo` (`gh.orders.sequence.undo`) |

CSRF: `X-CSRF-TOKEN` from `<meta name="csrf-token">` on both apply and undo.  
Payload (apply): `{ expected_revision, groups[{ group_key, tasks[{ order_id, task_type }] }], filter_driver_user_id? }`.  
Payload (undo): `{ expected_revision }`.  
Conflict: HTTP `409` → reload (stale revision).

---

## Fix applied

1. **`resources/js/pages/gh-driver-sort.js`**
   - Skip any `[data-gh-sortable]` inside `[data-gh-sequence-root]`.
   - Require a non-empty `data-reorder-url` that is not the string `"undefined"` before binding or `fetch`.
2. **`resources/js/pages/gh-route-sequence.js`**
   - `endpointUrl()` rejects empty / `"undefined"` / `"null"`.
   - Apply and undo both validate URLs before `fetch`.
   - Global root refuses to bind Sortable if apply/undo URLs are missing.
3. **`resources/js/app.js`**
   - Call `initRouteSequence()` **before** `initDriverSort()` so V2 owns sequence lists first (defense in depth; skip remains the hard guard).

---

## Changed files

| File | Change |
|---|---|
| `resources/js/pages/gh-driver-sort.js` | Sequence-root exclusion + reorder URL guards |
| `resources/js/pages/gh-route-sequence.js` | `endpointUrl` + apply/undo validation |
| `resources/js/app.js` | Init order: sequence → driver-sort |
| `tests/Feature/GeneralHouse/Gh09V2SequenceEndpointConfigTest.php` | **New** Blade/JS/node endpoint regression |
| `tests/Feature/GeneralHouse/OrderBoardV2Test.php` | Align sortable test with Daily V2 apply API |
| `tests/Feature/GeneralHouse/OrderSequencePermissionsTest.php` | Align with V2 routes / `gh_ops` projection |
| `public/build/assets/app-CkW4U7_2.js` | Rebuilt entry chunk |
| `public/build/manifest.json` | Points `resources/js/app.js` → `assets/app-CkW4U7_2.js` |
| `docs/general-house/GH09_V2_UAT_UNDEFINED_ROUTE_FIX.md` | This report |

---

## Verified endpoint mappings (all sequencing actions)

| UI action | Client source | HTTP | Route name | Path | CSRF | Payload / notes |
|---|---|---|---|---|---|---|
| Enter Daily Reorder mode | GET Blade | GET | `gh.orders.index` | `/service/gh/orders?tab=daily&mode=sequence` | N/A | Renders `order-board-sequence-global` with apply/undo URLs |
| Individual task reorder | `gh-route-sequence.js` → `persist` | POST | `gh.orders.sequence.apply` | `/service/gh/orders/sequence/apply` | Yes | Full `groups` + `expected_revision` |
| Operational group reorder | same (`group` Sortable `onEnd`) | POST | `gh.orders.sequence.apply` | same | Yes | Group order reflected in `groups[]` order |
| Cross-group movement | same (shared Sortable group `gh-ops-global-tasks`) | POST | `gh.orders.sequence.apply` | same | Yes | Task moves between `group_key`s |
| Filtered driver reorder | same + `data-filter-driver` | POST | `gh.orders.sequence.apply` | same | Yes | Adds `filter_driver_user_id`; group drag disabled in UI |
| Undo | `gh-route-sequence.js` → `undo` | POST | `gh.orders.sequence.undo` | `/service/gh/orders/sequence/undo` | Yes | `{ expected_revision }` |
| Revision conflict | apply/undo response | 409 | — | — | — | Status message + reload |
| Driver sequence projection | server board/workspace | — | (read paths) | driver dashboard / board | — | `GhOpsGlobalSequenceService::project*` — no mutate endpoints for drivers |
| Legacy board sort (non-sequence) | `gh-driver-sort.js` | POST | board reorder URL from `data-reorder-url` | only when attribute present | Yes | **Does not** bind under `[data-gh-sequence-root]` |

Pickup-tab `mode=sequence` continues to **redirect** to Daily sequence (V2 product rule).

---

## Regression test results

Command:

```bash
php artisan test --filter='Gh09V2|Gh09RouteSequence|OrderBoardCardStack|OrderSequencePermissions|OrderBoardV2Test|LangParity'
```

**Result: 40 passed** (8917 assertions), including:

- `Gh09V2SequenceEndpointConfigTest`
  - Rendered Daily sequence Blade contains registered apply/undo URLs (no empty / `/undefined`).
  - Legacy driver-sort source skips `[data-gh-sequence-root]`.
  - Node exercises `endpointUrl()` reject of `undefined` / `"undefined"`.
- Full GH-09 / GH-09 V2 / board / permissions / lang parity suite green.

Also: `vendor/bin/pint --dirty` PASS · `php artisan route:list --name=gh.orders.sequence` shows apply + undo.

---

## Compiled asset verification

| Check | Result |
|---|---|
| `npm run build` | PASS (Vite 6.4.3) |
| Manifest entry `resources/js/app.js` | `assets/app-CkW4U7_2.js` (mtime 2026-11-25 15:04) |
| Bundle contains `[data-gh-sequence-root]` skip | OK (4 occurrences) |
| Bundle contains `"undefined"` string guard | OK |
| Bundle contains `gh-ops-global-tasks` | OK |
| Previous chunk `app-Cg4I1iPu.js` | Removed by Vite rebuild |

**TEST deploy note:** upload `public/build` (new hashed `app-CkW4U7_2.js` + `manifest.json`) with the JS/test sources. Hard-refresh or clear CDN/browser cache so the owner does not keep serving the old bundle that still called `fetch(undefined)`.

---

## Remaining limitations

1. **Owner must re-UAT on TEST** after the new `public/build` is deployed; this report does not claim LIVE or production verification.
2. Legacy `order-board-sequence.blade.php` (non-`data-gh-global-mixed`) still exists; V2 Daily uses `order-board-sequence-global` only. Legacy multi-lane UI is a no-op binder if ever rendered.
3. Legacy `gh.driver.reorder-pickups` remains for any non-sequence board sort paths that still set `data-reorder-url`; it is **not** used by Daily V2 Reorder.
4. No browser E2E / Playwright run was executed (restriction: no screenshots / browser captures). Coverage is Blade route assertion + JS source/node guard + PHPUnit feature suite + Vite build inspection.
5. No commit or push was created (per owner restriction).

---

## End-of-step report

```text
Task ID: GH-09 V2 UAT undefined route
Commands: php artisan test --filter='Gh09V2|Gh09RouteSequence|OrderBoardCardStack|OrderSequencePermissions|OrderBoardV2Test|LangParity'; npm run build; vendor/bin/pint --dirty; php artisan route:list --name=gh.orders.sequence
Automated tests: PASS (40)
UI/UX (AR+EN, RTL+LTR, 375/768/1280): N/A (JS/config fix; no new Blade strings)
DATABASE CHANGES: NO
Next task allowed: yes — owner UAT re-check on TEST only
```

**STOP** — awaiting owner UAT on TEST.
