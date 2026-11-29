# GH-12 / GH-13 — Phase A Read-Only Audit

**Date:** 2026-11-25  
**Environment:** TEST only — `https://generalsys.idigital-cs.com` · DB `d14098_general`  
**Mode:** Investigation only — **no code changes, migrations, mutations, LIVE, screenshots, commit, or push.**

---

## Executive summary

| ID | Finding | Classification |
|----|---------|----------------|
| **GH-12** | Initial dropdown empty because **both client and server refuse empty search terms** | Confirmed defect (by design of GH-06) |
| **GH-13** | Companies are **not excluded by API type filter**. Regression is **discoverability** after replacing the full customer `<select>` with typeahead that requires typing; TEST has **1 ACTIVE B2B** (empty phone) vs **8 ACTIVE B2C** | UX regression + data skew; backend B2B create still works with active contract |

---

## GH-12 — Exact root cause (missing initial dropdown)

### Expected (owner)

Focus/click opens dropdown with first **25** eligible customers; further typing searches the **full** ACTIVE set (name / phone / full address); no full DB dump to browser.

### Actual

1. **Client** (`resources/js/pages/gh-customer-selector.js` `runSearch`):
   - If `term === ''` → aborts any in-flight request, clears results, collapses list, **returns without calling the API**.
   - `focus` handler only expands when `results.children.length > 0` (never on first focus).
   - Search is triggered only from `input` (debounced 300ms), not from focus/click with empty term.

2. **Server** (`GhCustomerService::searchSelector`):
   - If `$term === ''` → **`return []`** before querying.
   - Automated test explicitly expects empty `q` → empty `data` (`CustomerSearchSelectorTest`).

### Why this was introduced

GH-06 intentionally shipped “type to search” against the prior unbounded HTML `<select>`. Empty-query short-circuit was treated as “no search yet,” not “browse first page.”

### Not the cause

- Authorization (`SearchGhCustomersRequest` → `GhCatalogAccess::mayOperate`) — OK for Manager/Care.
- Limit param — already capped 1–50, default 25.
- Missing Vite chunk — selector asset is built (`gh-customer-selector-*.js`).

### Proposed fix (Phase B — not applied)

| Layer | Change |
|-------|--------|
| JS | On `focus` / click / ArrowDown with empty term, call API with `q=` (or omit `q`) and `limit=25`; keep debounce for non-empty typing; preserve keyboard + mobile |
| Service | Empty/`null` `q` → ACTIVE customers ordered by `name_ar`, `limit` (default 25), **no type filter**; non-empty `q` → existing `applyTextSearch` over full ACTIVE set, same limit |
| Request | Keep `q` nullable; document empty = browse page |
| Tests | Empty `q` returns ≤25 ACTIVE incl. B2B+B2C; typed query still finds beyond the first 25; query budget; Care/Manager auth |
| Files | `gh-customer-selector.js`, `GhCustomerService.php`, `CustomerSearchSelectorTest.php`, optional lang hint for “type to filter” |

**No migration required for GH-12.**

---

## GH-13 — Exact root cause (B2B “missing” on order create)

### Previous workflow (committed HEAD form)

`resources/views/gh/orders/form.blade.php` at `HEAD` (`07bf683`):

- HTML `<select id="customer_id_load">` over **`$customers`** (all loaded customers).
- Each option showed `localizedName()` + `__(gh.customer_type.$c->type)` — **B2C and B2B visible without typing**.
- Separate “Load customer” submit; offerings list still on form (pre–GH-08).

### Current workflow (working tree GH-06/07/08)

- Typeahead → `GET gh.customers.search?q=…&limit=25`.
- Select → redirect `gh.orders.create?customer_id=` → GH-07 address cards.
- **New customer** block still offers **B2C only** (unchanged vs HEAD — intentional: `order_new_b2b_needs_contract`).

### Is B2B excluded by the API?

**No.** `searchSelector` filters only `status = ACTIVE`. No `where type = B2C`.

Evidence:

