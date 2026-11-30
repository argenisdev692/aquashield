<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Commands;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\SocialMedia\Application\DTOs\GenerateSocialMediaContentData;
use Modules\SocialMedia\Application\Ports\SocialMediaContentRepositoryPort;
use Modules\SocialMedia\Application\Ports\SocialMediaGenerationDispatcherPort;
use Modules\SocialMedia\Domain\Entities\SocialMediaContentRecord;
use Shared\Domain\Ports\AuditPort;
use Throwable;

/**
 * Step 2 entry point: persists a `generating` placeholder row and hands off
 * to the async quality-loop (see {@see SocialMediaGenerationDispatcherPort}).
 * The call returns immediately — the frontend polls/subscribes to the row's
 * status instead of blocking on up to 5 Tavily+AI+image+voice iterations.
 */
final readonly class GenerateSocialMediaContentHandler
{
    public function __construct(
        private SocialMediaContentRepositoryPort $content,
        private SocialMediaGenerationDispatcherPort $dispatcher,
        private AuditPort $audit,
    ) {}

    #[\NoDiscard]
    public function handle(GenerateSocialMediaContentData $data, Authenticatable $causer): SocialMediaContentRecord
    {
        $content = $this->content->create([
            'niche' => $data->niche,
            'topic' => $data->topic,
            'angle' => $data->angle,
            'hook' => $data->hook,
            'key_trend' => $data->keyTrend,
            'audience' => $data->audience,
            'business_goal' => $data->businessGoal,
            'brand_voice' => $data->brandVoice,
            'funnel_stage' => $data->funnelStage,
            'language' => $data->language,
            'provider' => $data->provider,
            'status' => 'generating',
            'created_by' => (int) $causer->getAuthIdentifier(),
        ]);

        try {
            $this->dispatcher->dispatch($content->getUuid(), $data, (int) $causer->getAuthIdentifier());
        } catch (Throwable $exception) {
            // A queue outage must not leave the wizard polling a row that has
            // no job behind it. Mark it terminal, then let the exception reach
            // the global handler so the operator sees the failure.
            $this->content->update($content->getUuid(), [
                'status' => 'needs_review',
                'quality_warning' => true,
                'quality_warning_message' => 'Generation could not be queued. Re-run it for this topic.',
            ]);

            throw $exception;
        }

        $this->audit->log(
            event: 'social_media.ai.generation_started',
            subject: $content,
            properties: [
                'provider' => $data->provider,
                'topic' => $data->topic,
                'funnel_stage' => $data->funnelStage,
                'image_mode' => $data->imageMode->value,
                'generate_voiceover' => $data->generateVoiceover,
            ],
            causer: $causer,
            logName: 'social_media',
        );

        return $content;
    }
}
