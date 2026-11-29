# GH-09 V2 — Unified Global Mixed Operational Sequencing (TEST Implementation)

**Date:** 2026-11-25  
**Environment:** TEST (`https://generalsys.idigital-cs.com`, DB `d14098_general`)  
**Owner decision:** Option A — one mixed PICKUP+DELIVERY global sequence across drivers  
**Backup:** `~/backups/gh09v2_pre_global_20261125T142112Z.sql` (~11 MB)

---

## 1. Canonical ordering

| Item | Value |
|------|--------|
| SSOT | `gh_ops_task_positions` + `gh_ops_task_group_positions` + `gh_ops_global_revisions` + `gh_ops_global_undos` |
| Task identity | `(order_id, task_type)` where `task_type ∈ {PICKUP, DELIVERY}` |
| Service | `GhOpsGlobalSequenceService` |
| Legacy | `gh_driver_list_*` retained, **not** writable; reads redirected to global projections |

Driver routes = subsequence of global flat order for that driver’s assigned tasks.

---

## 2. Manager Daily Movement UX

- Button **Reorder orders / ترتيب الطلبات** on Daily (also on Pickup/Delivery → redirects to Daily sequence).
- URL: `…/service/gh/orders?tab=daily&mode=sequence`
- Mixed flat task cards with PICKUP/DELIVERY badges, driver name, Outside today badge.
- Optional driver filter (default All drivers).
- Group drag **enabled** only for All drivers; **disabled** when filtered (safe — no silent move of hidden tasks).
- Auto-persist, Undo, revision conflict (409), keyboard up/down alternatives.
- Exit restores Daily browse + GH-10 stacks.

---

## 3. Algorithms

**Driver projection:** filter global flat keys where `driver_user_id` matches.

**Filtered merge:** replace only that driver’s slots in global (owner Ahmed example verified in tests).

**Membership:** All Drivers apply requires exact eligible set; filtered apply requires exact permutation of that driver’s eligible tasks (optionally phase-scoped for legacy compat).

---

## 4. Changed files (primary)

- `database/migrations/2026_11_25_160000_gh09_v2_global_mixed_ops_sequence.php`
- `app/Services/GeneralHouse/Orders/GhOpsGlobalSequenceService.php`
- `app/Support/GeneralHouse/GhOpsTaskType.php`
- `app/Services/GeneralHouse/Orders/GhDriverRouteSequenceService.php` (facade → global)
- `app/Services/GeneralHouse/Orders/GhDriverWorkspaceService.php` (join `gh_ops_task_positions`)
- `app/Services/GeneralHouse/Orders/GhOrderBoardService.php` (Daily global board)
- `app/Http/Controllers/GeneralHouse/OrderController.php`
- `app/Http/Requests/GeneralHouse/ApplyGhDriverRouteSequenceRequest.php`
- `app/Http/Requests/GeneralHouse/UndoGhDriverRouteSequenceRequest.php`
- `resources/views/gh/orders/index.blade.php`
- `resources/views/gh/partials/order-board-sequence-global.blade.php`
- `resources/js/pages/gh-route-sequence.js`
- `lang/en/gh.php`, `lang/ar/gh.php`
- Tests: `Gh09V2GlobalMixedSequenceTest.php`, updates to `Gh09RouteSequenceTest`, `OrderBoardCardStackTest`

---

## 5. Verification

```text
Task ID: GH-09 V2 Global Mixed Sequencing
Commands: migrate --path=…160000_gh09_v2…; php artisan test --filter='Gh09V2|Gh09RouteSequence|OrderBoardCardStack|LangParity|DriverQuickAction'; pint --dirty; npm run build
Automated tests: PASS (34 / 8811 in that pack)
UI/UX: PASS keys; visual owner
Next task allowed: no (owner review)
DATABASE CHANGES: YES
SCHEMA MIGRATIONS CREATED: YES
DATA MIGRATION OR BACKFILL: YES (bootstrap from legacy; TEST legacy empty → empty global)
PRODUCTION DEPLOYMENT PROCEDURE: BLOCKED
HARDCODED ID SAFETY: NOT APPLICABLE
DATABASE MIGRATION POLICY: PASS
```

Vite: `public/build/assets/app-Cg4I1iPu.js`

---

## 6. Known limitations

1. Filtered **group** drag disabled by design.  
2. Historical mixed global order cannot be reconstructed; bootstrap concatenates legacy rows when present (TEST had 0).  
3. Reorder mode loads **complete** eligible tasks (not Daily page slice); Outside today badge marks date-window outliers.  
4. No LIVE / commit / push.

Companion docs: `GH09_V2_MIGRATION_AND_COMPATIBILITY.md`, `GH09_V2_ACCEPTANCE_MATRIX.md`.
