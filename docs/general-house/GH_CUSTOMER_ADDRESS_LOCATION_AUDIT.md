# General House — Customer Address GPS & Google Maps Audit

**Date:** 2026-11-29  
**Environment:** TEST only (read-only)  
**Status:** Audit complete — **awaiting owner approval before any implementation**  
**Constraints honored:** No LIVE changes · no commits/pushes/deployments · no screenshots · no database modifications

---

## 1. Executive summary

| Item | Finding |
|---|---|
| Reported URL | `https://www.google.com/maps/search/?api=1&query=656516` |
| Root cause | Driver Daily “Open in Maps” falls back to **plain address text search**. The linked customer address has **no latitude/longitude**, and its stored “full address” text is literally **`656516`**. |
| Schema | `gh_customer_addresses.latitude` / `longitude` **already exist** (`DECIMAL(10,7) NULL`). |
| UI gap | Admin / Customer Care forms never collect coordinates, map links, or map pins. |
| TEST data | **5/5** addresses have `latitude = longitude = NULL` (100% unverified). Address id **4** = directions/street `656516` (orders **GH-ORD-000006**, **GH-ORD-000008**). |

**Conclusion:** This is not a Google Maps outage. The system opens a text search on a non-geocodable token because verified coordinates were never captured.

---

## 2. Current implementation

### 2.1 Database fields (`gh_customer_addresses`)

Documented in `docs/DATABASE_SCHEMA.md` and confirmed on TEST:

| Column | Type | Purpose today |
|---|---|---|
| `label` | VARCHAR(80) | Address nickname |
| `building` / `street` / `area` | nullable | Legacy structured fields |
| `directions` | VARCHAR(500) NULL | Preferred “full address” text |
| **`latitude`** | **DECIMAL(10,7) NULL** | **Exists; unused by UI** |
| **`longitude`** | **DECIMAL(10,7) NULL** | **Exists; unused by UI** |
| `zone_id` | FK → `gh_zones` | Service zone (ops/pricing), **not** GPS |
| `is_default` / `default_for_customer_id` | default flag | |

**Not present:** Google Maps URL column, Place ID, `location_source`, `location_verified_at`.

Related but **different** concept: `gh_geo_areas` / zone `geo_path` — administrative geography tree (Emirate/area hierarchy), **not** a pin for the driver.

### 2.2 Model / service layer

| File | Behavior |
|---|---|
| `app/Models/GeneralHouse/GhCustomerAddress.php` | Fillable + casts for `latitude`/`longitude`. `fullAddressText()` prefers `directions`, else `building, street, area`. |
| `app/Services/GeneralHouse/Customers/GhCustomerAddressService.php` | `create`/`update` **can** persist coords via `nullableCoord()`. Profile forms send `full_address` only → stored into `directions` (+ truncated into `street`). |
| Form requests | `Store/UpdateGhCustomerAddressRequest`, `StoreGhCustomerRequest`, order `new_address.*` — **no** `latitude`/`longitude` validation rules. |
| Import | `CustomerImporter` address fields exclude lat/lng. |

### 2.3 “Open in Maps” URL generation (driver)

**A. Order board card (Driver Daily Movement) — path that produced the report**

```1217:1227:app/Services/GeneralHouse/Orders/GhOrderBoardService.php
    private function mapsUrl(string $addressLine, mixed $lat, mixed $lng): ?string
    {
        if ($lat !== null && $lng !== null && $lat !== '' && $lng !== '') {
            return 'https://www.google.com/maps/search/?api=1&query='.urlencode($lat.','.$lng);
        }
        // ...
        return 'https://www.google.com/maps/search/?api=1&query='.urlencode($addressLine);
    }
```

- Prefer coords → `maps/search/?api=1&query=lat,lng`.
- Else fall back to **`fullAddressText()`** (or label) as the query.
- Blade: `resources/views/gh/partials/order-card.blade.php` (driver + not read-only).

**B. Driver workspace location card (task detail)**

```3:6:resources/views/gh/driver/partials/address-block.blade.php
    if ($addr && $addr->latitude !== null && $addr->longitude !== null) {
        $mapsUrl = 'https://www.google.com/maps/dir/?api=1&destination='.urlencode($addr->latitude.','.$addr->longitude);
    }
```

- Button **only** when coords exist (directions URL).
- No text-search fallback → safer, but hides maps when unverified.

**Confirmed mechanism for the owner URL:** board path **B-fallback** with `addressLine = "656516"` and null coords → `query=656516`.

### 2.4 Location entry points today

| Entry point | Who | What can be entered | GPS? |
|---|---|---|---|
| Customer create (`gh/customers/form.blade.php`) | Manager + Customer Care (`GhCatalogAccess::mayOperate`) | Zone, label, **full_address** textarea | No |
| Customer show — add/edit address modals (`gh/customers/show.blade.php`) | Same | Zone, label, **full_address** | No |
| Order create/edit — select existing address | Same | Choose saved address card | No |
| Order create — inline `new_address` | Same | Zone, label, **full_address** (+ legacy fields in request) | No |
| Excel customer import | Manager import path | Text address fields | No |
| Driver UI | Drivers | View only | Cannot set location |

