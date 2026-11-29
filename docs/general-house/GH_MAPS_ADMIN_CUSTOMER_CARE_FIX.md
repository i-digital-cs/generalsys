# General House — Maps for Admin & Customer Care (TEST)

**Date:** 2026-11-29  
**Environment:** TEST only  
**Status:** Fixed and verified — awaiting owner acceptance  
**Constraints:** No LIVE · no commit/push/deploy · no screenshots · no migrations

Related: `docs/general-house/GH_CUSTOMER_ADDRESS_LOCATION_IMPLEMENTATION.md`

---

## Confirmed root cause

`resources/views/gh/partials/order-card.blade.php` gated Open in Maps with:

```blade
@if ($role === 'driver' && empty($card['read_only']))
```

Admin Daily / Pickup / Delivery boards (Manager **and** Customer Care) render cards with `role => 'admin'`, so the Maps action never appeared for staff even when `maps_url` was correctly present on the card payload from `GhOrderBoardService` / `GhMapsUrl`.

Driver workspace already showed the action. Location **management** (Leaflet picker, paste link, GPS, location-only update) was already available to Manager/Care via customer forms; the gap was **navigation visibility** on shared order cards (and staff order/customer detail surfaces).

---

## Correction

| Surface | Change |
|---|---|
| Shared order card | Maps / Directions / missing badge for **all** board roles (admin + driver) |
| Order details (`gh/orders/show`) | Open in Maps + Directions or missing badge |
| Customer address cards (`gh/customers/show`) | Open in Maps + Directions when coords exist; keep Set/Update location for authorized staff |
| Driver address block | Labels aligned to `gh.location.*` |

Still uses `GhMapsUrl` only — **no** plain-text search fallback.

---

## Changed files

- `resources/views/gh/partials/order-card.blade.php`
- `resources/views/gh/orders/show.blade.php`
- `resources/views/gh/customers/show.blade.php`
- `resources/views/gh/driver/partials/address-block.blade.php`
- `lang/en/gh.php`, `lang/ar/gh.php` (`gh.location.open_maps`, `gh.location.directions`)
- `tests/Feature/GeneralHouse/GhCustomerAddressLocationTest.php`
- `docs/general-house/GH_MAPS_ADMIN_CUSTOMER_CARE_FIX.md`

No Vite rebuild required (Blade/lang/tests only). Active TEST JS remains `app-BXvWc-Rv.js` (HTTP 200).

---

## Permission matrix

| Capability | Manager | Customer Care (+ Service) | Driver |
|---|---|---|---|
| See Open in Maps on Daily / Pickup / Delivery cards | Yes | Yes | Yes |
| See Open in Maps on order details | Yes | Yes | Via driver workspace |
| See Open in Maps on customer address cards | Yes | Yes | No (no customer CRUD) |
| Add / edit coords (picker, paste, GPS) | Yes | Yes | No |
| Location-only update on referenced addresses | Yes | Yes | No (403) |
| Cross-customer location update | Blocked (404) | Blocked (404) | Blocked |
| Modify saved coords | Yes (authorized) | Yes (authorized) | **Read-only navigation only** |

Unrelated role permissions unchanged.

---

## Test results

```text
php artisan test --filter='GhCustomerAddressLocationTest'
→ 10 passed (includes admin + Customer Care board/show/customer Maps visibility)

php artisan test --filter='LangParity|Gh10NonConsecutive|OrderBoardV2'
→ PASS

vendor/bin/pint --dirty → passed
```

Covered: valid coords URL on admin/care boards; missing badge; no `query=656516`; order show + customer show Maps; prior driver/auth/location-only cases.

---

## End-of-step

```text
Task: GH Maps Admin / Customer Care visibility fix
Automated tests: PASS
DATABASE CHANGES: NO
Next: owner acceptance — no LIVE
```

**STOP** — awaiting owner acceptance before LIVE release.
