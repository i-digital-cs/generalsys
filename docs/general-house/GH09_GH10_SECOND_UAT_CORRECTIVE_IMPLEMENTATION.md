# GH-09 & GH-10 — Second UAT Corrective Implementation (TEST)

**Date:** 2026-11-29  
**Environment:** TEST only  
**Status:** Implemented and verified on TEST — **owner visual/functional acceptance still required**  
**Constraints:** No LIVE · no commit/push/deploy · no migrations · no screenshots · no operational-record mutation for verification

Reference UI: owner-attached playing-card design (Arabic RTL).

---

## Confirmed root cause — remaining driver sequence defect

### What TEST records showed

Orders (driver `user_id=28`, `driver@genral.net`):

| reference | id | status | customer_id | address_id | pickup_starts_at (UTC) |
|---|---|---|---|---|---|
| GH-ORD-000006 | 6 | PICKUP | 2 | 4 | 2026-11-28 23:31 |
| GH-ORD-000007 | 7 | PICKUP | 1 | 1 | 2026-11-28 20:43 |
| GH-ORD-000008 | 8 | PICKUP | 2 | 4 | 2026-11-28 20:50 |

Persisted `gh_ops_task_positions` (revision **7**): **006 @3, 007 @4**.  
**008 had no stored position** (appended by `flatTaskKeys()` after stored keys) — still after 007 in projection.

### Where the sequence diverged

| Stage | Order of 006/007/008 | SSOT? |
|---|---|---|
| 1. Admin reorder UI / apply | Persists 006 before 007 | Yes |
| 2–3. `gh_ops_*` + projection | 006 → 007 → 008 | Yes |
| 4. **Admin normal Daily Movement** | **Was 007 → 008 → 006** | **No — schedule sort** |
| 5. Admin driver-filtered sequence | 005, 006, 007, 008 | Yes |
| 6. Driver Daily (after first corrective) | 006 → 007 → 008 | Yes |
| 7. Driver Pickup | 005, 006, 007, 008 | Yes |
| 8–9. Impersonation / direct driver | Same `boardForDriver($driver)` | Same path |
| 10. Customer/zone grouping | Consecutive only; did not invert 006/007 | Presentation only |

**Exact divergence stage:** Admin **browse** Daily Movement (`boardForAdmin` → `adminQueryForTab` schedule `orderBy` + `groupByArea` / `sortOrdersForTab`), **not** the driver projection itself after the first corrective.

Owner UAT compared the configured sequence (or Sequence mode) against **Admin Daily** and/or expected Admin Daily ≡ Driver Daily. Admin Daily still overrode SSOT with `pickup_starts_at`, so 007 (earlier clock) appeared before 006 even while Driver Daily was already correct.

### Fix applied

Admin Daily browse now:

1. Loads the filtered Daily set.
2. Orders it with `orderCollectionByGlobalSequence()` (min rank from `flatTaskKeys()`).
3. Paginates after sort.
4. Builds **consecutive zone sections** (no `zone.sort_order` regroup).

Driver Daily / Pickup / Delivery paths remain SSOT projections (unchanged architecture).

---

## Actual TEST sequence — before vs after

### Before this second corrective (persistent TEST)

| Surface | Order |
|---|---|
| Admin Daily browse | **007, 008, 006** |
| Driver Daily | 006, 007, 008 |
| Driver Pickup | 005, 006, 007, 008 |
| Admin sequence (filter driver 28) | 005, 006, 007, 008 |

### After this corrective (same persistent records, read-only)

| Surface | Order |
|---|---|
| Admin Daily browse | **006, 007, 008** |
| Driver Daily | **006, 007, 008** |
| Driver Pickup | 005, 006, 007, 008 |
| Admin sequence (filter driver 28) | 005, 006, 007, 008 |

005 remains Pickup-only when it does not touch the current Dubai business day — relative ops order of 006/007/008 now matches across Admin Daily and Driver Daily.

---

## Root cause — oversized empty customer group

Previous collapsed CSS:

```scss
.gh-customer-group:not([data-expanded="true"]) .gh-customer-group__rows {
    display: none;
}
```

That hid **all** order rows when collapsed, leaving only the cream header → empty beige box. Combined with padded group chrome, the container looked oversized and empty.

Reference design requires the **first order card to remain fully visible** when collapsed, with **decorative peeks** (not real clipped cards) behind it.

---

## Reference design implementation

### Collapsed (`data-expanded="false"`, default)

- Cream group shell (`#fdf8f3`).
- Header: customer name + short count pill + **Show orders** + chevron-down.
- **Front card in normal document flow** (`data-gh-group-front`) — fully readable, actionable.
- Up to **two** empty decorative `.gh-customer-group__peek` layers (absolute, `aria-hidden`, no text/controls).
- Rest cards in `.gh-customer-group__rest` with `display: none` until expanded.
- Single-order groups: same shell, **no peeks**.

### Expanded (`data-expanded="true"`)

- Toggle → **Hide orders** + chevron-up.
- Peeks hidden; front margin reset to 0.
- Rest shown as vertical flex gap; no overlap; no reserved collapsed height.

### Consistency

| Surface | Groups |
|---|---|
| Admin Daily | Playing-card groups |
| Driver Daily | Same component |
| Admin Sequence | Flat Sortable (no groups) |
| Pickup/Delivery | Flat (no groups) |

Authorization unchanged: drivers keep execute/quick-action; admin edit only for admin role.

Grouping remains **consecutive** same `customer_id` + address only — never reorders the route. Non-consecutive same customer stay separate (no silent merge).

---

