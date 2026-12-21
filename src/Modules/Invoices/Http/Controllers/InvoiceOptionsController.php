<?php

declare(strict_types=1);

namespace Modules\Invoices\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Invoices\Queries\InvoiceClaimOptionsQuery;

/**
 * The claim picker of the invoice form, under the invoice permissions, so
 * whoever bills needs no access to the claim screens.
 */
final readonly class InvoiceOptionsController
{
    public function claims(Request $request, InvoiceClaimOptionsQuery $claims): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $term = $request->query('search');

        return response()->json($claims->search($actor, is_string($term) ? mb_substr($term, 0, 150) : null));
    }
}
