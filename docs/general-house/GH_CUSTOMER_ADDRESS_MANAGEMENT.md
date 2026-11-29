# GH — Customer Address Management Improvements

**Environment:** TEST only · no LIVE · no commit/push/deploy  
**Status:** Implemented on TEST; awaiting owner acceptance  
**Preserves:** GH-09 / GH-10 board behaviour · historical orders · financial records

---

## 1. Completed changes

### Actions (Manager + Customer Care)

| Action | Behaviour |
|--------|-----------|
| **Edit address** | Unreferenced: full edit (label, zone, text, GPS, default). Referenced: label + GPS + default only; zone/text locked with impact warning. |
| **Update GPS** | Dedicated location modal + edit-form picker. Works on referenced addresses. |
| **Remove GPS** | `DELETE …/addresses/{id}/location` after confirm. Clears lat/lng only; text preserved; audit logged. |
| **Open in Maps** | Primary button when coordinates exist (coord-based URL). |
| **Set as default** | Dropdown secondary action; single-default invariant kept. |
| **Delete unused** | Only when not referenced by any order (incl. soft-deleted) and not the last address; default reassigned to another row. |
| **Archive** | **Not implemented** — schema required (see §4). UI shows pending notice for referenced rows. |

Drivers remain navigation-only (no update/clear/edit/delete/resolve-link).

### GPS clear

- Preserves textual address.
- Audit event: `gh.customer_address.location_cleared` with `before` / `after` coords, `actor_id`, `occurred_at`, `address_id`, `customer_id`, `referenced_by_orders`.
- UI shows **Location not specified** after clear.
- Never deletes the address row.

### Referenced-address integrity

- Changing `full_address` or `zone_id` → validation error (`address_text_locked` / `address_zone_locked`).
- Label rename and GPS update/clear allowed.
- Edit modal explains impact before save.
- No silent rewrite of historical order address text or service zone.

### Compact address cards

- Cards use `align-self: start` (no equal-height empty stretch).
- Maps URLs summarized as “Google Maps link (saved as text)” — **display only**; stored text unchanged.
- Long text truncated on card; full text via **Full address details**.
- Primary: Open in Maps + Edit; secondary actions in **More** dropdown.
- AR RTL / EN LTR; mobile-friendly grid.

### Routes

- `PUT gh.customers.addresses.update` — full or referenced-safe update  
- `PUT gh.customers.addresses.location` — set/update GPS  
- `DELETE gh.customers.addresses.location.clear` — clear GPS  
- Existing store / destroy / default unchanged in contract  

---

## 2. Remaining restrictions

1. **Referenced text/zone** cannot be rewritten in place (by design).
2. **Archive / restore** not available until migration approved (§4).
3. **Last usable address** cannot be deleted.
4. **Drivers** cannot manage addresses (policy + `GhCatalogAccess::mayOperate`).
5. Stored Google Maps URLs in `directions` are **not** auto-rewritten to plain text.

---

## 3. Proposed migrations (awaiting owner approval)

### 3a. Archive (recommended)

```text
Table: gh_customer_addresses
+ archived_at TIMESTAMP NULL
+ archived_by BIGINT UNSIGNED NULL (FK users.id, nullOnDelete)
Index: (customer_id, archived_at)
```

Behaviour after approval:

- Archive instead of delete when referenced.
- Exclude `archived_at IS NULL` from new-order address selection.
- Keep row for historical `gh_orders.address_id`.
- Restore clears `archived_at` / `archived_by`.
- If archived was default → reassign default to another non-archived address; block archive of last non-archived address.

### 3b. Address versioning (optional, for textual corrections)

Safer long-term approach for correcting written address without mutating history:

```text
Option A — immutable snapshot on order (already partly true via address_id FK):
  On “correct text”: create NEW address row (copy + corrected text); optionally mark old as archived;
  do NOT rewrite existing orders’ address_id.

Option B — version table:
  gh_customer_address_versions (address_id, version, label, zone_id, directions, …, created_at, created_by)
  Orders store address_id + address_version (or denormalized snapshot columns).
```

**Recommendation:** Ship **3a Archive** first. For text corrections today: add a new address; leave historical orders on the old row. Defer 3b until product confirms whether past orders should keep old wording forever (yes → Option A is enough).

**Do not implement 3a/3b until owner approves.**

---

## 4. Verification (TEST)

Commands:

```bash
php artisan test --filter='CustomerAddressManagementTest|GhCustomerAddressLocationTest|Gh10NonConsecutiveCustomerGroupingTest|Gh09Gh10'
vendor/bin/pint --dirty
npm run build
```

Coverage includes: Manager/Care permissions, driver forbidden on clear/update, GPS clear + audit, unused delete, referenced text protection, label-safe edit, default switching, compact Maps-URL display without storage rewrite, GH-09/GH-10 regression.

---

## 5. Files touched (high level)

- `app/Services/GeneralHouse/Customers/GhCustomerAddressService.php`
- `app/Http/Controllers/GeneralHouse/CustomerAddressController.php`
- `app/Models/GeneralHouse/GhCustomerAddress.php` (`compactDisplayAddress`)
- `routes/web.php`
- `resources/views/gh/customers/show.blade.php`
- `resources/scss/_general-house.scss`
- `lang/en/gh.php`, `lang/ar/gh.php`
- `tests/Feature/GeneralHouse/CustomerAddressManagementTest.php`
- `tests/Feature/GeneralHouse/GhCustomerAddressLocationTest.php`

---

## 6. Owner decision needed

1. Accept TEST behaviour as-is for edit / clear GPS / compact UI / delete unused?  
2. Approve **archive migration (3a)**? yes / no  
3. Approve **versioning (3b)** later / never / Option A only (new address)?  

**STOP — no LIVE deploy until acceptance.**
