<?php

declare(strict_types=1);

namespace Modules\Campaigns\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Campaigns\Application\Ports\CampaignAssetRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignEvaluatorPort;
use Modules\Campaigns\Application\Ports\CampaignGenerationDispatcherPort;
use Modules\Campaigns\Application\Ports\CampaignGeneratorPort;
use Modules\Campaigns\Application\Ports\CampaignIdeatorPort;
use Modules\Campaigns\Application\Ports\CampaignImageGeneratorPort;
use Modules\Campaigns\Application\Ports\CampaignMediaDispatcherPort;
use Modules\Campaigns\Application\Ports\CampaignProgressPort;
use Modules\Campaigns\Application\Ports\CampaignQuotaPort;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignTaskRepositoryPort;
use Modules\Campaigns\Application\Ports\VideoAssemblerPort;
use Modules\Campaigns\Application\Ports\VideoGenerationPort;
use Modules\Campaigns\Application\Ports\VoiceoverGeneratorPort;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Modules\Campaigns\Infrastructure\Ai\LaravelAiCampaignAssistantAdapter;
use Modules\Campaigns\Infrastructure\Ai\LaravelAiCampaignEvaluatorAdapter;
use Modules\Campaigns\Infrastructure\Broadcasting\CampaignProgressNotifier;
use Modules\Campaigns\Infrastructure\Console\Commands\PublishScheduledCampaignsCommand;
use Modules\Campaigns\Infrastructure\Media\CampaignImageGenerator;
use Modules\Campaigns\Infrastructure\Media\CampaignVoiceoverGenerator;
use Modules\Campaigns\Infrastructure\Media\FfmpegVideoAssembler;
use Modules\Campaigns\Infrastructure\Media\KlingVideoProvider;
use Modules\Campaigns\Infrastructure\Persistence\Repositories\EloquentCampaignAssetRepository;
use Modules\Campaigns\Infrastructure\Persistence\Repositories\EloquentCampaignRepository;
use Modules\Campaigns\Infrastructure\Persistence\Repositories\EloquentCampaignSceneRepository;
use Modules\Campaigns\Infrastructure\Persistence\Repositories\EloquentCampaignTaskRepository;
use Modules\Campaigns\Infrastructure\Policies\CampaignPolicy;
use Modules\Campaigns\Infrastructure\Queue\QueuedCampaignGenerationDispatcher;
use Modules\Campaigns\Infrastructure\Queue\QueuedCampaignMediaDispatcher;
use Modules\Campaigns\Infrastructure\Quota\CacheCampaignQuota;

final class CampaignServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CampaignRepositoryPort::class, EloquentCampaignRepository::class);
        $this->app->bind(CampaignSceneRepositoryPort::class, EloquentCampaignSceneRepository::class);
        $this->app->bind(CampaignAssetRepositoryPort::class, EloquentCampaignAssetRepository::class);
        $this->app->bind(CampaignTaskRepositoryPort::class, EloquentCampaignTaskRepository::class);
        $this->app->bind(CampaignGenerationDispatcherPort::class, QueuedCampaignGenerationDispatcher::class);
        $this->app->bind(CampaignMediaDispatcherPort::class, QueuedCampaignMediaDispatcher::class);
        $this->app->bind(CampaignQuotaPort::class, CacheCampaignQuota::class);

        // Media providers are deliberately separate ports: each can be swapped,
        // faked in a test, or disabled by config without touching a use case.
        $this->app->bind(CampaignImageGeneratorPort::class, CampaignImageGenerator::class);
        $this->app->bind(VoiceoverGeneratorPort::class, CampaignVoiceoverGenerator::class);
        $this->app->bind(VideoGenerationPort::class, KlingVideoProvider::class);
        $this->app->bind(VideoAssemblerPort::class, FfmpegVideoAssembler::class);

        // Both TEXT ports resolve to the same adapter instance per request —
        // one Tavily research round-trip is shared if a caller ever needs
        // more than one during the same request (mirrors Post/SocialMedia).
        $this->app->singleton(LaravelAiCampaignAssistantAdapter::class);
        $this->app->bind(CampaignIdeatorPort::class, LaravelAiCampaignAssistantAdapter::class);
        $this->app->bind(CampaignGeneratorPort::class, LaravelAiCampaignAssistantAdapter::class);

        // The judge is a SEPARATE adapter on a separate provider on purpose:
        // one class writing and grading the same ad is not a quality gate.
        $this->app->bind(CampaignEvaluatorPort::class, LaravelAiCampaignEvaluatorAdapter::class);

        // Progress is a transport concern: Application announces stages, the
        // notifier owns the broadcast channel and swallows transport failures.
        $this->app->bind(CampaignProgressPort::class, CampaignProgressNotifier::class);
    }

    public function boot(): void
    {
        Gate::policy(CampaignRecord::class, CampaignPolicy::class);

        Route::middleware('web')->group(__DIR__.'/../Infrastructure/Routes/web.php');
        Route::middleware('api')->prefix('api')->group(__DIR__.'/../Infrastructure/Routes/api.php');

        if ($this->app->runningInConsole()) {
            $this->commands([PublishScheduledCampaignsCommand::class]);
        }
    }
}
