# SocialMedia — ARCHITECTURE.md (PROGRESSIVE)

mode: PROGRESSIVE

## Why PROGRESSIVE (3 of 4 triggers met)

- [ ] ≥3 models with business rules — one persistence model (`social_media_contents`); ideas are still a future aggregate.
- [x] Invariants — the lifecycle (`generating → ready|needs_review → published`), future-only scheduling, human confirmation before publishing, and AI-output review cannot be violated by transport input.
- [x] Tests substitute persistence/external services — the quality loop has DB-free tests with mocked generator/evaluator/renderer/audit ports; AI, storage and speech are external boundaries.
- [ ] Extraction roadmap — no microservice extraction is planned.

## Boundaries and public contracts

- Public REST: `GET /api/social-media/public`, `GET /api/social-media/public/{uuid}` — published packages only, shaped by `SocialMediaContentPublicReadModel`.
- Authenticated REST: list/show plus the AI wizard under `/api/social-media/*` (Sanctum).
- Staff Inertia: `/social-media` list/create/edit plus update/publish/delete/restore/bulk actions. The idea bank is persisted in `social_media_ideas` and supports manual CRUD plus AI suggestions saved with source `ai`; content itself is still AI-born from a selected idea (there is no manual content `store`). The editor edits master copy, per-platform copy, and can regenerate one platform image from its stored concept.
- Staff exports: `POST /social-media/exports/pdf` queues a private R2 PDF; `GET /social-media/exports/{uuid}` returns a 15-minute signed URL. CSV/XLSX remain streamed synchronously from `/social-media/export`. `social-media:prune-exports` removes expired rows and objects daily.
- Permissions: `*_SOCIAL_MEDIA` capabilities from `Shared\Domain\Enums\Permission`; `PUBLISH_SOCIAL_MEDIA` is deliberately separate from `UPDATE_SOCIAL_MEDIA`. Fresh installs grant the set to `SUPER_ADMIN`; existing installs grant through AccessControl.
- Response shapes: Spatie Data for the public feed and the admin list/detail/generation payloads; the edit screen receives `SocialMediaContentData`, never a raw model.
- AI gateway: every call goes through `Shared\Infrastructure\AI\AIClientInterface` / `PromptCachingAIClient`; the renderer uses `SpeechSynthesizerPort` (ElevenLabs adapter) and `StoragePort` (R2 adapter).

## Invariants

1. Domain imports no framework, ORM, HTTP, Infrastructure, or Application. Ports live in `Application/Ports`; the repository contract speaks `SocialMediaContentRecord`, not Eloquent.
2. Application handlers take ports, never construct adapters, and never call external services inside a database transaction.
3. Http validates transport input, invokes one handler/query, and maps the response.
4. `published` is reachable only through `PublishSocialMediaContentHandler` (manual, with `confirm`) or the scheduled due-publisher. `UPDATE_SOCIAL_MEDIA` may edit an already-published package's copy/platforms but may never transition a package into or out of `published`.
5. Only `status = published` rows appear on the public feed; unpublished and suspended rows are indistinguishable from missing ones (404).
6. Generated artwork is rendered once, after the quality loop, on the winning draft.
7. AI output is never auto-published; a human reviews `ready`/`needs_review` before publishing.
8. Voiceover is best-effort: a missing ElevenLabs credential or invalid voice id yields no audio, never a failed generation.
9. Every state transition is recorded in the `social_media` activity log with an explicit field allowlist.
10. A generation job is unique per content UUID, does not overlap itself, and exits immediately when the row is no longer `generating`.
11. Ideas are owner-scoped: update/delete require the caller's `created_by` to match, not merely a known UUID.

## This is an OCP bet — name it and date it

- Bet made on: 2026-11-30
- Review due: 2027-05-30
- What would prove over-engineering: no DB-free consumer of the AI/repository ports and no lifecycle invariants remaining after two quarters.

## Accepted debt and limitations

- Published packages can have their copy/platform copy edited while staying live; transitions into or out of `published` still use the dedicated publish/suspend actions.
- Cover artwork is generated with the package and is not regenerated in place; per-platform graphics can be regenerated from the editor. Replacing the cover requires regenerating the package from its idea.
- The staff card list uses `Modules/SocialMedia/hooks/useSocialMediaList` rather than `useCrudTable` because the server filter DTO reads top-level `search`/`status`/`date_from`/`date_to` instead of `filter[...]`. The controller still preserves unrelated query params, pushes history and builds exports from the applied state.
- Export files live privately on R2 for 7 days; `social-media:prune-exports` removes expired rows and objects daily.
- AI model ids are configuration-driven per provider; set `AI_EVALUATOR_PROVIDER` to a different provider from the writer for a genuinely independent judge.
- `ELEVENLABS_VOICE_ID` must be the dashboard voice id, not the display name.
- Per-platform editing covers text/hashtags/threads and one-image regeneration; image concepts themselves are not edited in place.

## Tests holding the layers up

- `Tests/Unit/ContentQualityEvaluatorTest.php` — pure threshold logic.
- `Tests/Unit/PastWinnersRetrieverTest.php` — owner-scoped retrieval.
- `Tests/Unit/SharedAiHelpersTest.php` — provider failover, reranker, model config.
- `Tests/Feature/SocialMediaContentManagementTest.php` — 403, CRUD, restore/bulk, filters, publish confirmation, per-platform copy preservation.
- `Tests/Feature/SocialMediaIdeaTest.php` — manual idea CRUD, AI persistence, owner scoping, 401/403/422.
- `Tests/Feature/SocialMediaExportTest.php` — queued PDF ownership, 401/403, job storage and completion, expired-file pruning.
- `Tests/Feature/SocialMediaPlatformImageTest.php` — platform image regeneration, copy preservation, 403/422.
- `Tests/Feature/SocialMediaAiAssistTest.php` / `SocialMediaAiAssistApiTest.php` — wizard endpoints, permission gates, job dispatch.
- `Tests/Feature/SocialMediaQualityLoopCostTest.php` — render-once economics.
- `Tests/Feature/SocialMediaImageModeTest.php` — image-mode contract and palette prompts.
- `Tests/Feature/PublicSocialMediaApiTest.php` — public visibility and diagnostic non-leakage.
- `Tests/Feature/PublishScheduledSocialMediaContentCommandTest.php` / `PublishDueSocialMediaContentEndpointTest.php` — due-only publication.
- `tests/Architecture/ModuleComplexityTest.php` and `DesignSmellsTest.php` — mode, boundaries, orphan and pass-through checks.
