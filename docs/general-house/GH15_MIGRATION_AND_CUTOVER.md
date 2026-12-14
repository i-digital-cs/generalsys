# GH-15 Migration and Cutover

**Environment:** TEST `d14098_general` only  
**Migration:** `database/migrations/2026_12_13_150000_gh15_action_status_and_task_acceptance.php`  
**Schema doc:** `docs/DATABASE_SCHEMA.md`  
**Deploy command (TEST, already applied):** `php artisan migrate --force`  
**LIVE:** not migrated, not deployed

---

## 1. Backup

| Item | Value |
|------|--------|
| Path | `/home/d14098/backups/gh15_pre_phase_b_20261213T150036Z.sql` |
| SHA-256 | `6afcf59921cc759de141b3cd096034298dc36270c89b19b9d65825f33b65da87` |
| Size / lines | 15M / 35236 |
| Dump footer | `Dump completed on 2026-12-13 15:00:41` |
| Verified | Database `d14098_general`, URL TEST |

Rollback of data, if ever required, uses this dump **only after owner authorization**. Do not restore onto LIVE from this TEST backup.

---

## 2. Schema changes

### `gh_orders.status`

```text
ENUM('LATER','ACTION','PICKUP','WORKING','DELIVERY','COMPLETED','CANCELLED')
NOT NULL DEFAULT 'LATER'
```

No existing status values were rewritten. ACTION is inserted into the enum only.

### New table `gh_ops_task_acceptance`

Persists:

- acceptance actor (`accepted_by`)
- acceptance role (`accepted_role`)
- acceptance timestamp (`accepted_at`)
- pending vs sequenced (`arrangement_status`)
- driver visibility (`driver_visible`)
- arrangement actor/time (`sequenced_by`, `sequenced_at`)

Indexes / FKs verified on TEST after migrate:

- Unique `(order_id, task_type)`
- Index `(arrangement_status, driver_visible)`
- `order_id` → `gh_orders.id` **ON DELETE CASCADE**
- `accepted_by` → `users.id` **ON DELETE SET NULL**
- `sequenced_by` → `users.id` **ON DELETE SET NULL**

Pending state is **not** inferred from timestamps, UI, or a missing `gh_ops_task_positions` row.

---

## 3. Compatibility and cutover behavior

### Existing PICKUP

TEST before and after migrate:

| Metric | Before | After |
|--------|--------|-------|
| `gh_orders` | 9 | 9 |
| status PICKUP | 6 | 6 |
| status DELIVERY | 3 | 3 |
| status ACTION | 0 | 0 |
| status LATER | 0 | 0 |
| `gh_invoices` | 1 | 1 |
| `gh_payments` | 0 | 0 |
| `gh_customer_addresses` | 6 | 6 |
| `gh_ops_task_positions` | 5 | 5 |
| `gh_ops_task_acceptance` rows | n/a (table absent) | **0** |

PICKUP ids preserved: `1,4,5,7,8,9`.

Cutover rule for those rows:

- Remain `PICKUP`.
- Keep current GH-09 sequence positions.
- Remain visible under existing valid assignments.
- **No** acceptance row is fabricated.
- **Not** marked pending.
- Remain confirmable under the new pickup gate (legacy no-acceptance = visible and not pending).

### Existing Working / Delivery / Completed / financial records

Unchanged. Delivery rows 3 remain `DELIVERY`. Invoice count unchanged. No payment rows existed.

### Existing Later records

TEST currently has **zero** Later rows, so the first post-migrate scheduler ticks had nothing to promote.

If Later rows exist at a future cutover:

- Future-date Later stays Later.
- Eligible Later (pickup-date 08:00 Dubai already passed, not held) promotes to **ACTION** on the next 5-minute scheduler run.
- Held Later stays Later.
- No Later row is auto-promoted to Pickup.

Same-day orders created **before** 08:00 Dubai after this cutover enter Later, then Action at 08:00. Same-day creates at/after 08:00 enter Action immediately.

---

## 4. Rollback limitations

Migration `down()`:

1. Drops `gh_ops_task_acceptance` (acceptance/pending history is destroyed).
2. Rewrites any `ACTION` orders back to `LATER`.
3. Restores the previous status enum without `ACTION`.

Limitations:

- Rolling back after real Accept operations loses pending/acceptance audit.
- ACTION orders become Later even if they were already accepted in application terms; a rollback must be planned, not automatic.
- Sequence positions are not rewritten by `down()`.
- Data restore from the pre-migrate dump is the only full TEST recovery path and requires owner authorization plus a fresh backup of post-cutover data if any new TEST orders were created after migrate.

Do **not** run `migrate:rollback` or restore dumps against LIVE.

---

## 5. Database acceptance gate

```text
DATABASE CHANGES: YES
SCHEMA MIGRATIONS CREATED: YES
DATA MIGRATION OR BACKFILL: NO
PRODUCTION DEPLOYMENT PROCEDURE: VERIFIED (TEST migrate only; LIVE blocked)
HARDCODED ID SAFETY: NOT APPLICABLE
DATABASE MIGRATION POLICY: PASS
```

No hardcoded order IDs were used. No financial backfill. Existing TEST rows were preserved.
