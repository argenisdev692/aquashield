# Products — ARCHITECTURE.md

mode: FLAT

## Why FLAT

Products and their categories: validation, a unique category name, soft delete and one precondition
between the two. No state machine, tenancy rule, external service or replaceable persistence.

## Triggers evaluated (0-1 of 4 to stay FLAT)

- [ ] ≥3 models with business rules
- [x] Invariants: an active product is never under a deleted category
- [ ] Tests that need to swap out persistence or an external service
- [ ] Roadmap: extraction to a microservice

## Boundaries

- `Models/Product.php` is the aggregate. `Models/CategoryProduct.php` is a catalogue
  (`Shared\Infrastructure\Persistence\Catalog`) with its own routes (`/category-products`), Data,
  validation and `*_CATEGORY_PRODUCT` permissions. It lives here so no module reaches into another.
- `Actions/DeleteCategoryProductsAction.php` is the only category delete path and
  `Actions/RestoreProductsAction.php` the only product restore path, web and API. Calling
  `deleteEach` or `restoreEach` directly skips the rule below.
- `Queries/ProductBuilder.php` owns the list filters, the sort, the category eager load and, through
  `Shared\Infrastructure\Persistence\AuditedBulkSoftDeletes`, delete and restore.
- `Actions/SaveProductAction.php` is the only create and update path for web and API.
- `Support/ProductValidation.php` is the single write contract.
- `Data/` is the only response shape and never carries a numeric id.
- Not a `module:make` catalogue: names repeat, so there is no unique key.

## Rules and where they hold

| Rule                                         | Enforced in                              | Tested in                  |
| -------------------------------------------- | ---------------------------------------- | -------------------------- |
| A product is saved under an active category  | `ProductValidation`, `SaveProductAction` | `ProductCrudTest`          |
| A category with active products stays        | `DeleteCategoryProductsAction`           | `CategoryDeletionRuleTest` |
| No restore into a deleted category           | `RestoreProductsAction`                  | `CategoryDeletionRuleTest` |
| The two rules hold under concurrent writes   | Row locks (see below)                    | review                     |
| Price is 0 to 99999999.99, two decimals      | `ProductValidation`, `decimal:2` cast    | `ProductCrudTest`          |
| A change and its audit entry commit together | Transaction; activity log buffer off     | review                     |

## Security and consistency

- Every route is authenticated, throttled and behind a `*_PRODUCT` permission (the category options
  accept view, create or update). Web adds `verified`, the API adds `account.active`. On a fresh
  install the seeder grants SUPER_ADMIN and ADMIN.
- The price list is global, so there is no owner check.
- `product_category_id` is server-assigned from `category_uuid`, never mass assigned.
- Create and update lock the category (shared) and the product (exclusive) until commit. Two edits of
  one product serialise and the last one wins; there is no version check.
- Delete and restore lock rows in key order and write one audit entry per row.
- Category delete locks the categories (exclusive), then checks for products. Product save and restore
  lock the product, then the category (shared). Under PostgreSQL READ COMMITTED the second writer
  waits and re-reads, so neither can slip past the other. SQLite tests cannot prove this part.
- Category routes use `*_CATEGORY_PRODUCT`; on a fresh install SUPER_ADMIN and ADMIN hold them. An
  existing install grants ADMIN through `CatalogRoleGrantsSeeder`.
- The category name is unique case-insensitively in validation; the database index is exact-match.
- Price crosses the wire as a decimal string, never a float.

## Accepted debt

- No export: not requested. `EXPORT_PRODUCT` is seeded and unused.
- Pages for `CategoryProducts/Index|Create|Show|Edit` are not built; use `/frontend-new`.
- `order_position` is stored as free text and is not sortable: the seeded data never uses it.
- Search is `LIKE` over three columns; add a trigram index if the list grows far beyond a few thousand.
- The edit screen sends no record version, so the last of two edits wins (see above).
