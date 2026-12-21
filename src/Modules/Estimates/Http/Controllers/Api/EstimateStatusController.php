<?php

declare(strict_types=1);

namespace Modules\Estimates\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\BodyParameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Estimates\Actions\ChangeEstimateStatusAction;
use Modules\Estimates\Data\EstimateDetailData;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Http\Requests\MoveEstimateStatusRequest;
use Modules\Estimates\Models\Estimate;

/**
 * Send, reopen, approve and reject. Approving and rejecting need
 * `APPROVE_ESTIMATE`; the route names the move, never the request body.
 */
final readonly class EstimateStatusController
{
    public function __construct(private ChangeEstimateStatusAction $change) {}

    /** Draft to sent. */
    #[PathParameter('uuid', description: 'Estimate UUID.', type: 'string', format: 'uuid')]
    #[BodyParameter('updated_at', description: 'The version you reviewed.', type: 'string', format: 'date-time')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Not allowed from this status, or changed since it was read', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function send(MoveEstimateStatusRequest $request, string $uuid): JsonResponse
    {
        return $this->move($request, $uuid, EstimateStatus::Sent);
    }

    /** Sent or rejected back to draft. */
    #[PathParameter('uuid', description: 'Estimate UUID.', type: 'string', format: 'uuid')]
    #[BodyParameter('updated_at', description: 'The version you reviewed.', type: 'string', format: 'date-time')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Not allowed from this status, or changed since it was read', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function reopen(MoveEstimateStatusRequest $request, string $uuid): JsonResponse
    {
        return $this->move($request, $uuid, EstimateStatus::Draft);
    }

    /** Sent to approved, which is final. Not by the author. */
    #[PathParameter('uuid', description: 'Estimate UUID.', type: 'string', format: 'uuid')]
    #[BodyParameter('updated_at', description: 'The version you reviewed. Required to approve.', type: 'string', format: 'date-time')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Not allowed from this status, you wrote it, no `updated_at`, or changed since it was read', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function approve(MoveEstimateStatusRequest $request, string $uuid): JsonResponse
    {
        return $this->move($request, $uuid, EstimateStatus::Approved);
    }

    /** Sent to rejected. Not by the author. */
    #[PathParameter('uuid', description: 'Estimate UUID.', type: 'string', format: 'uuid')]
    #[BodyParameter('updated_at', description: 'The version you reviewed. Required to reject.', type: 'string', format: 'date-time')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Not allowed from this status, you wrote it, no `updated_at`, or changed since it was read', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function reject(MoveEstimateStatusRequest $request, string $uuid): JsonResponse
    {
        return $this->move($request, $uuid, EstimateStatus::Rejected);
    }

    private function move(MoveEstimateStatusRequest $request, string $uuid, EstimateStatus $next): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $estimate = $this->change->execute($actor, $uuid, $next, $request->seenAt());

        // A `Data` returned from a POST would answer 201, and nothing is created here.
        return response()->json(EstimateDetailData::fromModel(Estimate::query()->withDetailRelations()->findOrFail($estimate->id)));
    }
}
