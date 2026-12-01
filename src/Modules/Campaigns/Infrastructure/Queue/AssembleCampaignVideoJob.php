<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Queue;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Campaigns\Application\Ports\CampaignAssetRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Ports\VideoAssemblerPort;
use Modules\Campaigns\Application\Services\CampaignWorkflow;
use Modules\Campaigns\Domain\Enums\CampaignAssetStatus;
use Modules\Campaigns\Domain\Enums\CampaignAssetType;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Models\CampaignAssemblyRequest;
use Modules\Campaigns\Domain\Models\SceneAssemblyInput;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignEloquentModel;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignExportEloquentModel;
use Shared\Domain\Ports\AuditPort;
use Throwable;

#[Queue('heavy')]
#[Tries(1)]
#[Timeout(1800)]
final class AssembleCampaignVideoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private readonly string $campaignUuid,
        private readonly ?int $causerId = null,
    ) {}

    public function handle(
        CampaignRepositoryPort $campaigns,
        CampaignSceneRepositoryPort $scenes,
        CampaignAssetRepositoryPort $assets,
        VideoAssemblerPort $assembler,
        CampaignWorkflow $workflow,
        AuditPort $audit,
    ): void {
        $campaign = $campaigns->findByUuid($this->campaignUuid);

        if ($campaign === null) {
            return;
        }

        if (! in_array($campaign->status, [CampaignStatus::AssemblyPending, CampaignStatus::Assembling], true)) {
            return;
        }

        if (! $scenes->allHaveVideo($campaign->uuid)) {
            return;
        }

        if ($campaign->status !== CampaignStatus::Assembling) {
            $campaign = $workflow->transition($campaign, CampaignStatus::Assembling);
        }

        $inputs = $scenes->forCampaign($campaign->uuid)
            ->map(static fn ($scene): SceneAssemblyInput => new SceneAssemblyInput(
                videoPath: (string) $scene->video?->path,
                voiceoverPath: $scene->voiceoverAsset?->path,
                startTime: $scene->startTime,
                endTime: $scene->endTime,
                subtitle: $scene->onScreenText ?: $scene->voiceover,
            ))
            ->all();

        $result = $assembler->assemble(new CampaignAssemblyRequest(
            campaignUuid: $campaign->uuid,
            aspectRatio: $campaign->aspectRatio,
            scenes: $inputs,
            outputPrefix: 'campaigns/'.$campaign->uuid.'/exports',
        ));

        $assets->create($campaign->uuid, [
            'type' => CampaignAssetType::FinalVideo->value,
            'status' => CampaignAssetStatus::Ready->value,
            'disk' => 'r2',
            'path' => $result['path'],
            'mime' => $result['mime'],
            'bytes' => $result['bytes'],
            'duration_ms' => $result['duration_ms'],
            'provider' => 'ffmpeg',
        ]);

        $assets->create($campaign->uuid, [
            'type' => CampaignAssetType::Thumbnail->value,
            'status' => CampaignAssetStatus::Ready->value,
            'disk' => 'r2',
            'path' => $result['thumbnail_path'],
            'mime' => 'image/jpeg',
            'provider' => 'ffmpeg',
        ]);

        $assets->create($campaign->uuid, [
            'type' => CampaignAssetType::Subtitles->value,
            'status' => CampaignAssetStatus::Ready->value,
            'disk' => 'r2',
            'path' => $result['subtitle_path'],
            'mime' => 'text/plain',
            'provider' => 'ffmpeg',
        ]);

        $campaignId = CampaignEloquentModel::query()->where('uuid', $campaign->uuid)->value('id');

        CampaignExportEloquentModel::query()->create([
            'campaign_id' => $campaignId,
            'path' => $result['path'],
            'format' => 'mp4',
            'status' => 'ready',
            'expires_at' => now()->addDays(7),
        ]);

        $workflow->transition($campaign, CampaignStatus::Completed);

        $audit->log(
            event: 'campaigns.video.assembled',
            subject: $campaign,
            properties: ['duration_ms' => $result['duration_ms'], 'bytes' => $result['bytes']],
            causer: $this->causerId !== null ? User::find($this->causerId) : null,
            logName: 'campaigns',
        );
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('campaigns.video.assembly_failed', [
            'campaign' => $this->campaignUuid,
            'exception' => $exception === null ? null : $exception::class,
        ]);

        $campaign = app(CampaignRepositoryPort::class)->findByUuid($this->campaignUuid);

        if ($campaign !== null && $campaign->status->canTransitionTo(CampaignStatus::Failed)) {
            app(CampaignWorkflow::class)->transition($campaign, CampaignStatus::Failed);
        }
    }
}
