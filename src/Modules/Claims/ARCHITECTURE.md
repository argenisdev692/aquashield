# Claims — ARCHITECTURE.md

mode: FLAT

## Why FLAT

One aggregate (the claim and what hangs from it). Trigger 2 (invariants) holds. There is no state
machine, no replaceable persistence and no extraction plan.

Trigger 3 is a judgement call, decided on 2026-12-17: the tests do fake mail and file storage, and read
strictly that is a second trigger. It is not counted, because Laravel's own fakes are enough and the
module needs no layer of its own to substitute those services. Review this when scope sheets add rules
to the module.

What the module needs from other modules goes through the ports below, which does not by itself call
for layers.

## Declared exceptions (2026-12-17)

Both are listed in `backend-php/SKILL-ARCHITECTURE.md` §3.

- **Other modules' models.** The relations and reference catalogues import their Eloquent models, and
  `RestoreClaimsAction` and `ClaimsServiceProvider` read or guard customers and properties directly.
- **One transaction across aggregates.** Filing writes the claimant, property, companies and claim
  together, so a refused claim leaves no half-registered records.

## Triggers evaluated (1 of 4)

- [ ] ≥3 models with business rules (`Claim`, and `ClaimPublicAdjuster`: one active adjuster per claim)
- [x] Invariants: claimant contact, claimant on the property, row ownership
- [ ] Tests that need to swap out persistence or an external service (see above)
- [ ] Roadmap: extraction to a microservice

## What it reads from other modules

| Port (`Shared\Domain\Ports`)                                                      | Adapter                                                       |
| --------------------------------------------------------------------------------- | ------------------------------------------------------------- |
| `InsuranceCompanyDirectory`, `PublicCompanyDirectory`, `MortgageCompanyDirectory` | `{Module}\Adapters\...`, over `CatalogCompanyDirectory`       |
| `CustomerDirectory`                                                               | `Customers\Adapters\CustomerDirectoryAdapter`                 |
| `PropertyDirectory`                                                               | `Customers\Adapters\PropertyDirectoryAdapter`                 |
| `DocumentTemplateDirectory`                                                       | `DocumentTemplates\Adapters\DocumentTemplateDirectoryAdapter` |

It also offers `ClaimDirectory` (who reaches a claim and the values printed on its documents, used by
`ScopeSheets`) and reads `ScopeSheetDirectory` for the photos of the claim screen.

Adapters live with the data they write and are bound in `SharedServiceProvider`. The claim module never
calls another module's action or validation class. Model imports are the exception declared above.

## Rules and where they hold

| Rule                                                                                                | Enforced in                                           | Tested in                               |
| --------------------------------------------------------------------------------------------------- | ----------------------------------------------------- | --------------------------------------- |
| A claimant has first name, last name, e-mail and cell phone                                         | `ClaimValidation` (new), `SaveClaimAction` (existing) | `ClaimApiTest`                          |
| The claimant is on the property; intake never hands over the owner                                  | `PropertyDirectoryAdapter::attach`                    | `ClaimApiTest`                          |
| A new person joins a property on file only with `UPDATE_PROPERTY` or by whoever registered it       | `SaveClaimAction`, `PropertyDirectoryAdapter::attach` | `ClaimApiTest`                          |
| An existing customer joins a property through a claim only with `UPDATE_PROPERTY`                   | `SaveClaimAction`, `PropertyDirectoryAdapter::attach` | `ClaimApiTest`                          |
| Without `MANAGE_ALL_CLAIM` a person reaches only the claims they referred                           | `ClaimAccess`, `ClaimBuilder::visibleTo`              | `ClaimApiTest`                          |
| Other signers come with the claim, one per free place on the property                               | `ClaimValidation`, `SignerPlaces`                     | `ClaimApiTest`                          |
| Only a claim manager assigns a claim to someone else                                                | `SaveClaimAction`                                     | `ClaimApiTest`                          |
| One claim per internal id, deleted claims included                                                  | unique index                                          | `ClaimApiTest`                          |
| The claim number (`AQ-000123`) is generated, one past the last registered claim; no request sets it | `SaveClaimAction`                                     | `ClaimApiTest`                          |
| Documents, e-mails and exports name a claim by the office's number, never the insurer's             | `ClaimDocumentVariables`, mails, exports              | `ClaimNotificationTest`, `ClaimApiTest` |
| A new claim is dated today in `claims.timezone`; the work date is set on a later edit               | `SaveClaimAction`, `ClaimValidation`                  | `ClaimApiTest`                          |
| An identical filing is refused for a minute                                                         | `SaveClaimAction`                                     | `ClaimApiTest`                          |
| An unlisted company is reused by name (ignoring case) or created                                    | `CatalogCompanyDirectory::findOrCreate`               | `ClaimApiTest`                          |
| Claimant, property, companies and claim commit together or not at all                               | `SaveClaimAction` transaction                         | `ClaimApiTest`                          |
| A property or customer with claims is not deleted; a claim does not return onto a deleted one       | `ClaimsServiceProvider`, `RestoreClaimsAction`        | `ClaimApiTest`                          |
| No personal data in the audit log                                                                   | `Claim::getActivitylogOptions`                        | `ClaimApiTest`                          |

