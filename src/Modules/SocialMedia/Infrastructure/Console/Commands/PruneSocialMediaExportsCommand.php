<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Infrastructure\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models\SocialMediaExportEloquentModel;
use Shared\Domain\Ports\StoragePort;
use Throwable;

final class PruneSocialMediaExportsCommand extends Command
{
    protected $signature = 'social-media:prune-exports {--days=30}';

    protected $description = 'Delete expired social media PDF exports and their private storage objects.';

    public function handle(StoragePort $storage): int
    {
        $cutoff = now()->subDays(max(1, (int) $this->option('days')));
        $pruned = 0;

        SocialMediaExportEloquentModel::query()
            ->whereIn('status', ['completed', 'failed'])
            ->where(function ($query) use ($cutoff): void {
                $query->where('created_at', '<', $cutoff)
                    ->orWhere('expires_at', '<', now());
            })
            ->chunkById(100, function ($exports) use ($storage, &$pruned): void {
                foreach ($exports as $export) {
                    try {
                        if ($export->path === null || $storage->delete($export->path)) {
                            $export->delete();
                            $pruned++;
                        }
                    } catch (Throwable $exception) {
                        Log::warning('social_media.export.prune_failed', [
                            'uuid' => $export->uuid,
                            'error' => $exception::class,
                        ]);
                    }
                }
            });

        $this->info("Pruned {$pruned} social media export(s).");

        return self::SUCCESS;
    }
}
