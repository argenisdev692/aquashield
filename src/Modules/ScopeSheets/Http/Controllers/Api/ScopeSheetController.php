<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\ScopeSheets\Actions\DeleteScopeSheetAction;
use Modules\ScopeSheets\Actions\DescribeScopeSheetAction;
use Modules\ScopeSheets\Actions\IssueScopeSheetPdfLinkAction;
use Modules\ScopeSheets\Actions\RequestScopeSheetPdfAction;
use Modules\ScopeSheets\Actions\StartScopeSheetAction;
use Modules\ScopeSheets\Data\ScopeSheetData;
use Modules\ScopeSheets\Data\ScopeSheetLinkData;
use Modules\ScopeSheets\Http\Requests\SaveScopeSheetRequest;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Support\ScopeSheetPhotoStorage;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;

/** The scope sheet of a claim, for mobile and external clients. */
final readonly class ScopeSheetController
{
    public function __construct(private ScopeSheetPhotoStorage $photos) {}

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function show(Request $request, ScopeSheetWorkspace $workspace, string $claim): ScopeSheetData
    {
        return $this->data($workspace->find($this->actor($request), $claim));
    }

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function store(SaveScopeSheetRequest $request, StartScopeSheetAction $start, string $claim): JsonResponse
    {
        $sheet = $start->execute($this->actor($request), $claim, $request->description());

        return response()->json($this->data($sheet), 201);
    }

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function update(SaveScopeSheetRequest $request, DescribeScopeSheetAction $describe, string $claim): ScopeSheetData
    {
        return $this->data($describe->execute($this->actor($request), $claim, $request->description()));
    }

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function destroy(Request $request, DeleteScopeSheetAction $delete, string $claim): Response
    {
        $delete->execute($this->actor($request), $claim);

        return response()->noContent();
    }

    /** Queues the PDF of what the sheet holds now. */
    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function register(Request $request, RequestScopeSheetPdfAction $register, string $claim): JsonResponse
    {
        $register->execute($this->actor($request), $claim);

        return response()->json(['message' => 'The PDF is being generated.'], 202);
    }

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function document(Request $request, IssueScopeSheetPdfLinkAction $link, string $claim): ScopeSheetLinkData
    {
        return $link->execute($this->actor($request), $claim);
    }

    private function data(ScopeSheet $sheet): ScopeSheetData
    {
        $sheet->loadContents();

        return ScopeSheetData::fromModel($sheet, $this->photos->linksFor($sheet));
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
