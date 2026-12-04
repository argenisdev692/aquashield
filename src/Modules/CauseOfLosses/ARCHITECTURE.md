# CauseOfLosses — ARCHITECTURE.md

mode: FLAT

## Why FLAT

One global reference catalogue (`cause_of_losses`): validation, a unique name and soft delete. No state
machine, second aggregate, tenancy rule or replaceable persistence.

## Triggers evaluated (0-1 of 4 to stay FLAT)

- [ ] ≥3 models with business rules
- [ ] Invariants (state machine, lifecycle, precondition)
- [ ] Tests that need to swap out persistence or an external service
- [ ] Roadmap: extraction to a microservice

## Boundaries

- `Models/CauseOfLoss.php` extends `Shared\Infrastructure\Persistence\Catalog\CatalogModel`: uuid,
  soft deletes, audit of the fillable columns, the search columns and the unique save.
- Reads and audited bulk writes go through `CatalogBuilder`.
- `Support/CauseOfLossValidation.php` is the single write contract for create and update.
- `Data/` is the only response shape and never carries a numeric id.
- `Http/Controllers/Api/` is the Sanctum surface (`/api/cause-of-losses`): same requests, data and
  permissions as the web.
- `availability` (web and API) is a hint while typing, for users who can create or update. A
  taken name blocks; a shared phone only warns.
- Migrations and the factory live in the project's `database/` folder (FLAT layout).

## Security and consistency

- Every route is behind `auth`, `verified`, `throttle:60,1` and one `*_CAUSE_OF_LOSS`
  permission. On a fresh install only SUPER_ADMIN holds them.
- The catalogue is global, so there is no owner check.
- The name is unique case-insensitively in validation; the database index is exact-match.
- A deleted record keeps its name: restore it rather than creating it again.

## Accepted debt

- No export: not requested.
- The Inertia pages (`CauseOfLosses/Index|Create|Show|Edit`) are not built; use `/frontend-new`.
