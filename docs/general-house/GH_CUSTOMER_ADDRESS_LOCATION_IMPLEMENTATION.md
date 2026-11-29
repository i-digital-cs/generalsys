# General House — Customer Address GPS & Maps Implementation (TEST)

**Date:** 2026-11-29  
**Environment:** TEST only  
**Status:** Implemented and verified — awaiting owner acceptance  
**Constraints:** No LIVE · no commit/push/deploy · no screenshots · **no migrations** (reused existing `latitude`/`longitude`) · no paid APIs

Based on: `docs/general-house/GH_CUSTOMER_ADDRESS_LOCATION_AUDIT.md`

---

## Summary

Staff can save optional GPS coordinates on customer addresses via map pin, Google Maps link paste (incl. short links), or browser GPS. Drivers open exact coordinates only; plain-text Maps search fallback (e.g. `query=656516`) is removed. Referenced addresses keep text/zone locked but allow a coords-only update with structured audit logging.

---

## Changed files

### Backend

| File | Role |
|---|---|
| `app/Support/GeneralHouse/GhMapsUrl.php` | Shared search/directions URL builders |
| `app/Support/GeneralHouse/ValidatesGhCoordinates.php` | Shared lat/lng validation trait |
| `app/Services/GeneralHouse/Customers/GhMapsLinkParser.php` | Parse coordinate-bearing Maps URLs |
| `app/Services/GeneralHouse/Customers/GhMapsShortLinkResolver.php` | SSRF-safe short-link redirect resolve |
| `app/Services/GeneralHouse/Customers/GhCustomerAddressService.php` | `pairCoords`, `updateLocationOnly` + Log audit; cards expose `has_location` |
| `app/Services/GeneralHouse/Customers/GhCustomerService.php` | Pass coords on customer create |
| `app/Services/GeneralHouse/Orders/GhOrderBoardService.php` | Coord-only `maps_url` / `maps_directions_url`; no text fallback |
| `app/Http/Controllers/GeneralHouse/CustomerAddressController.php` | `updateLocation`, `resolveMapsLink` |
| `app/Http/Requests/GeneralHouse/*` | Coord rules on store/update customer, address, order; location + resolve requests |
| `routes/web.php` | `customers.addresses.location`, `maps.resolve-link` |
| `config/general_house.php` | `maps.*` tile URL, UAE default viewport, timeouts |

### Frontend

| File | Role |
|---|---|
| `resources/js/pages/gh-location-picker.js` | Leaflet lazy map + paste + GPS |
| `resources/js/pages/gh-order-addresses.js` | Persist coords on AJAX address create; location badges |
| `resources/views/gh/partials/location-picker.blade.php` | Reusable picker UI |
| `resources/views/gh/customers/form.blade.php` | Create customer picker |
| `resources/views/gh/customers/show.blade.php` | Create/edit pickers + location-only modal |
| `resources/views/gh/orders/form.blade.php` | Inline new-address picker |
| `resources/views/gh/partials/order-card.blade.php` | Maps / directions / missing badge |
| `resources/views/gh/driver/partials/address-block.blade.php` | Shared URL helpers + missing indicator |
| `resources/scss/_general-house.scss` | Compact picker + missing badge styles |
| `vite.config.js` / `package.json` | Leaflet dependency + entry |

### Lang / tests / docs

| File | Role |
|---|---|
| `lang/en/gh.php`, `lang/ar/gh.php` | Location strings + errors + flash |
| `tests/Unit/GeneralHouse/GhMapsLinkParserTest.php` | URL parse + short-link security |
| `tests/Feature/GeneralHouse/GhCustomerAddressLocationTest.php` | Persistence, auth, driver URLs, audit |
| `docs/general-house/GH_CUSTOMER_ADDRESS_LOCATION_IMPLEMENTATION.md` | This report |

---

## Permissions

| Actor | Create/edit address + coords | Location-only on referenced address | Resolve Maps link | Driver Open in Maps |
|---|---|---|---|---|
| Manager | Yes (`mayOperate`) | Yes | Yes | N/A (admin board) |
| Customer Care + Service module | Yes | Yes | Yes | N/A |
| Driver | **No** (403) | **No** (403) | **No** (403) | Open when coords exist |

Cross-customer location updates return **404**.

---

## Supported Maps URL formats

