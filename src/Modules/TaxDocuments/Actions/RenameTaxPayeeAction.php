<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Actions;

use App\Models\User;
use Modules\TaxDocuments\Models\TaxPayee;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\TransactionPort;

/** A rename is recorded without the name, which for an individual is personal data. */
final readonly class RenameTaxPayeeAction
{
    public function __construct(private TransactionPort $transaction, private AuditPort $audit) {}

    public function execute(TaxPayee $payee, string $displayName, User $actor): TaxPayee
    {
        return $this->transaction->run(function () use ($payee, $displayName, $actor): TaxPayee {
            $payee->update(['display_name' => $displayName]);

            if ($payee->wasChanged('display_name')) {
                $this->audit->log('tax_payee_renamed', $payee, ['fields' => ['display_name']], $actor, 'tax-documents');
            }

            return $payee;
        });
    }
}
