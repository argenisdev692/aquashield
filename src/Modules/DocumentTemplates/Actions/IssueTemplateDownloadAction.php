<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Actions;

use App\Models\User;
use Modules\DocumentTemplates\Data\DocumentTemplateLinkData;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Support\TemplateFileStorage;
use Shared\Domain\Ports\AuditPort;

/** Signs a link to an active template's file and records who asked for it. */
final readonly class IssueTemplateDownloadAction
{
    public function __construct(
        private TemplateFileStorage $files,
        private AuditPort $audit,
    ) {}

    public function execute(TemplateKind $kind, string $uuid, User $actor): DocumentTemplateLinkData
    {
        $template = $kind->findFor($actor, $uuid);
        $link = $this->files->link($template->path());

        // The signed URL is a credential: it is never part of the entry.
        $this->audit->log($kind->auditEvent('downloaded'), $template, [], $actor, 'document-templates');

        return $link;
    }
}
