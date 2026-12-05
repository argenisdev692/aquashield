# ClaimStatuses — ARCHITECTURE.md

mode: FLAT

## Why FLAT

One global reference catalogue (`claim_status`): validation, a unique name and soft delete. No state
machine, second aggregate, tenancy rule or replaceable persistence.

## Triggers evaluated (0-1 of 4 to stay FLAT)

- [ ] ≥3 models with business rules
- [ ] Invariants (state machine, lifecycle, precondition)
- [ ] Tests that need to swap out persistence or an external service
- [ ] Roadmap: extraction to a microservice

## Boundaries

- `Models/ClaimStatus.php` extends `Shared\Infrastructure\Persistence\Catalog\CatalogModel`: uuid,
  soft deletes, audit of the fillable columns, the search columns and the unique save.
- Reads and audited bulk writes go through `CatalogBuilder`.
- `Support/ClaimStatusValidation.php` is the single write contract for create and update.
- `background_color` is stored data, not a UI token: `#RRGGBB`, upper-cased, or null. Text
  contrast is not enforced on user input.
- The permission suffix is `CLAIM_STATU`, the name `RolePermissionSeeder` already declared.
  Renaming it needs a data migration.
- `Data/` is the only response shape and never carries a numeric id.
- `Http/Controllers/Api/` is the Sanctum surface (`/api/claim-statuses`): same requests, data and
  permissions as the web.
- `availability` (web and API) is a hint while typing, for users who can create or update. A
  taken name blocks.
- Migrations and the factory live in the project's `database/` folder (FLAT layout).

## Frontend

- `Pages/ClaimStatuses/` are thin entry points over the shared `resources/js/Modules/Catalogs`
  screens, configured by `CLAIM_STATUSES` in `definitions.ts`.
- The `color` field kind picks black or white text for the stored fill (never below 4.58:1), so
  the unenforced contrast above does not make a status unreadable.
- The preset swatches in `definitions.ts` repeat the `ClaimStatusSeeder` palette.

## Security and consistency

- Every route is behind `auth`, `verified`, `throttle:60,1` and one `*_CLAIM_STATU`
  permission. On a fresh install SUPER_ADMIN holds all, ADMIN manages and TECHNICAL_SERVICES
  reads. An existing install gets the last two through `CatalogRoleGrantsSeeder`.
- The catalogue is global, so there is no owner check.
- The name is unique case-insensitively in validation; the database index is exact-match.
- A deleted record keeps its name: restore it rather than creating it again.

## Accepted debt

- No export: not requested.
