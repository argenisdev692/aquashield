# Tasks: Blog Publishing

> Phase 4 · BREAK DOWN TASKS — Each task leaves the system testable.

**Feature ID:** 003-blog-publishing
**Based on:** plan.md

## Phase A — Foundations

- [x] T001 Declare Blog FLAT and Post PROGRESSIVE architecture records and remove undeclared/stale layer structure.
- [x] T002 Register both providers; wire API-only routes, active-account middleware, rate limiters, and scheduled publishing.
- [x] T003 Add canonical singular Blog/Post permission enum cases; keep fresh-install grants SUPER_ADMIN-only.
- [x] T004 Add version-pinned AI/Tavily/prompt-cache configuration and environment examples without secrets.

## Phase B — Data model

- [x] T005 Create canonical `blog_categories` migration with UUID/slug/status/creator/index constraints.
- [x] T006 Create `posts` migration with publication, category/author FK, AI metadata, and feed indexes.
- [x] T007 Create `post_ai_generations` migration with lifecycle/result/owner indexes.
- [x] T008 Add BlogCategory, Post, and PostAiGeneration factories.
- [x] T009 Add idempotent `BlogCategorySeeder` using the real model and SUPER_ADMIN owner; call it from `DatabaseSeeder`.
- [x] T010 Convert models to HasUuids/UUIDv7 and explicit audit/fillable/cast contracts.

## Phase C — Blog backend (FLAT)

- [x] T011 Flatten Blog into Models/Data/Http/Actions/Queries/Support/Routes without Domain/Application/Infrastructure.
- [x] T012 Implement validated admin CRUD, restore, and bulk delete/restore API.
- [x] T013 Implement active-only public category list/detail with typed paginated envelopes.
- [x] T014 Implement managed category image upload/replacement and safe deletion.
- [x] T015 Preserve authorized CSV/XLSX export only; remove PDF advertising and Inertia/Vue page surfaces.
- [x] T016 Add Blog feature tests for happy path, 401/403/422, uniqueness, visibility, seeder, cache, and export authorization.

## Phase D — Post backend (PROGRESSIVE)

- [x] T017 Repair Domain/Application/Infrastructure/Http boundaries; remove pass-through handlers and concrete framework dependencies from Application.
- [x] T018 Implement validated admin CRUD, restore, bulk operations, publication/scheduling invariants, and managed cover references.
- [x] T019 Implement public list/detail/category-posts queries with typed envelopes, selective eager loading, and cache invalidation.
- [x] T020 Add strict AI HTML sanitization and apply it to generated and manually saved content.
- [x] T021 Repair shared prompt cache trait and AI image model pinning; remove social/reel/voiceover scope.
- [x] T022 Repair queued AI topic/content generation with Tavily discovery, Firecrawl enrichment, rolling 30-day trends, selected/freehand topics, independent evaluator configuration, owner-scoped polling, and explicit failure states.
- [x] T023 Schedule due publishing and make due scheduled posts publicly visible even before the command runs.
- [x] T024 Add Post feature tests and DB-free unit tests for invariants, public visibility, auth, cover safety, and AI lifecycle.

## Phase E — Cross-cutting

- [x] T025 Use one cache-version invalidation seam for category and post mutations.
- [x] T026 Ensure all admin/AI routes check permission before validation and reject inactive accounts.
- [x] T027 Audit only safe fields; never log prompts, provider error bodies, image bytes, or secrets.
- [x] T028 Regenerate TypeScript types and Scramble OpenAPI after DTO/controller changes.

## Phase F — Closeout

- [x] T029 Run targeted Blog/Post tests and architecture tests; fix attributable failures.
- [x] T030 Run PHPStan, Pint, codegen, and `npm run module:codegen`.
- [x] T031 Re-index the graph and verify changed-path coverage.
- [x] T032 Inspect final diff/status for unrelated changes, stale speculative files, secrets, and generated artifacts.
- [x] T033 Verify every FR/user story maps to code + tests and record the actual gate result.

## Gate result

- `composer codegen`: passed on the final tree (IDE helpers, Pint, TypeScript transform, Scramble export/cache).
- `npm run module:done`: passed on the final tree (1080 Pest tests, 5099 assertions; 300 Vitest tests).
- Strict Scramble export for the new Blog/Post routes with `--fail-on-unknown`: passed.
