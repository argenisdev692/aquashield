# Claim module: backend guide

For whoever builds the Claim screens or changes the module. Written from the code on 2026-12-17.
If this guide and the code disagree, the code wins. Design decisions and their reasons are in
`src/Modules/Claims/ARCHITECTURE.md`.

**Status:** the backend and the React screens are in place. The screens live in
`resources/js/Modules/Claims/` and `resources/js/Pages/Claims/`.

## 1. Where things live

| Path (under `src/Modules/Claims/`) | What it holds                                             |
| ---------------------------------- | --------------------------------------------------------- |
| `Routes/web.php`, `Routes/api.php` | Inertia routes and the Sanctum API                        |
| `Support/ClaimValidation.php`      | The only write contract (web and API)                     |
| `Actions/SaveClaimAction.php`      | The only create and update path                           |
| `Support/ClaimAccess.php`          | Which claims a person can reach                           |
| `Queries/ClaimBuilder.php`         | Row scope, list filters, search, sorting                  |
| `Data/`                            | What the screens receive (TypeScript types are generated) |
| `Jobs/`                            | Agreement PDF, adjuster PDF and e-mails                   |
| `Tests/Feature/`                   | `ClaimApiTest`, `ClaimWebTest`, `ClaimNotificationTest`   |

The module is **FLAT**. It reaches customers, properties, companies and document templates through
ports in `src/Shared/Domain/Ports/`, and never calls another module's action.

## 2. Tables

- `claims`: property, claimant (`customer_id`), damage type, status, referrer, the three companies,
  numbers, dates and texts. Soft deletes.
- `claim_cause_of_loss`, `claim_alliances`: the many-to-many parts.
- `claim_agreements`, `claim_public_adjusters`: generated PDFs. One active of each per claim.
- `claim_agreement_alliances`, `claim_agreement_fulls`, `claim_customer_signatures`,
  `docusign_claims`: tables and models only. Nothing writes them yet.

`claim_internal_id` is unique, deleted claims included. **The server does not generate it:** the
person filing the claim types it.

Referenced rows are protected: a property or customer with claims cannot be deleted.

## 3. Permissions

| Permission                               | Allows                                               |
| ---------------------------------------- | ---------------------------------------------------- |
| `VIEW_ANY_CLAIM`, `VIEW_CLAIM`           | List and detail                                      |
| `CREATE_CLAIM`, `UPDATE_CLAIM`           | File and edit                                        |
| `DELETE_CLAIM`, `RESTORE_CLAIM` and bulk | Soft delete and restore                              |
| `EXPORT_CLAIM`                           | CSV, XLSX, PDF                                       |
| `MANAGE_ALL_CLAIM`                       | Reach every claim, assign people, request agreements |

- `ADMIN` manages claims and holds `MANAGE_ALL_CLAIM`.
- `TECHNICAL_SERVICES` (inspectors) can view, create and update, with no delete or export.
- Without `MANAGE_ALL_CLAIM` a person reaches only the claims they referred. A route permission
  says what you may do; `ClaimAccess` says to which rows.

## 4. Routes

Web routes are named `claims.*`; API routes are `api.claims.*` under `/api`.

| Method and path                                 | Purpose                                     |
| ----------------------------------------------- | ------------------------------------------- |
| `GET /claims`                                   | List                                        |
| `GET /claims/create`, `GET /claims/{uuid}/edit` | Forms (web only)                            |
| `POST /claims`                                  | Create                                      |
| `GET /claims/{uuid}`                            | Detail (deleted claims included, web)       |
| `PUT /claims/{uuid}` (API: `PATCH`)             | Partial update                              |
| `DELETE /claims/{uuid}`                         | Soft delete                                 |
| `PATCH /claims/{uuid}/restore` (API: `POST`)    | Restore                                     |
| `POST /claims/bulk-delete`, `/bulk-restore`     | Body `{ uuids: [] }`                        |
| `GET /claims/export/{csv,xlsx,pdf}`             | Same filters and row scope as the list      |
| `GET /claims/options/{type}?search=`            | Every picker of the form                    |
| `POST /claims/{uuid}/agreement`                 | Generate a missing agreement (managers)     |
| `GET /claims/{uuid}/agreement/document`         | JSON `{ url, expires_at }`, valid 5 minutes |
| `PUT /claims/{uuid}/public-adjuster`            | `{ public_adjuster_uuid }` (managers)       |
| `GET /claims/{uuid}/public-adjuster/document`   | Same link shape                             |

