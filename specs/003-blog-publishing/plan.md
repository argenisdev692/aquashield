# Technical plan: Blog Publishing

> Phase 3 · PLAN — Defines HOW it's built, verified against `research.md`.

**Feature ID:** 003-blog-publishing
**Based on:** spec.md, research.md

## 1. Technical summary

Deliver two backend modules using the repository's actual stack. `Blog` owns the category taxonomy and is FLAT: one aggregate, Eloquent CRUD, typed Data contracts, API controllers, focused actions/queries, and no Domain/Application/Infrastructure folders. `Post` is PROGRESSIVE because publication state, scheduled publishing, AI generation lifecycle, external AI/storage boundaries, and DB-free handler tests are real invariants.

The user confirmed backend-only delivery and SUPER_ADMIN-only default grants. Existing untracked Inertia/Vue page work, social/reel generation, voiceover, and PDF export surfaces are out of scope and will not be completed in this release.

## 2. Technology stack (verified with real-time research)

| Component           | Choice                                        | Verified version | Source / justification                       |
| ------------------- | --------------------------------------------- | ---------------- | -------------------------------------------- |
| Language/Framework  | PHP + Laravel                                 | 8.6.0 / 13.44.1  | `php -v`, `composer show`; research.md §1    |
| Database            | PostgreSQL production; SQLite in-memory tests | driver confirmed | `config('database.default')`; research.md §1 |
| Auth                | Laravel Sanctum + Spatie permissions          | installed stack  | repository OWASP stack                       |
| Response/validation | Spatie Laravel Data + FormRequest             | 4.23.1           | research.md §1                               |
| AI                  | Laravel AI shared gateway                     | 1.4.2            | research.md §1–5                             |
| Image processing    | Intervention Image                            | 4.4.1            | research.md §1                               |
| API docs            | Scramble                                      | 0.13.55          | research.md §1, §3                           |
| Queue/cache         | Existing database queue + configured cache    | existing stack   | no infrastructure change                     |

## 3. Architecture

### Blog — FLAT

- `Models/BlogCategory.php`: Eloquent aggregate, UUIDv7, soft deletes, audit allowlist.
- `Data/`: admin/public/filter response contracts.
- `Http/Controllers/Api/`: authenticated CRUD and public read endpoints.
- `Http/Requests/`: mutation validation.
- `Actions/`: upload + persistence + cache invalidation operations that genuinely do more than forward arguments.
- `Queries/`: named public/admin reads where filtering or response shaping is non-trivial.
- `Routes/api.php`: public and authenticated API surfaces only.
- No `Domain/`, `Application/`, or `Infrastructure/` directories.

### Post — PROGRESSIVE

- `Domain/`: status/image/generation enums, ports, exceptions, pure quality rules.
- `Application/`: DTOs, command/query handlers, orchestration; no Eloquent, facades, HTTP, or concrete validation rules.
- `Infrastructure/`: Eloquent models/repositories, AI adapters, cache adapter, queue job/dispatcher, console command, migrations.
- `Http/`: API controllers and FormRequests; transport validation and response mapping only.
- `Routes/api.php`: public reads, authenticated CRUD, authenticated AI generation.
- `Providers/PostServiceProvider`: bindings, routes, rate limiters, command registration.

### Cross-module relationship

`posts.category_id` references `blog_categories.id`. Post Infrastructure may import the Blog Eloquent model solely to declare the FK relationship and resolve category data; no Post Domain/Application/Http code may import Blog internals. This narrow persistence exception is documented in both architecture records and reviewed with the module.

### Shared AI gateway

All provider calls go through `Shared\Infrastructure\AI\AIClientInterface`. Add a backwards-compatible optional image model parameter, implement the missing prompt-cache trait, and remove the unimplemented speech/reel dependency from the core text adapter.

## 4. Data model (physical schema)

### blog_categories

- `id`: bigint PK
- `uuid`: UUID unique
- `blog_category_name`: string(150), required
- `blog_category_slug`: string(180), unique
- `blog_category_description`: text nullable
- `blog_category_image`: string nullable, managed object key
- `status`: string(20), default `active`, check `active|suspended`
- `user_id`: nullable FK users null-on-delete
- timestamps + soft deletes
- index `(status, created_at)`

### posts

- `id`: bigint PK
- `uuid`: UUID unique
- `post_title`: string(180)
- `post_title_slug`: string(200), unique
- `post_content`: long text
- `post_excerpt`: text nullable
- `post_cover_image`: string nullable, managed object key only
- `meta_title`, `meta_description`, `meta_keywords`: nullable bounded strings
- `category_id`: FK blog_categories restrict-on-delete
- `user_id`: nullable FK users null-on-delete
- `post_status`: `draft|published|scheduled`, default `draft`
- `scheduled_at`, `published_at`: nullable timestamps
- server-derived AI metadata: boolean/provider/generated_at/scores/json
- timestamps + soft deletes
- indexes `(post_status, published_at, id)`, `(category_id, post_status, published_at)`, `(post_status, scheduled_at)`, `(deleted_at, created_at)`

### post_ai_generations

