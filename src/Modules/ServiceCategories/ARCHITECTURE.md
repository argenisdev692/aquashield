# ServiceCategories — ARCHITECTURE.md

mode: FLAT

## Why FLAT

One global reference catalogue (`service_categories`): validation, a unique name, soft delete and one delete
precondition. No state machine, second aggregate, tenancy rule or replaceable persistence.

## Triggers evaluated (1 of 4 to stay FLAT)

- [ ] ≥3 models with business rules
- [x] Invariants: a category with active project types is never deleted
- [ ] Tests that need to swap out persistence or an external service
- [ ] Roadmap: extraction to a microservice

## Boundaries

- `Models/ServiceCategory.php` extends `Shared\Infrastructure\Persistence\Catalog\CatalogModel`: uuid,
  soft deletes, audit of the fillable columns, the search columns and the unique save.
- Reads and audited bulk writes go through `CatalogBuilder`.
- `Actions/DeleteServiceCategoriesAction.php` is the only delete path, web and API, single and bulk. Calling
  `deleteEach` on a category directly skips the rule below.
- `Support/ServiceCategoryValidation.php` is the single write contract for create and update.
- `Data/` is the only response shape and never carries a numeric id.
- `Http/Controllers/Api/` is the Sanctum surface (`/api/service-categories`): same requests, data and
  permissions as the web.
- `availability` (web and API) is a hint while typing, for users who can create or update. A
  taken name blocks; a shared phone only warns.
- `ServiceCategory::projectTypes()` reads `Modules\Portfolios\Models\ProjectType`. That module owns project
  types and reads this model back; only models are shared (see `Portfolios/ARCHITECTURE.md`).
- Migrations and the factory live in the project's `database/` folder (FLAT layout).

## Rules and where they hold

| Rule                                               | Enforced in                                    | Tested in                         |
| -------------------------------------------------- | ---------------------------------------------- | --------------------------------- |
| A category with active project types stays         | `DeleteServiceCategoriesAction`                | `ServiceCategoryDeletionRuleTest` |
| The check and the delete cannot be split by a save | Row locks (exclusive here, shared in the save) | review                            |

## Security and consistency

- Every route is behind `auth`, `verified`, `throttle:60,1` and one `*_SERVICE_CATEGORY`
  permission. On a fresh install only SUPER_ADMIN holds them.
- The catalogue is global, so there is no owner check.
  `user_id` records who added a row; it is not ownership.
- The name is unique case-insensitively in validation; the database index is exact-match.
- A deleted record keeps its name: restore it rather than creating it again.
- Delete locks the categories (exclusive), then checks for project types. A project type save locks the
  project type, then the category (shared). Under PostgreSQL READ COMMITTED the second writer waits and
  re-reads, so neither can slip past the other. SQLite tests cannot prove this part.

## Accepted debt

- No export: not requested.
- The Inertia pages (`ServiceCategories/Index|Create|Show|Edit`) are not built; use `/frontend-new`.
