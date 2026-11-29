# GH-09 UAT Failure — Drag-and-Drop Reordering Unavailable (READ-ONLY AUDIT)

**Date:** 2026-11-25  
**Environment:** TEST only (`https://generalsys.idigital-cs.com`)  
**Mode:** **READ-ONLY** — no code changes, migrations, sequence mutations, LIVE access, screenshots, commit, or push.  
**Symptom:** Owner on mobile Admin **Daily Movement** cannot reorder orders or groups.

---

## 1. Exact root cause

**Primary (blocking):** GH-09 sequencing is **not available on the Daily Movement tab**. The “Route sequencing / ترتيب المسار” control and SortableJS handles render only when:

1. Board tab is **`pickup` or `delivery`**, and  
2. `can_open_sequencing` is true (Manager or Care can *open*; only Manager can *mutate*), and  
3. User is **not** already in sequencing mode.

Default Orders board tab is **`daily`** (`GhOrderBoardTab::normalize` → `DAILY_MOVEMENT`). On Daily Movement:

- The sequencing CTA is **not rendered** (`orders/index.blade.php` gates on `pickup|delivery`).
- Browse board is included with **`sortable => false`** (no drag handles).
- GH-10 customer **stacks** are enabled (`enableCustomerStacks` iff `tab === 'daily'`).
- Even if the owner manually adds `?tab=daily&mode=sequence`, the controller **silently clears** `mode` (does not enter sequencing).

So the owner’s UAT path (Daily Movement + mobile) never reaches GH-09 UI. Automated GH-09 tests exercise **API apply/undo** and **`tab=pickup&mode=sequence` HTML**, not “Daily Movement has a visible Reorder entry.” That is why tests stayed green while owner UAT fails.

**Secondary (discoverability / wording):** When the CTA *does* appear (Pickup/Delivery), the label is **“Route sequencing” / “ترتيب المسار”**, not the owner-expected **“Reorder” / “ترتيب الطلبات”**. Entry still requires switching tabs — no Daily CTA that deep-links into sequence mode without knowing URL query params.

**Not the root cause (verified clear):**

| Check | Result |
|-------|--------|
| SortableJS in compiled bundle | Present in `public/build/assets/app-BeeIzfFi.js` (`Sortable`, `forceFallback`, `delayOnTouchOnly`) |
| Vite HMR / stale hot file | `public/hot` absent; layout uses `@vite` → manifest |
| Manifest vs disk | `public/build/manifest.json` + `app-BeeIzfFi.js` dated 2026-11-25 11:20 UTC |
| GH-10 stacks breaking Sortable | Stacks disabled whenever `$sortable`; never wrap sequence roots; JS skips stacks inside `[data-gh-sequence-root]` |
| Manager mutate permission | `GhOrderAccess::mayReorderDriverLists` = Manager only — correct |
| Touch support (once in sequence mode) | Sortable `forceFallback` + `delayOnTouchOnly: 120` + `.hp-driver-sort-handle { touch-action: none }` |
| Mobile CSS hiding the CTA on Pickup | No `d-none` / overflow hide on the header CTA; `flex-wrap` keeps it accessible |

---

## 2. Current sequencing entry point and URL

| Item | Value |
|------|--------|
| Browse (default) | `https://generalsys.idigital-cs.com/service/gh/orders` → normalizes to **`?tab=daily`** |
| Daily Movement | `…/service/gh/orders?tab=daily` — **no sequencing CTA** |
| Visible CTA (Pickup) | Ghost button `__('gh.board.open_sequence')` → EN “Route sequencing” / AR “ترتيب المسار” |
| Pickup sequence URL | `…/service/gh/orders?tab=pickup&mode=sequence` |
| Delivery sequence URL | `…/service/gh/orders?tab=delivery&mode=sequence` |
| Exit sequencing | Link back to `?tab=pickup` or `?tab=delivery` (no `mode`) |
| Apply / Undo APIs | `POST …/orders/sequence/apply`, `POST …/orders/sequence/undo` (Manager JSON) |

**Gate code (authoritative):**

- `OrderController::index` — strips `mode=sequence` unless tab ∈ `{pickup, delivery}`.
- `GhOrderBoardService::boardForAdmin` — only then calls `boardForAdminSequencing`.
- `resources/views/gh/orders/index.blade.php` lines 23–26 — CTA only for those tabs.

