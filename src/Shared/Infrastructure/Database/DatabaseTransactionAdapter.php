<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Database;

use Closure;
use Illuminate\Support\Facades\DB;
use Shared\Domain\Ports\TransactionPort;

final readonly class DatabaseTransactionAdapter implements TransactionPort
{
    public function run(Closure $callback): mixed
    {
        return DB::transaction($callback);
    }
}