| Format | Example | Result |
|---|---|---|
| `@lat,lng` path | `.../maps/@25.2048,55.2708,17z` | Extracted |
| `query=` / `q=` / `destination=` coord pair | `.../search/?api=1&query=25.2,55.2` | Extracted |
| `!3dLAT!4dLNG` | place data blob | Preferred when present |
| Short links | `maps.app.goo.gl/...`, `goo.gl`, `g.co` | Redirect resolve then parse |
| Place-name / numeric text only | `query=656516`, `query=Dubai+Marina` | **Rejected** — pin manually |

---

## Security protections (short-link resolver)

- Allowlisted hosts only (Google Maps / shortener domains).
- No automatic redirect following beyond max hops (config, default 5).
- Timeout (config, default 5s).
- Redirect `Location` re-validated against allowlist each hop.
- Private/reserved IP literals blocked (`127.0.0.1`, RFC1918, etc.).
- Non-80/443 ports denied.
- Does not geocode ambiguous text.

---

## Driver navigation

When coords exist:

- Open: `https://www.google.com/maps/search/?api=1&query=LAT,LNG`
- Directions (optional): `https://www.google.com/maps/dir/?api=1&destination=LAT,LNG`

When missing:

- No Maps URL generated.
- Compact **Location not specified** indicator.
- Textual address remains visible.

Shared helper: `GhMapsUrl`.

---

## External dependencies

| Dependency | Purpose | Cost |
|---|---|---|
| **Leaflet** (npm) | Interactive map | Free (MIT) |
| **OpenStreetMap** tiles (configurable URL) | Basemap | Free — attribution shown; no bulk prefetch; lazy load on “Show map” |
| Google Maps **consumer** deep links | Driver open/directions | Free — **no** Maps Platform API key |

---

## Audit logging

Location-only updates write structured application log:

```text
gh.customer_address.location_updated
context: address_id, customer_id, actor_id, occurred_at, before{lat,lng}, after{lat,lng}, referenced_by_orders
```

No new DB table (migration avoided). Dedicated audit table remains optional for a future owner-approved migration.

---

## Test results

```text
php artisan test --filter='GhMapsLinkParserTest|GhCustomerAddressLocationTest|LangParity'
→ 18 passed (incl. LangParity)

php artisan test --filter='Gh10NonConsecutive|Gh09Gh10|OrderBoardCardStack|OrderBoardV2|DriverQuick|Gh09V2'
→ green (GH-09/GH-10 + board + quick actions preserved)

vendor/bin/pint --dirty → fixed/passed
npm run build → passed
```

Disposable `RefreshDatabase` only — persistent TEST DB not reset.

---

## Active TEST assets

| Asset | HTTP |
|---|---|
| `assets/app-BXvWc-Rv.js` | 200 |
| `assets/gh-location-picker-QdZOPrL7.js` | 200 |
| `assets/leaflet-src-7ah4FPQk.js` (lazy chunk) | 200 |
| `assets/app-CerpUD0B.css` / `app-_oRSNJR2.css` | 200 |

Hard-refresh after deploy to this TEST build.

---

## Remaining limitations

1. Coordinates remain **optional** — many existing addresses still lack pins until staff set them (incl. address id 4 / `656516` via location-only action).  
2. No reverse geocoding / place-name search (by design — free stack).  
3. Single `address_id` per order (pickup = delivery location) unchanged.  
4. Audit is log-based until a dedicated table is approved.  
5. OSM tile policy: staff-only, on-demand; scale via `GH_MAPS_TILE_URL` if needed.

---

## Manual acceptance checklist (owner)

- [ ] Customer create: place pin / paste Maps link / GPS → save → coords visible on show.  
- [ ] Add address / edit unlocked address: same picker.  
- [ ] Order create: inline new address saves coords; cards show location badge.  
- [ ] Referenced address: text edit still blocked; **Update location** works; orders navigate to new pin.  
- [ ] Driver card with coords: Open in Maps + Directions work; without coords: “Location not specified”, no `query=656516`.  
- [ ] AR RTL + EN LTR; mobile picker usable.  
- [ ] Customer Care (Service) can set location; Driver cannot.  
- [ ] GH-09 sequence + GH-10 grouping still look correct.

---

## End-of-step

```text
Task: GH customer address GPS & Maps
Automated tests: PASS
DATABASE CHANGES: NO (columns reused)
UI/UX: implemented — owner visual UAT required
Next: owner acceptance — no LIVE
```

**STOP** — awaiting owner acceptance before LIVE release.
