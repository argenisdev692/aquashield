<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Adapters;

use App\Models\User;
use Modules\DocumentTemplates\Models\DocumentTemplate;
use Modules\DocumentTemplates\Models\DocumentTemplateAdjuster;
use Modules\DocumentTemplates\Models\TemplateModel;
use Modules\DocumentTemplates\Support\TemplateFileStorage;
use Shared\Domain\Ports\DocumentTemplateDirectory;

/**
 * Templates as other modules see them; bound in `SharedServiceProvider`. The
 * company and each adjuster hold one active template, so there is nothing to
 * choose between.
 */
final readonly class DocumentTemplateDirectoryAdapter implements DocumentTemplateDirectory
{
    public function __construct(private TemplateFileStorage $files) {}

    public function hasCompanyAgreementHtml(): bool
    {
        return $this->companyPath() !== null;
    }

    public function companyAgreementHtml(): ?string
    {
        return $this->contents($this->companyPath());
    }

    public function hasAdjusterHtml(string $adjusterUuid): bool
    {
        return $this->adjusterPath($adjusterUuid) !== null;
    }

    public function adjusterHtml(string $adjusterUuid): ?string
    {
        return $this->contents($this->adjusterPath($adjusterUuid));
    }

    private function companyPath(): ?string
    {
        return $this->htmlPath(DocumentTemplate::query()->first());
    }

    private function adjusterPath(string $adjusterUuid): ?string
    {
        return $this->htmlPath(DocumentTemplateAdjuster::query()
            ->whereIn('public_adjuster_id', User::query()->where('uuid', $adjusterUuid)->select('id'))
            ->first());
    }

    private function htmlPath(?TemplateModel $template): ?string
    {
        $path = $template?->path();

        return $path !== null && pathinfo($path, PATHINFO_EXTENSION) === 'html' ? $path : null;
    }

    private function contents(?string $path): ?string
    {
        return $path === null ? null : $this->files->contents($path);
    }
}
