# Clock HTTP 405 / rewrite hardening

Incident class: employee Clock Out → HTTP 405; trailing-slash redirects exposing `/public/`.

## Root cause (confirmed)

When the **document root is the Laravel project root** (not `public/`):

1. Root `.htaccess` internally rewrites `^(.*)$` → `public/$1`.
2. `public/.htaccess` trailing-slash rule used `RewriteRule ^ %1` where `%1` came from **`%{REQUEST_URI}`**, which becomes `/public/clock/out/` after the parent rewrite (or when the client hits `/public/...` directly).
3. External **301** to `/public/clock/out` advertised the internal prefix.
4. **301** converts browser **POST → GET**, so a trailing-slash Clock Out POST can become `GET /public/clock/out` → Laravel **405** (`Allow: POST`).

TEST and LIVE share this project-root + `public/` rewrite architecture. Parent WordPress `.htaccess` is out of scope.

## TEST changes

| File | Change |
|------|--------|
| `public/.htaccess` | Trailing slash → `/$1` with **R=308** + QSA; client `/public/...` via `THE_REQUEST` → `/%1` **R=308** |
| `.htaccess` (Laravel project root) | External `/public/...` via `THE_REQUEST` → `/$1` **R=308** (defense in depth) |
| `routes/web.php` | GET/HEAD `/clock/in` + `/clock/out` recovery (POST route **names** unchanged) |
| `ClockController` | `recoverMistakenGet`; failure diagnostics on rejected punches |
| `AttendanceRequestDiagnostics` | Structured failure logs (no secrets/GPS/files/bodies) |
| `bootstrap/app.php` | HTTP 419 on clock mutation paths → login + safe `url.intended=/clock` |
| `PostLoginRedirector` + login `store` | Honor intended **only** for exact GET `/clock` |
| `employee/clock.blade.php` | CSRF refresh on focus/pageshow; duplicate-submit guard |
| Lang AR/EN | `clock.use_button_not_url`, `clock.session_expired` |

## Before / after HTTP matrix (TEST, unauthenticated)

| Request | Before | After |
|---------|--------|-------|
| `GET /clock/out` | 405 Allow: POST | **302 /login** (auth), then after login app: **302 /clock** |
| `GET /clock/out/` | **301 /public/clock/out** → 405 | **308 /clock/out** → 302 /login |
| `GET /public/clock/out` | 405 | **308 /clock/out** → 302 /login |
| `GET /public/clock/out/` | 301 /public/clock/out → 405 | **308 /clock/out/** → **308 /clock/out** → 302 /login |
| `POST /clock/out/` | 301 (method may become GET) → 405 | **308 /clock/out** (method preserved) |
| `GET /.env` | 403 | 403 |
| `GET /storage/logs/laravel.log` | 403 | 403 |

## LIVE-specific rewrite patch

Apply the **same** Laravel project-root `.htaccess` and `public/.htaccess` as TEST. Do **not** change parent WordPress `.htaccess`.

### Backup

```bash
cd /path/to/LIVE_LARAVEL_ROOT
cp -a .htaccess .htaccess.bak.$(date +%Y%m%d%H%M)
cp -a public/.htaccess public/.htaccess.bak.$(date +%Y%m%d%H%M)
```

### Install

Upload/replace those two `.htaccess` files plus application files from this change set.

### Route cache

```bash
php artisan route:clear
php artisan route:cache   # only if LIVE normally uses route cache
php artisan route:list --path=clock
```

Expected: `GET|HEAD` and `POST` for both `clock/in` and `clock/out`.

### Rollback

```bash
cp -a .htaccess.bak.TIMESTAMP .htaccess
cp -a public/.htaccess.bak.TIMESTAMP public/.htaccess
php artisan route:clear
# restore previous app files / previous route:cache as needed
```

### LIVE verify (read-only curl)

```bash
curl -sI 'https://system.genral.net/clock/out/' | tr -d '\r' | head -15
# Expect: 308 Location: .../clock/out   (NOT /public/...)

curl -sI 'https://system.genral.net/public/clock/out' | tr -d '\r' | head -15
# Expect: 308 Location: .../clock/out

curl -sI 'https://system.genral.net/clock/out' | tr -d '\r' | head -15
# Guest: 302 /login
```

## Feature tests vs Apache

- PHPUnit covers Laravel GET recovery, POST punch, CSRF intended whitelist, roles, force-close unchanged.
- **Apache rewrite / 308 / `/public/` stripping require HTTP verification** (curl), not PHPUnit alone.
