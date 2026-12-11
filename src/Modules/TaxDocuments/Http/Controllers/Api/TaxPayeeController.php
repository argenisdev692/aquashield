<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\TaxDocuments\Actions\CreateTaxPayeeAction;
use Modules\TaxDocuments\Actions\RenameTaxPayeeAction;
use Modules\TaxDocuments\Actions\SaveW9DraftAction;
use Modules\TaxDocuments\Data\TaxPayeeData;
use Modules\TaxDocuments\Data\TaxPayeeFilterData;
use Modules\TaxDocuments\Data\W9FormData;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Http\Requests\StoreTaxPayeeRequest;
use Modules\TaxDocuments\Http\Requests\UpdateTaxPayeeRequest;
use Modules\TaxDocuments\Http\Requests\W9DraftRequest;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Form;
use Shared\Support\Pagination;
use Shared\Support\SearchPattern;

final readonly class TaxPayeeController
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    #[Parameter('query', 'search', type: 'string', description: 'Part of the payee name.')]
    #[Parameter('query', 'kind', type: 'string', description: 'company, individual or vendor.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: Pagination::DEFAULT_PER_PAGE, description: 'Rows per page (1-100).')]
    public function index(TaxPayeeFilterData $filters): JsonResponse
    {
        $page = TaxPayee::query()
            ->with('currentForm:'.W9Form::DATA_COLUMNS)
            ->when($filters->search, static fn (Builder $query, string $search) => SearchPattern::apply($query, 'display_name', $search))
            ->when($filters->kind, static fn (Builder $query, PayeeKind $kind) => $query->where('kind', $kind))
            ->orderBy('display_name')
            ->orderBy('id')
            ->paginate($filters->perPage, page: $filters->page);

        return response()->json([
            'data' => $page->getCollection()->map(static fn (TaxPayee $payee): TaxPayeeData => TaxPayeeData::fromModel($payee))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function store(StoreTaxPayeeRequest $request, CreateTaxPayeeAction $create): JsonResponse
    {
        $payee = $create->execute(
            PayeeKind::from($request->string('kind')->value()),
            $request->validated('display_name'),
            $request->validated('user_uuid'),
        );

        return response()->json(['data' => TaxPayeeData::fromModel($payee)], 201);
    }

    /**
     * @throws AuthorizationException
     * @throws ModelNotFoundException<TaxPayee>
     */
    public function show(string $uuid): JsonResponse
    {
        return response()->json(['data' => TaxPayeeData::fromModel($this->find($uuid), withHistory: true)]);
    }

    /**
     * @throws ModelNotFoundException<TaxPayee>
     */
    public function update(UpdateTaxPayeeRequest $request, RenameTaxPayeeAction $rename, string $uuid): JsonResponse
    {
        $payee = $rename->execute($this->find($uuid), $request->string('display_name')->value(), $this->actor($request));

        return response()->json(['data' => TaxPayeeData::fromModel($payee)]);
    }

    /**
     * Starts the next version of this payee's W-9.
     *
     * @throws ModelNotFoundException<TaxPayee>
     */
    public function storeForm(W9DraftRequest $request, SaveW9DraftAction $save, string $uuid): JsonResponse
    {
        $form = $save->create($this->find($uuid), $request->validated(), $this->actor($request));

        return response()->json(['data' => W9FormData::fromModel($form)], 201);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function find(string $uuid): TaxPayee
    {
        return TaxPayee::query()->with('currentForm:'.W9Form::DATA_COLUMNS)->where('uuid', $uuid)->firstOrFail();
    }
}
