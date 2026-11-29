# General House — LIVE Release Readiness

**Audit date:** 2026-11-25  
**Decision:** **NO-GO for LIVE** until owner clears conditions below.  
**This audit did not create or apply a LIVE release package.**

---

## Go / No-Go

| Gate | Status |
|------|--------|
| TEST root / DB verified | **GO** |
| GH automated suite green | **GO** (570 pass / 7 skip) |
| Shared LangParity | **GO** (fixed 2026-11-25) |
| GH-01…GH-09 acceptance | **GO** |
| GH-10 Board Card Stack | **CONDITIONAL** (TEST OK; visual UNVERIFIED; naming collision) |
| GH-11 Quick modals | **GO** (counters + `expected_remaining_due` remediated; visual UAT still owner) |
| Financial integrity | **GO** (+ documented custody-only risk) |
| Roles / IDOR | **GO** |
| Working-tree isolation | **NO-GO** (mixed unrelated changes) |
| Migrations inventory documented | **GO** (apply only with owner + backup) |
| LIVE migrate executed | **N/A — not run (correct)** |
| Commit / push / deploy | **NOT DONE** (per instructions) |

**Overall: CONDITIONAL GO on TEST** — still **NO-GO for LIVE** until isolated commit/branch + owner migrate/backup approval (mixed working tree + GH-10 visual UAT + naming collision remain).

---

## Preconditions before any LIVE package

1. ~~Fix LangParity~~ **done**. ~~D-GH-F-002 / D-GH-F-003~~ **done**.  
2. Owner visual UAT for GH-10 stacks / GH-11 modal (checklist).  
3. Build an **isolated** GH commit/branch from the inventory below — exclude attendance/clock/Gross-only paths unless intentionally bundled.  
   Rebuild note: current Vite app chunk is `app-BeeIzfFi.js` (rebuilt after remediation).  
4. Owner backup + authorize `php artisan migrate --force` on LIVE for listed migrations only.  
5. Deploy built `public/build` assets that include `app-g24QH4JM.js`, `gh-customer-selector-*`, `gh-order-addresses-*`.  
6. Run owner manual checklist on LIVE smoke (non-destructive) after deploy.  
7. Do **not** ship financial policy changes or data repairs in the same cut.

---

## Exact inventory — files required for an isolated GH LIVE release

Paths relative to repo root. Includes GH-01…11 implementation, supporting geo/Care/GH-09 migrations, and shared auth touchpoints **required** for Care role. **Excludes** unrelated attendance/clock/Gross-only edits where separable.

### Migrations (additive)

- `database/migrations/2026_11_23_141200_create_gh_emirates_table.php`
- `database/migrations/2026_11_23_141210_add_emirate_id_to_gh_zones_table.php`
- `database/migrations/2026_11_23_141220_seed_uae_emirates_and_map_test_zones.php`
- `database/migrations/2026_11_23_141230_require_emirate_id_on_gh_zones.php`
- `database/migrations/2026_11_23_150200_create_gh_geo_areas_table.php`
- `database/migrations/2026_11_23_150210_seed_gh_geo_areas_from_emirates_and_zones.php`
- `database/migrations/2026_11_23_150220_add_geo_area_id_to_gh_zones_table.php`
- `database/migrations/2026_11_23_152000_make_gh_zones_emirate_id_nullable.php`
- `database/migrations/2026_11_24_140000_users_add_customer_care_role.php`
- `database/migrations/2026_11_24_190000_gh09_driver_route_sequencing.php`

*(Optional same-era GH catalog mapping if LIVE lacks it: `2026_11_23_120000_create_gh_category_treatment_table.php`, `2026_11_23_131900_seed_approved_gh_category_treatment_mappings.php` — already Ran on TEST; confirm LIVE status separately.)*

*(Notifications index `2026_11_23_165000_add_notifications_notifiable_unread_index.php` is **shared**, not GH-only — include only if owner wants that perf index in the same cut.)*

### Application — models / policies / requests / services

