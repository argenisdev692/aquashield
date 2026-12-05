<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Zones\Http\Controllers\ZoneController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,catalog-availability'])
    ->prefix('zones')
    ->name('zones.')
    ->group(function (): void {
        Route::get('/availability', [ZoneController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateZone->value.'|'.Permission::UpdateZone->value)
            ->name('availability');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('zones')
    ->name('zones.')
    ->group(function (): void {
        Route::get('/', [ZoneController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyZone->value)
            ->name('index');

        Route::get('/create', [ZoneController::class, 'create'])
            ->middleware('permission:'.Permission::CreateZone->value)
            ->name('create');

        Route::post('/', [ZoneController::class, 'store'])
            ->middleware('permission:'.Permission::CreateZone->value)
            ->name('store');

        Route::post('/bulk-delete', [ZoneController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeleteZone->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [ZoneController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestoreZone->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [ZoneController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewZone->value)
            ->name('show');

        Route::get('/{uuid}/edit', [ZoneController::class, 'edit'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateZone->value)
            ->name('edit');

        Route::put('/{uuid}', [ZoneController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateZone->value)
            ->name('update');

        Route::delete('/{uuid}', [ZoneController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteZone->value)
            ->name('destroy');

        Route::patch('/{uuid}/restore', [ZoneController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreZone->value)
            ->name('restore');
    });