Both claimant checks run when the claimant or the property changes, not on every edit, so an old claim
stays editable after a property changes hands.

## Notifications and documents

| When                                                        | Queue    | What happens                                                                                                                  |
| ----------------------------------------------------------- | -------- | ----------------------------------------------------------------------------------------------------------------------------- |
| A claim is created (end of the wizard)                      | `heavy`  | The company agreement template is filled and stored as a PDF in the private bucket                                            |
| That job ends, with or without a document                   | `emails` | One e-mail to each signer (owner, co-owners, additional signers) with the PDF, one to the company mailbox and the ADMIN users |
| A manager asks for a missing one (`POST /{uuid}/agreement`) | `heavy`  | Same job; when the PDF is written, one e-mail to each signer and none to the office                                           |
| An adjuster is assigned (`PUT /{uuid}/public-adjuster`)     | `heavy`  | The adjuster's HTML template is filled and stored as a PDF                                                                    |
| That job ends, with or without a document                   | `emails` | One e-mail to the adjuster, with the PDF when there is one                                                                    |

Job payloads carry uuids only. A claim or assignment removed before the worker runs sends nothing.
Only `MANAGE_ALL_CLAIM` holders assign an adjuster, and a claim has one active adjuster (partial unique
index). The adjuster holds no claim permission: they receive the e-mail and see nothing else.

`Support\ClaimDocumentVariables` fills facts on record only. Signatures and initials of people, price,
cancellation terms, `affected_areas`, `actions_taken` and `work_description` print blank. The company
signature, from `CompanyData`, is applied.

## Decisions against the 2024 schema

- Foreign keys restrict instead of cascading: deleting a user or a catalogue row must not erase claims.
- `claim_status` is `claim_status_id`; the four date strings are `date` columns.
- `company_signatures` does not exist: `company_data_id` plus a `signature_path` snapshot, set by the server.
- `claimant` (`customer_id`) and the three companies are recorded on the claim.
- `claim_internal_id` is unique.

## Accepted debt

- The insurer's claim number (`claim_number`) has no screen field since 2026-12-31: only the API sets
  it. No document, e-mail or export prints it.
- Signatures, DocuSign envelopes and the full and alliance agreement tables have schema and models only.
  Their columns are file paths and identifiers, so the feature that produces each one writes it.
- The agreement goes out unsigned: nothing captures customer signatures yet.
- A written document is not regenerated. A missing agreement is requested again by a manager, and
  assigning the same adjuster again retries a missing adjuster document. There is no unassign.
- Delivery is at least once: a retry after the provider accepted a message can send it twice.
- `claim_services` waits for `service_requests`. Scope sheets live in `Modules\ScopeSheets`.
- Filing on behalf of an existing customer who lacks a last name or cell phone is refused; completing them
  needs `UPDATE_CUSTOMER`, which inspectors do not hold.
- Anyone who may file a claim may register an unlisted company, a claimant and a property through it,
  without the catalogue or customer permissions (product decision, 2026-12-17).
- Search is a substring scan; add trigram indexes on the claim numbers when the table is large.
