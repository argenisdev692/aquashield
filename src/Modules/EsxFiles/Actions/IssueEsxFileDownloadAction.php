<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Actions;

use App\Models\User;
use Modules\EsxFiles\Data\EsxFileLinkData;
use Modules\EsxFiles\Models\EsxFile;
use Modules\EsxFiles\Support\EsxFileStorage;
use Shared\Domain\Ports\AuditPort;

/** Signs a link to an active estimate and records who asked for it. */
final readonly class IssueEsxFileDownloadAction
{
    public function __construct(
        private EsxFileStorage $files,
        private AuditPort $audit,
    ) {}

    public function execute(User $actor, string $uuid): EsxFileLinkData
    {
        $file = EsxFile::query()->findVisibleTo($actor, $uuid);
        $link = $this->files->link($file->file_path, $file->file_name);

        // The signed URL is a credential: it is never part of the entry.
        $this->audit->log('esx_file.downloaded', $file, [], $actor, 'esx-files');

        return $link;
    }
}
