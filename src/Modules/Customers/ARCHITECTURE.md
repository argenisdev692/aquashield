# Customers — ARCHITECTURE.md

mode: FLAT

## Why FLAT, and why one module

Customers and the properties they own or sign for. Validation, two partial unique indexes, soft delete
and one cross-entity rule (a property always has an active owner). No state machine, tenancy rule,
external service or replaceable persistence.

**One module, not two.** `Customer` and `Property` are linked many-to-many with a role (the 2024
schema: `owner`, `co-owner`, `additional-signer`), so a customer can have several properties and a
property several customers. The ownership rule reads and writes both sides in one transaction. Two
modules would need a port and a DTO between them for a rule that has exactly one definition, and
would make "one aggregate = one transactional boundary" (invariant 12) a cross-module protocol. `Products`
is the precedent for two entities in one FLAT module. The two entities still have their own screens,
routes, permissions (`*_CUSTOMER`, `*_PROPERTY`) and exports; only the rule is shared.

**UX consequence.** `/customers` and `/properties` are separate lists. A customer's file lists their
properties with the role they hold; a property's file lists its customers. A property is created
together with its people (at least one owner), so the form is "address + who owns it", started from a
customer's file or from the property list.

## Triggers evaluated (0-1 of 4 to stay FLAT)

- [ ] ≥3 models with business rules (three models, but only the ownership link carries a rule)
- [x] Invariants: a property always has an active owner; one active customer per e-mail; one active property per address
- [ ] Tests that need to swap out persistence or an external service
- [ ] Roadmap: extraction to a microservice

## Boundaries

- `Models/Customer.php` and `Models/Property.php` are the entities; `Models/CustomerProperty.php` is the
  link row. Only the ownership actions write it (it is totally guarded; `CustomerProperty::link()` is
  the one constructor).
- `Support/PropertyOwnershipRule.php` is the only definition of "a property has an active owner". Every
  action that can break it asks there. Active means the customer is not soft-deleted.
- `Actions/SaveCustomerAction`, `SavePropertyAction` are the only create and update paths (web and API).
  `DeleteCustomersAction` and `RestoreCustomersAction`, `RestorePropertiesAction`,
  `LinkCustomerToPropertyAction` and `UnlinkCustomerFromPropertyAction` are the only paths that touch the
  rule or a unique index on the way back in. Calling `deleteEach` or `restoreEach` on a customer
  directly skips them. Property delete has no rule yet and uses `deleteEach`.
- `Queries/CustomerBuilder.php` and `PropertyBuilder.php` own the list filters, the sort, the eager
  loads and (through `AuditedBulkSoftDeletes`) bulk delete and restore, for the list, the API and the export.
- `Support/CustomerValidation.php` and `PropertyValidation.php` are the single write contracts.
- `Data/` is the only response shape and never carries a numeric id. `PropertyCustomerData` shows a
  customer's name and role only; e-mail and phones need `VIEW_CUSTOMER`. The other way round,
  `CustomerDetailData` carries a customer's property addresses only for `VIEW_PROPERTY` (web and API).
- The customer picker (`/customers/options`) honours the same line: `Customer::options()` returns
  e-mail in the label and searches e-mail, occupation and phones only for `VIEW_ANY_CUSTOMER`. A user
  who reaches it through `CREATE_PROPERTY` or `UPDATE_PROPERTY` gets the name alone and a name-only
  search (`CustomerBuilder::searchName`), so the picker is not a way to read or probe contact data.
  Two customers with the same name look alike in that picker; the value sent back is the uuid.
- `Support/SignerPlaces.php` is the only definition of "one person per role". A deleted customer holds
  no place: its link is removed when somebody takes it, so restoring that customer does not bring the
  property back to them. Rows imported with two people in one role stay as they are and both show.
- The property screens pick a person in a dialog that can also add one: `POST /customers` asked for
  JSON answers with the picker option instead of redirecting (`CREATE_CUSTOMER`).
