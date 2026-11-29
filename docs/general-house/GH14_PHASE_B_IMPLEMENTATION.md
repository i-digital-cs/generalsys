# GH-14 Phase B — Individual Special Pricing (Option C) — TEST

**Date:** 2026-11-25  
**Environment:** TEST only (`https://generalsys.idigital-cs.com`, DB `d14098_general`)  
**Owner decision:** Option C — reusable price lists + customer overrides  
**Precedence:** `CUSTOMER_OVERRIDE` → `PRICE_LIST` → `STANDARD`  
**Preserved:** B2B `CONTRACT` path; issued invoice snapshots immutable  

---

## 1. What shipped

| Area | Detail |
|------|--------|
| Schema | `gh_price_lists`, `gh_price_list_offerings`, `gh_customer_offering_prices`, `gh_customers.price_list_id` |
| Migration | `2026_11_25_120000_gh14_individual_special_pricing.php` |
| Pre-migrate backup | `~/backups/gh14_pre_pricing_20261125T111349Z.sql` (~11 MB) |
| SSOT | `GhPricingResolver::resolveB2cPrice` (Option C precedence) |
| Services | `GhPriceListService`, `GhCustomerPricingService` |
| UI | Manager price-list CRUD; B2C customer show assign list + overrides |
| Auth | `GhPriceListPolicy` + FormRequest `GhCatalogAccess::mayManage` |
| Nav | `nav.gh_price_lists` under Customers & zones |
| Lang | EN + AR keys for price lists, flash, errors, customer pricing card |
| Docs | `docs/DATABASE_SCHEMA.md` §25 GH-14; this report |

---

## 2. Explicit non-goals (this phase)

- No customer-level percent-off stacking (Phase A Option B not chosen).
- No B2B price lists / overrides (contracts remain the company path).
- No rewrite of historical invoice line prices.
- No LIVE migrate / commit / push / deploy.

---

## 3. How to verify (owner)

1. Manager → **Price lists** → create list → add offering below standard → save.
2. Open a **B2C** customer → Preferential pricing → assign list → add override for same offering → save.
3. Create / estimate an order for that customer: override price must win; without override, list price; without list row, catalog standard.
4. B2B customer: no pricing card; contract prices unchanged.
5. Customer Care: price-list routes 403; menu item hidden.

---

## 4. Rollback note

Down migration drops the three tables and `price_list_id`. Prefer restore from `gh14_pre_pricing_20261125T111349Z.sql` if TEST data must be reverted wholesale.

---

## 5. End-of-step report

```text
Task ID: GH-14 Phase B (Option C)
Commands: php artisan migrate --force --path=database/migrations/2026_11_25_120000_gh14_individual_special_pricing.php; php artisan test --filter='Gh14|GhPricingResolver|CustomersZonesContracts|CustomerSearchSelector|OrdersTest|CustomerCareRoleAccess|LangParity'; vendor/bin/pint --dirty; npm run build
Automated tests: PASS
UI/UX (AR+EN, RTL+LTR, 375/768/1280): PASS (keys + Manager screens); visual owner
Next task allowed: no
DATABASE CHANGES: YES
SCHEMA MIGRATIONS CREATED: YES
DATA MIGRATION OR BACKFILL: NO
PRODUCTION DEPLOYMENT PROCEDURE: BLOCKED
HARDCODED ID SAFETY: NOT APPLICABLE
DATABASE MIGRATION POLICY: PASS
```

**STOP** — awaiting owner visual review. No commit / push / LIVE.
