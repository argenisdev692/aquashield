# Portfolios — ARCHITECTURE.md

mode: FLAT

## Why FLAT

Two small aggregates: a `ProjectType` catalogue and a `Portfolio` with an ordered image gallery. Validation,
soft delete, an upload that is re-encoded, and three preconditions between the rows. No state machine, tenancy
rule, replaceable persistence or second deployable.

## Triggers evaluated (1 of 4; FLAT needs fewer than 2)

- [ ] ≥3 models with business rules: three models, but `PortfolioImage` has no rule of its own; the gallery
      rules (cap, gapless order) live in the `Portfolio` actions
- [x] Invariants: see the table below
- [ ] Tests that need to swap out persistence or an external service: the `r2` disk is faked with
      `Storage::fake`, and one test mocks `StoragePort`
- [ ] Roadmap: extraction to a microservice

## Boundaries

- `Models/ProjectType.php` is a catalogue under a service category (`/project-types`, `*_PROJECT_TYPE`). It lives
  here with its portfolios so no module reaches into another. Its title is unique **within a service category**,
  so it is not a `module:make` catalogue (`CatalogModel` assumes one global name).
- `Models/Portfolio.php` is the aggregate (`/portfolios`, `*_PORTFOLIO`). `Models/PortfolioImage.php` is owned by
  it: nothing writes an image except the actions below, which hold the portfolio row lock.
- `Queries/{ProjectType,Portfolio}Builder.php` own the list filters, the sort, the eager loads and, through
  `Shared\Infrastructure\Persistence\AuditedBulkSoftDeletes`, delete and restore.
- `Actions/SaveProjectTypeAction` and `SavePortfolioAction` are the only create and update paths, web and API.
  `DeleteProjectTypesAction`, `RestoreProjectTypesAction` and `RestorePortfoliosAction` are the only paths that
  can break a precondition. Calling `deleteEach` or `restoreEach` on a project type directly skips the rules.
- `Actions/AddPortfolioImagesAction`, `RemovePortfolioImageAction` and `ReorderPortfolioImagesAction` are the
  only gallery paths.
- `Support/PortfolioImageStorage` is the only door to the object store: re-encode through `Shared\Domain\Ports\ImageOptimizerPort` (Intervention, GD, WebP, metadata stripped), write through `StoragePort`, forget.
- `Support/*Validation` is the single write contract; `Data/` is the only response shape and never carries a
  numeric id or an object key.
- `Http/Controllers/Api/` is the Sanctum surface (`/api/project-types`, `/api/portfolios`): same requests, data
  and permissions as the web.
- Migrations and factories live in the project's `database/` folder (FLAT layout).
- **Cross-module dependency, accepted and mutual:** this module reads `Modules\ServiceCategories\Models\ServiceCategory`
  (options, the foreign key, the exists rule), and `ServiceCategory::projectTypes()` plus
  `DeleteServiceCategoriesAction` read `ProjectType` so a category in use cannot be deleted. Only models are
  shared: neither module reaches into the other's actions.

## Rules and where they hold

| Rule                                                          | Enforced in                                                  | Tested in                                          |
| ------------------------------------------------------------- | ------------------------------------------------------------ | -------------------------------------------------- |
| A project type is saved under an active service category      | `ProjectTypeValidation`, `SaveProjectTypeAction`             | `ProjectTypeCrudTest`                              |
| A title is unique within a service category, deleted rows too | `UniqueProjectTypeTitle`, unique index                       | `ProjectTypeCrudTest`, `ProjectTypeTitleIndexTest` |
| A project type with active portfolios stays                   | `DeleteProjectTypesAction`                                   | `ProjectTypeCrudTest`                              |
| No restore into a deleted service category                    | `RestoreProjectTypesAction`                                  | `ProjectTypeCrudTest`                              |
| A service category with active project types stays            | `ServiceCategories\DeleteServiceCategoriesAction`            | `ServiceCategoryDeletionRuleTest`                  |
| A portfolio is saved under an active project type, or none    | `PortfolioValidation`, `SavePortfolioAction`                 | `PortfolioCrudTest`                                |
| No restore into a deleted project type                        | `RestorePortfoliosAction`                                    | `PortfolioCrudTest`                                |
| A gallery holds at most 20 images                             | `Portfolio::appendImages` under the row lock                 | `PortfolioImageTest`                               |
| Positions are gapless `0..n-1` after a remove or a reorder    | `RemovePortfolioImageAction`, `ReorderPortfolioImagesAction` | `PortfolioImageTest`                               |
| A reorder names every image exactly once                      | `ReorderPortfolioImagesAction`                               | `PortfolioImageTest`                               |
| A failed write leaves no object behind                        | `PortfolioImageStorage::forget` in the actions               | `PortfolioImageTest`                               |
| A change and its audit entry commit together                  | Transaction; activity log buffer off                         | `UploadThrottleAndAuditTest`                       |
| The two project type rules hold under concurrent writes       | Row locks (see below)                                        | review                                             |

