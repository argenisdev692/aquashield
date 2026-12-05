# Products — ARCHITECTURE.md

mode: FLAT

## Why FLAT

One aggregate (`products`): validation, a required category and soft delete. No state machine, second
business model, tenancy rule, external service or replaceable persistence.

## Triggers evaluated (0-1 of 4 to stay FLAT)

- [ ] ≥3 models with business rules
- [ ] Invariants (state machine, lifecycle, precondition)
- [ ] Tests that need to swap out persistence or an external service
- [ ] Roadmap: extraction to a microservice

## Boundaries

- `Models/Product.php` is the aggregate. `Models/CategoryProduct.php` is read only: the rows come from
  `CategoryProductSeeder` and no route writes them.
- `Queries/ProductBuilder.php` owns the list filters, the sort, the category eager load and, through
  `Shared\Infrastructure\Persistence\AuditedBulkSoftDeletes`, delete and restore.
- `Actions/SaveProductAction.php` is the only create and update path for web and API.
- `Support/ProductValidation.php` is the single write contract.
- `Data/` is the only response shape and never carries a numeric id.
- Not a `module:make` catalogue: names repeat, so there is no unique key.

## Rules and where they hold

| Rule                                         | Enforced in                              | Tested in         |
| -------------------------------------------- | ---------------------------------------- | ----------------- |
| A product is saved under an active category  | `ProductValidation`, `SaveProductAction` | `ProductCrudTest` |
| Price is 0 to 99999999.99, two decimals      | `ProductValidation`, `decimal:2` cast    | `ProductCrudTest` |
| A change and its audit entry commit together | Transaction; activity log buffer off     | review            |

## Security and consistency

- Every route is authenticated, throttled and behind a `*_PRODUCT` permission (the category options
  accept view, create or update). Web adds `verified`, the API adds `account.active`. On a fresh
  install the seeder grants SUPER_ADMIN and ADMIN.
- The price list is global, so there is no owner check.
- `product_category_id` is server-assigned from `category_uuid`, never mass assigned.
- Create and update lock the category (shared) and the product (exclusive) until commit. Two edits of
  one product serialise and the last one wins; there is no version check.
- Delete and restore lock rows in key order and write one audit entry per row.
- Price crosses the wire as a decimal string, never a float.

## Accepted debt

- No export: not requested. `EXPORT_PRODUCT` is seeded and unused.
- No category management. Nothing in the app deletes a category today; whoever adds that must decide
  what happens to its products, including restore.
- `order_position` is stored as free text and is not sortable: the seeded data never uses it.
- Search is `LIKE` over three columns; add a trigram index if the list grows far beyond a few thousand.
- The Inertia pages (`Products/Index|Create|Show|Edit`) are not built; use `/frontend-new`.
