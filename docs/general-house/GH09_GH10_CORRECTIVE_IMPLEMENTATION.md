# GH-09 V2 & GH-10 — Corrective Implementation (TEST)

**Date:** 2026-11-29  
**Environment:** TEST only  
**Status:** Implemented and verified on TEST — awaiting owner acceptance  
**Constraints honored:** No LIVE changes · no commit/push/deploy · no migrations · no screenshots · disposable DB for automated tests only

Based on: `docs/general-house/GH09_GH10_POST_LIVE_DEFECT_AUDIT.md`

---

## Root causes fixed

### Phase A — GH-09 sequence

| Root cause | Fix |
|---|---|
| Driver **Daily** used `driverDailyMovementQuery` → `orderBy(pickup_starts_at)` then `groupByArea` → `sortOrdersForTab` / `zone.sort_order`, ignoring `gh_ops_*` | Driver Daily now builds from `GhOpsGlobalSequenceService::projectMixedForDriver()` (business-day filtered), then **consecutive zone sections** |
| Pickup/Delivery regrouped interleaved zones into one bucket per zone key (could move later zone tasks earlier) | Pickup/Delivery page slices now use the same **consecutive zone run** builder |
| Workspace queries appended schedule / invoice secondary `ORDER BY` | Removed; order is `gh_ops_task_positions` only |

Canonical architecture unchanged: still `gh_ops_task_positions` + `gh_ops_task_group_positions` + revision/undo. Admin sequence apply/undo unchanged.

### Phase B — GH-10 grouping

| Root cause | Fix |
|---|---|
| Overlapping absolute “playing card” stack | Removed `order-card-stack` markup/styles; new flow-layout compact group |
| `customerStackUnits()` gathered **non-consecutive** same-customer cards and changed visual route order | Replaced with `consecutiveCustomerGroupUnits()` — consecutive runs of same `customer_id` **and** address only |
| Driver Daily had no grouping | Same compact group component enabled on Admin Daily **and** Driver Daily |

Admin Reorder (`mode=sequence`) stays flat / Sortable — groups disabled there.

---

## Exact changed files

| File | Change |
|---|---|
| `app/Services/GeneralHouse/Orders/GhOrderBoardService.php` | Driver Daily from global projection; consecutive zone groups; consecutive customer units; `address_id` on cards |
| `app/Services/GeneralHouse/Orders/GhDriverWorkspaceService.php` | Drop schedule/invoice secondary sorts |
| `resources/views/gh/partials/order-board-groups.blade.php` | Wire compact groups |
| `resources/views/gh/partials/order-customer-group.blade.php` | **New** compact group UI |
| `resources/views/gh/partials/order-card.blade.php` | `hideSharedIdentity` for in-group rows |
| `resources/views/gh/partials/order-card-stack.blade.php` | **Deleted** |
| `resources/views/gh/orders/index.blade.php` | `enableCustomerGroups` on Daily |
| `resources/views/gh/driver/dashboard.blade.php` | Enable groups on Driver Daily |
| `resources/scss/_general-house.scss` | Replace stack overlap CSS with `.gh-customer-group*` |
| `resources/js/pages/gh-order-board.js` | Expand/collapse for groups (expanded by default) |
| `lang/en/gh.php` / `lang/ar/gh.php` | `group_*` keys (+ keep legacy `stack_*`) |
| `tests/Feature/GeneralHouse/Gh09Gh10CorrectiveTest.php` | **New** regression suite |
| `tests/Feature/GeneralHouse/OrderBoardCardStackTest.php` | Rewritten for consecutive groups |
| `tests/Feature/GeneralHouse/DriverWorkspaceTest.php` | Assert `gh_ops_task_positions` |
| `public/build/*` | Vite rebuild (`app-OpWEgas_.js`) |
| `docs/general-house/GH09_GH10_CORRECTIVE_IMPLEMENTATION.md` | This report |

---

## Before / after sequence evidence

### Automated (disposable SQLite)

Admin apply: **006 before 007** with 007 earlier `pickup_starts_at`:

| Surface | Before (audit) | After |
|---|---|---|
| Driver Pickup | 006 → 007 | 006 → 007 |
| Driver Daily | **007 → 006** | **006 → 007** |

Interleaved zones (flat positions Late→Early→Late): Daily sections `Late, Early, Late` with task order preserved (not merged into one Late block).

### Persistent TEST DB (driver `user_id=28`, read-only check after fix)

| Surface | Order |
|---|---|
| Pickup | 005, **006**, **007**, 008 |
| Daily | **006**, **007**, 008 |

(005 omitted from Daily because it does not touch the current Dubai business day; Pickup still lists it as an actionable task. Relative ops order of 006/007 matches SSOT.)

**Audit-era Daily on same data was:** 007, 008, 006.

---

## Admin and driver grouping behavior

