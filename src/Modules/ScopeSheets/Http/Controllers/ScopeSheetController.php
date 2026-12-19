<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\ScopeSheets\Actions\DeleteScopeSheetAction;
use Modules\ScopeSheets\Actions\DescribeScopeSheetAction;
use Modules\ScopeSheets\Actions\IssueScopeSheetPdfLinkAction;
use Modules\ScopeSheets\Actions\RequestScopeSheetPdfAction;
use Modules\ScopeSheets\Actions\StartScopeSheetAction;
use Modules\ScopeSheets\Data\ScopeSheetData;
use Modules\ScopeSheets\Data\ScopeSheetPageData;
use Modules\ScopeSheets\Http\Requests\SaveScopeSheetRequest;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Support\ScopeSheetPhotoStorage;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;
use Modules\Zones\Models\Zone;
use Shared\Application\DTOs\SelectOptionData;
use Shared\Domain\Enums\Permission;

final readonly class ScopeSheetController
{
    /** The zone catalogue is one short list, sent whole. */
    private const int ZONE_LIMIT = 200;

    /** The screen of a claim's scope sheet, also before it has one. */
    public function show(Request $request, ScopeSheetWorkspace $workspace, ScopeSheetPhotoStorage $photos, string $claim): InertiaResponse
    {
        $actor = $this->actor($request);
        $heading = $workspace->claim($actor, $claim);
        $sheet = ScopeSheet::query()->where('claim_id', $heading->id)->first();

        $sheet?->loadContents();

        return inertia('Claims/ScopeSheet', [
            'page' => ScopeSheetPageData::forClaim($heading),
            'sheet' => $sheet === null ? null : ScopeSheetData::fromModel($sheet, $photos->linksFor($sheet)),
            'zoneOptions' => SelectOptionData::listOf(
                Zone::query()->orderBy('zone_name')->limit(self::ZONE_LIMIT)->pluck('zone_name', 'uuid')->all(),
            ),
            'canCreate' => $actor->can(Permission::CreateScopeSheet->value),
            'canUpdate' => $actor->can(Permission::UpdateScopeSheet->value),
            'canDelete' => $actor->can(Permission::DeleteScopeSheet->value),
        ]);
    }

    public function store(SaveScopeSheetRequest $request, StartScopeSheetAction $start, string $claim): RedirectResponse
    {
        $start->execute($this->actor($request), $claim, $request->description());

        return to_route('claims.scope-sheet.show', ['claim' => $claim])->with('status', 'Scope sheet started.');
    }

    public function update(SaveScopeSheetRequest $request, DescribeScopeSheetAction $describe, string $claim): RedirectResponse
    {
        $describe->execute($this->actor($request), $claim, $request->description());

        return back();
    }

    public function destroy(Request $request, DeleteScopeSheetAction $delete, string $claim): RedirectResponse
    {
        $delete->execute($this->actor($request), $claim);

        return to_route('claims.scope-sheet.show', ['claim' => $claim])->with('status', 'Scope sheet deleted.');
    }

    public function register(Request $request, RequestScopeSheetPdfAction $register, string $claim): RedirectResponse
    {
        $register->execute($this->actor($request), $claim);

        return back()->with('status', 'Scope sheet registered. The PDF is being generated.');
    }

    public function document(Request $request, IssueScopeSheetPdfLinkAction $link, string $claim): JsonResponse
    {
        return response()->json($link->execute($this->actor($request), $claim));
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