- `CustomerSearchSelectorTest` asserts search `"Mahra Trading"` returns `type = B2B`.
- `OrdersTest::test_b2b_order_can_be_created_without_lines_when_contract_active` — B2B + active contract + empty lines **PASS**.
- `GhOrderService::create` still attaches `contract_id` for B2B; rejects only when **no active contract** (`b2b_no_active_contract`).

### Is B2B rejected after selection?

Only if:

- Customer **INACTIVE** (create page nulls customer; store throws `customer_inactive`), or  
- B2B with **no active dated contract** (`b2b_no_active_contract`).

Not a silent UI hide of companies in the JSON payload.

### TEST data evidence (read-only, 2026-11-25)

| Metric | Value |
|--------|-------|
| ACTIVE B2C | **8** |
| ACTIVE B2B | **1** (`id=3`, name_ar=`ذا كير`, name_en=`The care`, **phone empty**) |
| ACTIVE contracts | **1** (linked to that B2B) |
| Addresses on that B2B | **2** |

So the only company is discoverable mainly by typing “ذا كير” / “The care” / “Care” — **not** by phone. Without an initial browse list (GH-12), operators who type personal-name patterns see **only individuals**.

### Root-cause statement

**GH-13 is not a backend type-filter regression.** It is the **combination** of:

1. GH-06 replacing the all-customers `<select>` with empty-query-blocked typeahead (**same root as GH-12**), and  
2. Sparse TEST company population (one B2B, no phone), which makes the UX gap look like “only individuals appear.”

Creating a **new** company from the order form was already blocked before GH-06; companies must be created under Customers + Contracts first.

### Proposed fix (Phase B — not applied)

1. Ship GH-12 empty-query browse (fixes discoverability of the existing company).  
2. Optionally show clearer Individual / Company badges (AR already: أفراد / شركات; EN still “B2C”/“B2B” — consider Individual/Company labels).  
3. Optional: when empty browse ranks, prefer recent customers or put B2B first — **owner decision** (not required for correctness).  
4. Do **not** invent fake contracts; keep `b2b_no_active_contract` for order create.  
5. Regression tests: empty search includes ACTIVE B2B; select B2B → addresses load; store without lines with active contract; store without contract → 422.

### Exact affected files (for Phase B)

- `resources/js/pages/gh-customer-selector.js`
- `app/Services/GeneralHouse/Customers/GhCustomerService.php`
- `tests/Feature/GeneralHouse/CustomerSearchSelectorTest.php`
- Possibly `tests/Feature/GeneralHouse/OrderAddressSelectionTest.php` / `OrdersTest.php`
- Optional EN lang: `lang/en/gh.php` `customer_type` labels
- Rebuild: `public/build` via `npm run build`

**No migration required for GH-13** unless owner later wants phone backfill for customer #3 (data ops, not schema).

---

## Regression test plan (Phase B)

| # | Case | Expect |
|---|------|--------|
| T1 | `GET search` with empty `q`, limit 25 | ≤25 ACTIVE; includes B2C and B2B when present; ordered stably |
| T2 | Empty `q` with >25 ACTIVE fixtures | Exactly 25; typing unique name of customer #26 finds them |
| T3 | Search B2B by name_en / name_ar | Row with `type=B2B` |
| T4 | Inactive excluded | Still excluded |
| T5 | Select B2B → `create?customer_id=` | Address cards; type badge شركات/Company |
| T6 | Store B2B + active contract, no lines | 302; `contract_id` set |
| T7 | Store B2B without contract | 422 `customer_id` |
| T8 | Care with GH module | Search 200; without module 403 |
| T9 | New customer type select | Still B2C-only on order form |
| T10 | Query count empty browse | Near-constant (no N+1) |

---

## Owner decisions required (GH-12 / GH-13)

1. Approve empty-query browse of 25 ACTIVE customers (both types)?  
2. EN labels: keep B2C/B2B or rename to Individual/Company?  
3. Empty-browse sort: `name_ar` only, or recent-order bias?  
4. Should the sole TEST company `#3` get a phone (data fix, separate from code)?  
5. Authorize Phase B implementation on TEST after this audit?

---

## STOP

Phase A complete for GH-12/GH-13. Awaiting owner approval before any implementation.
