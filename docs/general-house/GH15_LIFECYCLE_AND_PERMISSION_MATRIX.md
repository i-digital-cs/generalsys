# GH-15 Lifecycle and Permission Matrix

**Environment:** TEST  
**Lifecycle:** `LATER → ACTION → PICKUP → WORKING → DELIVERY → COMPLETED`  
**GH-15A:** Attention tab removed. Pending visibility is unified for Manager, Customer Care, and the currently assigned Driver.  
**GH-15B:** Daily Movement is restricted to today’s Asia/Dubai scheduled Pickup and Delivery dates. Overdue tasks remain on Pickup / Delivery and in the canonical sequence.  
**GH-15C:** Driver Movement History is hidden. The old history URL redirects to driver Daily Movement.

ACTION is a persisted status. Pending Arrangement is an operational flag on a Pickup task, not a lifecycle status.

---

## 1. Lifecycle diagram

```text
                 create future / same-day before 08:00 Dubai
                              │
                              ▼
                           LATER
                              │  scheduler 08:00 Asia/Dubai
                              │  (same-day create at/after 08:00 enters ACTION)
                              ▼
                           ACTION
                              │  Accept (Manager / Customer Care / assigned Driver)
                              ▼
                           PICKUP  ── pending arrangement ──► arranged Pickup
                              │  confirm pickup (blocked while pending)
                              ▼
                           WORKING
                              │  existing Working → Delivery rules
                              ▼
                          DELIVERY
                              │
                              ▼
                          COMPLETED

Side paths preserved: CANCELLED, hold (`auto_promote_held`), reschedule, failed pickup/delivery, invoice/payment.
```

---

## 2. Automatic transitions

| From | To | Trigger | Automatic? |
|------|----|---------|------------|
| — | LATER | Create for a future pickup date, or same-day create **before 08:00 Dubai** | Yes (initial status) |
| — | ACTION | Same-day create **at/after 08:00 Dubai** | Yes (initial status) |
| LATER | ACTION | `gh:promote-pickup-eligible` at/after 08:00 Dubai on pickup date, including catch-up | Yes |
| LATER | PICKUP | — | **No** |
| ACTION | PICKUP | Explicit Accept | **No automatic** |
| PICKUP | WORKING | Confirm pickup after arrangement | Manual |
| WORKING | DELIVERY | Existing same-day +2h / future-day 08:00 Dubai | Yes (unchanged) |
| Held LATER | ACTION | — | **No**, while `auto_promote_held` |

---

## 3. Role permission matrix

| Action | Manager | Customer Care (Service) | Assigned Driver | Other Driver | Employee |
|--------|---------|-------------------------|-----------------|--------------|----------|
| View orders board | Yes | Yes | Own workspace only | Own workspace only | No |
| Action lifecycle tab | Yes | Yes | Own assigned Action | Hidden | No |
| Create order (pickup driver required) | Yes | Yes | No | No | No |
| Accept Action order | Yes | Yes | Own assignment only | No (403) | No |
| See pending Pickup on Daily / Pickup lists | Yes, Daily only if scheduled today | Yes, Daily only if scheduled today | Own assigned pending immediately; Daily only if scheduled today | Hidden | No |
| Arrange pending Pickup | Selected driver | Selected driver | Own assigned pending | Cross-driver rejected | No |
| Open Daily Movement | Only with a selected driver | Only with a selected driver | Own Daily | Own Daily | No |
| All Drivers Daily | Hidden + server redirect | Hidden + server redirect | N/A | N/A | No |
| GH-09 V2 reorder | Any selected driver | Selected driver’s eligible tasks | Own eligible tasks only | Cross-driver 422/403 | No |
| Legacy pickup/delivery reorder endpoints | Yes | Yes (`mayOperate`) | 403 | 403 | No |
| Sequence undo | Yes | Yes | 403 | 403 | No |
| Confirm pickup | Yes, after arrangement | Yes, after arrangement | Own arranged/visible pickup | No | No |
| Confirm pickup while pending | Rejected | Rejected | Rejected | Rejected | No |
| Reassign drivers | Yes | Yes | No | No | No |
| Delete order / settings / payroll-like admin | Manager rules unchanged | Forbidden (unchanged) | Forbidden | Forbidden | Forbidden |

