<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\ContactSupport\Actions\DeleteContactSupportsAction;
use Modules\ContactSupport\Actions\RestoreContactSupportsAction;
use Modules\ContactSupport\Data\ContactSupportCollectionData;
use Modules\ContactSupport\Data\ContactSupportDetailData;
use Modules\ContactSupport\Data\ContactSupportFilterData;
use Modules\ContactSupport\Data\ContactSupportPreviewData;
use Modules\ContactSupport\Data\ContactSupportUnreadData;
use Modules\ContactSupport\Http\Requests\BulkDeleteContactSupportsRequest;
use Modules\ContactSupport\Http\Requests\BulkRestoreContactSupportsRequest;
use Modules\ContactSupport\Http\Requests\MarkContactSupportRequest;
use Modules\ContactSupport\Queries\ContactSupportQuery;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;

/** Inertia transport for the staff inbox. The public intake lives under `Api/`. */
final readonly class ContactSupportInboxController
{
    public function __construct(
        private ContactSupportQuery $query,
        private DeleteContactSupportsAction $delete,
        private RestoreContactSupportsAction $restore,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $filters = ContactSupportFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        return inertia('ContactSupport/Index', [
            'messages' => ContactSupportCollectionData::fromPaginator($this->query->paginate($filters)),
            'filters' => $filters,
            'canView' => $actor->can(Permission::ViewContactSupport->value),
            'canUpdate' => $actor->can(Permission::UpdateContactSupport->value),
            'canDelete' => $actor->can(Permission::DeleteContactSupport->value),
            'canRestore' => $actor->can(Permission::RestoreContactSupport->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteContactSupport->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreContactSupport->value),
        ]);
    }

    /** Reading a message never marks it: a GET must not change state. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $contactSupport = $this->query->findByUuid($uuid) ?? abort(404);
        $actor = $this->actor($request);
        $deleted = $contactSupport->deleted_at !== null;

        return inertia('ContactSupport/Show', [
            'contact' => ContactSupportDetailData::fromModel($contactSupport),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateContactSupport->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteContactSupport->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreContactSupport->value),
        ]);
    }

    public function unread(): ContactSupportUnreadData
    {
        return new ContactSupportUnreadData(
            count: $this->query->unreadCount(),
            latest: array_values($this->query->latestUnread()->map(ContactSupportPreviewData::fromModel(...))->all()),
        );
    }

    public function markRead(MarkContactSupportRequest $request, string $uuid): RedirectResponse
    {
        $contactSupport = $this->query->findByUuid($uuid);

        if ($contactSupport === null || $contactSupport->trashed()) {
            abort(404);
        }

        $read = $request->boolean('read');
        $contactSupport->forceFill(['readed' => $read])->save();

        return back()->with('status', $read ? 'Message marked as read.' : 'Message marked as unread.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if ($this->delete->execute([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Message deleted.');
    }

    public function restore(string $uuid): RedirectResponse
    {
        if ($this->restore->execute([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Message restored.');
    }

    public function bulkDelete(BulkDeleteContactSupportsRequest $request): RedirectResponse
    {
        $affected = $this->delete->execute(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreContactSupportsRequest $request): RedirectResponse
    {
        $affected = $this->restore->execute(BulkUuidsData::from($request->validated())->uuids);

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
        return $affected.' '.($affected === 1 ? 'message' : 'messages').' '.$verb.'.';
    }
}
