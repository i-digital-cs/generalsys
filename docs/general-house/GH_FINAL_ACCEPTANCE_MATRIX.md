# General House — Final Acceptance Matrix (GH-01…GH-11)

**Audit date:** 2026-11-25 · TEST only · No LIVE · No fixes applied  
**Numbering source:** Owner task titles (Nov 24–25 transcripts).  
**Do not confuse with:** `R-GH-0x` risk IDs, or historical **financial** “Phase GH-10” docs (`GH10_*.md`).

### Status legend

| Status | Meaning |
|--------|---------|
| **PASS** | Implementation, routes/authz, validation, and automated tests match acceptance criteria on TEST |
| **CONDITIONAL PASS** | Core criteria met; residual defect, deploy gap, or unverified visual/handshake item |
| **FAIL** | Contradicts acceptance or broken gate |
| **UNVERIFIED** | Not proven in this audit (usually visual/browser) |

---

## Master matrix

| ID | Requirement | Key evidence | Result | Notes |
|----|-------------|--------------|--------|-------|
| **GH-01** | Customer creation simplification — name, phone, building, zone, one full-address; compact AR/EN form | `StoreGhCustomerRequest`, `customers/form.blade.php`, `GhCustomerService`, `CustomerCreateSimplificationTest` | **PASS** | No migration; address columns reused |
| **GH-02** | Multiple address CRUD / default / deactivate; same simplified fields; B2C+B2B | `GhCustomerAddressService`, address routes, `CustomerAddressManagementTest`, customer show | **PASS** | Soft-deleted order refs block unsafe edits |
| **GH-03** | Sequencing Manager-only; drivers consume order; no driver reorder | `GhOrderAccess::mayReorderDriverLists`, `OrderSequencePermissionsTest`, `gh-driver-sort.js` | **PASS** | Superseded UX by GH-09; legacy reorder endpoints remain Manager-gated |
| **GH-04** | Tab order Later→Action→Daily→Pickup→In Progress→Delivery→Completed; Action admin-only; Daily Dubai-day | `GhOrderBoardTab`, `GhOrderBoardService`, `ORDER_BOARD_V2.md`, `OrderBoardDailyMovementTest`, `OrderBoardV2Test` | **PASS** | Drivers blocked from Action data server-side |
| **GH-05** | `CUSTOMER_CARE` role; GH and/or Mahra modules; ops vs manage split | Migration `2026_11_24_140000_users_add_customer_care_role`, `CustomerCareRoleAccessTest`, policies, `gross_pages` Care defaults | **PASS** | Cannot mutate GH-09 sequence; valuation/HR/payroll denied |
| **GH-06** | Live customer search on order create (name/phone/address); ACTIVE boundary | `gh.customers.search`, `gh-customer-selector.js`, `CustomerSearchSelectorTest` | **PASS** | Query budget ≤8 asserted |
| **GH-07** | Auto-load saved addresses on customer select; selectable cards; AJAX add | `gh-order-addresses.js`, address store, `OrderAddressSelectionTest` | **PASS** | Stale-response races covered in tests |
| **GH-08** | Order create without product/qty/price; booking-focused UI | `orders/form.blade.php`, `StoreGhOrderRequest`, `GhOrderService`, Orders feature tests | **PASS** | Pricing deferred to receive/invoice lifecycle |
| **GH-09** | Multi-driver sequence, group reorder, undo, revision, geography intact | `GhDriverRouteSequenceService`, migration `2026_11_24_190000`, `gh-route-sequence.js`, `Gh09RouteSequenceTest` | **PASS** | Care/driver mutate **403**; unassigned not sequenced |
| **GH-10** | Board Card Stack — Admin Daily Movement (+Care); driver flat; max 4+`+N`; no GH-09 coupling | `customerStackUnits`, `order-card-stack.blade.php`, `OrderBoardCardStackTest`, `ORDER_BOARD_V2.md` | **CONDITIONAL PASS** | Functionally PASS on TEST; **naming collision** with financial GH-10; **not committed/deployed**; visual peek/RTL **UNVERIFIED** (no screenshots) |
| **GH-11** | Driver quick pickup/delivery modals → JSON context → existing confirms; payment UI only ISSUED unpaid | `gh.driver.*.quick`, `gh-driver-quick-actions.js`, `DriverQuickActionModalTest`, `GH11_DRIVER_QUICK_ACTION_MODALS.md` | **PASS** (post-audit remediation 2026-11-25) | Tab counters sync after confirm; `expected_remaining_due` handshake; LangParity fixed. Visual modal at breakpoints still **UNVERIFIED** (no screenshots). |

---

## Cross-cutting (not separate GH-0x in this series)

| Theme | Result | Evidence |
|-------|--------|----------|
| Invoices / VAT / min-order | **PASS** | Invoice unit + feature packs in GH suite |
| Payments / ONLINE operator-recorded | **PASS** | `PaymentTest`, `DriverDeliveryPaymentTest` |
| Financial corrections (hist. “GH-10” finance) | **PASS** | `FinancialCorrectionsTest`, `GH10_*.md` |
| Driver cash custody / settlement | **PASS** | Custody + settlement tests |
| Emirates → areas → zones (Nov-23) | **PASS** (infra) | Geo feature tests; migrations Ran on TEST — **outside** GH-01…11 titles but required for LIVE |

---

## Focused GH-10 / GH-11 checklist (owner §3)

| Criterion | GH-10 | GH-11 |
|-----------|-------|-------|
| Admin Daily stacks only | **PASS** | N/A |
| Driver flat | **PASS** | **PASS** (board remains flat) |
| GH-09 intact | **PASS** | **PASS** |
| Filters / ordering preserved after quick action | N/A | **CONDITIONAL** (order preserved; tab counts stale) |
| Counters consistent after confirm | N/A | **CONDITIONAL** |
| Balance lock / remaining_due SSOT | N/A | **PASS** server |
| No silent amount drift vs reviewed | N/A | **CONDITIONAL** (ONLINE) |
| Idempotent retry | N/A | **PASS** |
| Preserve received lines | N/A | **PASS** |
| No collection when paid / no invoice | N/A | **PASS** |
| PENDING excluded | N/A | **PASS** |
| Atomic payment+delivery | N/A | **PASS** |
| Legacy full page | N/A | **PASS** |

---

## Automated evidence index

| ID | Primary tests |
|----|---------------|
| GH-01 | `CustomerCreateSimplificationTest` |
| GH-02 | `CustomerAddressManagementTest` |
| GH-03 | `OrderSequencePermissionsTest` |
| GH-04 | `OrderBoardDailyMovementTest`, `OrderBoardV2Test` |
| GH-05 | `CustomerCareRoleAccessTest` |
| GH-06 | `CustomerSearchSelectorTest` |
| GH-07 | `OrderAddressSelectionTest` |
| GH-08 | `OrdersTest` (+ form assertions in related packs) |
| GH-09 | `Gh09RouteSequenceTest`, `OrderSequencePermissionsTest` |
| GH-10 | `OrderBoardCardStackTest` |
| GH-11 | `DriverQuickActionModalTest`, `DriverDeliveryPaymentTest` |

---

## Suite snapshot used for this matrix

```text
GeneralHouse Feature+Unit: 570 passed, 7 skipped, 0 failed, 3798 assertions
LangParityTest (shared): FAIL — gh.php AR/EN key order only (keys present both sides)
```
