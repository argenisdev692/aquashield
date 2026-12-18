<?php

declare(strict_types=1);

namespace Modules\Claims\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Claims\Actions\AssignPublicAdjusterAction;
use Modules\Claims\Data\ClaimDetailData;
use Modules\Claims\Http\Requests\AssignPublicAdjusterRequest;
use Modules\Claims\Models\Claim;

/** Sanctum JSON surface of a claim's public adjuster. */
final readonly class ClaimPublicAdjusterController
{
    #[PathParameter('uuid', description: 'Claim UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Only a claim manager assigns an adjuster', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function assign(AssignPublicAdjusterRequest $request, AssignPublicAdjusterAction $assign, string $uuid): JsonResponse
    {
        $claim = $assign->execute($uuid, (string) $request->validated('public_adjuster_uuid'), $this->actor($request));

        return response()->json(ClaimDetailData::fromModel(
            Claim::query()->withDetailRelations()->findOrFail($claim->id),
        ));
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }
}
