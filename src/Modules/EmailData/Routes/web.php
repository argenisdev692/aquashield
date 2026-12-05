<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\EmailData\Http\Controllers\EmailDataController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,catalog-availability'])
    ->prefix('email-data')
    ->name('email-data.')
    ->group(function (): void {
        Route::get('/availability', [EmailDataController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateEmailData->value.'|'.Permission::UpdateEmailData->value)
            ->name('availability');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('email-data')
    ->name('email-data.')
    ->group(function (): void {
        Route::get('/', [EmailDataController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyEmailData->value)
            ->name('index');

        Route::get('/create', [EmailDataController::class, 'create'])
            ->middleware('permission:'.Permission::CreateEmailData->value)
            ->name('create');

        Route::post('/', [EmailDataController::class, 'store'])
            ->middleware('permission:'.Permission::CreateEmailData->value)
            ->name('store');

        Route::post('/bulk-delete', [EmailDataController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeleteEmailData->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [EmailDataController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestoreEmailData->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [EmailDataController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewEmailData->value)
            ->name('show');

        Route::get('/{uuid}/edit', [EmailDataController::class, 'edit'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateEmailData->value)
            ->name('edit');

        Route::put('/{uuid}', [EmailDataController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateEmailData->value)
            ->name('update');

        Route::delete('/{uuid}', [EmailDataController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteEmailData->value)
            ->name('destroy');

        Route::patch('/{uuid}/restore', [EmailDataController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreEmailData->value)
            ->name('restore');
    });
