# Post — module guide

> Staff-managed blog posts, public landing-page feeds, scheduled publishing and
> optional AI-assisted drafting. The module includes a session-based Inertia
> admin studio for manual authoring, preview and lifecycle management.

**Status:** production backend and staff admin UI complete, including the AI studio.
**Last verified:** 2026-11-30 · `doctor`, PHPStan, Pint, dependency audits,
frontend checks, Pest, the production build and Scramble generation pass.

## 1. What this module owns

| Capability            | Implementation                                                 |
| --------------------- | -------------------------------------------------------------- |
| Post CRUD             | Authenticated REST API under `/api/posts` and Inertia `/posts` |
| Publication lifecycle | `draft`, `scheduled`, `published`                              |
| Scheduled publishing  | `posts:publish-scheduled`, every minute                        |
| Public blog feed      | Published and due-scheduled posts in active categories         |
| Public article detail | Full post by slug, without staff-only metadata                 |
| Category relationship | `posts.category_id` → `blog_categories.id`                     |
| Topic research        | Tavily discovery + Firecrawl full-page enrichment              |
| AI drafting           | Queued write/review loop with an independent evaluator         |
| Staff AI studio       | Provider choice, topic ideas, cover modes, review and apply    |
| Cover generation      | Optional GPT Image render, validated and re-encoded to WebP    |
| Audit                 | Safe, explicit activity-log fields; no prompts or image bytes  |

The bounded-context rules and layer dependencies are documented in
[`ARCHITECTURE.md`](ARCHITECTURE.md).

## 2. HTTP surface

### Public, no authentication

All public routes are throttled with `landing-public`.

| Method | Path                                       | Purpose                              |
| ------ | ------------------------------------------ | ------------------------------------ |
| `GET`  | `/api/public/posts`                        | Paginated public feed                |
| `GET`  | `/api/public/posts/{slug}`                 | One public article with full content |
| `GET`  | `/api/public/blog-categories/{uuid}/posts` | Public posts for one active category |

Public list parameters:

- `search` - title or excerpt, max 255 characters. PostgreSQL uses full-text lexeme search; SQLite uses LIKE.
- `category_uuid` — optional category filter.
- `sort` — `latest`, `oldest` or `title`.
- `page` - defaults to 1, capped at 10,000.
- `per_page` - defaults to 15, capped at 100.

The list omits full article content. Detail includes it. Numeric IDs, author PII,
AI diagnostics and draft/scheduled-future posts never cross the public boundary.

### Authenticated REST administration

All routes require `auth:sanctum`, `account.active` and the listed permission.
Fresh installations grant these capabilities only to `SUPER_ADMIN`.

| Method        | Path                        | Permission          |
| ------------- | --------------------------- | ------------------- |
| `GET`         | `/api/posts`                | `VIEW_ANY_POST`     |
| `GET`         | `/api/posts/{uuid}`         | `VIEW_POST`         |
| `POST`        | `/api/posts`                | `CREATE_POST`       |
| `PUT`/`PATCH` | `/api/posts/{uuid}`         | `UPDATE_POST`       |
| `DELETE`      | `/api/posts/{uuid}`         | `DELETE_POST`       |
| `POST`        | `/api/posts/{uuid}/restore` | `RESTORE_POST`      |
| `POST`        | `/api/posts/bulk-delete`    | `BULK_DELETE_POST`  |
| `POST`        | `/api/posts/bulk-restore`   | `BULK_RESTORE_POST` |

Create/update accepts:

```json
{
  "title": "How to document water damage correctly",
  "content": "<p>Article body</p>",
  "excerpt": "Optional summary",
  "meta_title": "Optional SEO title",
  "meta_description": "Optional SEO description",
  "meta_keywords": "water, mitigation, documentation",
  "category_uuid": "category-uuid",
  "status": "draft",
  "scheduled_at": null,
  "generation_uuid": null
}
```

`content` is sanitized through a strict HTML allowlist. `category_uuid` must
reference an active, non-deleted category. Slugs are generated on the server.

A cover can be uploaded as multipart `cover_image`. AI-generated cover paths are
accepted only when they belong to a completed generation owned by the current
user. Arbitrary storage keys are rejected.

### Staff Inertia administration

The web adapter uses Fortify sessions, `verified`, `account.active` and the same
singular Post permissions. It reuses the REST module's handlers, FormRequests,
Spatie DTOs and sanitizer.

| Method | Path                    | Purpose                                          |
| ------ | ----------------------- | ------------------------------------------------ |
| GET    | `/posts`                | Filtered server-first list                       |
| GET    | `/posts/create`         | Rich-text authoring form                         |
| POST   | `/posts`                | Create and redirect to an authorized destination |
| GET    | `/posts/{uuid}`         | Read-only article preview                        |
| GET    | `/posts/{uuid}/edit`    | Edit form                                        |
| PUT    | `/posts/{uuid}`         | Update and redirect to an authorized destination |
| DELETE | `/posts/{uuid}`         | Soft delete                                      |
| PATCH  | `/posts/{uuid}/restore` | Restore                                          |
| POST   | `/posts/bulk-delete`    | Bulk soft delete                                 |
| POST   | `/posts/bulk-restore`   | Bulk restore                                     |

