# GH-15 Acceptance Matrix

Automated evidence is from the TEST General House suite after GH-15C (`666 passed`, `7 skipped`, `0 failed`, `4433 assertions`).  
GH-15B revoked overdue Daily Movement inclusion. Daily now requires today’s Dubai scheduled Pickup or Delivery date.  
GH-15C hides driver Movement History and redirects `/service/gh/driver/history` to driver Daily Movement.  
Visual / browser acceptance is **not claimed**. Owner UAT is required.

GH-15A revised two Phase B policies: the Attention tab is removed, and pending Pickup visibility is the same for Manager, Customer Care, and Driver acceptance.

---

## 1. Lifecycle and scheduling

| Requirement | Evidence | Result |
|-------------|----------|--------|
| Future order appears only in Later | `Gh15LifecycleAndDailyMovementTest::test_future_order_appears_only_in_later` | PASS |
| Same-day create 07:59 → Later | `test_same_day_create_before_and_after_0800` | PASS |
| Same-day create 08:00 → Action | same | PASS |
| Same-day create after 08:00 → Action | same | PASS |
| Auto transition at Dubai 08:00 | `test_scheduler_promotes_later_to_action_at_dubai_0800_not_midnight`; `PickupCalendarDayPromotionTest` | PASS |
| No midnight Pickup promotion | same; `TimezoneIntegrityTest` | PASS |
| Missed scheduler / overdue Later catch-up | `test_missed_and_overdue_later_catch_up_and_held_stays_held` | PASS |
| Held orders remain held | same; `OrderManualTransitionTest` hold/resume | PASS |
| Early promotion rejected | `test_early_manual_promotion_and_action_never_auto_pickup`; `PickupCalendarDayPromotionTest` | PASS |
| Repeated scheduler runs idempotent | `PickupCalendarDayPromotionTest::test_scheduler_command_promotes_idempotently...` | PASS |
| Action never auto-becomes Pickup | `test_early_manual_promotion_and_action_never_auto_pickup` | PASS |
| Working → Delivery automation preserved | `InvoiceIndependentDeliveryTest`; GH-15 Working→Delivery pending test | PASS |

---

## 2. Acceptance and permissions

| Requirement | Evidence | Result |
|-------------|----------|--------|
| Manager acceptance | `test_accept_permissions_and_pending_visibility` | PASS |
| Customer Care acceptance | same | PASS |
| Assigned Driver acceptance | same | PASS |
| Unassigned / other driver rejected | other driver Accept 403 | PASS |
| Cross-driver pickup page rejected | other driver GET pickup 403; assigned driver may open pending pickup | PASS |
| Missing driver assignment rejected | Accept JSON 422 | PASS |
| Duplicate acceptance safe | second Accept keeps one acceptance row | PASS |
| Concurrent acceptance | Row lock + unique key in `GhOrderAcceptanceService`; no dedicated multi-connection PHPUnit case | PARTIAL — see remaining risks |

---

## 3. Pending Arrangement

| Requirement | Evidence | Result |
|-------------|----------|--------|
| Staff-accepted task first for staff | Daily staff ids[0] is the accepted order | PASS |
| Staff-accepted task immediately visible to assigned driver | GH-15A unified visibility tests | PASS |
| Care-accepted and driver-accepted pending visible to assigned driver | GH-15A unified visibility tests | PASS |
| Driver-accepted task first among pending | driver Daily newest-pending-first | PASS |
| Existing hidden pending rows remain visible | GH-15A compatibility test; TEST had 0 hidden pending rows | PASS |
| Sequence undo does not restore hide flags | GH-15A undo test | PASS |
| Explicit arrangement clears pending | `test_arrangement_clears_pending_and_unrelated_reorder_does_not` | PASS |
| Unrelated reorder does not clear pending | same | PASS |
| Pickup before arrangement rejected | confirm-pickup session error | PASS |
| Reassignment preserves pending, new driver sees it, previous driver loses access | GH-15 / GH-15A reassignment tests | PASS |
| Attention tab absent; obsolete Attention URL redirects to Pickup | GH-15A + Daily Movement tests | PASS |
| Working → Delivery creates no pending state | `test_working_to_delivery_does_not_create_pending_state` | PASS |

---

## 4. Daily Movement

| Requirement | Evidence | Result |
|-------------|----------|--------|
| Only Pickup and Delivery | `test_daily_excludes_non_operational_and_hides_for_all_drivers`; `OrderBoardDailyMovementTest` | PASS |
| Working / Completed / Later / Action / Cancelled excluded | same; `Gh15bStrictDailyMovementDateEligibilityTest` | PASS |
| Today’s Dubai Pickup / Delivery included | `Gh15bStrictDailyMovementDateEligibilityTest` | PASS |
| Overdue / future Pickup and Delivery excluded from Daily | GH-15B; `OrderBoardDailyMovementTest` | PASS |
| Overdue Pickup / Delivery remain on phase tabs | GH-15B overdue test | PASS |
| Pickup eligibility uses scheduled pickup date only | GH-15B | PASS |
| Delivery eligibility uses scheduled delivery date only | GH-15B | PASS |
| Pending today at top; pending outside today excluded | GH-15B pending date test | PASS |
| Dubai midnight boundary | GH-15B; `OrderBoardDailyMovementTest` | PASS |
| Identical Manager / Care / Driver eligibility | GH-15B role consistency test | PASS |
| Today’s reorder preserves excluded canonical positions | GH-15B sequence preservation test | PASS |
| All Drivers hides Daily | Care/manager tab keys omit Daily; HTTP Daily without driver redirects to Pickup | PASS |
| Direct all-driver Daily redirected | `GET tab=daily` → Pickup | PASS |
| Specific driver sees assigned eligible tasks | Daily HTML + board filters | PASS |
| Tab counters match filtered records | `OrderBoardDailyMovementTest`; GH-15B | PASS |
| Driver Movement History hidden; old URL redirects to Daily | `Gh15cDriverDailyMovementConsolidationTest` | PASS |

