# Attendance HTTP 405 — Implementation review + LIVE package

## 1. Exact implementation review

### Changed files (this incident only)

| Path | Change type |
|------|-------------|
| `.htaccess` | Modified (Laravel root rewrite) |
| `public/.htaccess` | Modified (trailing slash + /public/ strip) |
| `app/Services/Attendance/AttendanceRequestDiagnostics.php` | **New** |
| `app/Http/Controllers/Employee/ClockController.php` | Modified |
| `app/Http/Controllers/Auth/AuthenticatedSessionController.php` | Modified (attendance-intended only) |
| `app/Services/Auth/PostLoginRedirector.php` | Modified (safe `/clock` whitelist) |
| `bootstrap/app.php` | Modified (419 handler clock branch) |
| `routes/web.php` | Modified (**clock recovery hunk only**) |
| `resources/views/employee/clock.blade.php` | Modified (CSRF refresh + submit guard) |
| `lang/en/clock.php` | Modified |
| `lang/ar/clock.php` | Modified |
| `tests/Feature/Employee/ClockHttpRecoveryTest.php` | **New** |

**Not in package:** any `GeneralHouse/*`, GH routes, geo migrations, WordPress `.htaccess`, payroll/attendance calculation classes.

### Unified diffs

The complete isolated unified diff is the patch file:

`docs/attendance/release-405/ATTENDANCE_405_LIVE_ONLY.patch`

It was dry-run and applied successfully against a fresh `git archive HEAD` tree (pre-incident baseline). GH markers (`geo-areas`, `orders.sequence`) are absent from the patch.

### Complete final Laravel root `.htaccess`

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On

    # Keep Let's Encrypt ACME challenges served from the web root
    RewriteRule ^\.well-known/ - [L]

    # Keep cgi-bin untouched
    RewriteRule ^cgi-bin/ - [L]

    # Client-facing /public/... URLs are a mis-exposure when the document root
    # is the Laravel project root. Redirect using THE_REQUEST so this never
    # fires on the internal rewrite below. R=308 preserves method + body.
    RewriteCond %{THE_REQUEST} \s/+public/([^\s?]*) [NC]
    RewriteRule ^public/(.*)$ /$1 [R=308,L,QSA]

    # Route everything else through Laravel's public/ front controller (internal)
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>

# Never list directory contents
Options -Indexes
```

### Complete final `public/.htaccess`

```apache
<IfModule mod_rewrite.c>
    <IfModule mod_negotiation.c>
        Options -MultiViews -Indexes
    </IfModule>

    RewriteEngine On

    # Handle Authorization Header
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    # Handle X-XSRF-Token Header
    RewriteCond %{HTTP:x-xsrf-token} .
    RewriteRule .* - [E=HTTP_X_XSRF_TOKEN:%{HTTP:X-XSRF-Token}]

    # Client typed /public/... (document root = project root). THE_REQUEST
    # distinguishes this from the parent internal rewrite into this directory.
    RewriteCond %{THE_REQUEST} \s/+public/([^\s?]*) [NC]
    RewriteRule ^(.*)$ /%1 [R=308,L,QSA]

    # Strip trailing slashes with a method-preserving redirect to the
    # site-root path (never %{REQUEST_URI}, which can be /public/... when the
    # project-root .htaccess internally rewrites into this directory).
    # R=308 keeps POST/PUT/PATCH bodies; QSA keeps query strings.
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^(.+)/$ /$1 [R=308,L,QSA]

    # Send Requests To Front Controller...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
```

### Exact route additions

```php
Route::match(['GET', 'HEAD'], '/clock/in', [ClockController::class, 'recoverMistakenGet'])
    ->name('employee.clock.in.recover');
Route::match(['GET', 'HEAD'], '/clock/out', [ClockController::class, 'recoverMistakenGet'])
    ->name('employee.clock.out.recover');