## Security and consistency

- Every route is authenticated, throttled and behind a `*_PROJECT_TYPE` or `*_PORTFOLIO` permission. Web adds
  `verified`, the API adds `account.active`. The gallery routes need `UPDATE_PORTFOLIO`. The option lists accept
  view, create or update.
- **Only SUPER_ADMIN manages portfolios and project types, by decision.** `RolePermissionSeeder` seeds the names
  and grants them to no other role, on a fresh install, a re-seed and `CatalogRoleGrantsSeeder`. Granting one
  to another role is a deliberate act in the AccessControl screen. `PortfolioPermissionGrantsTest` fails if a
  seeder change hands them to anyone else.
- The data is global, so there is no owner check. `user_id` records who added a row; it is not ownership, it is
  server-assigned and never mass assigned. So are `project_type_id` and `service_category_id`: the client sends
  a uuid, the action translates it.
- Uploads: size 5 MB, 32 to 4096 px, extension and MIME allowlist, then decoded and re-encoded to WebP with
  metadata stripped (a job-site photo carries GPS). Upload routes share a tighter 20/min budget
  (`portfolio-uploads`, pinned by `UploadThrottleAndAuditTest`) because decoding is the expensive step. The
  optimizer also refuses, before decoding, an image whose pixels would not fit in the PHP memory left (about
  64 MB for 4096 px with GD): a 422 for the user, not an out-of-memory 500. 4096 px stays the limit because it
  is the repo-wide upload convention and covers a 12 MP phone photo.
- **Images are classified public marketing content** (`owasp/STACK.md` §8): public visibility, permanent URL
  through `StoragePort::publicUrl`. Do not put private material (an inspection photo of a client's home) in a
  portfolio.
- Objects are written before the transaction and removed if it fails; an object is deleted only after the
  commit that removed its row, so a failed delete leaves an orphan, never a dangling row.
- Create and update lock the parent (shared) and the row (exclusive) until commit. Delete locks the project
  types (exclusive), then checks for portfolios. Under PostgreSQL READ COMMITTED the second writer waits and
  re-reads, so neither can slip past the other. SQLite tests cannot prove this part.
- Two edits of one record serialise and the last one wins; there is no version check.
- The title is unique case-insensitively in validation and, on PostgreSQL and SQLite, in the database:
  `project_types_category_lower_title_unique` on `(service_category_id, lower(title))`
  (`2026_12_07_100000`). That migration refuses to run over existing duplicates and names them. The
  exact-match index of `2026_12_06_100000` stays; it is redundant but harmless.

## Database

- `project_types` (committed migration `2026_12_04_101000`): unique `(service_category_id, title)` and a
  `(deleted_at, title)` list index, added by `2026_12_06_100000`. The category FK is `RESTRICT`.
- `portfolios`: nullable `project_type_id` and `user_id` (`SET NULL`, only reachable by a manual purge), and
  indexes for the type filter, the default order plus status filter, and the creation date range.
- `portfolio_images`: `ON DELETE CASCADE`, index `(portfolio_id, position)`. `position` is deliberately not
  unique: a reorder rewrites several rows.
- Date ranges are whole days, both ends included, as a half-open range on `created_at`.

## Accepted debt

- No export, cache, queue, public endpoint or API version: not requested.
- Soft deleting a portfolio keeps its images and objects, so a restore is whole. There is no purge that removes
  the objects of a portfolio deleted for good.
- The Inertia pages (`resources/js/Pages/ProjectTypes/*`, `Pages/Portfolios/*`, `Modules/Portfolios/`) are built
  and covered by Vitest and `a11yViolations()`, but they have not been walked in a browser or under the
  production CSP. The gallery reorder is `@dnd-kit/react` (mouse, a 250 ms press on touch, Space and arrow keys) plus earlier/later buttons as the non-drag
  path. Chosen files preview as `blob:` URLs, which the CSP `img-src` allows (`config/security.php`). Every gallery change is written as it is made: reorders coalesce (the latest arrangement wins),
  uploads start when the files are chosen.
- `coverImage` is eager loaded without a column list: a column list and the one-of-many sub-select collide.
  The rows are small (a key and a position).
- `RolePermissionSeeder` still lists `PORTFOLIO` and `PROJECT_TYPE` with an `EXPORT` action nothing uses.