## Exact changed files

| File | Change |
|---|---|
| `app/Services/GeneralHouse/Orders/GhOrderBoardService.php` | Admin Daily SSOT order; consecutive zones; group units always wrap shell |
| `resources/views/gh/partials/order-customer-group.blade.php` | Reference playing-card markup |
| `resources/views/gh/partials/order-board-groups.blade.php` | Always use group partial when enabled |
| `resources/scss/_general-house.scss` | Replace empty-collapse CSS with peeks + front/rest |
| `resources/js/pages/gh-order-board.js` | Collapsed default; Show/Hide labels |
| `lang/en/gh.php` / `lang/ar/gh.php` | Show/Hide orders + `group_count_short` |
| `tests/Feature/GeneralHouse/Gh09Gh10SecondUatCorrectiveTest.php` | **New** |
| `tests/Feature/GeneralHouse/OrderBoardCardStackTest.php` | Updated expectations |
| `tests/Feature/GeneralHouse/Gh09Gh10CorrectiveTest.php` | Updated labels/structure |
| `public/build/*` | Vite rebuild |
| `docs/general-house/GH09_GH10_SECOND_UAT_CORRECTIVE_IMPLEMENTATION.md` | This report |

---

## Responsive / layout measurements (no screenshots)

Computed from CSS source / built stylesheet (decorative peeks + flow front card):

| Viewport intent | Expected collapsed height behavior |
|---|---|
| 320–390 | Group height ≈ header + peek offset (`peek_count × 0.34rem`) + **full front card** (auto). No `min-height` on group/body. |
| 768 / 1280 | Same formula; header stays single row (`flex-wrap: nowrap`). |

| State | Blank vertical space |
|---|---|
| Collapsed | **None** beyond peek offset (~0.34–0.68rem) above the visible front card |
| Expanded | Rest `margin-block-start: .45rem` + `.45rem` gaps only; peeks `display: none`; front `margin-block-start: 0` |

Built CSS checks:

- `.gh-customer-group__rest{display:none}` present for collapsed rest.
- **No** legacy `.gh-customer-group__rows { display:none }` (empty-box rule removed).
- Peek / front / rest classes present in `app-WJm-3tpg.css` / `app-LpYPZFM9.css`.

Rendered Admin Daily HTML on TEST: `data-gh-customer-group` + `data-gh-group-front` + `data-expanded="false"`; no `gh-customer-group__rows`.

---

## Test results

```text
php artisan test --filter='Gh09Gh10|OrderBoardCardStack|LangParity|Gh09V2|OrderSequence|OrderBoardV2|DriverQuick'
Tests: 55 passed (9042 assertions)
vendor/bin/pint --dirty → passed
npm run build → passed
php artisan view:clear → ok
```

Coverage includes: owner 006/007/008 Admin≡Driver; shared board projection; playing-card front retained when collapsed; non-consecutive separation; driver without admin edit; prior GH-09/GH-10 suites; LangParity; quick-action suite.

**Automated green ≠ final acceptance** — owner must confirm visually on TEST.

---

## Active asset version (TEST)

| Item | Value |
|---|---|
| Manifest JS | `assets/app-BXvWc-Rv.js` |
| HTTP | **200** |
| Daily page script | `/build/assets/app-BXvWc-Rv.js` |
| CSS entry chunks | `app-WJm-3tpg.css` / `app-LpYPZFM9.css` |

Hard-refresh if a prior hashed bundle is cached.

---

## Migration / database impact

| Item | Value |
|---|---|
| Migrations | **None** |
| Persistent TEST data writes | **None** for verification |
| Note | 008 still lacks a stored `gh_ops` row until next full admin apply that includes it; projection append order already places it after 007 |

---

## Remaining limitations

1. Owner visual UAT of playing-card peeks / cream density is still mandatory.  
2. Admin Sequence editor still buckets by unique `group_key` (SSOT flat positions remain authoritative for Daily/Driver).  
3. Tasks outside the Dubai business day appear on Pickup but not Daily (by design).  
4. Non-consecutive same-customer merge was **not** implemented (would change route order) — consecutive-only, as required.  
5. No browser screenshot verification (restriction).

---

## Owner acceptance checklist (TEST)

- [ ] Admin Sequence: confirm 006 before 007 (and 008 placement).  
- [ ] Admin **Daily** (normal): 006 → 007 → 008 (not schedule order).  
- [ ] Driver Daily (direct login): same relative order.  
- [ ] View as driver / impersonation: same relative order.  
- [ ] Driver Pickup: relative ops order preserved.  
- [ ] Collapsed group: first card visible; peeks only; **not** empty cream box.  
- [ ] Expanded: all cards listed; Hide orders; no overlap.  
- [ ] Show/Hide labels AR + EN; RTL/LTR OK.  
- [ ] Phone ~320–390 and desktop ~1280; no horizontal overflow.  
- [ ] Page serves `app-BXvWc-Rv.js`.  
- [ ] Sequence mode remains flat Sortable.

---

## End-of-step report

```text
Task ID: GH-09/GH-10 second UAT corrective
Commands: php artisan test --filter='Gh09Gh10|OrderBoardCardStack|LangParity|Gh09V2|OrderSequence|OrderBoardV2|DriverQuick'; pint; npm run build; asset HTTP; TEST tinker sequence check
Automated tests: PASS (55 / 9042)
UI/UX: Implemented to reference; owner visual UAT pending
DATABASE CHANGES: NO
Next: owner acceptance on TEST only — no LIVE release
```

**STOP** — awaiting owner visual and functional acceptance before LIVE.
