<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Actions;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Modules\CompanyData\Models\CompanyData;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Models\TaxPayee;
use Shared\Domain\Ports\TransactionPort;

final readonly class CreateTaxPayeeAction
{
    public function __construct(private TransactionPort $transaction) {}

    /** The company's name and link come from its own record, never from input. */
    public function execute(PayeeKind $kind, ?string $displayName, ?string $userUuid): TaxPayee
    {
        $attributes = ['kind' => $kind, 'display_name' => $displayName];

        if ($kind === PayeeKind::Company) {
            $company = CompanyData::current()
                ?? throw ValidationException::withMessages(['kind' => 'Fill in the company data first.']);

            $attributes = ['kind' => $kind, 'display_name' => $company->company_name, 'company_data_id' => $company->id];
        } elseif ($userUuid !== null) {
            $attributes['user_id'] = User::query()->where('uuid', $userUuid)->firstOrFail(['id'])->id;
        }

        try {
            // Its own savepoint when nested: PostgreSQL aborts the whole
            // transaction on a violation, and the caller's must survive it.
            return $this->transaction->run(static fn (): TaxPayee => TaxPayee::query()->create($attributes));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['kind' => 'This payee already exists.']);
        }
    }
}
