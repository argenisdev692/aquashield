<?php

declare(strict_types=1);

namespace Shared\Domain\Ports;

use Closure;

/**
 * One unit of work across repositories and the audit trail. The adapter owns
 * the framework transaction; callers never import `DB`.
 */
interface TransactionPort
{
    /**
     * @template TReturn
     *
     * @param Closure(): TReturn $callback
     * @return TReturn
     */
    public function run(Closure $callback): mixed;
}
