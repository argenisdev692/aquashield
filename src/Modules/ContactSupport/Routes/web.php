<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\ContactSupport\Http\Controllers\ContactSupportInboxController;
use Shared\Domain\Enums\Permission;

/*
 * Staff inbox for the public contact form. It stays reachable when the intake
 * is switched off: messages already received still have to be read.
 */
Route::middleware(['web', 'auth', 'verified'])
    ->prefix('contact-supports')
    ->name('contact-supports.')
    ->group(function (): void {
        // Polled by the badge and the header menu, so it has its own rate budget.
        Route::get('/unread', [ContactSupportInboxController::class, 'unread'])
            ->middleware([
                'throttle:30,1,contact-support-unread',
                'permission:'.Permission::ViewAnyContactSupport->value,
            ])
            ->name('unread');

        Route::middleware('throttle:60,1')->group(function (): void {
            Route::get('/', [ContactSupportInboxController::class, 'index'])
                ->middleware('permission:'.Permission::ViewAnyContactSupport->value)
                ->name('index');

            Route::post('/bulk-delete', [ContactSupportInboxController::class, 'bulkDelete'])
                ->middleware('permission:'.Permission::BulkDeleteContactSupport->value)
                ->name('bulk-delete');

            Route::post('/bulk-restore', [ContactSupportInboxController::class, 'bulkRestore'])
                ->middleware('permission:'.Permission::BulkRestoreContactSupport->value)
                ->name('bulk-restore');

            Route::get('/{uuid}', [ContactSupportInboxController::class, 'show'])
                ->whereUuid('uuid')
                ->middleware('permission:'.Permission::ViewContactSupport->value)
                ->name('show');

            Route::patch('/{uuid}/read', [ContactSupportInboxController::class, 'markRead'])
                ->whereUuid('uuid')
                ->middleware('permission:'.Permission::UpdateContactSupport->value)
                ->name('read');

            Route::delete('/{uuid}', [ContactSupportInboxController::class, 'destroy'])
                ->whereUuid('uuid')
                ->middleware('permission:'.Permission::DeleteContactSupport->value)
                ->name('destroy');

            Route::patch('/{uuid}/restore', [ContactSupportInboxController::class, 'restore'])
                ->whereUuid('uuid')
                ->middleware('permission:'.Permission::RestoreContactSupport->value)
                ->name('restore');
        });
    });
