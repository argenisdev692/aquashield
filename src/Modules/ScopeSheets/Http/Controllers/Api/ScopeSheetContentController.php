<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use Modules\ScopeSheets\Actions\AddScopeSheetPhotosAction;
use Modules\ScopeSheets\Actions\AddScopeSheetZoneAction;
use Modules\ScopeSheets\Actions\DescribeScopeSheetZoneAction;
use Modules\ScopeSheets\Actions\RemoveScopeSheetPhotoAction;
use Modules\ScopeSheets\Actions\RemoveScopeSheetZoneAction;
use Modules\ScopeSheets\Actions\ReorderScopeSheetPhotosAction;
use Modules\ScopeSheets\Actions\ReorderScopeSheetZonesAction;
use Modules\ScopeSheets\Data\ScopeSheetData;
use Modules\ScopeSheets\Enums\PresentationPhotoType;
use Modules\ScopeSheets\Http\Requests\AddScopeSheetPhotosRequest;
use Modules\ScopeSheets\Http\Requests\AddScopeSheetZoneRequest;
use Modules\ScopeSheets\Http\Requests\ReorderScopeSheetRequest;
use Modules\ScopeSheets\Http\Requests\ScopeSheetZoneNotesRequest;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Support\PhotoAlbum;
use Modules\ScopeSheets\Support\ScopeSheetPhotoStorage;

/** The photos and areas of a sheet. Every write answers with the whole sheet. */
final readonly class ScopeSheetContentController
{
    public function __construct(private ScopeSheetPhotoStorage $photos) {}

    /** Up to 10 photos of 10 MB each, within the request limit of the server (48 MB). */
    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    #[OpenApiResponse(413, 'The request is larger than the server accepts', type: 'array{message: string}')]
    public function storePresentationPhotos(AddScopeSheetPhotosRequest $request, AddScopeSheetPhotosAction $add, string $claim, string $type): ScopeSheetData
    {
        return $this->data($add->execute($this->actor($request), $claim, $this->property($type), $request->photos()));
    }

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function reorderPresentationPhotos(ReorderScopeSheetRequest $request, ReorderScopeSheetPhotosAction $reorder, string $claim, string $type): ScopeSheetData
    {
        return $this->data($reorder->execute($this->actor($request), $claim, $this->property($type), $request->uuids()));
    }

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function destroyPresentationPhoto(Request $request, RemoveScopeSheetPhotoAction $remove, string $claim, string $type, string $photo): ScopeSheetData
    {
        return $this->data($remove->execute($this->actor($request), $claim, $this->property($type), $photo));
    }

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function storeZone(AddScopeSheetZoneRequest $request, AddScopeSheetZoneAction $add, string $claim): ScopeSheetData
    {
        return $this->data($add->execute($this->actor($request), $claim, $request->zoneUuid(), $request->notes()));
    }

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function updateZone(ScopeSheetZoneNotesRequest $request, DescribeScopeSheetZoneAction $describe, string $claim, string $zone): ScopeSheetData
    {
        return $this->data($describe->execute($this->actor($request), $claim, $zone, $request->notes()));
    }

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function reorderZones(ReorderScopeSheetRequest $request, ReorderScopeSheetZonesAction $reorder, string $claim): ScopeSheetData
    {
        return $this->data($reorder->execute($this->actor($request), $claim, $request->uuids()));
    }

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function destroyZone(Request $request, RemoveScopeSheetZoneAction $remove, string $claim, string $zone): ScopeSheetData
    {
        return $this->data($remove->execute($this->actor($request), $claim, $zone));
    }

    /** Up to 10 photos of 10 MB each, within the request limit of the server (48 MB). */
    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    #[OpenApiResponse(413, 'The request is larger than the server accepts', type: 'array{message: string}')]
    public function storeZonePhotos(AddScopeSheetPhotosRequest $request, AddScopeSheetPhotosAction $add, string $claim, string $zone): ScopeSheetData
    {
        return $this->data($add->execute($this->actor($request), $claim, PhotoAlbum::zone($zone), $request->photos()));
    }

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function reorderZonePhotos(ReorderScopeSheetRequest $request, ReorderScopeSheetPhotosAction $reorder, string $claim, string $zone): ScopeSheetData
    {
        return $this->data($reorder->execute($this->actor($request), $claim, PhotoAlbum::zone($zone), $request->uuids()));
    }

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim, scope sheet, area or photo', type: 'array{message: string}')]
    public function destroyZonePhoto(Request $request, RemoveScopeSheetPhotoAction $remove, string $claim, string $zone, string $photo): ScopeSheetData
    {
        return $this->data($remove->execute($this->actor($request), $claim, PhotoAlbum::zone($zone), $photo));
    }

    private function property(string $type): PhotoAlbum
    {
        return PhotoAlbum::presentation(PresentationPhotoType::from($type));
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
