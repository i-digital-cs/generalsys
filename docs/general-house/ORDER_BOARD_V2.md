# GH Order Board V2.4 / GH-04 — status → tab mapping

UI-only filters. Persisted lifecycle remains `GhOrderStateService` /
`GhOrderStatus` (`LATER → PICKUP → WORKING → DELIVERY → COMPLETED`).

**Mandatory tab order (GH-04):** Later → Action → Daily Movement → Pickup →
In Progress → Delivery → Completed.

| Tab | Admin / Manager | Driver |
|-----|-----------------|--------|
| Later | `status = LATER` | Assigned pickup driver + `LATER` outside lead window |
| Action | Attention filter (overdue pickup, missing stage driver, failed attempts) — **admin-only** | **403** / not listed |
| Daily Movement | Dubai-day operational timestamps (see below) | Same date filter scoped to my assignments |
| Pickup | `status = PICKUP` | Actionable pickups (`PICKUP` + `LATER` inside lead window) |
| In Progress | `status = WORKING` | `WORKING` where I am pickup **or** delivery driver (**read-only**) |
| Delivery | `status = DELIVERY` | Assigned delivery driver + `DELIVERY` |
| Completed | `status = COMPLETED` | `COMPLETED` where I was pickup or delivery driver |

## Daily Movement inclusion (Asia/Dubai)

An order appears once when **any** of these UTC-stored timestamps falls on the
current Dubai calendar day:

- `pickup_starts_at` (scheduled pickup)
- `scheduled_delivery_at` (scheduled delivery)
- `picked_up_at` (actual pickup activity)
- `delivered_at` (actual delivery / completion activity)

Not based on `created_at`. Future-only and yesterday-only orders are excluded.
Overdue yesterday orders remain on Pickup / Delivery / Action (admin) — not hidden.

Legacy `?tab=all` normalizes to `daily`.

## Area grouping

- Zone from `order.zone` (fallback `address.zone`).
- Area order: `zones.sort_order`, then localized name.
- Missing zone → **Unassigned area**.
- Within area: schedule datetime for the stage, then `order.id`.
- Sequence `#n` is display-only within the active area + **current page** (not a DB column).

## GH-10 Board Card Stack (Daily Movement UI)

**Name:** GH-10 Board Card Stack — UI-only customer stacks on the order board.
**Not** financial GH-10 (credit notes / refunds / payment corrections).

- **Scope:** Administrative Daily Movement tab only (`tab=daily`), including
  authorized Customer Care board access. **Driver workspace stays flat.** Other
  tabs keep flat cards.
- **Grouping:** Within each existing zone/area group, cluster by `customer_id`
  (never name/phone) while preserving relative order. Same customer in two zones
  → two stacks. Only orders on the current filtered/paginated page slice.
- **Single-order customers:** normal flat cards (no stack chrome).
- **Collapsed stack:** overlapping playing-card deck — front card fully visible
  (details + actions); up to **3** behind layers clipped to ~25% peek (real
  order reference + status); max **4** overlapping cards; `+N more` when count
  &gt; 4; behind/overflow layers are non-interactive (`inert` / `pointer-events`).
- **Expand / Collapse:** dedicated control (~250ms); expand shows all orders as
  full vertical cards with existing actions/permissions; collapse restores the
  deck without overlapping adjacent customer groups.
- **Excluded:** Driver workspace, GH-09 sequencing (`mode=sequence`), SortableJS,
  route revisions, Undo, driver list positions, sequence endpoints, permissions,
  statuses, assignments, finance, invoices, attendance, and schema — untouched.
- **i18n / a11y:** AR RTL + EN LTR labels; `role="group"`; `aria-expanded`;
  `prefers-reduced-motion` disables stack transitions.

## Pagination

- Admin: **25** orders/page (`GhOrderBoardService::ADMIN_PER_PAGE`).
- Driver: **25** orders/page (`DRIVER_PER_PAGE`).
- Tab counts remain full totals (not page-scoped).
- Area grouping applies to the current page slice.
- **GH-03:** Managers reorder a driver’s pickup/delivery list (filter by that driver; single-page only). Drivers see the persisted sequence and cannot reorder.

## Visual skin (V2.4.2)

Scoped to `.gh-order-board` only (does not change global ERP chrome):

- Cream `#F8F7EF`, navy `#101044`, yellow `#FFD329` (owner reference ops palette).
- Official GNRL logo/mark remains cyan; board uses the ops reference palette.
- **Layout:** container queries on `.gh-order-board` (`container-name: gh-board`)
  - **1** card / row — default (mobile)
  - **2** cards — `@container gh-board (min-width: 40rem)`
  - **3** cards — `@container gh-board (min-width: 64rem)` (preferred on mid desktops)
  - **4** cards max — `@container gh-board (min-width: 86rem)` (wide desktops only)
  - Never uses `auto-fill` + small `minmax` (that produced 5–6 skinny columns).
- Card structure:
  1. Header — reference (never truncated) + badges
  2. **3 unequal inline cells** `[icon][value]`: seq (fixed) | customer | address
  3. **4 unequal inline cells** `[icon][value]`: date | time | kind | type
  4. Action row — primary Open pickup/delivery + View + Maps (navy/ghost)
- Never collapses 3/4 metadata grids to a single column on mobile.
- Order references stay navy; red is reserved for the overdue badge only.

## Driver movement (restored)

V2 board originally demoted the GH-7 task entry to a generic “View” label. V2.4 restores
explicit pickup/delivery CTAs on actionable cards (`data-gh-task-action`) that open the
same `gh.driver.pickup` / `gh.driver.delivery` workspaces. Confirm/fail still run through
`OrderLogisticsController` → `GhOrderStateService` (permissions + payment rules unchanged).

Working / Later / Complete remain read-only for drivers (no Maps / no execute CTA).

## Operational drag-and-drop reorder (GH-03 / GH-09)

**Authority:** Managers only (`GhOrderAccess::mayReorderDriverLists`). Customer Care is
read-only for sequencing. Drivers have no Sortable handles and receive **403** on
mutation endpoints.

**GH-09 sequencing mode:** `?tab=pickup|delivery&mode=sequence`

- Shows **all drivers** with independent lanes (no single-driver filter required).
- Complete actionable lists (not the paginated browse board).
- Order drag within/across operational groups; group drag; auto-persist.
- Operational `operational_group_key` overrides do **not** change `address_id` / `zone_id`.
- SSOT: `GhDriverRouteSequenceService` (positions + group positions + revision + undo).
- Legacy GH-03 endpoints still work via linear compat → same SSOT.
- Driver workspace consumes the effective flattened route; no reorder UI.

## RTL / LTR (V2.4.2)

Cards use CSS logical properties (`text-align: start`, `justify-content: start`,
`margin-inline-*`, `padding-inline-*`). Metadata cells are `inline-flex` row with
DOM order `[icon][value]` — in RTL the row starts at inline-start (right), so the
icon sits at the start edge of the cell. Prefer Bootstrap logical spacing utilities.
`num-ltr` is limited to references / dates / times / sequence numbers.
