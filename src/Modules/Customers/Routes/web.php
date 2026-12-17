<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Customers\Http\Controllers\CustomerController;
use Modules\Customers\Http\Controllers\CustomerExportController;
use Modules\Customers\Http\Controllers\PropertyController;
use Modules\Customers\Http\Controllers\PropertyExportController;
use Shared\Domain\Enums\Permission;

$can = static fn (Permission ...$permissions): string => 'permission:'.implode('|', array_map(
    static fn (Permission $permission): string => $permission->value,
    $permissions,
));

// Typing in a picker fires this probe, so it has its own rate budget. A property
// form needs the customers to put on it, so those permissions may use it too.
Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,customer-options'])
    ->prefix('customers')
    ->name('customers.')
    ->group(function () use ($can): void {
        Route::get('/options', [CustomerController::class, 'options'])
            ->middleware($can(Permission::ViewAnyCustomer, Permission::CreateProperty, Permission::UpdateProperty))
            ->name('options');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1,customers'])
    ->prefix('customers')
    ->name('customers.')
    ->group(function () use ($can): void {
        Route::get('/', [CustomerController::class, 'index'])->middleware($can(Permission::ViewAnyCustomer))->name('index');

        Route::get('/create', [CustomerController::class, 'create'])->middleware($can(Permission::CreateCustomer))->name('create');

        Route::post('/', [CustomerController::class, 'store'])->middleware($can(Permission::CreateCustomer))->name('store');

        // Static segments before the dynamic `{uuid}` routes.
        Route::get('/export/{format}', CustomerExportController::class)
            ->whereIn('format', ['csv', 'xlsx', 'pdf'])
            ->middleware([$can(Permission::ExportCustomer), 'throttle:10,1,customer-exports'])
            ->name('export');

        Route::post('/bulk-delete', [CustomerController::class, 'bulkDelete'])->middleware($can(Permission::BulkDeleteCustomer))->name('bulk-delete');

        Route::post('/bulk-restore', [CustomerController::class, 'bulkRestore'])->middleware($can(Permission::BulkRestoreCustomer))->name('bulk-restore');

        Route::get('/{uuid}', [CustomerController::class, 'show'])->whereUuid('uuid')->middleware($can(Permission::ViewCustomer))->name('show');

        Route::get('/{uuid}/edit', [CustomerController::class, 'edit'])->whereUuid('uuid')->middleware($can(Permission::UpdateCustomer))->name('edit');

        Route::put('/{uuid}', [CustomerController::class, 'update'])->whereUuid('uuid')->middleware($can(Permission::UpdateCustomer))->name('update');

        Route::delete('/{uuid}', [CustomerController::class, 'destroy'])->whereUuid('uuid')->middleware($can(Permission::DeleteCustomer))->name('destroy');

        Route::patch('/{uuid}/restore', [CustomerController::class, 'restore'])->whereUuid('uuid')->middleware($can(Permission::RestoreCustomer))->name('restore');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1,properties'])
    ->prefix('properties')
    ->name('properties.')
    ->group(function () use ($can): void {
        Route::get('/', [PropertyController::class, 'index'])->middleware($can(Permission::ViewAnyProperty))->name('index');

        Route::get('/create', [PropertyController::class, 'create'])->middleware($can(Permission::CreateProperty))->name('create');

        Route::post('/', [PropertyController::class, 'store'])->middleware($can(Permission::CreateProperty))->name('store');

        Route::get('/export/{format}', PropertyExportController::class)
            ->whereIn('format', ['csv', 'xlsx', 'pdf'])
            ->middleware([$can(Permission::ExportProperty), 'throttle:10,1,property-exports'])
            ->name('export');

        Route::post('/bulk-delete', [PropertyController::class, 'bulkDelete'])->middleware($can(Permission::BulkDeleteProperty))->name('bulk-delete');

        Route::post('/bulk-restore', [PropertyController::class, 'bulkRestore'])->middleware($can(Permission::BulkRestoreProperty))->name('bulk-restore');

        Route::get('/{uuid}', [PropertyController::class, 'show'])->whereUuid('uuid')->middleware($can(Permission::ViewProperty))->name('show');

        Route::get('/{uuid}/edit', [PropertyController::class, 'edit'])->whereUuid('uuid')->middleware($can(Permission::UpdateProperty))->name('edit');

        Route::put('/{uuid}', [PropertyController::class, 'update'])->whereUuid('uuid')->middleware($can(Permission::UpdateProperty))->name('update');

        Route::delete('/{uuid}', [PropertyController::class, 'destroy'])->whereUuid('uuid')->middleware($can(Permission::DeleteProperty))->name('destroy');

        Route::patch('/{uuid}/restore', [PropertyController::class, 'restore'])->whereUuid('uuid')->middleware($can(Permission::RestoreProperty))->name('restore');

        // Who is on the property: one call puts a customer on it or changes its role.
        Route::put('/{uuid}/customers/{customerUuid}', [PropertyController::class, 'link'])
            ->whereUuid(['uuid', 'customerUuid'])
            ->middleware($can(Permission::UpdateProperty))
            ->name('customers.link');

        Route::delete('/{uuid}/customers/{customerUuid}', [PropertyController::class, 'unlink'])
            ->whereUuid(['uuid', 'customerUuid'])
            ->middleware($can(Permission::UpdateProperty))
            ->name('customers.unlink');
    });
