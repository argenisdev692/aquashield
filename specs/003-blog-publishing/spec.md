# Specification: Blog Publishing

> Phase 1 · SPECIFY — Defines WHAT is built and WHY. No technical stack here.

**Feature ID:** 003-blog-publishing
**Date:** 2026-11-28
**Status:** Approved

## 1. Summary

Provide a staff-managed blog taxonomy and post publishing module, plus public read-only REST endpoints for the landing page and blog. Posts support manual authoring, scheduled publication, optional AI-assisted drafts, and optional AI-generated cover images that always require human review before publication.

## 2. Motivation / Business context

AquaShield needs a maintainable source of restoration-related articles that can be consumed by its landing page without exposing the admin application. The existing `screenshots/` fixtures define `blog_categories`, `posts`, and a category seeder, but the feature is not wired into the running application.

## 3. Actors

- **Public visitor**: reads published posts and active blog categories through unauthenticated REST endpoints.
- **Staff content manager**: creates and updates categories and posts manually through permission-protected routes.
- **AI assistant provider**: optionally produces a draft or cover image; it never publishes content and never receives secrets.

## 4. User stories

### US-1: Manage blog categories manually (Priority: High)

**As a** staff content manager, **I want** to create, edit, list, restore, and remove blog categories, **so that** posts have a consistent taxonomy.

**Acceptance criteria:**

- [x] Given valid category data, when an authorized manager submits it, then the category is persisted with a UUIDv7 public identifier.
- [x] Given a duplicate normalized category name or slug, when submitted, then the API returns 422 without creating a duplicate.
- [x] Given an unauthenticated or unauthorized request, when an admin route is called, then the API returns 401 or 403.
- [x] Given invalid input, when submitted, then the API returns 422 with field errors.
- [x] Given a fresh database, when seeders run, then the supplied Roofing and Water Mitigation categories exist idempotently.

### US-2: Manage posts manually (Priority: High)

**As a** staff content manager, **I want** to create, edit, schedule, publish, restore, and remove posts, **so that** the public blog changes only through deliberate staff action.

**Acceptance criteria:**

- [x] Given valid post data and an active category, when an authorized manager creates it, then the post is persisted and attributed to the authenticated user.
- [x] Given a draft or future-scheduled post, when the public feed is requested, then it is not exposed.
- [x] Given a published post whose schedule is due, when the public feed is requested, then it is visible.
- [x] Given a duplicate normalized slug, when submitted, then the API returns 422.
- [x] Given a soft-deleted category, when a post is assigned to it, then the API returns 422.
- [x] Given unauthenticated, unauthorized, or invalid requests, when admin routes are called, then the API returns 401, 403, or 422 as appropriate.

### US-3: Consume the public blog API (Priority: High)

**As a** landing-page consumer, **I want** documented REST endpoints for categories and posts, **so that** the public site can load blog data without staff credentials.

**Acceptance criteria:**

- [x] `GET /api/public/blog-categories` returns only active categories with capped pagination.
- [x] `GET /api/public/posts` returns only currently published posts, with category relationship data and capped pagination.
- [x] `GET /api/public/posts/{uuid}` returns one currently published post or 404.
- [x] `GET /api/public/blog-categories/{uuid}/posts` returns only currently published posts in that active category.
- [x] Responses use explicit allowlisted DTOs and never expose internal numeric IDs, drafts, AI prompts, or staff-only fields.
- [x] Scramble exports the real request and response contracts.

### US-4: Generate optional AI content and covers (Priority: Medium)

**As a** staff content manager, **I want** optional AI draft and cover generation, **so that** I can start from a proposal and edit it manually.

**Acceptance criteria:**

