<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Campaigns\Application\Commands\AddCampaignSceneHandler;
use Modules\Campaigns\Application\Commands\ConfirmVideoGenerationHandler;
use Modules\Campaigns\Application\Commands\DeleteCampaignSceneHandler;
use Modules\Campaigns\Application\Commands\RegenerateSceneVideoHandler;
use Modules\Campaigns\Application\Commands\RegenerateScriptHandler;
use Modules\Campaigns\Application\Commands\ReorderCampaignScenesHandler;
use Modules\Campaigns\Application\Commands\RequestAssemblyHandler;
use Modules\Campaigns\Application\Commands\RequestCampaignAssetsHandler;
use Modules\Campaigns\Application\Commands\RequestSceneAssetHandler;
use Modules\Campaigns\Application\Commands\UpdateCampaignSceneHandler;
use Modules\Campaigns\Application\Ports\CampaignAssetRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Queries\GetCampaignHandler;
use Modules\Campaigns\Application\Queries\GetCampaignStudioHandler;
use Modules\Campaigns\Application\Services\WebVttBuilder;
use Modules\Campaigns\Data\CampaignSceneData;
use Modules\Campaigns\Domain\Enums\CampaignAssetType;
use Modules\Campaigns\Infrastructure\Http\Requests\CampaignSceneRequest;
use Modules\Campaigns\Infrastructure\Http\Requests\GenerateAssetsRequest;
use Modules\Campaigns\Infrastructure\Http\Requests\GenerateVideoRequest;
use Modules\Campaigns\Infrastructure\Http\Requests\ReorderScenesRequest;
use Shared\Domain\Ports\StoragePort;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

