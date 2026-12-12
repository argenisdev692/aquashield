<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * People who own or sign for a property. Replaces the 2024 `customers` table:
 * `name` becomes `first_name`, `user_id` becomes `created_by_id` and no longer
 * cascades (deleting a staff account must never delete a customer).
 *
 * One active customer per e-mail, ignoring case. The index is the rule, so two
 * simultaneous creates cannot both commit; a deleted customer is outside it,
 * which lets a new record follow a deleted one. PostgreSQL and SQLite have
 * partial expression indexes; no other driver is supported by this rule.
 */
return new class extends Migration
{
    private const string EMAIL_INDEX = 'customers_email_active_unique';

    public function up(): void
    {
        if (! $this->supportsPartialIndex()) {
            throw new RuntimeException('The one-active-customer-per-email rule needs PostgreSQL or SQLite.');
        }

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('first_name', 120);
            $table->string('last_name', 120)->nullable();
            $table->string('email', 255);
            $table->string('cell_phone', 20)->nullable();
            $table->string('home_phone', 20)->nullable();
            $table->string('occupation', 120)->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['last_name', 'first_name']);
            $table->index('cell_phone');
            $table->index('created_at');
        });

        DB::statement('create unique index '.self::EMAIL_INDEX.' on customers (lower(email)) where deleted_at is null');
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }

    private function supportsPartialIndex(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['pgsql', 'sqlite'], true);
    }
};
