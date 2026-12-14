# GH-17A — Final Acceptance Matrix

**Date:** 2026-12-14  
**Environment audited:** TEST `https://generalsys.idigital-cs.com`  
**LIVE:** `https://system.genral.net/` — not deployed  
**Owner UAT already recorded:** Care operational 10/10 PASS; GH-15F/GH-16 8/8 PASS

Broader Roles & Permissions work remains deferred.

---

## 1. Automated suite totals

### Full GeneralSys PHPUnit

```text
php artisan test --no-coverage --display-skipped
Tests:    8 skipped, 1846 passed, 0 failed (19555 assertions)
Duration: 128.50s
```

| Result | Count |
|--------|------:|
| Passed | 1846 |
| Failed | 0 |
| Skipped | 8 |

#### Skip reasons (default suite; phpunit.xml forces sqlite `:memory:`)

| Test | Reason |
|------|--------|
| `DriverCashSettlementConcurrencyTest` mysql parallel full settlements | Isolated disposable `MYSQL_TEST_DATABASE` (`MYSQL_TEST_DISPOSABLE=1`) not configured in the default PHPUnit process |
| same test, partial settlements | same |
| same test, reversals | same |
| same test, idempotency key | same |
| `GeoAppCutoverTest` existing test zones 1/2 | TEST inventory zones 1/2 are not present in sqlite scratch DB |
| `GeoManagementUxTest` existing inventory zone 1 | TEST inventory zone 1 not present in sqlite scratch DB |
| `MultiCountryGeoUatTest` existing inventory zone ids | sqlite has no TEST inventory zones id=1/2 |
| `RiskGross001ConcurrencyTest` mysql parallel first write | Isolated `MYSQL_TEST_DATABASE` + pcntl required; default PHPUnit also stays on sqlite |

These skips are environment gates, not functional failures.

### Gated disposable MariaDB follow-up

Scratch database `d14098_ghconc` on MariaDB 11.4.14. The scratch user can see only `d14098_ghconc` and `information_schema`, not `d14098_general`. Marker table `gh_disposable_concurrency_marker` was present. `d14098_general` counts stayed `orders=15 users=33 acceptance=6` before and after.

```text
MYSQL_TEST_DATABASE=d14098_ghconc MYSQL_TEST_DISPOSABLE=1 \
  php artisan test --filter=DriverCashSettlementConcurrencyTest --display-skipped
Tests: 9 passed, 0 failed, 0 skipped
MySQL variants: 4/4 PASS
```

Gross MySQL fork remained skipped even with `MYSQL_TEST_DATABASE` set, because that test also requires `config('database.default') === 'mysql'` and PHPUnit keeps sqlite. That skip is outside the GH-15–GH-16 release set.

---

## 2. Concurrent Accept and sequence (isolated MariaDB)

No dedicated PHPUnit class exists for GH Accept/sequence InnoDB races. GH-17A ran an isolated `/tmp` verifier against `d14098_ghconc` only. It used `migrate:fresh` on that scratch DB, never on `d14098_general`.

| Race | Workers | Outcome | Result |
|------|---------|---------|--------|
| Concurrent Accept of one ACTION order | 4 Manager processes | all `accepted`; status `PICKUP`; **1** acceptance row; arrangement `PENDING` | **PASS** |
| Concurrent sequence apply, same `expected_revision` | 2 Manager processes, reversed orders | one `ok:1`, one `http:409:stale_revision`; revision `0 → 1` | **PASS** |

Duplicate Accept is idempotent under InnoDB row lock. Stale sequence writers lose with 409. Only one revision increment is stored.

---

## 3. Acceptance matrix

| Area | Evidence | Result |
|------|----------|--------|
| 101 staged files in-scope | `GH17_RELEASE_INVENTORY.md` | PASS |
| No secrets/backups/credentials in staged set | inventory scan | PASS |
| Full-app regression | 1846 passed / 0 failed / 8 skipped | PASS |
| GH lifecycle Later/Action/Pickup/Working/Delivery/Completed | GH suite + GH-15 tests | PASS |
| 08:00 Dubai Later→Action + catch-up | GH-17 scheduler audit | PASS |
| Order Accept + Pending Arrangement | GH-15 tests + MariaDB 4-way Accept | PASS |
| Sequence persistence / undo / stale revision | GH-15D/E + MariaDB sequence race | PASS |
| Cross-role sequence sync | GH-15E + owner UAT | PASS |
| Customer grouping outside sequence | GH-10 tests + owner UAT | PASS |
| Strict Daily Movement dates | GH-15B + owner UAT | PASS |
| Driver tabs GH-15F | GH-16 tests + owner UAT | PASS |
| Care employee-list visibility | EmployeeCrudTest + owner UAT | PASS |
| Assistant restrictions preserved | EmployeeCrudTest Assistant exclusion | PASS |
| Pricing / invoice / payment | full suite Invoice/Payment/Gh14 tests | PASS |
| Role isolation Manager/Driver/Care | GH suite | PASS |
| TEST assets active | GH-16/GH-17 curl evidence | PASS |
| LIVE still on baseline assets | LIVE login hashes = `e462715` | PASS |
| LIVE schema / cron / git | inaccessible | **BLOCKED** |
| Uncommitted release set | HEAD still `e462715` | **BLOCKED** |
| Owner LIVE deploy authorization | not given | **BLOCKED** |

---

## 4. Release verdict

| Gate | Result |
|------|--------|
| TEST functional readiness | **PASS** |
| Full-app automated regression | **PASS** |
| Isolated MariaDB Accept/sequence races | **PASS** |
| Migration plan documented | **PASS** |
| LIVE release | **BLOCKED** |

LIVE remains blocked until the owner authorizes a commit and a LIVE-account deploy, LIVE `migrate:status` / backup / cron are verified on that account, and the GH-15 migration is applied under maintenance.

```text
Task ID: GH-17A
Commands: staged inventory; php artisan test --display-skipped; disposable MariaDB cash concurrency; isolated Accept/sequence races; TEST row-count check
Automated tests: PASS (1846 passed, 0 failed, 8 skipped)
UI/UX: N/A (audit only; no screenshots)
Next task allowed: no — STOP. Await owner authorization.
```

STOP. No commit, push, deploy, or LIVE change.
