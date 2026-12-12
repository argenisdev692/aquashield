<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The first address key was street, unit, postal code and country. The postal
 * code is optional, so two properties on "100 Main St" in different cities,
 * both saved without one, collided and the second intake was refused as a
 * duplicate.
 *
 * City and state join the key. A looser unique key cannot fail on rows that
 * already satisfy the old one. The price is that one building saved once with
 * a city and once without is no longer caught by the index; the rule is "the
 * same address", and an address the user left out is a different address.
 *
 * PostgreSQL and SQLite only, as `create_properties_table` explains.
 */
return new class extends Migration
{
    private const string ADDRESS_INDEX = 'properties_address_active_unique';

    public function up(): void
    {
        $this->assertSupported();

        DB::statement('drop index if exists '.self::ADDRESS_INDEX);
        DB::statement(
            'create unique index '.self::ADDRESS_INDEX.' on properties '
            ."(lower(address), lower(coalesce(address_2, '')), lower(coalesce(city, '')), lower(coalesce(state, '')), lower(coalesce(postal_code, '')), country) "
            .'where deleted_at is null',
        );
    }

    /**
     * Restoring the narrower key fails if two active rows now differ only by
     * city or state: those are real, distinct properties and must be merged or
     * given a postal code first.
     */
    public function down(): void
    {
        $this->assertSupported();

        DB::statement('drop index if exists '.self::ADDRESS_INDEX);
        DB::statement(
            'create unique index '.self::ADDRESS_INDEX.' on properties '
            ."(lower(address), lower(coalesce(address_2, '')), lower(coalesce(postal_code, '')), country) "
            .'where deleted_at is null',
        );
    }

    private function assertSupported(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('The one-active-property-per-address rule needs PostgreSQL or SQLite.');
        }
    }
};
