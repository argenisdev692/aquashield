<?php

declare(strict_types=1);

namespace Modules\Portfolios\Http\Controllers\Api;

use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Modules\Portfolios\Actions\AddPortfolioImagesAction;
use Modules\Portfolios\Actions\RemovePortfolioImageAction;
use Modules\Portfolios\Actions\ReorderPortfolioImagesAction;
use Modules\Portfolios\Data\PortfolioDetailData;
use Modules\Portfolios\Http\Requests\AddPortfolioImagesRequest;
use Modules\Portfolios\Http\Requests\ReorderPortfolioImagesRequest;
use Modules\Portfolios\Models\Portfolio;
use Shared\Domain\Ports\StoragePort;

/** Sanctum JSON surface of a portfolio gallery. Every verb needs `UPDATE_PORTFOLIO`. */
final readonly class PortfolioImageController
{
    public function __construct(private StoragePort $storage) {}

    /** Send `multipart/form-data` with `images[]` (at most 20 in total per portfolio). */
    #[PathParameter('uuid', description: 'Portfolio UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(AddPortfolioImagesRequest $request, AddPortfolioImagesAction $add, string $uuid): JsonResponse
    {
        $add->execute($uuid, $request->uploadedImages());

        return response()->json($this->detail($uuid), 201);
    }

    /** The body lists every image uuid of the portfolio exactly once, in the new order. */
    #[PathParameter('uuid', description: 'Portfolio UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function reorder(ReorderPortfolioImagesRequest $request, ReorderPortfolioImagesAction $reorder, string $uuid): JsonResponse
    {
        $reorder->execute($uuid, $request->order());

        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Portfolio UUID.', type: 'string', format: 'uuid')]
    #[PathParameter('imageUuid', description: 'Image UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function destroy(RemovePortfolioImageAction $remove, string $uuid, string $imageUuid): Response
    {
        $remove->execute($uuid, $imageUuid);

        return response()->noContent();
    }

    private function detail(string $uuid): PortfolioDetailData
    {
        return PortfolioDetailData::fromModel(
            Portfolio::query()->withDetailRelations()->where('uuid', $uuid)->firstOrFail(),
            $this->storage,
        );
    }
}
