# GH-09 — Global Daily Movement Sequencing Architecture (READ-ONLY)

**Date:** 2026-11-25  
**Environment:** TEST analysis only  
**Mode:** **READ-ONLY AUDIT** — no implementation, migrations, data mutations, LIVE, screenshots, commit, or push.  
**Supersedes:** Deep-link-only Daily→Pickup proposal (rejected by owner).  
**Incorporates:** Global Daily ordering + optional All Drivers / single-driver filter with merge rules.

---

## 0. Owner acceptance anchor

Global board (All Drivers), example orders owned by three drivers:

| Driver | Assigned orders |
|--------|-----------------|
| Kareem | 7, 8, 9 |
| Ahmed | 1, 3, 4, 6 |
| Khaled | 2, 5 |

Manager global order:

`6, 4, 5, 2, 9, 3, 1, 7, 8`

Derived driver sequences (relative inheritance):

| Driver | Sequence |
|--------|----------|
| Kareem | `9, 7, 8` |
| Ahmed | `6, 4, 3, 1` |
| Khaled | `5, 2` |

Filtered merge example (Ahmed only, others frozen in their global slots):

| Step | Sequence |
|------|----------|
| Global before | `6, 4, 5, 2, 9, 3, 1, 7, 8` |
| Ahmed before | `6, 4, 3, 1` |
| Ahmed after | `1, 6, 4, 3` |
| Global after | `1, 6, 5, 2, 9, 4, 3, 7, 8` |

---

## 1. Exact differences from existing GH-09

| Aspect | Current GH-09 (TEST) | Owner requirement |
|--------|----------------------|-------------------|
| SSOT key | `(driver_user_id, list_type)` | **Global** `(list_type)` across drivers; driver order is a **projection** |
| UI home | Pickup / Delivery tabs + `mode=sequence`; **not** Daily | **Daily Movement** Reorder mode; keep existing Pickup/Delivery entry points |
| Driver selection | Required lanes (one section per driver) | **Optional** filter; default **All Drivers**; never mandatory |
| Mutation payload | Full actionable set for **one** driver | Full actionable set for **phase** (All Drivers) **or** one driver’s subsequence with **slot-preserving merge** |
| Revision | Per driver + list_type | **Shared** revision per phase (global); concurrent global + filtered edits share one lock |
| Daily date scope | Irrelevant to sequence membership | Browse/filter may be date-scoped; **persist complete actionable membership**, never Daily page slice |
| Competing sources | Driver tables only | Must define **one** canonical store + materialization strategy (below) |

Existing implementation (authoritative today):

- Tables: `gh_driver_list_positions`, `gh_driver_list_group_positions`, `gh_driver_list_revisions`, `gh_driver_list_undos`
- Service: `GhDriverRouteSequenceService::apply` / `undo` / `effectiveRoute`
- Membership rule: submitted `order_ids` must equal **exact** actionable set for that driver+list (`reorder_invalid` otherwise)
- Driver workspace: `GhDriverWorkspaceService::orderedByPosition` left-joins `gh_driver_list_positions`
- Daily board: Dubai-day timestamp filter; pagination 25; `sortable=false`; GH-10 stacks; `mode=sequence` **stripped**

---

## 2. Proposed global sequencing architecture

### 2.1 Product model (UI)

On **Daily Movement** (`tab=daily`):

1. Obvious **Reorder Orders / ترتيب الطلبات** (Manager; Care may open read-only).
2. Enter reorder mode **without leaving Daily tab** (`mode=sequence` allowed for `daily`).
3. Compact **phase selector**: **Pickup | Delivery** (default Pickup). Phases stay **independent** (owner constraint).
4. Optional **driver filter**: **All Drivers** (default) | one driver. Same drag handles in both modes.
5. Flat sortable cards (GH-10 stacks **off** in reorder mode).
6. Order handles + operational group handles; Undo; auto-save feedback.
7. Exit → Daily browse + stacks restored; preserve query filters where applicable.

**Do not** require navigating to Pickup/Delivery tabs. Those tabs retain their existing sequencing CTAs as alternate editors of the **same** SSOT.

