# DocumentTemplates — ARCHITECTURE.md

mode: FLAT

## Why FLAT

Three tables with the same shape: a named, typed record that points at one private file. The rules are
file validation, soft delete, one active document per owner and that an adjuster only reads its own. No state
machine, replaceable persistence or second deployable.

## Triggers evaluated (1 of 4; FLAT needs fewer than 2)

- [ ] ≥3 models with business rules: three concrete models that share one set of rules
- [x] Invariants: see the table below
- [ ] Tests that need to swap out persistence or an external service: the `r2` disk is faked with
      `Storage::fake`, and `TemplateFileStorageTest` mocks `PrivateStoragePort`
- [ ] Roadmap: extraction to a microservice

## Boundaries

- `Models/TemplateModel.php` holds what the kinds share. `DocumentTemplate` (`/document-templates`,
  `*_DOCUMENT_TEMPLATE`, the company agreement), `DocumentTemplateAlliance` (`/document-template-alliances`,
  `*_DOCUMENT_TEMPLATE_ALLIANCE`) and `DocumentTemplateAdjuster` (`/document-template-adjusters`,
  `*_DOCUMENT_TEMPLATE_ADJUSTER`) are its subclasses.
- The alliance and adjuster tables suffix their columns with `_alliance` and `_adjuster`.
  `TemplateModel::column()` is the only translation: requests, responses, filters and sorts use `template_name`,
  `template_description` and `template_type` for all.
- `Enums/TemplateKind.php` is the one place that lists what differs between them: slug, page folder, label,
  permissions, model, the duplicate message and the owner rule.
- `Http/Controllers/TemplateController.php` (web) and `Api/TemplateController.php` hold the transport. Their
  subclasses only name the kind and the `store`/`update` requests. Each request class knows its kind by
  itself, because Scramble reads the rules without a route. Bulk requests, export and the route files serve
  every kind.
- `Actions/SaveTemplateAction` is the only create and update path. `Actions/IssueTemplateDownloadAction` is the
  only way a link is handed out.
- `Actions/RestoreTemplatesAction` is the only restore path: calling `restoreEach` directly skips the 422.
- `Support/TemplateFileStorage` is the only door to the object store, through `PrivateStoragePort`.
- Migrations, factories and the seeder live in the project's `database/` folder (FLAT layout).
  `DocumentTemplateSeeder` loads the company's agreement files through the same rules and save action as an
  upload and reads `seed.document_templates_path`. `CatalogSeeder` calls it after its commit, since it writes
  to R2, and skips it when `R2_PRIVATE_BUCKET` is not set.
- **Cross-module dependency, accepted:** this module reads `Modules\AllianceCompanies\Models\AllianceCompany`
  (foreign key, options, availability check) and `AllianceCompany::documentTemplates()` is the inverse side.
  Only models are shared. It also reads `App\Models\User` for the uploader and the adjuster.

## HTML templates and PDF

`GET|POST /{uuid}/pdf` renders an `.html` template (`Actions/RenderTemplatePdfAction`, the shared `HtmlPdfPort`).
`POST` fills `${name}` variables from the body; values are escaped, a `data:image/png|jpeg;base64,` value is drawn
as a picture, and a missing one prints blank. `GET` prints the template blank. A fixed-layout "pdf2html" export is
rebuilt first (CSS transforms to `left`/`top`, inline SVG to pictures), because dompdf cannot place it otherwise.
Its embedded WOFF fonts are unpacked to TrueType and each baseline is moved to where the export's
`ascent-override` puts it; the converted fonts are cached in `storage/framework/cache/template-fonts`. Filled
values use Helvetica, since an embedded font only holds the template's own letters. A run with `data-width="N"`
wraps its value inside N pixels. Hyperlinks the converter adds are refused on upload and must be removed from the
file. Any other HTML is rendered as written.

One render is bounded by `Support/TemplateVariableValues`: 100 values, 2 000 characters of text each, and
4 megapixels of PNG or JPEG pictures together. The 6-page W-9 export takes under 1 s and 86 MB, and the largest
allowed picture about 2.5 s and 150 MB (measured on the development machine), so it stays in the request, with
its own 20/min budget.

Uploaded HTML is untrusted. `Support/InertHtml` parses it as a browser would and accepts only listed document
and drawing elements, no event handlers, no CSS escapes or `@import`, and references that are an anchor or an
inline picture or font checked by its bytes (no SVG files). dompdf also runs with no network, PHP or script and a
scratch `chroot`. A download link saves the file as an attachment, so it never opens as a page.

## Who sees an adjuster template

`TemplateKind::queryFor()` and `findFor()` are the only definition. A user without
`UPDATE_DOCUMENT_TEMPLATE_ADJUSTER` sees the rows whose `public_adjuster_id` is their own: lists, filter
options and exports are limited to them, and another owner's record answers 403. The rule is by permission,
not by role, so a new read grant starts restricted. Every request that reads goes through one of those two
methods; `query()` is for writes already authorised and for the seeder.

