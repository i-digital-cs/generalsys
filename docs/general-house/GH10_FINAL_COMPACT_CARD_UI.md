# GH-10 — Final Compact Card UI (TEST)

**Date:** 2026-11-29  
**Environment:** TEST only  
**Status:** Implemented and measured — awaiting owner visual acceptance  
**Constraints:** UI/CSS only · no grouping/sequence/logic changes · no migrations · no LIVE/commit/push · no screenshots

---

## Intent

Customer grouping logic is correct. This change redesigns the **individual order card** (and group chrome around it) to match the compact reference — not merely restyling the outer cream wrapper.

---

## What changed

| Area | Change |
|---|---|
| `resources/views/gh/partials/order-card.blade.php` | Compact head row (ref ↔ status); same operational fields retained |
| `resources/views/gh/partials/order-customer-group.blade.php` | Peeks rendered **behind/below** front card; comment updated |
| `resources/scss/_general-house.scss` | Compact card density; no schedule panel; no peer height stretch; tighter group header/peeks/expanded gap |
| `public/build/*` | Vite rebuild (CSS hashes) |

**Unchanged:** `customerIdGroupUnits()`, GH-09 sequence services, controllers, queries, DB, permissions, quick-action JS contracts.

---

## Visual rules implemented

### Order card (standalone + grouped)

- Reference at **inline-start** (RTL = right); status/badges at the opposite end.
- Compact identity row: small `#seq`, customer (standalone only), address.
- Schedule on one line; **oversized appointment background panel removed**.
- Quiet created/type meta kept (inline when space allows).
- Compact overdue / invoice / status badges.
- Small action buttons in one horizontal row; separators removed.
- Grouped cards omit shared customer name (header owns it); address stays per card.
- Natural height (`height: auto`); board grid uses `align-items: start` (no empty stretch).

### Customer group

- One cream outer container.
- Compact header (~24–30px): name + count + Show/Hide.
- White foreground card; decorative peeks **behind and slightly below**.
- Expanded: peeks off; cards stacked with ~6–8px gap; each keeps its actions.
- Single-order customers remain standalone (no group chrome).

---

## DOM / computed layout measurements

Fixture: compact markup + active RTL CSS (`app-BgS1aEZc.css`).  
Method: Chrome DevTools Protocol `getBoundingClientRect` + `getComputedStyle` (no screenshots).  
Viewport widths: **320 / 360 / 390** px.

### Collapsed

| Width | Standalone `.gh-order-card` h | Group header h | Group front `.gh-order-card` h | Overflow-X |
|---:|---:|---:|---:|---|
| 320 | **113.6** | **24.0** | **110.8** | none |
| 360 | **99.2** | **24.0** | **110.8** | none |
| 390 | **99.2** | **24.0** | **96.4** | none |

Target check (360px): card ≈ **100–125px** (measured 99–111); header ≈ **24–30px** (measured **24**). Internal padding ≈ **8–10px** on board items. Long addresses/warnings may grow height intentionally.

### Expanded (390px)

| State | Group item height |
|---|---:|
| Collapsed | 154.4 |
| Expanded | 244.9 |

Expanded height increases by a second compact card (~90px + gap); peeks disabled; no fixed empty container.

---

## Regression

```text
php artisan test --filter='Gh10NonConsecutive|Gh09Gh10|OrderBoardCardStack|OrderBoardV2|OrderSequence|DriverQuick|Gh09V2'
→ PASS (79 focused tests across the two batches: 49 + 30)
vendor/bin/pint --dirty → passed
npm run build → passed
```

Verified: non-consecutive grouping unchanged; singles without group chrome; collapsed default; actions/quick-action markers intact; GH-09 sequence suites green.

---

## Active TEST assets

| Item | Value |
|---|---|
| JS | `assets/app-BXvWc-Rv.js` (HTTP **200**) |
| CSS LTR | `assets/app-DUKHxK-W.css` (HTTP **200**) |
| CSS RTL | `assets/app-BgS1aEZc.css` (HTTP **200**) |

Hard-refresh if an older CSS hash is cached.

---

## End-of-step

```text
Task ID: GH-10 final compact card UI
Automated tests: PASS
DATABASE CHANGES: NO
UI/UX: implemented to compact reference — owner visual UAT required
Next: owner acceptance on TEST — no LIVE
```

**STOP** — awaiting owner visual acceptance.
