# GH-15B — Strict Daily Movement Date Eligibility

**Environment:** TEST only  
**Status:** Implemented and automatically verified. Owner UAT is required.  
**Database:** No schema change. No mutation of existing business records.  
**Commit / push / LIVE:** None.

GH-15B revokes the GH-15 policy that kept overdue Pickup and Delivery tasks in Daily Movement.

---

## 1. Eligibility rule

Operational calendar timezone is **Asia/Dubai**.

A task is eligible for Daily Movement only when **both** are true:

1. Status is `PICKUP` **and** the Dubai calendar date of `pickup_starts_at` equals today, **or**
2. Status is `DELIVERY` **and** the Dubai calendar date of `scheduled_delivery_at` equals today.

The shared backend rule is `GhDailyMovementEligibility`. Manager, Customer Care, and Driver Daily boards, counters, customer grouping, pending trays, sequence membership, AJAX apply, and refresh all consume that same rule.

Eligibility does **not** use:

- order creation timestamps
- acceptance timestamps
- actual pickup or delivery timestamps
- the unrelated scheduled date (Pickup ignores delivery date; Delivery ignores pickup date)
- order references or example dates

Missing the relevant scheduled date excludes the task.

---

## 2. Explicit exclusions

Daily Movement excludes:

- Overdue Pickup scheduled before today
- Overdue Delivery scheduled before today
- Future Pickup and Delivery
- `LATER`, `ACTION`, `WORKING`, `COMPLETED`, `CANCELLED`
- Tasks without the relevant scheduled date

Pending Arrangement does **not** bypass the date rule. A pending Pickup scheduled today still appears at the top with pending styling. A pending Pickup scheduled outside today stays on Pickup lists and does not appear in Daily Movement.

---

## 3. Canonical sequence preserved

Daily Movement is a **date-filtered projection** of GH-09 V2 SSOT (`gh_ops_task_positions`).

- Canonical membership remains all operational Pickup + Delivery tasks.
- Overdue orders are not deleted, rescheduled, or status-changed.
- Overdue orders remain on the normal Pickup and Delivery tabs, including driver Pickup/Delivery lists.
- Canonical positions for excluded tasks are kept.
- Today’s Daily reorder merges into the full canonical sequence and rewrites the full operational set, so excluded tasks and other drivers keep their relative positions.
- GH-10 customer grouping is unchanged and runs only on the date-filtered Daily slice.

Legacy phase apply (`list_type` Pickup or Delivery) still uses the full phase membership so Pickup/Delivery tab ordering can include overdue tasks.

---

## 4. GH-15 / GH-15A preserved

- All Drivers still hides Daily Movement.
- Staff Daily still requires a selected driver.
- Driver workspace remains scoped to the authenticated driver.
- Pending tasks scheduled today remain visible to the assigned driver regardless of acceptor.
- Accept and arrangement permissions are unchanged.
- Pickup confirmation still requires arrangement.
- Attention tab remains removed.
- 08:00 Dubai Later→Action automation is unchanged.
- Working→Delivery automation is unchanged.

---

## 5. Automated evidence

| Check | Result |
|-------|--------|
| Today’s Pickup included | `Gh15bStrictDailyMovementDateEligibilityTest::test_today_pickup_and_delivery_are_included` |
| Today’s Delivery included | same |
| Yesterday’s Pickup / Delivery excluded | `test_overdue_and_future_tasks_are_excluded_from_daily_but_remain_on_phase_tabs` |
| Future Pickup / Delivery excluded | same |
| Non-operational statuses excluded | `test_non_operational_statuses_are_excluded` |
| Pickup uses scheduled pickup date only | `test_pickup_uses_scheduled_pickup_date_only_and_delivery_uses_scheduled_delivery_date_only` |
| Delivery uses scheduled delivery date only | same |
| Missing relevant date excluded | same |
| Pending today first | `test_pending_today_is_first_and_pending_outside_today_is_excluded` |
| Pending outside today excluded | same |
| Dubai midnight boundary | `test_dubai_midnight_boundary`; `OrderBoardDailyMovementTest` |
| Identical Manager / Care / Driver eligibility | `test_identical_eligibility_across_manager_care_and_driver` |
| Counters match visible tasks | same; `OrderBoardDailyMovementTest` |
| Overdue remains on Pickup / Delivery tabs | GH-15B overdue test; Daily Movement test |
| Today’s reorder preserves excluded canonical tasks | `test_today_reorder_preserves_excluded_canonical_sequence_and_other_drivers` |
| Cross-driver reorder still rejected | same; GH-15 sequence tests |
| GH-10 grouping | `OrderBoardCardStackTest` |
| Obsolete overdue-in-Daily assertion | `OrderBoardDailyMovementTest` now asserts exclusion |

`php artisan test --filter=GeneralHouse`: **660 passed**, **7 skipped**, **0 failed**, **4378 assertions**.

The 7 skips are the pre-existing cash-settlement concurrency and scratch geo inventory cases.

---

## 6. Database impact

```text
DATABASE CHANGES: NO
SCHEMA MIGRATIONS CREATED: NOT APPLICABLE
DATA MIGRATION OR BACKFILL: NOT APPLICABLE
PRODUCTION DEPLOYMENT PROCEDURE: NOT APPLICABLE — TEST only, no deploy
HARDCODED ID SAFETY: NOT APPLICABLE
DATABASE MIGRATION POLICY: PASS
```

Existing TEST orders, including overdue Pickup/Delivery, were not updated. Daily visibility is computed from current status and scheduled dates.

---

## 7. Remaining risks

1. Owner visual UAT is still required (AR/EN, RTL/LTR, 375/768/1280). This correction did not use browser captures.
2. TEST may still contain overdue Pickup such as orders scheduled before today. Those rows remain on Pickup and must be confirmed absent from Daily during UAT. No order ID is special-cased in code.
3. Unfiltered staff sequence apply (no `filter_driver_user_id`) still writes the full canonical set and is not the Daily UI path. Daily sequence always sends the selected driver.
4. Concurrent Accept / reorder races remain locked in code; sqlite PHPUnit cannot prove MySQL multi-connection races.

---

## 8. Stop condition

TEST implementation and automated verification are complete.  
No commit, push, or LIVE deploy.

GH-15C later consolidated driver navigation onto Daily Movement and redirected the old history URL. Daily eligibility rules in this document are unchanged.

Await explicit owner UAT acceptance.
