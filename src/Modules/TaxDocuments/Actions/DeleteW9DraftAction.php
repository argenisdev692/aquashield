<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Actions;

use Modules\TaxDocuments\Models\W9Form;
use Shared\Domain\Ports\TransactionPort;

/** Deletes a draft. The row is read again under lock: it may have been signed meanwhile. */
final readonly class DeleteW9DraftAction
{
    public function __construct(private TransactionPort $transaction) {}

    public function execute(W9Form $form): void
    {
        $this->transaction->run(static function () use ($form): void {
            W9Form::lockDraft($form->id)->delete();
        });
    }
}
