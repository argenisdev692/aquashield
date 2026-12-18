# Claim module — research log

Date: 2026-12-17

## Local sources consulted

- `docs/claim_module/*.php` — all 11 legacy migrations read in full.
- `backup/claim_module/` — confirmed same claim tables plus legacy customer/property migrations.
- Existing modules: `Customers` (models, actions, validation, architecture), `ClaimStatuses`,
  `InsuranceCompanies`, `PublicCompanies`, `MortgageCompanies`, `LeadAppointment` (PROGRESSIVE
  provider, actions, ports, Data, tests), `CompanyData`, catalogues.
- `Shared`: ports, DTOs, `TransactionPort`, `CatalogModel`/`CatalogBuilder`, `SearchPattern`,
  `CatalogInput`, `UsPhoneNormalizer`, `Permission`, `SharedServiceProvider`.
- Architecture tests: `ModuleComplexityTest`, `DesignSmellsTest`, `FrontendRouteLinksTest`.
- `phpunit.xml`: tests run SQLite `:memory:`; module tests opt into `RefreshDatabase` explicitly.

## External documentation consulted

- **Context7** `/laravel/docs` (Laravel 13.x, served current docs): `HasUuids` generates UUIDv7
  identifiers by default; `uniqueIds()` selects a non-primary UUID column; `uuid()` column type;
  route model binding customization.
- **Context7** `/websites/spatie_be_laravel-data` (v4): `#[MapOutputName(SnakeCaseMapper::class)]`
  for snake_case wire names; optional/nullable constructor properties.
- **Firecrawl search**: PHP 8.6 release notes (php.net / stitcher.io / php.watch) confirming
  typed class constants, readonly defaults, partial function application. Used only to confirm the
  existing project stack facts; no new PHP 8.6-only feature is required by this change.
- **Tavily**: search quota exhausted for this environment (HTTP 432 plan limit); no results used.

## Decisions from product owner

- Add nullable company FKs to `claims`; accept uuid or inline company data via ports.
- Claim customer contract requires first name, last name, e-mail, cell phone; Customers unchanged.
- Adapt missing `company_signatures` to `company_data_id` + `signature_path`; defer `claim_services`.
- Ship all claim tables/models/relations and nested claim create/update; sub-resources can follow.
