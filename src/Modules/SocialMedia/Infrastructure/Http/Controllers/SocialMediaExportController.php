<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Infrastructure\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\SocialMedia\Application\DTOs\SocialMediaContentFilterData;
use Modules\SocialMedia\Application\DTOs\SocialMediaExportData;
use Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models\SocialMediaExportEloquentModel;
use Modules\SocialMedia\Infrastructure\Queue\GenerateSocialMediaContentPdfExportJob;
use Shared\Domain\Ports\StoragePort;
use Throwable;

/**
 * Queued PDF exports. The file is private on R2; the status endpoint returns a
 * short-lived signed URL, generated on demand, never a permanent bucket URL.
 */
final readonly class SocialMediaExportController
{
    public function __construct(private StoragePort $storage) {}

    public function store(Request $request): JsonResponse
    {
        $filters = SocialMediaContentFilterData::validateAndCreate($request);

        $export = SocialMediaExportEloquentModel::query()->create([
            'user_id' => (int) $request->user()->getAuthIdentifier(),
            'status' => 'queued',
            'filters' => $filters->toArray(),
        ]);

        try {
            GenerateSocialMediaContentPdfExportJob::dispatch($export->uuid);
        } catch (Throwable $exception) {
            $export->update([
                'status' => 'failed',
                'error' => 'The export could not be queued.',
            ]);

            throw $exception;
        }

        return response()->json(['data' => $this->toData($export)], 202);
    }

    public function show(string $uuid, Request $request): JsonResponse
    {
        $export = SocialMediaExportEloquentModel::query()
            ->where('uuid', $uuid)
            ->where('user_id', (int) $request->user()->getAuthIdentifier())
            ->firstOrFail();

        return response()->json(['data' => $this->toData($export)]);
    }

    /**
     * Redirect to a freshly signed URL.
     *
     * The sign-on-read in {@see self::show()} returns a URL that expires after
     * 15 minutes. A link rendered from that payload becomes stale while the tab
     * stays open, so the download action resolves a new URL at click time.
     */
    public function download(string $uuid, Request $request): RedirectResponse
    {
        $export = SocialMediaExportEloquentModel::query()
            ->where('uuid', $uuid)
            ->where('user_id', (int) $request->user()->getAuthIdentifier())
            ->firstOrFail();

        abort_unless(
            $export->status === 'completed' && $export->path !== null,
            404,
        );

        try {
            $url = $this->storage->temporaryUrl($export->path, now()->addMinutes(15));
        } catch (Throwable $exception) {
            Log::warning('social_media.export.sign_failed', [
                'uuid' => $export->uuid,
                'error' => $exception::class,
            ]);

            abort(503, 'The export file is temporarily unavailable.');
        }

        return redirect()->away($url);
    }

    private function toData(SocialMediaExportEloquentModel $export): SocialMediaExportData
    {
        $downloadUrl = null;

        if ($export->status === 'completed' && $export->path !== null) {
            try {
                $downloadUrl = $this->storage->temporaryUrl($export->path, now()->addMinutes(15));
            } catch (Throwable $exception) {
                Log::warning('social_media.export.sign_failed', [
                    'uuid' => $export->uuid,
                    'error' => $exception::class,
                ]);
                $downloadUrl = null;
            }
        }

        return new SocialMediaExportData(
            uuid: $export->uuid,
            status: $export->status,
            downloadUrl: $downloadUrl,
            error: $export->error,
            createdAt: $export->created_at?->toIso8601String() ?? '',
            expiresAt: $export->expires_at?->toIso8601String(),
        );
    }
}
