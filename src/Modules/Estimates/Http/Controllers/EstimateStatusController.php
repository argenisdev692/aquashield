<?php

declare(strict_types=1);

namespace Modules\Estimates\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Modules\Estimates\Actions\ChangeEstimateStatusAction;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Http\Requests\MoveEstimateStatusRequest;

/** The status moves of the screen. The route names the move, never the body. */
final readonly class EstimateStatusController
{
    public function __construct(private ChangeEstimateStatusAction $change) {}

    public function send(MoveEstimateStatusRequest $request, string $uuid): RedirectResponse
    {
        return $this->move($request, $uuid, EstimateStatus::Sent, 'Estimate sent.');
    }

    public function reopen(MoveEstimateStatusRequest $request, string $uuid): RedirectResponse
    {
        return $this->move($request, $uuid, EstimateStatus::Draft, 'Estimate reopened as a draft.');
    }

    public function approve(MoveEstimateStatusRequest $request, string $uuid): RedirectResponse
    {
        return $this->move($request, $uuid, EstimateStatus::Approved, 'Estimate approved.');
    }

    public function reject(MoveEstimateStatusRequest $request, string $uuid): RedirectResponse
    {
        return $this->move($request, $uuid, EstimateStatus::Rejected, 'Estimate rejected.');
    }

    private function move(MoveEstimateStatusRequest $request, string $uuid, EstimateStatus $next, string $done): RedirectResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $this->change->execute($actor, $uuid, $next, $request->seenAt());

        return back()->with('status', $done);
    }
}
