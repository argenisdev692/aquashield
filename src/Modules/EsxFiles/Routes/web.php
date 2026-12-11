<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\EsxFiles\Http\Controllers\EsxFileController;
use Modules\EsxFiles\Http\Controllers\EsxFileExportController;
use Shared\Domain\Enums\Permission;

$can = static fn (Permission $permission): string => 'permission:'.$permission->value;

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('esx-files')
    ->name('esx-files.')
    ->group(function () use ($can): void {
        Route::get('/', [EsxFileController::class, 'index'])->middleware($can(Permission::ViewAnyEsxFile))->name('index');

        Route::get('/create', [EsxFileController::class, 'create'])->middleware($can(Permission::CreateEsxFile))->name('create');

        // Uploads are parsed and streamed to the object store, so they share a tighter budget.
        Route::post('/', [EsxFileController::class, 'store'])
            ->middleware([$can(Permission::CreateEsxFile), 'throttle:20,1,esx-file-uploads'])
            ->name('store');

        Route::get('/export/{format}', EsxFileExportController::class)
            ->whereIn('format', ['csv', 'xlsx', 'pdf'])
            ->middleware([$can(Permission::ExportEsxFile), 'throttle:10,1,esx-file-exports'])
            ->name('export');

        Route::post('/bulk-delete', [EsxFileController::class, 'bulkDelete'])
            ->middleware($can(Permission::BulkDeleteEsxFile))
            ->name('bulk-delete');

        Route::post('/bulk-restore', [EsxFileController::class, 'bulkRestore'])
            ->middleware($can(Permission::BulkRestoreEsxFile))
            ->name('bulk-restore');

        Route::get('/{uuid}', [EsxFileController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware($can(Permission::ViewEsxFile))
            ->name('show');

        Route::get('/{uuid}/edit', [EsxFileController::class, 'edit'])
            ->whereUuid('uuid')
            ->middleware($can(Permission::UpdateEsxFile))
            ->name('edit');

        Route::get('/{uuid}/download', [EsxFileController::class, 'download'])
            ->whereUuid('uuid')
            ->middleware([$can(Permission::ViewEsxFile), 'throttle:30,1,esx-file-downloads'])
            ->name('download');

        Route::put('/{uuid}', [EsxFileController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware([$can(Permission::UpdateEsxFile), 'throttle:20,1,esx-file-uploads'])
            ->name('update');

        Route::put('/{uuid}/assignments', [EsxFileController::class, 'assign'])
            ->whereUuid('uuid')
            ->middleware($can(Permission::AssignEsxFile))
            ->name('assign');

        Route::delete('/{uuid}', [EsxFileController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware($can(Permission::DeleteEsxFile))
            ->name('destroy');

        Route::patch('/{uuid}/restore', [EsxFileController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware($can(Permission::RestoreEsxFile))
            ->name('restore');
    });