- `app/Models/GeneralHouse/GhEmirate.php`
- `app/Models/GeneralHouse/GhGeoArea.php`
- `app/Models/GeneralHouse/GhCustomerAddress.php` (modified)
- `app/Models/GeneralHouse/GhZone.php` (modified)
- `app/Models/User.php` (**Care role — shared**)
- `app/Policies/GeneralHouse/GhEmiratePolicy.php`
- `app/Policies/GeneralHouse/GhGeoAreaPolicy.php`
- `app/Policies/GeneralHouse/GhCustomerPolicy.php`
- `app/Policies/GeneralHouse/GhInvoicePolicy.php`
- `app/Policies/GeneralHouse/GhOrderPolicy.php`
- `app/Policies/GeneralHouse/GhPaymentPolicy.php`
- `app/Policies/ValuationSheetPolicy.php` (**Care deny — shared**)
- `app/Http/Requests/GeneralHouse/ApplyGhDriverRouteSequenceRequest.php`
- `app/Http/Requests/GeneralHouse/UndoGhDriverRouteSequenceRequest.php`
- `app/Http/Requests/GeneralHouse/SearchGhCustomersRequest.php`
- `app/Http/Requests/GeneralHouse/StoreGhEmirateRequest.php`
- `app/Http/Requests/GeneralHouse/UpdateGhEmirateRequest.php`
- `app/Http/Requests/GeneralHouse/StoreGhGeoAreaRequest.php`
- `app/Http/Requests/GeneralHouse/UpdateGhGeoAreaRequest.php`
- `app/Http/Requests/GeneralHouse/StoreGhCustomerRequest.php`
- `app/Http/Requests/GeneralHouse/UpdateGhCustomerRequest.php`
- `app/Http/Requests/GeneralHouse/StoreGhCustomerAddressRequest.php`
- `app/Http/Requests/GeneralHouse/UpdateGhCustomerAddressRequest.php`
- `app/Http/Requests/GeneralHouse/StoreGhOrderRequest.php`
- `app/Http/Requests/GeneralHouse/UpdateGhOrderRequest.php`
- `app/Http/Requests/GeneralHouse/StoreGhZoneRequest.php`
- `app/Http/Requests/GeneralHouse/UpdateGhZoneRequest.php`
- `app/Http/Requests/GeneralHouse/ReorderGhDriverListRequest.php`
- `app/Http/Requests/GeneralHouse/ReassignGhDriverRequest.php`
- `app/Http/Requests/GeneralHouse/GhInvoiceIndexRequest.php`
- Controllers under `app/Http/Controllers/GeneralHouse/` touched for customers, zones, orders, logistics, driver workspace
- Services: `GhCustomerService`, `GhCustomerAddressService`, `GhZoneService`, `GhEmirateService`, `GhGeoAreaService`, `GhOrderService`, `GhOrderBoardService`, `GhDriverListOrderService`, `GhDriverRouteSequenceService`, `GhPickupEligibilityService`, import zone/customer importers as needed
- Support: `GhOrderAccess`, `GhOrderBoardTab`, `GhCatalogAccess`, `GhServiceMenu`
- Factories: `GhEmirateFactory`, `GhGeoAreaFactory`, `GhZoneFactory`, `UserFactory` (Care)

### Routes / providers / config (shared — review carefully)

- `routes/web.php` (GH route deltas only)
- `app/Providers/AppServiceProvider.php` (if GH bindings registered)
- `config/gross_pages.php` (Care defaults — Mahra/Gross adjacent)
- `app/Services/Auth/PostLoginRedirector.php` / `AuthenticatedSessionController.php` **only if** Care login redirect is required for GH-05

### Frontend

- `resources/js/app.js` (imports for route-sequence + quick-actions + selectors)
- `resources/js/pages/gh-customer-selector.js`
- `resources/js/pages/gh-order-addresses.js`
- `resources/js/pages/gh-route-sequence.js`
- `resources/js/pages/gh-driver-quick-actions.js`
- `resources/js/pages/gh-order-board.js`
- `resources/js/pages/gh-driver-sort.js`
- `resources/scss/_general-house.scss`
- Views under `resources/views/gh/**` modified/added (customers, orders, driver, zones, partials `order-card-stack`, `order-board-sequence`, `quick-action-modal`, `serviceable-zone-select`, …)
- Built assets: `public/build/manifest.json` + hashed JS/CSS including GH chunks (rebuild at release time)
- `lang/ar/gh.php`, `lang/en/gh.php` (**after** LangParity fix)

### Tests (ship with code; not required on LIVE server)

- All new/updated `tests/Feature/GeneralHouse/*` for GH-01…11 listed in acceptance matrix
- Unit `tests/Unit/GeneralHouse/**` as touched

### Docs (recommended in package)

- `docs/general-house/ORDER_BOARD_V2.md`
- `docs/general-house/GH11_DRIVER_QUICK_ACTION_MODALS.md`
- This audit set under `docs/general-house/GH_FINAL_*.md` / readiness / migration / checklist
- `docs/DATABASE_SCHEMA.md` GH sections
- `docs/TASKS.md` progress entries (optional)

---

## Explicitly **exclude** from GH-only LIVE cut (present in WT)

Do not bundle unless owner opens a separate release:

- `app/Http/Controllers/Employee/ClockController.php`
- `app/Services/Attendance/AttendanceRequestDiagnostics.php`
- `tests/Feature/Employee/ClockHttpRecoveryTest.php`
- `docs/attendance/**`
- `lang/*/clock.php`, `lang/*/employees.php` (unless Care employee form needs them — then separate HR release)
- `resources/views/employee/clock.blade.php`
- `resources/js/pages/employee-form.js` + employee-form build chunk (Care **employee admin** may need this for GH-05 account creation UI — **owner decide**; if Care role assignment UI depends on it, include with HR note)
- `app/Services/Gross/LowStockAlertService.php` + Gross unit test (unless intentional)
- Root/public `.htaccess` / `public/fonts/.htaccess` unless Hostinger requires them independently
- `vite.config.js` only if GH chunks need it (usually leave with frontend build)

---

## Measured vs untested assumptions

**Measured**

- Full GH suite 570/7 skip green on disposable sqlite  
- Focused GH-09/10/11 + finance packs green  
- Customer search ≤8 queries  
- Vite production build succeeds  
- Pint dirty clean  

**Untested assumptions**

- LIVE MySQL data volume / index selectivity for boards  
- Concurrent multi-driver sequencing under production load  
- Visual RTL/peek/modal at mobile widths  
- Hostinger cron / queue interaction with GH-09 undo revisions  
- Exact LIVE migration lag vs TEST (must re-`migrate:status` on LIVE under owner control)

---

## Recommended release label (when authorized)

`gh-ops-01-11-test-to-live` — UI+ops GH-01…11 + geo/Care/GH-09 schema — **not** a financial-policy release; **not** attendance-405.
