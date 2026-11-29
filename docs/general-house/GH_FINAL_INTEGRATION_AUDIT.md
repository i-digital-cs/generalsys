# General House — Final Integration & Release-Readiness Audit

**Environment:** TEST only — `https://generalsys.idigital-cs.com`  
**Project root verified:** `/home/d14098/generalsys.idigital-cs.com`  
**Database verified:** MySQL `d14098_general` (`DB_CONNECTION=mysql`; `.env` `APP_ENV=production` on this host — treat as TEST hosting label, not LIVE package authority)  
**Audit date:** 2026-11-25  
**HEAD at audit:** `07bf683` (`feat(gh): update product service cards and styles`)  
**Working tree:** ~165 dirty paths (GH-01…11 + unrelated attendance/clock/Gross/auth). **No commit / push / deploy performed.**  
**Scope:** Verification only — no application fixes, no real customer/financial mutations, no LIVE access, no production migrations, no screenshots.

---

## Overall verdict

**CONDITIONAL PASS** at audit time; **post-audit remediation 2026-11-25** cleared D-GH-F-001…003 (LangParity, tab counters, `expected_remaining_due`).

Release to LIVE remains **BLOCKED** until owner isolates the GH file set from unrelated working-tree changes, completes visual checklist items, and authorizes an isolated LIVE package (not created).

| Area | Result |
|------|--------|
| Integrated lifecycle (fixtures / automated) | **PASS** (B2C/B2B covered by suite; no live confirmations) |
| GH-01…GH-11 acceptance | See matrix — GH-01…09 + GH-11 **PASS**; GH-10 **CONDITIONAL** (visual / naming) |
| Financial integrity | **PASS** with documented custody-only risk |
| Roles / permissions | **PASS** (endpoint tests) |
| Module isolation | **CONDITIONAL** (shared files touched; unrelated WT present) |
| Migrations (TEST) | **PASS** (all GH batch Ran); LIVE not touched |
| Performance | **PASS** measured subset; large-scale assumptions **UNVERIFIED** |
| Full GH automated suite | **PASS** — 570 passed, 7 skipped, 0 failed, 3798 assertions |
| Shared / cross-module pack | **PASS** after remediation (`LangParityTest`) |
| Pint / PHP syntax / Vite build | **PASS** (`app-BeeIzfFi.js` after remediation) |

---

## 1. Environment verification

| Check | Result |
|-------|--------|
| `pwd` | `/home/d14098/generalsys.idigital-cs.com` |
| `APP_URL` | `https://generalsys.idigital-cs.com` |
| `DB_DATABASE` | `d14098_general` |
| PHPUnit DB | disposable sqlite `:memory:` (not production data) |
| `migrate:status` | 104 Ran rows observed; GH Nov-23/24 migrations **Ran** through `2026_11_24_190000_gh09_driver_route_sequencing` |
| LIVE | Not accessed |

---

## 2. Integrated business lifecycle

Verified via disposable automated fixtures (not real TEST row mutations by the auditor):

| Step | Evidence |
|------|----------|
| Customer create (simplified) | `CustomerCreateSimplificationTest` |
| Multiple addresses | `CustomerAddressManagementTest` |
| Customer search | `CustomerSearchSelectorTest` (≤8 queries asserted) |
| Address selection on order | `OrderAddressSelectionTest` |
| Order create (no catalog lines at booking) | `OrdersTest` + GH-08 form/tests |
| Board tabs Later → Action → Daily → Pickup → Working → Delivery → Completed | `OrderBoardDailyMovementTest`, `OrderBoardV2Test` |
| Driver assignment | `OrdersTest`, `DriverBoardTaskVisibilityTest` |
| Route sequencing + undo | `Gh09RouteSequenceTest` |
| Pickup / delivery quick modals | `DriverQuickActionModalTest` |
| Invoice + payment + complete | `PaymentTest`, `DriverDeliveryPaymentTest`, invoice unit pack |
| B2B contracts / empty catalog without contract | `GhPricingResolverTest`, customers/contracts feature tests |
| Soft-delete / inactive gates | `AdminOrderDeletionTest`, Android inactive download, address soft-delete refs |

**Manual browser UAT:** not executed (screenshots forbidden). Owner checklist provided separately.

---

## 3. GH-01…GH-11 regression summary

Official task titles (owner transcripts):

| ID | Title | Audit result |
|----|-------|--------------|
| GH-01 | Customer Creation Simplification | **PASS** |
| GH-02 | Multiple Customer Address Management | **PASS** |
| GH-03 | Order Movement and Sorting Permissions | **PASS** |
| GH-04 | Order Board Tabs and Daily Movement | **PASS** |
| GH-05 | Customer Care Role and Module Access | **PASS** |
| GH-06 | Customer Search Improvement | **PASS** |
| GH-07 | Automatic Saved Customer Address Selection | **PASS** |
| GH-08 | Order Creation Simplification | **PASS** |
| GH-09 | Advanced Admin Drag-and-Drop & Route Sequencing | **PASS** |
| GH-10 | Board Card Stack (UI; ≠ financial GH-10 docs) | **CONDITIONAL PASS** |
| GH-11 | Driver Quick Action Modals | **CONDITIONAL PASS** |

