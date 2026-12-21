<?php

declare(strict_types=1);

namespace Modules\Estimates\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Estimates\Data\EstimateProductOptionData;
use Modules\Estimates\Queries\EstimateClaimOptionsQuery;
use Modules\Products\Models\Product;

/**
 * The two pickers of the estimate form, under the estimate permissions, so
 * whoever writes estimates needs no access to the claim or price list screens.
 */
final readonly class EstimateOptionsController
{
    private const int LIMIT = 20;

    public function claims(Request $request, EstimateClaimOptionsQuery $claims): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return response()->json($claims->search($actor, $this->term($request)));
    }

    public function products(Request $request): JsonResponse
    {
        $products = Product::query()
            ->search($this->term($request))
            ->orderBy('product_name')
            ->limit(self::LIMIT)
            ->get();

        return response()->json($products->map(EstimateProductOptionData::fromModel(...))->values());
    }

    private function term(Request $request): ?string
    {
        $term = $request->query('search');

        return is_string($term) ? mb_substr($term, 0, 150) : null;
    }
}
