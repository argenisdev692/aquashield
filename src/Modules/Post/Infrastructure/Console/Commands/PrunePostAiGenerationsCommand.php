<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Console\Commands;

use Illuminate\Console\Command;
use Modules\Post\Domain\Enums\PostAiGenerationStatus;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostAiGenerationEloquentModel;

final class PrunePostAiGenerationsCommand extends Command
{
    protected $signature = 'posts:prune-ai-generations
                            {--days=30 : Delete terminal generations older than this many days}';

    protected $description = 'Prune completed or failed AI generations after the retention window.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deleted = PostAiGenerationEloquentModel::query()
            ->whereIn('status', [
                PostAiGenerationStatus::Completed->value,
                PostAiGenerationStatus::Failed->value,
            ])
            ->whereNotNull('finished_at')
            ->where('finished_at', '<', $cutoff)
            ->delete();

        $this->info("Pruned {$deleted} AI generation record(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
