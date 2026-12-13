# TaxDocuments

mode: FLAT

Federal tax forms of AquaShield, individuals and vendors. Separate from `DocumentTemplates`: a W-9 is a tax record
with its own number, history and access rules, not a contract template.

Triggers (2 are needed for PROGRESSIVE): three are met. Invariants, yes (closed forms are immutable, one draft and
one signed form per payee). Models with rules, yes (`TaxPayee`, `W9Form`, `W9Certification`). Substituted service,
yes (`W9ConcurrencyTest` swaps `HtmlPdfPort` and `TransactionPort`). Extraction, no.

**Declared deviation, 2026-12-12.** The module stays FLAT: the rules live on the models and in two actions, and the
ports the tests swap are already in `Shared`, so layers would move files without adding a boundary. Review by
2027-06-12, or earlier if the vendor signing link or the review step is built.

## Model

- `TaxPayee`: `company` (linked to `company_data`, only one), `individual` (optionally linked to a user) or
  `vendor` (stands alone). It cannot be deleted while it has forms. A vendor or an individual can be renamed; the
  company cannot, because its name is the company data's (`RenameTaxPayeeAction` refuses it, and the screen sends
  `canRename: false`).
- `TaxDocuments` updates the company payee's name when `company_data` is renamed (its provider listens).
- Relations to `users` are declared on both sides and keep a soft-deleted account: `TaxPayee::user` /
  `User::taxPayee`, `W9Form::creator` / `User::createdW9Forms`, `W9Form::verifier` / `User::verifiedW9Forms`,
  `W9Certification::signer` / `User::w9Certifications`.
- `W9Form`: one row per version of Form W-9 Rev. March 2024. `draft → signed → superseded`, or `draft → rejected`.
  Only a draft can be edited or deleted. A correction is a new version.

## Security

- `tin` is encrypted with the application key and is never serialised, logged or put in the audit trail. Screens use
  `maskedTin()`. **Losing `APP_KEY` loses every stored number**; rotate it with `APP_PREVIOUS_KEYS`.
- `W9FormPolicy`: `viewTaxId` needs `VIEW_TAX_ID_TAX_DOCUMENT`. `download` needs `DOWNLOAD_TAX_DOCUMENT`, plus
  `viewTaxId` for any payee other than the company. The seeder gives `ADMIN` neither `VIEW_TAX_ID` nor the vendor
  downloads that follow from it.
- **Signing on screen is the company certifying under penalties of perjury.** It needs `SIGN_TAX_DOCUMENT`, which the
  seeder gives only to `SUPER_ADMIN`, and the company payee. No role may do it for a vendor or an individual:
  the policy and `SignW9Action` both refuse. The signer's name is the account's, never typed.
- The signer reads `GET /api/w9-forms/{uuid}/certification` and sends back its `sha256` (the wording) and
  `draft_sha256` (`W9Form::contentSha256()`, the content). A draft edited in between is refused. A client reads the
  certification before the draft it shows. `w9_certifications` keeps
  who, when, IP address, user agent, the exact wording and the hashes of the blank and signed forms. Rows are never
  updated or deleted. The address and browser stay out of the activity log.
- A scan is a paper signature by its payee. Filing it records who filed it and certifies nothing for that user. It
  closes the draft and replaces the form in force, so for the company it takes `SIGN_TAX_DOCUMENT` as well:
  `W9FormPolicy::fileSignedCopy` and `SignW9Action::fromScan` both ask, and `ADMIN` cannot file it. A vendor's or an
  individual's scan needs only the rights to update and to take that file.
- The guards are model events and partial unique indexes. A query-builder `update()` skips the events, so writes go
  through the models.
- A text field that looks like an image data URI is refused (`W9DraftRequest`): the renderer would draw it.
- The events only see the instance in memory. Every write to a draft therefore reads it again with
  `W9Form::lockDraft()` inside a transaction.
- The model's log names no personal data, so `w9_draft_updated` and `tax_payee_renamed` record which fields changed,
  never their values.

## API and PDF

- `/api/tax-payees` (list, create, show with history, rename, new draft) and `/api/w9-forms/{uuid}` (show, edit and
  delete a draft, `certification`, `sign`, `signed-copy`, `pdf`).
- `Templates/w9-2024-03.html` is the official form with variables; `Support/W9Template` is the only place a record is
  put into it, and the shared `HtmlPdfPort` renders it. A test checks the two list the same variables. A new IRS
  revision is a new file and a new `form_revision`.
- **The form carries legal wording.** It is read from the private bucket (`tax-documents/w9-2024-03.html`), and
  printed only when its SHA-256 equals `W9Template::APPROVED_SHA256`. A missing or different copy prints nothing:
  preview and on-screen signing fail until it is put back (`W9TemplateSeeder`). The file in the repository is the
  reviewed reference. Changing the form means changing it, that hash and, for the certification,
  `W9CertificationWording` in one reviewed commit, then replacing the copy in the bucket.
- `pdf` returns the stored signed copy, or a preview of the draft. It is audited and sent with `no-store`.
- Signing is either on screen (`signature_image` and the certification) or a scan of a paper-signed form. The image
  must be a real PNG or JPEG with visible ink. The document is rendered and stored before any row is locked; the
  transaction then refuses it if the draft changed, supersedes the previous signed version and freezes.
- Instants are stored in UTC. The date printed on a form, and `signed_on` in the API, are in the zone of
  `config/tax-documents.php`.

## Screens

- `/tax-documents` (`Routes/web.php`, `Http/Controllers/TaxPayeeController` and `W9FormController`) is the browser's
  transport: Inertia pages and redirects over the same actions, policy and requests as the API. A browser has no way
  into `/api` (Sanctum is not stateful here), so the API stays for other clients. `/pdf` is the one route both share: it
  answers a file either way.
- Every route holds the API's permission, and the policy asks again on each form. What a user may do with each version
  reaches the page as `W9FormAbilitiesData`, decided by the policy; the screen never infers a right from a status or a role.
- Pages: `Pages/TaxDocuments/{Index,Show,Create,Edit,Sign}` over `Modules/TaxDocuments`. The list is a server table
  (search and `filter[kind]` in the URL, read by `TaxPayeeController::filterInput`).
- `TaxPayeeController::show` sends `formTimezone` (the zone of `config/tax-documents.php`) so the scan dialog can refuse
  a date the server would. The history is read once and set on the payee, for `TaxPayeeData` to use.
- The taxpayer number is write-only on the screen. It is kept or replaced, never shown, and a draft started from the
  signed version carries it over without it reaching the browser.
- `bootstrap/app.php` does not flash `tin` or `signature_image`. A refused save redirects back with the request flashed
  into the session, and neither may be written there.
- Not offered: linking an individual payee to a user (`user_uuid`; needs a list of users to choose from) and exports of
  the payee list.

## Tests

`W9WebTest` covers the screens: props, abilities, the redirects, the session and the PDF route.

SQLite has no row locks. `W9PostgresConcurrencyTest` proves them with two PostgreSQL connections in two processes;
it is skipped on SQLite and runs with `composer test:pgsql` and in the PostgreSQL CI job.

## Not built yet

A link for vendors to fill and sign their own form (until then `ADMIN` can create a vendor draft but cannot sign or
download it), and review (`rejected`, `verified_at`).

## Where files live

The `r2_private` disk (`R2_PRIVATE_BUCKET`), reached through `Shared\Domain\Ports\PrivateStoragePort`. Public access
on that bucket must stay off. The app refuses to use the public bucket in its place.
