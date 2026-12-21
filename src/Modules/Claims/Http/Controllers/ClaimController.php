<?php

declare(strict_types=1);

namespace Modules\Claims\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\Claims\Actions\RestoreClaimsAction;
use Modules\Claims\Actions\SaveClaimAction;
use Modules\Claims\Data\ClaimCollectionData;
use Modules\Claims\Data\ClaimDetailData;
use Modules\Claims\Data\ClaimFilterData;
use Modules\Claims\Http\Requests\BulkDeleteClaimsRequest;
use Modules\Claims\Http\Requests\BulkRestoreClaimsRequest;
use Modules\Claims\Http\Requests\StoreClaimRequest;
use Modules\Claims\Http\Requests\UpdateClaimRequest;
use Modules\Claims\Models\Claim;
use Modules\Claims\Queries\CatalogOptionsQuery;
use Modules\Claims\Support\ClaimAccess;
use Modules\Claims\Support\ClaimCompanies;
use Modules\ClaimStatuses\Models\ClaimStatus;
use Modules\TypeDamages\Models\TypeDamage;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\SelectOptionData;
use Shared\Domain\Enums\Permission;
use Shared\Domain\Ports\EstimateDirectory;
use Shared\Domain\Ports\InvoiceDirectory;
use Shared\Domain\Ports\ScopeSheetDirectory;

