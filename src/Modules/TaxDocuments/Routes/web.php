<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\TaxDocuments\Http\Controllers\Api\W9FormController as W9FileController;
use Modules\TaxDocuments\Http\Controllers\TaxPayeeController;
use Modules\TaxDocuments\Http\Controllers\W9FormController;
use Shared\Domain\Enums\Permission;

$can = static fn (Permission $permission): string => 'permission:'.$permission->value;

// The screens. The rights are the API's, route for route; the policy asks again on each form.
Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('tax-documents')
    ->name('tax-documents.')
    ->group(function () use ($can): void {
        Route::get('/', [TaxPayeeController::class, 'index'])->middleware($can(Permission::ViewAnyTaxDocument))->name('index');
        Route::post('/', [TaxPayeeController::class, 'store'])->middleware($can(Permission::CreateTaxDocument))->name('store');

        Route::prefix('w9-forms')->name('w9-forms.')->group(function () use ($can): void {
            Route::get('/{uuid}/edit', [W9FormController::class, 'edit'])->whereUuid('uuid')->middleware($can(Permission::UpdateTaxDocument))->name('edit');
            Route::put('/{uuid}', [W9FormController::class, 'update'])->whereUuid('uuid')->middleware($can(Permission::UpdateTaxDocument))->name('update');
            Route::delete('/{uuid}', [W9FormController::class, 'destroy'])->whereUuid('uuid')->middleware($can(Permission::DeleteTaxDocument))->name('destroy');

            Route::get('/{uuid}/sign', [W9FormController::class, 'signing'])->whereUuid('uuid')->middleware($can(Permission::SignTaxDocument))->name('signing');
            Route::post('/{uuid}/sign', [W9FormController::class, 'sign'])
                ->whereUuid('uuid')
                ->middleware([$can(Permission::SignTaxDocument), 'throttle:10,1,w9-signing'])
                ->name('sign');
            Route::post('/{uuid}/signed-copy', [W9FormController::class, 'uploadSignedCopy'])
                ->whereUuid('uuid')
                ->middleware([$can(Permission::UpdateTaxDocument), 'throttle:10,1,w9-signing'])
                ->name('signed-copy');

            // A file, not a page: the API action answers it as it is, with no-store.
            Route::get('/{uuid}/pdf', [W9FileController::class, 'pdf'])
                ->whereUuid('uuid')
                ->middleware([$can(Permission::DownloadTaxDocument), 'throttle:20,1,w9-pdf'])
                ->name('pdf');
        });

        Route::get('/{uuid}', [TaxPayeeController::class, 'show'])->whereUuid('uuid')->middleware($can(Permission::ViewTaxDocument))->name('show');
        Route::put('/{uuid}', [TaxPayeeController::class, 'update'])->whereUuid('uuid')->middleware($can(Permission::UpdateTaxDocument))->name('update');
        Route::get('/{uuid}/w9-forms/create', [W9FormController::class, 'create'])->whereUuid('uuid')->middleware($can(Permission::CreateTaxDocument))->name('w9-forms.create');
        Route::post('/{uuid}/w9-forms', [W9FormController::class, 'store'])->whereUuid('uuid')->middleware($can(Permission::CreateTaxDocument))->name('w9-forms.store');
    });
