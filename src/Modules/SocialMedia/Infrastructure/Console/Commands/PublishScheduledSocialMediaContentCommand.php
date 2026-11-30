<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Infrastructure\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Modules\SocialMedia\Application\Commands\PublishDueSocialMediaContentHandler;

/**
 * Scheduled every minute in routes/console.php — see
 * {@see PublishDueSocialMediaContentHandler} for the actual publish logic.
 */
final class PublishScheduledSocialMediaContentCommand extends Command
{
    protected $signature = 'social-media:publish-scheduled';

    protected $description = 'Publish social media content packages whose scheduled_at time has been reached.';

    public function handle(PublishDueSocialMediaContentHandler $handler): int
    {
        $lock = Cache::lock('social-media:publish-due', 60);

        if (! $lock->get()) {
            $this->warn('Another social media publish pass is already running.');

            return self::SUCCESS;
        }

        try {
            $published = $handler->handle();
        } finally {
            $lock->release();
        }

        $this->info("Published {$published} scheduled social media content package(s).");

        return self::SUCCESS;
    }
}
