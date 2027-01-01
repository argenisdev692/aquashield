# Invoices — ARCHITECTURE.md

mode: FLAT

## Why FLAT

One aggregate: an invoice and its lines. It has real invariants, but no replaceable persistence, no
external service and no extraction plan. The money rules are the estimate's own pure ones.

## Triggers evaluated (1 of 4; FLAT needs fewer than 2)

- [ ] ≥3 models with business rules: two models, and only the aggregate has rules
- [x] Invariants: see the table below
- [ ] Tests that need to swap out persistence or an external service
- [ ] Roadmap: extraction to a microservice

## Boundaries

- Claims are reached through `ClaimDirectory`.
- **Declared exception** (`backend-php/SKILL-ARCHITECTURE.md` §3): imports the `Claim` model and
  `ClaimBuilder` (row scope and search, defined once), the `Estimate`, `EstimateItem` and `EstimateStatus`
  types (what is billed), and `EstimateTotals` and `Hundredths`, so an invoice and its estimate never differ by a cent.
  The printed invoice also reads the `Collections` mailbox from the `EmailData` model.
- Two surfaces over the same actions: the Sanctum API, and the Inertia screens (`Routes/web.php`,
  `resources/js/Pages/Invoices`). The claim picker loads from `invoices/options/claims`.
- The claim screen reads invoice state through `InvoiceDirectory` (`Adapters/InvoiceDirectoryAdapter`).
- Inverse relations (`Claim::invoices`, `Estimate::invoices`, `User::createdInvoices`) are registered by
  this module's provider, so the owners do not import it.

## Rules and where they hold

| Rule                                                                                            | Enforced in                                                   | Tested in                          |
| ----------------------------------------------------------------------------------------------- | ------------------------------------------------------------- | ---------------------------------- |
| Only an approved estimate of the same claim is invoiced                                         | `InvoiceSource::billable`, `CreateInvoiceAction`              | `InvoiceApiTest`                   |
| The claim screen offers the invoice only when an estimate is approved                           | `ClaimController::show` (`invoiceReady`)                      | `InvoiceWebTest`                   |
| A person reaches only invoices of live claims they reach                                        | `InvoiceAccess`, `visibleTo`                                  | `InvoiceApiTest`                   |
| Only a draft changes                                                                            | `UpdateInvoiceAction`                                         | `InvoiceApiTest`                   |
| draft → sent → paid; sent → draft (reopened); draft or sent → cancelled; final: paid, cancelled | `InvoiceStatus::canBecome`                                    | `InvoiceApiTest`                   |
| Nothing without lines is sent                                                                   | `ChangeInvoiceStatusAction`                                   | `InvoiceApiTest`                   |
| The amount paid never exceeds the total                                                         | `InvoiceWriter`                                               | `InvoiceApiTest`                   |
| Only a draft or cancelled invoice with no payment on it is deleted                              | `InvoiceBuilder::deletable`, `Invoice::isDeletable`           | `InvoiceApiTest`, `InvoiceWebTest` |
| Paying or cancelling must send the `updated_at` reviewed                                        | `ChangeInvoiceStatusAction`                                   | `InvoiceApiTest`                   |
| The billed person's details and free text stay out of the audit log                             | `Invoice::getActivitylogOptions`                              | `InvoiceApiTest`                   |
| What was sent is kept line by line, every time it is sent                                       | `ChangeInvoiceStatusAction` (`invoice.sent`)                  | `InvoiceApiTest`                   |
| The same create sent again makes no second invoice                                              | `CreateInvoiceAction`, unique `(created_by, idempotency_key)` | `InvoiceApiTest`, `InvoiceWebTest` |

## Decisions

- **Numbering.** `INV-0001`, taken from the row id in the creating transaction: unique without a counter.
  A rolled-back creation leaves a gap. The number cannot be typed by hand.
- **Several invoices per claim and per estimate** are allowed, for progress billing
  (`docs/INVOICE_MODULE/ESTIMATE-INVOICE.txt`). Nothing stops billing the same estimate twice on purpose.
- **A create can be retried.** The client sends an optional `idempotency_key` (a UUID made once per
  invoice; the form makes one per screen). The same key from the same person returns the invoice the first
  request made, whatever the retry carries and even if it was deleted since; a key used for another claim
  or estimate is a 422. Requests without a key are each their own invoice. Unique on
  `(created_by, idempotency_key)`; the claim row lock makes a racing retry wait for the first request.
- **Overhead, profit and tax** start as the estimate's rates and can be changed on the draft.
  Depreciation and the deductible are not taken off: the invoice bills the work.
- **A sent invoice can be reopened and rewritten**, so sending writes an `invoice.sent` audit entry with
  each line's name, unit, quantity, rate, amount and taxable flag, and the totals. Descriptions are left
  out like every other free text. The draft's own lines are replaced on every save and not kept.
- **Billing details copy the customer and property as they are**, so the e-mail column is as long as the
  customer's (255) and the address allows what a property can add up to (1,000).
- **Claim facts** (insurer, policy number, loss date and type) are copied on every draft save
  and stay as they were once the invoice is sent. The claim number printed and shown is the office's
  (`AQ-000123`), read from the claim, which never changes it. The `claim_number` column still keeps
  the insurer's number as it was at invoicing; nothing prints it.
- **From the legacy table** (`invoice_demos`): the `print_pdf` status and the `pdf_url` column are gone.
  Printing is an action in any status, and the PDF is rendered on request, so nothing is stored.
  `date_received`, `date_inspected` and `date_entered` are dates, not date-times.

## The printed document

`resources/views/exports/invoice.blade.php` follows the sample in `docs/INVOICE_MODULE`. "Ways to pay"
prints the bank details of Company Data, and its `invoice_notes` stand in when an invoice has no note.
The logo is the bundled one (`CompanyProfile::invoiceLogoDataUri`). Card brands and the sample's "View
and pay" button are not printed: the app takes no card payment and has no payment link.

## Performance

At most 300 lines and 100,000 characters of descriptions, the estimate's measured limits, so the PDF
renders in the request. List exports: 10,000 rows for CSV and XLSX (streamed), 500 for PDF. No cache,
queue or event: nothing here is slow or has a second consumer.

## Accepted debt

- Payments are one figure on the invoice, not records. A deposit received after sending means reopening
  the draft. A payments module would replace `amount_paid_minor`.
- The stale-edit check holds to the second (`StaleEditRule`).
- Locking is not proven on SQLite, and the PostgreSQL lane (`composer test:pgsql`) was not run: its
  configured host is remote.
- The list sorts by `total_minor` and `balance_due_minor` have no index.
- A claim with invoices can still be soft-deleted, which hides them until it is restored.
