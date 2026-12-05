<?php

declare(strict_types=1);

namespace Modules\EmailData\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\EmailData\Data\EmailDataCollectionData;
use Modules\EmailData\Data\EmailDataDetailData;
use Modules\EmailData\Data\EmailDataFilterData;
use Modules\EmailData\Http\Requests\BulkDeleteEmailDataRequest;
use Modules\EmailData\Http\Requests\BulkRestoreEmailDataRequest;
use Modules\EmailData\Http\Requests\StoreEmailDataRequest;
use Modules\EmailData\Http\Requests\UpdateEmailDataRequest;
use Modules\EmailData\Models\EmailData;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Inertia transport for the email record catalogue. */
final readonly class EmailDataController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = EmailDataFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = EmailData::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('EmailData/Index', [
            'emailRecords' => EmailDataCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateEmailData->value),
            'canView' => $actor->can(Permission::ViewEmailData->value),
            'canUpdate' => $actor->can(Permission::UpdateEmailData->value),
            'canDelete' => $actor->can(Permission::DeleteEmailData->value),
            'canRestore' => $actor->can(Permission::RestoreEmailData->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteEmailData->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreEmailData->value),
        ]);
    }

    /** JSON for the form's while-typing check; the FormRequest stays authoritative. */
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(EmailData::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    public function create(): InertiaResponse
    {
        return inertia('EmailData/Create');
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $emailData = EmailData::query()->withListRelations()->withoutGlobalScope(SoftDeletingScope::class)->where('uuid', $uuid)->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $emailData->deleted_at !== null;

        return inertia('EmailData/Show', [
            'emailRecord' => EmailDataDetailData::fromModel($emailData),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateEmailData->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteEmailData->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreEmailData->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $emailData = EmailData::query()->withListRelations()->where('uuid', $uuid)->firstOrFail();

        return inertia('EmailData/Edit', [
            'emailRecord' => EmailDataDetailData::fromModel($emailData),
        ]);
    }

    public function store(StoreEmailDataRequest $request): RedirectResponse
    {
        $emailData = new EmailData;
        // Server-owned: never mass assignable, never read from the payload.
        $emailData->user_id = (int) $this->actor($request)->id;
        $emailData->saveUnique($request->validated());

        return to_route('email-data.show', ['uuid' => $emailData->uuid])
            ->with('status', 'Email record created.');
    }

    public function update(UpdateEmailDataRequest $request, string $uuid): RedirectResponse
    {
        $emailData = EmailData::query()->where('uuid', $uuid)->firstOrFail();
        $emailData->saveUnique($request->validated());

        return to_route('email-data.show', ['uuid' => $emailData->uuid])
            ->with('status', 'Email record updated.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if (EmailData::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Email record deleted.');
    }

    public function restore(string $uuid): RedirectResponse
    {
        if (EmailData::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Email record restored.');
    }

    public function bulkDelete(BulkDeleteEmailDataRequest $request): RedirectResponse
    {
        $affected = EmailData::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreEmailDataRequest $request): RedirectResponse
    {
        $affected = EmailData::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'restored'));
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }

    private function summary(int $affected, string $verb): string
    {
        return $affected.' '.($affected === 1 ? 'email record' : 'email records').' '.$verb.'.';
    }
}
