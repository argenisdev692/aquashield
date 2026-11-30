# Post — ARCHITECTURE.md (PROGRESSIVE)

mode: PROGRESSIVE

## Why PROGRESSIVE (3 of 4 triggers met)

- [ ] ≥3 models with business rules — Post owns two persistence models (`posts`, `post_ai_generations`); Blog owns the category aggregate.
- [x] Invariants — publication state, future-only scheduling, due publication, public visibility, owner-scoped AI generation, and managed cover references cannot be violated by transport input.
- [x] Tests substitute persistence/external services — the quality loop has DB-free tests with mocked generator/evaluator/renderer/audit ports; AI and storage are external boundaries.
- [ ] Extraction roadmap — no microservice extraction is planned.

## Boundaries and public contracts

- Public REST: `GET /api/public/posts`, `GET /api/public/posts/{slug}`, `GET /api/public/blog-categories/{uuid}/posts`.
- Authenticated REST: full post CRUD, restore, bulk delete/restore under `/api/posts`.
- Staff Inertia: `/posts` list/create/edit/preview plus store/update/delete/restore/bulk actions. The web adapter reuses the same application handlers, FormRequests and DTOs; it does not duplicate business rules.
- AI surface: topic ideas, queued content generation, and owner-scoped generation polling under `/api/posts/ai/*` (token API) and `/posts/ai/*` (staff session). Both surfaces share `PostAiController`, the same FormRequests and the same throttles. Topic research uses Tavily for discovery and Firecrawl for full-page enrichment over a rolling 30-day window.
- Permissions: singular `*_POST` capabilities from `Shared\Domain\Enums\Permission`; fresh installs grant them only to `SUPER_ADMIN`.
- Response shapes: Spatie Data in `Application/DTOs`; numeric IDs, raw models, AI prompts, and staff-only diagnostics never cross the public boundary.
- Domain ports contain pure contracts; Application ports contain DTO-based persistence/AI contracts. Infrastructure is the only layer that names Eloquent, queues, AI SDKs, cache facades, and storage.

## Cross-module persistence exception

`posts.category_id` references `blog_categories.id`. The Blog and Post Infrastructure model layers import each other solely for the bidirectional Eloquent FK relationship and category resolution. Domain, Application, and Http in both modules never import the other module's internals. This narrow exception avoids a second category model. Review due **2027-05-28**; extract a public category read port only if a third consumer appears.

## Applicable invariants

1. Domain imports no framework, ORM, HTTP, Infrastructure, or Application.
2. Application imports Domain, its own ports/DTOs, `Illuminate\Contracts\Auth\Authenticatable`, and Shared ports/DTOs only.
3. Http validates transport input, invokes one handler/query, and maps typed responses.
4. Eloquent lives only in Infrastructure and implements Application ports with DTO contracts.
5. Public queries expose only published posts and due scheduled posts in active categories.
6. Scheduled posts require a future timestamp; the scheduler and public query both enforce due publication.
7. Generated and manual HTML passes through a strict allowlist sanitizer.
8. AI output never auto-publishes and never fabricates first-hand experience or citations by prompt instruction.
9. Cover references must be managed `posts/...` assets owned by the current generation; arbitrary keys cannot be persisted or deleted.
10. Every mutation flushes the shared public-content cache version.
11. The writing provider is chosen from the configured `ai.post.text_models` allowlist, its model id is pinned per provider, and the evaluator provider cannot also be the writer.

## This is an OCP bet — name it and date it

- Bet made on: 2026-11-28
- Review due: 2027-05-28
- What would prove over-engineering: no DB-free consumer of the AI/repository ports and no publication/AI invariants remaining after two quarters.

## Accepted debt and limitations

- The Inertia UI covers manual authoring, lifecycle management and the AI studio (topics, provider choice, queued generation, cover review). The studio applies a reviewed draft to the form; it never publishes.
- No social/reel/voiceover or PDF export surface; these were stale speculative branches and are excluded.
- Replaced cover objects are not deleted automatically; a retention cleanup job requires a demonstrated storage-growth need.
- AI generation remains disabled in practice until provider credentials are configured; failures are explicit and manual authoring is unaffected.
- Tavily research is optional; without a key the prompt forbids current statistics/citations rather than inventing them.

## Tests holding the layers up

- `Tests/Unit/PostPublicationRulesTest.php` — pure scheduling invariant.
- `Tests/Unit/GeneratePostContentHandlerTest.php` — DB-free quality loop with mocked ports.
- `Tests/Unit/DomPostContentSanitizerTest.php` — untrusted HTML allowlist, unsafe URLs and raw-text container bypasses.
- `Tests/Feature/PostManagementTest.php` — 401/403/422, CRUD, restore/bulk, publication, managed cover safety.
- `Tests/Feature/PostWebTest.php` — session redirects, permissions, Inertia props, table-filter normalization, redirects/flash and web lifecycle actions.
- `Tests/Feature/PublicPostFeedTest.php` — public visibility, category relation, pagination, no internal IDs.
- `Tests/Feature/PostGenerationLifecycleTest.php` — queued lifecycle, ownership, failure, completion.
- `Tests/Feature/PostAiWebTest.php` — web AI surface, provider allowlist, evaluator separation, safe option props.
- `Tests/Feature/PublishScheduledPostsCommandTest.php` — due-only publication.
- `tests/Architecture/ModuleComplexityTest.php` and `DesignSmellsTest.php` — mode, boundaries, orphan and pass-through checks.
