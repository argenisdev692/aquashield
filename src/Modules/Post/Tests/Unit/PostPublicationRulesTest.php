<?php

declare(strict_types=1);

namespace Modules\Post\Tests\Unit;

use Modules\Post\Domain\Exceptions\InvalidPostStateException;
use Modules\Post\Domain\Services\PostPublicationRules;
use PHPUnit\Framework\TestCase;

class PostPublicationRulesTest extends TestCase
{
    public function test_scheduled_post_requires_a_future_date(): void
    {
        $this->expectException(InvalidPostStateException::class);

        (new PostPublicationRules)->assertValid('scheduled', '2026-01-01T00:00:00Z', '2026-11-28T00:00:00Z');
    }

    public function test_scheduled_post_accepts_a_future_date(): void
    {
        (new PostPublicationRules)->assertValid('scheduled', '2026-12-01T00:00:00Z', '2026-11-28T00:00:00Z');

        $this->addToAssertionCount(1);
    }

    public function test_draft_does_not_require_a_schedule(): void
    {
        (new PostPublicationRules)->assertValid('draft', null, '2026-11-28T00:00:00Z');

        $this->addToAssertionCount(1);
    }
}
