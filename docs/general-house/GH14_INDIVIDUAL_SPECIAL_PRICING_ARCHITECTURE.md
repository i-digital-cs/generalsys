# GH-14 — Individual Customer Special Pricing (Phase A Architecture)

**Date:** 2026-11-25  
**Mode:** **READ-ONLY DESIGN AUDIT** — no implementation, migrations, or financial changes.  
**Goal:** Preferential pricing for **individual (B2C)** customers without inventing fake B2B company contracts.

---

## 1. Current pricing architecture (as implemented)

| Layer | Behavior | Authority |
|-------|----------|-----------|
| Catalog offerings | `gh_product_offerings.standard_price` | Sellable catalog |
| B2C resolve | Always `STANDARD` from offering | `GhPricingResolver::resolvePrice` |
| B2B resolve | Active dated `gh_b2b_contracts` + `gh_b2b_contract_offerings.contract_price` | Same resolver; empty catalog if no contract |
| Order estimate lines | Resolver SSOT; client prices ignored | `GhOrderService::buildLines` |
| Physical receive | B2B OOC → review flag, zero price until staff | `GhPricingResolver` + `GhReceivedPricingReviewService` |
| Invoice draft | Unit prices + line item discounts + header `invoice_discount_type` NONE/FIXED/PERCENT | `GhInvoiceCalculationEngine` |
| VAT | Per line tax class; HALF_UP 2 dp | Engine + launch config rate |
| Min-order | Zone policy VALIDATION_ONLY / SURCHARGE + overrides | Engine |
| Issue | Snapshots names/prices/discounts onto invoice lines; draft immutable after issue | `GhInvoiceIssuanceService` |
| Customer-level % or B2C price list | **Does not exist** | — |

**Permissions today:** invoice draft/issue is **Manager** (`GhInvoicePolicy`); Care may operate orders/customers but not manage invoice drafts.

**Do not reuse B2B contracts for individuals:** contracts require `customer.type = B2B` (`GhContractService`); resolver branches on type; fake B2B would break reports, receivables grouping, tax/billing fields, and operational meaning of “شركة”.

---

## 2. Owner need (three pricing modes)

1. **Standard pricing** — catalog `standard_price` (today’s B2C).  
2. **Customer-level percentage discount** — e.g. VIP individual gets 10% off resolved unit prices (or invoice base).  
3. **Customer-specific unit prices per offering** — explicit overrides for selected catalog offerings.

Modes must compose with clear precedence, no silent stacking surprises, VAT/min-order correctness, and **issued invoices immutable**.

---

## 3. Recommended architecture (proposal — not built)

### 3.1 New concepts (names provisional)

**A. Customer commercial profile (header)** — on `gh_customers` or small side table:

| Field | Purpose |
|-------|---------|
| `pricing_mode` | `STANDARD` \| `PERCENT_OFF` \| `PRICE_LIST` (or allow PERCENT + PRICE_LIST with rules below) |
| `default_percent_off` | DECIMAL(5,2), 0–100, nullable |
| `pricing_notes` / audit | Who set preferential terms |

Prefer a side table `gh_customer_pricing_profiles` if we want history of effective periods (`effective_from` / `effective_to`) without rewriting customer rows.

**B. Customer offering prices** — `gh_customer_offering_prices`:

| Column | Notes |
|--------|-------|
| `customer_id` | B2C (and optionally B2B later — **out of scope**) |
| `offering_id` | FK sellable offering |
| `unit_price` | DECIMAL(12,2) |
| `currency` | AED |
| `status` | ACTIVE/INACTIVE |
| `effective_from` / `effective_to` | Optional dating |
| Unique | `(customer_id, offering_id, effective_from)` or single active row per offering |

### 3.2 Resolution precedence (unit price SSOT)

Extend `GhPricingResolver::resolvePrice` (and estimate / receive / invoice catalog builders) for **B2C**:

```text
1. ACTIVE customer offering price for (customer, offering, date)
      → source CUSTOMER_PRICE
2. Else catalog standard_price
      → source STANDARD
3. Then apply customer default_percent_off ONLY if mode allows
      → source STANDARD_WITH_PERCENT or CUSTOMER_PRICE_WITH_PERCENT
      (see stacking decision below)
```

**B2B path unchanged:** CONTRACT (and OOC staff review) only — no customer price list on companies in GH-14 v1.

### 3.3 Discount stacking (options for owner)

| Option | Rule | Recommendation |
|--------|------|----------------|
| **A (strict)** | Customer % **or** customer unit prices, never both | Simplest ops |
| **B** | Customer unit price is final; % applies only to STANDARD rows | Flexible |
| **C** | % always applies after unit resolve (including overrides) | Aggressive discounts |

