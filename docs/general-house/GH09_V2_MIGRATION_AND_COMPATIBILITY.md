# GH-09 V2 — Migration and Compatibility

**Date:** 2026-11-25  
**TEST DB:** `d14098_general`  
**Pre-migrate backup:** `~/backups/gh09v2_pre_global_20261125T142112Z.sql`

---

## 1. Pre-migration inventory (TEST)

| Table | Row count |
|-------|-----------|
| `gh_driver_list_positions` | 0 |
| `gh_driver_list_group_positions` | 0 |
| `gh_driver_list_revisions` | 0 |
| `gh_driver_list_undos` | 0 |

No production-like sequence history on TEST. Bootstrap produced an empty global (revision 0) until first Manager apply.

---

## 2. Additive schema

Migration: `2026_11_25_160000_gh09_v2_global_mixed_ops_sequence.php`

| Table | Role |
|-------|------|
| `gh_ops_global_revisions` | Singleton revision (`id=1`) |
| `gh_ops_task_positions` | Canonical `(order_id, task_type)` positions + optional operational group override |
| `gh_ops_task_group_positions` | Global group order |
| `gh_ops_global_undos` | One undo snapshot (actor + revisions) |

**Not dropped:** all `gh_driver_list_*` tables (rollback / forensics).

---

## 3. Bootstrap mapping

When legacy positions exist:

1. Order rows by `driver_user_id`, `list_type`, `position`.  
2. Emit mixed tasks `order_id` + `list_type` as `task_type`, skipping duplicates.  
3. Preserve `operational_group_key` when set.  
4. Set global revision to `1`.

**Honest limitation:** independent per-driver/per-phase lists never encoded a unique cross-driver mixed order. Concatenation preserves each driver’s relative order only.

---

## 4. Runtime compatibility

| Path | Behavior |
|------|----------|
| Driver workspace order | `LEFT JOIN gh_ops_task_positions` on `(order_id, task_type)` |
| Legacy apply (`driver_user_id` + `list_type` + `order_ids`) | Filtered merge into global (`applyDriverPhaseCompat`) |
| Legacy undo | Global undo (shared revision) |
| Pickup/Delivery `mode=sequence` | Redirect → Daily `mode=sequence` |
| Independent legacy writes | Removed from apply path |

---

## 5. Rollback

1. Restore backup SQL, **or**  
2. `migrate:rollback` for this migration only on disposable DB (drops `gh_ops_*` only).  
3. Re-enable prior code revision if rolling back app.

Do not drop `gh_driver_list_*` in forward migration.

---

## 6. D1–D6 vs Option A

| Decision | Architecture audit | Owner Option A |
|----------|--------------------|----------------|
| D1 phase vs mixed | Recommended phase split | **Superseded — mixed approved** |
| D2 filtered group drag | Option C merge-only | **Implemented — group drag disabled when filtered** |
| D3 non-actionable | Exclude | Eligible set = actionable PICKUP/DELIVERY only |
| D4 bootstrap | user_id concat | Implemented when legacy rows exist |
| D5 dual-write | Optional | **Direct read from global; no dual-write** |
| D6 revision | Global | **Shared global revision** |
