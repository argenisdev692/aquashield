<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\ScopeSheets\Enums\PresentationPhotoType;
use Modules\ScopeSheets\Http\Controllers\Api\ScopeSheetContentController;
use Modules\ScopeSheets\Http\Controllers\Api\ScopeSheetController;
use Shared\Domain\Enums\Permission;

$can = static fn (Permission $permission): string => 'permission:'.$permission->value;

Route::middleware(['auth:sanctum', 'account.active', 'throttle:120,1,scope-sheet'])
    ->prefix('claims/{claim}/scope-sheet')
    ->whereUuid(['claim', 'zone', 'photo'])
    ->whereIn('type', array_column(PresentationPhotoType::cases(), 'value'))
    ->name('api.claims.scope-sheet.')
    ->group(function () use ($can): void {
        Route::get('/', [ScopeSheetController::class, 'show'])->middleware($can(Permission::ViewScopeSheet))->name('show');
        Route::post('/', [ScopeSheetController::class, 'store'])->middleware($can(Permission::CreateScopeSheet))->name('store');
        Route::patch('/', [ScopeSheetController::class, 'update'])->middleware($can(Permission::UpdateScopeSheet))->name('update');
        Route::delete('/', [ScopeSheetController::class, 'destroy'])->middleware($can(Permission::DeleteScopeSheet))->name('destroy');

        // Registering prints a PDF with every photo, so it has its own, small budget.
        Route::post('/document', [ScopeSheetController::class, 'register'])
            ->middleware([$can(Permission::UpdateScopeSheet), 'throttle:6,1,scope-sheet-pdf'])
            ->name('register');
        Route::get('/document', [ScopeSheetController::class, 'document'])->middleware($can(Permission::ViewScopeSheet))->name('document');

        Route::middleware($can(Permission::UpdateScopeSheet))->group(function (): void {
            // Decoding a photo is the expensive step.
            Route::middleware('throttle:30,1,scope-sheet-uploads')->group(function (): void {
                Route::post('/presentation-photos/{type}', [ScopeSheetContentController::class, 'storePresentationPhotos'])->name('presentation-photos.store');
                Route::post('/zones/{zone}/photos', [ScopeSheetContentController::class, 'storeZonePhotos'])->name('zones.photos.store');
            });

            Route::put('/presentation-photos/{type}/order', [ScopeSheetContentController::class, 'reorderPresentationPhotos'])->name('presentation-photos.order');
            Route::delete('/presentation-photos/{type}/{photo}', [ScopeSheetContentController::class, 'destroyPresentationPhoto'])->name('presentation-photos.destroy');

            Route::post('/zones', [ScopeSheetContentController::class, 'storeZone'])->name('zones.store');
            Route::put('/zones/order', [ScopeSheetContentController::class, 'reorderZones'])->name('zones.order');
            Route::patch('/zones/{zone}', [ScopeSheetContentController::class, 'updateZone'])->name('zones.update');
            Route::delete('/zones/{zone}', [ScopeSheetContentController::class, 'destroyZone'])->name('zones.destroy');
            Route::put('/zones/{zone}/photos/order', [ScopeSheetContentController::class, 'reorderZonePhotos'])->name('zones.photos.order');
            Route::delete('/zones/{zone}/photos/{photo}', [ScopeSheetContentController::class, 'destroyZonePhoto'])->name('zones.photos.destroy');
        });
    });