- Not a `module:make` catalogue: names repeat and the two entities are related.

## Rules and where they hold

| Rule                                                                                                | Enforced in                                                                   | Tested in                              |
| --------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------- | -------------------------------------- |
| A property is created with at least one owner                                                       | `SavePropertyAction`                                                          | `PropertyOwnershipTest`                |
| One person per role: one owner, one co-owner, one additional signer; the owner place is handed over | `SignerPlaces`: link; `SavePropertyAction`: create                            | `PropertyOwnershipTest`                |
| Names and occupation are capitalized                                                                | `CustomerValidation::normalize`; `Customer` accessors for older rows          | `CustomerCrudTest`                     |
| A customer has a first name and a last name (a partial update may omit them, never blank them)      | `CustomerValidation::rules`; the column stays nullable for rows saved before  | `CustomerCrudTest`, `CustomersApiTest` |
| A new customer has a cell phone; an update may leave it blank                                       | `CustomerValidation::rules`                                                   | `CustomerCrudTest`, `CustomersApiTest` |
| The last active owner cannot be unlinked or demoted                                                 | `UnlinkCustomerFromPropertyAction`, `LinkCustomerToPropertyAction`            | `PropertyOwnershipTest`                |
| A customer who is the last owner of a property stays                                                | `DeleteCustomersAction` (one such customer refuses the whole request)         | `PropertyOwnershipTest`                |
| A property returns only with an active owner                                                        | `RestorePropertiesAction`                                                     | `PropertyOwnershipTest`                |
| One active customer per e-mail, ignoring case                                                       | `CustomerValidation`, partial unique index `customers_email_active_unique`    | `CustomerCrudTest`                     |
| One active property per address (street, unit, city, state, ZIP code, country)                      | partial unique index `properties_address_active_unique`, `SavePropertyAction` | `PropertyCrudTest`                     |
| A deleted customer cannot return onto a taken e-mail                                                | `RestoreCustomersAction`                                                      | `CustomerCrudTest`                     |
| A customer holds one role per property                                                              | unique `(customer_id, property_id)`, `LinkCustomerToPropertyAction` upserts   | `PropertyOwnershipTest`                |
| The rule holds under concurrent writes                                                              | Row locks, customers then properties, both in key order (see below)           | `OwnerRuleConcurrencyTest` (opt-in)    |
| No personal data in the audit log or in an export formula                                           | `getActivitylogOptions`, `SpreadsheetCell::sanitise`                          | `CustomerCrudTest`                     |

## Security and consistency

- Customers and properties each have their own 60/min budget, shared by web and API.
- An update that moves a property (street, city, state, ZIP or country, not the unit) drops any
  coordinate it did not send. Exported times are UTC and labelled so.
- An edit screen sends back the `updated_at` it opened with and a save over a newer change is
  refused (`Shared/Support/StaleEditRule.php`, under the row lock). An API `PATCH` without it keeps the
  last write, and two saves within one second are not told apart.
- Every route is authenticated, throttled and behind a `*_CUSTOMER` / `*_PROPERTY` permission; web adds
  `verified`, the API adds `account.active`. Exports have their own right (`EXPORT_*`), a 10/min
  throttle, the list's filters, a row ceiling (`ExportLimit`) and two audit entries: `*.export_started`
  before the first byte (so a download dropped near the end still leaves a trace) and `*.exported` once
  every row was produced (so it never claims a file nobody received).
- Access is **company-wide by permission** (decided with the product owner): customers are shared
  between adjusters, office and field staff, so there is no owner check and no 403-for-non-owner case.
  `created_by_id` records authorship only, is server-assigned and never mass assigned. If a row-level
  rule is ever wanted it needs a policy and a test per verb, not a filter in the list.
