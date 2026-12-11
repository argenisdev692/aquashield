<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Response as InertiaResponse;
use Modules\TaxDocuments\Actions\CreateTaxPayeeAction;
use Modules\TaxDocuments\Actions\RenameTaxPayeeAction;
use Modules\TaxDocuments\Data\TaxPayeeCollectionData;
use Modules\TaxDocuments\Data\TaxPayeeData;
use Modules\TaxDocuments\Data\TaxPayeeFilterData;
use Modules\TaxDocuments\Data\W9FormAbilitiesData;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Enums\W9Status;
use Modules\TaxDocuments\Http\Requests\StoreTaxPayeeRequest;
use Modules\TaxDocuments\Http\Requests\UpdateTaxPayeeRequest;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Form;
use Shared\Domain\Enums\Permission;

/**
 * The payee screens. The JSON twin is `Api\TaxPayeeController`; both run the
 * same actions, so a rule lives in one place.
 */
final readonly class TaxPayeeController
{
    /** @throws ValidationException */
    public function index(Request $request): InertiaResponse
    {
        $actor = $this->actor($request);
        $filters = TaxPayeeFilterData::validateAndCreate(self::filterInput($request));

        $page = TaxPayee::query()
            ->with('currentForm:'.W9Form::DATA_COLUMNS)
            ->matching($filters)
            ->orderBy('display_name')
            ->orderBy('id')
            ->paginate($filters->perPage, page: $filters->page);

        return inertia('TaxDocuments/Index', [
            'payees' => TaxPayeeCollectionData::fromPaginator($page),
            'filters' => $filters,
            // AquaShield is one payee; a second row would only be refused.
            'companyPayeeExists' => TaxPayee::query()->where('kind', PayeeKind::Company)->exists(),
            'canCreate' => $actor->can(Permission::CreateTaxDocument->value),
            'canView' => $actor->can(Permission::ViewTaxDocument->value),
        ]);
    }

    public function show(Request $request, string $uuid): InertiaResponse
    {
        $actor = $this->actor($request);
        $payee = TaxPayee::query()->with('currentForm:'.W9Form::DATA_COLUMNS)->where('uuid', $uuid)->firstOrFail();
        $forms = $payee->forms()->orderByDesc('version')->get();
        // The policy reads the payee's kind; it is already in hand. The versions
        // are set too, so the history below is not read a second time.
        $forms->each(static fn (W9Form $form) => $form->setRelation('payee', $payee));
        $payee->setRelation('forms', $forms);

        return inertia('TaxDocuments/Show', [
            'payee' => TaxPayeeData::fromModel($payee, withHistory: true),
            'abilities' => $forms->map(static fn (W9Form $form): W9FormAbilitiesData => W9FormAbilitiesData::forForm($actor, $form))->values()->all(),
            'canCreateDraft' => $actor->can(Permission::CreateTaxDocument->value)
                && ! $forms->contains(static fn (W9Form $form): bool => $form->status === W9Status::Draft),
            // The company's name is read from its own record, so it has no rename.
            'formTimezone' => W9Form::timezone(),
            'canRename' => $payee->kind !== PayeeKind::Company && $actor->can(Permission::UpdateTaxDocument->value),
        ]);
    }

    /** @throws ValidationException */
    public function store(StoreTaxPayeeRequest $request, CreateTaxPayeeAction $create): RedirectResponse
    {
        $payee = $create->execute(
            PayeeKind::from($request->string('kind')->value()),
            $request->validated('display_name'),
            $request->validated('user_uuid'),
        );

        return to_route('tax-documents.show', ['uuid' => $payee->uuid])->with('status', 'Payee added.');
    }

    public function update(UpdateTaxPayeeRequest $request, RenameTaxPayeeAction $rename, string $uuid): RedirectResponse
    {
        $payee = TaxPayee::query()->where('uuid', $uuid)->firstOrFail();
        $rename->execute($payee, $request->string('display_name')->value(), $this->actor($request));

        return back()->with('status', 'Payee renamed.');
    }

    /**
     * The list contract reads `search`, `kind`, `page` and `per_page`; the table
     * kit writes `kind` as `filter[kind]`. Both spellings reach the same field.
     *
     * @return array<string, mixed>
     */
    private static function filterInput(Request $request): array
    {
        $filter = $request->query('filter');
        $nested = is_array($filter) ? $filter : [];

        return array_filter([
            'search' => $request->query('search'),
            'kind' => $nested['kind'] ?? $request->query('kind'),
            'page' => $request->query('page'),
            'per_page' => $request->query('per_page'),
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
