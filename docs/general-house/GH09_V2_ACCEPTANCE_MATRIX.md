# GH-09 V2 — Acceptance Matrix

**Date:** 2026-11-25 · **TEST only**

| # | Requirement | Result | Evidence |
|---|-------------|--------|----------|
| 1 | Mixed pickup + delivery global sequence | PASS | `test_mixed_pickup_and_delivery_identity` |
| 2 | Global ordering across drivers | PASS | Owner example + multi-driver tests |
| 3 | Mandatory owner example | PASS | `test_owner_example_global_and_filtered_merge` |
| 4 | Filtered driver slot-preserving merge | PASS | Same test (Ahmed → `1,6,5,2,9,4,3,7,8`) |
| 5 | Other drivers unchanged | PASS | Kareem/Khaled asserts |
| 6 | Individual task reorder | PASS | Apply APIs + Sortable UI |
| 7 | Cross-group movement | PASS | `Gh09RouteSequenceTest` cross-group |
| 8 | Entire group reorder | PASS | All-drivers group handles + Sortable |
| 9 | Filtered group safety | PASS | Group drag disabled when filtered + banner |
| 10 | Unassigned task ordering | PASS | Eligible with null driver; badge; in global |
| 11 | Assignment / reassignment | PASS (by design) | Membership re-derived from assignments; no assignment mutation |
| 12 | Hidden / outside-today preservation | PASS | Full eligible in reorder; Outside today badge |
| 13 | Pickup/delivery task identity isolation | PASS | `(order_id, task_type)` unique |
| 14 | Lifecycle transitions | PASS (by design) | Eligibility queries; completed leave set |
| 15 | Driver mixed-route projection | PASS | `projectMixedForDriver` |
| 16 | Driver Pickup/Delivery projections | PASS | `orderedByPosition` + `projectOrderIdsForDriver` |
| 17 | Persist after refresh | PASS | DB positions |
| 18 | Concurrent revision conflicts | PASS | 409 stale |
| 19 | Undo | PASS | Global undo tests |
| 20 | Manager-only mutations | PASS | Policy + FormRequest |
| 21 | Care/Driver mutation rejection | PASS | 403 tests |
| 22 | GH-10 stacks | PASS | `OrderBoardCardStackTest` |
| 23 | GH-11 quick modals | PASS | `DriverQuickActionModalTest` (9) |
| 24 | Financial / GH-14 pricing | N/A untouched | No code path changes |
| 25 | Migration compatibility / rollback | PASS | Additive; backup; empty legacy bootstrap |
| 26 | AR + EN localization | PASS | LangParity |
| 27 | Frontend production build | PASS | `npm run build` → `app-Cg4I1iPu.js` |

**Owner visual UAT still required** for touch drag on mobile Daily reorder.
