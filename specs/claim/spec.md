# Claim module — specification

Date: 2026-12-17
Mode: FLAT (changed during implementation, see "As built")
Legacy source: `docs/claim_module/` (11 migrations, Scope Sheet children deferred)

## Goal

Port the legacy claim tables into Laravel 13 / PHP 8.6 and expose full claim CRUD on the web
(Inertia) and API (Sanctum JSON) surfaces. Claim intake can resolve or create catalogue companies
on the fly through reusable Shared ports, and the Claim customer contract requires first name,
last name, e-mail and cell phone.

## Scope

### In

- `claims` table with the legacy columns reconciled to the current schema plus:
  - nullable `customer_id` FK to `customers` (the claimant);
  - nullable `insurance_company_id`, `public_company_id`, `mortgage_company_id` FKs to the three
    company catalogues;
  - `company_data_id` nullable FK replacing the missing `company_signatures` table, plus a nullable
    `signature_path` snapshot string.
- All legacy child tables as migrations/models/relations:
  `claim_alliances`, `claim_customer_signatures`, `docusign_claims`, `claim_cause_of_loss`,
  `claim_public_adjusters`, `claim_agreement_alliances`, `claim_agreements`, `claim_agreement_fulls`.
- Claim CRUD (index/create/store/show/edit/update/destroy/restore/bulk-delete/bulk-restore) on both
  surfaces, with nested create/update handling of related rows.
- Shared ports, DTOs and adapters for:
  - `InsuranceCompanyDirectory`, `PublicCompanyDirectory`, `MortgageCompanyDirectory`
    (`findByUuid`, `findOrCreate` case-insensitive by name);
  - `CustomerDirectory` (`findByUuid`, `findOrCreate`; contract requires first name, last name,
    e-mail and cell phone);
  - `PropertyDirectory` (`findByUuid`, `create` through the existing ownership action).
- Claim permissions in `Shared\Domain\Enums\Permission` matching seeded names.
- Row-level access policy: a non-manager (no `DELETE_CLAIM`) only sees/edits claims assigned to
  them (`user_id_ref_by`). Managers (`DELETE_CLAIM`) see all.

### Out / deferred debt

- Scope Sheet children (`docs/claim_module/scope_sheet_hijos/`).
- `claim_services`: references a `service_requests` table that does not exist.
- `company_signatures`: replaced by `company_data_id` + `signature_path` snapshot.
- Dedicated sub-resource endpoints (nested writes ship with the claim).
- Frontend React screens/hooks (generated TypeScript types are produced by codegen).
- Claim export route (permission exists in the seeded matrix).

## Domain invariants

1. A claim's customer must provide non-empty first name, last name, e-mail and cell phone. An
   existing customer missing a last name or cell phone is refused with a 422 (Customers module
   stays unchanged; its `cell_phone` remains optional).
2. `policy_number` is a required non-empty string. `claim_internal_id` is optional on create: the
   server numbers it `AQ-000123` when it is left out. An update cannot blank either one.
3. `number_of_floors`, when present, is a non-negative integer.
4. `date_of_loss`, `claim_date`, `work_date`, when present, are valid `Y-m-d` dates.
5. A claim always references an active property, type damage, claim status and referencing user.
6. A non-manager only reaches claims where `user_id_ref_by` is their own uuid.

## HTTP contract

- Web: `/claims` behind `web`, `auth`, `verified`, `throttle:60,1`, permissions `*_CLAIM`.
- API: `/api/claims` behind `auth:sanctum`, `account.active`, `throttle:60,1`, `whereUuid`.
- Store/update accept for each of the three companies either `{x}_uuid` or inline `{x}` object
  (mutually exclusive). Inline creation is find-or-create by case-insensitive squished name.
- Store/update accept `customer_uuid` or inline `customer` (all four fields mandatory);
  `property_uuid` or (store only) inline `property` (created with the customer as owner).
- Responses are Spatie Data allowlists; never numeric ids, never raw models.

## As built (2026-12-17)

Where this differs from the sections above, this section and `src/Modules/Claims/ARCHITECTURE.md` win.

- FLAT: only the invariants trigger holds.
- Adapters live in the module that owns the data, not in `Shared`.
- The row scope is lifted by a new `MANAGE_ALL_CLAIM` permission, not by `DELETE_CLAIM`.
- A claimant must be on the property; an unlinked one is added as co-owner or additional signer.
  Adding an **existing** customer to a property needs `UPDATE_PROPERTY` (2026-12-17); a customer
  registered by the same request does not.
- A new claimant is created, never matched by e-mail: a taken e-mail answers 422 and the user picks the record.
- Nested writes cover causes of loss and alliance assignments. Signatures, DocuSign envelopes and PDF
  documents have schema and models only, so no request can write a file path.
- CSV, XLSX and PDF export is included.
- Creation takes `signers` (co-owner, additional signer) besides the claimant; updates do not.
- Added later the same day: on creation the company agreement is generated in the queue and then the
  signers and the office are e-mailed; public adjuster assignment with a queued
  PDF from the adjuster's template, and a signed link to that PDF.
- Added by the 2026-12-17 audit: a claim manager can request a missing agreement
  (`POST /claims/{uuid}/agreement`); only the signers are e-mailed then.
