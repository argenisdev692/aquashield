<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\DocumentTemplates\Data\DocumentTemplateLinkData;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Shared\Domain\Ports\PrivateStoragePort;
use Throwable;

/**
 * The only door between a template file and the object store. Files are private
 * and leave only through a signed link.
 */
final readonly class TemplateFileStorage
{
    private const int LINK_MINUTES = 15;

    private const int NAME_LENGTH = 80;

    public function __construct(private PrivateStoragePort $storage) {}

    /**
     * Streams the upload from disk. The uuid directory makes the key unguessable
     * and unique; the slug keeps a readable name for the download.
     *
     * @return string the object key
     */
    public function store(TemplateKind $kind, UploadedFile $file): string
    {
        $original = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $name = Str::limit(Str::slug($original), self::NAME_LENGTH, '') ?: 'template';
        $extension = strtolower($file->getClientOriginalExtension());

        return $this->storage->putFromPath(
            $kind->slug().'/'.Str::uuid7().'/'.$name.'.'.$extension,
            (string) $file->getRealPath(),
            'private',
        );
    }

    /** The whole file, through a temporary copy that is always removed. */
    public function contents(string $path): string
    {
        $copy = (string) tempnam(sys_get_temp_dir(), 'tpl');

        try {
            $this->storage->copyToLocal($path, $copy);

            return (string) file_get_contents($copy);
        } finally {
            @unlink($copy);
        }
    }

    public function link(string $path): DocumentTemplateLinkData
    {
        $expiresAt = CarbonImmutable::now()->addMinutes(self::LINK_MINUTES);

        return new DocumentTemplateLinkData(
            // As an attachment: an HTML template never opens as a page.
            url: $this->storage->temporaryUrl($path, $expiresAt, basename($path)),
            expiresAt: $expiresAt->toIso8601String(),
        );
    }

    /**
     * Best effort, after the database decided: an orphaned object must not turn
     * a committed write into a false failure.
     */
    public function forget(string $path): void
    {
        try {
            if (! $this->storage->delete($path)) {
                logger()->warning('document_templates.file_delete_failed', ['file' => $path]);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
