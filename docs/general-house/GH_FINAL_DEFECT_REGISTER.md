# General House — Final Defect Register

**Audit date:** 2026-11-25 · TEST verification only · **No fixes applied**

Severity: **S1** blocker · **S2** high · **S3** medium · **S4** low / docs · **RISK** accepted residual · **UNVERIFIED** visual/manual

---

## Confirmed defects

### D-GH-F-001 — LangParity key order mismatch in `gh.php` (S2)

| Field | Detail |
|-------|--------|
| Severity | **S2** (shared release gate fails) |
| Status | **Resolved 2026-11-25** (AR `import.errors` key order aligned to EN; `LangParityTest` PASS) |
| Symptom | `Tests\Feature\LangParityTest` fails: AR vs EN key **order** differs for `import.errors.emirate_not_found` vs `import.errors.geo_path_invalid`. Keys exist in both files; values OK. |
| Affected files | `lang/ar/gh.php`, `lang/en/gh.php`, `tests/Feature/LangParityTest.php` |
| Reproduction | `php artisan test --filter=LangParityTest` |
| Impact | Blocks “clean shared suite” claim; translation runtime unaffected if keys present |
| Fix direction (not applied) | Align nested key order AR↔EN under `import.errors` |

### D-GH-F-002 — Quick-action success does not refresh board tab counters (S3)

| Field | Detail |
|-------|--------|
| Severity | **S3** |
| Status | **Resolved 2026-11-25** (`data-gh-tab-key` / `data-gh-tab-count` + JS sync after confirm) |
| Symptom | After successful JSON pickup/delivery confirm, JS removes the card and updates **zone group** count only. Global tab badge / dashboard counters remain stale until full reload. |
| Affected files | `resources/js/pages/gh-driver-quick-actions.js` (`removeCardFromBoard`), driver/admin board views that render tab counts |
| Reproduction | Open driver board → complete quick pickup/delivery → observe tab totals vs remaining cards without reload |
| Impact | Operators may act on stale counts; order cards themselves update |
| Related acceptance | Owner §3 “Order cards and dashboard counters remain consistent” → **CONDITIONAL** |

### D-GH-F-003 — No `expected_remaining_due` handshake on ONLINE quick/full confirm (S3)

| Field | Detail |
|-------|--------|
| Severity | **S3** |
| Status | **Resolved 2026-11-25** (optional `expected_remaining_due`; quick modal + legacy delivery form; stale → 422; test added) |
| Symptom | Modal shows `remaining_due` from context GET. Confirm for ONLINE records **server-locked current** remaining, not a client-asserted amount. Concurrent manager payment between open and confirm can charge a **different** amount than the driver last reviewed, without a stale-balance 409/422 keyed to expected amount. CASH is safer (explicit posted amount; reject if > remaining). |
| Affected files | `GhDriverDeliveryPaymentService`, `DriverWorkspaceController` quick JSON, `gh-driver-quick-actions.js`, `OrderLogisticsController::confirmDelivery` |
| Reproduction | Fixture: ISSUED unpaid invoice; open delivery quick modal; in parallel record confirmed payment reducing balance; confirm ONLINE → payment uses new remaining (may be zero skip or lower amount) without “stale UI” error |
| Impact | Rare race; financial integrity preserved (no overpay); UX/review mismatch possible |
| Note | Row locks + remaining recompute **inside** txn **do** prevent over-collection; gap is **equality to reviewed amount**, not SSOT safety |

### D-GH-F-004 — Dual “GH-10” naming (financial vs Board Card Stack) (S4)

| Field | Detail |
|-------|--------|
| Severity | **S4** documentation / process |
| Status | Confirmed |
| Symptom | `docs/general-house/GH10_*.md` + routes “Phase GH-10” = financial corrections. Task **GH-10 Board Card Stack** is unrelated UI. Operators/auditors may mis-scope releases. |
| Affected files | `docs/general-house/GH10_*.md`, `ORDER_BOARD_V2.md`, `routes/web.php` comments, `docs/TASKS.md` |
| Reproduction | Search repo for `GH-10` |
| Impact | Release packaging / communication risk only |

---

## Potential risks (not scored as open bugs)

### R-GH-F-001 — Custody-only cash without issued invoice (legacy full page)

| Field | Detail |
|-------|--------|
| Class | **RISK** (policy-preserved) |
| Behavior | Driver full-page delivery can record custody cash with **no** invoice payment when feature rules allow; quick modal **hides** payment UI when no ISSUED unpaid invoice and does not create collections in that case. |
| Evidence | `DriverCashCustodyTest::no invoice cash records custody only`; `DriverQuickActionModalTest` hides payment without issued invoice |
| Owner action | Accept as known custody path, or authorize a future policy change (out of scope for this audit) |

### R-GH-F-002 — Mixed working tree blocks isolated LIVE cut

| Field | Detail |
|-------|--------|
| Class | **RISK** |
| Behavior | ~165 dirty paths include attendance/clock, Gross, auth, fonts `.htaccess`, etc. alongside GH-01…11 |
| Impact | Accidental LIVE deploy of unrelated changes |
| Mitigation | Use `GH_LIVE_RELEASE_READINESS.md` file inventory; do not deploy whole tree |

### R-GH-F-003 — Geo / Care migrations irreversible nuances on LIVE

| Field | Detail |
|-------|--------|
| Class | **RISK** |
| Behavior | ENUM role add; emirates/areas seed; zone FK nullability sequence; GH-09 sequence tables — see migration inventory |
| Impact | LIVE migrate without backup/approval violates AGENTS §3.0 |

### R-GH-F-004 — APP_ENV=production on TEST host

| Field | Detail |
|-------|--------|
| Class | **RISK** (ops labeling) |
| Behavior | `.env` labels production while DB is `d14098_general` TEST |
| Impact | Tooling may treat host as LIVE; humans must continue TEST-only discipline |

---

## Unverified visual requirements

| ID | Item | Why unverified |
|----|------|----------------|
| U-GH-F-001 | Stack peek geometry (~25%), Expand/Collapse a11y, reduced-motion | Screenshots/browser captures forbidden this audit |
| U-GH-F-002 | Quick modal layout at 375/768/1280 AR RTL + EN LTR | Same |
| U-GH-F-003 | Typography / input-value color compliance on new GH forms | Automated keys present; visual gate not run |
| U-GH-F-004 | Large production-like board density with stacks | No large fixture load test |

Automated AR/EN string presence for stacks/quick modal: covered in feature tests → **not** a visual pass.

---

## Priority order remaining

1. ~~D-GH-F-001…003~~ **done 2026-11-25**  
2. **D-GH-F-004** Doc rename aliases for financial vs UI GH-10  
3. Owner decision on **R-GH-F-001** custody-only cash  
4. Isolate WT (**R-GH-F-002**) before any LIVE package  
5. Owner visual checklist (**U-GH-F-001…004**)

---

## Explicit non-defects (verified OK)

- Payment idempotency keys prevent duplicate payments on retry  
- PENDING payments excluded from `remaining_due`  
- Driver cannot confirm another driver’s assigned orders (policy + tests)  
- Care cannot mutate route sequence  
- Stacks absent on driver board and outside Daily Movement  
- Atomic delivery confirm + payment in one DB transaction  
- Legacy full-page confirm still works  