```

Existing named POST routes `employee.clock.in` / `employee.clock.out` unchanged.

### Authentication and session changes

- `AuthenticatedSessionController::store`: pulls `url.intended`, passes to `PostLoginRedirector::urlFor($user, $intended)`.
- `PostLoginRedirector::urlFor`: if active user and `isSafeClockResumeUrl($intended)` (path exactly `clock`), redirect to `route('employee.clock')`; else unchanged `portal.home` / inactive.
- Non-`/clock` intended URLs: destination still portal home (same as prior behavior that ignored intended for redirect target). Intended key is now cleared on login.

### CSRF refresh implementation

In `resources/views/employee/clock.blade.php` inline script:

- `fetch(url('/csrf-token'))` with `credentials: 'same-origin'`
- Updates `form[data-clock-form] input[name=_token]` and `meta[name=csrf-token]`
- Triggers: initial load, `pageshow` (bfcache), `visibilitychange` → visible
- Does not submit forms; does not call clock APIs
- Submit guard: `data-clock-submitting` prevents duplicate submits; cleared on GPS failure

### Diagnostic registration

- New service `AttendanceRequestDiagnostics` (not HTTP middleware).
- Used from `ClockController` (GET recovery, punch rejections) and `bootstrap/app.php` 419 renderable.
- 419 handler matches `HttpException` status 419 (Laravel prepares `TokenMismatchException` into this).

### Localization keys

- `clock.use_button_not_url` (EN + AR)
- `clock.session_expired` (EN + AR)

---

## 3. Final verification evidence (TEST)

### HTTP (Apache) — actual curl

| Check | Result |
|-------|--------|
| `POST /clock/out/?q=keep` | **308** `Location: .../clock/out?q=keep` (query preserved; **no /public/**) |
| `GET /public/clock/out` | **308** `.../clock/out` |
| `GET /public/clock/out/` follow | 308 → 308 → 302 `/login` → 200 (no loop, no 405) |
| `GET /clock/out` (guest) | **302** `/login` (not 405) |
| `GET /.env` | 403 |
| `GET /vendor/autoload.php` | 404 |
| `GET /storage/logs/laravel.log` | 403 |
| ACME | Root `.htaccess` still has `RewriteRule ^\.well-known/ - [L]` |

**308 method preservation:** RFC 308 requires clients to preserve method and body. First-hop response is **308** (not 301). Verified with `curl -X POST` receiving 308 and `Location` without method downgrade at the redirect hop. Full browser body replay depends on client compliance with 308.

### Framework (PHPUnit) — not a substitute for Apache checks

`ClockHttpRecoveryTest` + `ClockTest` + `AttendanceForceClockOutTest` + `AuthTest`: **48 passed**.

Confirmed in tests: GET/HEAD never mutate; POST punch works; duplicate out safe; unsafe intended `/clock/out` ignored; safe `/clock` resume without auto-punch; force-close unchanged; normal login → portal.

### Isolation

- Patch dry-run + apply on `git archive HEAD` simulator: OK
- `grep geo-areas\|orders.sequence` on patched `routes/web.php`: **0**
- `employee.clock.out.recover`: present

---

# Attendance HTTP 405 — LIVE deployment (isolated)

**LIVE Laravel root:** `/home/u449614343/public_html/system`  
**LIVE URL:** https://system.genral.net  
**Package dir on TEST (source of patch):**  
`/home/d14098/generalsys.idigital-cs.com/docs/attendance/release-405/`

| Deliverable | Path |
|-------------|------|
| Patch | `docs/attendance/release-405/ATTENDANCE_405_LIVE_ONLY.patch` |
| This guide | `docs/attendance/release-405/ATTENDANCE_405_LIVE_DEPLOYMENT.md` |
| Rollback | `docs/attendance/release-405/ATTENDANCE_405_ROLLBACK.md` |

**Scope:** attendance HTTP 405 hardening only. **No** GH-01–GH-09, geo, or WordPress parent changes.  
**Do not** deploy from a full TEST tree sync.

GH-10 / GH-11 remain paused. Owner runs these commands on LIVE. Agent must not.

---

## Patch contents (files touched)

1. `app/Services/Attendance/AttendanceRequestDiagnostics.php` (**new**)
2. `tests/Feature/Employee/ClockHttpRecoveryTest.php` (**new**, optional on LIVE)
3. `.htaccess` (Laravel project root — not WordPress)
4. `public/.htaccess`
5. `app/Http/Controllers/Auth/AuthenticatedSessionController.php`
6. `app/Http/Controllers/Employee/ClockController.php`
7. `app/Services/Auth/PostLoginRedirector.php`
8. `bootstrap/app.php`
9. `lang/ar/clock.php`
10. `lang/en/clock.php`
11. `resources/views/employee/clock.blade.php`
12. `routes/web.php` (**surgical clock recovery hunk only** — no GH routes)

---

## Copy-paste SSH procedure (LIVE)

Upload the patch to LIVE first, e.g.:

```bash
# From your workstation (example). Adjust local path if you copied the package elsewhere.
scp /home/d14098/generalsys.idigital-cs.com/docs/attendance/release-405/ATTENDANCE_405_LIVE_ONLY.patch \
  u449614343@YOUR_LIVE_HOST:/home/u449614343/attendance405_ATTENDANCE_405_LIVE_ONLY.patch
