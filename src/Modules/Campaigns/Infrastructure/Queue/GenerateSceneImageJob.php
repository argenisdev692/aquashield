<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Queue;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Campaigns\Application\Ports\CampaignAssetRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignImageGeneratorPort;
use Modules\Campaigns\Application\Ports\CampaignQuotaPort;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Services\CampaignWorkflow;
use Modules\Campaigns\Domain\Enums\CampaignAssetStatus;
use Modules\Campaigns\Domain\Enums\CampaignAssetType;
use Modules\Campaigns\Domain\Enums\CampaignSceneStatus;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Shared\Domain\Ports\AuditPort;
use Throwable;

/**
 * One scene image, behind Gate 1. A campaign whose script is not approved is
 * skipped before any provider call.
 */
#[Queue('ai')]
#[Tries(3)]
#[Backoff([30, 120])]
#[Timeout(120)]
final class GenerateSceneImageJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $uniqueFor = 300;

    public function __construct(
        private readonly string $campaignUuid,
        private readonly string $sceneUuid,
        private readonly bool $force = false,
        private readonly ?int $causerId = null,
    ) {}

    public function uniqueId(): string
    {
        return 'campaign-image:'.$this->sceneUuid;
    }

    public function handle(
        CampaignRepositoryPort $campaigns,
        CampaignSceneRepositoryPort $scenes,
        CampaignAssetRepositoryPort $assets,
        CampaignImageGeneratorPort $generator,
        CampaignQuotaPort $quota,
        CampaignWorkflow $workflow,
        AuditPort $audit,
    ): void {
        $campaign = $campaigns->findByUuid($this->campaignUuid);
        $scene = $scenes->findByUuid($this->sceneUuid);

        if ($campaign === null || $scene === null || $scene->campaignUuid !== $campaign->uuid) {
            return;
        }

        if (! $campaign->isScriptApproved()) {
            Log::info('campaigns.image.skipped_unapproved', ['campaign' => $campaign->uuid]);

            return;
        }

        if (! in_array($campaign->status, [
            CampaignStatus::ScriptApproved,
            CampaignStatus::AssetsGenerating,
            CampaignStatus::AssetsReview,
            CampaignStatus::Completed,
        ], true)) {
            return;
        }

        if (! $this->force && $scene->image !== null) {
            return;
        }

        $causer = $this->causerId !== null ? User::find($this->causerId) : null;

        if ($causer !== null) {
            $quota->assertCanGenerateAssets($causer);
        }

        if ($campaign->status !== CampaignStatus::AssetsGenerating) {
            $campaign = $workflow->transition($campaign, CampaignStatus::AssetsGenerating);
        }

        $image = $generator->generate(
            $scene->imagePrompt,
            $campaign->aspectRatio,
            'campaigns/'.$campaign->uuid.'/scenes/'.$scene->uuid,
        );

        $assets->createForScene($campaign->uuid, $scene->uuid, [
            'type' => CampaignAssetType::Image->value,
            'status' => CampaignAssetStatus::Ready->value,
            'disk' => 'r2',
            'path' => $image['path'],
            'mime' => $image['mime'],
            'bytes' => $image['bytes'],
            'provider' => $image['provider'],
            'model' => $image['model'],
            'prompt' => $scene->imagePrompt,
            'meta' => ['prompt_hash' => hash('sha256', $scene->imagePrompt)],
        ]);

        $scenes->updateStatus($scene->uuid, CampaignSceneStatus::ImageReady->value);

        if ($scenes->allHaveStoryboardAssets($campaign->uuid)) {
            $fresh = $campaigns->findByUuid($campaign->uuid);

            if ($fresh !== null && $fresh->status->canTransitionTo(CampaignStatus::AssetsReview)) {
                $workflow->transition($fresh, CampaignStatus::AssetsReview);
            }
        }

        $audit->log(
            event: 'campaigns.asset.image_generated',
            subject: $campaign,
            properties: ['scene_uuid' => $scene->uuid, 'bytes' => $image['bytes']],
            causer: $causer,
            logName: 'campaigns',
        );
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('campaigns.image.failed', [
            'scene' => $this->sceneUuid,
            'exception' => $exception === null ? null : $exception::class,
        ]);

        app(CampaignSceneRepositoryPort::class)->updateStatus(
            $this->sceneUuid,
            CampaignSceneStatus::Failed->value,
        );
    }
}