Documented intentionally in `docs/general-house/ORDER_BOARD_V2.md`:  
**“GH-09 sequencing mode: `?tab=pickup|delivery&mode=sequence`”** and GH-10 stacks excluded from that mode.

---

## 3. Missing or inaccessible controls (Daily Movement)

On **Daily Movement** the owner does **not** get:

- Reorder / ترتيب الطلبات (or Route sequencing) button  
- Drag handles on orders or groups  
- Undo  
- Multi-driver sequence lanes  

They **do** get GH-10 stacks (expand/collapse) and normal browse cards — which can feel like “I can’t drag anything.”

On **Pickup / Delivery** (Manager):

- CTA appears in the page header next to “New order.”  
- Entering `mode=sequence` shows flat cards (no stacks), per-driver lanes, group grips (`data-group-handle`), order grips (`data-sort-handle`), Undo, auto-save.

Unassigned orders in sequence mode remain **non-sortable** until a driver is assigned (by design).

---

## 4. Manager permissions and visibility

| Role | Open sequence board (`mode=sequence` on pickup/delivery) | Mutate apply/undo | See CTA |
|------|----------------------------------------------------------|-------------------|---------|
| Manager | Yes (`mayReorderDriverLists`) | Yes | Yes (`mayOperate` ∩ pickup/delivery) |
| Customer Care | Yes, **read-only** hint (no `data-gh-sequence-root` / no handles) | **403** | Yes (can open; cannot drag) |
| Driver | No admin board mutate; workspace has no sequence root / handles | **403** | N/A (driver dashboard) |

Architectural note: sequencing is **list-type scoped** (`pickup` vs `delivery` driver columns). Daily Movement mixes both operational timestamps — that is why GH-09 was implemented on Pickup/Delivery lanes, not as a third Daily sequence SSOT.

---

## 5. Mobile usability findings

1. **Wrong surface:** UAT on Daily = zero sequence chrome; mobile viewport is incidental.  
2. **Label mismatch:** CTA text ≠ owner vocabulary (“Reorder / ترتيب الطلبات”).  
3. **Tab hop required:** Owner must leave Daily → Pickup (or Delivery) → tap CTA. Easy to miss on a phone tab strip.  
4. **Once in sequence mode:** Touch path is intentionally supported (`forceFallback`, touch delay, `touch-action: none` on handles). No evidence Sortable was stripped from TEST assets.  
5. **Horizontal overflow:** Board tabs use `.gh-board-tabs-scroll`; does not hide the header CTA. Stacks can increase vertical scroll but do not implement drag-reorder.  
6. **120 ms touch delay:** Acceptable; not “unavailable.”

---

## 6. GH-10 / later GH regression assessment

| Change | Impact on GH-09 |
|--------|-----------------|
| GH-10 stacks on Daily | **No Sortable regression.** Stacks only when `tab=daily` and not sortable/sequence. Reinforces Daily as browse-only. |
| GH-11 quick modals | Confirm endpoints; do not own sequence UI. |
| GH-12/13/14 | Unrelated to board sequencing. |
| Latest Vite build (incl. GH-14) | Still embeds Sortable + `initRouteSequence` via `resources/js/app.js`. |

**Conclusion:** Not a broken Sortable build. Product/UX gap: sequencing lives off Daily; owner tests Daily.

---

## 7. TEST assets serving latest build?

| Check | Finding |
|-------|---------|
| `APP_ENV` | `production` (Hostinger-style; still TEST host) |
| `public/hot` | Absent (no Vite mid-dev override) |
| Layout | `@vite(['resources/js/app.js'])` → hashed `app-BeeIzfFi.js` |
| Bundle contains Sortable / sequence init | Yes |
| Age | Built 2026-11-25 11:20 UTC on this TEST tree |

Serving latest compiled app JS for this workspace: **yes**. Asset staleness is **not** the UAT failure.

---

## 8. Proposed minimal fix (NOT applied — Phase B pending owner approval)

Prefer **discoverability**, keep SSOT as pickup/delivery sequence (avoid inventing Daily dual-list drag without a design decision):