final readonly class CampaignStudioController
{
    public function show(Request $request, string $uuid, GetCampaignStudioHandler $get): InertiaResponse
    {
        $studio = $get->handle($uuid);
        Gate::authorize('view', $studio['campaign']);

        return Inertia::render('Campaigns/Studio', [
            ...$studio,
            'can' => [
                'edit' => Gate::allows('update', $studio['campaign']),
                'approve' => Gate::allows('approve', $studio['campaign']),
                'assets' => Gate::allows('generateAssets', $studio['campaign']),
                'video' => Gate::allows('generateVideo', $studio['campaign']),
                'assemble' => Gate::allows('assemble', $studio['campaign']),
                'publish' => Gate::allows('publish', $studio['campaign']),
            ],
        ]);
    }

    public function captions(
        string $uuid,
        Request $request,
        GetCampaignHandler $get,
        CampaignSceneRepositoryPort $scenes,
        WebVttBuilder $vtt,
    ): Response {
        $campaign = $get->handle($uuid);
        Gate::authorize('view', $campaign);

        $request->validate(['scene' => ['nullable', 'uuid']]);

        $sceneUuid = (string) $request->string('scene');

        if ($sceneUuid === '') {
            return response($vtt->build($scenes->forCampaign($campaign->uuid)), 200, [
                'Content-Type' => 'text/vtt; charset=UTF-8',
            ]);
        }

        $scene = $scenes->findByUuid($sceneUuid);

        abort_if($scene === null || $scene->campaignUuid !== $campaign->uuid, 404);

        return response($vtt->build(collect([$scene]), true), 200, [
            'Content-Type' => 'text/vtt; charset=UTF-8',
        ]);
    }

    public function addScene(
        string $uuid,
        CampaignSceneRequest $request,
        GetCampaignHandler $get,
        AddCampaignSceneHandler $handler,
    ): RedirectResponse {
        $campaign = $get->handle($uuid);
        Gate::authorize('update', $campaign);

        $handler->handle($campaign, CampaignSceneData::from($request->validated()));

        return back()->with('success', __('Scene added.'));
    }

    public function updateScene(
        string $uuid,
        string $sceneUuid,
        CampaignSceneRequest $request,
        GetCampaignHandler $get,
        CampaignSceneRepositoryPort $scenes,
        UpdateCampaignSceneHandler $handler,
    ): RedirectResponse {
        $campaign = $get->handle($uuid);
        Gate::authorize('update', $campaign);

        $scene = $scenes->findByUuid($sceneUuid);

        abort_if($scene === null || $scene->campaignUuid !== $campaign->uuid, 404);

        $handler->handle($campaign, $scene, CampaignSceneData::from($request->validated()));

        return back()->with('success', __('Scene updated.'));
    }

    public function deleteScene(
        string $uuid,
        string $sceneUuid,
        GetCampaignHandler $get,
        CampaignSceneRepositoryPort $scenes,
        DeleteCampaignSceneHandler $handler,
    ): RedirectResponse {
        $campaign = $get->handle($uuid);
        Gate::authorize('update', $campaign);

        $scene = $scenes->findByUuid($sceneUuid);

        abort_if($scene === null || $scene->campaignUuid !== $campaign->uuid, 404);

        $handler->handle($campaign, $scene->uuid);

        return back()->with('success', __('Scene removed.'));
    }

    public function reorder(
        string $uuid,
        ReorderScenesRequest $request,
        GetCampaignHandler $get,
        ReorderCampaignScenesHandler $handler,
    ): RedirectResponse {
        $campaign = $get->handle($uuid);
        Gate::authorize('update', $campaign);

        /** @var list<string> $uuids */
        $uuids = $request->validated('uuids');
        $handler->handle($campaign, $uuids);

        return back()->with('success', __('Storyboard reordered.'));
    }

    public function generateAsset(
        string $uuid,
        string $sceneUuid,
        string $type,
        GenerateAssetsRequest $request,
        GetCampaignHandler $get,
        RequestSceneAssetHandler $handler,
    ): RedirectResponse {
        $campaign = $get->handle($uuid);
        Gate::authorize('generateAssets', $campaign);

        $assetType = CampaignAssetType::tryFrom($type);

        abort_if($assetType === null || ! in_array($assetType, [CampaignAssetType::Image, CampaignAssetType::Voiceover], true), 404);

        $handler->handle($campaign, $sceneUuid, $assetType, $request->boolean('force'), $request->user());

        return back()->with('success', __(':type queued.', ['type' => $type]));
    }

    public function generateAllAssets(
        string $uuid,
        GenerateAssetsRequest $request,
        GetCampaignHandler $get,
        RequestCampaignAssetsHandler $handler,
    ): RedirectResponse {
        $campaign = $get->handle($uuid);
        Gate::authorize('generateAssets', $campaign);

        $count = $handler->handle($campaign, $request->user(), $request->boolean('force'));

        return back()->with('success', __(':count asset jobs queued.', ['count' => $count]));
    }

    public function regenerateScript(
        string $uuid,
        Request $request,
        GetCampaignHandler $get,
        RegenerateScriptHandler $handler,
    ): RedirectResponse {
        $campaign = $get->handle($uuid);
        Gate::authorize('generateAssets', $campaign);

        $handler->handle($campaign, $request->user());

        return back()->with('success', __('A fresh script is being generated.'));
    }

    public function regenerateSceneVideo(
        string $uuid,
        string $sceneUuid,
        Request $request,
        GetCampaignHandler $get,
        RegenerateSceneVideoHandler $handler,
    ): RedirectResponse {
        $campaign = $get->handle($uuid);
        Gate::authorize('generateVideo', $campaign);

        $handler->handle($campaign, $sceneUuid, $request->user());

        return back()->with('success', __('The scene clip is being regenerated.'));
    }

    public function confirmVideo(
        string $uuid,
        GenerateVideoRequest $request,
        GetCampaignHandler $get,
        ConfirmVideoGenerationHandler $handler,
    ): RedirectResponse {
        $campaign = $get->handle($uuid);
        Gate::authorize('generateVideo', $campaign);

        $dispatched = $handler->handle($campaign, (string) $request->validated('expected_hash'), $request->user());

        return back()->with('success', __(':count video clips queued.', ['count' => $dispatched]));
    }

    public function assemble(
        string $uuid,
        Request $request,
        GetCampaignHandler $get,
        RequestAssemblyHandler $handler,
    ): RedirectResponse {
        $campaign = $get->handle($uuid);
        Gate::authorize('assemble', $campaign);

        $handler->handle($campaign, $request->user());

        return back()->with('success', __('Assembly queued.'));
    }

    public function downloadAsset(
        string $uuid,
        string $assetUuid,
        GetCampaignHandler $get,
        CampaignAssetRepositoryPort $assets,
        StoragePort $storage,
    ): SymfonyRedirectResponse {
        $campaign = $get->handle($uuid);
        Gate::authorize('view', $campaign);

        $asset = $assets->findByUuid($assetUuid);

        abort_if($asset === null || $asset->campaignUuid !== $campaign->uuid, 404);

        return redirect()->away($storage->temporaryUrl($asset->path, now()->addMinutes(15)));
    }

    public function downloadFinal(
        string $uuid,
        GetCampaignHandler $get,
        CampaignAssetRepositoryPort $assets,
        StoragePort $storage,
    ): SymfonyRedirectResponse {
        $campaign = $get->handle($uuid);
        Gate::authorize('view', $campaign);

        $final = $assets->forCampaign($campaign->uuid)
            ->first(static fn ($asset): bool => $asset->type === CampaignAssetType::FinalVideo);

        abort_if($final === null, 404);

        return redirect()->away($storage->temporaryUrl($final->path, now()->addMinutes(30)));
    }
}
