# GH-17A — Database Migration and Rollback Plan

**Date:** 2026-12-14  
**Mode:** Plan only. No LIVE migrate. No TEST business-row mutation. No dump restore.  
**TEST DB:** `d14098_general` — GH-15 migration already **Ran**.  
**LIVE DB:** unknown. LIVE `migrate:status` cannot be read from this host.

LIVE is `system.genral.net` on a separate hosting account. Do not migrate or restore from this TEST account.

---

## 1. Pending LIVE migrations

### 1.1 What is known

| Item | Value |
|------|--------|
| TEST `migrate:status` | 107 Ran, **0 Pending** |
| Last TEST/source migration | `2026_12_13_150000_gh15_action_status_and_task_acceptance` batch 21 |
| Baseline `e462715` last migration file | `2026_11_25_160000_gh09_v2_global_mixed_ops_sequence` |
| New migration versus baseline | **only** `2026_12_13_150000_gh15_action_status_and_task_acceptance.php` |

### 1.2 What is not known

LIVE filesystem, git SHA, and `migrations` table are inaccessible. Public LIVE assets match `e462715`, so the likely LIVE schema is the baseline schema. That is **not** an independent LIVE `migrate:status`.

**Operator rule before any LIVE migrate:**

1. On the LIVE account, run `php artisan migrate:status`.
2. If LIVE is behind `e462715`, every earlier Pending migration must run **in filename order** before GH-15.
3. If LIVE already matches `e462715`, the only Pending migration expected is GH-15.

Do **not** run `migrate:fresh` on LIVE.

---

## 2. Required execution order

Once owner authorizes a LIVE release, apply schema **after** code/assets are uploaded and **while** the app is in maintenance mode:

```text
1. Confirm LIVE artisan path and that this is system.genral.net, not TEST.
2. php artisan migrate:status
3. Fresh LIVE database dump + checksum, stored on the LIVE account.
4. php artisan migrate --force
5. php artisan migrate:status   # GH-15 must show Ran; no remaining Pending
6. Confirm gh_orders.status enum contains ACTION
7. Confirm table gh_ops_task_acceptance exists with unique (order_id, task_type)
8. Confirm existing PICKUP / WORKING / DELIVERY / COMPLETED / invoice / payment counts are unchanged except for later scheduler promotions of eligible Later rows
```

No separate backfill command is required. No hardcoded IDs.

---

## 3. Existing-data compatibility

GH-15 `up()`:

- Adds `ACTION` to `gh_orders.status` ENUM. Existing values are not rewritten.
- Creates `gh_ops_task_acceptance`. No acceptance rows are fabricated.

Cutover rules already proven on TEST:

| Existing row | After migrate |
|--------------|---------------|
| `PICKUP` | stays `PICKUP`; legacy no-acceptance remains visible and confirmable |
| `WORKING` / `DELIVERY` / `COMPLETED` / `CANCELLED` | unchanged |
| invoices / payments / addresses | unchanged |
| sequence positions | unchanged |
| future `LATER` | stays Later until that pickup date 08:00 Dubai |
| eligible `LATER` | next 5-minute scheduler promotes to **ACTION**, never directly to Pickup |
| held Later | stays Later |

LIVE Later/Action/Pickup counts are unknown. After migrate, watch the first scheduler ticks if LIVE has Later rows.

Same-day creates after cutover:

- before 08:00 Dubai → Later
- at/after 08:00 Dubai → Action

---

## 4. Rollback limitations

### 4.1 Preferred rollback

Restore the **pre-release LIVE dump** taken immediately before migrate, then restore the previous LIVE code/assets. Requires owner authorization. Do not restore the TEST GH-15 dump onto LIVE.

### 4.2 `migrate:rollback` of GH-15 is not a safe automatic rollback

`down()`:

1. Drops `gh_ops_task_acceptance` — acceptance/pending history is destroyed.
2. Rewrites every `ACTION` order to `LATER`.
3. Restores the enum without `ACTION`.

After real Accept operations, rollback loses audit and can move accepted work back to Later. Sequence positions are not rewritten. Do **not** run `migrate:rollback` on LIVE unless the owner explicitly orders that destructive path after a backup of the post-cutover database.

### 4.3 Code-only rollback is incomplete after migrate

If GH-15 schema is already live, rolling code back to `e462715` leaves `ACTION` rows and the new table. Old code does not understand `ACTION`. Code rollback after migrate requires the data restore plan, not a file swap alone.

---

## 5. Production release procedure

Execute only after explicit owner authorization, on the **LIVE** hosting account for `system.genral.net`. This TEST agent does not perform these steps.

### 5.0 Preconditions

