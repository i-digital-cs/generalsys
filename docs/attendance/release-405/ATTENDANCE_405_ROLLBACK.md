# Attendance HTTP 405 — LIVE rollback

**LIVE Laravel root:** `/home/u449614343/public_html/system`  
**Use only** the timestamped backup created during deploy (`BAK_ROOT`).

This rollback restores pre-patch attendance HTTP files only. It does **not** touch WordPress, GH modules, databases, or attendance rows.

---

## Stop / rollback triggers

Rollback immediately if any of these occur after apply:

- `patch` apply partially failed
- `php -l` failure on any touched PHP file
- `php artisan route:cache` failure
- `GET https://system.genral.net/clock/out` returns **405**
- Any redirect `Location` still contains **`/public/`** for clock URLs
- Redirect loop (curl `--max-redirs` exhausted) on `/public/clock/out/`
- Unexpected GH route markers appeared in `routes/web.php`

---

## Exact rollback commands

```bash
export LIVE_ROOT=/home/u449614343/public_html/system
# Set to the backup directory printed during deployment:
export BAK_ROOT=/home/u449614343/backups/attendance405_YYYYMMDD_HHMMSS

test -d "$BAK_ROOT" || { echo "STOP: BAK_ROOT missing"; exit 1; }
test -f "$BAK_ROOT/htaccess.root" || { echo "STOP: incomplete backup"; exit 1; }

cd "$LIVE_ROOT" || exit 1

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

php -l bootstrap/app.php
php -l app/Http/Controllers/Employee/ClockController.php

php artisan route:clear

if test -f "$BAK_ROOT/routes-v7.php"; then
  cp -a "$BAK_ROOT/routes-v7.php" bootstrap/cache/routes-v7.php
elif test -f "$BAK_ROOT/routes.php"; then
  cp -a "$BAK_ROOT/routes.php" bootstrap/cache/routes.php
else
  php artisan route:cache
fi

php artisan route:list --path=clock
```

---

## Post-rollback smoke

```bash
curl -sI 'https://system.genral.net/clock/out' | tr -d '\r' | head -12
# Pre-fix baseline may again be 405 Allow: POST — that confirms rollback of app routes.
# Trailing-slash /public/ behavior returns only if .htaccess was rolled back (it should be).

curl -sI 'https://system.genral.net/login' | tr -d '\r' | head -8
# Expect 200
```

---

## Verify backup integrity (optional)

```bash
sha256sum -c "$BAK_ROOT/SHA256SUMS.txt"
```

---

## Notes

- No database migrations were part of this release — **no DB rollback**.
- Do not delete `$BAK_ROOT` until LIVE is confirmed stable.
- If only `.htaccess` must be reverted while keeping app recovery routes, restore the two htaccess files from `$BAK_ROOT` and rebuild route cache; prefer full rollback unless owner chooses otherwise.
