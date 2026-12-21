<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Adapters;

use Illuminate\Contracts\Container\Container;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Models\ScopeSheetPresentation;
use Modules\ScopeSheets\Models\ScopeSheetZone;
use Modules\ScopeSheets\Support\ScopeSheetPhotoStorage;
use Shared\Domain\Ports\ScopeSheetDirectory;
use Shared\Domain\ValueObjects\ScopeSheetOverview;

/** `ScopeSheetDirectory` for the claim screen and the estimates. */
final readonly class ScopeSheetDirectoryAdapter implements ScopeSheetDirectory
{
    /** What the claim screen lays out. */
    private const int PHOTO_LIMIT = 24;

    public function __construct(private Container $container) {}

    public function revision(int $claimId): ?int
    {
        $revision = ScopeSheet::query()->where('claim_id', $claimId)->value('revision');

        return is_numeric($revision) ? (int) $revision : null;
    }

    public function registeredAmong(array $claimIds): array
    {
        if ($claimIds === []) {
            return [];
        }

        return array_values(ScopeSheet::query()
            ->whereIn('claim_id', $claimIds)
            ->whereHas('export')
            ->pluck('claim_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
    }

    public function overview(int $claimId): ?ScopeSheetOverview
    {
        $sheet = ScopeSheet::query()->where('claim_id', $claimId)->first()?->loadContents();

        if ($sheet === null) {
            return null;
        }

        $front = $sheet->presentationPhotos->first(
            static fn (ScopeSheetPresentation $photo): bool => $photo->photo_type->value === 'front_house',
        );
        $damage = $sheet->zones
            ->flatMap(static fn (ScopeSheetZone $area) => $area->photos->pluck('photo_path'))
            ->take(self::PHOTO_LIMIT);
        // The private store is resolved only when there is a photo to link, so a
        // claim opens on an install that has not configured it yet.
        $url = $front === null && $damage->isEmpty()
            ? null
            : $this->container->make(ScopeSheetPhotoStorage::class)->linksFor($sheet);

        return new ScopeSheetOverview(
            frontPhotoUrl: $front === null || $url === null ? null : $url($front->photo_path),
            damagePhotoUrls: $url === null ? [] : array_values($damage->map($url)->all()),
            registeredAt: $sheet->export?->updated_at?->toIso8601String(),
        );
    }
}