**Propose Option B** as default for owner approval:

- Explicit customer unit price = negotiated rate (no further %).  
- STANDARD rows get `default_percent_off` when profile mode includes percent.  
- Invoice header FIXED/PERCENT discount remains Manager tool for **one-off** deals; **forbid stacking** customer % + invoice % unless Manager override flag (default: reject).

Line `item_discount_*` on invoice: keep as Manager draft edits; document that preferential customers should prefer profile/list so estimates match invoices.

### 3.4 VAT

- Preferential unit prices remain **ex-VAT** inputs to existing engine (same as standard/contract).  
- Tax class still from offering snapshot at issue.  
- No change to VAT rate source.

### 3.5 Minimum order

- Min-order validation/surcharge uses **post-discount line net** already used by invoice engine — after preferential unit prices and allowed % are reflected in line `unit_price` (or allocated discounts).  
- Prefer baking % into resolved unit price before min-order so zone thresholds stay comparable.  
- Document: customer % should not create a loophole that skips VALIDATION_ONLY floors without Manager override (existing override types stay Manager-only).

### 3.6 Historical immutability

- Issue continues to snapshot `unit_price`, names, tax class, allocated discounts onto `gh_invoice_lines`.  
- Changing profile/list later **must not** rewrite ISSUED invoices or past order estimate lines that were only advisory.  
- Optional: stamp `price_source` on invoice lines (`STANDARD` / `CUSTOMER_PRICE` / `CONTRACT` / `STAFF`) — already partially present for contract/staff.

### 3.7 Permissions

| Action | Role |
|--------|------|
| View standard catalog | Operate (existing) |
| Set customer % / price list | **Manager only** |
| Care | View preferential badge on customer/order; **cannot** edit prices |
| Invoice one-off header discount | Manager (existing) |

### 3.8 UI / ops (future Phase B+)

- Customer show: “Preferential pricing” card (mode, %, list CRUD).  
- Invoice builder: show resolved source badge; warn if draft unit ≠ live resolve.  
- Order booking (GH-08): still no garment lines required; preferential math matters at receive/invoice.

### 3.9 Reuse vs invent

| Reuse | Do not reuse |
|-------|----------------|
| `GhPricingResolver` as single resolve entry | `gh_b2b_contracts` for individuals |
| `GhInvoiceCalculationEngine` VAT/min-order | Fake B2B type flip |
| Issue snapshot pattern | Client-side price authority |
| Manager invoice policy | Care editing commercial terms |

Contract table shape (customer × offering × price × validity) is a **pattern** to copy into `gh_customer_offering_prices`, not the same tables.

---

## 4. Required migrations (proposed only)

1. `create_gh_customer_pricing_profiles_table` (or columns on `gh_customers` — owner choose versioning).  
2. `create_gh_customer_offering_prices_table` + indexes `(customer_id, offering_id)`, status, dates.  
3. Optional audit: `gh_customer_pricing_events` (actor, before/after JSON).  
4. **No** alteration of issued `gh_invoices` / lines.  
5. Schema doc update in same change when implemented.

---

## 5. Financial & operational risks

| Risk | Mitigation |
|------|------------|
| Silent underpricing | Manager-only writes; UI source badges; tests on resolve |
| Stacking % + invoice % + line discounts | Explicit stacking policy + validation |
| Estimate ≠ invoice | Same resolver for estimate/receive/invoice catalog |
| Min-order bypass via huge % | Cap % (e.g. ≤50) + existing Manager min-order overrides |
| Confusion with B2B contracts | Separate tables; B2C-only in v1; docs |
| Performance | Index customer×offering; resolve in SQL join not N+1 |
| Hostinger | Additive migrations only; no Redis |

---

## 6. Owner decisions required (GH-14)

1. Accept **Option B** stacking (unit override final; % on STANDARD only)?  
2. Profile storage: columns on `gh_customers` vs dated `gh_customer_pricing_profiles`?  
3. Allow invoice header discount together with customer %? (propose **no** by default)  
4. Max percent cap?  
5. Apply preferential prices at **estimate** and **receive**, or **invoice only**? (propose all three via resolver)  
6. B2B later: separate initiative — confirm GH-14 is **B2C-only**  
7. Authorize Phase B design freeze → implementation task only after written approval  

---

## 7. Out of scope for GH-14

- Implementing code or migrations now  
- Changing B2B contract policy  
- Gateway/online pricing  
- Payroll / Gross / Mahra pricing  

---

## STOP (Phase A)

Architecture proposal only at Phase A. **Owner approved Option C.** Implementation: `docs/general-house/GH14_PHASE_B_IMPLEMENTATION.md` (TEST, 2026-11-25).