### 2.2 Why phase selector (not one mixed PICKUP+DELIVERY global list)

- Owner: “Pickup and Delivery ordering remain independent.”
- Current SSOT and driver workspace already split `LIST_PICKUP` vs `LIST_DELIVERY`.
- Daily browse mixes statuses (Later / Pickup / Working / Delivery / Complete). Only **actionable** tasks for the selected phase belong in the sortable canvas.
- Non-actionable Daily cards (e.g. Working / Complete for that phase) stay **non-sortable** (or listed in a locked “Not on route” strip)—never written into the route membership set.

### 2.3 Canonical SSOT (recommended)

Introduce a **phase-global ops route** as the single source of truth for ordering:

| Concept | Meaning |
|---------|---------|
| Scope | `list_type ∈ {PICKUP, DELIVERY}` — **not** keyed by driver; **not** keyed by Dubai business date |
| Membership | Union of **all** currently actionable orders for that list type (complete route universe) |
| Flat order | Global positions `0..N-1` across all drivers |
| Groups | Operational `group_key` buckets on the global canvas (may contain multiple drivers) |
| Revision / Undo | One revision (+ one undo snapshot) per `list_type` |
| Driver view | Projection: filter global flat order where assignment matches the driver for that list |

**Date scope is a UI/window concern**, not the SSOT primary key. Daily Movement reorder **loads the complete actionable set for the phase**, highlights which items fall outside the Daily date filter, and never persists “Daily-only” as the full route.

### 2.4 Materialization (compatibility with driver workspace)

To avoid competing reads:

1. **Write path (SSOT):** global positions/groups/revision/undo.  
2. **Dual-write projection:** after every successful global apply/undo, rewrite each affected driver’s rows in existing `gh_driver_list_*` tables as the projected subsequence for that driver+list (same relative order as global).  
3. **Read path (drivers):** keep using `orderedByPosition` on `gh_driver_list_positions` so APK / driver dashboard need no phase-B behavior change.  
4. **Read path (Admin Daily / Pickup / Delivery sequence UIs):** sort from **global** SSOT (then project for filter).

Precedence: **Global table wins.** Driver tables are a **derived cache** for workspace consumption, regenerated on every global mutation. Pickup/Delivery legacy apply endpoints become **filtered merges into global**, then re-project (not independent writers).

---

## 3. Single source of truth and derivation

### 3.1 Driver ordering derivation algorithm

```text
function driverSequence(globalFlat[], driverId, listType):
  return [ orderId
           for orderId in globalFlat
           if order.assignedTo(driverId, listType)
             and order in actionable(listType) ]
```

Acceptance check: for global `6,4,5,2,9,3,1,7,8` and ownership above → Kareem `9,7,8`, Ahmed `6,4,3,1`, Khaled `5,2`.

### 3.2 Filtered driver merge (mandatory)

```text
function mergeDriverSubsequence(globalFlat[], driverId, newDriverFlat[]):
  assert newDriverFlat is permutation of driverSequence(globalFlat, driverId)
  slots = indices i where globalFlat[i] belongs to driverId
  assert len(slots) == len(newDriverFlat)
  result = copy(globalFlat)
  for k, i in enumerate(slots):
    result[i] = newDriverFlat[k]
  return result
```

Ahmed example yields `1,6,5,2,9,4,3,7,8`. Other drivers’ relative order unchanged.

### 3.3 All-Drivers apply

- Client submits full grouped snapshot for the **complete** actionable membership of `list_type` (not Daily page, not date-only subset).
- Server rejects any membership mismatch (extend today’s exact-set check from one driver to the **global union**).
- Cross-driver adjacent cards allowed; **no** cross-driver *assignment* changes.
- Unassigned orders: remain outside sortable membership (existing non-sortable section).

### 3.4 Hidden / out-of-Daily / filtered safety

