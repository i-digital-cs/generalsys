# GH-11 — Driver Quick Action Modals

**Scope:** TEST driver board CTAs open a lightweight Bootstrap modal to confirm
pickup/delivery without leaving the board. Full workspace pages remain available.

**Not** financial GH-10 / GH-11 naming collisions — this is **Driver Quick Actions**.

## Behavior

- Pickup / delivery CTAs use `data-gh-quick-action` → fetch JSON context → POST
  existing `gh.orders.confirm-pickup` / `confirm-delivery` with `Accept: application/json`.
- Confirmation timestamp = **server now** (modal does not send `occurred_at`).
- Delivery payment UI appears **only** when feature flag is on **and** an **ISSUED**
  invoice has `remaining_due > 0` (confirmed payments only; PENDING excluded).
- No issued invoice / already paid → no payment collection fields in the modal
  (legacy full-page custody-only cash path unchanged).
- Driver board stays **flat** (GH-10 stacks remain Admin Daily Movement only).
- SoftDeletes, assignee gates, transaction + row locks, and payment idempotency
  keys are unchanged.
- After successful confirm, board **tab counts** update client-side
  (`data-gh-tab-count`) as well as zone group counts.
- Delivery confirms may send `expected_remaining_due` (reviewed balance). If the
  locked SSOT `remaining_due` differs, the server returns **422** (no silent ONLINE
  amount drift).

## Endpoints

| Name | Method | Purpose |
|------|--------|---------|
| `gh.driver.pickup.quick` | GET JSON | Pickup modal context |
| `gh.driver.delivery.quick` | GET JSON | Delivery modal context |
| `gh.orders.confirm-pickup` | POST | Existing; JSON when `expectsJson()` |
| `gh.orders.confirm-delivery` | POST | Existing; JSON when `expectsJson()` |
