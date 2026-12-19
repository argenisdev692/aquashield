<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\ScopeSheets\Actions\AddScopeSheetPhotosAction;
use Modules\ScopeSheets\Actions\AddScopeSheetZoneAction;
use Modules\ScopeSheets\Actions\DescribeScopeSheetZoneAction;
use Modules\ScopeSheets\Actions\RemoveScopeSheetPhotoAction;
use Modules\ScopeSheets\Actions\RemoveScopeSheetZoneAction;
use Modules\ScopeSheets\Actions\ReorderScopeSheetPhotosAction;
use Modules\ScopeSheets\Actions\ReorderScopeSheetZonesAction;
use Modules\ScopeSheets\Enums\PresentationPhotoType;
use Modules\ScopeSheets\Http\Requests\AddScopeSheetPhotosRequest;
use Modules\ScopeSheets\Http\Requests\AddScopeSheetZoneRequest;
use Modules\ScopeSheets\Http\Requests\ReorderScopeSheetRequest;
use Modules\ScopeSheets\Http\Requests\ScopeSheetZoneNotesRequest;
use Modules\ScopeSheets\Support\PhotoAlbum;

/** The photos and areas of a sheet. Every write goes back to the screen that made it. */
final readonly class ScopeSheetContentController
{
    public function storePresentationPhotos(AddScopeSheetPhotosRequest $request, AddScopeSheetPhotosAction $add, string $claim, string $type): RedirectResponse
    {
        $add->execute($this->actor($request), $claim, $this->property($type), $request->photos());

        return back();
    }

    public function reorderPresentationPhotos(ReorderScopeSheetRequest $request, ReorderScopeSheetPhotosAction $reorder, string $claim, string $type): RedirectResponse
    {
        $reorder->execute($this->actor($request), $claim, $this->property($type), $request->uuids());

        return back();
    }

    public function destroyPresentationPhoto(Request $request, RemoveScopeSheetPhotoAction $remove, string $claim, string $type, string $photo): RedirectResponse
    {
        $remove->execute($this->actor($request), $claim, $this->property($type), $photo);

        return back();
    }

    public function storeZone(AddScopeSheetZoneRequest $request, AddScopeSheetZoneAction $add, string $claim): RedirectResponse
    {
        $add->execute($this->actor($request), $claim, $request->zoneUuid(), $request->notes());

        return back();
    }

    public function updateZone(ScopeSheetZoneNotesRequest $request, DescribeScopeSheetZoneAction $describe, string $claim, string $zone): RedirectResponse
    {
        $describe->execute($this->actor($request), $claim, $zone, $request->notes());

        return back();
    }

    public function reorderZones(ReorderScopeSheetRequest $request, ReorderScopeSheetZonesAction $reorder, string $claim): RedirectResponse
    {
        $reorder->execute($this->actor($request), $claim, $request->uuids());

        return back();
    }

    public function destroyZone(Request $request, RemoveScopeSheetZoneAction $remove, string $claim, string $zone): RedirectResponse
    {
        $remove->execute($this->actor($request), $claim, $zone);

        return back();
    }

    public function storeZonePhotos(AddScopeSheetPhotosRequest $request, AddScopeSheetPhotosAction $add, string $claim, string $zone): RedirectResponse
    {
        $add->execute($this->actor($request), $claim, PhotoAlbum::zone($zone), $request->photos());

        return back();
    }

    public function reorderZonePhotos(ReorderScopeSheetRequest $request, ReorderScopeSheetPhotosAction $reorder, string $claim, string $zone): RedirectResponse
    {
        $reorder->execute($this->actor($request), $claim, PhotoAlbum::zone($zone), $request->uuids());

        return back();
    }

    public function destroyZonePhoto(Request $request, RemoveScopeSheetPhotoAction $remove, string $claim, string $zone, string $photo): RedirectResponse
    {
        $remove->execute($this->actor($request), $claim, PhotoAlbum::zone($zone), $photo);

        return back();
    }

    /** The route already limits `$type` to the enum values. */
    private function property(string $type): PhotoAlbum
    {
        return PhotoAlbum::presentation(PresentationPhotoType::from($type));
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
