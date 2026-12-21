<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Invoices\Http\Controllers\Api\InvoiceController;
use Modules\Invoices\Http\Controllers\Api\InvoiceStatusController;
use Modules\Invoices\Http\Controllers\InvoiceDocumentController;
use Modules\Invoices\Http\Controllers\InvoiceExportController;
use Shared\Domain\Enums\Permission;

$can = static fn (Permission $permission): string => 'permission:'.$permission->value;

Route::middleware(['auth:sanctum', 'account.active', 'throttle:90,1,invoices'])
    ->prefix('invoices')
    ->name('api.invoices.')
    ->group(function () use ($can): void {
        Route::get('/', [InvoiceController::class, 'index'])->middleware($can(Permission::ViewAnyInvoice))->name('index');
        Route::post('/', [InvoiceController::class, 'store'])->middleware($can(Permission::CreateInvoice))->name('store');

        // Static segments before the dynamic `{uuid}` routes.
        Route::get('/export/{format}', InvoiceExportController::class)
            ->whereIn('format', ['csv', 'xlsx', 'pdf'])
            ->middleware([$can(Permission::ExportInvoice), 'throttle:10,1,invoice-exports'])
            ->name('export');
        Route::post('/bulk-delete', [InvoiceController::class, 'bulkDelete'])->middleware($can(Permission::BulkDeleteInvoice))->name('bulk-delete');
        Route::post('/bulk-restore', [InvoiceController::class, 'bulkRestore'])->middleware($can(Permission::BulkRestoreInvoice))->name('bulk-restore');

        Route::whereUuid('uuid')->group(function () use ($can): void {
            Route::get('/{uuid}', [InvoiceController::class, 'show'])->middleware($can(Permission::ViewInvoice))->name('show');
            Route::put('/{uuid}', [InvoiceController::class, 'update'])->middleware($can(Permission::UpdateInvoice))->name('update');
            Route::delete('/{uuid}', [InvoiceController::class, 'destroy'])->middleware($can(Permission::DeleteInvoice))->name('destroy');
            Route::post('/{uuid}/restore', [InvoiceController::class, 'restore'])->middleware($can(Permission::RestoreInvoice))->name('restore');

            // Rendering a PDF is the expensive read, so it has its own budget.
            Route::get('/{uuid}/pdf', InvoiceDocumentController::class)
                ->middleware([$can(Permission::ViewInvoice), 'throttle:20,1,invoice-pdf'])
                ->name('pdf');

            Route::post('/{uuid}/send', [InvoiceStatusController::class, 'send'])->middleware($can(Permission::UpdateInvoice))->name('send');
            Route::post('/{uuid}/reopen', [InvoiceStatusController::class, 'reopen'])->middleware($can(Permission::UpdateInvoice))->name('reopen');
            Route::post('/{uuid}/pay', [InvoiceStatusController::class, 'pay'])->middleware($can(Permission::UpdateInvoice))->name('pay');
            Route::post('/{uuid}/cancel', [InvoiceStatusController::class, 'cancel'])->middleware($can(Permission::UpdateInvoice))->name('cancel');
        });
    });