| Risk | Rule |
|------|------|
| Daily date window ⊂ actionable | Sequence mode loads **full** actionable; out-of-window items shown as **“Outside today”** (or equivalent) and remain in membership |
| Pagination | Disabled in reorder mode (same as current GH-09 sequencing) |
| Zone / search filters | Must **not** shrink persistable membership; either clear filters on enter reorder, or keep filters visual-only while still loading full set |
| Driver filter | Persist via merge; never treat filtered list as full global |
| Newly assigned order | Appended to end of global (and that driver’s projection) until Manager reorders; revision bump |
| Driver reassignment | Drop from old driver’s projection; place in new driver’s end (or under geographic group); global row keeps `order_id` with new assignee on next apply |
| Completed / cancelled / left actionable | Removed from membership on next apply validation (same spirit as today’s actionable check) |
| Concurrent Managers | Optimistic lock on **global** `expected_revision` → 409 stale |

**Never** delete or reshuffle hidden IDs to “fit” a partial UI payload.

### 3.5 Operational group reorder (multi-driver groups)

| Mode | Safe behavior |
|------|----------------|
| All Drivers | Group drag reorders entire groups; all member order_ids (all drivers) move with the group; global group_positions rewritten |
| Single driver filter | **Do not** move other drivers’ hidden members of the same `group_key`. Options (pick one in Phase B): **(A)** group drag only reorders **visible** orders inside/across groups without relocating hidden siblings; **(B)** disable group drag when any visible group shares `group_key` with hidden other-driver members; **(C)** treat filtered group drag as “reorder this driver’s orders only” via merge, leaving other drivers’ group memberships untouched. **Recommend (C)** for integrity: filtered mode primarily supports **order** drag + merge; group drag enabled fully only in All Drivers |

---

## 4. Required schema changes (proposed — not applied)

Additive tables (names provisional):

```sql
-- SSOT revision per phase
CREATE TABLE gh_ops_route_revisions (
  list_type VARCHAR(16) PRIMARY KEY,  -- PICKUP | DELIVERY
  revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NULL
);

CREATE TABLE gh_ops_route_positions (
  id BIGINT UNSIGNED PK AI,
  list_type VARCHAR(16) NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  position INT UNSIGNED NOT NULL,
  operational_group_key VARCHAR(40) NULL,
  UNIQUE (list_type, order_id),
  KEY (list_type, position)
);

CREATE TABLE gh_ops_route_group_positions (
  id BIGINT UNSIGNED PK AI,
  list_type VARCHAR(16) NOT NULL,
  group_key VARCHAR(40) NOT NULL,
  position INT UNSIGNED NOT NULL,
  UNIQUE (list_type, group_key)
);

CREATE TABLE gh_ops_route_undos (
  list_type VARCHAR(16) PRIMARY KEY,
  actor_user_id BIGINT UNSIGNED NULL,
  before_revision BIGINT UNSIGNED NOT NULL,
  after_revision BIGINT UNSIGNED NOT NULL,
  snapshot JSON NOT NULL,  -- full global groups + order_ids
  consumed_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL
);
```

Existing `gh_driver_list_*` **kept** as derived materialization (dual-write). No destructive drop in Phase B.

> Owner authorized migrations only when Phase B is approved. This audit lists them; **none are run now**.

---

## 5. Existing sequence compatibility and migration strategy

1. **Bootstrap (one-time data migration, after approval):** For each `list_type`, build initial global flat order by deterministic concat of each driver’s current `effectiveRoute.flat_order_ids` (drivers ordered by `user_id` ascending). Preserves each driver’s relative order; does **not** invent a historical cross-driver intent that never existed.  
2. Write `gh_ops_route_*` from that concat; set revision `0` or `1`.  
3. Re-project dual-write (should no-op relative order per driver).  
4. **Pickup/Delivery UI** continue to work: apply becomes “merge this driver’s full actionable permutation into global + dual-write all drivers.”  
5. Old per-driver undo rows remain until consumed; new undos are **global**. Document that undoing a pre-migration driver-only edit may require one cutover (acceptable TEST→LIVE note).

---

## 6. Pickup / delivery task identity

| Topic | Decision |
|-------|----------|
| Identity in global list | `order_id` within a given `list_type` (same as today) |
| Same order over lifecycle | While `PICKUP` (actionable), lives in PICKUP global; after transition to `DELIVERY`, lives in DELIVERY global—**independent** sequences |
| Daily card | Shows one card per order; reorder canvas filters to selected phase’s actionable set |
| Driver workspace | Unchanged eligibility; order by materialized positions |