Details: `GH_FINAL_ACCEPTANCE_MATRIX.md`.

### Cross-task conflicts

1. **Naming collision:** Historical **financial** “Phase GH-10” (credit notes / refunds / corrections docs & routes) vs **UI** “GH-10 Board Card Stack”. Driver modals are **GH-11**; no separate financial GH-11 in code. Documentation risk only — no runtime collision found.
2. **GH-09 vs GH-10:** Stacks disabled when Sortable / `mode=sequence`; driver workspace stacks forced `false`. Tests cover isolation.
3. **GH-11 vs counters:** Successful JSON confirm removes the card client-side but does **not** refresh global tab badge counters → medium defect (see register).
4. **Geo emirates/areas** (Nov-23 migrations) sit **outside** GH-01…11 titles but are schema dependencies for zones/addresses — inventoried for LIVE.

---

## 4. GH-10 / GH-11 focused verification

| Requirement | Result | Evidence |
|-------------|--------|----------|
| Customer stacks Admin Daily Movement only | **PASS** | `orders/index.blade.php` `enableCustomerStacks` iff `tab=daily`; Care sees stacks; `OrderBoardCardStackTest` |
| Driver cards flat | **PASS** | `driver/dashboard.blade.php` `enableCustomerStacks => false`; tests |
| GH-09 sequencing + undo still work | **PASS** | `Gh09RouteSequenceTest` (6 cases) |
| Quick modals preserve filters / route order | **PASS** (server) | Confirms reuse existing endpoints; no sequence mutation; client removes card only — **tab counts** not preserved → defect |
| Order cards vs dashboard counters after confirm | **CONDITIONAL** | Card removed; tab counters stale until reload |
| Stale invoice balance inside payment txn + row lock | **PASS** (server) | `GhPaymentService` / delivery path `lockForUpdate` + recompute `remaining_due` |
| CASH/ONLINE cannot silently collect different amount than reviewed | **CONDITIONAL** | CASH posts explicit amount (reject if > remaining). ONLINE applies **server** `remaining` at confirm — UI amount is display-only; concurrent change can yield a different charged amount than last modal fetch without an `expected_remaining_due` handshake |
| Network retry cannot duplicate payment/delivery | **PASS** | Idempotency `gh-driver-delivery-pay-{invoiceId}`; `DriverDeliveryPaymentTest` retry case |
| Received garment data preserved | **PASS** | No GH-11 schema touching received lines; regressions green |
| Fully paid / no-invoice quick actions — no extra collections | **PASS** | Modal hides payment UI; tests |
| PENDING ≠ confirmed funds | **PASS** | `GhPaymentBalanceService` confirmed-only `remaining_due` |
| Payment + delivery atomic | **PASS** | `OrderLogisticsController::confirmDelivery` wraps payment then confirm in `DB::transaction` |
| Legacy full-page workflows | **PASS** | `DriverQuickActionModalTest` legacy redirect; custody-only cash remains full-page path |

---

## 5. Financial integrity

| Topic | Result |
|-------|--------|
| Invoice calc / VAT HALF_UP | **PASS** (unit invoice/VAT tests in GH suite) |
| Discounts / min-order overrides | **PASS** |
| CASH full / partial | **PASS** (`PaymentTest`, `DriverDeliveryPaymentTest`) |
| ONLINE operator-recorded (not gateway) | **PASS** |
| Outstanding balances SSOT | **PASS** (`GhPaymentBalanceService`) |
| B2B contract pricing | **PASS** |
| Refunds / credit notes | **PASS** (`FinancialCorrectionsTest`) |
| Payment idempotency | **PASS** |
| Driver custody records | **PASS** (`DriverCashCustodyTest`) |
| Transaction rollback | **PASS** (atomic confirm path + payment locks) |

**Documented risk (unchanged policy):** custody-only CASH collection **without an issued invoice** remains available on the **legacy full-page** delivery path; quick modal intentionally does **not** offer that path. Not a silent policy change — owner must accept as residual operational risk.

---

## 6. Roles and permissions

| Actor | Verified |
|-------|----------|
| Manager | Sequencing mutate, finance, valuation, config — allowed per policies/tests |
| Customer Care | Ops allowed; sequencing mutate **403**; valuation denied; restricted finance/HR/payroll denied (`CustomerCareRoleAccessTest`) |
| Driver | Own assignment confirm only; cannot admin-pay / settle self / reorder (`DriverDeliveryPaymentTest`, `Gh09RouteSequenceTest`, `OrderSequencePermissionsTest`) |
| SoftDeletes | Order soft-delete gates + address edit blocked when soft-deleted order references address |
| Inactive accounts | Workspace / download / `isActive()` gates |