- [x] Given an authorized manager and valid brief, when AI generation is requested, then a generation record tracks progress and failure.
- [x] Given a category and optional steer, when topic ideation is requested, then Tavily discovers recent sources and Firecrawl enriches the strongest pages using a rolling 30-day window.
- [x] Given a selected idea or a freehand topic, when generation is requested, then the topic, angle, and key trend are persisted for the background job.
- [x] Given no provider credential or a provider failure, when generation is requested, then the failure is explicit and no post is auto-published.
- [x] Given generated text, when returned, then it is marked as AI-generated and remains editable staff input.
- [x] Given generated image bytes, when stored, then the image is validated/re-encoded, stored through the storage port, and referenced by a stable path.
- [x] Given a public request, when an AI route is called, then it is rejected.
- [x] Provider and model identifiers are configurable and pinned in configuration.

## 5. Functional requirements

- **FR-1**: The system MUST provide manual category CRUD, restore, and bulk delete/restore under staff permissions.
- **FR-2**: The system MUST provide manual post CRUD, restore, bulk delete/restore, draft/published/scheduled states, and due-publish behavior.
- **FR-3**: The system MUST expose public read-only category and post endpoints with relationships and pagination.
- **FR-4**: The system MUST enforce category visibility and publication rules at the query boundary and in persistence constraints.
- **FR-5**: The system MUST seed the supplied blog categories idempotently.
- **FR-6**: The system MUST provide optional AI topic research, text and cover generation through the shared AI gateway, with no automatic publication. Topic research combines Tavily discovery with Firecrawl full-page enrichment over a rolling 30-day window.
- **FR-7**: The system MUST document the public API through Scramble.
- **FR-8**: The system MUST audit staff mutations without logging prompts, provider errors containing user material, secrets, or generated image bytes.

## 6. Non-functional requirements

- **Performance**: public list endpoints use capped pagination, selective columns, and eager-loaded category/author relationships; no N+1 queries.
- **Security**: public routes are explicitly read-only; admin and AI routes require authentication plus fine-grained permissions; all identifiers crossing HTTP are UUIDs.
- **Availability**: AI is optional and failure-isolated; manual publishing remains available when AI is unavailable.
- **Scalability**: indexes support public publication filters, category filtering, slug lookup, and scheduled publishing.
- **Compliance**: generated content is labeled and human-reviewed; no claim of guaranteed E-E-A-T or search ranking is made.

## 7. Data entities (conceptual, not a physical schema)

- **Blog Category**: UUID, name, slug, description, optional image, active visibility, creator, timestamps, soft deletion.
- **Post**: UUID, title, slug, content, excerpt, cover image, SEO fields, category, author, publication status, scheduled timestamp, timestamps, soft deletion.
- **AI Generation**: UUID, post/category context, generation type, status, progress, safe result metadata, failure category, requester, timestamps.

## 8. Out of scope

- Public comment submission, public post creation, public AI generation, or anonymous uploads.
- A separate `blogs` table; in this module “blog” is the category taxonomy plus its posts.
- Automatic AI publishing or unattended content ingestion.
- A new frontend landing page or blog UI; this task delivers the backend contracts consumed by that UI.
- Provider SDK installations, dependency upgrades, Redis/Horizon changes, or infrastructure changes.
- Live paid AI generation during implementation; tests must fake provider boundaries.

## 9. Assumptions and open decisions

- Assumption: the supplied `screenshots/` migrations and seeder are the intended starting schema and seed data, not screenshots.
- Assumption: staff authorization uses the existing Spatie permission matrix; only `SUPER_ADMIN` receives the new capabilities automatically on a fresh install unless the operator grants them through AccessControl.
- Assumption: “manual” means staff-authored and staff-reviewed; AI only proposes drafts/assets.
- Decision: default text generation to Claude Sonnet 5.5 and cover generation to GPT Image 2.6 Sunburst, with provider/model overrides through environment configuration.
- Decision: no live AI call is made because no provider credential is currently configured.

## 10. Success criteria (measurable)

- All category/post/public API acceptance criteria have automated tests.
- Public responses contain no draft, scheduled-future, soft-deleted, staff-only, or raw model data.
- Targeted tests, architecture tests, PHPStan, Pint, code generation, and the documented completion gate have recorded outcomes.
- A fresh seeded database contains the two supplied categories exactly once.
