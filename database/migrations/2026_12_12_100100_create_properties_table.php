<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The insured building a claim is filed against. Replaces the 2024
 * `properties` table: the `property_` column prefix is gone, `country` is an
 * ISO 3166-1 alpha-2 code and the coordinates are decimals, not strings.
 *
 * One active property per address, ignoring case: the street, the unit and the
 * postal code decide it, so two units of one building stay separate and a claim
 * history never splits across duplicate records. A deleted property is outside
 * the index. PostgreSQL and SQLite only, as `customers` explains.
 *
 * The key built here was widened with the city and the state by
 * `2026_12_12_110000_widen_properties_address_unique_index`: the postal code is
 * optional, so this one alone refused the same street in two cities.
 */
return new class extends Migration
{
    private const string ADDRESS_INDEX = 'properties_address_active_unique';

    public function up(): void
    {
        if (! $this->supportsPartialIndex()) {
            throw new RuntimeException('The one-active-property-per-address rule needs PostgreSQL or SQLite.');
        }

        Schema::create('properties', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('address', 255);
            $table->string('address_2', 255)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('state', 60)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('country', 2)->default('US');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['state', 'city']);
            $table->index('postal_code');
            $table->index('created_at');
        });

        DB::statement(
            'create unique index '.self::ADDRESS_INDEX.' on properties '
            ."(lower(address), lower(coalesce(address_2, '')), lower(coalesce(postal_code, '')), country) "
            .'where deleted_at is null',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('properties');
    }

    private function supportsPartialIndex(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['pgsql', 'sqlite'], true);
    }
};
