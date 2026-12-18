<?php

declare(strict_types=1);

namespace Modules\Claims\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Claims\Actions\AssignPublicAdjusterAction;
use Modules\Claims\Http\Requests\AssignPublicAdjusterRequest;

final readonly class ClaimPublicAdjusterController
{
    public function assign(AssignPublicAdjusterRequest $request, AssignPublicAdjusterAction $assign, string $uuid): RedirectResponse
    {
        $assign->execute($uuid, (string) $request->validated('public_adjuster_uuid'), $this->actor($request));

        return to_route('claims.show', ['uuid' => $uuid])->with('status', 'Public adjuster assigned.');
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