Lang keys `gh.fields.latitude` / `longitude` exist; **no Blade field uses them**.

### 2.5 Pickup vs delivery addresses

| Question | Answer |
|---|---|
| Separate pickup / delivery address on one order? | **No.** `gh_orders.address_id` is a **single** FK. |
| Can stages use different locations? | Only by changing that one `address_id` (or creating a different order). Not first-class dual-address. |
| Zone | Order also stores `zone_id` (from address at booking); service geography, not GPS. |

### 2.6 Historical orders vs live address

| Behavior | Detail |
|---|---|
| Storage | Order keeps **`address_id` FK** — **live** `gh_customer_addresses` row, **not** a frozen address text/GPS snapshot. |
| Edit lock | If any order references the address, **full edit is blocked** (`assertEditable` → `gh.errors.address_edit_locked`). UI hides Edit. |
| Delete | Blocked while referenced. |
| Implication | Text/coords cannot currently be fixed on in-use addresses without a new address + re-pointing orders. Message claims historical immutability, but there is **no snapshot column** — immutability is enforced by **locking edits**, not by copying data onto the order. |

---

## 3. Confirmed root cause (TEST evidence)

Address **id=4** (customer_id=2, label `أساسي`):

| Field | Value |
|---|---|
| `directions` | `656516` |
| `street` | `656516` |
| `latitude` / `longitude` | **NULL** |
| Orders | GH-ORD-000006, GH-ORD-000008 |

`fullAddressText()` → `"656516"` → board `mapsUrl` → Google search for `656516` → Maps cannot resolve a place.

Contributing product gaps:

1. No verified pin captured at address create/edit.  
2. Free-text “full address” accepts non-geocodable tokens (building numbers, internal codes).  
3. Board intentionally falls back to text search, which **looks** like a maps feature but fails silently for bad text.  
4. Even good Arabic street text is weaker than coordinates for UAE compounds / villas.

---

## 4. Exact affected files

### Read / generate maps URL

- `app/Services/GeneralHouse/Orders/GhOrderBoardService.php` (`presentCard`, `mapsUrl`)
- `resources/views/gh/partials/order-card.blade.php`
- `resources/views/gh/driver/partials/address-block.blade.php`

### Address persistence / UI (no GPS capture today)

- `app/Models/GeneralHouse/GhCustomerAddress.php`
- `app/Services/GeneralHouse/Customers/GhCustomerAddressService.php`
- `app/Http/Controllers/GeneralHouse/CustomerAddressController.php`
- `app/Http/Requests/GeneralHouse/StoreGhCustomerAddressRequest.php`
- `app/Http/Requests/GeneralHouse/UpdateGhCustomerAddressRequest.php`
- `app/Http/Requests/GeneralHouse/StoreGhCustomerRequest.php`
- `app/Http/Requests/GeneralHouse/StoreGhOrderRequest.php` / `UpdateGhOrderRequest.php` (`new_address.*`)
- `resources/views/gh/customers/form.blade.php`
- `resources/views/gh/customers/show.blade.php`
- `resources/views/gh/orders/form.blade.php`
- `resources/js/pages/gh-order-addresses.js` (address cards; shows `geo_path`, not lat/lng)
- `app/Services/GeneralHouse/Import/Importers/CustomerImporter.php`

### Schema / docs

- `docs/DATABASE_SCHEMA.md` (`gh_customer_addresses`)
- Migrations that created `latitude`/`longitude` (already applied)

### Auth

- `app/Support/GeneralHouse/GhCatalogAccess.php` — Manager **and** Customer Care (Service module) may manage customers/addresses/orders.

---

## 5. Proposed enhancement (evaluation)

### 5.1 Desired capabilities (owner list)

| Capability | Feasibility without paid Google API |
|---|---|
| Paste Google Maps links (incl. short links) | **Yes** — parse `@lat,lng` / `q=lat,lng` / `!3d`/`!4d` client-side; short links (`maps.app.goo.gl`) need **server redirect follow** (HTTP only, no Maps billing). |
| Interactive map pin | **Yes** — **Leaflet + OpenStreetMap** (or MapLibre + OSM) tiles; click-to-set. |
| Browser GPS (explicit permission) | **Yes** — `navigator.geolocation` on HTTPS; staff confirms before save. |
| Save lat/lng on address | **Yes** — columns already exist. |
| Driver opens exact location / directions | **Yes** — use `maps/dir/?api=1&destination=lat,lng` (consumer Google Maps app/web; **no** Maps Platform key). |
| Indicate missing verified location | **Yes** — badge + disable misleading text-search button (or label “Approximate / text only”). |
| Preserve existing addresses & historical orders | **Yes** — additive coords; optional coords-only unlock for locked rows. |

### 5.2 Free / low-cost map selection (recommended stack)

