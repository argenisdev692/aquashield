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
use Modules\Campaigns\Application\Ports\CampaignQuotaPort;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Ports\VoiceoverGeneratorPort;
use Modules\Campaigns\Application\Services\CampaignWorkflow;
use Modules\Campaigns\Domain\Enums\CampaignAssetStatus;
use Modules\Campaigns\Domain\Enums\CampaignAssetType;
use Modules\Campaigns\Domain\Enums\CampaignSceneStatus;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Shared\Domain\Ports\AuditPort;
use Throwable;

#[Queue('ai')]
#[Tries(3)]
#[Backoff([30, 120])]
#[Timeout(120)]
final class GenerateSceneVoiceoverJob implements ShouldBeUnique, ShouldQueue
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
        return 'campaign-voice:'.$this->sceneUuid;
    }

    public function handle(
        CampaignRepositoryPort $campaigns,
        CampaignSceneRepositoryPort $scenes,
        CampaignAssetRepositoryPort $assets,
        VoiceoverGeneratorPort $generator,
        CampaignQuotaPort $quota,
        CampaignWorkflow $workflow,
        AuditPort $audit,
    ): void {
        $campaign = $campaigns->findByUuid($this->campaignUuid);
        $scene = $scenes->findByUuid($this->sceneUuid);

        if ($campaign === null || $scene === null || $scene->campaignUuid !== $campaign->uuid) {
            return;
        }

        if (! $campaign->isScriptApproved() || trim($scene->voiceover) === '') {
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

        if (! $this->force && $scene->voiceoverAsset !== null) {
            return;
        }

        $causer = $this->causerId !== null ? User::find($this->causerId) : null;

        if ($causer !== null) {
            $quota->assertCanGenerateAssets($causer);
        }

        if ($campaign->status !== CampaignStatus::AssetsGenerating) {
            $campaign = $workflow->transition($campaign, CampaignStatus::AssetsGenerating);
        }

        $audio = $generator->generate(
            $scene->voiceover,
            $campaign->voiceId,
            $campaign->language?->value,
            'campaigns/'.$campaign->uuid.'/scenes/'.$scene->uuid,
        );

        $assets->createForScene($campaign->uuid, $scene->uuid, [
            'type' => CampaignAssetType::Voiceover->value,
            'status' => CampaignAssetStatus::Ready->value,
            'disk' => 'r2',
            'path' => $audio['path'],
            'mime' => $audio['mime'],
            'bytes' => $audio['bytes'],
            'provider' => $audio['provider'],
            'model' => $audio['model'],
            'prompt' => $scene->voiceover,
            'meta' => ['voice_id' => $campaign->voiceId],
        ]);

        $scenes->updateStatus($scene->uuid, CampaignSceneStatus::VoiceoverReady->value);

        if ($scenes->allHaveStoryboardAssets($campaign->uuid)) {
            $fresh = $campaigns->findByUuid($campaign->uuid);

            if ($fresh !== null && $fresh->status->canTransitionTo(CampaignStatus::AssetsReview)) {
                $workflow->transition($fresh, CampaignStatus::AssetsReview);
            }
        }

        $audit->log(
            event: 'campaigns.asset.voiceover_generated',
            subject: $campaign,
            properties: ['scene_uuid' => $scene->uuid, 'bytes' => $audio['bytes']],
            causer: $causer,
            logName: 'campaigns',
        );
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('campaigns.voiceover.failed', [
            'scene' => $this->sceneUuid,
            'exception' => $exception === null ? null : $exception::class,
        ]);

        app(CampaignSceneRepositoryPort::class)->updateStatus(
            $this->sceneUuid,
            CampaignSceneStatus::Failed->value,
        );
    }
}
