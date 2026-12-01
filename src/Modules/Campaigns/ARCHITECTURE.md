# Campaigns — ARCHITECTURE.md (PROGRESSIVE)

mode: PROGRESSIVE

## Why PROGRESSIVE (4 of 4 triggers met)

- [x] ≥3 models with business rules — `campaigns`, `campaign_scenes`, `campaign_assets`,
      `campaign_generation_tasks`, `campaign_exports`.
- [x] Invariants — the explicit Studio state machine, the two human gates, the version-aware
      script/storyboard approval, the per-user daily quota and the idempotent video task.
- [x] Tests substitute persistence/external services — the writer/judge/image/voice/video/assembler
      ports are faked in Feature tests; the state machine and the timeline validator are unit-tested
      without a database.
- [x] Extraction roadmap — the media pipeline (Kling + FFmpeg) is isolated behind ports so it can move
      to a worker/service when the workload justifies it.

## Boundaries and public contracts

- Ports: `Application/Ports/*` — `CampaignRepositoryPort`, `CampaignSceneRepositoryPort`,
  `CampaignAssetRepositoryPort`, `CampaignTaskRepositoryPort`, `CampaignGeneratorPort`,
  `CampaignEvaluatorPort`, `CampaignIdeatorPort`, `CampaignGenerationDispatcherPort`,
  `CampaignProgressPort`, `CampaignQuotaPort`, `CampaignImageGeneratorPort`,
  `VoiceoverGeneratorPort`, `VideoGenerationPort`, `VideoAssemblerPort`.
- Read models: `CampaignRecord`, `CampaignSceneRecord`, `CampaignAssetRecord`, `CampaignTaskRecord`.
  Domain/Application never name the ORM.
- Response shapes: input DTOs are Spatie `Data` (`CampaignSceneData`, `GenerateCampaignData`,
  `UpdateCampaignData`, `VideoEstimateData`). The Studio read model is exposed as the plain readonly
  records; `typescript:transform` does not see them, so the frontend types live in
  `resources/js/Modules/Campaigns/types.ts` and are reviewed with the backend shape.
- Staff Inertia: `/campaigns` list, `/campaigns/create` (brief + presets), `/campaigns/{uuid}/studio`
  (script editor, storyboard, asset panel, Gate 2, assembly/preview). `/campaigns/{uuid}/edit`
  redirects to the Studio.
- Approval gate 1: `POST /campaigns/{uuid}/approve` requires `confirm` and stamps
  `approved_script_version`, `approved_storyboard_version`, `approved_snapshot_hash`, `approved_at`,
  `approved_by`. Editing the campaign copy or any scene bumps `script_version` and clears both
  approvals (script and video).
- Approval gate 2: `POST /campaigns/{uuid}/video/generate` requires `confirm` + `expected_hash` from
  the estimate. The hash covers the scene uuids, prompts, durations, model and resolution, so a stale
  dialog cannot authorise a different set of clips.
- Authenticated REST: `/api/campaigns/*` (Sanctum) — list/show/studio plus the AI wizard.
- Exports: `GET /campaigns/export` streams CSV/XLSX/PDF from the same `CampaignFilterData`, the same
  owner scope and the same permission family as the list; `ExportLimit` caps the rows.
- Permissions: `*_CAMPAIGNS`; `PUBLISH_CAMPAIGNS` is separate from `UPDATE_CAMPAIGNS`, and the new
  `GENERATE_CAMPAIGNS` gates every paid asset/video/assembly action.
- Ownership: `CampaignPolicy` binds every action to the author (`created_by`). `SUPER_ADMIN` is the
  only global bypass; the list/export/bulk actions are owner-scoped for everyone else.
- Media: assets are stored **private** through `StoragePort`; previews and downloads are signed URLs
  minted per request (15 min standard, 30 min final video). Kling receives a 1-hour signed image URL.

## Invariants

1. Domain imports no framework, ORM, HTTP, Infrastructure or Application. Ports live in
   `Application/Ports` and speak the module's read models.
2. Application handlers take ports, never construct adapters, and never wrap an external call in a
   transaction. `DB::transaction` lives in the repository adapter.
3. Http validates transport input, invokes one handler/query, and maps the response.
4. `published` is reachable only through `PublishCampaignHandler` (manual, `confirm` required) or the
   scheduled due-publisher, and only when the current script revision is approved.
