<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Customers\Actions\LinkCustomerToPropertyAction;
use Modules\Customers\Actions\UnlinkCustomerFromPropertyAction;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;
use Modules\Customers\Support\PropertyOwnershipRule;
use Tests\TestCase;

/**
 * "A property always has an active owner" under REAL concurrency.
 *
 * The rest of the suite runs on in-memory SQLite, which ignores `FOR UPDATE`
 * and `FOR SHARE`, so it cannot tell whether the lock order in
 * `ARCHITECTURE.md` works. This file can, because it needs PostgreSQL and two
 * processes: the test process opens a transaction and runs one real action (it
 * now holds the property row lock), a second process starts the competing
 * action and has to WAIT, and only then does the first commit. The waiting
 * action must see that commit and refuse, instead of acting on what it read
 * before it waited.
 *
 * It is opt-in and never part of the normal suite. It COMMITS rows and runs
 * `migrate:fresh`, so it refuses anything but a throwaway local database:
 *
 *   1. A local PostgreSQL with an empty database whose name contains "test",
 *      for example `aquashield_test`. Never the development database.
 *   2. CUSTOMERS_PG_CONCURRENCY=1 DB_CONNECTION=pgsql DB_HOST=127.0.0.1 \
 *      DB_PORT=5432 DB_DATABASE=aquashield_test DB_USERNAME=... DB_PASSWORD=... \
 *      DB_SSLMODE=disable php artisan test --compact --group=pgsql-concurrency
 *
 * (`phpunit.xml` pins SQLite, but a variable already set in the shell wins.)
 */
uses(TestCase::class)->group('pgsql-concurrency');

/** The normal suite never runs this file: it needs a throwaway PostgreSQL and says so when skipped. */
function ownerRaceOptedOut(): bool
{
    return getenv('CUSTOMERS_PG_CONCURRENCY') !== '1';
}

function ownerRaceSkipReason(): string
{
    return 'Opt-in PostgreSQL concurrency test: set CUSTOMERS_PG_CONCURRENCY=1 and point it at a throwaway local database (see the file header).';
}

/** Fails, rather than skips, when the opt-in flag is set against a database that is not throwaway. */
function ownerRaceDatabase(): void
{
    $connection = (string) config('database.default');
    $host = (string) config("database.connections.{$connection}.host");
    $database = (string) config("database.connections.{$connection}.database");

    if ($connection !== 'pgsql' || ! in_array($host, ['127.0.0.1', 'localhost', '::1'], true) || ! str_contains(strtolower($database), 'test')) {
        throw new RuntimeException(
            'Refusing to run: the concurrency test needs a local PostgreSQL database whose name contains "test" '
            ."(got connection [{$connection}], host [{$host}], database [{$database}]).",
        );
    }

    Artisan::call('migrate:fresh', ['--force' => true]);
}

/** @return array{0: Property, 1: Customer, 2: Customer} a property with two owners, committed */
function ownerRaceProperty(): array
{
    $property = Property::factory()->create();
    $first = Customer::factory()->create();
    $second = Customer::factory()->create();

    CustomerProperty::link($first->id, $property->id, PropertyRole::Owner);
    CustomerProperty::link($second->id, $property->id, PropertyRole::Owner);

    return [$property, $first, $second];
}

/**
 * @return array{process: resource, output: resource}
 */
function ownerRaceStart(string ...$arguments): array
{
    $process = proc_open(
        [PHP_BINARY, __DIR__.'/race_worker.php', ...$arguments],
        [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
        $pipes,
        base_path(),
        [...getenv(), 'APP_ENV' => 'testing'],
    );

    if (! is_resource($process) || ! isset($pipes[1]) || ! is_resource($pipes[1])) {
        throw new RuntimeException('Could not start the second process.');
    }

    return ['process' => $process, 'output' => $pipes[1]];
}

/**
 * Waits until the second process is blocked on a row lock. If it never blocks
 * (it finished, or nothing was locked) the rule is not protected by a lock at
 * all, and this fails instead of letting the test pass by luck.
 *
 * @param array{process: resource, output: resource} $worker
 */
function ownerRaceAwaitBlocked(array $worker): void
{
    $deadline = microtime(true) + 20;

    while (microtime(true) < $deadline) {
        $waiting = (int) DB::scalar(
            "select count(*) from pg_stat_activity where datname = current_database() and wait_event_type = 'Lock' and pid <> pg_backend_pid()",
        );

        if ($waiting > 0) {
            return;
        }

        if (! proc_get_status($worker['process'])['running']) {
            throw new RuntimeException('The second process ended without waiting on a lock: '.stream_get_contents($worker['output']));
        }

        usleep(100_000);
    }

    throw new RuntimeException('The second process never waited on a lock within 20 seconds.');
}

/** @param array{process: resource, output: resource} $worker */
function ownerRaceFinish(array $worker): string
{
    $output = (string) stream_get_contents($worker['output']);

    fclose($worker['output']);
    proc_close($worker['process']);

    return $output;
}

/** @param array{process: resource, output: resource}|null $worker */
function ownerRaceAbandon(?array $worker): void
{
    if ($worker === null) {
        return;
    }

    proc_terminate($worker['process']);
    fclose($worker['output']);
    proc_close($worker['process']);
}

it('refuses to delete the remaining owner while another request is taking the other owner off', function (): void {
    ownerRaceDatabase();
    [$property, $remaining, $leaving] = ownerRaceProperty();
    $worker = null;

    DB::beginTransaction();

    try {
        // The real action: it now holds the property row lock until the commit below.
        app(UnlinkCustomerFromPropertyAction::class)->execute($property->uuid, $leaving->uuid);

        $worker = ownerRaceStart('delete-customer', $remaining->uuid);
        ownerRaceAwaitBlocked($worker);

        DB::commit();
    } catch (Throwable $error) {
        DB::rollBack();
        ownerRaceAbandon($worker);

        throw $error;
    }

    $output = ownerRaceFinish($worker);

    // Deleting the remaining owner now would leave the property with none: it must be refused.
    expect($output)->toContain('RESULT:refused')
        ->and(Customer::query()->whereKey($remaining->id)->exists())->toBeTrue()
        ->and(PropertyOwnershipRule::hasActiveOwner($property->id))->toBeTrue();
})->skip(ownerRaceOptedOut(...), ownerRaceSkipReason());

it('refuses the second of two simultaneous demotions of the only two owners', function (): void {
    ownerRaceDatabase();
    [$property, $first, $second] = ownerRaceProperty();
    $worker = null;

    DB::beginTransaction();

    try {
        // The first owner steps down and holds the property row lock until the commit below. It
        // takes another place than the second will ask for, so only the owner rule can refuse.
        app(LinkCustomerToPropertyAction::class)->execute($property->uuid, $first->uuid, PropertyRole::AdditionalSigner);

        $worker = ownerRaceStart('demote-owner', $second->uuid, $property->uuid);
        ownerRaceAwaitBlocked($worker);

        DB::commit();
    } catch (Throwable $error) {
        DB::rollBack();
        ownerRaceAbandon($worker);

        throw $error;
    }

    $output = ownerRaceFinish($worker);

    // The second demotion would leave the property with no owner: it must be refused and rolled back.
    expect($output)->toContain('RESULT:refused')
        ->and(CustomerProperty::query()->where('customer_id', $second->id)->where('property_id', $property->id)->value('role'))->toBe(PropertyRole::Owner)
        ->and(PropertyOwnershipRule::hasActiveOwner($property->id))->toBeTrue();
})->skip(ownerRaceOptedOut(...), ownerRaceSkipReason());
