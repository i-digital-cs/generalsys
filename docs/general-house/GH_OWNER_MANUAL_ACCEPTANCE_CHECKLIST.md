# General House — Owner Manual Acceptance Checklist

**Purpose:** Human UAT on **TEST** (`https://generalsys.idigital-cs.com`) after automated audit.  
**Rules:** Prefer **scratch / disposable fixture customers** — do not confirm real production-bound orders or record real money movements unless you intentionally accept that risk on TEST.  
**No screenshots required** for this checklist. Mark each line Pass / Fail / Skip.

**Audit companion:** `GH_FINAL_INTEGRATION_AUDIT.md` · Defects: `GH_FINAL_DEFECT_REGISTER.md`  
**Automated status:** GH suite PASS; LangParity FAIL; GH-10/11 CONDITIONAL PASS.

---

## Pre-flight

| # | Check | P/F/S |
|---|-------|-------|
| P1 | Logged into TEST host only (not LIVE) | |
| P2 | Using Manager / Care / Driver test accounts (not customer data owners if avoidable) | |
| P3 | Locale switch AR ↔ EN works | |
| P4 | Note open defects D-GH-F-001…003 before blaming new bugs | |

---

## A. Lifecycle — B2C (fixture)

| # | Step | P/F/S | Notes |
|---|------|-------|-------|
| A1 | Create B2C customer (name, phone, building, zone, full address only) | | GH-01 |
| A2 | Add second address; set default; edit; deactivate safely | | GH-02 |
| A3 | Order create: search customer by name/phone/address fragment | | GH-06 |
| A4 | Selecting customer auto-shows address cards; pick address; optional add-address | | GH-07 |
| A5 | Order saves **without** product/qty/price lines | | GH-08 |
| A6 | Order appears Later → promote/filter Action (Manager) → Daily Movement (Dubai day) | | GH-04 |
| A7 | Assign pickup & delivery drivers independently | | |
| A8 | Manager sequence mode: reorder orders/groups; Undo once; geography labels unchanged | | GH-09 |
| A9 | Care user: sees Daily stacks if multi-order; **cannot** apply/undo sequence | | GH-05/10 |
| A10 | Driver: flat cards; sequence visible; **no** reorder UI | | GH-03/09/10 |
| A11 | Driver pickup via **quick modal** (server time); board card leaves pickup list | | GH-11 |
| A12 | Working → receive garments / invoice create & issue (existing Manager flow) | | |
| A13 | Driver delivery quick modal: unpaid ISSUED shows CASH/ONLINE; paid/no-invoice hides collection | | GH-11 |
| A14 | CASH partial then remainder (fixtures); ONLINE operator-recorded; retry does not double-pay | | |
| A15 | Order Completed; custody/settlement UI still Manager-only | | |

---

## B. Lifecycle — B2B (fixture)

| # | Step | P/F/S | Notes |
|---|------|-------|-------|
| B1 | B2B customer + contract offerings behave on pricing/invoice | | |
| B2 | B2B without active contract cannot invent catalog prices | | |
| B3 | Multi-address B2B order booking still line-free at create | | GH-08 |

---

## C. GH-10 Board Card Stack

| # | Step | P/F/S | Notes |
|---|------|-------|-------|
| C1 | Admin Daily Movement: same `customer_id` stacks; singles flat | | |
| C2 | Expand / Collapse; +N when >4; peeks show real refs | | Visual |
| C3 | Other tabs: no stacks | | |
| C4 | Sequence mode: no stacks / Sortable OK | | |
| C5 | Driver Daily: **flat** (no stacks) | | |
| C6 | Zone filter / pagination: stacks only within visible slice | | |
| C7 | AR RTL + EN LTR stack chrome acceptable | | Visual UNVERIFIED in audit |

---

## D. GH-11 Quick modals & finance safeguards

| # | Step | P/F/S | Notes |
|---|------|-------|-------|
| D1 | Quick pickup preserves filters when returning to board | | |
| D2 | After confirm, **tab counters** — expect possible staleness until reload (D-GH-F-002) | | Known |
| D3 | Legacy full-page pickup/delivery still works | | |
| D4 | Fully paid invoice: modal completes delivery without new payment | | |
| D5 | No invoice: modal has no payment fields; no accidental collection | | |
| D6 | PENDING online (if any) does not zero remaining_due | | |
| D7 | Double-submit / flaky network: single payment | | |
| D8 | Optional: open modal, change balance elsewhere, ONLINE confirm — note amount vs UI (D-GH-F-003) | | |

---

## E. Roles (direct URL / HTTP, not only menus)

| # | Step | P/F/S | Notes |
|---|------|-------|-------|
| E1 | Care: customers/orders ops OK | | |
| E2 | Care: sequence apply/undo → 403 | | |
| E3 | Care: valuation / payroll / restricted finance → denied | | |
| E4 | Driver A cannot confirm Driver B’s assignment | | |
| E5 | Inactive user blocked from workspace | | |
| E6 | Soft-deleted order absent from boards | | |

---

## F. Isolation smoke (non-GH)

| # | Step | P/F/S | Notes |
|---|------|-------|-------|
| F1 | Clock-in/out still loads for employee | | Unrelated WT may exist |
| F2 | Payroll menus still hidden from TL / Care as before | | |
| F3 | Mahra/Gross Care defaults match assignment matrix | | GH-05 |

---

## G. Owner sign-off

| Decision | Yes / No / Partial |
|----------|-------------------|
| Accept TEST functional readiness (GH-01…11) with known defects | |
| Accept custody-only cash-without-invoice as residual risk | |
| Authorize LangParity fix before LIVE | |
| Authorize counter / expected-balance fixes before LIVE | |
| Authorize isolated GH LIVE package preparation (separate task) | |

**Owner name:** __________________  
**Date:** __________________  

---

## Per-task quick verdict (from audit)

| ID | Audit | Owner override |
|----|-------|----------------|
| GH-01 | PASS | |
| GH-02 | PASS | |
| GH-03 | PASS | |
| GH-04 | PASS | |
| GH-05 | PASS | |
| GH-06 | PASS | |
| GH-07 | PASS | |
| GH-08 | PASS | |
| GH-09 | PASS | |
| GH-10 | CONDITIONAL PASS | |
| GH-11 | PASS (remediated) | |
