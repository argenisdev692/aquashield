<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Models\ScopeSheetZone;
use Modules\ScopeSheets\Support\ScopeSheetPhotoStorage;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;
use Shared\Domain\Ports\AuditPort;

/** Removes a scope sheet for good, with its photos and its PDF. */
final readonly class DeleteScopeSheetAction
{
    public function __construct(
        private ScopeSheetWorkspace $workspace,
        private ScopeSheetPhotoStorage $storage,
        private AuditPort $audit,
    ) {}

    public function execute(User $actor, string $claimUuid): void
    {
        $claimId = $this->workspace->claim($actor, $claimUuid)->id;

        $paths = DB::transaction(function () use ($claimId, $actor): array {
            $sheet = ScopeSheet::query()->where('claim_id', $claimId)->lockForUpdate()->firstOrFail();
            $sheet->load(['presentationPhotos', 'zones.photos', 'export']);

            $paths = array_values(array_filter([
                ...$sheet->presentationPhotos->pluck('photo_path')->all(),
                ...$sheet->zones->flatMap(static fn (ScopeSheetZone $zone) => $zone->photos->pluck('photo_path'))->all(),
                $sheet->export?->full_pdf_path,
            ]));

            $this->audit->log('scope_sheet.deleted', $sheet, ['photos' => count($paths)], $actor, 'scope_sheet');
            // The rows below the sheet go with it (database cascade).
            $sheet->delete();

            return $paths;
        });

        $this->storage->forget($paths);
    }
}