- Authorized commit of the 101-file set (plus GH-17 reports if the owner wants them in the artifact).
- Local `npx vite build` already produced `app-DbOt1GO7.js`, `app-DmqmXzeT.css`, `app-CdrV0LVP.css`.
- `vendor/` uploaded only if LIVE vendor is stale; never `composer install` / `npm install` on shared hosting unless the owner changes that rule.
- LIVE `.env` remains LIVE-specific. Do not copy TEST `.env`.
- LIVE crontab must contain a single `schedule:run` for the LIVE app path. Current LIVE cron is unknown and must be verified on the LIVE account.

### 5.1 Backup

```text
1. Record LIVE git SHA or file checksums of the currently served tree.
2. Copy current LIVE public/build and application code to a dated LIVE backup directory.
3. Dump the LIVE application database. Record SHA-256, size, and dump footer.
4. Confirm the dump restores on a scratch LIVE-account database if the owner requires a restore drill.
```

Do not use `/home/d14098/backups/gh15_pre_phase_b_*.sql` for LIVE recovery.

### 5.2 Maintenance mode

```text
php artisan down --retry=60
```

Confirm public GH/login traffic shows maintenance. Keep scheduler from applying GH transitions during the window if the owner wants a frozen cutover; `schedule:run` still fires unless cron is paused. Preferred: complete migrate quickly, then bring the app up, then let the 5-minute catch-up promote eligible Later rows.

### 5.3 Code and asset activation

```text
1. Upload application code for the authorized release.
2. Upload public/build, including new hashed JS/CSS and manifest.json.
3. Confirm LIVE login HTML references app-DbOt1GO7.js and the matching CSS, not app-BXvWc-Rv.js / app-lj4fQNUO.css.
4. Confirm old baseline asset URLs are no longer referenced. Leaving old files on disk is optional; referencing them is not.
```

### 5.4 Migration

```text
php artisan migrate:status
php artisan migrate --force
php artisan migrate:status
```

Stop if any unexpected Pending migration appears or if GH-15 fails.

### 5.5 Cache rebuild

Follow existing LIVE practice. Cautious shared-hosting set:

```text
php artisan optimize:clear
php artisan view:clear
php artisan config:cache    # only if LIVE already uses config cache
php artisan route:cache     # only if LIVE already uses route cache; then hit gh.orders.accept and sequence routes
```

Do not invent a new cache strategy during release.

### 5.6 Bring the application up

```text
php artisan up
```

### 5.7 Scheduler verification

On LIVE, after up:

```text
php artisan schedule:list
```

Expect `gh:promote-pickup-eligible` every five minutes. Confirm LIVE crontab runs `schedule:run` every minute. Watch LIVE scheduler log for one successful GH promote within 5–10 minutes. Do not run a manual mass promote unless the owner authorizes it.

Distinguish clocks: Laravel `reports:warn-missing 1` uses app timezone. GH Action eligibility uses Asia/Dubai inside the command.

### 5.8 Smoke tests (non-destructive first)

Use existing LIVE accounts. Do not copy TEST UAT users.

1. Manager login page loads; new assets served.
2. Manager GH orders board: Later, Action, Pickup, In Progress, Delivery, Completed.
3. Manager employee list shows Customer Care if such LIVE users exist.
4. Customer Care Service board loads; Care still 403 on deferred HR/payroll routes.
5. Driver workspace shows Action, Daily Movement, Pickup, Delivery, Completed; Later/Working/history hidden.
6. TEAM_LEADER still 403 on payroll.
7. Sequence page opens for Manager with a selected driver; no save required for smoke.
8. Invoice/payment screens open; no financial mutation required for smoke.
9. Scheduler log shows `schedule:run`.

Create/edit LIVE orders only if the owner authorizes operational smoke data.

### 5.9 Rollback procedure

If smoke or migrate fails:

```text
1. php artisan down
2. Restore pre-release LIVE code + public/build from the code backup.
3. Restore the pre-release LIVE database dump.
4. php artisan optimize:clear && php artisan view:clear
5. php artisan up
6. Confirm LIVE login assets are the pre-release hashes.
7. Confirm order/invoice counts match the pre-release snapshot.
```

Do not use GH-15 `down()` as the first rollback.

---

## 6. Database acceptance gate

```text
DATABASE CHANGES: YES
SCHEMA MIGRATIONS CREATED: YES
DATA MIGRATION OR BACKFILL: NO
PRODUCTION DEPLOYMENT PROCEDURE: BLOCKED
HARDCODED ID SAFETY: NOT APPLICABLE
DATABASE MIGRATION POLICY: PASS on TEST; LIVE pending authorization and LIVE migrate:status
```

TEST already migrated. LIVE remains blocked. STOP.
