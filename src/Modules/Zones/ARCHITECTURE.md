# Zones — ARCHITECTURE.md

mode: FLAT

## Why FLAT

One global reference catalogue (`zones`): validation, a type allowlist, two unique columns and soft
delete. No state machine, second aggregate, tenancy rule or replaceable persistence.

## Triggers evaluated (0-1 of 4 to stay FLAT)

- [ ] ≥3 models with business rules
- [ ] Invariants (state machine, lifecycle, precondition)
- [ ] Tests that need to swap out persistence or an external service
- [ ] Roadmap: extraction to a microservice

## Boundaries

- `Models/Zone.php` extends `Shared\Infrastructure\Persistence\Catalog\CatalogModel`: uuid,
  soft deletes, audit of the fillable columns, the search columns and the unique save.
- Reads and audited bulk writes go through `CatalogBuilder`. The type filter is the model's `ofType`
  scope, shared by web and API.
- `Enums/ZoneType.php` is the only list of types: `interior`, `exterior`, `roof`.
- `Support/ZoneValidation.php` is the single write contract for create and update.
- `Data/` is the only response shape and never carries a numeric id.
- `Http/Controllers/Api/` is the Sanctum surface (`/api/zones`): same requests, data and
  permissions as the web.
- `availability` (web and API) is a hint while typing the name, for users who can create or update.
- Migrations and the factory live in the project's `database/` folder (FLAT layout).

## Rules and where they hold

| Rule                                           | Enforced in                          | Tested in         |
| ---------------------------------------------- | ------------------------------------ | ----------------- |
| The type is one of `ZoneType`                  | `ZoneValidation`, enum cast          | `ZoneCatalogTest` |
| The name is unique, ignoring case              | `UniqueCatalogName`, unique index    | `ZoneCatalogTest` |
| The code is optional, upper case and unique    | `ZoneValidation`, unique index       | `ZoneCatalogTest` |
| A lost race is a 422 on the field that clashed | `Zone::conflictMessages()`           | `ZoneCatalogTest` |
| A change and its audit entry commit together   | Transaction; activity log buffer off | review            |

## Security and consistency

- Every route is authenticated, throttled and behind a `*_ZONE` permission (the availability probe
  accepts create or update). Web adds `verified`, the API adds `account.active`.
- On a fresh install ADMIN manages zones and TECHNICAL_SERVICES reads them. An existing install
  grants those two roles nothing until `CatalogRoleGrantsSeeder` is run by hand.
- The catalogue is global, so there is no owner check.
  `user_id` records who added a row; it is not ownership.
- Both unique indexes are exact-match. The name is compared without case in validation; the code is
  stored upper case. A direct database write can bypass either.
- A deleted record keeps its name and code: restore it rather than creating it again.
- Two edits of one zone are not versioned: the last one wins.

## Accepted debt

- No export: not requested. `EXPORT_ZONE` is seeded and unused.
- No while-typing check for the code: the shared probe covers name and phone only.
- The Inertia pages (`Zones/Index|Create|Show|Edit`) are not built; use `/frontend-new`.