| Layer | Recommendation | Cost |
|---|---|---|
| Map UI | **Leaflet** (MIT) via npm, built with Vite | Free |
| Basemap | OpenStreetMap tiles (respect tile usage policy; moderate traffic OK for internal staff tool) | Free |
| Geocode (optional) | Prefer **paste link / GPS / pin**; avoid bulk Nominatim. If search needed later: Nominatim with caching + rate limit, or paid provider **only with owner approval** | Free tier / careful use |
| Driver navigation | Deep-link to Google Maps / Apple Maps with **coordinates** | Free (end-user Maps) |
| Google Maps JavaScript / Places / Geocoding API | **Not required** for MVP; do **not** enable without owner approval | Paid |

### 5.3 Proposed UI (Admin + Customer Care)

On customer create, address create/edit, and order inline new-address:

1. Keep **full address** text (human-readable / for cards).  
2. Add **Location** panel:
   - Paste Maps / share URL → parse → fill lat/lng + show pin.  
   - “Use my current location” (permission prompt).  
   - Small Leaflet map: drag/click pin.  
   - Read-only lat/lng display + “Clear location”.  
3. Show status: **Verified pin** vs **No geographic location**.  
4. For addresses **locked by orders**: allow **coords-only** update (recommended) so drivers of historical orders get a correct pin without rewriting address text. Alternative: force “add new address” (worse UX for 006/008).

### 5.4 Proposed backend changes

1. Extend Form Requests with optional `latitude`/`longitude` (range UAE-ish or world ±90/±180) and optional `maps_paste_url` (parsed server-side as defense in depth).  
2. Pass coords through `GhCustomerAddressService` (already supported).  
3. Optional `PATCH`/`updateLocation` that bypasses text lock but still authorizes `update` on customer.  
4. Optional short-link resolver Artisan/controller endpoint (HTTP GET, follow redirects, extract coords; timeout; no Google API key).  
5. Unify driver maps helpers:
   - If coords → `dir` destination = lat,lng.  
   - If no coords → **do not** invent a fake search from building numbers; show “Location not verified” and keep address text for human use.  
6. Optional later: order-level address snapshot columns — **out of scope** unless owner wants true historical freeze beyond current lock policy.

### 5.5 Migration requirements

| Change | Required? |
|---|---|
| Add `latitude` / `longitude` | **No** — already present |
| New tables | **No** for MVP |
| Optional columns | `location_source` ENUM(`MANUAL_PIN`,`MAPS_LINK`,`GPS`,`IMPORT`) NULL; `location_set_at` TIMESTAMP NULL; `maps_share_url` VARCHAR(500) NULL — **nice-to-have**, not blocking |
| Data backfill | Manual/staff pin per address; no automatic geocode of `656516` |

### 5.6 External API requirements & costs

| Service | Needed for recommended MVP? | Cost / risk |
|---|---|---|
| Google Maps Platform (JS/Places/Geocoding) | **No** | Paid; requires billing + owner approval |
| Opening `google.com/maps/dir/...` in browser | Yes (deep link only) | Free |
| OSM / Leaflet | Yes (staff pin UI) | Free; follow OSM tile policy |
| Server HTTP to expand short Maps links | Optional but useful | Free (bandwidth only) |
| Nominatim search-as-you-type | Optional later | Free with strict rate limits; not for high volume |

---

## 6. Recommended implementation (phased)

### Phase A — Correctness (small, high value)

1. Stop board text-search fallback for weak/empty queries **or** only allow fallback when text looks like a real address (heuristic) — safer default: **coords required for Open in Maps**.  
2. Align board card with workspace: use **directions** URL when coords exist; otherwise show explicit “No verified location”.  
3. Surface lat/lng (and verified badge) on customer address cards.

### Phase B — Capture location (product)

1. Leaflet pin + paste Maps link + browser GPS on address create/edit + order inline address.  
2. Persist to existing lat/lng columns.  
3. Allow **coords-only** updates on order-referenced addresses.  
4. AR/EN strings, RTL/LTR, mobile-friendly map height.

### Phase C — Optional hardening

1. `location_source` / `location_set_at`.  
2. Short-link resolver endpoint + tests.  
3. Import columns for lat/lng.  
4. Owner decision: separate delivery address on orders (schema change — **only if requested**).

**Do not** start Phase B/C until owner approves scope, especially:

- Coords-only edit of locked addresses (recommended **yes**).  
- Any paid Google API (**default no**).  
- Dual pickup/delivery address (**default no** for this defect).

---

## 7. Risks & preservation

| Risk | Mitigation |
|---|---|
| Changing text on in-use address rewrites “history” | Keep text lock; only add coords (or new address). |
| OSM tile overuse | Small staff-only map; no public anonymous map wall. |
| Short-link abuse / SSRF | Allowlist hostnames (`maps.app.goo.gl`, `goo.gl`, `google.com/maps…`); block private IPs. |
| Drivers relying on broken Open in Maps | Phase A removes false confidence. |

Existing addresses and orders remain; enhancement is additive.

---

## 8. End-of-audit

```text
Task: GH customer address GPS / Maps audit
DATABASE MODIFICATIONS: NONE
CODE CHANGES: NONE
LIVE: untouched
Next: owner approval of recommended Phase A/B (and optional C)
```

**STOP** — awaiting owner approval before implementation.