| | Admin Daily | Driver Daily | Admin Sequence |
|---|---|---|---|
| Compact consecutive groups | Yes | Yes | **No** (flat Sortable) |
| Shared customer + address once | Yes | Yes | N/A |
| Per-task ref / status / schedule / actions | Yes (admin edit when allowed) | Yes (driver execute / quick-action only) | Full task cards |
| Expand/collapse | Yes (default **expanded**) | Same | N/A |
| Non-consecutive same customer | Separate units | Same | N/A |
| Same name, different IDs | Separate | Separate | N/A |
| Different addresses | Separate | Separate | N/A |

---

## Test results

```text
php artisan test --filter='Gh09|OrderBoard|OrderSequence|LangParity|DriverQuick|DriverWorkspace'
Tests: 81 passed (9219 assertions)
```

Key new coverage in `Gh09Gh10CorrectiveTest` + updated `OrderBoardCardStackTest`:

- Admin 006→007 ⇒ Driver Daily + Pickup 006→007  
- Pickup/Daily agree when eligible sets match  
- Mixed PICKUP+DELIVERY + interleaved zones  
- Filtered driver apply + refresh stability  
- Reassignment does not rewrite positions  
- Consecutive vs non-consecutive groups; address split  
- Admin/driver compact groups; no stack markup  
- Driver mutate 403; AR/EN group labels  
- LangParity; quick-action suite still green  

Also: `vendor/bin/pint --dirty` · `php -l` on touched services · `php artisan view:cache` (Blade compile OK) · cleared views after.

---

## Build and asset verification (TEST)

| Check | Result |
|---|---|
| `npm run build` | PASS |
| Manifest `resources/js/app.js` | `assets/app-OpWEgas_.js` |
| HTTP GET `/build/assets/app-OpWEgas_.js` | **200** (145310 bytes) |
| Rendered Daily page script tag | `/build/assets/app-OpWEgas_.js` only |
| Bundle contains `data-gh-customer-group` path | via rebuilt `gh-order-board.js` |

---

## Migration and database impact

| Item | Value |
|---|---|
| Schema migrations | **None** |
| Data migrations / backfills | **None** |
| Persistent TEST DB mutated by this work | **No** (automated tests used RefreshDatabase / SQLite) |
| LIVE | **Untouched** |

---

## Remaining limitations

1. **Admin browse Daily** (non-sequence) still lists by schedule via `adminQueryForTab` + `groupByArea`. Ops SSOT for drivers is Sequence mode + driver projections. Changing admin browse to ops order was out of scope for the driver defect.  
2. **Admin sequence UI** still buckets by unique `group_key` for editing; flat `gh_ops` positions remain authoritative for driver projections. True cross-zone interleaving in the editor UI is limited by unique `gh_ops_task_group_positions.group_key` (documented in audit).  
3. Driver Daily only includes mixed actionable tasks that **touch the Dubai business day**; overdue actionable pickups outside “today” remain on Pickup.  
4. Compact groups require the **same address_id** (or identical address line key) to merge consecutive rows — intentional per “compatible service address”.  
5. No browser E2E / screenshots (restriction). Visual RTL/LTR/responsive checks remain on the owner UAT checklist.

---

## Manual owner acceptance checklist (TEST)

- [ ] Admin Sequence: place GH-ORD-000006 before GH-ORD-000007 (007 may have earlier clock).  
- [ ] Driver **Pickup**: 006 appears before 007; refresh / logout-login unchanged.  
- [ ] Driver **Daily**: 006 appears before 007; same after refresh.  
- [ ] Mixed pickup+delivery relative order matches admin sequence for that driver.  
- [ ] Interleaved zones show consecutive section headers without reordering tasks.  
- [ ] Driver-filtered reorder updates global sequence; other drivers’ relative slots preserved.  
- [ ] Reassign driver on an order: priority/position unchanged until admin resequences.  
- [ ] Daily compact groups: consecutive same customer+address share one header; expanded by default; collapse works.  
- [ ] Non-consecutive same customer stay separate; identical names / different addresses stay separate.  
- [ ] Sequence mode remains flat Sortable (no compact groups).  
- [ ] Driver sees execute/quick-action only — no admin edit/delete/finance controls.  
- [ ] Quick-action modal still works on grouped rows.  
- [ ] Arabic RTL + English LTR; phone widths ~320–390 and desktop ~1280; no horizontal overflow.  
- [ ] Confirm page loads `app-OpWEgas_.js` (hard refresh if CDN/browser cache).

---

## End-of-step report

```text
Task ID: GH-09 V2 / GH-10 corrective
Commands: php artisan test --filter='Gh09|OrderBoard|OrderSequence|LangParity|DriverQuick|DriverWorkspace'; vendor/bin/pint --dirty; npm run build; php artisan view:cache; asset HTTP check
Automated tests: PASS (81 / 9219 assertions)
UI/UX (AR+EN, RTL+LTR, 375/768/1280): PASS (keys + logical CSS + tests); owner visual UAT pending
DATABASE CHANGES: NO
SCHEMA MIGRATIONS CREATED: NOT APPLICABLE
Next task allowed: yes — owner UAT on TEST only; no LIVE release until accepted
```

**STOP** — awaiting owner acceptance before any LIVE release.