---

## 7. Date scope and hidden-order safety (summary)

- SSOT membership = complete actionable for phase.  
- Daily date filter = highlight / secondary section, not delete.  
- Filtered driver = merge algorithm.  
- Paginated Daily browse never used as apply payload.  
- Server-side membership assertions remain the hard gate (extend from per-driver to global union / merge).

---

## 8. Exact affected files (future Phase B)

| Area | Files |
|------|--------|
| Schema | New migration; `docs/DATABASE_SCHEMA.md` §29+ |
| Domain | New `GhOpsRouteSequenceService` (or extend `GhDriverRouteSequenceService` with global methods); projection helpers |
| Board | `GhOrderBoardService` — allow `daily`+`mode=sequence`; build global canvas; phase + driver filter |
| HTTP | `OrderController@index`; new or extended apply/undo requests (global revision; optional `driver_user_id` for merge mode) |
| Routes | Keep `orders.sequence.apply` / `undo`; payload shape evolves |
| UI | `orders/index.blade.php` Daily CTA; sequence partial adapted for global (no mandatory driver lanes); phase + driver filter |
| JS | `gh-route-sequence.js` — All Drivers Sortable across drivers; filtered merge submit; touch delay preserved |
| Lang | EN/AR Reorder labels, Outside today, phase selector, filter |
| Driver | Prefer no change if dual-write kept |
| Docs | `ORDER_BOARD_V2.md`; this file → Phase B report later |
| Tests | See §9 |

---

## 9. Regression and concurrency test plan

1. Daily shows Reorder for Manager; `tab=daily&mode=sequence` **not** stripped.  
2. Care opens read-only; Care/Driver apply/undo **403**.  
3. All Drivers: acceptance global → derived Kareem/Ahmed/Khaled sequences.  
4. Filtered Ahmed merge → expected global `1,6,5,2,9,4,3,7,8`.  
5. Individual reorder, cross-group move, group reorder (All Drivers).  
6. Undo restores previous **global** snapshot; revision conflict 409.  
7. Persist after refresh; driver dashboard order matches projection.  
8. Out-of-Daily actionable IDs preserved when Daily window is narrower.  
9. Partial/filtered payload rejected when claiming All Drivers full apply.  
10. GH-10 stacks on Daily browse; absent in reorder mode.  
11. Existing Pickup/Delivery sequencing still works via merge+project.  
12. No changes to `pickup_driver_id` / `delivery_driver_id` / `address_id` / `zone_id` / status / invoices / payments.  
13. LangParity; `npm run build`.  
14. Unassigned remain non-sortable; no cross-driver assignment.

---

## 10. Risks / open decisions for owner approval

| # | Decision | Recommendation |
|---|----------|----------------|
| D1 | Mixed PICKUP+DELIVERY in one sortable list? | **No** — phase selector on Daily; independent globals |
| D2 | Group drag under single-driver filter | **(C)** order-merge only; full group drag in All Drivers |
| D3 | Working/Complete on Daily during reorder | Non-sortable / excluded from membership |
| D4 | Bootstrap concat order of drivers | Stable `user_id` asc (document) |
| D5 | Keep dual-write to `gh_driver_list_*`? | **Yes** for driver workspace compatibility |
| D6 | Shared global revision vs per-driver | **Global per list_type** (required for concurrent filtered+global safety) |

---

## 11. Explicit non-goals (this audit)

- No code, migrations, or sequence writes on TEST/LIVE.  
- No deep-link-only workaround.  
- No geographic / assignment / lifecycle / financial mutations by design.

---

## STOP

Architecture audit complete. Awaiting owner approval of D1–D6 and authorization for Phase B (schema + implementation).

```text
Task ID: GH-09 Global Daily Sequencing Architecture
Automated tests: N/A (read-only)
UI/UX: N/A
Next task allowed: no until owner approves architecture
DATABASE CHANGES: NO (proposed only)
```