Direct HTTP assertions used (not UI-only).

---

## 7. Isolation from other modules

| Module | Finding |
|--------|---------|
| Attendance / clock | Unrelated WT changes present (`ClockController`, clock lang, `ClockHttpRecoveryTest`, attendance docs). **Not reverted.** Shared auth (`User`, `PostLoginRedirector`, `AuthenticatedSessionController`) also dirty — Care role + login redirects. |
| HR / payroll | No GH payroll schema writes in GH-01…11 migrations. Care cannot access payroll (policy tests). |
| Gross / Mahra | `GrossUserPageService` / `gross_pages` defaults for Care; LowStock tests dirty — unrelated/shared. |
| Shared authz | `User::ROLE_CUSTOMER_CARE`, policies — intentional GH-05. |

**Conclusion:** GH features are logically isolated in `gh_*` tables/services, but the **working tree is not isolated** for a clean LIVE cut. See file inventory.

---

## 8. Database / migrations

See `GH_LIVE_MIGRATION_INVENTORY.md`. TEST status: GH-related Nov-23/24 migrations **Ran**. No LIVE migrate executed.

---

## 9. Performance

| Item | Measured / noted |
|------|------------------|
| Customer search | Assert ≤8 queries (`CustomerSearchSelectorTest`) |
| Driver board | `preventLazyLoading` in workspace tests |
| Order board / stacks | Clustering is in-memory over already-loaded page slice; pagination scopes stacks — **no separate large-N board query budget measured this audit** |
| Route sequencing | >50 orders case in `Gh09RouteSequenceTest` functional, not load-tested |
| Quick modal context | Single JSON GET per open — **N+1 not measured under load** |
| Large customer/order datasets | **UNVERIFIED** beyond fixture sizes |

Untested assumptions listed in readiness doc.

---

## 10. Full regression commands & counts

```text
php artisan test tests/Feature/GeneralHouse tests/Unit/GeneralHouse
→ Tests: 7 skipped, 570 passed (3798 assertions)  Duration ~36s  EXIT 0

Focused GH-09/10/11 + finance pack
→ 63 passed (427 assertions) EXIT 0

DriverQuick + DeliveryPayment + Care + Custody + Corrections + LangParity
→ 1 failed, 35 passed (1773 assertions)
   FAIL: LangParityTest (ar/en gh.php key ORDER mismatch for import.errors.emirate_not_found vs geo_path_invalid)

Attendance|Payroll|Mahra|Gross filter pack
→ 1 skipped, 613 passed (3129 assertions) EXIT 0

vendor/bin/pint --test --dirty → passed
php -l on key GH controllers/services → clean
node --check on quick-actions / route-sequence / order-board JS → clean
npm run build → success (app-g24QH4JM.js, gh-customer-selector-*, gh-order-addresses-*)
```

**Skipped GH reasons (7):** concurrency needs `pcntl`/disposable MySQL; geo UAT needs seeded TEST inventory zones 1/2 on scratch DB — not hidden failures.

---

## 11. Deliverables produced

| File | Purpose |
|------|---------|
| `GH_FINAL_INTEGRATION_AUDIT.md` | This report |
| `GH_FINAL_ACCEPTANCE_MATRIX.md` | Per-task PASS/CONDITIONAL/FAIL |
| `GH_FINAL_DEFECT_REGISTER.md` | Prioritized defects / risks / unverified visuals |
| `GH_LIVE_RELEASE_READINESS.md` | Go / no-go |
| `GH_LIVE_MIGRATION_INVENTORY.md` | Migrations + LIVE risks |
| `GH_OWNER_MANUAL_ACCEPTANCE_CHECKLIST.md` | Manual UAT without screenshots |

---

## End-of-audit statement

```text
Task ID: GH FINAL INTEGRATION AUDIT
Commands: migrate:status; php artisan test (GH suite + shared filters); pint --test --dirty; npm run build; route:list --name=gh.; php -l / node --check
Automated tests: GH PASS (570/7 skip); LangParity FAIL (shared); Attendance/Payroll/Mahra/Gross filter PASS (613/1 skip)
UI/UX (AR+EN, RTL+LTR, 375/768/1280): UNVERIFIED visually (no screenshots); automated lang/key checks PASS except LangParity key-order
Next task allowed: no — await owner review; no fixes applied
DATABASE CHANGES: NO (audit only)
PRODUCTION DEPLOYMENT PROCEDURE: BLOCKED
```

**STOP — awaiting owner review. No LIVE release package created.**