Payroll / money visibility is unchanged. Team Leader payroll rules are outside this GH board.

---

## 4. Pending Arrangement visibility matrix

| Acceptance actor | Staff Daily (selected driver) | Currently assigned driver’s Daily / Pickup lists | New driver after reassignment | Other drivers | Pickup confirm |
|------------------|-------------------------------|--------------------------------------------------|-------------------------------|---------------|----------------|
| Manager | Top, pending treatment | Immediately visible; driver may arrange | Immediately visible to new driver | Hidden | Blocked until arranged |
| Customer Care | Top, pending treatment | Immediately visible; driver may arrange | Immediately visible to new driver | Hidden | Blocked until arranged |
| Assigned Driver | Top, pending treatment | Immediately visible; driver may arrange | Immediately visible to new driver | Hidden | Blocked until arranged |
| Legacy PICKUP with no acceptance row | Visible, not pending | Visible, confirmable | Existing reassignment rules | Hidden | Allowed |
| WORKING → DELIVERY | Delivery task, no pending treatment | Normal delivery visibility | Existing delivery reassignment | Hidden | N/A |

Arrangement completion requires an explicit sequence save that includes the pending task key in `arranged_pending_keys`. After that:

- `arrangement_status = SEQUENCED`
- `driver_visible = true`
- `sequenced_by` / `sequenced_at` persisted
- Pending visual treatment removed
- Canonical sequence synchronized for authorized roles

---

## 5. Driver filtering rules

| Surface | All Drivers | Specific driver |
|---------|-------------|-----------------|
| Later / Action / Pickup | All matching rows | `pickup_driver_id` |
| Delivery | All matching rows | `delivery_driver_id` |
| Daily Movement tab | Hidden | Today’s Dubai Pickup tasks of that pickup driver + today’s Dubai Delivery tasks of that delivery driver |
| Tab counters | Match the same filter | Match the same filter |
| Sequence / AJAX / refresh | Sequence without a driver redirects to Pickup | Scoped to `ops_driver_id` |
| Driver workspace | N/A | Always the authenticated driver; other drivers’ tasks, counts, and sequence are not exposed |
| Driver Movement History | N/A | Hidden. `GET /service/gh/driver/history` redirects to Daily Movement |
| Working / Completed | All | Pickup **or** delivery assignment equals selected driver |

Obsolete `tab=attention` URLs redirect to Pickup and keep `ops_driver_id` when a driver is already selected.

---

## 6. Sequence permissions (GH-09 V2)

- SSOT: `gh_ops_task_positions` + `gh_ops_global_revisions`.
- Manager and Customer Care may arrange the selected driver’s eligible tasks.
- Driver apply forces `filter_driver_user_id` to the authenticated driver.
- Daily sequence membership is that driver’s **today’s Dubai** eligible tasks (pending keys included only when Daily-eligible for that actor).
- Daily reorder merges into the full canonical sequence. Overdue tasks and other drivers keep their positions.
- Submitted keys must equal that driver’s current Daily membership.
- Other drivers’ relative order is preserved by merge.
- Duplicate task keys, stale revision, and incomplete membership are rejected.
- Undo restores task positions **and** the acceptance snapshot.

---

## 7. Attention tab

GH-15A removed the Attention tab. No replacement alerts tab, panel, or widget was added. Overdue Pickup remains on Pickup. GH-15B excludes overdue Pickup / Delivery from Daily Movement. Failed-attempt records, warnings on cards, and audit history are unchanged.

The **Action** tab remains the lifecycle queue of `status = ACTION` orders.
