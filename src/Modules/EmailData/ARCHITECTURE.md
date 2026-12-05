# EmailData — ARCHITECTURE.md

mode: FLAT

## Why FLAT

One global reference catalogue (`email_data`): validation, a unique name and soft delete. No state
machine, second aggregate, tenancy rule or replaceable persistence.

## Triggers evaluated (0-1 of 4 to stay FLAT)

- [ ] ≥3 models with business rules
- [ ] Invariants (state machine, lifecycle, precondition)
- [ ] Tests that need to swap out persistence or an external service
- [ ] Roadmap: extraction to a microservice

## Boundaries

- `Models/EmailData.php` extends `Shared\Infrastructure\Persistence\Catalog\CatalogModel`: uuid,
  soft deletes, audit of the fillable columns, the search columns and the unique save.
- Reads and audited bulk writes go through `CatalogBuilder`.
- `Support/EmailDataValidation.php` is the single write contract for create and update.
- The natural key is `email`: `email:rfc`, lower-cased before it is checked and stored, so the
  unique index is case-insensitive for every app write. `type` is optional free text and may repeat,
  as may `phone`.
- These are company mailboxes, not customer data, so the audit trail records email, phone, type and
  description. Storing a person's private address here would put it in the audit log.
- Nothing reads these records to send mail yet.
- `Data/` is the only response shape and never carries a numeric id.
- `Http/Controllers/Api/` is the Sanctum surface (`/api/email-data`): same requests, data and
  permissions as the web.
- `availability` (web and API) is a hint while typing, for users who can create or update. A
  taken address blocks; a shared phone only warns.
- Migrations and the factory live in the project's `database/` folder (FLAT layout).

## Frontend

- `Pages/EmailData/` are thin entry points over the shared `resources/js/Modules/Catalogs`
  screens, configured by `EMAIL_DATA` in `definitions.ts`.
- The client checks the address format only, never a provider allowlist: any company domain is
  valid. The availability probe waits until the value is a complete address.

## Security and consistency

- Every route is behind `auth`, `verified`, `throttle:60,1` and one `*_EMAIL_DATA`
  permission. On a fresh install SUPER_ADMIN and ADMIN hold them. An existing install grants ADMIN
  through `CatalogRoleGrantsSeeder`.
- The catalogue is global, so there is no owner check.
  `user_id` records who added a row; it is not ownership.
- A deleted record keeps its address: restore it rather than creating it again.

## Accepted debt

- No export: not requested.