1. **Daily Movement CTA (primary):** Always show a clear Manager button, e.g. EN “Reorder orders” / AR “ترتيب الطلبات”, linking to  
   `route('gh.orders.index', ['tab' => 'pickup', 'mode' => 'sequence'])`  
   (optional second control for Delivery). Do **not** require manual query editing.  
2. **Rename** `gh.board.open_sequence` (and Pickup/Delivery header) to the same Reorder wording so all tabs speak one language.  
3. **Optional hint** under Daily header: short text that route order is edited in Pickup/Delivery sequencing (stacks stay browse-only).  
4. **Preserve:** GH-10 stacks on Daily browse; flat cards in `mode=sequence`; geography / assignment / lifecycle unchanged; Care read-only; drivers consume order only.  
5. **Do not** silently enable Sortable on Daily browse (would conflict with stacks and mixed pickup/delivery semantics).

If owner later requires **true drag on Daily itself**, that is a separate design (two list types or a combined model) — out of scope for the minimal fix above.

---

## 9. Exact affected files (for a future Phase B)

| File | Role |
|------|------|
| `resources/views/gh/orders/index.blade.php` | CTA gate + Daily entry |
| `lang/en/gh.php`, `lang/ar/gh.php` | `open_sequence` / new Reorder copy + optional hint |
| `app/Http/Controllers/GeneralHouse/OrderController.php` | mode strip (unchanged unless Daily sequence is designed) |
| `app/Services/GeneralHouse/Orders/GhOrderBoardService.php` | `can_open_sequencing` tab gate |
| `resources/views/gh/partials/order-board-sequence.blade.php` | Handles / Undo (likely unchanged) |
| `resources/js/pages/gh-route-sequence.js` | Sortable init (likely unchanged) |
| `docs/general-house/ORDER_BOARD_V2.md` | Document Daily → sequence deep-link |
| `tests/Feature/GeneralHouse/…` | New UI discoverability tests (below) |

---

## 10. Regression test plan (Phase B)

1. **Feature:** Manager `GET ?tab=daily` asserts See Reorder / ترتيب الطلبات (or agreed key) and link target contains `tab=pickup` + `mode=sequence`.  
2. **Feature:** Manager `GET ?tab=pickup` still shows open-sequence CTA; `mode=sequence` shows `data-gh-sequence-root` + `data-sort-handle`.  
3. **Feature:** `GET ?tab=daily&mode=sequence` still does **not** activate sequence board (unless product changes).  
4. **Feature:** Care opens sequence → readonly (no apply); apply/undo → 403.  
5. **Feature:** Driver dashboard → no sequence root / handles; order of cards follows persisted sequence.  
6. **Existing:** Keep `Gh09RouteSequenceTest` (cross-group, undo, geography intact, isolation).  
7. **Existing:** `OrderBoardCardStackTest` — stacks on Daily; no stacks in sequence.  
8. **LangParity** after copy changes.  
9. **Manual owner UAT (mobile ~375):** Daily → tap Reorder → drag order + group → refresh persists → Undo → Delivery path if shipped.

---

## 11. Acceptance mapping

| Owner requirement | Current TEST state |
|-------------------|--------------------|
| Reorder orders within group | Works in **pickup/delivery `mode=sequence`** only |
| Move orders between operational groups | Same |
| Reorder entire groups | Same |
| Independent driver routes | Same (lanes) |
| Undo | Same (Manager who last wrote) |
| Persist after refresh | Same (DB positions/revision) |
| Desktop + mobile | Mobile OK **after** entering sequence; **Daily has no entry** |
| Drivers see sequence, cannot edit | PASS |
| No change to address / geo / assignment / lifecycle | PASS (by design) |
| Obvious Reorder on Daily | **FAIL** |
| No manual URL editing | **FAIL** for Daily-first workflow |
| Stacks browse / flat in sequence | PASS when sequence reached |

---

## STOP

Read-only audit complete. Awaiting owner review / Phase B authorization.

```text
Task ID: GH-09 UAT sequencing mobile audit
Automated tests: N/A (read-only)
UI/UX: N/A (audit)
Next task allowed: no until owner approves fix scope
DATABASE CHANGES: NO
```
