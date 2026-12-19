<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\DB;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Models\ScopeSheetExport;
use Modules\ScopeSheets\Support\ScopeSheetPdf;
use Modules\ScopeSheets\Support\ScopeSheetPhotoStorage;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\PrivateStoragePort;

/**
 * Prints the scope sheet as it is when the worker reaches it. Unique only while
 * waiting: a change registered during a run queues another one, and the newest
 * revision wins whichever finishes last.
 */
#[Tries(3)]
#[Timeout(300)]
#[Backoff(60)]
#[UniqueFor(900)]
final class GenerateScopeSheetPdfJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** Consumed by `worker-heavy`. */
    public const string QUEUE = 'heavy';

    public function __construct(
        public string $sheetUuid,
        public int $requesterId,
    ) {
        $this->onQueue(self::QUEUE);
    }

    public function uniqueId(): string
    {
        return $this->sheetUuid;
    }

    public function handle(
        ScopeSheetPdf $pdf,
        PrivateStoragePort $storage,
        ScopeSheetPhotoStorage $objects,
        AuditPort $audit,
    ): void {
        $sheet = ScopeSheet::query()->where('uuid', $this->sheetUuid)->first();

        // Deleted before the worker reached it: there is nothing to print.
        if ($sheet === null) {
            return;
        }

        $revision = $sheet->revision;
        $path = 'scope-sheets/'.$sheet->uuid.'/scope-sheet-r'.$revision.'.pdf';
        $storage->put($path, $pdf->render($sheet->loadContents()));

        $obsolete = DB::transaction(function () use ($sheet, $revision, $path, $audit): ?string {
            // Deleted while printing, or a newer print got here first.
            if (ScopeSheet::query()->whereKey($sheet->id)->lockForUpdate()->doesntExist()) {
                return $path;
            }

            $export = ScopeSheetExport::query()->where('scope_sheet_id', $sheet->id)->first();

            if ($export !== null && $export->revision > $revision) {
                return $path;
            }

            $previous = $export?->full_pdf_path;
            $export ??= new ScopeSheetExport;
            $export->scope_sheet_id = $sheet->id;
            $export->full_pdf_path = $path;
            $export->revision = $revision;
            $export->generated_by = $this->requesterId;
            $export->updated_at = now()->toImmutable();
            $export->save();
            $audit->log('scope_sheet.pdf_generated', $sheet, ['revision' => $revision], null, 'scope_sheet');

            return $previous === $path ? null : $previous;
        });

        if ($obsolete !== null) {
            $objects->forget([$obsolete]);
        }
    }

    /** The screen only says the PDF is late, so the failure is put on record. */
    public function failed(): void
    {
        $sheet = ScopeSheet::query()->where('uuid', $this->sheetUuid)->first();

        if ($sheet !== null) {
            app(AuditPort::class)->log('scope_sheet.pdf_failed', $sheet, ['revision' => $sheet->revision], null, 'scope_sheet');
        }
    }
}
