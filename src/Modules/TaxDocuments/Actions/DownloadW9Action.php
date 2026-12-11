<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Actions;

use App\Models\User;
use Modules\TaxDocuments\Enums\W9Status;
use Modules\TaxDocuments\Models\W9Form;
use Modules\TaxDocuments\Support\SignedW9Vault;
use Modules\TaxDocuments\Support\W9Template;
use Shared\Domain\Ports\AuditPort;

/** The completed form: the stored signed copy, or a preview of the draft. Every one is recorded. */
final readonly class DownloadW9Action
{
    public function __construct(private W9Template $template, private SignedW9Vault $vault, private AuditPort $audit) {}

    /** @return array{filename: string, pdf: string} */
    public function execute(W9Form $form, User $actor): array
    {
        $pdf = $form->signed_copy_path !== null
            ? $this->vault->read($form->signed_copy_path, (string) $form->signed_copy_sha256)
            : $this->template->render($form);

        $this->audit->log(
            'w9_form_downloaded',
            $form,
            ['version' => $form->version, 'status' => $form->status->value],
            $actor,
            'tax-documents',
        );

        $state = $form->status === W9Status::Draft ? 'draft' : 'signed';

        return ['filename' => "w-9-v{$form->version}-{$state}.pdf", 'pdf' => $pdf];
    }
}
