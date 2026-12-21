# Estimates — ARCHITECTURE.md

mode: FLAT

## Why FLAT

One aggregate: an estimate and its lines. It has real invariants, but no replaceable persistence, no
external service and no extraction plan. The money rules are pure and live in `Support/EstimateTotals`.

## Triggers evaluated (1 of 4; FLAT needs fewer than 2)

- [ ] ≥3 models with business rules: two models, and only the aggregate has rules
- [x] Invariants: see the table below
- [ ] Tests that need to swap out persistence or an external service
- [ ] Roadmap: extraction to a microservice

## Boundaries

- Claims are reached through `ClaimDirectory`; the scope sheet revision through `ScopeSheetDirectory`.
- **Declared exception** (`backend-php/SKILL-ARCHITECTURE.md` §3): imports the `Claim` model and
  `ClaimBuilder`, so the list scope and claim search are defined once, and the `Product` model.
- Two surfaces over the same actions: the Sanctum API, and the Inertia screens (`Routes/web.php`,
  `resources/js/Pages/Estimates`). The form's pickers load from `estimates/options/*`, under the
  estimate permissions.
- The claim screen reads estimate state through `EstimateDirectory` (`Adapters/EstimateDirectoryAdapter`).
- Inverse relations (`Claim::estimates`, `Product::estimateItems`, `User::createdEstimates` and
  `decidedEstimates`) are registered by this module's provider, so the owners do not import it.

## Rules and where they hold

| Rule                                                                                  | Enforced in                                                      | Tested in            |
| ------------------------------------------------------------------------------------- | ---------------------------------------------------------------- | -------------------- |
| A claim is estimated only once its scope sheet is registered                          | `CreateEstimateAction`                                           | `EstimateApiTest`    |
| A person reaches only estimates of live claims they reach                             | `EstimateAccess`, `visibleTo`                                    | `EstimateApiTest`    |
| Only a draft changes                                                                  | `UpdateEstimateAction`                                           | `EstimateApiTest`    |
| draft → sent → approved or rejected; approved is final                                | `EstimateStatus::canBecome`                                      | `EstimateApiTest`    |
| Only `APPROVE_ESTIMATE` approves or rejects                                           | route permission                                                 | `EstimateApiTest`    |
| The author never approves or rejects their own estimate                               | `ChangeEstimateStatusAction`                                     | `EstimateApiTest`    |
| Nothing without lines is sent                                                         | `ChangeEstimateStatusAction`                                     | `EstimateApiTest`    |
| Only a draft or rejected estimate is deleted                                          | `EstimateBuilder::deletable`                                     | `EstimateApiTest`    |
| A supplement adds to an approved original of the same claim                           | `CreateEstimateAction`                                           | `EstimateApiTest`    |
| The deductible is taken once, on the original                                         | `EstimateWriter`                                                 | `EstimateApiTest`    |
| A number is issued once per claim, deleted estimates included                         | claim row lock, unique index                                     | `EstimateApiTest`    |
| Money is integer cents; rates are basis points; rounding half up                      | `Hundredths`, `EstimateTotals`                                   | `EstimateTotalsTest` |
| A line keeps its own text and price                                                   | `estimate_items` columns                                         | `EstimateApiTest`    |
| A save or decision never lands on an unseen change; a decision must send `updated_at` | `StaleEditRule` under the row lock, `ChangeEstimateStatusAction` | `EstimateApiTest`    |
| Nothing is opened on a claim deleted while the request ran                            | claim row lock in `CreateEstimateAction`                         | `EstimateApiTest`    |
| No free text in the audit log                                                         | `Estimate::getActivitylogOptions`                                | `EstimateApiTest`    |

## Who writes and who signs off

`TECHNICAL_SERVICES` writes estimates on the claims it referred. `ADMIN` and `MANAGER` hold
`APPROVE_ESTIMATE` and `MANAGE_ALL_CLAIM`, so they reach every claim's estimates and approve or reject
those they did not write (`RolePermissionSeeder::catalogGrants`, tested in `CatalogRoleGrantsTest`).
`MANAGE_ALL_CLAIM` is the claim module's reach rule: it widens only the claim-bound rights a role already
holds, and `MANAGER` holds no claim screen permission. An existing install runs `RolePermissionSeeder`
then `CatalogRoleGrantsSeeder` once to receive the grant.

## The claim picker

`EstimateClaimOptionsQuery` reads the newest matching claims 200 at a time until 20 are ready (scope sheet
registered), at most 25 rounds (5,000 claims). A claim with no registered sheet therefore never hides an
older one that has it; past 5,000 non-ready matches the person narrows the search.

## The printed document

`resources/views/exports/estimate.blade.php` follows the sample in `docs/INVOICE_MODULE`: letterhead
from Company Data, "Bill to" band, lines in their saved order with a heading wherever the section changes
(lines with no section after a section sit under "Other"), totals. `notes` prints on it as the note
to the customer. The "Date" column is the estimate date; lines store no service date.

## Money

Line = quantity × unit price. Overhead and profit are each a rate of the line subtotal. Tax is a rate
of the taxable lines only, not of overhead and profit. RCV = subtotal + overhead + profit + tax.
ACV = RCV − line depreciation. Net = ACV − deductible, never below zero.

## Performance

- At most 300 lines and 100,000 characters of descriptions per estimate (`Estimate::MAX_ITEMS`,
  `MAX_DESCRIPTION_CHARS`), so the single PDF renders in the request and nothing is stored.
- Measured 2026-12-20 (peak includes about 87 MB of test process): 300 lines of 100 characters took 1.9 s
  at 150 MB; 300 lines of 2,000 characters took 17.8 s at 610 MB, which is why the character cap exists.
  At the cap, 300 × 333 took 6.6 s at 200 MB and 50 × 2,000 took 4.2 s at 122 MB.
- List exports: 10,000 rows for CSV and XLSX (streamed), 500 for PDF (`ExportLimit`).
- No cache. Measured 2026-12-20: the list is 6 queries however many rows it holds (a test asserts it does
  not grow); showing one estimate is 12. Two of those are the claim heading's customer and property, which
  `ClaimDirectory::reach` loads and `EstimateAccess` discards. Dropping them needs a second method on a
  shared port for about two cheap queries, so it is left.

## Accepted debt

- A supplement does not add up with its parent anywhere yet; invoices decide how they combine.
- Lines are replaced as a set on save, so a line's uuid changes. An approved estimate never changes,
  so its line uuids are stable for invoices.
- The stale-edit check holds to the second (`StaleEditRule`).
- Concurrent numbering and locking are not proven on SQLite, and the PostgreSQL lane
  (`composer test:pgsql`) was not run: its configured host is remote.
- The list sorts by `updated_at` and `total_minor` have no index. Add one only after an `EXPLAIN` on
  PostgreSQL with realistic volume.
- A claim with an approved estimate can still be soft-deleted, which hides the record until it is restored.