---

## 5. Sequencing and regression

| Requirement | Evidence | Result |
|-------------|----------|--------|
| Manager / Care / Driver reorder | GH-15 + Gh09V2 + OrderSequencePermissions + CardStack Care apply | PASS |
| Cross-driver reorder rejected | GH-15 driver apply for another driver 422 | PASS |
| Driver-scoped reorder preserves others | `Gh09V2GlobalMixedSequenceTest::test_owner_example_global_and_filtered_merge` | PASS |
| Concurrent / stale revision | 409 on stale `expected_revision` | PASS |
| GH-09 canonical sequence integrity | Gh09 V2 suite | PASS |
| GH-10 customer grouping | OrderBoardCardStack / Gh10 tests | PASS |
| Existing Pickup cutover | `test_legacy_pickup_without_acceptance_remains_operational`; TEST DB snapshot | PASS |
| GPS / address regression | `GhCustomerAddressLocationTest` and GH suite | PASS |
| Invoice / payment regression | `InvoiceTest`, Care payment recording, GH suite | PASS |
| Pickup / delivery quick-action modal | `DriverQuickActionModalTest` in GH suite | PASS |

---

## 6. Remaining risks

1. Concurrent Accept race is locked in code; sqlite PHPUnit cannot prove MySQL multi-connection races.
2. Owner must visually confirm AR/EN, RTL/LTR, 375/768/1280, Accept button copy, Pending Arrangement treatment, and the header driver selector.
3. Sequence UI must keep sending `arranged_pending_keys` only for pending cards placed into the operational groups.
4. After TEST migrate there were no Later rows to catch up; live-like Later catch-up should be watched during UAT with newly created future orders.

---

## 7. Owner UAT checklist

Perform on TEST only. Do not treat this list as passed until the owner signs it.

- [ ] Create a future order → appears only in Later; pickup driver required.
- [ ] Create a same-day order before 08:00 Dubai → Later, not Action/Pickup.
- [ ] At/after 08:00 Dubai, eligible Later moves to Action, not Pickup.
- [ ] Same-day create at/after 08:00 Dubai enters Action immediately.
- [ ] Held Later stays Later across 08:00 and scheduler ticks.
- [ ] Action tab shows Accept. EN `Accept` / AR `قبول الطلب`.
- [ ] Attention tab is absent from navigation and counters. `tab=attention` redirects to Pickup.
- [ ] Action tab remains the ACTION lifecycle queue.
- [ ] Manager Accept → Pickup, pending at top of staff Daily **and** the assigned driver’s Daily.
- [ ] Customer Care Accept behaves like Manager Accept, including driver visibility.
- [ ] Assigned Driver Accept → pending at top of that driver’s Daily and staff Daily.
- [ ] Assigned driver can arrange a staff-accepted pending task without waiting for staff.
- [ ] Other driver cannot Accept, open, or reorder the pickup.
- [ ] Pickup confirm is unavailable / rejected until arrangement is saved.
- [ ] Saving sequence with the pending task placed clears pending.
- [ ] Saving sequence without placing a remaining pending task leaves it pending.
- [ ] Reassign pending Pickup → previous driver loses it; new driver sees it immediately and can arrange it.
- [ ] Working → Delivery has no pending colors and no extra Accept.
- [ ] Daily Movement shows only today’s Dubai Pickup and Delivery. Overdue and future tasks stay on Pickup / Delivery tabs.
- [ ] Pending tasks scheduled today stay at the top; pending tasks outside today do not appear in Daily.
- [ ] Reordering today’s Daily tasks does not drop overdue canonical sequence positions.
- [ ] All Drivers hides Daily and a Daily URL returns to Pickup.
- [ ] Selecting a driver keeps that driver across tabs and refresh.
- [ ] Driver workspace has no other-driver selector.
- [ ] Driver dashboard has no Movement History button. ` /service/gh/driver/history ` redirects to Daily Movement.
- [ ] Manager, Care, and assigned Driver can reorder; cross-driver reorder fails.
- [ ] GH-10 grouping still works; pending tasks stay above groups.
- [ ] Existing Pickup orders remain Pickup, sequenced, and confirmable without a fabricated Accept.
- [ ] Invoice, payment, address, and GPS flows still work.
- [ ] Arabic RTL and English LTR boards remain usable at 375 / 768 / 1280.

---

## 8. Stop condition

Implementation and automated verification on TEST are complete.  
No commit, push, or LIVE deploy.

Await explicit owner UAT acceptance and a separate LIVE release authorization.
