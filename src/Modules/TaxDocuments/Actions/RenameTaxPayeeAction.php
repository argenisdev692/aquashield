<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Models\TaxPayee;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\TransactionPort;

/**
 * A rename is recorded without the name, which for an individual is personal data.
 * The company's name is read from its own record, so it is never renamed here.
 */
final readonly class RenameTaxPayeeAction
{
    public function __construct(private TransactionPort $transaction, private AuditPort $audit) {}

    /** @throws ValidationException */
    public function execute(TaxPayee $payee, string $displayName, User $actor): TaxPayee
    {
        if ($payee->kind === PayeeKind::Company) {
            throw ValidationException::withMessages(['display_name' => 'The company name comes from the company data. Change it there.']);
        }

        return $this->transaction->run(function () use ($payee, $displayName, $actor): TaxPayee {
            $payee->update(['display_name' => $displayName]);

            if ($payee->wasChanged('display_name')) {
                $this->audit->log('tax_payee_renamed', $payee, ['fields' => ['display_name']], $actor, 'tax-documents');
            }

            return $payee;
        });
    }
}
