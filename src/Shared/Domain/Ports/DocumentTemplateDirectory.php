<?php

declare(strict_types=1);

namespace Shared\Domain\Ports;

/** The HTML templates a claim document is filled from, seen from another module. */
interface DocumentTemplateDirectory
{
    /** Whether there is a company agreement that can be filled. */
    public function hasCompanyAgreementHtml(): bool;

    /** The company agreement, null when there is no HTML one to fill. */
    public function companyAgreementHtml(): ?string;

    /** Whether the adjuster has an HTML template that can be filled. */
    public function hasAdjusterHtml(string $adjusterUuid): bool;

    /** The HTML of the adjuster's template, null when there is none to fill. */
    public function adjusterHtml(string $adjusterUuid): ?string;
}