5. Script generation produces text + scene rows only. Images, voiceover, video and assembly are
   dispatched by explicit endpoints after Gate 1 / Gate 2 — never inside the writer loop.
6. A generation job is unique per campaign UUID and exits unless the row is still `script_generating`.
   A retry never re-runs a terminalised campaign; `failed()` parks it.
7. A double submit for the same brief reuses the in-flight campaign. The partial unique index
   `(created_by, brief_hash) WHERE status = 'script_generating'` is the concurrency authority.
8. A scene edit bumps `script_version`, clears both approvals and returns the campaign to
   `script_review`; the write is optimistic (row lock + expected version).
9. Every lifecycle change and every paid request is recorded with an explicit allowlist
   (`LogsActivity::logOnly` + `AuditPort`). Provider error text is never stored raw.
10. AI output is never auto-published. Publishing requires a human sign-off and `PUBLISH_CAMPAIGNS`.
11. The storyboard is one contiguous timeline: scene numbers 1..n, `start_time` equals the previous
    `end_time`, `duration = end - start`, and the final `end_time` equals the target duration.
    `TimelineValidator` rejects anything else before the judge or a provider sees it.
12. Video tasks are idempotent: `external_task_id` is our `idempotency_key`, the task row is unique,
    and a retried submit with a provider task id returns without a second Kling call.
13. A per-user daily quota bounds script runs and asset requests; Gate 2 shows the estimate before
    the first paid video call.

## This is an OCP bet — name it and date it

- Bet made on: 2026-12-02
- Review due: 2027-06-02
- What would prove over-engineering: no second video provider, no second consumer of the scene/asset
  ports, and no lifecycle invariant remaining after two quarters.

## Accepted debt and limitations

- **Kling status path is configurable.** The current official docs use `POST
/image-to-video/{model}` with a Bearer key; `KLING_STATUS_PATH` defaults to `/tasks/{task_id}` and
  must be verified against the account's API version before the first production call.
- **FFmpeg must exist on the host.** `FFMPEG_PATH` / `FFPROBE_PATH` default to the binaries on PATH.
  Subtitle burn-in needs libass; if the build lacks it, assembly fails closed rather than exporting a
  video without captions.
- **The exact provider price is not known to the app.** Gate 2 shows a configured estimate
  (`CAMPAIGN_VIDEO_ESTIMATE_MINOR_PER_SECOND`); provider billing is authoritative.
- **Single-tenant schema.** There is no `company_id`; `CampaignPolicy` enforces author ownership, not
  cross-company isolation. Multi-tenancy is a schema-wide decision, not a Campaigns patch.
- **No Horizon.** Queues are Redis; `queue:monitor` and `failed_jobs` cover visibility. Add Horizon
  only when the workload justifies it.
- **Old assets are not deleted from storage when a scene prompt changes.** The DB row is removed so
  the next generation creates a fresh one; an object-lifecycle job is the follow-up.
- `dueForScheduledPublishing()` still loads due rows into memory; the backlog is expected to stay
  small. Chunk it with `chunkById` if that stops being true.
- The Studio read models are camelCase (plain readonly classes) while the `Data` inputs are
  snake_case; the frontend types document the split. Moving the read models to `Data` would remove it
  but adds a conversion layer on every page.

## Tests holding the layers up

- `Tests/Unit/TimelineValidatorTest.php` — contiguous timeline, gap, total mismatch, empty prompt.
- `Tests/Unit/KlingVideoProviderTest.php` — submit/status mapping with `Http::fake`, fail-closed config.
- `Tests/Feature/CampaignStudioTest.php` — owner 403, store → Studio redirect, Gate 1 confirmation,
  publish requires approval, asset job skipped before Gate 1, scene edit bumps/revokes.
- `Tests/Feature/CampaignScriptApprovalTest.php` — version-aware approval and revocation.
- `Tests/Feature/CampaignGenerationIdempotencyTest.php` — in-flight reuse and unique-lock contract.
- `Tests/Feature/CampaignAiAssistTest.php` — storyboard persistence without media; independent judge.
- `Tests/Feature/CampaignManagementTest.php` / `CampaignAiAssistApiTest.php` — CRUD, filters, 403/422.
- `Tests/Feature/PublishDueCampaignsEndpointTest.php` / `PublishScheduledCampaignsCommandTest.php` —
  due-only publication and the every-minute schedule.
- `tests/Architecture/ModuleComplexityTest.php` / `DesignSmellsTest.php` — mode, boundaries, orphans.
