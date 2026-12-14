# GH-15C — Driver Daily Movement Navigation Consolidation

**Environment:** TEST only  
**Status:** Implemented and automatically verified. Owner UAT is required.  
**Database:** No schema change. No mutation of existing business records.  
**Commit / push / LIVE:** None.

The driver workspace now has one operational Daily Movement interface. The former Movement History page is no longer a driver operational surface.

---

## 1. Previous navigation

Driver dashboard header linked to:

- Daily Movement tab: `GET /service/gh/driver?tab=daily`
- Movement History button: `GET /service/gh/driver/history` (`سجل الحركات` / `Movement log`)

That history page rendered a separate movement-log UI with its own filters and cards.

---

## 2. New navigation

- Movement History is hidden from the driver dashboard header.
- Daily Movement remains the single operational interface.
- Driver Action, Pickup, and Delivery tabs are unchanged.
- Sidebar still uses **Driver tasks** (`مهام السائق`). On the Daily tab that workspace link stays active because Daily is the same driver dashboard route.
- Daily tab labels remain EN `Daily Movement` / AR `الحركة اليومية`.
- Manager and Customer Care navigation are unchanged.

---

## 3. Canonical Daily Movement URL

`GET /service/gh/driver?tab=daily`

Named route: `gh.driver.dashboard` with `tab=daily`.

This reuses the existing Daily Movement board, GH-09 V2 sequencing, GH-10 grouping, pending arrangement, and quick-action modal.

---

## 4. Redirect

`GET /service/gh/driver/history` (`gh.driver.history`) now:

1. Requires an authenticated active driver.
2. Redirects to `gh.driver.dashboard?tab=daily`.
3. Ignores history query filters; Daily Movement is the destination.
4. Returns 403 for Manager and Customer Care, matching the previous driver-only workspace rule.
5. Sends guests to login.

The route name is retained so bookmarks and old links keep working. The history Blade page and movement-card partial were removed because they were only used by that second interface.

---

## 5. Historical data preserved

- Order rows, assignment history, attempts, and audit/event records are not deleted or rewritten.
- `GhDriverMovementLogService` remains in place for workspace internals and regression coverage of historical movement projection.
- Opening the old history URL does not mutate those records.

---

## 6. Daily Movement behavior preserved

GH-15 / GH-15A / GH-15B rules are unchanged:

- Today’s Dubai Pickup and Delivery only
- Authenticated-driver scope
- Pending Arrangement at the top, visible regardless of acceptor
- Driver reorder/save of eligible tasks
- Canonical sequence sync with Manager and Customer Care
- Pickup/delivery quick actions
- Arrangement required before physical pickup confirmation

---

## 7. Automated evidence

| Check | Evidence |
|-------|----------|
| Movement History absent from driver navigation | `Gh15cDriverDailyMovementConsolidationTest::test_movement_history_is_absent_and_daily_movement_remains_accessible` |
| Daily Movement remains accessible | same |
| Old history URL redirects | `test_old_history_url_redirects_to_canonical_daily_movement`; `DriverMovementLogTest` |
| Today Pickup/Delivery only | `test_daily_contains_today_pickup_and_delivery_only` |
| Pending visibility and reorder | `test_pending_visibility_reorder_and_driver_isolation` |
| Driver isolation | same |
| Historical records unchanged | `test_history_redirect_does_not_mutate_historical_records`; movement-log service tests |
| Manager/Care navigation unchanged | `test_manager_and_care_navigation_are_unchanged`; `Gh94DriverServiceMenuTest` |
| GH-09 / GH-10 / GH-15 | Full General House suite |

`php artisan test --filter=GeneralHouse`: **666 passed**, **7 skipped**, **0 failed**, **4433 assertions**.

The 7 skips are the pre-existing cash-settlement concurrency and scratch geo inventory cases.

---

## 8. Database impact

```text
DATABASE CHANGES: NO
SCHEMA MIGRATIONS CREATED: NOT APPLICABLE
DATA MIGRATION OR BACKFILL: NOT APPLICABLE
PRODUCTION DEPLOYMENT PROCEDURE: NOT APPLICABLE — TEST only, no deploy
HARDCODED ID SAFETY: NOT APPLICABLE
DATABASE MIGRATION POLICY: PASS
```

---

## 9. Remaining risks

1. Owner visual UAT is still required. This correction did not use browser captures.
2. Drivers who bookmarked Movement History will land on Daily Movement. Completed historical tasks are not listed there; they remain on Complete and in stored history.
3. Direct GET of `/service/gh/driver/history` is a redirect, not a rendered history page.

---

## 10. Stop condition

TEST implementation and automated verification are complete.  
No commit, push, or LIVE deploy.

Await explicit owner UAT acceptance.
