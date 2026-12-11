<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Exports;

use App\Models\User;
use Modules\EsxFiles\Models\EsxFile;
use Modules\EsxFiles\Queries\EsxFileBuilder;
use Shared\Support\SpreadsheetCell;

/** Row to column map of the ESX exports. Streaming and rendering stay behind `ExportPort`. */
final readonly class EsxFileExportTransformer
{
    private const int CHUNK = 500;

    public function __construct(private User $actor) {}

    /** @return list<string> */
    public function headers(): array
    {
        return ['Name', 'Size (MB)', 'Uploaded by', 'Public adjusters', 'Created at', 'Updated at'];
    }

    /**
     * Chunked, with the relations loaded once per chunk.
     *
     * @return iterable<int, array<string, string|int|float>>
     */
    public function rows(EsxFileBuilder $query): iterable
    {
        /** @var EsxFile $file */
        foreach ($query->lazy(self::CHUNK) as $file) {
            yield [
                'name' => SpreadsheetCell::sanitise($file->file_name),
                'size_mb' => round($file->file_size / 1_048_576, 2),
                'uploaded_by' => SpreadsheetCell::sanitise($file->uploader?->name),
                // The same rule as the list: a reader does not learn who else has a file.
                'public_adjusters' => SpreadsheetCell::sanitise(
                    $file->assigneesVisibleTo($this->actor) ? $file->assignees->map->name->implode(', ') : null,
                ),
                'created_at' => SpreadsheetCell::sanitise($file->created_at),
                'updated_at' => SpreadsheetCell::sanitise($file->updated_at),
            ];
        }
    }
}
