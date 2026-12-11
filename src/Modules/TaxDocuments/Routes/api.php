<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\TaxDocuments\Http\Controllers\Api\TaxPayeeController;
use Modules\TaxDocuments\Http\Controllers\Api\W9FormController;
use Shared\Domain\Enums\Permission;

$can = static fn (Permission $permission): string => 'permission:'.$permission->value;

Route::middleware(['auth:sanctum', 'account.active', 'throttle:60,1'])->group(function () use ($can): void {
    Route::prefix('tax-payees')->name('api.tax-payees.')->group(function () use ($can): void {
        Route::get('/', [TaxPayeeController::class, 'index'])->middleware($can(Permission::ViewAnyTaxDocument))->name('index');
        Route::post('/', [TaxPayeeController::class, 'store'])->middleware($can(Permission::CreateTaxDocument))->name('store');
        Route::get('/{uuid}', [TaxPayeeController::class, 'show'])->whereUuid('uuid')->middleware($can(Permission::ViewTaxDocument))->name('show');
        Route::put('/{uuid}', [TaxPayeeController::class, 'update'])->whereUuid('uuid')->middleware($can(Permission::UpdateTaxDocument))->name('update');
        Route::post('/{uuid}/w9-forms', [TaxPayeeController::class, 'storeForm'])->whereUuid('uuid')->middleware($can(Permission::CreateTaxDocument))->name('w9-forms.store');
    });

    Route::prefix('w9-forms')->name('api.w9-forms.')->group(function () use ($can): void {
        Route::get('/{uuid}', [W9FormController::class, 'show'])->whereUuid('uuid')->middleware($can(Permission::ViewTaxDocument))->name('show');
        Route::put('/{uuid}', [W9FormController::class, 'update'])->whereUuid('uuid')->middleware($can(Permission::UpdateTaxDocument))->name('update');
        Route::delete('/{uuid}', [W9FormController::class, 'destroy'])->whereUuid('uuid')->middleware($can(Permission::DeleteTaxDocument))->name('destroy');

        // On screen, AquaShield signing its own form. A scan is somebody's paper signature.
        Route::get('/{uuid}/certification', [W9FormController::class, 'certification'])
            ->whereUuid('uuid')
            ->middleware($can(Permission::SignTaxDocument))
            ->name('certification');
        Route::post('/{uuid}/sign', [W9FormController::class, 'sign'])
            ->whereUuid('uuid')
            ->middleware([$can(Permission::SignTaxDocument), 'throttle:10,1,w9-signing'])
            ->name('sign');
        Route::post('/{uuid}/signed-copy', [W9FormController::class, 'uploadSignedCopy'])
            ->whereUuid('uuid')
            ->middleware([$can(Permission::UpdateTaxDocument), 'throttle:10,1,w9-signing'])
            ->name('signed-copy');

        // Rendering is costly and every file carries a full taxpayer number.
        Route::get('/{uuid}/pdf', [W9FormController::class, 'pdf'])
            ->whereUuid('uuid')
            ->middleware([$can(Permission::DownloadTaxDocument), 'throttle:20,1,w9-pdf'])
            ->name('pdf');
    });
});
