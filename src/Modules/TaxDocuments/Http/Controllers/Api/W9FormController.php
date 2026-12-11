<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Http\Controllers\Api;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\TaxDocuments\Actions\DeleteW9DraftAction;
use Modules\TaxDocuments\Actions\DownloadW9Action;
use Modules\TaxDocuments\Actions\SaveW9DraftAction;
use Modules\TaxDocuments\Actions\SignW9Action;
use Modules\TaxDocuments\Data\W9CertificationData;
use Modules\TaxDocuments\Data\W9FormData;
use Modules\TaxDocuments\Http\Requests\SignW9Request;
use Modules\TaxDocuments\Http\Requests\UploadSignedW9Request;
use Modules\TaxDocuments\Http\Requests\W9DraftRequest;
use Modules\TaxDocuments\Models\W9Form;

final readonly class W9FormController
{
    /**
     * @throws ModelNotFoundException<W9Form>
     */
    public function show(string $uuid): JsonResponse
    {
        $form = $this->find($uuid);
        Gate::authorize('view', $form);

        return $this->json($form);
    }

    /**
     * @throws ModelNotFoundException<W9Form>
     * @throws ValidationException
     */
    public function update(W9DraftRequest $request, SaveW9DraftAction $save, string $uuid): JsonResponse
    {
        $form = $this->find($uuid);
        Gate::authorize('update', $form);

        return $this->json($save->update($form, $request->validated(), $this->actor($request)));
    }

    /**
     * @throws ModelNotFoundException<W9Form>
     * @throws ValidationException
     */
    public function destroy(DeleteW9DraftAction $delete, string $uuid): Response
    {
        $form = $this->find($uuid);
        Gate::authorize('delete', $form);
        $delete->execute($form);

        return response()->noContent();
    }

    /**
     * What a signer must read and accept before signing on screen.
     *
     * @throws ModelNotFoundException<W9Form>
     */
    public function certification(string $uuid): JsonResponse
    {
        $form = $this->find($uuid);
        Gate::authorize('signOnScreen', $form);

        return response()->json(['data' => W9CertificationData::forForm($form)]);
    }

    /**
     * @throws ModelNotFoundException<W9Form>
     * @throws ValidationException
     */
    public function sign(SignW9Request $request, SignW9Action $sign, string $uuid): JsonResponse
    {
        $form = $this->find($uuid);
        Gate::authorize('signOnScreen', $form);

        return $this->json($sign->electronically(
            $form,
            $request->string('signature_image')->value(),
            $this->actor($request),
            $request->ip(),
            $request->userAgent(),
        ));
    }

    /**
     * @throws ModelNotFoundException<W9Form>
     * @throws ValidationException
     */
    public function uploadSignedCopy(UploadSignedW9Request $request, SignW9Action $sign, string $uuid): JsonResponse
    {
        $form = $this->find($uuid);
        Gate::authorize('fileSignedCopy', $form);

        $scan = $request->file('file');
        abort_unless($scan instanceof UploadedFile, 422);

        return $this->json($sign->fromScan(
            $form,
            $scan,
            $request->string('signed_by_name')->value(),
            CarbonImmutable::parse($request->string('signed_on')->value(), W9Form::timezone())->startOfDay()->utc(),
            $this->actor($request),
        ));
    }

    /**
     * The completed form. It prints the full number, so it is never cached.
     *
     * @throws ModelNotFoundException<W9Form>
     */
    public function pdf(Request $request, DownloadW9Action $download, string $uuid): Response
    {
        $form = $this->find($uuid);
        Gate::authorize('download', $form);
        $document = $download->execute($form, $this->actor($request));

        return new Response($document['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$document['filename'].'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function find(string $uuid): W9Form
    {
        return W9Form::query()->with('payee:id,kind')->where('uuid', $uuid)->firstOrFail();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function json(W9Form $form): JsonResponse
    {
        return response()->json(['data' => W9FormData::fromModel($form)]);
    }
}
