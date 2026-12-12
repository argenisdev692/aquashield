<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who stands in which role on which property. A customer holds one role per
 * property, so the pair is unique. "A property always has an active owner" is a
 * minimum, which no index can express: `PropertyOwnershipRule` is checked by the
 * actions that change ownership, under a row lock (see the module's ARCHITECTURE.md).
 *
 * `role` is a string validated by the `PropertyRole` enum: a database enum
 * type needs a migration for every new role, and SQLite cannot alter one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_properties', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->string('role', 20);
            $table->timestamps();

            $table->unique(['customer_id', 'property_id']);
            $table->index(['property_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_properties');
    }
};
