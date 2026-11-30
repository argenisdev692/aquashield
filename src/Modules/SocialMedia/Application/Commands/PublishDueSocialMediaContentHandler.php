<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Commands;

use DateTimeInterface;
use Modules\SocialMedia\Application\Ports\SocialMediaContentRepositoryPort;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\TransactionPort;

/**
 * Auto-publishes content packages whose `scheduled_at` has been reached.
 *
 * The due rows are read in keyset batches (`id > lastId`) and each transition
 * commits together with its audit row. A crashed batch cannot publish a row
 * without the audit trail, and the next run resumes from the last id rather
 * than re-reading the whole table.
 */
final readonly class PublishDueSocialMediaContentHandler
{
    private const int BATCH_SIZE = 200;

    public function __construct(
        private SocialMediaContentRepositoryPort $content,
        private AuditPort $audit,
        private TransactionPort $transaction,
    ) {}

    public function handle(): int
    {
        $lastId = 0;
        $publishedCount = 0;

        do {
            $due = $this->content->dueForScheduledPublishingAfter($lastId, self::BATCH_SIZE);

            foreach ($due as $content) {
                $lastId = max($lastId, $content->getId());
                $scheduledAt = $content->getScheduledAt()?->format(DateTimeInterface::ATOM);

                $this->transaction->run(function () use ($content, $scheduledAt): void {
                    $published = $this->content->update($content->getUuid(), [
                        'status' => 'published',
                        'published_at' => now(),
                    ]);

                    $this->audit->log(
                        event: 'social_media.auto_published',
                        subject: $published,
                        properties: ['scheduled_at' => $scheduledAt],
                        causer: null,
                        logName: 'social_media',
                    );
                });

                $publishedCount++;
            }
        } while ($due->isNotEmpty());

        return $publishedCount;
    }
}
