# GH-10 — Non-Consecutive Customer Grouping (TEST)

**Date:** 2026-11-29  
**Environment:** TEST only  
**Status:** Implemented and verified — awaiting owner acceptance  
**Constraints:** No LIVE · no commit/push/deploy · no migrations · no screenshots

Owner clarification: consecutive-only grouping is **superseded**. Group by `customer_id` within each zone section / filter scope, even when tasks are non-adjacent in the canonical sequence.

---

## Behavior

### Grouping rules

1. Within each zone section (and active Daily filter/page slice), gather all cards with the same **`customer_id`**.
2. Never group by customer name.
3. Sort groups by earliest canonical `sequence`.
4. Sort tasks inside a group by canonical `sequence`.
5. Preserve each card’s original sequence number (no renumbering).
6. Do **not** write to `gh_ops_*`.
7. Different addresses remain visible on each order card.
8. **Single-order** customers → standalone `order-card` (no cream wrapper, count, toggle, or peeks).
9. **Multi-order** customers → reference playing-card group (collapsed by default; first card visible; peeks; Show/Hide orders).

### Example

Canonical sequence: `006 (A) → 007 (B) → 008 (A)`

Visual units:

- Customer A group: 006 (#1), 008 (#3) — collapsed front = 006  
- Customer B standalone: 007 (#2)

### Admin / Driver

Same `customerIdGroupUnits()` on Admin Daily and Driver Daily.  
Driver board already contains only that driver’s tasks.  
Admin Sequence mode remains flat Sortable (groups disabled).

---

## Implementation

| File | Change |
|---|---|
| `app/Services/GeneralHouse/Orders/GhOrderBoardService.php` | New `customerIdGroupUnits()`; deprecated helpers delegate to it |
| `resources/views/gh/partials/order-board-groups.blade.php` | Group vs standalone branch |
| `resources/views/gh/partials/order-card.blade.php` | In-group: hide customer name only; **keep address** |
| `resources/views/gh/partials/order-customer-group.blade.php` | Unchanged playing-card shell (multi only) |
| `tests/Feature/GeneralHouse/Gh10NonConsecutiveCustomerGroupingTest.php` | **New** |
| Related GH-10 tests | Updated for non-consecutive + standalone singles |
| `public/build/*` | Vite rebuild |

GH-09 sequence services/controllers untouched.

---

## TEST evidence (persistent driver 28 slice)

After grouping helper on Admin Daily cards (same zone):

Typical outcome for 006/007/008 when both 006 and 008 share `customer_id=2` and 007 is `customer_id=1`:

- Group customer 2: 006 then 008 with sequences preserved  
- Single customer 1: 007  

Canonical flat board order remains 006 → 007 → 008; only the **unit list** presents A’s tasks together for browsing.

---

## Regression results

```text
php artisan test --filter='Gh10NonConsecutive|Gh09Gh10|OrderBoardCardStack|Gh09V2|OrderSequence|OrderBoardV2|DriverQuick'
Tests: 58 passed (482 assertions)  — re-verified after report
(earlier full parity pass: 59 / 9073 including LangParity)
vendor/bin/pint --dirty → passed
npm run build → passed
curl -sI …/build/assets/app-BXvWc-Rv.js → HTTP/2 200
```

Covered: non-consecutive A/B/A → A group + B single; sequences 1,2,3 unchanged; no `gh_ops` writes; singles standalone; multi collapsed with front card; identical names separate IDs; driver permissions / quick-action; GH-09 suite green.

---

## Active assets (TEST)

| Item | Value |
|---|---|
| Manifest JS | `assets/app-BXvWc-Rv.js` |
| CSS | `app-BakkYn-w.css` / `app-D_QZk-8k.css` |
| HTTP | **200** |
| Daily page | references `/build/assets/app-BXvWc-Rv.js`; **1** `data-gh-customer-group` for A’s multi-order set |

Hard-refresh if an older hashed bundle is cached.

### Persistent TEST grouping snapshot (Admin Daily units)

```text
group cust=2 refs=["GH-ORD-000006","GH-ORD-000008"]  (multi-order playing-card group)
single        refs=["GH-ORD-000007"]                  (standalone card)
```

Matches owner example: Customer A group contains 006 and 008; Customer B is standalone. Canonical sequence fields on cards are preserved (not rewritten by grouping).

---

## Limitations

1. Grouping is per **zone section** and **current page/filter slice** — not a global cross-zone gather.  
2. Visual unit order (A group then B) intentionally differs from flat route order when A’s tasks surround B.  
3. Owner visual UAT of playing-card density remains required.  

---

## End-of-step

```text
Task ID: GH-10 non-consecutive customer grouping
Automated tests: PASS (58 focused / prior 59 with LangParity)
DATABASE CHANGES: NO
Next: owner acceptance on TEST — no LIVE
```

**STOP** — awaiting owner acceptance.
