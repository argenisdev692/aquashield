<?php

declare(strict_types=1);

/**
 * The second process of `OwnerRuleConcurrencyTest`. Not a test and not an
 * entry point of the app: the test starts it to run one ownership action
 * against the same PostgreSQL database while the test process holds a
 * transaction open.
 *
 * Usage: php race_worker.php <delete-customer|demote-owner> <customer-uuid> [<property-uuid>]
 *
 * It prints one line, `RESULT:done`, `RESULT:refused` (the ownership rule said
 * no) or `RESULT:error:<class>:<message>`.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Actions\DeleteCustomersAction;
use Modules\Customers\Actions\LinkCustomerToPropertyAction;
use Modules\Customers\Enums\PropertyRole;

$root = dirname(__DIR__, 5);

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// A lock that is never released ends this process with an error, not a hang.
DB::statement("set lock_timeout = '20s'");

$operation = $argv[1] ?? '';
$customerUuid = $argv[2] ?? '';
$propertyUuid = $argv[3] ?? '';

try {
    match ($operation) {
        'delete-customer' => app(DeleteCustomersAction::class)->execute([$customerUuid]),
        'demote-owner' => app(LinkCustomerToPropertyAction::class)->execute($propertyUuid, $customerUuid, PropertyRole::CoOwner),
        default => throw new InvalidArgumentException('Unknown operation.'),
    };

    echo 'RESULT:done';
} catch (ValidationException) {
    echo 'RESULT:refused';
} catch (Throwable $error) {
    echo 'RESULT:error:'.$error::class.':'.$error->getMessage();
}