Rate limits per minute: options 90, claim routes 60, exports 10.

## 5. Create: the request

Unknown keys inside a nested object are rejected.

### Claim fields

| Field                                                        | Rule                                                |
| ------------------------------------------------------------ | --------------------------------------------------- |
| `claim_internal_id`                                          | required, max 100, unique                           |
| `policy_number`                                              | required, max 100                                   |
| `claim_number`                                               | optional, max 100 (the insurer's number)            |
| `type_damage_uuid`, `claim_status_uuid`                      | required                                            |
| `user_ref_by_uuid`                                           | optional; someone else needs a manager              |
| `date_of_loss`                                               | `Y-m-d`, not in the future                          |
| `claim_date`, `work_date`                                    | `Y-m-d`                                             |
| `number_of_floors`                                           | 0 to 200                                            |
| `description_of_loss`, `damage_description`, `scope_of_work` | max 5000                                            |
| `customer_reviewed`                                          | boolean                                             |
| `cause_of_loss_uuids[]`                                      | max 30, no repeats                                  |
| `alliances[]`                                                | max 20 `{ alliance_company_uuid, assignment_date }` |

### Claimant and property

Send **either** the uuid of an existing record **or** a new object, never both.

- `customer_uuid` or `customer { first_name, last_name, email, cell_phone, home_phone?, occupation? }`.
  `cell_phone` is required here. A new e-mail must not belong to another customer.
- `property_uuid` or `property { address, address_2?, city?, state?, zip_code?, country?, latitude?, longitude? }`.
- `customer_role`: `co-owner` or `additional-signer`. Needed when an existing property gets a
  claimant who is not on it yet.

### Other signers

`signers[]`, at most 2, each `{ role, customer_uuid }` or `{ role, customer }`.

- `role` is `co-owner` or `additional-signer`, and each role can be used once.
- A new signer needs the same fields as a new claimant, including `cell_phone`.
- A signer cannot repeat the claimant or another signer (uuid or e-mail).

### Companies

For each of `insurance_company`, `public_company`, `mortgage_company` send `<name>_uuid` **or** an
object `<name> { <name>_name, address?, phone?, email?, website? }`. A name that already exists
(ignoring case) is reused. Public companies also accept `unit`; mortgage companies also accept
`source_url` and `verified_at`.

### Rules enforced on save

- Everything commits in one transaction: a refused claim leaves no customer, property or company.
- The claimant needs first name, last name, e-mail and cell phone. An existing customer missing one
  is refused with a message naming what to complete.
- Only someone with `UPDATE_PROPERTY` can add an **existing** customer to a property they are not on.

## 6. Update

`PUT /claims/{uuid}` accepts only the fields you send.

- `customer`, `property` and `signers` are **prohibited**. Change the claimant or property with
  `customer_uuid` or `property_uuid`.
- Send `updated_at` as you read it. If someone saved in between, the error comes back under
  `updated_at` and the form should ask the person to reload.
- Sending `cause_of_loss_uuids` or `alliances` replaces the whole set. Omit them to keep it.
- A `null` company uuid clears that company.

## 7. Errors

Validation errors use the request's own paths, so a form can attach them to fields:
`claim_internal_id`, `customer.email`, `property.address`, `signers.0.customer.cell_phone`,
`customer_role`, `insurance_company.insurance_company_name`, `alliances.1.assignment_date`.

A claim that belongs to someone else answers 403; an unknown uuid answers 404.

## 8. Options endpoint

Returns `[{ value, label }]` (`SelectOptionData`), with the `search` query capped at 150 characters.

| `type`                                                                   | Notes                                              |
| ------------------------------------------------------------------------ | -------------------------------------------------- |
| `customers`                                                              | 20 results; contact data needs `VIEW_ANY_CUSTOMER` |
| `properties`                                                             | 20 results                                         |
| `property-roles`                                                         | The two joinable roles                             |
| `insurance-companies`, `public-companies`, `mortgage-companies`          | 20 results                                         |
| `type-damages`, `claim-statuses`, `causes-of-loss`, `alliance-companies` | Up to 100                                          |
| `assignees`, `public-adjusters`                                          | Managers only, otherwise 403                       |

## 9. What the pages receive

| Page            | Props                                                                                       |
| --------------- | ------------------------------------------------------------------------------------------- |
| `Claims/Index`  | `claims`, `filters`, and `can*` flags (create, view, update, delete, restore, bulk, export) |
| `Claims/Create` | `canAssign`                                                                                 |
| `Claims/Show`   | `claim` (detail), `canUpdate`, `canDelete`, `canRestore`, `canAssignPublicAdjuster`         |
| `Claims/Edit`   | `claim` (detail), `canAssign`                                                               |

Types are in `resources/js/generated/generated.d.ts` under `Modules.Claims.Data`. Never write them
by hand. A detail is `{ summary, ... }`: the list fields sit under `summary`, and `signers` lists
the claimant first.

**Filters:** the query string is snake_case (`claim_status`, `type_damage`, `insurance_company`,
`date_of_loss_from`, `date_of_loss_to`, `created_from`, `created_to`, `timezone`, `search`,
`trashed`, `sort`, `page`), but the `filters` prop is camelCase (`claimStatus`, `perPage`).
Sortable: `created_at` (default, newest first), `updated_at`, `date_of_loss`, `claim_internal_id`.
Search matches claim numbers, policy number, claimant name and address.

## 10. Documents and e-mails

1. A new claim queues `GenerateClaimAgreementJob` (queue `heavy`): the company template is filled
   and stored as a private PDF.
2. `NotifyClaimPartiesJob` (queue `emails`) sends one e-mail per signer and one to the office.
3. Assigning a public adjuster queues their PDF, then their e-mail.

A queue worker must be running for `heavy` and `emails`, or no PDF or e-mail is produced. A missing
template is logged, and the e-mails go out without a file. Signatures on the printed agreement are
blank because nothing captures them yet.

## 11. The create wizard

One form holds all steps. Each Continue checks its own step, the last one sends the whole claim, and
a refused field brings the person back to its step. The review has an Edit button per step.

| Step          | Fields                                                                      |
| ------------- | --------------------------------------------------------------------------- |
| Customer      | `customer_uuid` or `customer`, `signers`                                    |
| Property      | `property_uuid` or `property`, `customer_role`, floors                      |
| Companies     | the three companies, alliances                                              |
| Claim details | internal id, policy and claim numbers, status, damage type, dates, referrer |
| Damage        | causes of loss, descriptions, scope of work                                 |
| Review        | `customer_reviewed`, submit                                                 |

New people and companies are **not** saved from their dialogs. They stay in the draft and travel
inside the claim request, so an inspector needs no permission on customers or companies.

Nothing is stored before the final submit: leaving the page loses the draft, after a warning.

## 12. Not built yet

Customer signatures and DocuSign, alliance and full agreements, claim services, unassigning an
adjuster. Scope sheets are built: `src/Modules/ScopeSheets/ARCHITECTURE.md`.

## 13. Checks

```bash
php artisan test --compact --filter=Claim
npm run module:codegen   # after changing a Data class, enum, model or controller
```
