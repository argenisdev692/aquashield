<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Campaigns\Application\Commands\ApproveScriptHandler;
use Modules\Campaigns\Application\Commands\BulkDeleteCampaignsHandler;
use Modules\Campaigns\Application\Commands\BulkRestoreCampaignsHandler;
use Modules\Campaigns\Application\Commands\GenerateCampaignHandler;
use Modules\Campaigns\Application\Commands\PublishCampaignHandler;
use Modules\Campaigns\Application\Commands\PublishDueCampaignsHandler;
use Modules\Campaigns\Application\Commands\UpdateCampaignHandler;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Queries\GetCampaignHandler;
use Modules\Campaigns\Data\CampaignFilterData;
use Modules\Campaigns\Data\GenerateCampaignData;
use Modules\Campaigns\Data\UpdateCampaignData;
use Modules\Campaigns\Infrastructure\Http\Requests\StoreCampaignRequest;
use Modules\Campaigns\Infrastructure\Http\Requests\UpdateCampaignRequest;
use Shared\Application\DTOs\BulkUuidsData;

/**
 * Campaign management. Every route is authorized via `permission:*_CAMPAIGNS`
 * middleware (not roles) — see Routes. There is no `create`/`store`: a
 * campaign is always AI-born via
 * {@see CampaignAiAssistController} —
 * this controller only reviews, edits, publishes, and manages the lifecycle
 * of an already-generated campaign.
 */
final readonly class CampaignController
{
    public function index(Request $request, CampaignRepositoryPort $repository): InertiaResponse|JsonResponse
    {
        $filters = CampaignFilterData::validateAndCreate($request);
        $ownerId = $request->user()?->hasRole('SUPER_ADMIN') === true ? null : $request->user()?->getKey();
        $campaigns = $repository->paginate($filters, min(max($request->integer('per_page', 15), 1), 100), $ownerId);

        return match ($request->expectsJson()) {
            true => response()->json($campaigns),
            false => Inertia::render('Campaigns/Index', [
                'campaigns' => $campaigns,
                'filters' => $filters,
            ]),
        };
    }

    public function create(): InertiaResponse
    {
        return Inertia::render('Campaigns/Create');
    }

    public function store(StoreCampaignRequest $request, GenerateCampaignHandler $handler): RedirectResponse
    {
        $campaign = $handler->handle(GenerateCampaignData::from($request->validated()), $request->user());

        return redirect()
            ->route('campaigns.studio', $campaign->uuid)
            ->with('success', __('Campaign started. Review the script before generating assets.'));
    }

    public function edit(string $uuid, GetCampaignHandler $get): RedirectResponse
    {
        $campaign = $get->handle($uuid);
        Gate::authorize('view', $campaign);

        return redirect()->route('campaigns.studio', $campaign->uuid);
    }

    public function update(
        string $uuid,
        UpdateCampaignRequest $request,
        GetCampaignHandler $get,
        UpdateCampaignHandler $update,
    ): RedirectResponse {
        $campaign = $get->handle($uuid);
        Gate::authorize('update', $campaign);

        $update->handle($campaign, UpdateCampaignData::validateAndCreate($request->all()));

        return back()->with('success', __('Campaign updated.'));
    }

    public function publish(string $uuid, Request $request, GetCampaignHandler $get, PublishCampaignHandler $publish): RedirectResponse
    {
        // Human-in-the-loop for AI-born content going live (OWASP LLM06): the
        // wizard confirms explicitly before the status flips. The 403 for
        // unauthorized users still fires first — permission middleware runs
        // before this validation.
        $request->validate(['confirm' => ['required', 'accepted']]);

        $campaign = $get->handle($uuid);
        Gate::authorize('publish', $campaign);

        $publish->handle($campaign, $request->user());

        return back()->with('success', __('Campaign marked as published.'));
    }

    public function destroy(string $uuid, GetCampaignHandler $get, CampaignRepositoryPort $repository): RedirectResponse
    {
        $campaign = $get->handle($uuid);
        Gate::authorize('delete', $campaign);

        $repository->softDelete($uuid);

        return back()->with('success', __('Campaign suspended.'));
    }

    public function restore(string $uuid, GetCampaignHandler $get, CampaignRepositoryPort $repository): RedirectResponse
    {
        $campaign = $get->handle($uuid);
        Gate::authorize('restore', $campaign);

        $repository->restore($uuid);

        return back()->with('success', __('Campaign restored.'));
    }

    public function bulkDelete(BulkUuidsData $data, Request $request, BulkDeleteCampaignsHandler $handler): RedirectResponse
    {
        $count = $handler->handle($data, $this->ownerFilter($request));

        return back()->with('success', __(':count campaigns suspended.', ['count' => $count]));
    }

    public function bulkRestore(BulkUuidsData $data, Request $request, BulkRestoreCampaignsHandler $handler): RedirectResponse
    {
        $count = $handler->handle($data, $this->ownerFilter($request));

        return back()->with('success', __(':count campaigns restored.', ['count' => $count]));
    }

    /**
     * Runs the scheduled-publish pass now instead of waiting for the next
     * `campaigns:publish-scheduled` tick. Only campaigns already due are
     * published — nothing is pulled forward.
     */
    public function publishDue(PublishDueCampaignsHandler $handler): JsonResponse
    {
        return response()->json(['data' => ['published' => $handler->handle()]]);
    }

    /**
     * Approval gate 1: a human signs off on the exact script revision before
     * any billed image, voiceover or video work can run. The version stored by
     * {@see ApproveScriptHandler} is what makes the approval revocable — an
     * edit bumps the script version and the gate closes again.
     */
    public function approve(string $uuid, Request $request, GetCampaignHandler $get, ApproveScriptHandler $approve): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'accepted']]);

        $campaign = $get->handle($uuid);
        Gate::authorize('approve', $campaign);

        $approve->handle($campaign, $request->user());

        return back()->with('success', __('Script and storyboard approved.'));
    }

    /**
     * Super admins see every author's campaigns; everyone else sees only their
     * own. The same scope feeds the list and the bulk actions.
     */
    private function ownerFilter(Request $request): ?int
    {
        return $request->user()?->hasRole('SUPER_ADMIN') === true ? null : $request->user()?->getKey();
    }
}
