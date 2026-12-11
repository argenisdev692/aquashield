<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Support\TemplateFileStorage;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\HtmlPdfPort;

/** Fills an HTML template the user may see and hands back the PDF. */
final readonly class RenderTemplatePdfAction
{
    public function __construct(
        private TemplateFileStorage $files,
        private HtmlPdfPort $renderer,
        private AuditPort $audit,
    ) {}

    /**
     * @param array<string, string> $variables by name, without `${}`
     * @return array{filename: string, pdf: string}
     */
    public function execute(TemplateKind $kind, string $uuid, array $variables, User $actor): array
    {
        $template = $kind->findFor($actor, $uuid);
        $path = $template->path();

        if (pathinfo($path, PATHINFO_EXTENSION) !== 'html') {
            throw ValidationException::withMessages(['file' => 'Only an HTML template can be turned into a PDF.']);
        }

        $pdf = $this->renderer->render($this->files->contents($path), $variables);

        // The values are client data: the entry records only that a PDF was made.
        $this->audit->log($kind->auditEvent('rendered'), $template, [], $actor, 'document-templates');

        return ['filename' => pathinfo($path, PATHINFO_FILENAME).'.pdf', 'pdf' => $pdf];
    }
}
