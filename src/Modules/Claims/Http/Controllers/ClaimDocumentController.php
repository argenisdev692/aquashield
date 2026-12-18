<?php

declare(strict_types=1);

namespace Modules\Claims\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Claims\Actions\IssueClaimDocumentLinkAction;
use Modules\Claims\Actions\RequestClaimAgreementAction;
use Modules\Claims\Enums\ClaimDocumentKind;

final readonly class ClaimDocumentController
{
    public function __construct(private IssueClaimDocumentLinkAction $link) {}

    public function agreement(Request $request, string $uuid): JsonResponse
    {
        return $this->linkTo($request, $uuid, ClaimDocumentKind::Agreement);
    }

    public function publicAdjuster(Request $request, string $uuid): JsonResponse
    {
        return $this->linkTo($request, $uuid, ClaimDocumentKind::PublicAdjuster);
    }

    public function generateAgreement(Request $request, RequestClaimAgreementAction $generate, string $uuid): RedirectResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $generate->execute($uuid, $actor);

        return to_route('claims.show', ['uuid' => $uuid])->with('status', 'The agreement is being generated.');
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
