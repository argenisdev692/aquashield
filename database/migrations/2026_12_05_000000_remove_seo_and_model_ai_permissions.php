<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * SEO and MODEL_AI are not modules, so their permissions are removed from
 * existing installs. The seeder no longer creates them. Role and user grants go
 * with the rows through the cascading foreign keys.
 */
return new class extends Migration
{
    private const array NAMES = [
        'VIEW_ANY_SEO',
        'VIEW_SEO',
        'CREATE_SEO',
        'UPDATE_SEO',
        'DELETE_SEO',
        'RESTORE_SEO',
        'BULK_DELETE_SEO',
        'BULK_RESTORE_SEO',
        'EXPORT_SEO',
        'VIEW_ANY_MODEL_AI',
        'VIEW_MODEL_AI',
        'CREATE_MODEL_AI',
        'UPDATE_MODEL_AI',
        'DELETE_MODEL_AI',
        'RESTORE_MODEL_AI',
        'BULK_DELETE_MODEL_AI',
        'BULK_RESTORE_MODEL_AI',
        'EXPORT_MODEL_AI',
    ];

    public function up(): void
    {
        DB::table('permissions')->whereIn('name', self::NAMES)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Nothing routes to these names, so there is nothing to bring back. */
    public function down(): void {}
};
