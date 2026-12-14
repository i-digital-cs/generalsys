# GH-15F — Driver Tab Finalization

**Environment:** TEST only — `https://generalsys.idigital-cs.com`  
**Status:** Implemented and automatically verified. Owner UAT is required.  
**Database:** No schema change. No mutation of existing business records.  
**Commit / push / LIVE:** None.

GH-15F was requested as the driver-workspace tab contract. No earlier GH-15F report existed in the repository. This file records the GH-16 implementation of that contract.

---

## 1. Driver visible tabs

Authenticated drivers now see only:

| Tab | Key |
|-----|-----|
| Action | `actions` |
| Daily Movement | `daily` |
| Pickup | `pickup` |
| Delivery | `delivery` |
| Completed | `complete` |

Labels remain the existing `__('gh.board.tabs.*')` strings in Arabic and English.

---

## 2. Driver hidden tabs

These driver surfaces are hidden from the tab strip:

| Hidden surface | Driver behavior |
|----------------|-----------------|
| Later | `?tab=later` redirects to Daily Movement |
| Working / In Progress | `?tab=working` redirects to Daily Movement |
| Movement History | already hidden in GH-15C; `/service/gh/driver/history` still redirects to Daily Movement |
| Attention | still obsolete; `?tab=attention` still redirects to Pickup |

Manager and Customer Care staff boards keep Later, Action, Pickup, In Progress, Delivery, and Completed. Staff Daily Movement still appears only when a driver filter is selected, as before.

---

## 3. Isolation, counters, permissions

- Driver board queries remain scoped to the authenticated driver.
- Visible-tab counters still use `GhOrderBoardService::countForTab()`.
- Driver pickup, delivery, sequence, and completion permissions are unchanged.
- Working and Later queries remain available to the board service for internal counts; they are no longer driver UI tabs.

---

## 4. Files

- `app/Support/GeneralHouse/GhOrderBoardTab.php`
- `app/Services/GeneralHouse/Orders/GhOrderBoardService.php`
- `app/Http/Controllers/GeneralHouse/DriverWorkspaceController.php`
- `tests/Feature/GeneralHouse/Gh16LimitedEmployeeVisibilityAndDriverTabsTest.php`
- related driver-board regression tests updated for the hidden bookmarks

---

## 5. Verification

See `docs/general-house/GH16_LIMITED_EMPLOYEE_VISIBILITY_IMPLEMENTATION.md`.

Owner UAT is still required. STOP.
