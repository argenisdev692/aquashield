<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Commands;

use Modules\SocialMedia\Application\Ports\SocialMediaContentRepositoryPort;
use Modules\SocialMedia\Domain\Entities\SocialMediaContentRecord;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\TransactionPort;

/**
 * Marks a reviewed package as `published` (the row records the decision — the
 * actual posting to each social network is a manual, external step in v1).
 * The user may publish from `ready` or `needs_review` alike: `all_scores_pass`
 * is informational, not a hard gate, since a human is reviewing before this
 * call. Authorization (permission:PUBLISH_SOCIAL_MEDIA) is enforced at the route.
 */
final readonly class PublishSocialMediaContentHandler
{
    public function __construct(
        private SocialMediaContentRepositoryPort $content,
        private AuditPort $audit,
        private TransactionPort $transaction,
    ) {}

    public function handle(SocialMediaContentRecord $content, ?object $causer = null): SocialMediaContentRecord
    {
        return $this->transaction->run(function () use ($content, $causer): SocialMediaContentRecord {
            $published = $this->content->update($content->getUuid(), [
                'status' => 'published',
                'published_at' => now(),
            ]);

            $this->audit->log(
                event: 'social_media.published',
                subject: $published,
                properties: ['all_scores_pass' => $published->getAllScoresPass()],
                causer: $causer,
                logName: 'social_media',
            );

            return $published;
        });
    }
}