The list accepts the shared web-table URL shape (`filter[...]`, `sort=-field`,
`page`, `per_page`) and normalizes it through `PostFilterData::forTableQuery()`.
Active category options are read through `PostRepositoryPort::activeCategories()`;
Post HTTP never imports Blog internals.

### Staff AI studio

`/posts/create` and `/posts/{uuid}/edit` render the AI studio above the article
form. It offers:

- a provider select whose options come from `config('ai.post.text_models')`
  (`Default` is the configured writer; the evaluator provider and any provider
  without an API key are disabled);
- research-backed topic ideas for the selected category;
- angle/key-trend inputs and a cover mode (`full`, `base`, `none`);
- live progress while the queued generation runs;
- a review card with the generated text, cover, scores and warnings.

Applying a draft fills the form and sends `generation_uuid` on save, so the
server attaches the AI metadata and the managed cover. Nothing publishes
automatically, and removing the cover before saving wins over the generated
cover.

### AI assistance

The same JSON controller is mounted twice: `/api/posts/ai/*` for token clients
and `/posts/ai/*` for the staff session. Both carry `CREATE_POST` plus the same
per-user throttles.

| Method | Path                               | Permission    | Purpose                                |
| ------ | ---------------------------------- | ------------- | -------------------------------------- |
| `POST` | `/api/posts/ai/topics`             | `CREATE_POST` | Return ten research-backed topic ideas |
| `POST` | `/api/posts/ai/generate`           | `CREATE_POST` | Queue a post draft, return `202`       |
| `GET`  | `/api/posts/ai/generations/{uuid}` | `CREATE_POST` | Owner-scoped status and result         |

Replace the `/api` prefix with `/posts` for the session surface.

AI routes have separate per-user rate limits: topic/single assists 10/min,
generation 5/min and polling 30/min. Daily cost guards are 40 topic requests
and 20 generations per user (`POST_AI_DAILY_TOPICS` / `POST_AI_DAILY_GENERATIONS`).

## 3. Topic-to-post workflow

### Step 1 — choose a category and generate ideas

```http
POST /api/posts/ai/topics
Content-Type: application/json

{
  "category_uuid": "category-uuid",
  "topic": "optional narrower angle",
  "provider": "optional writer provider"
}
```

`provider` is optional everywhere; omitting it uses `POST_AI_TEXT_PROVIDER`.
It must be one of `ai.post.text_models` and have an API key. Topic ideation
accepts the evaluator provider too, but generation does not.

The research pipeline:

1. Tavily runs up to four discovery queries with `time_range=month`.
2. Queries target the latest 30 days: trends, viral topics, audience pain points
   and authoritative guidance.
3. Results are deduplicated by URL and sorted by relevance.
4. Firecrawl reads the two strongest HTTPS pages in full.
5. Each page is bounded to 4,000 characters before entering the model prompt.
6. The writer returns ten ideas with title, angle, hook, estimated virality/ROI,
   E-E-A-T potential and key trend.

If Firecrawl is unavailable, Tavily snippets remain usable. If fresh research is
unavailable, the prompt explicitly forbids invented trends, citations and
statistics.

### Step 2 — select an idea or enter a freehand topic

Selected idea:

```http
POST /api/posts/ai/generate
Content-Type: application/json

{
  "topic": "Roofing failure patterns",
  "angle": "Prevention",
  "key_trend": "Predictive inspections",
  "image_mode": "full",
  "provider": "anthropic"
}
```

Freehand topic:

```http
POST /api/posts/ai/generate
Content-Type: application/json

{
  "topic": "How to document water damage correctly",
  "image_mode": "none"
}
```

`provider` is the preferred writer. Its model id is resolved from
`ai.post.text_models` (never from the request), and the evaluator provider cannot
be selected: the independent quality review must run on a different provider.
The cover provider/model remain configuration-owned (`POST_AI_IMAGE_PROVIDER` /
`POST_AI_IMAGE_MODEL`).

`image_mode` values:

- `full` — generate the complete branded cover.
- `base` — generate only the branded background plate.
- `none` — no image-provider call; image prompts are still returned.

### Step 3 — poll the generation

```http
GET /api/posts/ai/generations/{generation-uuid}
```

Lifecycle:

```text
draft → queued → researching → writing → judging → generating_image → completed
                                                              ↘ failed
```

The quality loop may run up to five write/review iterations. The evaluator uses a
different configured provider from the writer. The cover is rendered once, only
for the winning draft.

### Step 4 — review and save

AI output never publishes automatically. Copy or adapt the generated fields into
`POST /api/posts` or `PUT /api/posts/{uuid}`. Include `generation_uuid` when the
post should inherit the generation's AI metadata and managed cover reference.

### Step 5 — schedule or publish

- `draft` — staff-only.
- `scheduled` — requires a future `scheduled_at`.
- `published` — immediately visible publicly.

Due scheduled posts are publicly visible even before the scheduler transitions
them. The scheduled command then canonicalizes them as `published`.

## 4. Configuration

### Required for research and generation

