<?php

declare(strict_types=1);

namespace Modules\Post\Domain\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Modules\Post\Domain\Enums\PostStatus;
use Modules\Post\Domain\Exceptions\InvalidPostStateException;
use Throwable;

final class PostPublicationRules
{
    public function assertValid(string $status, ?string $scheduledAt, ?string $now = null): void
    {
        $state = PostStatus::tryFrom($status);

        if ($state === null) {
            throw new InvalidArgumentException('Unknown post status.');
        }

        if ($state !== PostStatus::Scheduled) {
            return;
        }

        if ($scheduledAt === null) {
            throw InvalidPostStateException::scheduledDateRequired();
        }

        try {
            $scheduled = new DateTimeImmutable($scheduledAt, new DateTimeZone('UTC'));
        } catch (Throwable) {
            throw InvalidPostStateException::scheduledDateRequired();
        }

        $current = $now === null
            ? new DateTimeImmutable('now', new DateTimeZone('UTC'))
            : new DateTimeImmutable($now, new DateTimeZone('UTC'));

        if ($scheduled <= $current) {
            throw InvalidPostStateException::scheduledDateRequired();
        }
    }
}
