# GH-15D — TEST Activation and Asset Verification

**Date:** 2026-12-14  
**Environment:** TEST only  
**Authorization:** Owner authorized TEST activation for manual UAT.  
**LIVE / commit / push / migrate / business-record mutation:** none.

---

## 1. Actual TEST application path

| Check | Result |
|-------|--------|
| Workspace / application path | `/home/d14098/generalsys.idigital-cs.com` |
| cPanel document root | `/home/d14098/generalsys.idigital-cs.com` |
| Public front controller | `public/` via project-root rewrite |
| URL | `https://generalsys.idigital-cs.com` |
| `APP_URL` | `https://generalsys.idigital-cs.com` |
| `APP_ENV` | `production` (TEST host) |
| Database | `d14098_general` @ `127.0.0.1` |
| LIVE document root | `/home/d14098/public_html` — not used |

Verified before activation. No LIVE files were changed.

---

## 2. GH-15D sources present on TEST

Present on the TEST application tree:

- `resources/js/pages/gh-route-sequence-payload.js`
- `resources/js/pages/gh-route-sequence.js`
- `resources/views/gh/partials/order-board-sequence-global.blade.php` (`data-pending-place-message`, `data-empty-save-message`)
- `lang/ar/gh.php` / `lang/en/gh.php` (`sequence_pending_must_place`, `sequence_empty_cannot_save`)
- `tests/Feature/GeneralHouse/Gh15dSequenceSaveContractTest.php`
- `public/build/manifest.json`
- `public/build/assets/app-Bm_i5--b.js`

No Node packages were installed during this activation.

---

## 3. Previous and currently served JavaScript bundle

| Item | Value |
|------|--------|
| Previous bundle | `assets/app-kegbkjdk.js` |
| Currently served bundle | `assets/app-Bm_i5--b.js` |
| Previous file on disk now | absent after the GH-15D Vite rebuild |
| Live previous URL | `HTTP 404` |
| Live current URL | `HTTP 200` |

The previous hashed file is no longer referenced by the live login HTML.

---

## 4. Manifest verification

Local and live `public/build/manifest.json` are identical.

`resources/js/app.js` → `assets/app-Bm_i5--b.js`

Live manifest:

- URL: `https://generalsys.idigital-cs.com/build/manifest.json`
- HTTP 200
- `Content-Type: application/json`
- `Content-Length: 3558`
- Permissions: `0644`

Laravel `Vite::asset('resources/js/app.js')` resolves to  
`https://generalsys.idigital-cs.com/build/assets/app-Bm_i5--b.js`.

---

## 5. HTTP asset verification

Checked against the actual TEST website, not only the local filesystem.

| URL | Status | Content-Type | Integrity |
|-----|--------|--------------|-----------|
| `/login` HTML | 200 | `text/html; charset=utf-8` | references `app-Bm_i5--b.js` only |
| `/build/manifest.json` | 200 | `application/json` | matches local file |
| `/build/assets/app-Bm_i5--b.js` | 200 | `text/javascript` | SHA-256 matches local file |
| `/build/assets/app-kegbkjdk.js` | 404 | HTML error page | previous bundle is not served |

Bundle integrity:

- Local bytes / served bytes: `146298` / `146298`
- SHA-256: `237cd2b2575953298509ae06fc6b458d12bcb404f99da21925c395c4e30b0709`
- Permissions: `0644`

Login HTML after view-cache refresh still loads:

`https://generalsys.idigital-cs.com/build/assets/app-Bm_i5--b.js`

and does not contain `app-kegbkjdk.js`.

Unauthenticated sequence URLs redirect to login (`302`). Authenticated sequence HTML was not fetched, to avoid using owner credentials or mutating business records.

---

## 6. Served bundle contract strings

The live served `app-Bm_i5--b.js` contains:

- `pendingPlaceMessage`
- `emptySaveMessage`
- `filter_driver_user_id`
- `arranged_pending_keys`
- `data-gh-pending-tray`
- `expected_revision`
- `group_key`
- `gh-sequence-group`

These are the GH-15D payload builder and pending/empty-save guards after minification.

---

## 7. Cache actions performed

- Inspected `storage/framework/views`. Compiled staff/driver board views include `gh.partials.order-board-sequence-global`. The current compiled sequence partial already contained the GH-15D message attributes.
- Ran `php artisan view:clear` to refresh compiled Blade. This did not delete `public/build` assets.
- Rechecked live `/login` after the clear. HTML still references `app-Bm_i5--b.js`.
- Did not run `cache:clear`, `config:clear`, or asset deletion.
- No `bootstrap/cache/config.php` was present.

---

## 8. Sequence apply endpoint and frontend contract

Routes remain registered:

- `POST /service/gh/orders/sequence/apply` → `gh.orders.sequence.apply`
- `POST /service/gh/orders/sequence/undo` → `gh.orders.sequence.undo`

Unauthenticated POST to the apply URL returns HTTP 419 CSRF mismatch. The endpoint is reachable; CSRF remains enabled.

`ApplyGhDriverRouteSequenceRequest` still requires `groups` for the V2 payload. The frontend builder still emits `groups`, `expected_revision`, `arranged_pending_keys`, and `filter_driver_user_id` when a driver filter is present.

`php artisan test --filter=Gh15dSequenceSaveContractTest --no-coverage`: **10 passed**, **93 assertions**. Those tests use sqlite `:memory:` and did not write TEST business rows.

---

## 9. Remaining blockers

- Owner UAT still requires a signed-in Manager / Customer Care / Driver session. This activation did not log in.
- Browser visual UAT was not performed; screenshots and browser captures remain forbidden.
- LIVE remains unchanged.

TEST is ready for owner UAT of GH-15D sequence save.

STOP. Await owner UAT.
