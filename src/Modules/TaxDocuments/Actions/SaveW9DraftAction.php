<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\TaxDocuments\Enums\TaxClassification;
use Modules\TaxDocuments\Enums\W9Status;
use Modules\TaxDocuments\Http\Requests\W9DraftRequest;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Form;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\TransactionPort;

/**
 * Writes the one draft of a payee. Both paths lock first, so versions cannot collide.
 *
 * @phpstan-import-type W9DraftAttributes from W9DraftRequest
 */
final readonly class SaveW9DraftAction
{
    public function __construct(private TransactionPort $transaction, private AuditPort $audit) {}

    /**
     * A new version starts as a copy of the signed one, number included, so a
     * correction does not need it typed again.
     *
     * @param W9DraftAttributes $attributes validated form fields
     */
    public function create(TaxPayee $payee, array $attributes, User $actor): W9Form
    {
        return $this->transaction->run(function () use ($payee, $attributes, $actor): W9Form {
            TaxPayee::query()->whereKey($payee->id)->lockForUpdate()->firstOrFail(['id']);

            if ($payee->forms()->where('status', W9Status::Draft->value)->exists()) {
                throw ValidationException::withMessages(['payee' => 'This payee already has a draft.']);
            }

            $current = $payee->currentForm()->first();
            $form = new W9Form;

            if ($current !== null) {
                $form->fill($current->only($form->getFillable()));
            }

            $form->fill($attributes);
            $form->forceFill([
                'tax_payee_id' => $payee->id,
                'version' => ((int) $payee->forms()->max('version')) + 1,
                'created_by' => $actor->id,
            ]);

            return $this->save($form);
        });
    }

    /**
     * The trail names the fields that changed, never what they hold: the model's
     * own log leaves out the number, the names and the address.
     *
     * @param W9DraftAttributes $attributes validated form fields
     */
    public function update(W9Form $form, array $attributes, User $actor): W9Form
    {
        return $this->transaction->run(function () use ($form, $attributes, $actor): W9Form {
            $draft = $this->save(W9Form::lockDraft($form->id)->fill($attributes));
            $changed = array_values(array_diff(array_keys($draft->getChanges()), ['updated_at']));

            if ($changed !== []) {
                $this->audit->log('w9_draft_updated', $draft, ['version' => $draft->version, 'fields' => $changed], $actor, 'tax-documents');
            }

            return $draft;
        });
    }

    private function save(W9Form $form): W9Form
    {
        // A code left over from another box would print next to the one now checked.
        if ($form->tax_classification !== TaxClassification::Llc) {
            $form->llc_classification = null;
        }

        if ($form->tax_classification !== TaxClassification::Other) {
            $form->other_classification = null;
        }

        $form->save();

        return $form->refresh();
    }
}
