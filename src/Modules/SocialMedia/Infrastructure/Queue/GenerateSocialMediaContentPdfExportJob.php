<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Infrastructure\Queue;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\SocialMedia\Application\DTOs\SocialMediaContentFilterData;
use Modules\SocialMedia\Infrastructure\Http\Export\SocialMediaContentExportTransformer;
use Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models\SocialMediaContentEloquentModel;
use Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models\SocialMediaExportEloquentModel;
use Shared\Domain\Ports\StoragePort;
use Shared\Infrastructure\Export\DomPdfExportAdapter;
use Throwable;

/**
 * Renders a filtered social media PDF off-request and stores it privately on
 * R2. The controller returns the export row immediately; the UI polls its
 * status and receives a short-lived signed URL when it completes.
 */
#[Queue('heavy')]
#[Tries(1)]
#[Timeout(300)]
#[UniqueFor(900)]
final class GenerateSocialMediaContentPdfExportJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private readonly string $exportUuid) {}

    public function uniqueId(): string
    {
        return $this->exportUuid;
    }

    /**
     * @return list<WithoutOverlapping>
     */
    public function middleware(): array
    {
        return [
            new WithoutOverlapping(
                'social-media-export:'.$this->exportUuid,
                releaseAfter: 30,
                expiresAfter: 900,
            ),
        ];
    }

    public function handle(StoragePort $storage, DomPdfExportAdapter $pdf): void
    {
        $export = SocialMediaExportEloquentModel::query()->where('uuid', $this->exportUuid)->first();

        if ($export === null || in_array($export->status, ['completed', 'failed'], true)) {
            return;
        }

        $export->update(['status' => 'processing', 'error' => null]);

        try {
            $filters = SocialMediaContentFilterData::from($export->filters ?? []);
            $rows = SocialMediaContentEloquentModel::query()
                ->when($filters->status === 'suspended', fn ($query) => $query->onlyTrashed())
                ->applyFilters($filters)
                ->select([
                    'topic', 'funnel_stage', 'status', 'overall_score_avg',
                    'all_scores_pass', 'created_at', 'deleted_at',
                ])
                ->orderByDesc('created_at')
                ->cursor()
                ->map(SocialMediaContentExportTransformer::transformForPdf(...));

            $bytes = $pdf->contents('exports.pdf.social-media', [
                'title' => 'Social media content export',
                'rows' => $rows,
                'generatedAt' => now()->format('F j, Y H:i'),
            ]);

            $path = 'social-media/exports/'.$export->uuid.'.pdf';
            $storage->put($path, $bytes, 'private');

            $export->update([
                'status' => 'completed',
                'path' => $path,
                'expires_at' => now()->addDays(7),
            ]);
        } catch (Throwable $exception) {
            Log::error('social_media.export.failed', [
                'uuid' => $this->exportUuid,
                'error' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            $export->update([
                'status' => 'failed',
                // Internal exception text stays in the log; the browser gets
                // stable, actionable copy (OWASP A10).
                'error' => 'The export could not be completed. Try again.',
            ]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        SocialMediaExportEloquentModel::query()
            ->where('uuid', $this->exportUuid)
            ->whereNotIn('status', ['completed', 'failed'])
            ->update([
                'status' => 'failed',
                'error' => 'The export did not finish (worker failure). Queue it again.',
            ]);
    }
}
