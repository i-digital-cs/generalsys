# GH-15A — Owner UAT Corrections

**Date:** 2026-12-13  
**Environment:** TEST only — `https://generalsys.idigital-cs.com`  
**Constraints:** no LIVE changes · no commit · no push · no deploy · no screenshots  

These corrections supersede GH-15 Phase B actor-dependent pending visibility and the separate Attention tab.

---

## 1. Attention tab removed

The orders board no longer has an Attention tab, counter, driver-filter mapping, or navigation link.

- Staff and driver tab lists omit Attention.
- ACTION remains the lifecycle Action tab.
- Obsolete URLs:
  - Staff `?tab=attention` → redirect to Pickup; selected `ops_driver_id` is preserved.
  - Driver `?tab=attention` → redirect to driver Pickup.
- No replacement alerts tab, panel, or widget was added.
- Card warnings, failed-attempt records, audit history, and business rules are unchanged.
- The former Attention query helper was unused after tab removal and was deleted. Overdue Pickup still appears on Pickup. GH-15B later excluded overdue Pickup from Daily Movement.

---

## 2. Unified pending-arrangement visibility

Regardless of acceptor (Manager, Customer Care, assigned Driver):

- The pending Pickup task is immediately visible to Manager, Customer Care, and the **currently assigned** driver.
- It appears at the top of that driver’s Daily Movement with the existing Pending Arrangement styling.
- The assigned driver may arrange it without waiting for staff.
- Visibility is consistent across Daily Movement, driver Pickup lists/counters, sequence trays, and task pages.
- Physical Pickup confirmation remains blocked until arrangement is saved.

### Reassignment

Pending reassignment:

- Revokes the previous driver’s access immediately.
- Shows the task to the new driver immediately.
- Preserves pending state and acceptance actor/role/timestamp.
- Lets the new driver arrange it.

### Compatibility for existing records

Inspected TEST `gh_ops_task_acceptance` before and after the code change:

| Check | Result |
|-------|--------|
| Rows | 1 |
| Status | `SEQUENCED` |
| `driver_visible` | 1 |
| Pending + `driver_visible=false` | **0** |

No schema migration and no data backfill were required.

Compatibility approach, using the existing column:

- Visibility no longer depends on `driver_visible` or acceptor role.
- Future accepts write `driver_visible=true`.
- Sequence undo restores pending status but forces `driver_visible=true`, so obsolete hide flags cannot return.
- Reassignment of pending keeps acceptance history and leaves the stored flag true; access follows current `pickup_driver_id`.

---

## 3. Sequencing preserved

- GH-09 V2 `gh_ops_*` remains SSOT.
- GH-10 grouping unchanged; pending tasks stay above arranged customer groups.
- Manager, Customer Care, and assigned Driver may arrange eligible tasks.
- Explicit save with `arranged_pending_keys` clears pending.
- Unrelated reorder does not clear pending.
- Stale revision 409 and cross-driver rejection remain.
- Working → Delivery unchanged.

---

## 4. Changed files (GH-15A)

- `app/Support/GeneralHouse/GhOrderBoardTab.php`
- `app/Http/Controllers/GeneralHouse/OrderController.php`
- `app/Http/Controllers/GeneralHouse/DriverWorkspaceController.php`
- `app/Services/GeneralHouse/Orders/GhOrderAcceptanceService.php`
- `app/Services/GeneralHouse/Orders/GhOrderBoardService.php`
- `app/Services/GeneralHouse/Orders/GhDriverWorkspaceService.php`
- `app/Services/GeneralHouse/Orders/GhOpsGlobalSequenceService.php`
- `lang/en/gh.php`
- `lang/ar/gh.php`
- `tests/Feature/GeneralHouse/Gh15aOwnerUatCorrectionsTest.php` *(new)*
- `tests/Feature/GeneralHouse/Gh15LifecycleAndDailyMovementTest.php`
- `tests/Feature/GeneralHouse/OrderBoardDailyMovementTest.php`
- `tests/Feature/GeneralHouse/OrderBoardV2Test.php`
- `tests/Feature/GeneralHouse/CustomerCareRoleAccessTest.php`
- `tests/Feature/GeneralHouse/DriverWorkspaceTest.php`
- `docs/general-house/GH15_LIFECYCLE_AND_PERMISSION_MATRIX.md`
- `docs/general-house/GH15_ACCEPTANCE_MATRIX.md`
- `docs/general-house/GH15_PHASE_B_IMPLEMENTATION.md` (supersession note)
- `docs/general-house/GH15A_OWNER_UAT_CORRECTIONS.md`

No new migration. Vite production build was re-run; hashed CSS/JS filenames were unchanged from the Phase B build.

---

## 5. Verification

```text
php artisan test tests/Feature/GeneralHouse tests/Unit/GeneralHouse --no-coverage
vendor/bin/pint --dirty --test
php -l <touched PHP>
php artisan route:list --path=gh
npx vite build
```

| Gate | Result |
|------|--------|
| GH Feature + Unit | **651 passed**, **7 skipped**, **0 failed**, **4314 assertions** |
| GH-15A focused tests | **6 passed**, 62 assertions |
| Pint | PASS |
| `php -l` | PASS |
| Vite production build | PASS |
| `route:list` | PASS |

Skipped tests are the same pre-existing 7 (cash-settlement concurrency DB and scratch-DB geo inventory).

Database impact: **none**. No migrate, no backfill. TEST orders/invoices were not rewritten for this correction.

```text
DATABASE CHANGES: NO
SCHEMA MIGRATIONS CREATED: NO
DATA MIGRATION OR BACKFILL: NO
PRODUCTION DEPLOYMENT PROCEDURE: NOT APPLICABLE
HARDCODED ID SAFETY: NOT APPLICABLE
DATABASE MIGRATION POLICY: PASS
```

---

## 6. Remaining risks

- Visual AR/EN, RTL/LTR, and responsive confirmation still requires owner UAT.
- `driver_visible` remains in the schema as a stored flag; runtime visibility no longer reads it for access control.
- If a future process writes `driver_visible=false`, the current visibility policy still shows the pending task to the assigned driver.

---

## 7. Stop

TEST verification is complete. Await owner acceptance. No commit, push, or LIVE release.