```dotenv
TAVILY_API_KEY=
TAVILY_SEARCH_URL=https://api.tavily.com/search
TAVILY_SEARCH_DEPTH=advanced
TAVILY_MAX_RESULTS=5
TAVILY_TIMEOUT=15

FIRECRAWL_API_KEY=
FIRECRAWL_BASE_URL=https://api.firecrawl.dev/v1
FIRECRAWL_TIMEOUT=30
FIRECRAWL_MAX_AGE=172800000

OPENAI_API_KEY=
ANTHROPIC_API_KEY=
GEMINI_API_KEY=
```

`config/services.php` maps both research keys. After changing environment values,
clear cached configuration:

```bash
php artisan config:clear
```

### AI models

```dotenv
POST_AI_TEXT_PROVIDER=anthropic
POST_AI_TEXT_MODEL=claude-sonnet-5-5
POST_AI_ANTHROPIC_MODEL=claude-sonnet-5-5
POST_AI_OPENAI_MODEL=gpt-4o
POST_AI_GEMINI_MODEL=gemini-2.5-pro
POST_AI_EVALUATOR_PROVIDER=openai
POST_AI_EVALUATOR_MODEL=gpt-4o
POST_AI_IMAGE_PROVIDER=openai
POST_AI_IMAGE_MODEL=gpt-image-2.6-sunburst
POST_AI_IMAGE_SIZE=3:2
POST_AI_TIMEOUT=120

AI_PROMPT_CACHE_ENABLED=true
AI_PROMPT_CACHE_LOG_USAGE=true
```

`ai.post.text_models` is the provider allowlist the studio offers. Every entry
pins the model id for that provider, so a provider switch never sends a model
name to the wrong API. A provider without an API key is shown as unavailable and
rejected by request validation; `POST_AI_TEXT_MODEL` remains the fallback for
the default provider.

The evaluator provider must differ from the writer provider. The studio disables
the evaluator provider and the generation request rejects it, so the independent
quality review cannot be collapsed into the writing call. Model identifiers are
configuration-pinned; do not place credentials in source code or client-side
environment variables.

## 5. Setup and operations

### Initial setup

```bash
php artisan migrate
php artisan db:seed --class=Database\\Seeders\\BlogCategorySeeder
```

`BlogCategorySeeder` creates or updates Roofing and Water Mitigation. It requires
an existing `SUPER_ADMIN`; `DatabaseSeeder` invokes it only when that owner exists.

### Queue worker

Generation runs on the dedicated `ai` queue with one attempt, a 2,100-second
timeout and a unique/overlap lock per generation and per user. The queue
`retry_after` must stay above the timeout (2,220 seconds in `config/queue.php`).

Local Windows/Herd:

```bash
php artisan queue:work --queue=default,emails,heavy,ai --tries=1 --timeout=0
```

Or use the repository's combined development command:

```bash
composer dev
```

### Scheduler

Run one of these, not both:

```bash
php artisan schedule:work
```

or a system cron every minute:

```bash
php artisan schedule:run
```

The module registers `posts:publish-scheduled` every minute with overlap and
single-server guards.

### Cache and storage

- Public post cache TTL: five minutes.
- Terminal AI generations are pruned monthly after 30 days
  (`posts:prune-ai-generations`); queued/running rows are never deleted.
- Category and post mutations invalidate both public feed versions.
- Covers are stored through `StoragePort` on the configured R2 disk.
- Generated/uploaded covers are decoded, cropped to 1600×900, stripped and
  re-encoded as WebP before storage.
- Replaced cover objects are retained; automatic cleanup is deliberate future
  work, not an implicit destructive action.

## 6. Security notes

- Public endpoints are read-only and explicitly anonymous.
- Admin and AI endpoints require an active account and fine-grained permission
  middleware before validation.
- UUIDs are the only public identifiers.
- Responses are allowlisted Spatie Data contracts.
- Manual and generated HTML is sanitized.
- AI prompts prohibit fabricated first-hand experience, citations and statistics.
- Provider failures are logged by exception class; prompts, secrets, raw provider
  bodies and image bytes are not logged.
- AI generation is rate-limited and isolated from manual publishing.
- Generated content remains staff review input; no E-E-A-T or ranking guarantee
  is made.

## 7. Failure behavior

- **Tavily unavailable:** generation continues only with explicit no-research
  instructions; no trends are invented.
- **Firecrawl unavailable:** Tavily snippets are used.
- **Writer/evaluator unavailable:** the generation row becomes `failed` with a
  safe message.
- **Image generation unavailable:** the text draft remains available and the
  result includes an image error.
- **Invalid category or cover reference:** `422`.
- **Another user's generation:** `404`.
- **Inactive account or missing permission:** request is rejected before
  validation.

## 8. Verification

```bash
php artisan route:list --path=api/public/posts
php artisan route:list --path=api/posts
php artisan schedule:list
php artisan migrate:status --pending
php artisan test src/Modules/Post/Tests
php artisan scramble:export
npm run module:codegen
```

Scramble documents the real request and response contracts in `api.json`.
Regenerate it after controller or DTO changes; never hand-edit the specification.
