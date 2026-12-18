<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Claims\Http\Controllers\ClaimController;
use Modules\Claims\Http\Controllers\ClaimDocumentController;
use Modules\Claims\Http\Controllers\ClaimExportController;
use Modules\Claims\Http\Controllers\ClaimOptionsController;
use Modules\Claims\Http\Controllers\ClaimPublicAdjusterController;
use Shared\Domain\Enums\Permission;

$can = static fn (Permission ...$permissions): string => 'permission:'.implode('|', array_map(
    static fn (Permission $permission): string => $permission->value,
    $permissions,
));

// Typing in a picker fires this, so it has its own rate budget.
Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,claim-options'])
    ->prefix('claims')
    ->name('claims.')
    ->group(function () use ($can): void {
        Route::get('/options/{type}', ClaimOptionsController::class)
            ->whereIn('type', ClaimOptionsController::TYPES)
            ->middleware($can(Permission::CreateClaim, Permission::UpdateClaim))
            ->name('options');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1,claims'])
    ->prefix('claims')
    ->name('claims.')
    ->group(function () use ($can): void {
        Route::get('/', [ClaimController::class, 'index'])->middleware($can(Permission::ViewAnyClaim))->name('index');

        Route::get('/create', [ClaimController::class, 'create'])->middleware($can(Permission::CreateClaim))->name('create');

        Route::post('/', [ClaimController::class, 'store'])->middleware($can(Permission::CreateClaim))->name('store');

        // Static segments before the dynamic `{uuid}` routes.
        Route::get('/export/{format}', ClaimExportController::class)
            ->whereIn('format', ['csv', 'xlsx', 'pdf'])
            ->middleware([$can(Permission::ExportClaim), 'throttle:10,1,claim-exports'])
            ->name('export');

        Route::post('/bulk-delete', [ClaimController::class, 'bulkDelete'])->middleware($can(Permission::BulkDeleteClaim))->name('bulk-delete');

        Route::post('/bulk-restore', [ClaimController::class, 'bulkRestore'])->middleware($can(Permission::BulkRestoreClaim))->name('bulk-restore');

        Route::get('/{uuid}', [ClaimController::class, 'show'])->whereUuid('uuid')->middleware($can(Permission::ViewClaim))->name('show');

        Route::get('/{uuid}/edit', [ClaimController::class, 'edit'])->whereUuid('uuid')->middleware($can(Permission::UpdateClaim))->name('edit');

        Route::put('/{uuid}', [ClaimController::class, 'update'])->whereUuid('uuid')->middleware($can(Permission::UpdateClaim))->name('update');

        Route::post('/{uuid}/agreement', [ClaimDocumentController::class, 'generateAgreement'])->whereUuid('uuid')->middleware($can(Permission::UpdateClaim))->name('agreement.generate');

        Route::get('/{uuid}/agreement/document', [ClaimDocumentController::class, 'agreement'])->whereUuid('uuid')->middleware($can(Permission::ViewClaim))->name('agreement.document');

        Route::put('/{uuid}/public-adjuster', [ClaimPublicAdjusterController::class, 'assign'])->whereUuid('uuid')->middleware($can(Permission::UpdateClaim))->name('public-adjuster.assign');

        Route::get('/{uuid}/public-adjuster/document', [ClaimDocumentController::class, 'publicAdjuster'])->whereUuid('uuid')->middleware($can(Permission::ViewClaim))->name('public-adjuster.document');

        Route::delete('/{uuid}', [ClaimController::class, 'destroy'])->whereUuid('uuid')->middleware($can(Permission::DeleteClaim))->name('destroy');

        Route::patch('/{uuid}/restore', [ClaimController::class, 'restore'])->whereUuid('uuid')->middleware($can(Permission::RestoreClaim))->name('restore');
    });
