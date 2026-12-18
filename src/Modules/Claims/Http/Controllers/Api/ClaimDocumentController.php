<?php

declare(strict_types=1);

namespace Modules\Claims\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Claims\Actions\IssueClaimDocumentLinkAction;
use Modules\Claims\Actions\RequestClaimAgreementAction;
use Modules\Claims\Data\ClaimDetailData;
use Modules\Claims\Enums\ClaimDocumentKind;
use Modules\Claims\Models\Claim;

/** Sanctum JSON surface of the generated documents of a claim. */
final readonly class ClaimDocumentController
{
    public function __construct(private IssueClaimDocumentLinkAction $link) {}

    #[PathParameter('uuid', description: 'Claim UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No claim or no document yet', type: 'array{message: string}')]
    public function agreement(Request $request, string $uuid): JsonResponse
    {
        return $this->linkTo($request, $uuid, ClaimDocumentKind::Agreement);
    }

    #[PathParameter('uuid', description: 'Claim UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No claim or no document yet', type: 'array{message: string}')]
    public function publicAdjuster(Request $request, string $uuid): JsonResponse
    {
        return $this->linkTo($request, $uuid, ClaimDocumentKind::PublicAdjuster);
    }

    #[PathParameter('uuid', description: 'Claim UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Only a claim manager generates an agreement', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'The claim has its agreement, or there is no template', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function generateAgreement(Request $request, RequestClaimAgreementAction $generate, string $uuid): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $claim = $generate->execute($uuid, $actor);

        return response()->json(ClaimDetailData::fromModel(
            Claim::query()->withDetailRelations()->findOrFail($claim->id),
        ), 202);
    }

    private function linkTo(Request $request, string $uuid, ClaimDocumentKind $kind): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return response()->json($this->link->execute($uuid, $actor, $kind));
    }
}