- `id`: bigint PK
- `uuid`: UUID unique
- topic/angle/key_trend/provider/model/image_mode
- status/stage_message/progress/iteration
- result JSON + safe error message
- started_at/finished_at/created_by
- timestamps
- indexes `(created_by, status, created_at)`, `(status, created_at)`

Slug and UUID uniqueness are database constraints. Category visibility and post publication are enforced in queries and state handlers. Creator deletion nulls attribution; category hard deletion is restricted while posts reference it.

## 5. API contracts

### Public

- `GET /api/public/blog-categories` → `BlogCategoryCollectionData`; active categories only; capped pagination.
- `GET /api/public/blog-categories/{uuid}` → `BlogCategoryDetailData`; active category or 404.
- `GET /api/public/posts` → `PostCollectionData`; publicly visible posts only; category/search/date/sort allowlists.
- `GET /api/public/posts/{slug}` → `PostDetailData`; full content and category; 404 when not public.
- `GET /api/public/blog-categories/{uuid}/posts` → `PostCollectionData`; active category + public posts.

### Authenticated admin

- `GET|POST /api/blog-categories`, `GET|PUT|PATCH|DELETE /api/blog-categories/{uuid}`, restore and bulk routes.
- `GET|POST /api/posts`, `GET|PUT|PATCH|DELETE /api/posts/{uuid}`, restore and bulk routes.
- Every route: `auth:sanctum`, `account.active`, canonical singular permission middleware.
- Mutations return typed Data; validation errors 422; unauthorized 401/403.

### AI

- `POST /api/posts/ai/topics` → ten topic ideas grounded in Tavily discovery plus Firecrawl full-page enrichment from the last 30 days.
- `POST /api/posts/ai/generate` → 202 generation record from either a selected idea (`topic`, `angle`, `key_trend`) or a freehand `topic`.
- `GET /api/posts/ai/generations/{uuid}` → owner-scoped status/result.
- `CREATE_POST` permission + named per-user throttles.

### Exports

- Existing CSV/XLSX category/post exports may remain if they share the list filter and permission checks.
- PDF is not advertised until views exist.

## 6. Proposed folder structure

The final trees are the existing module roots reduced to the declared modes:

- `src/Modules/Blog/{Models,Data,Http,Actions,Queries,Support,Routes,Tests,ARCHITECTURE.md}`
- `src/Modules/Post/{Domain,Application,Infrastructure,Http,Routes,Providers,Tests,ARCHITECTURE.md}`
- `database/factories/{BlogCategoryFactory,PostFactory,PostAiGenerationFactory}.php`
- `database/seeders/BlogCategorySeeder.php`
- Post migrations under `src/Modules/Post/Infrastructure/Persistence/Migrations/`
- Blog migration under `database/migrations/`

## 7. Testing strategy

- Blog feature tests: public list/show, admin CRUD, 401/403/422, uniqueness, soft-delete visibility, seeder idempotency, cache invalidation, export authorization.
- Post feature tests: public feed/detail/category filter, admin CRUD, publication invariants, scheduled command, 401/403/422, managed cover safety, AI lifecycle/ownership/throttle/failure.
- Post unit tests: pure quality evaluator and at least one DB-free handler with mocked ports.
- Architecture tests: declared modes, layer purity, no orphan/pass-through code.
- No arbitrary coverage target; behavior and invariants are the gate.

## 8. Security and compliance

- Public routes are explicitly read-only and throttled.
- Admin/AI routes require authentication, active account, and fine-grained permission middleware before validation.
- UUID route constraints; numeric IDs never cross HTTP.
- Managed cover keys only; arbitrary client paths cannot be persisted or deleted.
- AI output is untrusted: strict HTML allowlist sanitization, safe URL protocols, no script/style/event attributes, human review before publication.
- Prompts forbid fabricated first-hand experience, citations, and statistics.
- Provider/model IDs are configuration-pinned; timeouts, circuit breaker, per-user limits, and safe error categories apply.
- No secrets, prompts, image bytes, or provider error bodies are logged.

## 9. Risks and open decisions

- **Risk:** existing untracked implementation is broad and partially stale → **Mitigation:** preserve working persistence/AI ideas, remove out-of-scope surfaces, prove each contract with tests.
- **Risk:** no AI credentials are configured → **Mitigation:** feature fails explicitly; manual CRUD remains fully operational; no live paid calls in implementation.
- **Risk:** category mutation can stale post caches → **Mitigation:** one shared cache-version invalidation seam bumps both feeds.
- **Risk:** scheduler absent → **Mitigation:** register `posts:publish-scheduled` every minute with overlap/server guards; public query also includes due scheduled posts.
- **Pending decision:** none. User confirmed backend-only and SUPER_ADMIN-only defaults.

## 10. Traceability

| Requirement | Covered by                                     |
| ----------- | ---------------------------------------------- |
| FR-1, FR-2  | Sections 3–5, admin API + tests                |
| FR-3, FR-4  | Sections 4–5, public queries + tests           |
| FR-5        | Section 4, canonical seeder                    |
| FR-6        | Sections 3, 5, 8, AI gateway + lifecycle tests |
| FR-7        | Section 5, Scramble regeneration               |
| FR-8        | Section 8, audit allowlists + safe logging     |
| US-1…US-4   | Sections 3–8                                   |