```

Then on LIVE SSH:

### 1) Environment verification

```bash
export LIVE_ROOT=/home/u449614343/public_html/system
export PATCH=/home/u449614343/attendance405_ATTENDANCE_405_LIVE_ONLY.patch
export BAK_ROOT=/home/u449614343/backups/attendance405_$(date +%Y%m%d_%H%M%S)

cd "$LIVE_ROOT" || { echo "STOP: LIVE_ROOT missing"; exit 1; }
test -f "$PATCH" || { echo "STOP: patch file missing at $PATCH"; exit 1; }

php -v | head -1
php artisan --version
php artisan env
grep -E '^(APP_URL|SESSION_DRIVER|SESSION_LIFETIME|APP_TIMEZONE)=' .env | sed 's/\(APP_KEY=\).*/\1[redacted]/'
pwd
ls -la .htaccess public/.htaccess artisan bootstrap/app.php routes/web.php
```

**Stop if:** PHP ≠ 8.2.x, artisan missing, or `.env` APP_URL host is not `system.genral.net`.

### 2) Pre-deployment compatibility checks

```bash
cd "$LIVE_ROOT"

# Expected pre-patch: POST-only clock/out (405 on GET) OR already partially fixed — record baseline
echo "=== BASELINE curl (record output) ==="
curl -sI 'https://system.genral.net/clock/out' | tr -d '\r' | head -15
curl -sI 'https://system.genral.net/clock/out/' | tr -d '\r' | head -15

# Context must exist for surgical routes hunk (em-dash comment + POST routes)
grep -n "Clock — all staff roles including DRIVER + SALES" routes/web.php \
  || { echo "STOP: clock route comment context not found — abort (LIVE routes differ)"; exit 1; }
grep -n "Route::post('/clock/out'" routes/web.php \
  || { echo "STOP: POST clock/out route missing"; exit 1; }
grep -n "employee.clock.out.recover" routes/web.php && {
  echo "STOP: recover routes already present — do not double-apply"; exit 1;
}

# Must NOT already have diagnostics (fresh apply)
test ! -f app/Services/Attendance/AttendanceRequestDiagnostics.php \
  || { echo "STOP: AttendanceRequestDiagnostics already exists"; exit 1; }

# Confirm TokenMismatch/419 handler style (LIVE should have prior session_expired redirect)
grep -n "session_expired\|TokenMismatch\|HttpException" bootstrap/app.php | head -20

# Patch dry-run must be clean
patch -p1 --dry-run < "$PATCH" \
  || { echo "STOP: patch --dry-run failed — LIVE context differs; do not force"; exit 1; }

echo "COMPAT OK"
```

**Stop if:** dry-run reports rejects/fuzz failures, or recover routes already exist.

### 3) Timestamped backup outside document root

```bash
mkdir -p "$BAK_ROOT"
cd "$LIVE_ROOT"

