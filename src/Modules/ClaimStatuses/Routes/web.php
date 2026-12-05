<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\ClaimStatuses\Http\Controllers\ClaimStatusController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,catalog-availability'])
    ->prefix('claim-statuses')
    ->name('claim-statuses.')
    ->group(function (): void {
        Route::get('/availability', [ClaimStatusController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateClaimStatus->value.'|'.Permission::UpdateClaimStatus->value)
            ->name('availability');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('claim-statuses')
    ->name('claim-statuses.')
    ->group(function (): void {
        Route::get('/', [ClaimStatusController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyClaimStatus->value)
            ->name('index');

        Route::get('/create', [ClaimStatusController::class, 'create'])
            ->middleware('permission:'.Permission::CreateClaimStatus->value)
            ->name('create');

        Route::post('/', [ClaimStatusController::class, 'store'])
            ->middleware('permission:'.Permission::CreateClaimStatus->value)
            ->name('store');

        Route::post('/bulk-delete', [ClaimStatusController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeleteClaimStatus->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [ClaimStatusController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestoreClaimStatus->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [ClaimStatusController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewClaimStatus->value)
            ->name('show');

        Route::get('/{uuid}/edit', [ClaimStatusController::class, 'edit'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateClaimStatus->value)
            ->name('edit');

        Route::put('/{uuid}', [ClaimStatusController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateClaimStatus->value)
            ->name('update');

        Route::delete('/{uuid}', [ClaimStatusController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteClaimStatus->value)
            ->name('destroy');

        Route::patch('/{uuid}/restore', [ClaimStatusController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreClaimStatus->value)
            ->name('restore');
    });
