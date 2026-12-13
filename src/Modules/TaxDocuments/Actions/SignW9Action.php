<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Actions;

use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Enums\TaxClassification;
use Modules\TaxDocuments\Enums\W9Status;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Certification;
use Modules\TaxDocuments\Models\W9Form;
use Modules\TaxDocuments\Support\SignedW9Vault;
use Modules\TaxDocuments\Support\W9CertificationWording;
use Modules\TaxDocuments\Support\W9Template;
use Shared\Domain\Enums\Permission;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\TransactionPort;
use Throwable;

/**
 * Turns a draft into the signed form in force: the file is stored encrypted, the
 * previous signed version becomes history, and neither can be edited again.
 */
final readonly class SignW9Action
{
    public function __construct(
        private W9Template $template,
        private SignedW9Vault $vault,
        private TransactionPort $transaction,
        private AuditPort $audit,
    ) {}

    /**
     * Signed on screen: the signature is drawn on the official form and the
     * acceptance of its certification is recorded with it. The company certifies
     * for itself alone; a vendor or an individual signs their own paper.
     *
     * @param string $reviewedSha256 `W9Form::contentSha256()` of what the signer was shown
     *
     * @throws AuthorizationException
     * @throws ValidationException when the draft is no longer what was reviewed
     */
    public function electronically(
        W9Form $form,
        string $signatureImage,
        string $reviewedSha256,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
    ): W9Form {
        // Held here too, so no caller can certify for somebody else.
        if (TaxPayee::query()->whereKey($form->tax_payee_id)->value('kind') !== PayeeKind::Company) {
            throw new AuthorizationException('Only the AquaShield form can be signed on screen.');
        }

        $now = CarbonImmutable::now();

        return $this->close(
            $form,
            function (W9Form $draft) use ($signatureImage, $reviewedSha256, $now): string {
                if (! hash_equals($draft->contentSha256(), $reviewedSha256)) {
                    throw ValidationException::withMessages([
                        'draft_sha256' => 'The draft changed after you opened it. Review it and sign again.',
                    ]);
                }

                return $this->template->render($draft, $signatureImage, $now->setTimezone(W9Form::timezone()));
            },
            $actor->name,
            $now,
            $actor,
            'w9_form_signed',
            fn (W9Form $signed) => $this->certify($signed, $actor, $now, $ipAddress, $userAgent),
        );
    }

    /**
     * Signed on paper: the scan is kept as the signed copy. It replaces the form
     * in force, so for the company it takes the right to sign, held here too.
     *
     * @throws AuthorizationException
     */
    public function fromScan(W9Form $form, UploadedFile $scan, string $signedByName, CarbonImmutable $signedOn, User $actor): W9Form
    {
        $isCompany = TaxPayee::query()->whereKey($form->tax_payee_id)->value('kind') === PayeeKind::Company;

        if ($isCompany && ! $actor->can(Permission::SignTaxDocument->value)) {
            throw new AuthorizationException('Only the signer can file the AquaShield form.');
        }

        return $this->close(
            $form,
            static fn (W9Form $draft): string => (string) $scan->get(),
            $signedByName,
            $signedOn,
            $actor,
            'w9_form_signed_copy_uploaded',
        );
    }

    /**
     * Rendering and storing take seconds, so they run before any row is locked.
     * The file is kept only if the draft is still exactly what it was made from.
     *
     * @param Closure(W9Form): string $document the signed PDF of the draft
     * @param (Closure(W9Form): void)|null $record written with the signature, or not at all
     */
    private function close(
        W9Form $form,
        Closure $document,
        string $signedByName,
        CarbonImmutable $signedAt,
        User $actor,
        string $event,
        ?Closure $record = null,
    ): W9Form {
        $source = W9Form::query()->findOrFail($form->id);
        $this->assertReady($source);
        $stored = $this->vault->store($document($source));

        try {
            return $this->transaction->run(function () use ($source, $stored, $signedByName, $signedAt, $actor, $event, $record): W9Form {
                TaxPayee::query()->whereKey($source->tax_payee_id)->lockForUpdate()->firstOrFail(['id']);
                $draft = W9Form::lockDraft($source->id);

                // The raw columns, not `updated_at`: two writes can share a second.
                if ($draft->getAttributes() !== $source->getAttributes()) {
                    throw ValidationException::withMessages(['status' => 'The draft changed while it was being signed. Review it and sign again.']);
                }

                // One by one, so each change passes the model's guard and is logged.
                W9Form::query()
                    ->where('tax_payee_id', $draft->tax_payee_id)
                    ->where('status', W9Status::Signed->value)
                    ->get()
                    ->each(static fn (W9Form $previous): bool => $previous
                        ->forceFill(['status' => W9Status::Superseded, 'superseded_at' => now()])
                        ->save());

                $draft->forceFill([
                    'status' => W9Status::Signed,
                    'signed_at' => $signedAt,
                    'signed_by_name' => $signedByName,
                    'signed_copy_path' => $stored['path'],
                    'signed_copy_sha256' => $stored['sha256'],
                ])->save();

                $this->audit->log($event, $draft, ['version' => $draft->version], $actor, 'tax-documents');

                if ($record !== null) {
                    $record($draft);
                }

                return $draft;
            });
        } catch (Throwable $exception) {
            if (! $this->isRecorded($source, $stored['path'])) {
                $this->vault->forget($stored['path']);
            }

            throw $exception;
        }
    }

    /**
     * Whether the signed form already points at this file. A commit can succeed
     * and its answer still be lost; deleting the file then would leave a signed
     * record with nothing behind it. When that cannot be told, the file stays:
     * an unreferenced encrypted object costs nothing, a missing one cannot be
     * recovered.
     */
    private function isRecorded(W9Form $source, string $path): bool
    {
        try {
            return W9Form::query()->whereKey($source->id)->where('signed_copy_path', $path)->exists();
        } catch (Throwable) {
            return true;
        }
    }

    private function certify(W9Form $form, User $actor, CarbonImmutable $acceptedAt, ?string $ipAddress, ?string $userAgent): void
    {
        $record = W9Certification::query()->create([
            'w9_form_id' => $form->id,
            'user_id' => $actor->id,
            'signer_name' => $actor->name,
            'wording' => W9CertificationWording::text(),
            'wording_sha256' => W9CertificationWording::sha256(),
            'template_sha256' => W9Template::APPROVED_SHA256,
            'document_sha256' => $form->signed_copy_sha256,
            'item_2_struck' => $form->backup_withholding,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 512),
            'accepted_at' => $acceptedAt,
        ]);

        // The address and the browser stay in the record, out of the trail.
        $this->audit->log('w9_certification_accepted', $form, [
            'version' => $form->version,
            'certification' => $record->uuid,
            'wording_sha256' => $record->wording_sha256,
            'template_sha256' => $record->template_sha256,
        ], $actor, 'tax-documents');
    }

    private function assertReady(W9Form $form): void
    {
        if ($form->status !== W9Status::Draft) {
            throw ValidationException::withMessages(['status' => 'Only a draft can be signed.']);
        }

        $required = ['name', 'tax_classification', 'address', 'city', 'state', 'zip_code', 'tin_type', 'tin'];

        if ($form->tax_classification === TaxClassification::Llc) {
            $required[] = 'llc_classification';
        }

        if ($form->tax_classification === TaxClassification::Other) {
            $required[] = 'other_classification';
        }

        $errors = [];

        foreach ($required as $field) {
            if (blank($form->getAttribute($field))) {
                $errors[$field] = "Fill in {$field} before signing.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