- `PropertyOwnershipRule` is only sound under locks. Order is **customers, then properties, each by
  key**: delete takes the customers `FOR UPDATE`, then the properties they own; link takes the customer
  `FOR SHARE`, then the property `FOR UPDATE`; unlink and restore take the property (restore first the
  owners, shared). Operations that hold one lock cannot form a cycle. SQLite tests cannot prove this part:
  `Tests/Concurrency/OwnerRuleConcurrencyTest.php` does, with two processes on a throwaway local
  PostgreSQL (delete-versus-unlink and two simultaneous demotions; the second process must be seen
  waiting on the property lock, then refuse once the first commits). It is opt-in
  (`CUSTOMERS_PG_CONCURRENCY=1`, `--group=pgsql-concurrency`) and refuses any host that is not local or any
  database whose name lacks "test". **Written 2026-12-12 and not yet run**: until it has passed once, the
  lock order is still verified by review only.
- A unique-index violation (a race on e-mail or address) is mapped to the same 422 as the validation rule.
- Customer e-mail and phones, and a property's address, are **plaintext at rest** and are searched with
  `LIKE`, as lead PII is (`owasp/STACK.md` §17, deviation 5). They are never written to the audit log:
  the log records who changed which record and when (`updated_at`, `deleted_at`) and, for the link,
  the role plus the customer's and the property's uuid (`CustomerProperty::beforeActivityLogged`): the
  link row is hard-deleted on unlink, so without them the entry would point at nothing. Exports pass
  every cell through `SpreadsheetCell::sanitise`.
- The e-mail is stored lower-case; ten-digit US phones and `+` numbers are stored as E.164, anything
  else as typed (`UsPhoneNormalizer`); the country is
  an upper-case ISO alpha-2 code; coordinates cross the wire as decimal strings.
- Dates in filters are calendar days in the `timezone` sent with them (the screens send the browser's
  zone; UTC when omitted) and compare `>= from` and `< to + 1 day`, converted to UTC instants.

## Accepted debt

- Pages exist (`Pages/Customers/*`, `Pages/Properties/*`, logic in `resources/js/Modules/Customers/`). A property
  form started from a customer's file (`/properties/create?customer=<uuid>`) receives that customer by name only
  (`initialCustomer`); both property forms receive the browser Maps key (`googleMapsApiKey`).
- A property or customer with claims is not deleted: the Claims module refuses it from a model
  `deleting` hook (`ClaimsServiceProvider`), so this module does not import Claims.
- Other modules reach customers and properties through `Adapters/`, which implement the
  `CustomerDirectory` and `PropertyDirectory` ports over the same actions and validation as the screens.
- Only `owner` counts toward the rule. Whether a claim needs a signer on file is a Claims decision.
- `address`, `city`, `state` and `zip_code` are optional apart from `address`, as in 2024; a stricter
  claim-intake contract belongs with the Claims module.
- No duplicate-person detection beyond the e-mail (two spellings of one person with different e-mails are two customers).
- Seeded role grants: `ADMIN` holds both modules. Inspectors (`TECHNICAL_SERVICES`) hold neither; they
  pick and register customers and properties through claim intake only.
- Search is a substring match over several columns, served on PostgreSQL by one trigram index per
  table. A search column added later must join that index, or the whole `OR` scans again.
- Exports load a set of ids fixed at the start (`Shared/Infrastructure/Export/ExportRows.php`). A PDF holds 500 rows as
  short tables; CSV and XLSX hold 10,000. Larger PDFs would need a queued export, which is not built.
- The property `state` filter compares `lower(state)`, which the `(state, city)` index cannot serve. It
  stays a scan on purpose: the fix is either a rewrite of free-text states ("Texas" is not "TEXAS") or a
  `lower(state)` index, and neither pays at a few thousand rows. That index is not added.
- The API updates through `PATCH` only. The web edit form sends `PUT`, which this module treats as the
  same partial update, because Inertia forms use that verb; nothing outside the module relies on it.