final readonly class ClaimController
{
    /** The insurer filter is one searchable list, sent whole. */
    private const int INSURER_LIMIT = 500;

    public function index(Request $request, CatalogOptionsQuery $catalogs, ClaimCompanies $companies): InertiaResponse
    {
        $actor = $this->actor($request);
        $filters = ClaimFilterData::forTableQuery($request->query());

        $page = Claim::query()
            ->visibleTo($actor)
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('Claims/Index', [
            'claims' => ClaimCollectionData::fromPaginator($page),
            'filters' => $filters,
            // Sent with the page: whoever may list claims may filter them.
            'statusOptions' => SelectOptionData::listOf($catalogs->options(ClaimStatus::class)),
            'damageTypeOptions' => SelectOptionData::listOf($catalogs->options(TypeDamage::class)),
            'insuranceCompanyOptions' => SelectOptionData::listOf(
                $companies->all()['insurance_company']->options(null, self::INSURER_LIMIT),
            ),
            'canCreate' => $actor->can(Permission::CreateClaim->value),
            'canView' => $actor->can(Permission::ViewClaim->value),
            'canUpdate' => $actor->can(Permission::UpdateClaim->value),
            'canDelete' => $actor->can(Permission::DeleteClaim->value),
            'canRestore' => $actor->can(Permission::RestoreClaim->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteClaim->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreClaim->value),
            'canExport' => $actor->can(Permission::ExportClaim->value),
        ]);
    }

    /** The pickers load from `claims.options` as the user types. */
    public function create(Request $request): InertiaResponse
    {
        return inertia('Claims/Create', [
            'canAssign' => ClaimAccess::managesAll($this->actor($request)),
            // Browser key of the address search. Public by design.
            'googleMapsApiKey' => (string) config('services.google.maps_key', ''),
        ]);
    }

    /** Includes deleted claims: the screen offers to restore them. */
    public function show(Request $request, ScopeSheetDirectory $scopeSheets, EstimateDirectory $estimates, InvoiceDirectory $invoices, string $uuid): InertiaResponse
    {
        $actor = $this->actor($request);
        $claim = ClaimAccess::find($actor, $uuid, withTrashed: true);
        $deleted = $claim->deleted_at !== null;
        $canViewScopeSheet = ! $deleted && $actor->can(Permission::ViewScopeSheet->value);
        $scopeSheet = $canViewScopeSheet ? $scopeSheets->overview($claim->id) : null;
        $canViewEstimates = ! $deleted && $actor->can(Permission::ViewAnyEstimate->value);
        $canCreateEstimate = ! $deleted && $actor->can(Permission::CreateEstimate->value);
        $canCreateInvoice = ! $deleted && $actor->can(Permission::CreateInvoice->value);
        // Read once: the list shows them, and an approved one is what makes an invoice possible.
        $claimEstimates = $canViewEstimates || $canCreateInvoice ? $estimates->forClaim($claim->id) : null;
        $claimInvoices = ! $deleted && $actor->can(Permission::ViewAnyInvoice->value) ? $invoices->forClaim($claim->id) : null;

        return inertia('Claims/Show', [
            'claim' => $this->detail($claim),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateClaim->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteClaim->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreClaim->value),
            'canAssignPublicAdjuster' => ! $deleted && $actor->can(Permission::UpdateClaim->value) && ClaimAccess::managesAll($actor),
            'canViewScopeSheet' => $canViewScopeSheet,
            'propertyPhotoUrl' => $scopeSheet?->frontPhotoUrl,
            'scopeSheetPhotos' => $scopeSheet === null ? [] : $scopeSheet->damagePhotoUrls,
            'scopeSheetRegisteredAt' => $scopeSheet?->registeredAt,
            // Null when this person may not list estimates.
            'estimateCount' => $canViewEstimates ? $claimEstimates?->count : null,
            'latestEstimateUuid' => $canViewEstimates ? $claimEstimates?->latestUuid : null,
            'estimateApproved' => $canViewEstimates && $claimEstimates?->approved === true,
            'canCreateEstimate' => $canCreateEstimate,
            // An estimate is opened only once the scope sheet is registered.
            'estimateReady' => $canCreateEstimate && $scopeSheets->registeredAmong([$claim->id]) !== [],
            // Null when this person may not list invoices.
            'invoiceCount' => $claimInvoices?->count,
            'latestInvoiceUuid' => $claimInvoices?->latestUuid,
            'invoiceIssued' => $claimInvoices !== null && $claimInvoices->issued,
            'canCreateInvoice' => $canCreateInvoice,
            // Only an approved estimate is invoiced (CreateInvoiceAction).
            'invoiceReady' => $canCreateInvoice && $claimEstimates?->approved === true,
        ]);
    }

    public function edit(Request $request, string $uuid): InertiaResponse
    {
        $actor = $this->actor($request);

        return inertia('Claims/Edit', [
            'claim' => $this->detail(ClaimAccess::find($actor, $uuid)),
            'canAssign' => ClaimAccess::managesAll($actor),
        ]);
    }

    public function store(StoreClaimRequest $request, SaveClaimAction $save): RedirectResponse
    {
        $claim = $save->execute($request->validated(), $this->actor($request));

        return to_route('claims.show', ['uuid' => $claim->uuid])->with('status', 'Claim created.');
    }

    public function update(UpdateClaimRequest $request, SaveClaimAction $save, string $uuid): RedirectResponse
    {
        $save->execute(
            $request->safe()->except('updated_at'),
            $this->actor($request),
            $uuid,
            $request->validated('updated_at'),
        );

        return to_route('claims.show', ['uuid' => $uuid])->with('status', 'Claim updated.');
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        $actor = $this->actor($request);
        ClaimAccess::find($actor, $uuid);

        if (Claim::query()->visibleTo($actor)->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Claim deleted.');
    }

    public function restore(Request $request, RestoreClaimsAction $restore, string $uuid): RedirectResponse
    {
        $actor = $this->actor($request);
        ClaimAccess::find($actor, $uuid, withTrashed: true);

        if ($restore->execute([$uuid], $actor) === 0) {
            abort(404);
        }

        return back()->with('status', 'Claim restored.');
    }

    public function bulkDelete(BulkDeleteClaimsRequest $request): RedirectResponse
    {
        $affected = Claim::query()
            ->visibleTo($this->actor($request))
            ->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreClaimsRequest $request, RestoreClaimsAction $restore): RedirectResponse
    {
        $affected = $restore->execute(BulkUuidsData::from($request->validated())->uuids, $this->actor($request));

        return back()->with('status', $this->summary($affected, 'restored'));
    }

    private function detail(Claim $claim): ClaimDetailData
    {
        return ClaimDetailData::fromModel(
            Claim::query()->withTrashed()->withDetailRelations()->findOrFail($claim->id),
        );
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
        return $affected.' '.($affected === 1 ? 'claim' : 'claims').' '.$verb.'.';
    }
}
