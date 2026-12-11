<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Http\Controllers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Response as InertiaResponse;
use Modules\TaxDocuments\Actions\DeleteW9DraftAction;
use Modules\TaxDocuments\Actions\SaveW9DraftAction;
use Modules\TaxDocuments\Actions\SignW9Action;
use Modules\TaxDocuments\Data\TaxPayeeData;
use Modules\TaxDocuments\Data\W9CertificationData;
use Modules\TaxDocuments\Data\W9FormData;
use Modules\TaxDocuments\Enums\W9Status;
use Modules\TaxDocuments\Http\Requests\SignW9Request;
use Modules\TaxDocuments\Http\Requests\UploadSignedW9Request;
use Modules\TaxDocuments\Http\Requests\W9DraftRequest;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Form;

/**
 * The W-9 screens. The JSON twin is `Api\W9FormController`; the PDF route is
 * served by that one, because it answers a file either way.
 */
final readonly class W9FormController
{
    /** A new version starts from the signed one, so the form arrives filled. */
    public function create(string $uuid): InertiaResponse|RedirectResponse
    {
        $payee = TaxPayee::query()->with('currentForm:'.W9Form::DATA_COLUMNS)->where('uuid', $uuid)->firstOrFail();
        $draft = $payee->forms()->where('status', W9Status::Draft->value)->first(['uuid']);

        // One draft per payee: carry on with it instead of showing a form that will be refused.
        if ($draft !== null) {
            return to_route('tax-documents.w9-forms.edit', ['uuid' => $draft->uuid])
                ->with('status', 'This payee already has a draft. Continue it here.');
        }

        return inertia('TaxDocuments/Create', ['payee' => TaxPayeeData::fromModel($payee)]);
    }

    /** @throws ValidationException */
    public function store(W9DraftRequest $request, SaveW9DraftAction $save, string $uuid): RedirectResponse
    {
        $payee = TaxPayee::query()->where('uuid', $uuid)->firstOrFail();
        $save->create($payee, $request->validated(), $this->actor($request));

        return to_route('tax-documents.show', ['uuid' => $payee->uuid])->with('status', 'Draft created.');
    }

    /** @throws AuthorizationException */
    public function edit(string $uuid): InertiaResponse
    {
        $form = $this->find($uuid);
        Gate::authorize('update', $form);

        return inertia('TaxDocuments/Edit', [
            'payee' => TaxPayeeData::fromModel($form->payee),
            'form' => W9FormData::fromModel($form),
        ]);
    }

    /** @throws ValidationException */
    public function update(W9DraftRequest $request, SaveW9DraftAction $save, string $uuid): RedirectResponse
    {
        $form = $this->find($uuid);
        Gate::authorize('update', $form);
        $save->update($form, $request->validated(), $this->actor($request));

        return $this->toPayee($form)->with('status', 'Draft saved.');
    }

    /** @throws ValidationException */
    public function destroy(DeleteW9DraftAction $delete, string $uuid): RedirectResponse
    {
        $form = $this->find($uuid);
        Gate::authorize('delete', $form);
        $delete->execute($form);

        return $this->toPayee($form)->with('status', 'Draft deleted.');
    }

    /** What the signer reads and accepts, beside the form they are signing. */
    public function signing(Request $request, string $uuid): InertiaResponse
    {
        $form = $this->find($uuid);
        Gate::authorize('signOnScreen', $form);

        return inertia('TaxDocuments/Sign', [
            'payee' => TaxPayeeData::fromModel($form->payee),
            'form' => W9FormData::fromModel($form),
            'certification' => W9CertificationData::forForm($form),
            'signerName' => $this->actor($request)->name,
        ]);
    }

    /** @throws ValidationException */
    public function sign(SignW9Request $request, SignW9Action $sign, string $uuid): RedirectResponse
    {
        $form = $this->find($uuid);
        Gate::authorize('signOnScreen', $form);
        $sign->electronically(
            $form,
            $request->string('signature_image')->value(),
            $this->actor($request),
            $request->ip(),
            $request->userAgent(),
        );

        return $this->toPayee($form)->with('status', 'The W-9 is signed.');
    }

    /**
     * @throws ModelNotFoundException<W9Form>
     * @throws ValidationException
     */
    public function uploadSignedCopy(UploadSignedW9Request $request, SignW9Action $sign, string $uuid): RedirectResponse
    {
        $form = $this->find($uuid);
        Gate::authorize('fileSignedCopy', $form);

        $scan = $request->file('file');
        abort_unless($scan instanceof UploadedFile, 422);

        $sign->fromScan(
            $form,
            $scan,
            $request->string('signed_by_name')->value(),
            CarbonImmutable::parse($request->string('signed_on')->value(), W9Form::timezone())->startOfDay()->utc(),
            $this->actor($request),
        );

        return $this->toPayee($form)->with('status', 'The signed copy is filed.');
    }

    private function toPayee(W9Form $form): RedirectResponse
    {
        return to_route('tax-documents.show', ['uuid' => $form->payee->uuid]);
    }

    /** With the payee and its signed form, which the screens and the policy read. */
    private function find(string $uuid): W9Form
    {
        return W9Form::query()->with('payee.currentForm:'.W9Form::DATA_COLUMNS)->where('uuid', $uuid)->firstOrFail();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
