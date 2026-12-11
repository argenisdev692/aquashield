<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\DocumentTemplates\Enums\TemplateAbility;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Http\Controllers\DocumentTemplateAdjusterController;
use Modules\DocumentTemplates\Http\Controllers\DocumentTemplateAllianceController;
use Modules\DocumentTemplates\Http\Controllers\DocumentTemplateController;
use Modules\DocumentTemplates\Http\Controllers\TemplateExportController;

foreach ([
    [TemplateKind::General, DocumentTemplateController::class],
    [TemplateKind::Alliance, DocumentTemplateAllianceController::class],
    [TemplateKind::Adjuster, DocumentTemplateAdjusterController::class],
] as [$kind, $controller]) {
    $can = static fn (TemplateAbility $ability): string => 'permission:'.$kind->permission($ability)->value;

    Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
        ->prefix($kind->slug())
        ->name($kind->slug().'.')
        ->group(function () use ($controller, $can): void {
            Route::get('/', [$controller, 'index'])->middleware($can(TemplateAbility::ViewAny))->name('index');

            Route::get('/create', [$controller, 'create'])->middleware($can(TemplateAbility::Create))->name('create');

            // Uploads are parsed and written to the object store, so they share a tighter budget.
            Route::post('/', [$controller, 'store'])
                ->middleware([$can(TemplateAbility::Create), 'throttle:20,1,document-template-uploads'])
                ->name('store');

            Route::get('/export/{format}', TemplateExportController::class)
                ->whereIn('format', ['csv', 'xlsx', 'pdf'])
                ->middleware([$can(TemplateAbility::Export), 'throttle:10,1,document-template-exports'])
                ->name('export');

            Route::post('/bulk-delete', [$controller, 'bulkDelete'])
                ->middleware($can(TemplateAbility::BulkDelete))
                ->name('bulk-delete');

            Route::post('/bulk-restore', [$controller, 'bulkRestore'])
                ->middleware($can(TemplateAbility::BulkRestore))
                ->name('bulk-restore');

            Route::get('/{uuid}', [$controller, 'show'])
                ->whereUuid('uuid')
                ->middleware($can(TemplateAbility::View))
                ->name('show');

            Route::get('/{uuid}/edit', [$controller, 'edit'])
                ->whereUuid('uuid')
                ->middleware($can(TemplateAbility::Update))
                ->name('edit');

            Route::get('/{uuid}/download', [$controller, 'download'])
                ->whereUuid('uuid')
                ->middleware($can(TemplateAbility::View))
                ->name('download');

            // Rendering costs seconds and memory.
            Route::get('/{uuid}/pdf', [$controller, 'pdf'])
                ->whereUuid('uuid')
                ->middleware([$can(TemplateAbility::View), 'throttle:20,1,document-template-pdf'])
                ->name('pdf');

            // A body, so client data stays out of URLs and logs. Same budget as above.
            Route::post('/{uuid}/pdf', [$controller, 'fillPdf'])
                ->whereUuid('uuid')
                ->middleware([$can(TemplateAbility::View), 'throttle:20,1,document-template-pdf'])
                ->name('fill-pdf');

            Route::put('/{uuid}', [$controller, 'update'])
                ->whereUuid('uuid')
                ->middleware([$can(TemplateAbility::Update), 'throttle:20,1,document-template-uploads'])
                ->name('update');

            Route::delete('/{uuid}', [$controller, 'destroy'])
                ->whereUuid('uuid')
                ->middleware($can(TemplateAbility::Delete))
                ->name('destroy');

            Route::patch('/{uuid}/restore', [$controller, 'restore'])
                ->whereUuid('uuid')
                ->middleware($can(TemplateAbility::Restore))
                ->name('restore');
        });
}