`PUBLIC_ADJUSTER` holds `VIEW_ANY` and `VIEW` of this kind and nothing else, by decision: view and
download. It has no access to company or alliance templates.

## Rules and where they hold

| Rule                                                                               | Enforced in                                                                               | Tested in                                         |
| ---------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- | ------------------------------------------------- |
| A file is a real PDF, a DOCX without a macro project, or inert self-contained HTML | `TemplateDocumentFile`, `InertHtml`, `TemplateValidation`                                 | `DocumentTemplateTest`, `DocumentTemplatePdfTest` |
| An object is private and its key is generated by the server                        | `TemplateFileStorage`                                                                     | `TemplateFileStorageTest`                         |
| A template is only assigned to an active alliance company                          | `SaveTemplateAction` under a shared lock                                                  | `DocumentTemplateTest`                            |
| A template is only given to an active public adjuster                              | `SaveTemplateAction` under a shared lock                                                  | `DocumentTemplateAdjusterAccessTest`              |
| One active document for the company, each alliance company and each adjuster       | partial unique indexes; `SaveTemplateAction` and `RestoreTemplatesAction` map them to 422 | `DocumentTemplateTest`                            |
| An adjuster only reads, exports, deletes and restores its own                      | `TemplateKind::queryFor()` / `findFor()`                                                  | `DocumentTemplateAdjusterAccessTest`              |
| A failed write leaves no new object behind                                         | `SaveTemplateAction`                                                                      | `DocumentTemplateTest`                            |
| The old file is removed only after the replacement committed                       | `SaveTemplateAction`                                                                      | `DocumentTemplateTest`                            |
| A soft-deleted template cannot be edited or downloaded                             | soft-delete scope                                                                         | `DocumentTemplateTest`                            |
| A change and its audit entry commit together                                       | transaction; activity log buffer off                                                      | review                                            |

## Security and consistency

- Every route is authenticated, throttled and behind a permission of its kind. Web adds `verified`, the API
  adds `account.active`. Uploads share 20/min, exports 10/min.
- **SUPER_ADMIN and ADMIN manage, by decision.** `PUBLIC_ADJUSTER` reads its own.
  `DocumentTemplatePermissionGrantsTest` fails if a seeder change hands out anything else.
- Company and alliance templates have no owner check. `uploaded_by` records who uploaded the current file; it
  is server-assigned and is not ownership.
- Files are private. A download is a signed link valid for 15 minutes, audited per request without the URL.
- Upload: `pdf`/`docx`/`html` by extension and by content, at most 10 MB. Nothing is extracted from a zip.
- Exports apply the list filters, sanitise every cell, are capped by `ExportLimit` (CSV/XLSX 10 000 rows,
  PDF 2 000) and are audited once the rows were produced. They never contain the object key.
- Two edits of one record serialise and the last one wins; there is no version check.

## Database

- All three tables: soft deletes, a unique `uuid` (UUIDv7) and indexes for the default order, name and type
  among active or deleted rows. `uploaded_by` is `SET NULL`; `alliance_company_id` and `public_adjuster_id` are
  `RESTRICT`.
- The one-per-owner indexes exclude deleted rows and need PostgreSQL or SQLite; the migration refuses any other
  driver.
- There is no `signature_path_id`: templates use the single company signature held by `CompanyData`, by
  decision. Nothing here reads or merges that signature.
- Search is a substring match and cannot use a btree index. The catalogue is small; revisit with a
  PostgreSQL trigram index if it grows.
- Date filters are whole UTC days, both ends included, as a half-open range on `created_at`.

## Accepted debt

- No antivirus scan or content disarm: a PDF may carry active content. Only ADMIN and SUPER_ADMIN upload.
  Add scanning before any less trusted actor can upload.
- Names are not unique across owners: each owner holds one document.
- Deleting an alliance company keeps its templates listed under the company name. No new assignment to it
  is possible.
- No purge: a soft-deleted template keeps its object so a restore is whole.
- PDF rendering runs in the request. Queue it if documents grow or the final merge needs many at once.
- `download` hands back the uploaded file, so an HTML template downloads as HTML; its PDF is `/pdf`.
- No cache, queue or domain event: lists are one indexed query plus fixed eager loads, and exports stream
  under a row cap. Promote the PDF export to a queued job if 2 000 rows proves too slow.
- The Inertia pages exist (`Pages/DocumentTemplates`, `Pages/DocumentTemplateAlliances`,
  `Pages/DocumentTemplateAdjusters`, each Index/Create/Edit/Show over `Modules/DocumentTemplates`), with a rail
  link per kind. The screens do not yet offer to fill an HTML template's `${name}` variables (`POST /{uuid}/pdf`):
  the server does not list a template's variable names, so that needs a backend change first. The list has no
  uploader filter for the same reason: the page is given no list of uploaders.

## Where files live

The `r2_private` disk (`R2_PRIVATE_BUCKET`), reached through `Shared\Domain\Ports\PrivateStoragePort`. Public access
on that bucket must stay off. The app refuses to use the public bucket in its place.
