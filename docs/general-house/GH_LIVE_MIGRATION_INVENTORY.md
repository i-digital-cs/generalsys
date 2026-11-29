# General House — LIVE Migration Inventory (GH-era)

**Audit date:** 2026-11-25  
**TEST DB:** `d14098_general` — status inspected via `php artisan migrate:status`  
**LIVE:** **Not accessed. No migrations run against LIVE.**

---

## A. Migrations introduced / required for GH-01…11 era (Nov 2026)

These are the forward migrations associated with geo hierarchy, Customer Care, and GH-09 sequencing that underpin the GH-01…11 feature set on TEST.

| # | Filename | Purpose | Schema deps | Backfill / seed | TEST status |
|---|----------|---------|-------------|-----------------|-------------|
| 1 | `2026_11_23_141200_create_gh_emirates_table.php` | `gh_emirates` | None (new) | None | **Ran** |
| 2 | `2026_11_23_141210_add_emirate_id_to_gh_zones_table.php` | Nullable FK column on `gh_zones` | Requires (1) | None | **Ran** |
| 3 | `2026_11_23_141220_seed_uae_emirates_and_map_test_zones.php` | Seed emirates; map TEST zones | (1)(2) | **Seed** — environment-specific zone mapping | **Ran** |
| 4 | `2026_11_23_141230_require_emirate_id_on_gh_zones.php` | NOT NULL `emirate_id` | All zones must be mapped | Fails if unmapped zones | **Ran** |
| 5 | `2026_11_23_150200_create_gh_geo_areas_table.php` | `gh_geo_areas` | Emirates | None | **Ran** |
| 6 | `2026_11_23_150210_seed_gh_geo_areas_from_emirates_and_zones.php` | Seed areas from existing zones | (5) + zones | **Seed/backfill** | **Ran** |
| 7 | `2026_11_23_150220_add_geo_area_id_to_gh_zones_table.php` | Zone → area FK | (5)(6) | Expect areas exist | **Ran** |
| 8 | `2026_11_23_152000_make_gh_zones_emirate_id_nullable.php` | Soften emirate requirement (geo-area SSOT path) | (4) prior | Compatibility | **Ran** |
| 9 | `2026_11_24_140000_users_add_customer_care_role.php` | Add `CUSTOMER_CARE` to `users.role` ENUM | MySQL ENUM alter | No row backfill | **Ran** |
| 10 | `2026_11_24_190000_gh09_driver_route_sequencing.php` | Route sequence / group / revision / undo tables | Orders + drivers | No historical sequence backfill (new ops) | **Ran** |

### Same-era adjacent (confirm on LIVE before assuming present)

| Filename | Notes | TEST |
|----------|-------|------|
| `2026_11_23_120000_create_gh_category_treatment_table.php` | Catalog treatment mapping | **Ran** |
| `2026_11_23_131900_seed_approved_gh_category_treatment_mappings.php` | Approved seed | **Ran** |
| `2026_11_23_165000_add_notifications_notifiable_unread_index.php` | **Shared** notifications index — not GH-only | **Ran** |

### Earlier GH foundation (pre–GH-01 series; already on TEST)

If LIVE lags older GH phases, those must be inventoried separately from a full GH bootstrap. Examples already **Ran** on TEST include `create_gh_catalog_tables`, customers/zones/contracts, orders, logistics, invoices, payments, financial corrections, driver cash custody, soft-delete orders, etc. **Do not re-run.** Compare `migrate:status` on LIVE under owner control.

---

## B. Schema dependencies (order matters)

```text
gh_emirates
  → gh_zones.emirate_id (+ seed/map)
  → require emirate_id (then later nullable again)
gh_geo_areas (+ seed from zones)
  → gh_zones.geo_area_id
users.role ENUM += CUSTOMER_CARE
gh09 sequencing tables (independent of geo; depends on gh_orders / users)
```

**Application code** for GH-06/07/09/10/11 assumes Care role enum value and GH-09 tables exist. Geo UI assumes emirates/areas tables.

---

## C. Existing data compatibility (LIVE risks)

| Topic | Risk | Mitigation |
|-------|------|------------|
| Zone → emirate seed | Seed migration may target **TEST zone IDs/names** | Rehearse on scratch clone of LIVE; adjust or replace seed with LIVE-safe mapping before force migrate |
| Require `emirate_id` | Migration **fails** if any zone unmapped | Map all LIVE zones first; or apply compatible forward fix on clone |
| Geo area seed | Duplicates if re-run poorly | Migrations should be idempotent; verify before LIVE |
| `CUSTOMER_CARE` ENUM | MySQL ENUM rebuild — brief lock risk | Maintenance window; backup; verify no invalid role strings |
| GH-09 tables | Additive empty tables | Low risk; no rewrite of order geography |
| Soft-deleted / historical orders | Unaffected by GH-09 | Confirm FKs use soft-delete-aware queries (already in app) |
| Financial rows | **No** GH-01…11 migration rewrites invoices/payments | Do not run financial “repair” SQL in this cut |

---

## D. Backfill requirements

| Migration | Backfill? |
|-----------|-----------|
| Emirates / areas seeds | **Yes** — data seeds; LIVE mapping must be validated |
| Care role | **No** row backfill (role available for new/updated users) |
| GH-09 sequencing | **No** — sequences start empty; managers set routes after deploy |
| Board stacks / quick modals | **None** (no schema) |

---

## E. Rollback limitations

| Change | Rollback |
|--------|----------|
| ENUM `CUSTOMER_CARE` | Down migration must rewrite ENUM without Care; **fails** if any user still has role |
| Emirates / areas / zone FKs | Dropping requires clearing FKs; irreversible if LIVE already depends on UI |
| GH-09 tables | Drop tables loses sequence/undo history |
| Seeds | Not cleanly “unseedable” without targeted deletes |

**Policy:** Prefer forward-fix migrations; never `migrate:rollback` on LIVE without owner + backup.

---

## F. Potential LIVE migration risks (checklist)

- [ ] LIVE `migrate:status` reviewed by owner (not done in this audit)  
- [ ] Full DB backup taken  
- [ ] Scratch clone rehearsal of migrations 1–10 above  
- [ ] All LIVE zones mappable to emirates/areas  
- [ ] No reliance on TEST-only zone IDs in seed  
- [ ] Care ENUM applied in maintenance window  
- [ ] Application code + `public/build` deployed in same release window as migrations  
- [ ] Post-migrate smoke: login Manager / Care / Driver; board; sequence mode; create customer/order  
- [ ] No payroll/attendance migrations bundled accidentally  

---

## G. GH-01…11 tasks with **no** new migrations

| Tasks | Schema |
|-------|--------|
| GH-01, GH-02, GH-03, GH-04, GH-06, GH-07, GH-08, GH-10, GH-11 | Code/UI only on existing tables |
| GH-05 | Migration #9 only |
| GH-09 | Migration #10 only |
| Geo support | Migrations #1–8 |

---

## H. Acceptance gate (audit)

```text
DATABASE CHANGES: NO (audit only; TEST already migrated)
SCHEMA MIGRATIONS CREATED: YES (prior implementation phases; inventoried)
DATA MIGRATION OR BACKFILL: YES (emirates/areas seeds — LIVE-sensitive)
PRODUCTION DEPLOYMENT PROCEDURE: BLOCKED (no LIVE package; owner approval required)
HARDCODED ID SAFETY: FAILED for blind LIVE seed reuse — VERIFY zone mapping per environment
DATABASE MIGRATION POLICY: PASS (forward-only inventory; LIVE not touched)
```