# Full copies of every file the patch will touch (plus route cache)
cp -a .htaccess "$BAK_ROOT/htaccess.root"
cp -a public/.htaccess "$BAK_ROOT/htaccess.public"
cp -a bootstrap/app.php "$BAK_ROOT/bootstrap.app.php"
cp -a routes/web.php "$BAK_ROOT/routes.web.php"
cp -a app/Http/Controllers/Employee/ClockController.php "$BAK_ROOT/ClockController.php"
cp -a app/Http/Controllers/Auth/AuthenticatedSessionController.php "$BAK_ROOT/AuthenticatedSessionController.php"
cp -a app/Services/Auth/PostLoginRedirector.php "$BAK_ROOT/PostLoginRedirector.php"
cp -a resources/views/employee/clock.blade.php "$BAK_ROOT/clock.blade.php"
cp -a lang/en/clock.php "$BAK_ROOT/clock.en.php"
cp -a lang/ar/clock.php "$BAK_ROOT/clock.ar.php"
test -f bootstrap/cache/routes-v7.php && cp -a bootstrap/cache/routes-v7.php "$BAK_ROOT/routes-v7.php" || true
test -f bootstrap/cache/routes.php && cp -a bootstrap/cache/routes.php "$BAK_ROOT/routes.php" || true

