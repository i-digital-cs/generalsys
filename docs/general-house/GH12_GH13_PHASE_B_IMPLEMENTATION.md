# GH-12 & GH-13 — Phase B Implementation (TEST)

**Date:** 2026-11-25  
**Environment:** TEST only — `https://generalsys.idigital-cs.com`  
**Scope:** Customer searchable dropdown browse + type filters; B2B discoverability.  
**Not done:** LIVE, migrations, GH-14, commit/push, real data mutations, financial policy changes.

---

## Summary

| Item | Result |
|------|--------|
| Empty-query browse (≤25 ACTIVE) | Implemented client + `searchSelector` |
| Focus/click opens dropdown | Implemented |
| All / Individuals / Companies filter | Implemented (default All; applies to browse + search) |
| Full-dataset typed search | Preserved (`applyTextSearch`) |
| B2C + B2B; no phone required | Verified + tested |
| Individual / Company labels | EN renamed; AR already أفراد/شركات |
| Stale AJAX guard | Sequence + AbortController preserved |
| B2B contract / address / create | Unchanged policies; regression tests PASS |
| Migrations | **None** |

---

## Root causes addressed

1. **GH-12:** JS and `searchSelector` short-circuited empty `q` → no initial list.  
2. **GH-13:** Not an API type exclusion — discoverability after typeahead; browse + Company filter restores company selection (including empty phone).

---

## Files changed

| File | Change |
|------|--------|
| `app/Services/GeneralHouse/Customers/GhCustomerService.php` | Empty browse; optional type; stable `orderBy name_ar, id` |
| `app/Http/Requests/GeneralHouse/SearchGhCustomersRequest.php` | `type` validation |
| `app/Http/Controllers/GeneralHouse/CustomerController.php` | Pass `type` into service |
| `resources/js/pages/gh-customer-selector.js` | Focus/click browse; filters; keyboard; panel UI |
| `resources/views/gh/orders/form.blade.php` | Filter panel + i18n |
| `lang/en/gh.php` | Individual/Company + filter strings |
| `lang/ar/gh.php` | Matching filter keys |
| `tests/Feature/GeneralHouse/CustomerSearchSelectorTest.php` | Expanded GH-12/13 coverage |
| `public/build/*` | Vite rebuild |

---

## Behavior

- `GET gh.customers.search` with empty/`omitted` `q` → up to `limit` (default 25) ACTIVE customers.  
- `type=all|B2C|B2B` filters browse and search.  
- Non-empty `q` searches name/phone/email/tax/addresses across the eligible ACTIVE set (then limit).  
- Dropdown panel: type filter chips + result list; badges Individual (success) / Company (info).  
- Selecting a row still redirects `orders.create?customer_id=` (GH-07 addresses unchanged).  
- New-on-form customer remains B2C-only; B2B still requires pre-created customer + active contract.

---

## Verification

```text
Task ID: GH-12/GH-13 Phase B
Commands:
  php artisan test --filter='CustomerSearchSelectorTest|OrderAddressSelectionTest|OrdersTest::test_b2b_order_can_be_created|OrdersTest::test_order_can_be_created_without|LangParityTest'
  vendor/bin/pint --dirty
  npm run build
  php -l (touched PHP); node --check gh-customer-selector.js
Automated tests: PASS (18 passed in that pack)
UI/UX (AR+EN keys, filter labels, RTL assert on create): PASS (automated); visual breakpoints owner
DATABASE CHANGES: NO
Next task allowed: yes (owner) — GH-14 still blocked; no LIVE
```

---

## STOP

Awaiting owner review. No commit / push / deploy / LIVE.