# Inventory
find "$BAK_ROOT" -type f -print | sort
sha256sum "$BAK_ROOT"/* 2>/dev/null | tee "$BAK_ROOT/SHA256SUMS.txt"
echo "BAK_ROOT=$BAK_ROOT"
```

### 4) Patch dry-run (repeat immediately before apply)

```bash
cd "$LIVE_ROOT"
patch -p1 --dry-run < "$PATCH" || { echo "STOP: dry-run failed"; exit 1; }
```

### 5) Isolated patch application

```bash
cd "$LIVE_ROOT"
patch -p1 < "$PATCH" || { echo "STOP: patch apply failed — begin rollback"; exit 1; }

# Prove GH routes were NOT introduced
! grep -n "geo-areas\|orders.sequence" routes/web.php \
  || { echo "STOP: unexpected GH route markers in routes/web.php"; exit 1; }
grep -n "employee.clock.out.recover" routes/web.php
```

### 6) PHP syntax validation

```bash
cd "$LIVE_ROOT"
php -l app/Services/Attendance/AttendanceRequestDiagnostics.php
php -l app/Http/Controllers/Employee/ClockController.php
php -l app/Http/Controllers/Auth/AuthenticatedSessionController.php
php -l app/Services/Auth/PostLoginRedirector.php
php -l bootstrap/app.php
php -l lang/en/clock.php
php -l lang/ar/clock.php
```

**Stop if:** any `php -l` fails — run rollback.

### 7) Route cache rebuild

```bash
cd "$LIVE_ROOT"
php artisan route:clear
php artisan route:cache
php artisan route:list --path=clock
```

**Expect:** `GET|HEAD` + `POST` for `clock/in` and `clock/out`.  
**Stop if:** `route:cache` errors or GET recover routes missing.

### 8) Safe HTTP smoke tests (no real punch / no auth cookies)

```bash
echo "=== Smoke ==="
curl -sI 'https://system.genral.net/clock/out' | tr -d '\r' | head -12
# Guest expect: 302 → /login   (NOT 405)

curl -sI 'https://system.genral.net/clock/out/' | tr -d '\r' | head -12
# Expect: 308 Location: https://system.genral.net/clock/out   (NOT /public/...)

curl -sI -X POST 'https://system.genral.net/clock/out/?q=keep' | tr -d '\r' | head -12
# Expect: 308 Location: .../clock/out?q=keep

curl -sI 'https://system.genral.net/public/clock/out' | tr -d '\r' | head -12
# Expect: 308 Location: .../clock/out

curl -sI --max-redirs 5 -L 'https://system.genral.net/public/clock/out/' | tr -d '\r' | awk 'BEGIN{IGNORECASE=1} /^(HTTP\/|location:|allow:)/{print}'
# Expect: no Allow: POST 405; ends at login 200

curl -sI -o /dev/null -w '.env %{http_code}\n' 'https://system.genral.net/.env'
curl -sI -o /dev/null -w 'vendor %{http_code}\n' 'https://system.genral.net/vendor/autoload.php'
```

**Stop if:** any response still redirects to `/public/...`, or `GET /clock/out` returns **405**.

### 9) Post-deployment verification

```bash
cd "$LIVE_ROOT"
php artisan route:list --path=clock
test -f app/Services/Attendance/AttendanceRequestDiagnostics.php
grep -n "isSafeClockResumeUrl\|use_button_not_url\|session_expired" \
  app/Services/Auth/PostLoginRedirector.php lang/en/clock.php lang/ar/clock.php

# Optional: confirm login still defaults to portal for normal users (no attendance intended)
# Do NOT clock in/out as a real employee for this check.
```

Manual (owner): log in as a disposable test user if available → open `/clock` → confirm page loads; do **not** alter production attendance for Karim (user 9).

### 10) Complete rollback

See `ATTENDANCE_405_ROLLBACK.md`. Quick abort if smoke fails:

```bash
# Use the BAK_ROOT printed during backup
export LIVE_ROOT=/home/u449614343/public_html/system
export BAK_ROOT=/home/u449614343/backups/attendance405_YYYYMMDD_HHMMSS   # set real value

cd "$LIVE_ROOT"
cp -a "$BAK_ROOT/htaccess.root" .htaccess
cp -a "$BAK_ROOT/htaccess.public" public/.htaccess
cp -a "$BAK_ROOT/bootstrap.app.php" bootstrap/app.php
cp -a "$BAK_ROOT/routes.web.php" routes/web.php
cp -a "$BAK_ROOT/ClockController.php" app/Http/Controllers/Employee/ClockController.php
cp -a "$BAK_ROOT/AuthenticatedSessionController.php" app/Http/Controllers/Auth/AuthenticatedSessionController.php
cp -a "$BAK_ROOT/PostLoginRedirector.php" app/Services/Auth/PostLoginRedirector.php
cp -a "$BAK_ROOT/clock.blade.php" resources/views/employee/clock.blade.php
cp -a "$BAK_ROOT/clock.en.php" lang/en/clock.php
cp -a "$BAK_ROOT/clock.ar.php" lang/ar/clock.php
rm -f app/Services/Attendance/AttendanceRequestDiagnostics.php
rm -f tests/Feature/Employee/ClockHttpRecoveryTest.php
php artisan route:clear
if test -f "$BAK_ROOT/routes-v7.php"; then cp -a "$BAK_ROOT/routes-v7.php" bootstrap/cache/routes-v7.php; fi
if test -f "$BAK_ROOT/routes.php"; then cp -a "$BAK_ROOT/routes.php" bootstrap/cache/routes.php; else php artisan route:cache; fi
php artisan route:list --path=clock
```

---

## Localization keys added

| Key | EN | AR |
|-----|----|----|
| `clock.use_button_not_url` | Use the Clock In / Clock Out button… | استخدم زر تسجيل الحضور / الانصراف… |
| `clock.session_expired` | Your session expired while the attendance page was open… | انتهت جلستك أثناء فتح صفحة الحضور… |

---

## Auth / session / CSRF (attendance-scoped)

- **419 / CSRF on `clock/in|out|field-photos`:** redirect login + flash `clock.session_expired` + set `url.intended` = **GET `/clock` only**.
- **Login `store`:** `pull('url.intended')` → `PostLoginRedirector::urlFor($user, $intended)`.
- **Honor intended only if path is exactly `/clock`.** Other intended URLs are ignored for destination (same as before: always portal home). The key is cleared on login.
- **Clock Blade:** refreshes CSRF via existing `GET /csrf-token` on load / `pageshow` / `visibilitychange`. Does **not** auto-submit punches. Submit guard sets `data-clock-submitting` to reduce double POST; failed GPS clears the guard.

---

## Diagnostics

- Class: `App\Services\Attendance\AttendanceRequestDiagnostics`
- Log channel: Laravel `warning` with message `attendance.request_failure`
- Fields: `ts`, `method`, `path`, `status`, `user_id`, `category`, `correlation_id`
- Categories: `mistaken_get_navigation`, `csrf_mismatch`, `clock_in_rejected`, `clock_out_rejected`
- **Never** logs passwords, cookies, tokens, GPS, photos, or bodies
